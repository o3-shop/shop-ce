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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeLangCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\PackageScaffolder;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\FakeProcessRunner;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\TempProject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class MakeLangCommandTest extends TestCase
{
    private TempProject $project;

    protected function setUp(): void
    {
        $this->project = new TempProject();
        $app = $this->project->root . '/source/Application';
        $lang = "<?php\n\$sLangName = 'English';\n\$aLang = ['charset' => 'UTF-8', 'HELLO' => 'Hello'];\n";
        foreach (['translations/en/lang.php', 'translations/en/translit_lang.php', 'views/admin/en/lang.php',
                     'views/admin/en/help_lang.php', 'views/o3-theme/en/lang.php'] as $file) {
            is_dir($d = dirname("$app/$file")) || mkdir($d, 0777, true);
            file_put_contents("$app/$file", $lang);
        }
    }

    protected function tearDown(): void
    {
        $this->project->remove();
    }

    public function testCopiesTranslationsIntoLanguagePackModule(): void
    {
        $tester = new CommandTester(new MakeLangCommand(
            $this->project->paths(),
            new PackageScaffolder($this->project->paths(), new FakeProcessRunner(), fn () => ['composer'])
        ));

        $this->assertSame(0, $tester->execute(['code' => 'fr', '--theme' => 'o3-theme', '--no-require' => true]));

        $dir = $this->project->root . '/packages/local/lang-fr';
        foreach ([
            'Application/translations/fr/shop_lang.php',
            'Application/translations/fr/translit_lang.php',
            'Application/views/admin/fr/admin_lang.php',
            'Application/views/admin/fr/help_lang.php',
            'Application/translations/fr/theme_o3-theme_lang.php',
        ] as $file) {
            $this->assertFileExists("$dir/$file");
            $this->assertStringContainsString("\$sLangName = 'fr';", (string) file_get_contents("$dir/$file"));
            $this->assertStringContainsString("'HELLO' => 'Hello'", (string) file_get_contents("$dir/$file"));
        }
        $aModule = (static function (string $file): array {
            include $file;
            return $aModule;
        })("$dir/metadata.php");
        $this->assertSame('lang_fr', $aModule['id']);
        $this->assertStringContainsString('vendor/bin/o3 module:activate lang_fr', $tester->getDisplay());
        $this->assertStringContainsString('Master Settings', $tester->getDisplay());
    }

    public function testRejectsInvalidCode(): void
    {
        $tester = new CommandTester(new MakeLangCommand(
            $this->project->paths(),
            new PackageScaffolder($this->project->paths(), new FakeProcessRunner(), fn () => ['composer'])
        ));

        $this->assertSame(1, $tester->execute(['code' => '../x', '--no-require' => true]));
    }

    public function testMissingSourceLanguageFails(): void
    {
        $tester = new CommandTester(new MakeLangCommand(
            $this->project->paths(),
            new PackageScaffolder($this->project->paths(), new FakeProcessRunner(), fn () => ['composer'])
        ));

        $this->assertSame(1, $tester->execute(['code' => 'fr', '--from' => 'it', '--no-require' => true]));
        $this->assertStringContainsString("Language 'it' not found", $tester->getDisplay());
    }

    private function langTester(): CommandTester
    {
        return new CommandTester(new MakeLangCommand(
            $this->project->paths(),
            new PackageScaffolder($this->project->paths(), new FakeProcessRunner(), fn () => ['composer'])
        ));
    }

    public function testInvalidThemeIdFails(): void
    {
        $tester = $this->langTester();

        $this->assertSame(1, $tester->execute(['code' => 'fr', '--theme' => '../x', '--no-require' => true]));
        $this->assertDirectoryDoesNotExist($this->project->root . '/packages/local/lang-fr');
    }

    public function testThemeWithoutSourceLanguageFails(): void
    {
        $tester = $this->langTester();

        $this->assertSame(1, $tester->execute(['code' => 'fr', '--theme' => 'nope', '--no-require' => true]));
        $this->assertStringContainsString("Theme 'nope' has no 'en' translations", $tester->getDisplay());
    }

    public function testUppercaseCodeIsLowercased(): void
    {
        $this->assertSame(0, $this->langTester()->execute(['code' => 'FR', '--no-require' => true]));
        $this->assertDirectoryExists($this->project->root . '/packages/local/lang-fr');
    }
}
