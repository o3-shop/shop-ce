<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2022 OXID eSales AG (https://www.oxid-esales.com)
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */
declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console;

use OxidEsales\EshopCommunity\Internal\Framework\Console\ShopCommandLoader;
use OxidEsales\EshopCommunity\Internal\Framework\Console\UnavailableCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

final class ShopCommandLoaderTest extends TestCase
{
    public function testDoesNotBootBeforeFirstUse(): void
    {
        $booted = false;
        new ShopCommandLoader(function () use (&$booted) {
            $booted = true;
            return new FactoryCommandLoader([]);
        });

        $this->assertFalse($booted);
    }

    public function testBootsOnceAndListsNames(): void
    {
        $boots = 0;
        $loader = new ShopCommandLoader(function () use (&$boots) {
            $boots++;
            return new FactoryCommandLoader(['a:b' => fn () => new Command('a:b')]);
        });

        $this->assertSame(['a:b'], $loader->getNames());
        $this->assertTrue($loader->has('a:b'));
        $this->assertSame(1, $boots);
    }

    public function testBootFailureIsKeptAndNoCommandsAreOffered(): void
    {
        $loader = new ShopCommandLoader(fn () => throw new \RuntimeException('no .env'));

        $this->assertSame([], $loader->getNames());
        $this->assertFalse($loader->has('a:b'));
        $this->assertSame('no .env', $loader->bootError()?->getMessage());
    }

    public function testConstructorFailureBecomesUnavailablePlaceholder(): void
    {
        $loader = new ShopCommandLoader(fn () => new FactoryCommandLoader([
            'needs:db' => fn () => throw new \RuntimeException('SQLSTATE[HY000] [2002]'),
        ]));

        $command = $loader->get('needs:db');
        $output = new BufferedOutput();

        $this->assertInstanceOf(UnavailableCommand::class, $command);
        $this->assertStringContainsString('SQLSTATE[HY000] [2002]', $command->getDescription());
        $this->assertSame(1, $command->run(new ArrayInput([]), $output));
        $text = $output->fetch();
        $this->assertStringContainsString('SQLSTATE[HY000] [2002]', $text);
        $this->assertStringContainsString('Run "php o3 shop:doctor" to check the setup.', $text);
    }

    public function testLazyCommandStaysLazy(): void
    {
        $constructed = false;
        $loader = new ShopCommandLoader(fn () => new FactoryCommandLoader([
            'module:activate' => fn () => new LazyCommand(
                'module:activate',
                ['oe:module:activate'],
                'Activates a module.',
                false,
                function () use (&$constructed) {
                    $constructed = true;
                    return new Command('module:activate');
                }
            ),
        ]));

        $command = $loader->get('module:activate');

        $this->assertSame('Activates a module.', $command->getDescription());
        $this->assertSame(['oe:module:activate'], $command->getAliases());
        $this->assertFalse($constructed);
    }

    public function testUnknownNameThrowsNotFound(): void
    {
        $loader = new ShopCommandLoader(fn () => new FactoryCommandLoader([]));

        $this->expectException(CommandNotFoundException::class);
        $loader->get('nope');
    }

    private function application(Command $lazyTarget, string $name, bool $hidden = false, ?\Closure $factory = null): Application
    {
        $loader = new ShopCommandLoader(fn () => new FactoryCommandLoader([
            $name => fn () => new LazyCommand($name, [], 'desc', $hidden, $factory ?? fn () => $lazyTarget),
        ]));
        $app = new Application();
        $app->setAutoExit(false);
        $app->setCatchExceptions(false);
        $app->setCommandLoader($loader);

        return $app;
    }

    public function testLazyCommandFailingToConstructBecomesUnavailable(): void
    {
        $app = $this->application(new Command('x'), 'needs:db', false, fn () => throw new \RuntimeException('DB down'));

        $out = new BufferedOutput();
        $this->assertSame(0, $app->run(new ArrayInput(['command' => 'list', '--format' => 'json']), $out));
        $this->assertStringContainsString('needs:db', $out->fetch());

        $out = new BufferedOutput();
        $this->assertSame(1, $app->run(new ArrayInput(['command' => 'needs:db']), $out));
        $this->assertStringContainsString('DB down', $out->fetch());
    }

    public function testLazyCommandWithoutIntReturnExitsZero(): void
    {
        $legacy = new class ('legacy:cmd') extends Command {
            protected function execute(InputInterface $input, OutputInterface $output)
            {
            }
        };
        $app = $this->application($legacy, 'legacy:cmd');

        $this->assertSame(0, $app->run(new ArrayInput(['command' => 'legacy:cmd']), new BufferedOutput()));
    }

    public function testHiddenFlagIsPreserved(): void
    {
        $app = $this->application(new Command('h:c'), 'h:c', true);

        $this->assertTrue($app->get('h:c')->isHidden());
    }
}
