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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Database\CompatibilityChecker;

use OxidEsales\EshopCommunity\Internal\Framework\Database\CompatibilityChecker\MariaDbChecker;
use PHPUnit\Framework\TestCase;

class MariaDbCheckerTest extends TestCase
{
    /**
     * @dataProvider versionProvider
     */
    public function testIsAllowed(string $version, bool $expected): void
    {
        $checker = new MariaDbChecker();
        $checker->setVersion($version);

        $this->assertSame($expected, $checker->isAllowed());
    }

    public static function versionProvider(): array
    {
        return [
            'oldest supported 10.11' => ['10.11.14-MariaDB-ubu2204', true],
            '11.4 LTS'               => ['11.4.5-MariaDB-ubu2404', true],
            '11.8 LTS'               => ['11.8.10-MariaDB-ubu2404', true],
            'debian packaging'       => ['11.8.3-MariaDB-0+deb13u1', true],
            'no suffix'              => ['11.8.2', true],
            'too old'                => ['5.5.68-MariaDB', false],
            'next major'             => ['12.0.1-MariaDB', false],
        ];
    }
}
