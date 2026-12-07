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
use Doctrine\DBAL\Query\QueryBuilder;
use OxidEsales\EshopCommunity\Internal\Framework\Health\Check\ShopCheck;
use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;
use PHPUnit\Framework\TestCase;

class ShopCheckTest extends TestCase
{
    public function testActiveShopIsOk(): void
    {
        $this->assertSame('ok', $this->createCheck('1')->check());
    }

    public function testInactiveShopIsOfflineButNotCritical(): void
    {
        $check = $this->createCheck('0');

        $this->assertSame('offline', $check->check());
        $this->assertFalse($check->isCritical());
    }

    public function testMissingShopRowThrowsInsteadOfReportingOffline(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Shop with shop-ID '1' does not exist");

        $this->createCheck(false)->check();
    }

    private function createCheck(string|false $oxactive): ShopCheck
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('createQueryBuilder')->willReturnCallback(fn () => new QueryBuilder($connection));
        $connection->expects($this->once())->method('fetchOne')
            ->with('SELECT oxactive FROM oxshops WHERE oxid = :shopId', ['shopId' => 1])
            ->willReturn($oxactive);

        $context = $this->createMock(BasicContextInterface::class);
        $context->method('getDefaultShopId')->willReturn(1);

        return new ShopCheck(fn () => $connection, $context);
    }
}
