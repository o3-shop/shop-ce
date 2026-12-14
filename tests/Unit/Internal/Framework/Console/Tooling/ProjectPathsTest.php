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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ProjectPathsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/o3paths-' . bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testLegacyLayoutInShopCeRepository(): void
    {
        $paths = new ProjectPaths($this->root);

        $this->assertFalse($paths->isPublicLayout());
        $this->assertSame($this->root . '/source', $paths->sourcePath());
        $this->assertSame($this->root . '/source/Application/views', $paths->themesPath());
        $this->assertSame($this->root, $paths->shopPackagePath());
        $this->assertSame($this->root . '/packages', $paths->packagesPath());
        $this->assertSame($this->root . '/.env', $paths->envFile());
    }

    public function testConsoleCommandFollowsTheO3File(): void
    {
        $paths = new ProjectPaths($this->root);
        $this->assertSame('vendor/bin/o3', $paths->consoleCommand());

        touch($this->root . '/o3');
        $this->assertSame('php o3', $paths->consoleCommand());
    }

    public function testPublicLayoutProject(): void
    {
        mkdir($this->root . '/vendor/o3-shop/shop-ce/source', 0777, true);
        file_put_contents($this->root . '/composer.json', '{"extra":{"oxideshop":{"layout":"public"}}}');
        $paths = new ProjectPaths($this->root);

        $this->assertTrue($paths->isPublicLayout());
        $this->assertSame($this->root . '/vendor/o3-shop/shop-ce/source', $paths->sourcePath());
        $this->assertSame($this->root . '/var/themes', $paths->themesPath());
        $this->assertSame($this->root . '/vendor/o3-shop/shop-ce', $paths->shopPackagePath());
    }

    public function testLegacyLayoutProjectWithShopInVendor(): void
    {
        mkdir($this->root . '/vendor/o3-shop/shop-ce/source', 0777, true);
        $paths = new ProjectPaths($this->root);

        $this->assertFalse($paths->isPublicLayout());
        $this->assertSame($this->root . '/source', $paths->sourcePath());
        $this->assertSame($this->root . '/vendor/o3-shop/shop-ce', $paths->shopPackagePath());
    }
}
