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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Logger\Factory;

use Monolog\Handler\StreamHandler;
use Monolog\Handler\WhatFailureGroupHandler;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Configuration\MonologConfiguration;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Configuration\SyslogConfiguration;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Factory\MonologLoggerFactory;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Handler\SyslogStreamHandler;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Validator\PsrLoggerConfigurationValidator;
use PHPUnit\Framework\TestCase;

class SyslogLoggingTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        $this->logFile = tempnam(sys_get_temp_dir(), 'o3log');
        // the failed-target list is process-wide; a port freed by an earlier test must not count as failed
        (new \ReflectionProperty(SyslogStreamHandler::class, 'failedTargets'))->setValue(null, []);
    }

    protected function tearDown(): void
    {
        @unlink($this->logFile);
    }

    private function createLogger(array $syslogSettings): \Monolog\Logger
    {
        $configuration = new MonologConfiguration(
            'test',
            $this->logFile,
            'debug',
            SyslogConfiguration::fromArray($syslogSettings)
        );

        return (new MonologLoggerFactory($configuration, new PsrLoggerConfigurationValidator()))->create();
    }

    /**
     * @param resource $server
     */
    private function receive($server): string
    {
        $read = [$server];
        $write = $except = null;
        $this->assertSame(1, stream_select($read, $write, $except, 2), 'No syslog datagram received.');

        return (string) stream_socket_recvfrom($server, 4096);
    }

    public function testFileLogOnlyByDefault(): void
    {
        $handlers = $this->createLogger([])->getHandlers();

        $this->assertCount(1, $handlers);
        $this->assertInstanceOf(StreamHandler::class, $handlers[0]);
    }

    public function testSyslogHandlerIsAddedNextToFileHandler(): void
    {
        $handlers = $this->createLogger(['host' => '127.0.0.1'])->getHandlers();

        $this->assertCount(2, $handlers);
        $this->assertInstanceOf(WhatFailureGroupHandler::class, $handlers[0]);
        $this->assertInstanceOf(StreamHandler::class, $handlers[1]);
    }

    public function testFileLogCanBeSwitchedOff(): void
    {
        $handlers = $this->createLogger(['host' => '127.0.0.1', 'file' => '0'])->getHandlers();

        $this->assertCount(1, $handlers);
        $this->assertInstanceOf(WhatFailureGroupHandler::class, $handlers[0]);
    }

    public function testFileLogStaysIfSyslogHandlerCannotBeBuilt(): void
    {
        $previous = ini_set('error_log', '/dev/null');
        try {
            $handlers = $this->createLogger(['host' => '127.0.0.1', 'file' => '0', 'facility' => 'nonsense'])->getHandlers();
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        $this->assertCount(1, $handlers);
        $this->assertInstanceOf(StreamHandler::class, $handlers[0]);
    }

    public function testUdpMessageArrivesWithIdentFacilityAndLevel(): void
    {
        $server = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
        $port = (int) substr(strrchr((string) stream_socket_get_name($server, false), ':'), 1);

        $this->createLogger(['host' => '127.0.0.1', 'port' => $port, 'ident' => 'shop-a', 'facility' => 'local3'])
            ->error('Disk is full.');

        $line = $this->receive($server);
        $this->assertStringStartsWith('<155>1 ', $line); // local3 (19*8) + error (3)
        $this->assertMatchesRegularExpression('/ shop-a \d+ - - .*Disk is full\./', $line);
    }

    public function testSyslogLevelFiltersMessages(): void
    {
        $server = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
        $port = (int) substr(strrchr((string) stream_socket_get_name($server, false), ':'), 1);

        $logger = $this->createLogger(['host' => '127.0.0.1', 'port' => $port, 'level' => 'error']);
        $logger->info('Not for syslog.');
        $logger->error('For syslog.');

        $this->assertStringContainsString('For syslog.', $this->receive($server));
        $this->assertStringContainsString('Not for syslog.', (string) file_get_contents($this->logFile));
    }

    public function testTcpMessageArrivesNewlineFramed(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr((string) stream_socket_get_name($server, false), ':'), 1);

        $this->createLogger(['host' => '127.0.0.1', 'port' => $port, 'transport' => 'tcp'])->warning('Over TCP.');

        $connection = stream_socket_accept($server, 2);
        $line = (string) fgets($connection);
        $this->assertStringStartsWith('<132>1 ', $line); // local0 (16*8) + warning (4)
        $this->assertMatchesRegularExpression('/ o3shop \d+ - - .*Over TCP\..*\n$/', $line);
    }

    public function testUnreachableServerNeverBreaksLogging(): void
    {
        // port 1 on localhost: connection refused
        $logger = $this->createLogger(['host' => '127.0.0.1', 'port' => 1, 'transport' => 'tcp']);
        $logger->error('Still logged to file.');

        $this->assertStringContainsString('Still logged to file.', (string) file_get_contents($this->logFile));
    }

    private function udpServer(&$port)
    {
        $server = stream_socket_server('udp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
        $port = (int) substr(strrchr((string) stream_socket_get_name($server, false), ':'), 1);

        return $server;
    }

    public function testMultibyteTextIsNotSplit(): void
    {
        $server = $this->udpServer($port);

        $this->createLogger(['host' => '127.0.0.1', 'port' => $port])->error("Kunde \u{C5}sa \u{20AC} \u{1F600}");

        $line = $this->receive($server);
        $this->assertStringContainsString("Kunde \u{C5}sa \u{20AC} \u{1F600}", $line);
        $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
    }

    public function testStackTraceIsSentOneMessagePerLine(): void
    {
        $server = $this->udpServer($port);

        $this->createLogger(['host' => '127.0.0.1', 'port' => $port])
            ->error('Failed.', ['exception' => new \RuntimeException('boom')]);

        $lines = [$this->receive($server), $this->receive($server), $this->receive($server)];
        $this->assertStringContainsString('Failed.', $lines[0]);
        $this->assertStringContainsString('[stacktrace]', implode("\n", $lines));
        foreach ($lines as $line) {
            $this->assertStringNotContainsString("\n", $line);
        }
    }

    public function testIdentIsSanitized(): void
    {
        $server = $this->udpServer($port);

        $this->createLogger(['host' => '127.0.0.1', 'port' => $port, 'ident' => 'my shop'])->error('x');

        $this->assertMatchesRegularExpression('/ my-shop \d+ - - /', $this->receive($server));
    }

    public function testNothingIsSentAfterTheFirstFailure(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe); // nothing listens on the port any more

        $logger = $this->createLogger(['host' => '127.0.0.1', 'port' => $port, 'transport' => 'tcp']);
        $logger->error('First, fails.');

        $server = stream_socket_server("tcp://127.0.0.1:$port");
        $logger->error('Second, must not reconnect.');

        $this->assertFalse(@stream_socket_accept($server, 1));
    }

    public function testBlackholedServerCostsTheTimeoutOnlyOnce(): void
    {
        $logger = $this->createLogger(['host' => '192.0.2.1', 'port' => 514, 'transport' => 'tcp']);

        $start = microtime(true);
        $logger->error('One.');
        $logger->error('Two.');
        $logger->error('Three.');

        $this->assertLessThan(3.5, microtime(true) - $start); // 3 x 2 s without the failed flag
        $this->assertStringContainsString('Three.', (string) file_get_contents($this->logFile));
    }

    public function testIpv6HostIsBracketed(): void
    {
        $server = @stream_socket_server('udp://[::1]:0', $errno, $error, STREAM_SERVER_BIND);
        if ($server === false) {
            $this->markTestSkipped('IPv6 loopback is not available.');
        }
        $port = (int) substr(strrchr((string) stream_socket_get_name($server, false), ':'), 1);

        $this->createLogger(['host' => '::1', 'port' => $port])->error('Over IPv6.');

        $this->assertStringContainsString('Over IPv6.', $this->receive($server));
    }

    public function testFailureIsReportedOnceAndSharedBetweenHandlers(): void
    {
        $errorLog = tempnam(sys_get_temp_dir(), 'o3err');
        $previous = ini_set('error_log', $errorLog);
        try {
            // port 2: connection refused; two loggers stand for the shop log and the PHP error logger
            $settings = ['host' => '127.0.0.1', 'port' => 2, 'transport' => 'tcp'];
            $this->createLogger($settings)->error('One.');
            $this->createLogger($settings)->error('Two.');
            $this->createLogger($settings)->error('Three.');
        } finally {
            ini_set('error_log', (string) $previous);
        }

        $this->assertSame(1, substr_count((string) file_get_contents($errorLog), "Syslog connection to '127.0.0.1:2' failed"));
        @unlink($errorLog);
    }
}
