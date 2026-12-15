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
use function O3\PublicLayoutConverter\applyFixes;
use function O3\PublicLayoutConverter\bootShop;
use function O3\PublicLayoutConverter\composerTargets;
use function O3\PublicLayoutConverter\configSettingsNotInEnv;
use function O3\PublicLayoutConverter\conversionReport;
use function O3\PublicLayoutConverter\extendGitignore;
use function O3\PublicLayoutConverter\findShopPathUsages;
use function O3\PublicLayoutConverter\fixDiff;
use function O3\PublicLayoutConverter\moveAutoload;
use function O3\PublicLayoutConverter\ownCodeOutsidePackages;
use function O3\PublicLayoutConverter\packageName;
use function O3\PublicLayoutConverter\packagesOnDisk;
use function O3\PublicLayoutConverter\planConversion;
use function O3\PublicLayoutConverter\projectFiles;
use function O3\PublicLayoutConverter\relativeExpressions;
use function O3\PublicLayoutConverter\relativePath;
use function O3\PublicLayoutConverter\relativePathFindings;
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

    private function dump(array $files, ?string $root = null): void
    {
        foreach ($files as $path => $content) {
            (new Filesystem())->dumpFile(($root ?? $this->root) . "/$path", $content);
        }
    }

    /** "SEVERITY file:line -> fix" per finding. */
    private function brief(array $findings): array
    {
        return array_map(
            fn (array $finding): string => "{$finding['severity']} {$finding['file']}:{$finding['line']} -> " . ($finding['fix'] ?? '-'),
            array_values($findings)
        );
    }

    /** The field case: bootstrap.custom.php moves to config/, the library it requires to packages/local/. */
    private function dumpTronetLogger(): void
    {
        $this->dump([
            '.environment' => 'DEV',
            'source/bootstrap.custom.php' => "<?php\n// the tronet logger\nrequire_once __DIR__ . '/tronet/installTroLogger.php';\n",
            'source/tronet/installTroLogger.php' => "<?php\nrequire_once __DIR__ . '/SafeDetectEnvironment.php';\n",
            'source/tronet/SafeDetectEnvironment.php' => "<?php\n\$env = dirname(__DIR__, 2) . '/.environment';\n"
                . "\$log = __DIR__ . '/../log/oxideshop.log';\n",
        ]);
        (new Filesystem())->remove("{$this->root}/config");
    }

    private function runScript(string $arguments, ?string $root = null): array
    {
        exec(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../../bin/convert-to-public-layout.php')
                . ' --root=' . escapeshellarg($root ?? $this->root) . " $arguments 2>&1",
            $output,
            $exitCode
        );

        return [$exitCode, implode("\n", $output)];
    }

    /** composer.json, installed.json and a fake shop bootstrap that loads config/bootstrap.custom.php like the real one. */
    private function dumpRunnableInstall(): void
    {
        $this->dump([
            'composer.json' => json_encode(self::COMPOSER),
            'vendor/composer/installed.json' => json_encode(self::INSTALLED),
            'vendor/o3-shop/shop-ce/dist/public/index.php' => '<?php',
            'vendor/o3-shop/shop-ce/source/bootstrap.php' => "<?php\nrequire dirname(__DIR__, 4) . '/config/bootstrap.custom.php';\n",
        ]);
    }

    public function testBootstrapRequireIntoAMovedLibraryIsABlockerThroughTheWiringMainUses(): void
    {
        $this->dumpTronetLogger();

        $findings = conversionReport($this->root, $this->plan()['moves'])['findings'];

        $blocker = array_values(array_filter($findings, fn (array $f) => $f['file'] === 'config/bootstrap.custom.php'))[0] ?? null;
        $this->assertNotNull($blocker, 'files moving to config/ are resolved too, not only those moving to packages/');
        $this->assertSame('BLOCKER', $blocker['severity']);
        $this->assertSame(3, $blocker['line'], 'the comment line before it does not count');
        $this->assertSame('source/tronet/installTroLogger.php  (moved to packages/local/tronet/)', $blocker['was']);
        $this->assertSame('config/tronet/installTroLogger.php  (does not exist)', $blocker['now']);
        $this->assertSame("__DIR__ . '/../packages/local/tronet/installTroLogger.php'", $blocker['fix']);
    }

    public function testAFileRequiredFromOutsideTheProjectIsReportedButNeverRewritten(): void
    {
        $shared = dirname($this->root) . '/o3-shared-' . uniqid();
        $common = "<?php\nrequire __DIR__ . '/../" . basename($this->root) . "/source/tronet/a.php';\n";
        try {
            $this->dump(['common.php' => $common], $shared);
            $this->dump([
                'source/bootstrap.custom.php' => "<?php\nrequire __DIR__ . '/../../" . basename($shared) . "/common.php';\n",
                'source/tronet/a.php' => '<?php',
            ]);

            $findings = array_values(array_filter(
                conversionReport($this->root, $this->plan()['moves'])['findings'],
                fn (array $f) => $f['source'] === "$shared/common.php"
            ));

            $this->assertCount(1, $findings, 'reported for manual review');
            $this->assertSame('BLOCKER', $findings[0]['severity']);
            $this->assertNull($findings[0]['replacement'], 'not below the project root: --fix leaves it alone');
            applyFixes($findings);
            $this->assertSame($common, file_get_contents("$shared/common.php"));
        } finally {
            (new Filesystem())->remove($shared);
        }
    }

    public function testUnguardedTopLevelPathsInBootstrapCodeAreBlockers(): void
    {
        $this->dumpTronetLogger();
        $this->dump(['source/modules/tronet/troseo/Core/Paths.php' => "<?php\n\$log = __DIR__ . '/../../../../log/import.log';\n"]);

        $findings = $this->brief(array_filter(
            conversionReport($this->root, $this->plan()['moves'])['findings'],
            fn (array $f) => !str_starts_with($f['file'], 'public/')
        ));
        sort($findings);

        $this->assertSame(
            [
                "BLOCKER config/bootstrap.custom.php:3 -> __DIR__ . '/../packages/local/tronet/installTroLogger.php'",
                "BLOCKER packages/local/tronet/SafeDetectEnvironment.php:2 -> dirname(__DIR__, 2) . '/../.environment'",
                "BLOCKER packages/local/tronet/SafeDetectEnvironment.php:3 -> __DIR__ . '/../../../var/log/oxideshop.log'",
                "WRONG TARGET packages/tronet/troseo/Core/Paths.php:2 -> __DIR__ . '/../../../../var/log/import.log'",
            ],
            $findings,
            'value paths in a file reached from bootstrap.custom.php break the boot too (field case); source/log is var/log'
        );

        $this->dump([
            'source/bootstrap.custom.php' => "<?php\nrequire __DIR__ . '/tronet/a.php';\ninclude __DIR__ . '/tronet/b.php';\n"
                . "if (is_readable(__DIR__ . '/tronet/c.php')) {\n    require __DIR__ . '/tronet/c.php';\n}\n"
                . "define('TRO_LOG', __DIR__ . '/tronet/log.txt');\nfunction tro() {\n    require_once __DIR__ . '/tronet/d.php';\n}\n"
                . "if (PHP_SAPI === 'cli') {\n    require_once __DIR__ . '/tronet/e.php';\n}\n"
                . "\$f = fn () => __DIR__ . '/tronet/f.php';\nif (is_dir(__DIR__ . '/tronet')) {\n    \$g = __DIR__ . '/tronet';\n}\n",
            'source/tronet/a.php' => '<?php', 'source/tronet/b.php' => '<?php', 'source/tronet/c.php' => '<?php',
            'source/tronet/log.txt' => '', 'source/tronet/d.php' => '<?php', 'source/tronet/e.php' => '<?php', 'source/tronet/f.php' => '<?php',
        ]);
        $findings = array_map(
            fn (array $f) => "{$f['severity']} {$f['line']}",
            array_filter(
                conversionReport($this->root, $this->plan()['moves'])['findings'],
                fn (array $f) => $f['file'] === 'config/bootstrap.custom.php'
            )
        );

        $this->assertSame(
            ['BLOCKER 2', 'BLOCKER 3', 'WRONG TARGET 4', 'WRONG TARGET 5', 'BLOCKER 7', 'WRONG TARGET 9', 'BLOCKER 12',
                'WRONG TARGET 14', 'WRONG TARGET 15', 'WRONG TARGET 16'],
            array_values($findings),
            'top level (also in an if block): blocker for require, include and define(); guarded (is_readable, is_dir) '
            . 'or in a function or arrow function body: wrong target'
        );
    }

    public function testAGuardOnlyCountsInItsOwnScopeAndANeverExistingOptionalFileIsIgnored(): void
    {
        $this->dumpTronetLogger();
        $this->dump(['source/bootstrap.custom.php' => "<?php\nfunction probe() {\n    return file_exists(__DIR__ . '/tronet/installTroLogger.php');\n}\n"
            . "require_once __DIR__ . '/tronet/installTroLogger.php';\n"
            . "\$opt = __DIR__ . '/bootstrap.local.php';\nif (is_file(\$opt)) {\n    include \$opt;\n}\n"]);

        $this->assertSame(
            [
                "WRONG TARGET config/bootstrap.custom.php:3 -> __DIR__ . '/../packages/local/tronet/installTroLogger.php'",
                "BLOCKER config/bootstrap.custom.php:5 -> __DIR__ . '/../packages/local/tronet/installTroLogger.php'",
            ],
            $this->brief(array_filter(
                conversionReport($this->root, $this->plan()['moves'])['findings'],
                fn (array $f) => $f['file'] === 'config/bootstrap.custom.php'
            )),
            'a file_exists() inside a function does not guard the top-level require; bootstrap.local.php never existed'
        );
    }

    public function testForceConvertsButExitsWithThreeAndTheHintOnlyOffersWhatHelps(): void
    {
        $this->dumpTronetLogger();
        $this->dumpRunnableInstall();
        file_put_contents("{$this->root}/source/bootstrap.custom.php", "require __DIR__ . '/modules/functions.php';\n", FILE_APPEND);

        [$exitCode, $output] = $this->runScript('--fix');

        $this->assertSame(3, $exitCode, $output);
        $this->assertStringContainsString('1 BLOCKER(s) above break the bootstrap, composer update may fail: fix them in source/, or add --force', $output);
        $this->assertDirectoryExists("{$this->root}/source");

        [$exitCode, $output] = $this->runScript('--fix --force');

        $this->assertSame(3, $exitCode, $output);
        $this->assertStringContainsString("fixed config/bootstrap.custom.php:3: __DIR__ . '/../packages/local/tronet/installTroLogger.php'", $output);
        $this->assertStringEndsWith('1 BLOCKER(s) left: the shop will not boot until they are fixed; fix them, then run "convert-to-public-layout.php --check".', $output);
    }

    public function testFixLeavesPathsIntoASkippedMoveAlone(): void
    {
        $this->dumpTronetLogger();
        $this->dumpRunnableInstall();
        $this->dump(['packages/local/tronet/other.php' => '<?php']);

        [$exitCode, $output] = $this->runScript('--fix');

        $this->assertSame(3, $exitCode, $output);
        $this->assertStringContainsString('skipped, target exists: packages/local/tronet', $output);
        $this->assertStringEqualsFile("{$this->root}/config/bootstrap.custom.php", "<?php\n// the tronet logger\nrequire_once __DIR__ . '/tronet/installTroLogger.php';\n");
    }

    public function testOwnScriptsThatStayAreResolvedToo(): void
    {
        $this->dump([
            'vendor/o3-shop/shop-ce/source/bootstrap.php' => '<?php',
            'cron/job.php' => "<?php\nrequire __DIR__ . '/../source/bootstrap.php';\n\$log = __DIR__ . '/../source/log/x.log';\n"
                . "if (is_file(__DIR__ . '/../source/optional.php')) { include __DIR__ . '/../source/optional.php'; }\n"
                . "\$gone = __DIR__ . '/../nowhere/x.log';\n",
        ]);

        $report = conversionReport($this->root, $this->plan()['moves']);

        $this->assertSame(
            [
                "WRONG TARGET cron/job.php:2 -> __DIR__ . '/../vendor/o3-shop/shop-ce/source/bootstrap.php'",
                "WRONG TARGET cron/job.php:3 -> __DIR__ . '/../var/log/x.log'",
            ],
            $this->brief(array_filter($report['findings'], fn (array $f) => str_starts_with($f['file'], 'cron/'))),
            'a guarded optional file that never existed, and a path that pointed nowhere before, are not reported'
        );
        $this->assertSame([], array_filter($report['review'], fn (array $hit) => str_starts_with($hit['file'], 'cron/')));
    }

    public function testRootTestsDirectoryIsScanned(): void
    {
        $this->dump([
            'vendor/o3-shop/shop-ce/source/bootstrap.php' => '<?php',
            'tests/bootstrap.php' => "<?php\nrequire __DIR__ . '/../source/bootstrap.php';\n",
        ]);

        $report = conversionReport($this->root, $this->plan()['moves']);

        $this->assertSame(
            ["WRONG TARGET tests/bootstrap.php:2 -> __DIR__ . '/../vendor/o3-shop/shop-ce/source/bootstrap.php'"],
            $this->brief(array_filter($report['findings'], fn (array $f) => str_starts_with($f['file'], 'tests/')))
        );
    }

    public function testFindsRelativePathsThatMovedFilesNoLongerReach(): void
    {
        $this->dump([
            '.environment' => 'DEV',
            'source/bootstrap.custom.php' => "<?php\nrequire_once (__DIR__ . '/tronet/install.php');\n",
            'source/tronet/install.php' => "<?php\nrequire __DIR__ . '/src/Logger.php';\n",
            'source/tronet/src/Logger.php' => "<?php\n\$env = __DIR__ . '/../../../.environment';\n\$gone = __DIR__ . '/../../../nothing/here';\n",
        ]);

        $this->assertSame(
            [
                "BLOCKER config/bootstrap.custom.php:2 -> __DIR__ . '/../packages/local/tronet/install.php'",
                "BLOCKER packages/local/tronet/src/Logger.php:2 -> __DIR__ . '/../../../../.environment'",
            ],
            $this->brief(relativePathFindings($this->root, [
                ["$this->root/source/bootstrap.custom.php", "$this->root/config/bootstrap.custom.php"],
                ["$this->root/source/tronet", "$this->root/packages/local/tronet"],
            ])),
            'paths inside the moved package still work; targets that did not exist before are not reported'
        );
    }

    public function testAShopFileRequiredFromAMovedScriptPointsAtTheShopInVendor(): void
    {
        $this->dump(['vendor/o3-shop/shop-ce/source/bootstrap.php' => '<?php']);

        $this->assertSame(
            ["WRONG TARGET public/payment-webhook.php:2 -> __DIR__ . '/../vendor/o3-shop/shop-ce/source/bootstrap.php'"],
            $this->brief(conversionReport($this->root, $this->plan()['moves'])['findings'])
        );
    }

    public function testResolvesDirnameVariantsAndSkipsComments(): void
    {
        $expressions = relativeExpressions(
            "<?php\n// require __DIR__ . '/commented.php';\n/** __DIR__ . '/doc' */\n"
            . "require_once dirname(__DIR__, 3) . '/a.php';\n\$b = dirname(__FILE__) . \"/b/\";\n"
            . "\$c = dirname(__DIR__) . '/c';\n\$d = __DIR__ . \$x . '/d';\n\$e = __DIR__ . DIRECTORY_SEPARATOR . 'e';\n"
            . "include dirname(dirname(__FILE__), 2) . '/f';\n\$g = __DIR__ . 'g';\n"
        );

        $this->assertSame(
            [
                [4, '/a.php', 3, 'require', "dirname(__DIR__, 3) . '/a.php'"],
                [5, '/b/', 0, null, 'dirname(__FILE__) . "/b/"'],
                [6, '/c', 1, null, "dirname(__DIR__) . '/c'"],
                [8, '/e', 0, null, "__DIR__ . DIRECTORY_SEPARATOR . 'e'"],
                [9, '/f', 2, 'include', "dirname(dirname(__FILE__), 2) . '/f'"],
            ],
            array_map(fn (array $e) => [$e['line'], $e['suffix'], $e['up'], $e['require'], $e['expression']], $expressions),
            'variables and a literal without a leading slash are not resolved'
        );
    }

    public function testReviewSkipsCommentsBareBasePathsAndLinesAlreadyReported(): void
    {
        $this->dumpTronetLogger();
        $this->dump([
            'source/modules/tronet/troseo/Core/Noise.php' => "<?php\n/**\n * Reads source/config.inc.php and getShopBasePath() . 'log/'\n */\n"
                . "// require 'source/bootstrap.php';\n# getShopBasePath() . 'tmp/x'\n\$base = getShopBasePath();\n"
                . "\$dir = Registry::getConfig()->getConfigParam('sShopDir');\n\$tmp = getShopBasePath() . 'tmp/cache/';\n"
                . "require_once getShopBasePath() . '../source/bootstrap.php';\ninclude __DIR__ . '/inc.php';\n"
                . "\$shop = '/vendor/o3-shop/shop-ce/source/bootstrap.php';\n",
            'source/modules/tronet/troseo/Core/inc.php' => '<?php',
        ]);

        $review = array_map(
            fn (array $hit) => "{$hit['kind']} {$hit['file']}:{$hit['line']}",
            conversionReport($this->root, $this->plan()['moves'])['review']
        );
        sort($review);

        $this->assertSame([
            'basepath packages/tronet/troseo/Core/Events.php:2',
            'bootstrap packages/tronet/troseo/Core/Noise.php:10',
            'logtmp cronjobs/import.php:2',
            'logtmp packages/tronet/troseo/Core/Events.php:5',
            'logtmp packages/tronet/troseo/Core/Noise.php:9',
        ], $review, 'bootstrap.custom.php:3 and payment-webhook.php:2 are findings, not review');
    }

    public function testDryRunEndsWithTheBlockersAndExitsWithThree(): void
    {
        $this->dumpTronetLogger();
        $this->dumpRunnableInstall();

        [$exitCode, $output] = $this->runScript('--dry-run');

        $this->assertSame(3, $exitCode, $output);
        $this->assertMatchesRegularExpression('/\n3 blockers, 1 wrong target, 3 to review$/', $output);
        $this->assertGreaterThan(strpos($output, "\nWRONG TARGET:"), strpos($output, "\nBLOCKER:"));
        $this->assertGreaterThan(strpos($output, "\nREVIEW:"), strpos($output, "\nWRONG TARGET:"));
        $this->assertStringContainsString(
            "  config/bootstrap.custom.php:3: require_once __DIR__ . '/tronet/installTroLogger.php';\n"
            . "    was: source/tronet/installTroLogger.php  (moved to packages/local/tronet/)\n"
            . "    now: config/tronet/installTroLogger.php  (does not exist)\n"
            . "    fix: __DIR__ . '/../packages/local/tronet/installTroLogger.php'",
            $output
        );
        $this->assertStringContainsString("  writes getShopBasePath().'log|tmp/' (2 in 2 files): ", $output);
        $this->assertDirectoryExists("{$this->root}/source");

        [$exitCode, $output] = $this->runScript('--dry-run --fix');

        $this->assertSame(0, $exitCode, 'every blocker has a mechanical fix');
        $this->assertSame([1, '--check only reports'], [$this->runScript('--check --fix')[0], substr($this->runScript('--check --fix')[1], 7, 20)]);
        $this->assertStringContainsString(
            "    - require_once __DIR__ . '/tronet/installTroLogger.php';\n"
            . "    + require_once __DIR__ . '/../packages/local/tronet/installTroLogger.php';",
            $output
        );
        $this->assertStringEqualsFile("{$this->root}/source/bootstrap.custom.php", "<?php\n// the tronet logger\nrequire_once __DIR__ . '/tronet/installTroLogger.php';\n");
    }

    public function testConversionRefusesBlockersUnlessFixedAndThenBoots(): void
    {
        $this->dumpTronetLogger();
        $this->dumpRunnableInstall();

        [$exitCode, $output] = $this->runScript('');

        $this->assertSame(3, $exitCode, $output);
        $this->assertStringContainsString('3 BLOCKER(s) above break the bootstrap', $output);
        $this->assertDirectoryExists("{$this->root}/source", 'nothing changed');

        [$exitCode, $output] = $this->runScript('--fix');

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString("fixed config/bootstrap.custom.php:3: __DIR__ . '/../packages/local/tronet/installTroLogger.php'", $output);
        $this->assertStringEqualsFile(
            "{$this->root}/packages/local/tronet/SafeDetectEnvironment.php",
            "<?php\n\$env = dirname(__DIR__, 2) . '/../.environment';\n\$log = __DIR__ . '/../../../var/log/oxideshop.log';\n"
        );
        $this->assertStringContainsString('0 blockers, 0 wrong targets', $output);
        $this->assertStringEndsWith('Boot check: the shop bootstrap with config/bootstrap.custom.php runs.', $output);
    }

    public function testRealRunExitsWithThreeWhenFixCouldNotRewriteABlocker(): void
    {
        $this->dumpTronetLogger();
        $this->dumpRunnableInstall();
        $this->dump(['config/bootstrap.custom.php' => "<?php\n// already there: the move is skipped, so --fix cannot touch it\n"
            . "require_once __DIR__ . '/tronet/installTroLogger.php';\n"]);

        [$exitCode, $output] = $this->runScript('--fix');

        $this->assertSame(3, $exitCode, $output);
        $this->assertStringContainsString('skipped, target exists: config/bootstrap.custom.php', $output);
        $this->assertStringContainsString('1 blocker, 0 wrong targets', $output);
    }

    public function testBootCheckRunsInTheRootAndTimesOut(): void
    {
        $this->dump(['vendor/o3-shop/shop-ce/source/bootstrap.php' => "<?php\nif (getcwd() !== dirname(__DIR__, 4)) { exit(1); }\n"]);
        $this->assertNull(bootShop($this->root));

        $this->dump(['vendor/o3-shop/shop-ce/source/bootstrap.php' => "<?php\nsleep(20);\n"]);
        $started = microtime(true);
        $this->assertSame('boot check timed out after 1 s', bootShop($this->root, 1));
        $this->assertLessThan(5, microtime(true) - $started);
    }

    public function testOneEntryPerLineAndAFullDiffForMultiLineExpressions(): void
    {
        $this->dumpTronetLogger();
        $this->dumpRunnableInstall();
        $this->dump(['source/bootstrap.custom.php' => "<?php\n\$a = [__DIR__ . '/tronet/a', __DIR__ . '/tronet/a'];\n"
            . "require_once __DIR__\n    . '/tronet/installTroLogger.php';\n"]);

        $diff = fixDiff(conversionReport($this->root, $this->plan()['moves'])['findings']);

        $this->assertSame([
            '  config/bootstrap.custom.php:2',
            "    - \$a = [__DIR__ . '/tronet/a', __DIR__ . '/tronet/a'];",
            "    + \$a = [__DIR__ . '/../packages/local/tronet/a', __DIR__ . '/../packages/local/tronet/a'];",
            '  config/bootstrap.custom.php:3',
            '    - require_once __DIR__',
            "    - . '/tronet/installTroLogger.php';",
            '    + require_once __DIR__',
            "    + . '/../packages/local/tronet/installTroLogger.php';",
        ], array_slice($diff, 0, 8));
        $this->assertMatchesRegularExpression('/\n4 blockers, 1 wrong target, \d+ to review$/', $this->runScript('--dry-run')[1], 'lines, not paths');
    }

    public function testFixRewritesOnlyLiteralsAndKeepsTheFileParseable(): void
    {
        (new Filesystem())->remove("{$this->root}/config");
        $code = "<?php\n\$a = __DIR__ . '/../shared/a.php'; \$b = dirname(__DIR__) . '/shared/b/';\n"
            . "\$c = __DIR__ . \$name;\n\$d = __DIR__ . DIRECTORY_SEPARATOR . '../shared/d.php';\n\$e = __DIR__ . \"/\$sub/e.php\";\n";
        $this->dump(['source/lib/x/run.php' => $code, 'source/lib/shared/a.php' => 'a', 'source/lib/shared/b/c' => 'c', 'source/lib/shared/d.php' => 'd']);
        symlink('run.php', "$this->root/source/lib/x/linked.php");
        $this->assertSame(["$this->root/source/lib/x/run.php"], projectFiles("$this->root/source/lib/x"), 'symlinks are skipped');
        $moves = [["$this->root/source/lib/x", "$this->root/packages/local/x"], ["$this->root/source/lib/shared", "$this->root/packages/local/shared"]];
        $findings = relativePathFindings($this->root, $moves);
        $this->assertCount(0, $findings, 'both move along: nothing to fix');

        $moves[1][1] = "$this->root/shared";
        $findings = relativePathFindings($this->root, $moves);
        $this->assertCount(3, $findings);
        (new Filesystem())->rename("$this->root/source/lib/x", "$this->root/packages/local/x");

        $this->assertSame([], applyFixes($findings));

        $fixed = (string) file_get_contents("$this->root/packages/local/x/run.php");
        $this->assertSame(
            "<?php\n\$a = __DIR__ . '/../../../shared/a.php'; \$b = dirname(__DIR__) . '/../../shared/b/';\n"
            . "\$c = __DIR__ . \$name;\n\$d = __DIR__ . DIRECTORY_SEPARATOR . '../../../shared/d.php';\n\$e = __DIR__ . \"/\$sub/e.php\";\n",
            $fixed
        );
        $this->assertIsArray(token_get_all($fixed, TOKEN_PARSE));
        $this->assertCount(3, applyFixes($findings), 'text changed since: left alone');
    }

    public function testCheckReportsDanglingPathsAndTheFirstFatalOfTheBoot(): void
    {
        (new Filesystem())->remove(["{$this->root}/source", "{$this->root}/config"]);
        $this->dumpRunnableInstall();
        $this->dump([
            'public/index.php' => '<?php',
            'config/bootstrap.custom.php' => "<?php\n// require __DIR__ . '/gone.php';\nrequire __DIR__ . '/tronet/installTroLogger.php';\n"
                . "if (file_exists(__DIR__ . '/local.php')) {\n    include __DIR__ . '/local.php';\n}\n",
            'packages/local/lib/a.php' => "<?php\nrequire __DIR__ . '/missing.php';\n\$log = __DIR__ . '/../../../var/log/x.log';\n",
            'var/log/.keep' => '',
        ]);

        [$exitCode, $output] = $this->runScript('--check');

        $this->assertSame(3, $exitCode, $output);
        $this->assertStringContainsString('BLOCKER: breaks the bootstrap (code that runs when', $output);
        $this->assertStringNotContainsString('local.php', $output, 'a guarded optional include may be missing');
        $this->assertStringContainsString("  config/bootstrap.custom.php:3: require __DIR__ . '/tronet/installTroLogger.php';\n"
            . '    now: config/tronet/installTroLogger.php  (does not exist)', $output);
        $this->assertStringContainsString('packages/local/lib/a.php:2', $output);
        $this->assertStringNotContainsString('gone.php', $output);
        $this->assertStringContainsString('1 blocker, 1 wrong target', $output);
        $this->assertMatchesRegularExpression('#Boot check FAILED: .*Fatal error: .*installTroLogger\.php.* in config/bootstrap\.custom\.php( on line |:)3#', $output);

        $this->dump(['config/bootstrap.custom.php' => "<?php\n"]);
        $this->assertNull(bootShop($this->root));
        $this->assertSame(0, $this->runScript('--check')[0], 'a wrong target outside the bootstrap is no blocker');
    }

    public function testFindsCodeThatBuildsPathsIntoTheShop(): void
    {
        $hits = fn (array $hits) => array_map(
            fn (array $hit) => substr($hit['file'], strlen($this->root) + 1) . ":{$hit['line']} {$hit['kind']}",
            $hits
        );
        $this->assertSame(
            ['source/modules/tronet/troseo/Core/Events.php:2 basepath', 'source/modules/tronet/troseo/Core/Events.php:5 logtmp'],
            $hits(findShopPathUsages($this->root . '/source/modules/tronet')),
            'out/ and ../ from the base path still work'
        );
        $this->assertSame(
            ['cronjobs/import.php:2 logtmp'],
            $hits(ownCodeOutsidePackages($this->root)),
            'own code outside source/ is scanned too; vendor/, source/ and config/ (scanned on its own) are not'
        );
        $this->dump(['config/tool.php' => "<?php\n\$x = __DIR__ . DIRECTORY_SEPARATOR . \$name;\n"]);
        $this->assertSame(
            ['config/tool.php:2 own'],
            $hits(findShopPathUsages($this->root . '/config', true)),
            'a moved file breaks paths built from its own location; resolvable ones are findings instead'
        );
        $this->assertSame([], findShopPathUsages($this->root . '/config'), 'not reported for code that stays');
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
