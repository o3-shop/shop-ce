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

namespace OxidEsales\EshopCommunity\Tests\Unit\Core\Exception;

use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Exception\DatabaseErrorException;
use OxidEsales\EshopCommunity\Core\Exception\ExceptionHandler;
use OxidEsales\EshopCommunity\Core\Utils;
use PHPUnit\Framework\TestCase;

/**
 * Which HTTP status the offline page requests (o3-shop/o3-shop#26).
 */
class OfflinePageStatusCodeTest extends TestCase
{
    /**
     * @return array<string,array{\Throwable,int}>
     */
    public function exceptions(): array
    {
        return [
            'database connection' => [new DatabaseConnectionException('no connection', 0, new \Exception()), 503],
            'database error' => [new DatabaseErrorException('query failed', 0, new \Exception()), 503],
            'anything else' => [new \RuntimeException('boom'), 500],
        ];
    }

    /**
     * @dataProvider exceptions
     */
    public function testStatusCodeDependsOnTheException(\Throwable $exception, int $expected): void
    {
        $handler = new class () extends ExceptionHandler {
            public function statusFor(\Throwable $exception): int
            {
                return $this->getOfflinePageStatusCode($exception);
            }
        };

        $this->assertSame($expected, $handler->statusFor($exception));
    }

    public function testInactiveShopRequests503(): void
    {
        $utils = $this->getMockBuilder(Utils::class)
            ->onlyMethods(['showMessageAndExit', 'triggerOfflinePage'])
            ->getMock();
        $utils->expects($this->once())->method('triggerOfflinePage')->with(503);
        $utils->expects($this->once())->method('showMessageAndExit');

        $utils->showOfflinePage();
    }
}
