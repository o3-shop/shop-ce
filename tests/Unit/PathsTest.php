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

namespace OxidEsales\EshopCommunity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * source/paths.php runs before the autoloader, both from vendor/ and from the legacy source/ copy,
 * which the composer plugin makes without Core/ and Internal/. Each case runs in its own PHP process
 * because the file defines constants.
 */
final class PathsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/o3-paths-' . uniqid();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testLegacyCopyWithoutInternalDirectoryIsTheLegacyLayout(): void
    {
        (new Filesystem())->copy(__DIR__ . '/../../source/paths.php', "{$this->root}/source/paths.php");

        $this->assertSame("legacy {$this->root}/source/", $this->layoutOf("{$this->root}/source/paths.php"));
    }

    public function testShopInVendorWithPublicDocrootIsThePublicLayout(): void
    {
        $shopSource = "{$this->root}/vendor/o3-shop/shop-ce/source";
        $fileSystem = new Filesystem();
        $fileSystem->copy(__DIR__ . '/../../source/paths.php', "$shopSource/paths.php");
        $fileSystem->copy(
            __DIR__ . '/../../source/Internal/Transition/Utility/PublicLayout.php',
            "$shopSource/Internal/Transition/Utility/PublicLayout.php"
        );
        $fileSystem->dumpFile("{$this->root}/public/index.php", '<?php');

        $this->assertSame("public {$this->root}/public/", $this->layoutOf("$shopSource/paths.php"));
    }

    private function layoutOf(string $pathsFile): string
    {
        $code = 'require ' . var_export($pathsFile, true) . '; echo (O3_PUBLIC_LAYOUT ? "public " : "legacy ") . OX_BASE_PATH;';

        return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
    }
}
