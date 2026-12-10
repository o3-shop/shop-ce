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
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class MaintenanceCommandTest extends TestCase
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

    private function runCommand(string $state): CommandTester
    {
        $tester = new CommandTester(new MaintenanceCommand($this->project->paths()));
        $tester->execute(['state' => $state]);

        return $tester;
    }

    public function testOnCreatesTheFlagAndOffRemovesIt(): void
    {
        $flag = $this->project->root . '/var/maintenance';

        $this->assertStringContainsString('is on', $this->runCommand('on')->getDisplay());
        $this->assertFileExists($flag);
        $this->assertStringContainsString('is on', $this->runCommand('status')->getDisplay());

        $this->assertStringContainsString('is off', $this->runCommand('off')->getDisplay());
        $this->assertFileDoesNotExist($flag);
        $this->assertSame(0, $this->runCommand('off')->getStatusCode());
    }

    public function testUnknownStateIsRejected(): void
    {
        $tester = $this->runCommand('maybe');

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertFileDoesNotExist($this->project->root . '/var/maintenance');
    }
}
