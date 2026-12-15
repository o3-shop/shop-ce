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

use function O3\PublicLayoutConverter\addConsoleEntryPoint;
use function O3\PublicLayoutConverter\composerTargets;
use function O3\PublicLayoutConverter\configSettingsNotInEnv;
use function O3\PublicLayoutConverter\extendGitignore;
use function O3\PublicLayoutConverter\findBrokenRelativePaths;
use function O3\PublicLayoutConverter\findShopPathUsages;
use function O3\PublicLayoutConverter\moveAutoload;
use function O3\PublicLayoutConverter\ownCodeOutsidePackages;
use function O3\PublicLayoutConverter\packageName;
use function O3\PublicLayoutConverter\packagesOnDisk;
use function O3\PublicLayoutConverter\planConversion;
use function O3\PublicLayoutConverter\relativePath;
use function O3\PublicLayoutConverter\rewriteServiceImports;
use function O3\PublicLayoutConverter\setEnvValues;
use function O3\PublicLayoutConverter\writeKeepingMode;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

require_once __DIR__ . '/../../../bin/convert-to-public-layout.php';

/**
 * bin/convert-to-public-layout.php turns a legacy source/ install into the public layout: own modules,
 * themes and libraries become Composer path packages in packages/, everything generated leaves git.
 * The fixture follows a real shop (own modules with root autoload-dev entries, a shared library in source/).
 */
final class ConvertToPublicLayoutTest extends TestCase
{
    private string $root;

    private const INSTALLED = ['packages' => [
        ['name' => 'o3-shop/gdpr-optin-module', 'type' => 'oxideshop-module', 'extra' => ['oxideshop' => ['target-directory' => 'oe/gdproptin']]],
        ['name' => 'o3-shop/wave-theme', 'type' => 'oxideshop-theme', 'extra' => ['oxideshop' => ['target-directory' => 'wave']]],
    ]];

    private const COMPOSER = [
        'name' => 'acme/shop',
        'repositories' => ['tronet' => ['type' => 'composer', 'url' => 'https://registry.example']],
        'require' => ['o3-shop/shop-ce' => '^2.0'],
        'autoload' => ['psr-4' => ['Cronjobs\\' => 'cronjobs/', 'Dwa\\Gone\\' => 'source/modules/dwa/gone']],
        'autoload-dev' => ['psr-4' => [
            'Tronet\\Troseo\\' => './source/modules/tronet/troseo',
            'Tronet\\Common\\' => './source/tronet/common/',
            'Acme\\Mymodule\\' => 'source/modules/oe/mymodule/src/',
        ]],
    ];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/o3-convert-' . uniqid();
        $files = [
            'source/index.php' => 'x', '.env.dist' => 'template', 'vendor/o3-shop/shop-ce/source/Setup/.env.dist' => 'template', 'source/bootstrap.custom.php' => 'x', 'source/.htaccess' => 'custom rules',
            'source/robots.txt' => 'default robots', 'vendor/o3-shop/shop-ce/source/.htaccess' => 'default rules',
            'vendor/o3-shop/shop-ce/source/robots.txt' => 'default robots',
            'source/log/oxideshop.log' => 'x', 'source/out/pictures/master/a.jpg' => 'x', 'source/export/feed.csv' => 'x',
            'source/modules/functions.php' => 'x', 'source/modules/tronet/vendormetadata.php' => 'x',
            'source/modules/oe/gdproptin/metadata.php' => 'x', 'source/modules/oe/mymodule/metadata.php' => 'x',
            'source/modules/tronet/troseo/metadata.php' => 'x',
            'source/modules/tronet/troseo/Core/Events.php' => "<?php\n\$path = OX_BASE_PATH . 'Application/views';\n"
                . "\$pic = getShopBasePath() . 'out/pictures/master/x.jpg';\n\$data = getShopBasePath() . '../data/';\n"
                . "\$log = getShopBasePath() . 'log/import.log';\n",
            'source/payment-webhook.php' => "<?php\nrequire __DIR__ . '/bootstrap.php';\n",
            'source/config.inc.php.shop.dist' => 'x', 'source/config.inc.php' => 'x',
            'source/out/datenschutz/policy.pdf' => 'x', 'source/out/admin/x.css' => 'x',
            'vendor/o3-shop/shop-ce/source/out/admin/x.css' => 'x',
            'source/out/admin/img/our-logo.png' => 'x',
            'vendor/o3-shop/shop-ce/source/Application/views/admin/tpl/start.tpl' => 'shop',
            'source/Application/views/admin/tpl/start.tpl' => 'patched',
            'source/Application/views/admin/tpl/custom.tpl' => 'x',
            'vendor/o3-shop/shop-ce/source/bin/cron.php' => 'x', 'source/bin/cron.php' => 'x', 'source/bin/trocron.php' => 'x',
            'vendor/o3-shop/shop-ce/source/index.php' => 'x', 'source/tmp/smarty/x.php' => 'x',
            'source/modules/tronet/troseo/Core/Api.php' => "<?php\n\$url = \"/api/rest/v1/\$sResource/\$id\";\n",
            'cronjobs/import.php' => "<?php\n\$log = getShopBasePath() . 'log/cron.log';\n",
            'config/bootstrap.custom.php' => "<?php\nrequire __DIR__ . '/tronet/installTroLogger.php';\n",
            'source/modules/tronet/trotranslations/metadata.php' => 'x',
            'source/modules/tronet/trotranslations/composer.json' => '{"name": "tronet/trotranslations", "autoload": {"psr-4": {"Tronet\\\\Trotranslations\\\\": "./"}}}',
            'source/tronet/common/Helper.php' => 'x', 'source/legacy-script.php' => 'x',
            'source/.well-known/apple-developer-merchantid-domain-association' => 'x',
            'source/modules/functions.php.dist' => 'x', 'vendor/o3-shop/shop-ce/source/modules/functions.php.dist' => 'x',
            'source/Application/views/wave/tpl/x.tpl' => 'x', 'source/Application/views/my-child/theme.php' => 'x',
            'source/out/my-child/src/child.css' => 'x', 'source/out/wave/src/main.css' => 'x',
        ];
        foreach ($files as $file => $content) {
            (new Filesystem())->dumpFile("{$this->root}/$file", $content);
        }
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    private function plan(string $gitignore = "/vendor\n"): array
    {
        return planConversion($this->root, self::INSTALLED, self::COMPOSER, '', $gitignore, ['index.php', 'Application', 'out', 'Core', 'bin', 'tmp']);
    }

