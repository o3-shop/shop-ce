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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\MaintenanceCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\UpdateCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class UpdateCommandTest extends TestCase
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

    private function tester(FakeProcessRunner $runner, int $doctorExit = 0): CommandTester
    {
        $application = new Application();
        $application->add((new Command('shop:doctor'))->setCode(fn () => $doctorExit));
        $application->add(new MaintenanceCommand($this->project->paths()));
        $application->add(new UpdateCommand($this->project->paths(), $runner, fn () => ['composer']));

        return new CommandTester($application->find('shop:update'));
    }

    public function testRunsAllStepsInOrder(): void
    {
        $runner = new FakeProcessRunner();

        $this->assertSame(0, $this->tester($runner)->execute([]));

        $root = $this->project->root;
        $this->assertSame([
            ['composer', 'update', '--no-interaction'],
            [PHP_BINARY, $root . '/vendor/bin/oe-eshop-db_migrate', 'migrations:migrate'],
            [PHP_BINARY, $root . '/vendor/bin/oe-eshop-db_views_generate'],
            [PHP_BINARY, $root . '/bin/oe-console', 'cache:clear'],
        ], $runner->calls);
    }

    public function testStopsAtFirstFailure(): void
    {
        $runner = new FakeProcessRunner(['composer update --no-interaction' => 2]);
        $tester = $this->tester($runner);

        $this->assertSame(1, $tester->execute([]));
        $this->assertCount(1, $runner->calls);
        $this->assertStringContainsString('✖ composer update', $tester->getDisplay());
    }

    public function testDoctorFailureAbortsBeforeAnyChange(): void
    {
        $runner = new FakeProcessRunner();

        $this->assertSame(1, $this->tester($runner, 1)->execute([]));
        $this->assertSame([], $runner->calls);
    }

    public function testDryRunRunsNothing(): void
    {
        $runner = new FakeProcessRunner();
        $tester = $this->tester($runner);

        $this->assertSame(0, $tester->execute(['--dry-run' => true]));
        $this->assertSame([], $runner->calls);
        $this->assertStringContainsString('migrations:migrate', $tester->getDisplay());
    }

    public function testRunsInMaintenanceAndSwitchesItOffAfterwards(): void
    {
        $flag = $this->project->paths()->maintenanceFlag();
        $runner = new FakeProcessRunner();
        $runner->onRun = function () use ($flag): void {
            $this->assertFileExists($flag);
        };

        $this->assertSame(0, $this->tester($runner)->execute([]));
        $this->assertFileDoesNotExist($flag);
    }

    public function testFailureLeavesMaintenanceOn(): void
    {
        $tester = $this->tester(new FakeProcessRunner(['composer update --no-interaction' => 2]));

        $this->assertSame(1, $tester->execute([]));
        $this->assertFileExists($this->project->paths()->maintenanceFlag());
        $this->assertStringContainsString('stays in maintenance', $tester->getDisplay());
    }

    public function testMaintenanceSwitchedOnBeforeStaysOn(): void
    {
        $flag = $this->project->paths()->maintenanceFlag();
        mkdir(dirname($flag));
        touch($flag);

        $this->assertSame(0, $this->tester(new FakeProcessRunner())->execute([]));
        $this->assertFileExists($flag);
    }

    public function testNoComposerSkipsUpdate(): void
    {
        $runner = new FakeProcessRunner();
        $this->tester($runner)->execute(['--no-composer' => true]);

        $this->assertNotContains(['composer', 'update', '--no-interaction'], $runner->calls);
        $this->assertCount(3, $runner->calls);
    }
}
