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
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\ReleaseTooling\Version;

use LogicException;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Version\ReleaseLine;
use PHPUnit\Framework\TestCase;

class ReleaseLineTest extends TestCase
{
    public function testLineVersionedPackageOnALineBranchGetsThatLinesTagPrefix(): void
    {
        $this->assertSame('v1.7.', ReleaseLine::tagPrefix('o3-shop/paypal-checkout', 'b-1.7'));
        $this->assertSame('v2.0.', ReleaseLine::tagPrefix('o3-shop/paypal-checkout', 'b-2.0'));
        // The shape alone decides, also for paypal-checkout's pre-convention line.
        $this->assertSame('v1.0.', ReleaseLine::tagPrefix('o3-shop/paypal-checkout', 'b-1.0'));
        $this->assertSame('v1.10.', ReleaseLine::tagPrefix('o3-shop/paypal-checkout', 'b-1.10'));
    }

    public function testLineVersionedPackageOnMainIsAMappingError(): void
    {
        // main is also DefaultBranchResolver's fallback for a missing key.
        $this->expectException(LogicException::class);
        ReleaseLine::tagPrefix('o3-shop/paypal-checkout', 'main');
    }

    public function testLineVersionedPackageOnAnOtherwiseNamedBranchIsAMappingError(): void
    {
        // OXID-style names would otherwise switch the line check off silently.
        $this->expectException(LogicException::class);
        ReleaseLine::tagPrefix('o3-shop/paypal-checkout', 'b-7.0.x');
    }

    public function testPackageNotOptedInHasNoPrefix(): void
    {
        $this->assertNull(ReleaseLine::tagPrefix('o3-shop/codeception-modules', 'b-1.7'));
    }
}
