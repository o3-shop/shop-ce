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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Transition\Utility;

use org\bovigo\vfs\vfsStream;
use OxidEsales\EshopCommunity\Internal\Transition\Utility\PublicLayout;
use PHPUnit\Framework\TestCase;

final class PublicLayoutTest extends TestCase
{
    public function testPublicDocrootWithTheShopInVendorIsThePublicLayout(): void
    {
        $root = vfsStream::setup('root', null, [
            'public' => ['index.php' => ''],
            'vendor' => ['o3-shop' => ['shop-ce' => ['source' => []]]],
        ]);

        $this->assertTrue(PublicLayout::isUsedBy($root->url()));
    }

    public function testTheOptInDecidesBeforePublicIsPublished(): void
    {
        $root = vfsStream::setup('root', null, [
            'composer.json' => '{"extra": {"oxideshop": {"layout": "public"}}}',
            'vendor' => ['o3-shop' => ['shop-ce' => ['source' => []]]],
        ]);

        $this->assertTrue(PublicLayout::isUsedBy($root->url()));
    }

    public function testLegacySourceInstallIsNot(): void
    {
        $root = vfsStream::setup('root', null, [
            'composer.json' => '{"extra": {"oxideshop": {"blacklist-filter": []}}}',
            'source' => ['index.php' => ''],
            'vendor' => ['o3-shop' => ['shop-ce' => ['source' => []]]],
        ]);

        $this->assertFalse(PublicLayout::isUsedBy($root->url()));
    }

    public function testAPublicDirWithoutTheShopInVendorIsNot(): void
    {
        $root = vfsStream::setup('root', null, ['public' => ['index.php' => '']]);

        $this->assertFalse(PublicLayout::isUsedBy($root->url()));
    }
}
