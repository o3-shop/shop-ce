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
 *
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Core;

use OxidEsales\Eshop\Core\Email;
use OxidEsales\TestingLibrary\UnitTestCase;
use ReflectionMethod;

/**
 * Addresses without a domain part must pass through unchanged: idn_to_ascii('') throws a ValueError
 * since PHP 8.4, and an address without '@' has no domain at all.
 */
final class EmailIdnToAsciiTest extends UnitTestCase
{
    /**
     * @dataProvider addressProvider
     */
    public function testIdnToAscii(string $address, string $expected): void
    {
        if (!function_exists('idn_to_ascii')) {
            $this->markTestSkipped('ext-intl is not installed.');
        }
        $method = new ReflectionMethod(Email::class, 'idnToAscii');
        $method->setAccessible(true);

        $this->assertSame($expected, $method->invoke(oxNew(Email::class), $address));
    }

    public function addressProvider(): array
    {
        return [
            'empty address'        => ['', ''],
            'no @'                 => ['not-an-address', 'not-an-address'],
            'empty domain'         => ['user@', 'user@'],
            'ascii domain'         => ['user@example.com', 'user@example.com'],
            'umlaut domain'        => ['user@bücher.example', 'user@xn--bcher-kva.example'],
        ];
    }
}
