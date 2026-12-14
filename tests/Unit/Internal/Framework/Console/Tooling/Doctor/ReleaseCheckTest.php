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
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\ReleaseCheck;
use PHPUnit\Framework\TestCase;

final class ReleaseCheckTest extends TestCase
{
    private function run_(string $version, ?array $response): CheckResult
    {
        return (new ReleaseCheck($version, ['O3SHOP_CONF_SHOPURL' => 'https://shop.test'], fn () => $response))->run();
    }

    public function testOkWhenCurrent(): void
    {
        $this->assertSame(CheckResult::OK, $this->run_('v1.7.3', ['actual_version' => '1.7.3'])->status);
    }

    public function testWarnsWhenNewerReleaseExists(): void
    {
        $result = $this->run_('1.7.0', ['actual_version' => '1.7.3', 'update_link' => 'https://example.test/r']);
        $this->assertSame(CheckResult::WARN, $result->status);
        $this->assertStringContainsString('1.7.3', $result->message);
        $this->assertStringContainsString('https://example.test/r', $result->message);
    }

    public function testBetaOfNewerLineIsNotToldToDowngrade(): void
    {
        $this->assertSame(CheckResult::OK, $this->run_('v2.0.0-beta5', ['actual_version' => '1.7.3', 'core_not_actual' => true])->status);
    }

    public function testWarnsWhenEndpointCouldNotBeReached(): void
    {
        $result = $this->run_('1.7.0', null);
        $this->assertSame(CheckResult::WARN, $result->status);
        $this->assertStringContainsString('Could not check', $result->message);
    }

    public function testUnknownVersionIsSkipped(): void
    {
        $this->assertSame(CheckResult::WARN, $this->run_('dev', ['actual_version' => '1.7.3'])->status);
    }
}
