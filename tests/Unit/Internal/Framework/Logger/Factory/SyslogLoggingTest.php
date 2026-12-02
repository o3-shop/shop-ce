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
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Validator\PsrLoggerConfigurationValidator;
use PHPUnit\Framework\TestCase;

class SyslogLoggingTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        $this->logFile = tempnam(sys_get_temp_dir(), 'o3log');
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
}
