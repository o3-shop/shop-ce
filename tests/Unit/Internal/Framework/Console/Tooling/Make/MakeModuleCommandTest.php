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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeModuleCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\PackageScaffolder;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\FakeProcessRunner;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\TempProject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class MakeModuleCommandTest extends TestCase
{
    private TempProject $project;

    protected function setUp(): void
    {
        $this->project = new TempProject();
    }

    protected function tearDown(): void
    {
        $this->project->remove();
    }

    public function testNoRequireNextStepSaysToRequireFirst(): void
    {
        $tester = new CommandTester(new MakeModuleCommand(
            new PackageScaffolder($this->project->paths(), new FakeProcessRunner(), fn () => ['composer'])
        ));
        $tester->execute(['name' => 'acme/hello', '--no-require' => true]);

        $this->assertStringContainsString('Next: run composer require acme/hello:@dev, then vendor/bin/o3 module:activate acme_hello', $tester->getDisplay());
    }

    public function testScaffoldsModule(): void
    {
        $tester = new CommandTester(new MakeModuleCommand(
            new PackageScaffolder($this->project->paths(), new FakeProcessRunner(), fn () => ['composer'])
        ));

        $this->assertSame(0, $tester->execute(['name' => 'acme/hello-world', '--no-require' => true]));

        $dir = $this->project->root . '/packages/acme/hello-world';
        $composer = json_decode((string) file_get_contents("$dir/composer.json"), true);
        $this->assertSame('oxideshop-module', $composer['type']);
        $this->assertSame(['Acme\\HelloWorld\\' => 'src/'], $composer['autoload']['psr-4']);
        $this->assertSame('acme/hello-world', $composer['extra']['oxideshop']['target-directory']);

        $aModule = (static function (string $file): array {
            include $file;
            return $aModule;
        })("$dir/metadata.php");
        $this->assertSame('acme_hello_world', $aModule['id']);
        $this->assertSame('Hello World', $aModule['title']);

        foreach (['de', 'en'] as $lang) {
            $this->assertFileExists("$dir/Application/translations/$lang/acme_hello_world_lang.php");
            $this->assertFileExists("$dir/Application/views/admin/$lang/acme_hello_world_admin_lang.php");
        }
        $this->assertFileExists("$dir/services.yaml");
        $this->assertFileExists("$dir/src/.gitkeep");
        $this->assertStringContainsString('vendor/bin/o3 module:activate acme_hello_world', $tester->getDisplay());

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, '.php')) {
                exec(PHP_BINARY . ' -l ' . escapeshellarg((string) $file), $out, $code);
                $this->assertSame(0, $code, (string) $file);
            }
        }
    }

    public function testNamespaceOption(): void
    {
        $tester = new CommandTester(new MakeModuleCommand(
            new PackageScaffolder($this->project->paths(), new FakeProcessRunner(), fn () => ['composer'])
        ));
        $tester->execute(['name' => 'acme/hello', '--namespace' => 'Acme\\Shop\\Hello', '--no-require' => true]);

        $composer = json_decode((string) file_get_contents($this->project->root . '/packages/acme/hello/composer.json'), true);
        $this->assertSame(['Acme\\Shop\\Hello\\' => 'src/'], $composer['autoload']['psr-4']);
    }

    public function testInvalidNamespaceFails(): void
    {
        $tester = new CommandTester(new MakeModuleCommand(
            new PackageScaffolder($this->project->paths(), new FakeProcessRunner(), fn () => ['composer'])
        ));

        $this->assertSame(1, $tester->execute(['name' => 'acme/hello', '--namespace' => 'Acme\\1x', '--no-require' => true]));
        $this->assertDirectoryDoesNotExist($this->project->root . '/packages/acme/hello');
    }
}
