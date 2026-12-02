<?php

declare(strict_types=1);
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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\CommandsProvider;

use OxidEsales\EshopCommunity\Internal\Framework\Console\AbstractShopAwareCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\CommandsProvider\ServicesCommandsProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\CommandLoader;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Container;

class ServicesCommandsProviderTest extends TestCase
{
    public function testGetCommandsWhenServiceBelongsToCurrentShop()
    {
        $container = new Container();
        $container->setParameter('console.command.ids', ['test.service']);
        $testableCommand = $this->getMockBuilder(AbstractShopAwareCommand::class)
            ->setMethods(['isActive'])
            ->getMockForAbstractClass();
        $testableCommand->method('isActive')->will($this->returnValue(true));
        $container->set('test.service', $testableCommand);

        $provider = new ServicesCommandsProvider($container);
        $this->assertSame([$testableCommand], $provider->getCommands());
    }

    public function testGetCommandsWhenServiceDoesNotBelongToCurrentShop()
    {
        $container = new Container();
        $container->setParameter('console.command.ids', ['test.service']);
        $testableCommand = $this->getMockBuilder(AbstractShopAwareCommand::class)
            ->setMethods(['isActive'])
            ->disableOriginalClone()
            ->disableProxyingToOriginalMethods()
            ->getMockForAbstractClass();
        $testableCommand->method('isActive')->will($this->returnValue(false));
        $container->set('test.service', $testableCommand);

        $provider = new ServicesCommandsProvider($container);
        $this->assertSame([], $provider->getCommands());
    }

    public function testGetCommandsWhenServiceExtendsSymfonyCommandClass()
    {
        $container = new Container();
        $container->setParameter('console.command.ids', ['test.service']);
        $testableCommand = $this->getMockForAbstractClass(Command::class);
        $container->set('test.service', $testableCommand);

        $provider = new ServicesCommandsProvider($container);
        $this->assertSame([$testableCommand], $provider->getCommands());
    }

    public function testGetCommandsWhenNotExists()
    {
        $container = new Container();
        $provider = new ServicesCommandsProvider($container);
        $this->assertSame([], $provider->getCommands());
    }

    public function testLegacyCommandWithoutReturnValueRunsWithExitCodeZero(): void
    {
        $legacyCommand = new class ('legacy:command') extends Command {
            public $executed = false;

            protected function execute(InputInterface $input, OutputInterface $output)
            {
                $this->executed = true;
            }
        };
        $container = new Container();
        $container->setParameter('console.command.ids', ['test.service']);
        $container->set('test.service', $legacyCommand);

        [$command] = (new ServicesCommandsProvider($container))->getCommands();

        $this->assertSame(0, $command->run(new ArrayInput([]), new NullOutput()));
        $this->assertTrue($legacyCommand->executed);
    }

    public function testCommandReturningExitCodeKeepsIt(): void
    {
        $command = new class ('modern:command') extends Command {
            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                return 3;
            }
        };
        $container = new Container();
        $container->setParameter('console.command.ids', ['test.service']);
        $container->set('test.service', $command);

        [$provided] = (new ServicesCommandsProvider($container))->getCommands();

        $this->assertSame(3, $provided->run(new ArrayInput([]), new NullOutput()));
    }

    public function testLazyWrappedShopAwareCommandIsFilteredAndKeepsLegacyExitCode(): void
    {
        $inactive = new class ('lazy:inactive') extends AbstractShopAwareCommand {
            public function isActive(): bool
            {
                return false;
            }

            protected function execute(InputInterface $input, OutputInterface $output)
            {
            }
        };
        $active = new class ('lazy:active') extends AbstractShopAwareCommand {
            public function isActive(): bool
            {
                return true;
            }

            protected function execute(InputInterface $input, OutputInterface $output)
            {
            }
        };
        $loader = new CommandLoader\FactoryCommandLoader([
            'lazy:inactive' => fn () => new LazyCommand('lazy:inactive', [], '', false, fn () => $inactive),
            'lazy:active' => fn () => new LazyCommand('lazy:active', [], '', false, fn () => $active),
        ]);
        $container = new Container();
        $container->set('console.command_loader', $loader);

        $commands = (new ServicesCommandsProvider($container))->getCommands();

        $this->assertCount(1, $commands);
        $this->assertSame(0, $commands[0]->run(new ArrayInput([]), new NullOutput()));
    }
}