    private function relativeMoves(array $plan): array
    {
        $moves = array_map(
            fn (array $move) => substr($move[0], strlen($this->root) + 1) . ' -> ' . substr($move[1], strlen($this->root) + 1),
            $plan['moves']
        );
        sort($moves);

        return $moves;
    }

    private function file(array $plan, string $path): string
    {
        return $plan['files']["{$this->root}/$path"] ?? '';
    }

    public function testConsoleEntryPointIsCopiedOnceAndExecutable(): void
    {
        (new Filesystem())->dumpFile("{$this->root}/shop/o3", '#!/usr/bin/env php');

        $this->assertTrue(addConsoleEntryPoint($this->root, "{$this->root}/shop"));
        $this->assertFileExists("{$this->root}/o3");
        $this->assertTrue(is_executable("{$this->root}/o3"));
        $this->assertFalse(addConsoleEntryPoint($this->root, "{$this->root}/shop"));
    }

    public function testEmptyJsonObjectsSurviveInRootComposerJson(): void
    {
        $json = '{"name":"acme/shop","require":{"o3-shop/shop-ce":"^2.0"},"require-dev":{},"config":{"platform":{},"allow-plugins":{}},'
            . '"autoload":{"psr-4":{}},"extra":{"foo":{},"list":[]},"support":{}}';
        $plan = planConversion($this->root, self::INSTALLED, json_decode($json, true), '', "/vendor\n", ['index.php', 'Application', 'out', 'Core', 'bin', 'tmp'], json_decode($json));

        $written = json_decode($this->file($plan, 'composer.json'));
        $this->assertInstanceOf(\stdClass::class, $written->{'require-dev'});
        $this->assertInstanceOf(\stdClass::class, $written->config->platform);
        $this->assertInstanceOf(\stdClass::class, $written->config->{'allow-plugins'});
        // moveAutoload drops an empty autoload section; what stays must not become a list
        $this->assertIsNotArray($written->autoload->{'psr-4'} ?? null);
        $this->assertInstanceOf(\stdClass::class, $written->extra->foo);
        $this->assertSame([], $written->extra->list);
        $this->assertInstanceOf(\stdClass::class, $written->support);
    }

