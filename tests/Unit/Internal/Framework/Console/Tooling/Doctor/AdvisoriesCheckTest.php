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
    private function run_(string|\Throwable $json): CheckResult
    {
        return (new AdvisoriesCheck(new ProjectPaths('/nonexistent'), function () use ($json) {
            return $json instanceof \Throwable ? throw $json : $json;
        }))->run();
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

    public function testCapsPackageList(): void
    {
        $advisories = [];
        for ($i = 1; $i <= 7; $i++) {
            $advisories["vendor/p$i"] = [['advisoryId' => "PKSA-$i"]];
        }
        $message = $this->run_((string) json_encode(['advisories' => $advisories]))->message;
        $this->assertStringContainsString('vendor/p5', $message);
        $this->assertStringNotContainsString('vendor/p6', $message);
        $this->assertStringContainsString('+2 more', $message);
    }

    public function testCouldNotRunWarnsWithReason(): void
    {
        $result = $this->run_(new \RuntimeException('exit code 2: no network'));
        $this->assertSame(CheckResult::WARN, $result->status);
        $this->assertStringContainsString('Could not run', $result->message);
        $this->assertStringContainsString('exit code 2: no network', $result->message);
        $this->assertStringContainsString('not JSON', $this->run_('garbage')->message);
    }

    public function testComposerNotFoundIsReported(): void
    {
        $result = (new AdvisoriesCheck(new ProjectPaths('/nonexistent'), null, fn () => null))->run();
        $this->assertSame(CheckResult::WARN, $result->status);
        $this->assertStringContainsString('Composer not found', $result->message);
    }

    public function testReasonExtractsCurlErrorFromRealStderr(): void
    {
        $pad = str_repeat(' ', 79);
        $stderr = "Composer could not detect the root package (o3-shop/shop-ce) version, defaulting to '1.0.0'. See https://getcomposer.org/root-version\n"
            . "https://repo.packagist.org could not be fully loaded (curl error 7 while downloading https://repo.packagist.org/packages.json: Failed to connect), package information was loaded from the local cache\n"
            . "Plugins have been disabled automatically as you are running as root, this may be the cause of the following exception. See also https://getcomposer.org/root\n"
            . "\nIn CurlDownloader.php line 549:\n$pad\n"
            . "  curl error 7 while downloading https://packagist.org/api/security-advisorie  \n"
            . "  s/: Failed to connect to 127.0.0.1 port 1 after 0 ms  \n$pad\n\n"
            . "audit [--no-dev] [-f|--format FORMAT] [--locked]\n\n";
        $this->assertSame(
            'exit code 100: curl error 7 while downloading https://packagist.org/api/security-advisories/: Failed to connect to 127.0.0.1 port 1 after 0 ms',
            AdvisoriesCheck::reason(100, $stderr)
        );
    }

    public function testReasonFallsBackToFirstNonNoticeLine(): void
    {
        $stderr = "Composer could not detect the root package (o3-shop/shop-ce) version, defaulting to '1.0.0'. See https://getcomposer.org/root-version\n\n"
            . "                                        \n  The \"--bogus\" option does not exist.  \n                                        \n\n"
            . "audit [--no-dev] [-f|--format FORMAT]\n";
        $this->assertSame('exit code 1: The "--bogus" option does not exist.', AdvisoriesCheck::reason(1, $stderr));
        $this->assertSame('exit code 1', AdvisoriesCheck::reason(1, "Composer could not detect the root package (x) version\n"));
    }

    public function testNonListAdvisoryEntryDoesNotCrash(): void
    {
        $this->assertSame(CheckResult::WARN, $this->run_('{"advisories":{"v/p":"oops"}}')->status);
    }

    public function testCapsIdsPerPackage(): void
    {
        $list = array_map(fn ($i) => ['advisoryId' => "A$i"], range(1, 5));
        $message = $this->run_((string) json_encode(['advisories' => ['v/p' => $list]]))->message;
        $this->assertStringContainsString('v/p (A1, A2, A3 +2)', $message);
    }
}
