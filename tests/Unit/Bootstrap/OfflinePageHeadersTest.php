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
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Bootstrap;

use PHPUnit\Framework\TestCase;

class OfflinePageHeadersTest extends TestCase
{
    public function testMaintenanceAnswersWith503AndRetryAfter(): void
    {
        $headers = \oxGetOfflinePageHeaders(503);

        $this->assertSame('HTTP/1.1 503 Service Unavailable', $headers[0]);
        $this->assertContains('Retry-After: ' . OX_OFFLINE_RETRY_AFTER, $headers);
        $this->assertGreaterThan(0, OX_OFFLINE_RETRY_AFTER);
    }

    public function testUnexpectedErrorKeeps500WithoutRetryAfter(): void
    {
        $headers = \oxGetOfflinePageHeaders();

        $this->assertSame('HTTP/1.1 500 Internal Server Error', $headers[0]);
        $this->assertSame([], preg_grep('/^Retry-After:/', $headers));
    }
}
