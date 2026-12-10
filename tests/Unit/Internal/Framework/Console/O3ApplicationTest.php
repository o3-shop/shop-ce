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

use OxidEsales\EshopCommunity\Internal\Framework\Console\O3Application;
use OxidEsales\EshopCommunity\Internal\Framework\Console\ShopCommandLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

final class O3ApplicationTest extends TestCase
{
    public function testListShowsLightAndShopCommands(): void
    {
        [$code, $out] = $this->runApp(
            new ShopCommandLoader(fn () => new FactoryCommandLoader(['cache:clear' => fn () => new Command('cache:clear')])),
            ['command' => 'list']
        );

        $this->assertSame(0, $code);
        $this->assertStringContainsString('make:light', $out);
        $this->assertStringContainsString('cache:clear', $out);
    }

    public function testListWorksWhenShopCannotBoot(): void
    {
        [$code, $out] = $this->runApp(
            new ShopCommandLoader(fn () => throw new \RuntimeException('Missing .env')),
            ['command' => 'list']
        );

        $this->assertSame(0, $code);
        $this->assertStringContainsString('make:light', $out);
        $this->assertStringContainsString('Shop commands unavailable: Missing .env', $out);
        $this->assertStringContainsString('shop:doctor', $out);
    }

    public function testLightCommandDoesNotBootShop(): void
    {
        $booted = false;
        [$code] = $this->runApp(
            new ShopCommandLoader(function () use (&$booted) {
                $booted = true;
                return new FactoryCommandLoader([]);
            }),
            ['command' => 'make:light']
        );

        $this->assertSame(0, $code);
        $this->assertFalse($booted);
    }

    public function testShopCommandWhenShopCannotBootExplainsWhy(): void
    {
        [$code, $out] = $this->runApp(
            new ShopCommandLoader(fn () => throw new \RuntimeException('Missing .env')),
            ['command' => 'cache:clear']
        );

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Shop commands unavailable: Missing .env', $out);
    }

    private function runApp(ShopCommandLoader $loader, array $input): array
    {
        $light = (new Command('make:light'))->setCode(fn () => 0);
        $application = new O3Application($loader, [$light]);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        return [$application->run(new ArrayInput($input), $output), $output->fetch()];
    }
}
