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

use OxidEsales\EshopCommunity\Internal\Framework\Console\ChainCommandLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Exception\CommandNotFoundException;

final class ChainCommandLoaderTest extends TestCase
{
    public function testNamesAndLookupSpanAllLoadersFirstWins(): void
    {
        $first = new Command('a');
        $second = new Command('b');
        $other = new Command('a');
        $chain = new ChainCommandLoader(
            new FactoryCommandLoader(['a' => fn () => $first]),
            new FactoryCommandLoader(['a' => fn () => $other, 'b' => fn () => $second])
        );

        $this->assertSame(['a', 'b'], $chain->getNames());
        $this->assertTrue($chain->has('b'));
        $this->assertFalse($chain->has('c'));
        $this->assertSame($first, $chain->get('a'));
        $this->assertSame($second, $chain->get('b'));
    }

    public function testUnknownCommandThrows(): void
    {
        $this->expectException(CommandNotFoundException::class);
        (new ChainCommandLoader(new FactoryCommandLoader([])))->get('x');
    }
}