    public function testOwnCodeBecomesPackagesAndComposerCopiesStayBehind(): void
    {
        $this->assertSame([
            '.env.dist -> source/project-root.env.dist',
            'source/.htaccess -> public/.htaccess',
            'source/.well-known -> public/.well-known',
            'source/Application/views/my-child -> packages/local/my-child',
            'source/bootstrap.custom.php -> config/bootstrap.custom.php',
            'source/export -> public/export',
            'source/legacy-script.php -> public/legacy-script.php',
            'source/log/oxideshop.log -> var/log/oxideshop.log',
            'source/modules/oe/mymodule -> packages/oe/mymodule',
            'source/modules/tronet/troseo -> packages/tronet/troseo',
            'source/modules/tronet/trotranslations -> packages/tronet/trotranslations',
            'source/out/datenschutz -> public/out/datenschutz',
            'source/out/my-child -> packages/local/my-child/out',
            'source/out/pictures -> public/out/pictures',
            'source/payment-webhook.php -> public/payment-webhook.php',
            'source/robots.txt -> public/robots.txt',
            'source/tronet -> packages/local/tronet',
        ], $this->relativeMoves($this->plan()));
    }

    public function testNamesConfigSettingsThatAreNotReadAnyMoreWithoutTheirValues(): void
    {
        $fileSystem = new Filesystem();
        $fileSystem->dumpFile("{$this->root}/core.php", "<?php\n\$this->dbType = \$o3Env('O3SHOP_CONF_DBTYPE', 'pdo_mysql');\n"
            . "\$this->sLogLevel = \$o3Env('O3SHOP_CONF_LOG_LEVEL', 'error');\n"
            . "\$this->blUseRightsRoles = \$o3Env('O3SHOP_CONF_USERIGHTSROLES', 3, 'int');\n"
            . "\$this->dbPwd = \$o3Env('O3SHOP_CONF_DBPWD', '<dbPwd>');\n"
            . "\$this->aRobots = \$o3Env(\n    'O3SHOP_CONF_ROBOTS',\n    ['googlebot', 'crawl'],\n    'list'\n);\n"
            . "\$o3Optional = [\n    'sConfigKey' => 'O3SHOP_CONF_CONFIGKEY',\n];\n");
        $fileSystem->dumpFile("{$this->root}/project.php", "<?php\n\$this->dbType = 'pdo_mysql';\n\$this->sLogLevel = 'debug';\n"
            . "\$this->blUseRightsRoles = 0;\n\$this->dbPwd = \$_ENV['O3SHOP_CONF_DBPWD'];\n\$this->toscaUrl = 'https://secret.example/x';\n"
            . "\$this->aRobots = ['mybot'];\n\$this->sConfigKey = 'k';\n");

        $findings = configSettingsNotInEnv("{$this->root}/project.php", "{$this->root}/core.php");

        $this->assertSame([
            "setting 'sLogLevel' has a fixed value there: set it in .env as O3SHOP_CONF_LOG_LEVEL.",
            "setting 'blUseRightsRoles' has a fixed value there: set it in .env as O3SHOP_CONF_USERIGHTSROLES.",
            "setting 'toscaUrl' is not read any more: set it in .env as O3SHOP_CONF_toscaUrl (exact name).",
            "setting 'aRobots' has a fixed value there: set it in .env as O3SHOP_CONF_ROBOTS.",
            "setting 'sConfigKey' has a fixed value there: set it in .env as O3SHOP_CONF_CONFIGKEY.",
        ], $findings);
        $this->assertStringNotContainsString('secret.example', implode("\n", $findings), 'values are never printed');
    }

    public function testAnAdaptedEnvTemplateStaysInTheProject(): void
    {
        file_put_contents("{$this->root}/.env.dist", 'adapted');

        $this->assertNotContains('.env.dist -> source/project-root.env.dist', $this->relativeMoves($this->plan()));
    }

    public function testModulePackageGetsItsAutoloadFromTheRootComposerJson(): void
    {
        $package = json_decode($this->file($this->plan(), 'packages/tronet/troseo/composer.json'), true);

        $this->assertSame([
            'name' => 'tronet/troseo',
            'type' => 'oxideshop-module',
            'autoload' => ['psr-4' => ['Tronet\\Troseo\\' => '']],
            'extra' => ['oxideshop' => ['target-directory' => 'tronet/troseo']],
        ], $package);

        $mymodule = json_decode($this->file($this->plan(), 'packages/oe/mymodule/composer.json'), true);
        $this->assertSame(['psr-4' => ['Acme\\Mymodule\\' => 'src/']], $mymodule['autoload']);
        $this->assertSame('oe/mymodule', $mymodule['extra']['oxideshop']['target-directory']);
    }

