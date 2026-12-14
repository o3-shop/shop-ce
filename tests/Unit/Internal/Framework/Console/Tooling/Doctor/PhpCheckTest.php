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
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\PhpCheck;
use PHPUnit\Framework\TestCase;

final class PhpCheckTest extends TestCase
{
    public function testOk(): void
    {
        $this->assertSame(CheckResult::OK, (new PhpCheck('8.3.0', fn () => true))->run()->status);
    }

    public function testOldPhpFails(): void
    {
        $result = (new PhpCheck('8.1.9', fn () => true))->run();
        $this->assertSame(CheckResult::FAIL, $result->status);
        $this->assertStringContainsString('8.2', $result->message);
    }

    public function testMissingExtensionFails(): void
    {
        $result = (new PhpCheck('8.3.0', fn (string $ext) => $ext !== 'intl'))->run();
        $this->assertSame(CheckResult::FAIL, $result->status);
        $this->assertStringContainsString('intl', $result->message);
    }
}
