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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeThemeCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\PackageScaffolder;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\FakeProcessRunner;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\TempProject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class MakeThemeCommandTest extends TestCase
{
    private TempProject $project;

    protected function setUp(): void
    {
        $this->project = new TempProject();
        $parent = $this->project->root . '/source/Application/views/o3-theme';
        mkdir($parent, 0777, true);
        file_put_contents("$parent/theme.php", "<?php\n\$aTheme = ['id' => 'o3-theme', 'version' => '2.0.0-beta1', 'templateEngine' => 'twig'];\n");
    }

    protected function tearDown(): void
    {
        $this->project->remove();
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new MakeThemeCommand(
            $this->project->paths(),
            new PackageScaffolder($this->project->paths(), new FakeProcessRunner(), fn () => ['composer'])
        ));
    }

    public function testScaffoldsChildTheme(): void
    {
        $tester = $this->tester();

        $this->assertSame(0, $tester->execute(['name' => 'acme/mytheme', '--no-require' => true]));

        $dir = $this->project->root . '/packages/acme/mytheme';
        $composer = json_decode((string) file_get_contents("$dir/composer.json"), true);
        $this->assertSame('oxideshop-theme', $composer['type']);
        $this->assertSame(['target-directory' => 'mytheme', 'assets-directory' => 'out'], $composer['extra']['oxideshop']);

        $aTheme = (static function (string $file): array {
            include $file;
            return $aTheme;
        })("$dir/theme.php");
        $this->assertSame('mytheme', $aTheme['id']);
        $this->assertSame('o3-theme', $aTheme['parentTheme']);
        $this->assertSame(['2.0.0-beta1'], $aTheme['parentVersions']);
        $this->assertSame('twig', $aTheme['templateEngine']);
        $this->assertFileExists("$dir/de/lang.php");
        $this->assertFileExists("$dir/en/lang.php");
        $this->assertFileExists("$dir/tpl/.gitkeep");
        $this->assertFileExists("$dir/out/.gitkeep");
        $this->assertStringContainsString('vendor/bin/o3 theme:activate mytheme', $tester->getDisplay());
    }

    public function testUnknownParentFails(): void
    {
        $tester = $this->tester();

        $this->assertSame(1, $tester->execute(['name' => 'acme/mytheme', '--parent' => 'nope', '--no-require' => true]));
        $this->assertStringContainsString("Parent theme 'nope' not found", $tester->getDisplay());
        $this->assertDirectoryDoesNotExist($this->project->root . '/packages/acme/mytheme');
    }

    public function testInvalidParentIdFails(): void
    {
        $tester = $this->tester();

        $this->assertSame(1, $tester->execute(['name' => 'acme/mytheme', '--parent' => '../x', '--no-require' => true]));
        $this->assertDirectoryDoesNotExist($this->project->root . '/packages/acme/mytheme');
    }
}