    public function testAnExistingModuleComposerJsonIsKeptAndCompleted(): void
    {
        $package = json_decode($this->file($this->plan(), 'packages/tronet/trotranslations/composer.json'), true);

        $this->assertSame('tronet/trotranslations', $package['name']);
        $this->assertSame(['psr-4' => ['Tronet\\Trotranslations\\' => './']], $package['autoload']);
        $this->assertSame('oxideshop-module', $package['type']);
        $this->assertSame('tronet/trotranslations', $package['extra']['oxideshop']['target-directory']);
    }

    public function testAutoloadedDirectoryInSourceBecomesALibraryAndThemesThemePackages(): void
    {
        $plan = $this->plan();

        $library = json_decode($this->file($plan, 'packages/local/tronet/composer.json'), true);
        $this->assertSame('library', $library['type']);
        $this->assertSame(['psr-4' => ['Tronet\\Common\\' => 'common/']], $library['autoload']);

        $theme = json_decode($this->file($plan, 'packages/local/my-child/composer.json'), true);
        $this->assertSame('oxideshop-theme', $theme['type']);
        $this->assertSame(['target-directory' => 'my-child', 'assets-directory' => 'out'], $theme['extra']['oxideshop']);
    }

    public function testRootComposerJsonRequiresThePackagesAndLosesTheirAutoload(): void
    {
        $root = json_decode($this->file($this->plan(), 'composer.json'), true);

        $this->assertSame('public', $root['extra']['oxideshop']['layout']);
        $this->assertSame(['type' => 'path', 'url' => 'packages/*/*'], $root['repositories']['packages']);
        $this->assertSame(['packages', 'tronet'], array_keys($root['repositories']), 'own packages win over registries');
        $this->assertSame('https://registry.example', $root['repositories']['tronet']['url']);
        foreach (['oe/mymodule', 'tronet/troseo', 'tronet/trotranslations', 'local/my-child', 'local/tronet'] as $name) {
            $this->assertSame('@dev', $root['require'][$name], $name);
        }
        $this->assertArrayNotHasKey('autoload-dev', $root);
        $this->assertSame(['Cronjobs\\' => 'cronjobs/', 'Dwa\\Gone\\' => 'source/modules/dwa/gone'], $root['autoload']['psr-4']);
    }

    public function testPlansModuleLinksSoServiceImportsStayValid(): void
    {
        $links = $this->plan()['links'];

        $this->assertSame("{$this->root}/vendor/o3-shop/gdpr-optin-module", $links["{$this->root}/var/modules/oe/gdproptin"]);
        $this->assertSame("{$this->root}/packages/tronet/troseo", $links["{$this->root}/var/modules/tronet/troseo"]);
        $this->assertSame('../../../packages/tronet/troseo', relativePath("{$this->root}/var/modules/tronet", "{$this->root}/packages/tronet/troseo"));
        $this->assertSame('../../vendor/o3-shop/x', relativePath('/p/modules/oe', '/p/vendor/o3-shop/x'));
    }

    public function testNextStepListsThePackagesOnDisk(): void
    {
        (new Filesystem())->dumpFile("{$this->root}/packages/tronet/troseo/composer.json", '{"name": "tronet/troseo"}');
        (new Filesystem())->dumpFile("{$this->root}/packages/local/tronet/composer.json", '{"name": "local/tronet"}');

        $this->assertSame(['local/tronet', 'tronet/troseo'], packagesOnDisk($this->root));
    }

    public function testListsWhatItCannotPlace(): void
    {
        $manual = implode("\n", $this->plan()['manual']);

        $this->assertStringContainsString('source/modules/functions.php: not a module, stays in the backup (move its code into config/bootstrap.custom.php)', $manual);
        $this->assertStringContainsString('source/modules/tronet/vendormetadata.php', $manual);
        $this->assertStringContainsString('source/config.inc.php.shop.dist: old configuration file', $manual);
        $this->assertStringContainsString('source/config.inc.php: old configuration file', $manual);
        $this->assertStringNotContainsString('legacy-script.php', $manual, 'own docroot files move to public/');
        $this->assertStringContainsString("'source/modules/dwa/gone' points into source/", $manual);
        $this->assertStringNotContainsString('functions.php.dist', $manual, 'ships with the shop');
        $this->assertStringNotContainsString('.well-known', $manual);
        $this->assertStringContainsString('source/bin/trocron.php: your file inside a shop directory', $manual);
        $this->assertStringContainsString('source/Application/views/admin/tpl/custom.tpl: admin customisation', $manual);
        $this->assertStringContainsString('source/Application/views/admin/tpl/start.tpl: admin customisation', $manual);
        $this->assertStringContainsString('source/out/admin/img/our-logo.png: admin customisation', $manual);
        $this->assertStringNotContainsString('source/bin/cron.php', $manual, 'unchanged shop file');
        $this->assertStringNotContainsString('source/tmp/', $manual, 'caches are skipped');
        $this->assertStringNotContainsString('datenschutz', $manual, 'moved to public/out/, not left behind');
    }

