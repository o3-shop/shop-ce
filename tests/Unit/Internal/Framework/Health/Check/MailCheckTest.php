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
use OxidEsales\EshopCommunity\Internal\Framework\Health\Check\MailCheck;
use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class MailCheckTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheDir = sys_get_temp_dir() . '/health-mail-' . uniqid();
        mkdir($this->cacheDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->cacheDir);
        parent::tearDown();
    }

    public function testNoSmtpServerConfiguredSkipsTheCheckAndIsCached(): void
    {
        $check = $this->createCheck('');

        $this->assertNull($check->check());
        // second call within the cache time: no DB query (fetchOne expects exactly one call)
        $this->assertNull($check->check());
    }

    public function testEmptyCacheFileBeingWrittenConcurrentlyIsNotTakenAsNotConfigured(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        file_put_contents($this->cacheDir . '/health_mail.cache', '');

        $this->assertSame('ok', $this->createCheck(stream_socket_get_name($server, false))->check());
        fclose($server);
    }

    public function testReachableSmtpServerIsOk(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($server, false);

        $check = $this->createCheck('ssl://' . $address);

        $this->assertSame('ok', $check->check());
        $this->assertFalse($check->isCritical());
        fclose($server);
    }

    public function testUnreachableSmtpServerThrowsOnceAndIsCachedAsFail(): void
    {
        $check = $this->createCheck('127.0.0.1:' . $this->getClosedPort());

        try {
            $check->check();
            $this->fail('Expected the unreachable SMTP server to throw.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('is not reachable', $exception->getMessage());
        }

        // second call within the cache time: no DB query, no probe (fetchOne expects exactly one call)
        $this->assertSame('fail', $check->check());
    }

    public function testFailedCacheWriteLeavesNoTemporaryFiles(): void
    {
        // a directory in place of the cache file makes the rename fail (tests run as root, so chmod cannot)
        mkdir($this->cacheDir . '/health_mail.cache');
        $server = stream_socket_server('tcp://127.0.0.1:0');

        $this->assertSame('ok', $this->createCheck(stream_socket_get_name($server, false))->check());
        $this->assertSame(['health_mail.cache'], array_values(array_diff(scandir($this->cacheDir), ['.', '..'])));
        fclose($server);
    }

    private function createCheck(string $smtp): MailCheck
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('createQueryBuilder')->willReturnCallback(fn () => new QueryBuilder($connection));
        $connection->expects($this->once())->method('fetchOne')
            ->with('SELECT oxsmtp FROM oxshops WHERE oxid = :shopId', ['shopId' => 1])
            ->willReturn($smtp);

        $context = $this->createMock(BasicContextInterface::class);
        $context->method('getDefaultShopId')->willReturn(1);
        $context->method('getCacheDirectory')->willReturn($this->cacheDir);

        return new MailCheck(fn () => $connection, $context);
    }

    private function getClosedPort(): int
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) strrchr(stream_socket_get_name($server, false), ':'), 1);
        fclose($server);

        return $port;
    }
}
