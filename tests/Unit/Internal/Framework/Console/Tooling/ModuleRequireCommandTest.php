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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ModuleRequireCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ModuleRequireCommandTest extends TestCase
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

    private function install(string $package, string $id, ?string $target = null): string
    {
        $vendor = $this->project->root . '/vendor/' . $package;
        mkdir($vendor, 0777, true);
        file_put_contents($vendor . '/composer.json', json_encode(
            $target === null ? ['name' => $package] : ['name' => $package, 'extra' => ['oxideshop' => ['target-directory' => $target]]]
        ));
        $path = $this->project->root . '/source/modules/' . ($target ?? $package);
        mkdir($path, 0777, true);
        file_put_contents($path . '/metadata.php', "<?php\n\$aModule = ['id' => '$id'];\n");

        return $path;
    }

    private function tester(FakeProcessRunner $runner): CommandTester
    {
        return new CommandTester(new ModuleRequireCommand($this->project->paths(), $runner, fn () => ['composer']));
    }

    public function testRunsAllStepsInOrderWithPathAndIdFromThePackage(): void
    {
        $path = $this->install('acme/mod', 'acmemod', 'acme/target');
        $runner = new FakeProcessRunner();

        $this->assertSame(0, $this->tester($runner)->execute(['package' => 'acme/mod:^1.2']));

        $o3 = [PHP_BINARY, $this->project->root . '/vendor/bin/o3'];
        $this->assertSame([
            ['composer', 'require', '--no-interaction', 'acme/mod:^1.2'],
            [...$o3, 'module:install-configuration', $path],
            [...$o3, 'module:activate', 'acmemod'],
            [...$o3, 'cache:clear'],
        ], $runner->calls);
    }

    public function testNoActivateSkipsOnlyActivation(): void
    {
        $this->install('acme/mod', 'acmemod');
        $runner = new FakeProcessRunner();

        $this->assertSame(0, $this->tester($runner)->execute(['package' => 'acme/mod', '--no-activate' => true]));
        $this->assertCount(3, $runner->calls);
        $this->assertSame('cache:clear', $runner->calls[2][2]);
        $this->assertNotContains('module:activate', array_merge(...$runner->calls));
    }

    public function testStopsAtFirstFailureAndNamesTheStep(): void
    {
        $this->install('acme/mod', 'acmemod');
        $o3 = PHP_BINARY . ' ' . $this->project->root . '/vendor/bin/o3';
        $path = $this->project->root . '/source/modules/acme/mod';
        $runner = new FakeProcessRunner(["$o3 module:install-configuration $path" => 3]);
        $tester = $this->tester($runner);

        $this->assertSame(1, $tester->execute(['package' => 'acme/mod']));
        $this->assertCount(2, $runner->calls);
        $this->assertStringContainsString('✖ module:install-configuration failed. Later steps were not run.', $tester->getDisplay());
    }

    public function testComposerFailureRunsNothingElse(): void
    {
        $runner = new FakeProcessRunner(['composer require --no-interaction acme/mod' => 2]);
        $tester = $this->tester($runner);

        $this->assertSame(1, $tester->execute(['package' => 'acme/mod']));
        $this->assertCount(1, $runner->calls);
        $this->assertStringContainsString('✖ composer require failed', $tester->getDisplay());
    }

    public function testPackageWithoutMetadataStopsAfterComposer(): void
    {
        $runner = new FakeProcessRunner();
        $tester = $this->tester($runner);

        $this->assertSame(1, $tester->execute(['package' => 'acme/library']));
        $this->assertCount(1, $runner->calls);
        $this->assertStringContainsString('not an O3/OXID module', $tester->getDisplay());
    }
}
