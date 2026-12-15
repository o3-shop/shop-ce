<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Health\Check;

use Doctrine\DBAL\Connection;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\EshopCommunity\Internal\Framework\Health\Check\DatabaseCheck;
use PHPUnit\Framework\TestCase;

class DatabaseCheckTest extends TestCase
{
    public function testReachableDatabaseIsOk(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('executeQuery')->with('SELECT 1');

        $check = new DatabaseCheck(fn () => $connection);

        $this->assertSame('ok', $check->check());
        $this->assertTrue($check->isCritical());
    }

    public function testUnreachableDatabaseThrows(): void
    {
        $check = new DatabaseCheck(function () {
            throw new DatabaseConnectionException('Connection refused', 2002, new \Exception());
        });

        $this->expectException(DatabaseConnectionException::class);
        $check->check();
    }
}
