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
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Bin;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../bin/pre-update.php';

/**
 * bin/pre-update.php folds shop-metapackage-ce into the shop root before the
 * 1.7 -> 2.0 update. Only the o3-shop/* components move over: the
 * metapackage's third-party pins are a frozen OXID 6.4.3 snapshot that
 * blocks 2.0 (Symfony 5.4, doctrine/dbal ^2.13).
 *
 * Refs: o3-shop/o3-shop#149, o3-shop/o3-shop#162
 */
final class PreUpdateTest extends TestCase
{
    private const METAPACKAGE = [
        'require' => [
            'o3-shop/shop-ce' => 'v1.7.3',
            'o3-shop/o3-theme' => '^v1.3.0',
            'symfony/dependency-injection' => 'v3.4.47',
            'doctrine/dbal' => '2.12.1',
        ],
        'replace' => ['oxid-esales/oxideshop-metapackage-ce' => '6.4.3'],
    ];

    public function testFoldsOnlyTheO3ShopComponentsAndTheReplace(): void
    {
        $root = ['require' => ['o3-shop/shop-metapackage-ce' => 'v1.7.3']];

        [$newRoot, $counts] = \foldMetapackageIntoRoot($root, self::METAPACKAGE);

        $this->assertSame(
            ['o3-shop/shop-ce' => 'v1.7.3', 'o3-shop/o3-theme' => '^v1.3.0'],
            $newRoot['require']
        );
        $this->assertSame(['oxid-esales/oxideshop-metapackage-ce' => '6.4.3'], $newRoot['replace']);
        $this->assertSame(['require' => 2, 'replace' => 1], $counts);
    }

    public function testKeepsTheShopsOwnRequirements(): void
    {
        // A shop's own third-party requirement is the integrator's choice, not
        // a metapackage pin: it stays.
        $root = ['require' => [
            'o3-shop/shop-metapackage-ce' => 'v1.7.3',
            'guzzlehttp/guzzle' => '^7.0',
        ]];

        [$newRoot] = \foldMetapackageIntoRoot($root, self::METAPACKAGE);

        $this->assertSame('^7.0', $newRoot['require']['guzzlehttp/guzzle']);
        $this->assertArrayNotHasKey('o3-shop/shop-metapackage-ce', $newRoot['require']);
        $this->assertArrayNotHasKey('doctrine/dbal', $newRoot['require']);
    }
}
