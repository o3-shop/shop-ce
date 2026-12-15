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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\Doctor;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\CheckResult;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\DoctorCheck;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\DoctorCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\NetworkCheck;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class DoctorCommandTest extends TestCase
{
    public function testExitCodeIsOneOnAnyFail(): void
    {
        $tester = new CommandTester(new DoctorCommand(fn () => [
            $this->check('PHP', CheckResult::ok('PHP 8.3')),
            $this->check('Database', CheckResult::fail('not reachable')),
        ]));

        $this->assertSame(1, $tester->execute([]));
        $this->assertStringContainsString('✔ PHP: PHP 8.3', $tester->getDisplay());
        $this->assertStringContainsString('✖ Database: not reachable', $tester->getDisplay());
    }

    public function testWarningsDoNotFail(): void
    {
        $tester = new CommandTester(new DoctorCommand(fn () => [$this->check('Layout', CheckResult::warn('legacy'))]));

        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('! Layout: legacy', $tester->getDisplay());
    }

    private function check(string $name, CheckResult $result): DoctorCheck
    {
        return new class ($name, $result) implements DoctorCheck {
            public function __construct(private string $name, private CheckResult $result)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function run(): CheckResult
            {
                return $this->result;
            }
        };
    }

    public function testOfflineSkipsNetworkChecks(): void
    {
        $network = new class () implements NetworkCheck {
            public function name(): string
            {
                return 'Net';
            }

            public function run(): CheckResult
            {
                throw new \LogicException('must not run');
            }
        };
        $tester = new CommandTester(new DoctorCommand(fn () => [$network]));
        $this->assertSame(0, $tester->execute(['--offline' => true]));
        $this->assertStringContainsString('Skipped (--offline)', $tester->getDisplay());
    }
}
