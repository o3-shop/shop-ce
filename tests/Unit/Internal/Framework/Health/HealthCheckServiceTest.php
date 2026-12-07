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
use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Filesystem\Filesystem;

class HealthCheckServiceTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheDir = sys_get_temp_dir() . '/health-service-' . uniqid();
        mkdir($this->cacheDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->cacheDir);
        parent::tearDown();
    }

    public function testAllChecksOkGivesOkAnd200(): void
    {
        $report = $this->createService(
            [$this->check('database', true, 'ok'), $this->check('filesystem', true, 'ok')]
        )->check();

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

        $report = $this->createService(
            [
                $this->check('database', true, new \RuntimeException("secret db-host.internal\nrefused")),
                $this->check('filesystem', true, 'ok'),
            ],
            $logger
        )->check();

        $this->assertSame(HealthReport::FAIL, $report->status);
        $this->assertSame(503, $report->getHttpStatusCode());
        $this->assertSame(['database' => 'fail', 'filesystem' => 'ok'], $report->checks);
        $this->assertStringNotContainsString('db-host', (string) json_encode($report));
    }

    public function testCriticalFailResultIsLoggedToo(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')
            ->with(LogLevel::ERROR, $this->stringContains("Health check 'database' reported 'fail'."), []);

        $this->createService([$this->check('database', true, 'fail')], $logger)->check();
    }

    public function testFailingNonCriticalCheckGivesDegradedAnd200(): void
    {
        $report = $this->createService(
            [$this->check('database', true, 'ok'), $this->check('mail', false, 'fail')]
        )->check();

        $this->assertSame(HealthReport::DEGRADED, $report->status);
        $this->assertSame(200, $report->getHttpStatusCode());
    }

    public function testCriticalFailureSkipsNonCriticalChecksRegisteredBeforeOrAfterIt(): void
    {
        // e.g. database down: shop/mail checks need the database too and would only repeat the outage
        $report = $this->createService(
            [
                $this->check('mail', false, 'not run', $this->never()),
                $this->check('database', true, 'fail'),
                $this->check('shop', false, 'not run', $this->never()),
                $this->check('filesystem', true, 'ok'),
            ]
        )->check();

        $this->assertSame(HealthReport::FAIL, $report->status);
        $this->assertSame(['database' => 'fail', 'filesystem' => 'ok'], $report->checks);
    }

    public function testSkippedAndInformationalChecksKeepStatusOk(): void
    {
        $report = $this->createService(
            [$this->check('shop', false, 'offline'), $this->check('mail', false, null)]
        )->check();

        $this->assertSame(HealthReport::OK, $report->status);
        $this->assertSame(['shop' => 'offline'], $report->checks);
    }

    public function testCheckThatCannotBeLoadedIsLeftOutLoggedAndDegrades(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::ERROR,
            $this->stringContains("Health check service 'broken_module_check' could not be loaded"),
            ['exception' => \LogicException::class]
        );
        $checks = new ServiceLocator([
            'broken_module_check' => function () {
                throw new \LogicException('constructor failed');
            },
            'database' => fn () => $this->check('database', true, 'ok'),
        ]);

        $report = (new HealthCheckService($checks, $logger, $this->createContext()))->check();

        $this->assertSame(HealthReport::DEGRADED, $report->status);
        $this->assertSame(['database' => 'ok'], $report->checks);
    }

    public function testCheckWithThrowingGetNameIsLeftOutAndDegrades(): void
    {
        $broken = $this->createMock(HealthCheckInterface::class);
        $broken->method('getName')->willThrowException(new \RuntimeException('no name'));

        $report = $this->createService([$broken, $this->check('database', true, 'ok')])->check();

        $this->assertSame(HealthReport::DEGRADED, $report->status);
        $this->assertSame(['database' => 'ok'], $report->checks);
    }

    public function testDuplicateNameIsLeftOutAndLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')
            ->with(LogLevel::WARNING, $this->stringContains("uses the name 'database' of another check"));

        $report = $this->createService(
            [$this->check('database', true, 'ok'), $this->check('database', true, 'fail', $this->never())],
            $logger
        )->check();

        $this->assertSame(HealthReport::OK, $report->status);
        $this->assertSame(['database' => 'ok'], $report->checks);
    }

    public function testCoreCheckWinsANameClashWithAModuleCheckSortedBeforeIt(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('log')->with(
            $this->anything(),
            $this->logicalOr(
                $this->stringContains("Health check service 'Acme\\Health\\DatabaseCheck' uses the name 'database'"),
                $this->stringContains("Health check 'database' reported 'fail'.")
            )
        );
        // the container locator is sorted by service id: "Acme\..." comes before "OxidEsales\..."
        $checks = new ServiceLocator([
            'Acme\Health\DatabaseCheck' => fn () => $this->check('database', false, 'ok', $this->never()),
            'OxidEsales\EshopCommunity\Internal\Framework\Health\Check\DatabaseCheck'
                => fn () => $this->check('database', true, 'fail'),
        ]);

        $report = (new HealthCheckService($checks, $logger, $this->createContext()))->check();

        $this->assertSame(HealthReport::FAIL, $report->status);
        $this->assertSame(503, $report->getHttpStatusCode());
    }

    public function testNoChecksGiveAJsonObject(): void
    {
        $this->assertSame('{"status":"ok","checks":{}}', json_encode($this->createService([])->check()));
    }

    public function testFailureIsLoggedOncePerMinute(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log');
        $service = $this->createService([$this->check('database', true, new \RuntimeException('down'))], $logger);

        $this->assertSame(HealthReport::FAIL, $service->check()->status);
        $this->assertSame(HealthReport::FAIL, $service->check()->status);
    }

    public function testBrokenLoggerDoesNotBreakTheReport(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')->willThrowException(new \UnexpectedValueException('log not writable'));

        $report = $this->createService([$this->check('mail', false, new \RuntimeException('down'))], $logger)
            ->check();

        $this->assertSame(HealthReport::DEGRADED, $report->status);
    }

    /**
     * @param HealthCheckInterface[] $checks
     */
    private function createService(array $checks, ?LoggerInterface $logger = null): HealthCheckService
    {
        $factories = [];
        foreach ($checks as $index => $check) {
            $factories["check_$index"] = fn () => $check;
        }

        return new HealthCheckService(new ServiceLocator($factories), $logger ?? new NullLogger(), $this->createContext());
    }

    private function createContext(): BasicContextInterface
    {
        $context = $this->createMock(BasicContextInterface::class);
        $context->method('getCacheDirectory')->willReturn($this->cacheDir);

        return $context;
    }

    private function check(
        string $name,
        bool $critical,
        string|\Throwable|null $result,
        ?\PHPUnit\Framework\MockObject\Rule\InvocationOrder $runs = null
    ): HealthCheckInterface {
        $check = $this->createMock(HealthCheckInterface::class);
        $check->method('getName')->willReturn($name);
        $check->method('isCritical')->willReturn($critical);
        $method = $check->expects($runs ?? $this->any())->method('check');
        if ($result instanceof \Throwable) {
            $method->willThrowException($result);
        } else {
            $method->willReturn($result);
        }

        return $check;
    }
}
