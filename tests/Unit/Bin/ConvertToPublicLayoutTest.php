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

use function O3\PublicLayoutConverter\composerTargets;
use function O3\PublicLayoutConverter\extendGitignore;
use function O3\PublicLayoutConverter\planConversion;
use function O3\PublicLayoutConverter\rewriteServiceImports;
use function O3\PublicLayoutConverter\setEnvValues;
use function O3\PublicLayoutConverter\unignoreLines;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

require_once __DIR__ . '/../../../bin/convert-to-public-layout.php';

/**
 * bin/convert-to-public-layout.php moves what belongs to the project out of a legacy source/ install;
 * Composer copies of the shop, themes and modules stay behind (they come back as links into vendor/).
 */
final class ConvertToPublicLayoutTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/o3-convert-' . uniqid();
        $fileSystem = new Filesystem();
        foreach ([
            'source/index.php', 'source/config.inc.php', 'source/bootstrap.custom.php', 'source/.htaccess',
            'source/log/oxideshop.log', 'source/out/pictures/master/a.jpg', 'source/out/media/m.pdf',
            'source/export/feed.csv', 'source/out/wave/src/main.css', 'source/out/my-child/src/child.css',
            'source/modules/functions.php',
            'source/modules/oe/gdproptin/metadata.php', 'source/modules/oe/mymodule/metadata.php',
            'source/modules/acme/shipping/metadata.php', 'source/modules/o3-shop/tinymce-editor/metadata.php',
            'source/Application/views/admin/de/cust_lang.php', 'source/Application/views/wave/tpl/x.tpl',
            'source/Application/views/my-child/tpl/x.tpl',
        ] as $file) {
            $fileSystem->dumpFile("{$this->root}/$file", 'x');
        }
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testReadsComposerTargetsOfModulesAndThemes(): void
    {
        $installed = ['packages' => [
            ['name' => 'o3-shop/gdpr-optin-module', 'type' => 'oxideshop-module', 'extra' => ['oxideshop' => ['target-directory' => 'oe/gdproptin']]],
            ['name' => 'acme/no-target', 'type' => 'oxideshop-module'],
            ['name' => 'o3-shop/wave-theme', 'type' => 'oxideshop-theme', 'extra' => ['oxideshop' => ['target-directory' => 'wave']]],
            ['name' => 'o3-shop/o3-theme', 'type' => 'o3shop-theme'],
            ['name' => 'symfony/yaml', 'type' => 'library'],
        ]];

        $this->assertSame(
            ['modules' => ['oe/gdproptin', 'acme/no-target'], 'themes' => ['wave', 'o3-theme']],
            composerTargets($installed)
        );
    }

    public function testMovesOnlyProjectFilesAndLeavesComposerCopiesBehind(): void
    {
        $targets = ['modules' => ['oe/gdproptin', 'o3-shop/tinymce-editor'], 'themes' => ['wave']];

        $plan = planConversion($this->root, $targets, '');

        $moves = array_map(
            fn (array $move) => substr($move[0], strlen($this->root) + 1) . ' -> ' . substr($move[1], strlen($this->root) + 1),
            $plan['moves']
        );
        sort($moves);
        $this->assertSame([
            'source/.htaccess -> public/.htaccess',
            'source/Application/views/my-child -> themes/my-child',
            'source/bootstrap.custom.php -> config/bootstrap.custom.php',
            'source/export -> public/export',
            'source/log/oxideshop.log -> var/log/oxideshop.log',
            'source/modules/acme -> modules/acme',
            'source/modules/functions.php -> modules/functions.php',
            'source/modules/oe/mymodule -> modules/oe/mymodule',
            'source/out/media -> public/out/media',
            'source/out/my-child -> public/out/my-child',
            'source/out/pictures -> public/out/pictures',
        ], $moves);
        $this->assertCount(1, $plan['manual']);
        $this->assertStringContainsString('source/Application/views/admin/de/cust_lang.php', $plan['manual'][0]);
    }

    public function testUnignoresOwnModulesAndThemes(): void
    {
        $plan = planConversion($this->root, ['modules' => ['oe/gdproptin', 'o3-shop/tinymce-editor'], 'themes' => ['wave']], '');

        $this->assertSame(['!/acme/', '!/functions.php', '!/oe/', '/oe/*', '!/oe/mymodule/'], $plan['gitignore']['modules']);
        $this->assertSame(['!/my-child/'], $plan['gitignore']['themes']);
    }

    public function testUnignoreLinesShareTheParentLines(): void
    {
        $this->assertSame(
            ['!/oe/', '/oe/*', '!/oe/one/', '!/oe/two/'],
            unignoreLines(['oe/one/', 'oe/two/'])
        );
    }

    public function testExtendsTheGitignoreOnlyWithMissingLines(): void
    {
        $file = $this->root . '/modules.gitignore';
        file_put_contents($file, "/*\n!/.gitignore\n!/acme/\n");

        $this->assertSame(
            "/*\n!/.gitignore\n!/acme/\n# own entries (convert-to-public-layout.php)\n!/tronet/\n",
            extendGitignore($file, '/nonexistent', ['!/acme/', '!/tronet/'])
        );
        $this->assertSame("/*\n!/.gitignore\n!/acme/\n", extendGitignore($file, '/nonexistent', ['!/acme/']));
    }

    public function testPointsEnvAtPublicAndVarTmp(): void
    {
        $env = "O3SHOP_CONF_DBHOST=db\nO3SHOP_CONF_SHOPDIR={$this->root}/source/\nO3SHOP_CONF_COMPILEDIR=\"{$this->root}/source/tmp/\"\n";

        $plan = planConversion($this->root, ['modules' => [], 'themes' => []], $env);

        $this->assertSame(
            "O3SHOP_CONF_DBHOST=db\nO3SHOP_CONF_SHOPDIR=\"{$this->root}/public/\"\nO3SHOP_CONF_COMPILEDIR=\"{$this->root}/var/tmp/\"\n",
            setEnvValues($env, $plan['env'])
        );
    }

    public function testPointsModuleServiceImportsAtModules(): void
    {
        $yaml = "imports:\n  -\n    resource: ../../source/modules/osc/paypal/services.yaml\n  -\n    resource: ../../config/own.yaml\n";

        $this->assertSame(
            "imports:\n  -\n    resource: ../../modules/osc/paypal/services.yaml\n  -\n    resource: ../../config/own.yaml\n",
            rewriteServiceImports($yaml)
        );
    }

    public function testKeepsACompileDirOutsideTheShop(): void
    {
        $plan = planConversion($this->root, ['modules' => [], 'themes' => []], "O3SHOP_CONF_COMPILEDIR=/var/cache/o3/\n");

        $this->assertArrayNotHasKey('O3SHOP_CONF_COMPILEDIR', $plan['env']);
    }
}
