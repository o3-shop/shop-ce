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

    public function testPicksTheNewestPreReleaseWhileNoStableTwoPointOhExists(): void
    {
        // Packagist p2 lists versions newest first and minified: an entry
        // only carries the keys that differ from the one before.
        $versions = [
            ['version' => 'v2.0.0-beta4', 'version_normalized' => '2.0.0.0-beta4', 'require' => ['o3-shop/shop-ce' => 'v2.0.0-beta4']],
            ['version' => 'v2.0.0-beta3', 'version_normalized' => '2.0.0.0-beta3'],
            ['version' => 'v1.7.4', 'version_normalized' => '1.7.4.0', 'require' => ['o3-shop/shop-ce' => 'v1.7.4']],
        ];

        $release = \newestProjectRelease($versions);

        $this->assertSame('v2.0.0-beta4', $release['version']);
        $this->assertSame(['o3-shop/shop-ce' => 'v2.0.0-beta4'], $release['require']);
        $this->assertSame('v2.0.0-beta4', \expandMinified($versions)[1]['require']['o3-shop/shop-ce'], 'beta3 inherits beta4 keys');
    }

    public function testPicksTheStableReleaseAsSoonAsOneExists(): void
    {
        $versions = [
            ['version' => 'v2.1.0-beta1', 'version_normalized' => '2.1.0.0-beta1'],
            ['version' => 'v2.0.0', 'version_normalized' => '2.0.0.0'],
            ['version' => 'v2.0.0-RC1', 'version_normalized' => '2.0.0.0-RC1'],
        ];

        $this->assertSame('v2.0.0', \newestProjectRelease($versions)['version']);
        $this->assertNull(\newestProjectRelease([['version' => 'v1.7.4', 'version_normalized' => '1.7.4.0']]));
    }

    public function testPinsTheO3ShopComponentsToTheRelease(): void
    {
        $root = [
            'require' => [
                'o3-shop/shop-ce' => 'v2.0.0-beta3',
                'o3-shop/wave-theme' => '^v1.2.0',
                'o3-shop/my-module' => '^1.0',
                'guzzlehttp/guzzle' => '^7.0',
            ],
            'require-dev' => ['o3-shop/testing-library' => '^1.2.0'],
            'minimum-stability' => 'stable',
        ];
        $release = [
            'version' => 'v2.0.0-beta4',
            'version_normalized' => '2.0.0.0-beta4',
            'require' => [
                'o3-shop/shop-ce' => 'v2.0.0-beta4',
                'o3-shop/wave-theme' => '^v2.0.0-beta1',
                'o3-shop/shop-facts' => 'v2.0.0-beta3',
                'php' => '>=8.2',
            ],
            'require-dev' => [
                'o3-shop/testing-library' => '^v2.0.1',
                'o3-shop/shop-ide-helper' => '^v2.0.0-beta1',
            ],
        ];

        $newRoot = \pinToRelease($root, $release);

        $this->assertSame([
            'o3-shop/shop-ce' => 'v2.0.0-beta4',
            'o3-shop/wave-theme' => '^v2.0.0-beta1',
            'o3-shop/my-module' => '^1.0',
            'guzzlehttp/guzzle' => '^7.0',
            'o3-shop/shop-facts' => 'v2.0.0-beta3',
        ], $newRoot['require']);
        $this->assertSame(['o3-shop/testing-library' => '^v2.0.1'], $newRoot['require-dev'], 'dev pins only raised, never added');
        $this->assertSame('beta', $newRoot['minimum-stability']);
        $this->assertTrue($newRoot['prefer-stable']);

        $stable = ['version' => 'v2.0.0', 'version_normalized' => '2.0.0.0', 'require' => []];
        $this->assertSame('beta', \pinToRelease(['minimum-stability' => 'beta'], $stable)['minimum-stability'], 'never tightened');
    }
}
