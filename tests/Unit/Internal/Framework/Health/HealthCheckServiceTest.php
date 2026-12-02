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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Health;

use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthCheckInterface;
use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthCheckService;
use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthReport;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;

class HealthCheckServiceTest extends TestCase
{
    public function testAllChecksOkGivesOkAnd200(): void
    {
        $report = (new HealthCheckService(
            [$this->check('database', true, 'ok'), $this->check('filesystem', true, 'ok')],
            new NullLogger()
        ))->check();

        $this->assertSame(HealthReport::OK, $report->status);
        $this->assertSame(200, $report->getHttpStatusCode());
        $this->assertSame(
            '{"status":"ok","checks":{"database":"ok","filesystem":"ok"}}',
            json_encode($report)
        );
    }

    public function testThrowingCriticalCheckGivesFailAnd503AndLogsOnlyToTheLog(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::ERROR,
            $this->stringContains("Health check 'database' failed: 'secret db-host.internal refused'."),
            ['exception' => \RuntimeException::class]
        );

        $report = (new HealthCheckService(
            [
                $this->check('database', true, new \RuntimeException("secret db-host.internal\nrefused")),
                $this->check('filesystem', true, 'ok'),
            ],
            $logger
        ))->check();

        $this->assertSame(HealthReport::FAIL, $report->status);
        $this->assertSame(503, $report->getHttpStatusCode());
        $this->assertSame(['database' => 'fail', 'filesystem' => 'ok'], $report->checks);
        $this->assertStringNotContainsString('db-host', (string) json_encode($report));
    }

    public function testFailingNonCriticalCheckGivesDegradedAnd200(): void
    {
        $report = (new HealthCheckService(
            [$this->check('database', true, 'ok'), $this->check('mail', false, 'fail')],
            new NullLogger()
        ))->check();

        $this->assertSame(HealthReport::DEGRADED, $report->status);
        $this->assertSame(200, $report->getHttpStatusCode());
    }

    public function testCriticalFailureSkipsLaterNonCriticalChecksButNotCriticalOnes(): void
    {
        // e.g. database down: shop/mail checks need the database too and would only repeat the outage
        $mail = $this->createMock(HealthCheckInterface::class);
        $mail->method('getName')->willReturn('mail');
        $mail->method('isCritical')->willReturn(false);
        $mail->expects($this->never())->method('check');

        $report = (new HealthCheckService(
            [$this->check('database', true, 'fail'), $mail, $this->check('filesystem', true, 'ok')],
            new NullLogger()
        ))->check();

        $this->assertSame(HealthReport::FAIL, $report->status);
        $this->assertSame(['database' => 'fail', 'filesystem' => 'ok'], $report->checks);
    }

    public function testSkippedAndInformationalChecksKeepStatusOk(): void
    {
        $report = (new HealthCheckService(
            [$this->check('shop', false, 'offline'), $this->check('mail', false, null)],
            new NullLogger()
        ))->check();

        $this->assertSame(HealthReport::OK, $report->status);
        $this->assertSame(['shop' => 'offline'], $report->checks);
    }

    public function testBrokenLoggerDoesNotBreakTheReport(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')->willThrowException(new \UnexpectedValueException('log not writable'));

        $report = (new HealthCheckService([$this->check('mail', false, new \RuntimeException('down'))], $logger))
            ->check();

        $this->assertSame(HealthReport::DEGRADED, $report->status);
    }

    private function check(string $name, bool $critical, string|\Throwable|null $result): HealthCheckInterface
    {
        $check = $this->createMock(HealthCheckInterface::class);
        $check->method('getName')->willReturn($name);
        $check->method('isCritical')->willReturn($critical);
        if ($result instanceof \Throwable) {
            $check->method('check')->willThrowException($result);
        } else {
            $check->method('check')->willReturn($result);
        }

        return $check;
    }
}