    public function testGitignoreKeepsGeneratedFilesOutAndChangedDocrootFilesIn(): void
    {
        $gitignore = $this->file($this->plan(), '.gitignore');

        $this->assertStringStartsWith("/vendor\n\n# O3-Shop public layout", $gitignore);
        foreach (['/public/*', '/var/', '/.env', '!/public/.htaccess', '!/public/payment-webhook.php', '!/public/out/datenschutz'] as $line) {
            $this->assertContains($line, explode("\n", $gitignore), $line);
        }
        $this->assertNotContains('!/public/robots.txt', explode("\n", $gitignore), 'unchanged shop default');
        $this->assertSame($gitignore, extendGitignore($gitignore, ['!/public/.htaccess']), 'nothing added twice');
    }

    public function testGeneratedGitignoreWorksWithGit(): void
    {
        $repo = $this->root . '/repo';
        $fileSystem = new Filesystem();
        $fileSystem->dumpFile("$repo/.gitignore", $this->file($this->plan(), '.gitignore'));
        foreach ([
            'public/out/pictures/master/a.jpg', 'public/out/datenschutz/policy.pdf', 'public/payment-webhook.php',
            'public/.well-known/apple-developer-merchantid-domain-association', 'public/.htaccess', 'public/robots.txt',
            'public/index.php', 'var/modules/tronet/x/metadata.php', 'var/themes/wave/theme.php', 'var/log/oxideshop.log',
            '.env', 'packages/tronet/troseo/metadata.php', 'config/bootstrap.custom.php',
        ] as $file) {
            $fileSystem->dumpFile("$repo/$file", 'x');
        }
        shell_exec('git -C ' . escapeshellarg($repo) . ' init -q 2>&1');

        $ignored = fn (string $path) => trim((string) shell_exec(
            'git -C ' . escapeshellarg($repo) . ' check-ignore -q ' . escapeshellarg($path) . ' && echo ignored || echo tracked'
        ));

        foreach ([
            'public/out/datenschutz/policy.pdf', 'public/payment-webhook.php', 'public/.htaccess',
            'public/.well-known/apple-developer-merchantid-domain-association',
            'packages/tronet/troseo/metadata.php', 'config/bootstrap.custom.php',
        ] as $path) {
            $this->assertSame('tracked', $ignored($path), $path);
        }
        foreach ([
            'public/out/pictures/master/a.jpg', 'public/robots.txt', 'public/index.php', 'var/modules/tronet/x/metadata.php',
            'var/themes/wave/theme.php', 'var/log/oxideshop.log', '.env',
        ] as $path) {
            $this->assertSame('ignored', $ignored($path), $path);
        }
    }

    public function testWritesReadOnlyFilesAndKeepsTheirMode(): void
    {
        $file = $this->root . '/readonly.env';
        file_put_contents($file, 'old');
        chmod($file, 0444);

        $this->assertTrue(writeKeepingMode($file, 'new'));

        $this->assertStringEqualsFile($file, 'new');
        clearstatcache();
        $this->assertSame(0444, fileperms($file) & 0777);
    }

    public function testFindsRelativePathsThatMovedFilesNoLongerReach(): void
    {
        $files = [
            '.environment' => 'DEV',
            'source/bootstrap.custom.php' => "<?php\nrequire_once (__DIR__ . '/tronet/install.php');\n",
            'source/tronet/install.php' => "<?php\nrequire __DIR__ . '/src/Logger.php';\n",
            'source/tronet/src/Logger.php' => "<?php\n\$env = __DIR__ . '/../../../.environment';\n\$gone = __DIR__ . '/../../../nothing-here';\n",
        ];
        foreach ($files as $path => $content) {
            (new Filesystem())->dumpFile("$this->root/$path", $content);
        }

        $this->assertSame(
            [
                "config/bootstrap.custom.php:2: require_once (__DIR__ . '/tronet/install.php'); (pointed to source/tronet/install.php, now to config/tronet/install.php)",
                "packages/local/tronet/src/Logger.php:2: \$env = __DIR__ . '/../../../.environment'; (pointed to .environment, now to packages/.environment)",
            ],
            findBrokenRelativePaths($this->root, [
                ["$this->root/source/bootstrap.custom.php", "$this->root/config/bootstrap.custom.php"],
                ["$this->root/source/tronet", "$this->root/packages/local/tronet"],
            ]),
            'paths inside the moved package still work; missing targets are not reported'
        );
    }

