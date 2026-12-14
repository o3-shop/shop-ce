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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\AdvisoriesCheck;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\CheckResult;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;
use PHPUnit\Framework\TestCase;

final class AdvisoriesCheckTest extends TestCase
{
    private function run_(?string $json): CheckResult
    {
        return (new AdvisoriesCheck(new ProjectPaths('/nonexistent'), fn () => $json))->run();
    }

    public function testOkWithoutAdvisories(): void
    {
        $this->assertSame(CheckResult::OK, $this->run_('{"advisories":[]}')->status);
    }

    public function testWarnsWithPackagesAndIds(): void
    {
        $json = '{"advisories":{"phpmailer/phpmailer":[{"advisoryId":"PKSA-1","cve":"CVE-2026-1"},{"advisoryId":"PKSA-2","cve":null}]}}';
        $result = $this->run_($json);
        $this->assertSame(CheckResult::WARN, $result->status);
        $this->assertStringContainsString('2 known advisories', $result->message);
        $this->assertStringContainsString('phpmailer/phpmailer (CVE-2026-1, PKSA-2)', $result->message);
    }

    public function testWarnsWhenAuditCouldNotRun(): void
    {
        foreach ([null, 'not json'] as $output) {
            $result = $this->run_($output);
            $this->assertSame(CheckResult::WARN, $result->status);
            $this->assertStringContainsString('Could not run', $result->message);
        }
    }

    public function testMissingComposerWarnsInsteadOfCrashing(): void
    {
        $result = (new AdvisoriesCheck(new ProjectPaths('/nonexistent'), null))->run();
        $this->assertNotSame(CheckResult::FAIL, $result->status);
    }
}
