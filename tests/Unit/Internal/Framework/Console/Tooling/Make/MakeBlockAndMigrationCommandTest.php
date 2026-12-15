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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\Make;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeBlockCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeMigrationCommand;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\TempProject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class MakeBlockAndMigrationCommandTest extends TestCase
{
    private const TEMPLATE = 'page/details/inc/productmain.tpl';
    private const BLOCK = 'details_productmain_title';

    private TempProject $project;
    private string $module;

    protected function setUp(): void
    {
        $this->project = new TempProject();
        $this->module = $this->project->root . '/packages/acme/hello';
        mkdir($this->module, 0777, true);
        file_put_contents("$this->module/composer.json", json_encode(['autoload' => ['psr-4' => ['Acme\\Hello\\' => 'src/']]]));
    }

    protected function tearDown(): void
    {
        $this->project->remove();
    }

    private function metadata(string $blocks): void
    {
        file_put_contents("$this->module/metadata.php", "<?php\n\n\$sMetadataVersion = '2.1';\n\n\$aModule = [\n    'id'     => 'acme_hello',\n$blocks];\n");
    }

    private function block(string $module = 'acme_hello', string $block = self::BLOCK): CommandTester
    {
        $tester = new CommandTester(new MakeBlockCommand($this->project->paths()));
        $tester->execute(['module' => $module, 'template' => self::TEMPLATE, 'block' => $block]);

        return $tester;
    }

    /** @return list<array<string, string>> */
    private function blocks(): array
    {
        return $this->aModule()['blocks'] ?? [];
    }

    /** @return iterable<string, array{string}> */
    public static function metadataShapes(): iterable
    {
        yield 'empty blocks array' => ["    'blocks' => [],\n    'settings' => [],\n"];
        yield 'filled blocks array' => ["    'blocks' => [\n        ['template' => 'a.tpl', 'block' => 'b', 'file' => '/x.tpl'],\n    ],\n"];
        yield 'no blocks key' => ["    'title'  => 'Hello', // keep me\n"];
        yield 'long array syntax' => ["    'blocks' => array(\n        array('template' => 'a.tpl', 'block' => 'b', 'file' => '/x.tpl')\n    )\n"];
    }

    /** @dataProvider metadataShapes */
    public function testCreatesBlockAndRegistersIt(string $shape): void
    {
        $this->metadata($shape);
        $before = count($this->blocks());

        $tester = $this->block();

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $file = "$this->module/Application/views/blocks/page/details/inc/details_productmain_title.tpl";
        $this->assertSame("[{\$smarty.block.parent}]\n", file_get_contents($file));
        $blocks = $this->blocks();
        $this->assertCount($before + 1, $blocks);
        $this->assertSame([
            'template' => self::TEMPLATE,
            'block' => self::BLOCK,
            'file' => '/Application/views/blocks/page/details/inc/details_productmain_title.tpl',
        ], end($blocks));
        $this->assertSame('acme_hello', $this->aModule()['id']);
    }

    /** @return array<string, mixed> */
    private function aModule(): array
    {
        return (static function (string $file): array {
            include $file;
            return $aModule;
        })("$this->module/metadata.php");
    }

    public function testKeepsCommentsAndOtherKeys(): void
    {
        $this->metadata("    'title'  => 'Hello', // keep me\n");

        $this->block();

        $this->assertStringContainsString("'title'  => 'Hello', // keep me", (string) file_get_contents("$this->module/metadata.php"));
    }

    public function testResolvesModuleByPackageName(): void
    {
        $this->metadata("    'blocks' => [],\n");

        $this->assertSame(0, $this->block('acme/hello')->getStatusCode());
    }

    public function testRefusesUnknownModule(): void
    {
        $tester = $this->block('nope');

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString("Module 'nope' not found", $tester->getDisplay());
    }

    public function testRefusesExistingFile(): void
    {
        $this->metadata("    'blocks' => [],\n");
        $file = "$this->module/Application/views/blocks/page/details/inc/details_productmain_title.tpl";
        mkdir(dirname($file), 0777, true);
        file_put_contents($file, 'mine');

        $tester = $this->block();

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('already exists', $tester->getDisplay());
        $this->assertSame('mine', file_get_contents($file));
        $this->assertSame([], $this->blocks());
    }

    public function testRefusesAlreadyRegisteredBlock(): void
    {
        $this->metadata("    'blocks' => [['template' => '" . self::TEMPLATE . "', 'block' => '" . self::BLOCK . "', 'file' => '/elsewhere.tpl']],\n");

        $tester = $this->block();

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('already registered', $tester->getDisplay());
        $this->assertFileDoesNotExist("$this->module/Application");
    }

    public function testRefusesUnsafeNames(): void
    {
        $this->metadata('');
        $tester = new CommandTester(new MakeBlockCommand($this->project->paths()));

        $this->assertSame(1, $tester->execute(['module' => 'acme_hello', 'template' => '../x.tpl', 'block' => 'b']));
        $this->assertSame(1, $tester->execute(['module' => 'acme_hello', 'template' => 'a.tpl', 'block' => 'b/../c']));
    }

    public function testUneditableMetadataStillWritesTemplateAndPrintsEntry(): void
    {
        $this->metadata("    'blocks' => array_merge([]),\n");
        $original = (string) file_get_contents("$this->module/metadata.php");

        $tester = $this->block();

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertSame($original, file_get_contents("$this->module/metadata.php"));
        $this->assertFileExists("$this->module/Application/views/blocks/page/details/inc/details_productmain_title.tpl");
        $this->assertStringContainsString("'block' => 'details_productmain_title',", $tester->getDisplay());
    }

    public function testCreatesMigrationAndConfig(): void
    {
        $this->metadata('');
        $tester = new CommandTester(new MakeMigrationCommand($this->project->paths()));

        $this->assertSame(0, $tester->execute(['module' => 'acme_hello']), $tester->getDisplay());

        $config = (string) file_get_contents("$this->module/migration/migrations.yml");
        $this->assertStringContainsString("migrations_namespace: Acme\\Hello\\Migrations\n", $config);
        $this->assertStringContainsString("table_name: acme_hello_migrations\n", $config);
        $this->assertStringContainsString("migrations_directory: data\n", $config);
        $files = glob("$this->module/migration/data/Version*.php");
        $this->assertCount(1, $files);
        $code = (string) file_get_contents($files[0]);
        $this->assertStringContainsString('namespace Acme\Hello\Migrations;', $code);
        $this->assertStringContainsString('final class ' . basename($files[0], '.php') . ' extends AbstractMigration', $code);
        token_get_all($code, TOKEN_PARSE);
    }

    public function testMigrationKeepsExistingConfig(): void
    {
        $this->metadata('');
        mkdir("$this->module/migration");
        file_put_contents("$this->module/migration/migrations.yml", "name: x\nmigrations_namespace: Foo\\Bar\ntable_name: foo\nmigrations_directory: data\n");
        $tester = new CommandTester(new MakeMigrationCommand($this->project->paths()));

        $this->assertSame(0, $tester->execute(['module' => 'acme/hello']));

        $this->assertStringContainsString('namespace Foo\Bar;', (string) file_get_contents(glob("$this->module/migration/data/Version*.php")[0]));
        $this->assertStringContainsString('name: x', (string) file_get_contents("$this->module/migration/migrations.yml"));
    }

    public function testMigrationRefusesUnknownModule(): void
    {
        $tester = new CommandTester(new MakeMigrationCommand($this->project->paths()));

        $this->assertSame(1, $tester->execute(['module' => 'nope']));
    }

    private function entryFor(string $block): string
    {
        return "['template' => 't.tpl', 'block' => '$block', 'file' => '/$block.tpl'],";
    }

    public function testStringInterpolationBeforeBlocksKeepsExistingBlocks(): void
    {
        $this->metadata("    'description' => \"Version \${v}\",\n    'blocks' => [\n        " . $this->entryFor('b1') . "\n        " . $this->entryFor('b2') . "\n    ],\n");
        file_put_contents("$this->module/metadata.php", "<?php\n\$v = 1;\n" . substr((string) file_get_contents("$this->module/metadata.php"), 6));
        $level = error_reporting(E_ALL & ~E_DEPRECATED);

        try {
            $tester = $this->block();
        } finally {
            error_reporting($level);
        }

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertSame(['b1', 'b2', self::BLOCK], array_column($this->blocks(), 'block'));
    }

    public function testRefusesToWriteMetadataWhenALaterAssignmentOverridesBlocks(): void
    {
        $this->metadata("    'blocks' => [],\n");
        file_put_contents("$this->module/metadata.php", file_get_contents("$this->module/metadata.php") . "\$aModule['blocks'] = [" . $this->entryFor('b1') . "];\n");
        $original = (string) file_get_contents("$this->module/metadata.php");

        $tester = $this->block();

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertSame($original, file_get_contents("$this->module/metadata.php"));
        $this->assertStringContainsString("'block' => 'details_productmain_title',", $tester->getDisplay());
        $this->assertStringContainsString('module:install-configuration', $tester->getDisplay());
    }

    public function testBlocksAsAValueIsNotTheKey(): void
    {
        $this->metadata("    'description' => 'blocks',\n    'blocks' => [],\n");

        $this->assertSame(0, $this->block()->getStatusCode());
        $this->assertCount(1, $this->blocks());
    }

    public function testKeepsCrLfLineEndings(): void
    {
        $this->metadata("    'blocks' => [],\n");
        file_put_contents("$this->module/metadata.php", str_replace("\n", "\r\n", (string) file_get_contents("$this->module/metadata.php")));

        $this->assertSame(0, $this->block()->getStatusCode());

        $this->assertSame(0, preg_match('/(?<!\r)\n/', (string) file_get_contents("$this->module/metadata.php")));
        $this->assertCount(1, $this->blocks());
    }

    public function testPrintsHowToMakeTheBlockEffective(): void
    {
        $this->metadata("    'blocks' => [],\n");

        $display = $this->block()->getDisplay();

        $this->assertStringContainsString('composer reinstall acme/hello', $display);
        $this->assertStringContainsString('module:install-configuration source/modules/acme/hello', $display);
        $this->assertStringContainsString('module:activate acme_hello', $display);
    }

    public function testRejectsTrailingNewlineInBlockName(): void
    {
        $this->metadata('');

        $this->assertSame(1, $this->block('acme_hello', "b\n")->getStatusCode());
    }

    public function testReportsAmbiguousModule(): void
    {
        $this->metadata('');
        mkdir($this->project->root . '/packages/other/hello', 0777, true);
        file_put_contents($this->project->root . '/packages/other/hello/metadata.php', "<?php\n\$aModule = ['id' => 'other_hello'];\n");

        $tester = $this->block('hello');

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('ambiguous', $tester->getDisplay());
    }

    public function testPackagesWinOverInstalledCopy(): void
    {
        $this->metadata('');
        $copy = $this->project->root . '/source/modules/acme/hello';
        mkdir($copy, 0777, true);
        copy("$this->module/metadata.php", "$copy/metadata.php");

        $this->assertSame(0, $this->block('acme/hello')->getStatusCode());
        $this->assertFileDoesNotExist("$copy/Application");
    }

    public function testBrokenMetadataOfOtherModuleDoesNotBreakIdLookup(): void
    {
        $this->metadata('');
        mkdir($this->project->root . '/packages/other/broken', 0777, true);
        file_put_contents($this->project->root . '/packages/other/broken/metadata.php', "<?php\nthrow new \\RuntimeException('x');\n");

        $this->assertSame(0, $this->block()->getStatusCode());
    }

    public function testMigrationHonoursMigrationsDirectoryAndPrintsNextSteps(): void
    {
        $this->metadata('');
        mkdir("$this->module/migration");
        file_put_contents("$this->module/migration/migrations.yml", "name: x\nmigrations_namespace: 'Foo\\Bar'\ntable_name: foo\nmigrations_directory: versions\n");
        $tester = new CommandTester(new MakeMigrationCommand($this->project->paths()));

        $this->assertSame(0, $tester->execute(['module' => 'acme/hello']));

        $this->assertCount(1, glob("$this->module/migration/versions/Version*.php"));
        $this->assertStringContainsString('namespace Foo\Bar;', (string) file_get_contents(glob("$this->module/migration/versions/Version*.php")[0]));
        $this->assertStringContainsString('oe-eshop-db_migrate migrations:migrate', $tester->getDisplay());
        $this->assertStringContainsString('module:install-configuration', $tester->getDisplay());
    }

    public function testMigrationRefusesEscapingDirectory(): void
    {
        $this->metadata('');
        mkdir("$this->module/migration");
        file_put_contents("$this->module/migration/migrations.yml", "migrations_namespace: Foo\nmigrations_directory: ../../x\n");
        $tester = new CommandTester(new MakeMigrationCommand($this->project->paths()));

        $this->assertSame(1, $tester->execute(['module' => 'acme/hello']));
    }

    public function testMetadataDeclaringFunctionAndClassWorksAndLeavesNoTempFiles(): void
    {
        $this->metadata("    'blocks' => [],\n");
        file_put_contents(
            "$this->module/metadata.php",
            file_get_contents("$this->module/metadata.php") . "function acmeHelper() {}\nclass AcmeHelper {}\necho 'noise';\n"
        );
        $tester = $this->block();

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertCount(1, $this->blocks());
        $this->assertSame([], glob("$this->module/.o3meta*") ?: []);
        $this->assertSame(0, $this->block('acme_hello', 'other')->getStatusCode());
    }

    public function testMetadataUsingDirAndRelativeIncludeIsEdited(): void
    {
        file_put_contents("$this->module/lang.php", "<?php\nreturn ['a' => 1];\n");
        $this->metadata("    'settings' => require __DIR__ . '/lang.php',\n    'path' => __FILE__,\n    'blocks' => [],\n");

        $tester = $this->block();

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertCount(1, $this->blocks());
        $this->assertSame([], glob("$this->module/.o3meta*") ?: []);
    }

    public function testBracketsInsideStringsAreNotStructure(): void
    {
        $this->metadata("    'description' => \"[\$v]\",\n    'blocks' => [],\n");
        file_put_contents("$this->module/metadata.php", "<?php\n\$v = 1;\n" . substr((string) file_get_contents("$this->module/metadata.php"), 6));

        $this->assertSame(0, $this->block()->getStatusCode());
        $this->assertCount(1, $this->blocks());
    }

    public function testMigrationDerivesValidNamespaceFromHyphenatedId(): void
    {
        unlink("$this->module/composer.json");
        file_put_contents("$this->module/metadata.php", "<?php\n\$sMetadataVersion = '2.1';\n\$aModule = ['id' => 'acme-hello'];\n");
        $tester = new CommandTester(new MakeMigrationCommand($this->project->paths()));

        $this->assertSame(0, $tester->execute(['module' => 'acme-hello']), $tester->getDisplay());

        $this->assertStringContainsString("migrations_namespace: AcmeHello\\Migrations\n", (string) file_get_contents("$this->module/migration/migrations.yml"));
        $files = glob("$this->module/migration/data/Version*.php");
        token_get_all((string) file_get_contents($files[0]), TOKEN_PARSE);
    }

    public function testMigrationRefusesIdThatYieldsNoValidNamespace(): void
    {
        unlink("$this->module/composer.json");
        file_put_contents("$this->module/metadata.php", "<?php\n\$sMetadataVersion = '2.1';\n\$aModule = ['id' => '1acme'];\n");
        $tester = new CommandTester(new MakeMigrationCommand($this->project->paths()));

        $this->assertSame(1, $tester->execute(['module' => '1acme']));

        $this->assertStringContainsString('Cannot derive a valid PHP namespace', $tester->getDisplay());
        $this->assertFileDoesNotExist("$this->module/migration");
    }

    public function testBlockFailsWhenTheTemplateCannotBeWritten(): void
    {
        $this->metadata("    'blocks' => [],\n");
        file_put_contents("$this->module/Application", 'not a directory');

        $tester = $this->block();

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('Could not create the directory', $tester->getDisplay());
        $this->assertSame([], $this->blocks());
    }

    public function testMigrationFailsWhenTheFilesCannotBeWritten(): void
    {
        $this->metadata('');
        file_put_contents("$this->module/migration", 'not a directory');
        $tester = new CommandTester(new MakeMigrationCommand($this->project->paths()));

        $this->assertSame(1, $tester->execute(['module' => 'acme_hello']));

        $this->assertStringContainsString('Could not create the directory', $tester->getDisplay());
        $this->assertStringNotContainsString('Created', $tester->getDisplay());
    }

    public function testRefusesComposerCopyOfAPackage(): void
    {
        $this->metadata('');
        file_put_contents("$this->module/composer.json", json_encode(['name' => 'acme/hello']));
        $copy = $this->project->root . '/source/modules/acme/hello';
        mkdir($copy, 0777, true);
        copy("$this->module/metadata.php", "$copy/metadata.php");
        copy("$this->module/composer.json", "$copy/composer.json");
        mkdir($this->project->root . '/vendor/acme/hello', 0777, true);
        (new \Symfony\Component\Filesystem\Filesystem())->remove($this->module);

        $tester = $this->block('acme/hello');

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString("installed by Composer from 'acme/hello'", $tester->getDisplay());
        $this->assertFileDoesNotExist("$copy/Application");
    }

    public function testEditsHandMadeModuleInModulesDirectoryWithoutReinstall(): void
    {
        $this->metadata("    'blocks' => [],\n");
        $dir = $this->project->root . '/source/modules/acme/hand';
        mkdir($dir, 0777, true);
        copy("$this->module/metadata.php", "$dir/metadata.php");
        (new \Symfony\Component\Filesystem\Filesystem())->remove($this->module);

        $tester = $this->block('acme/hand');

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertFileExists("$dir/Application/views/blocks/page/details/inc/details_productmain_title.tpl");
        $this->assertStringContainsString('module:install-configuration source/modules/acme/hand', $tester->getDisplay());
        $this->assertStringNotContainsString('composer reinstall', $tester->getDisplay());
    }

    public function testPublicLayoutNextStepsUseVarModules(): void
    {
        $this->metadata("    'blocks' => [],\n");
        mkdir($this->project->root . '/vendor/o3-shop/shop-ce/source', 0777, true);
        mkdir($this->project->root . '/public');
        touch($this->project->root . '/public/index.php');

        $display = $this->block()->getDisplay();

        $this->assertStringContainsString('module:install-configuration var/modules/acme/hello', $display);
        $this->assertStringNotContainsString('composer reinstall', $display);
    }
}