    public function testFindsCodeThatBuildsPathsIntoTheShop(): void
    {
        $this->assertSame(
            [
                "source/modules/tronet/troseo/Core/Events.php:2: \$path = OX_BASE_PATH . 'Application/views';",
                "source/modules/tronet/troseo/Core/Events.php:5: \$log = getShopBasePath() . 'log/import.log';",
            ],
            findShopPathUsages($this->root . '/source/modules/tronet', $this->root),
            'out/ and ../ from the base path still work'
        );
        $this->assertSame(
            ["source/payment-webhook.php:2: require __DIR__ . '/bootstrap.php';"],
            findShopPathUsages($this->root . '/source/payment-webhook.php', $this->root)
        );
        $this->assertSame(
            ["cronjobs/import.php:2: \$log = getShopBasePath() . 'log/cron.log';"],
            ownCodeOutsidePackages($this->root),
            'own code outside source/ is scanned too; vendor/, source/ and config/ (scanned on its own) are not'
        );
        $this->assertSame(
            ["config/bootstrap.custom.php:2: require __DIR__ . '/tronet/installTroLogger.php';"],
            findShopPathUsages($this->root . '/config', $this->root, true),
            'a moved file breaks paths built from its own location'
        );
        $this->assertSame([], findShopPathUsages($this->root . '/config', $this->root), 'not reported for code that stays');
    }

    public function testReadsComposerTargets(): void
    {
        $this->assertSame(['modules' => ['oe/gdproptin'], 'themes' => ['wave']], composerTargets(self::INSTALLED));
    }

    public function testPackageNames(): void
    {
        $this->assertSame('tronet/troseo', packageName('tronet/troseo'));
        $this->assertSame('local/my-child', packageName('My Child'));
        $this->assertSame('local/tronet', packageName('tronet'));
    }

    public function testMovesClassmapListEntries(): void
    {
        [$root, $autoload] = moveAutoload(
            ['autoload' => ['classmap' => ['source/modules/a/b/lib/', 'other/']]],
            'source/modules/a/b'
        );

        $this->assertSame(['classmap' => ['lib/']], $autoload);
        $this->assertSame(['autoload' => ['classmap' => ['other/']]], $root);
    }

    public function testPointsEnvAtPublicAndVarTmp(): void
    {
        $env = "O3SHOP_CONF_DBHOST=db\nO3SHOP_CONF_SHOPDIR={$this->root}/source/\nO3SHOP_CONF_COMPILEDIR=\"{$this->root}/source/tmp/\"\n";

        $plan = planConversion($this->root, self::INSTALLED, self::COMPOSER, $env, '', []);

        $this->assertSame(
            "O3SHOP_CONF_DBHOST=db\nO3SHOP_CONF_SHOPDIR=\"{$this->root}/public/\"\nO3SHOP_CONF_COMPILEDIR=\"{$this->root}/var/tmp/\"\n",
            setEnvValues($env, $plan['env'])
        );
    }

    public function testKeepsContainerPathsInEnvAndOnlySwapsTheSourcePart(): void
    {
        $env = "O3SHOP_CONF_SHOPDIR=\"/var/www/html/source\"\nO3SHOP_CONF_COMPILEDIR=/var/www/html/source/tmp # cache\n";

        $plan = planConversion($this->root, self::INSTALLED, self::COMPOSER, $env, '', []);

        $this->assertSame(
            ['O3SHOP_CONF_SHOPDIR' => '/var/www/html/public/', 'O3SHOP_CONF_COMPILEDIR' => '/var/www/html/var/tmp/'],
            $plan['env']
        );
    }

    public function testPointsModuleServiceImportsAtModules(): void
    {
        $this->assertSame(
            "resource: ../modules/osc/paypal/services.yaml\n",
            rewriteServiceImports("resource: ../../source/modules/osc/paypal/services.yaml\n")
        );
    }
}
