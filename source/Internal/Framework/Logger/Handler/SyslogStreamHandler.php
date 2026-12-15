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

namespace OxidEsales\EshopCommunity\Internal\Framework\Logger\Handler;

use Monolog\Formatter\FormatterInterface;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\AbstractSyslogHandler;

/**
 * RFC 5424 syslog handler over UDP or TCP, built on PHP streams.
 *
 * Monolog's own SyslogUdpHandler needs the PHP sockets extension (not part of the shop's Docker image)
 * and has no TCP variant. TCP messages are framed with a trailing newline (RFC 6587 non-transparent
 * framing), as accepted by rsyslog (imtcp), syslog-ng (network()) and Graylog by default.
 * A message is one line, so multi-line records (stack traces) are sent as one syslog message per line.
 */
class SyslogStreamHandler extends AbstractSyslogHandler
{
    private const TIMEOUT_SECONDS = 2;
    // shortcut: longer lines are cut, as most receivers drop or truncate messages above ~8 kB anyway
    private const MAX_LINE_LENGTH = 8000;

    private const MAX_LINES_PER_RECORD = 100;

    /** @var resource|null */
    private $stream = null;

    /**
     * Targets that failed once. Static, so all handlers of this process (shop log and PHP errors) share it
     * and a dead server costs the timeout once per request.
     *
     * @var array<string, true>
     */
    private static array $failedTargets = [];

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $transport,
        private readonly string $ident,
        $facility,
        $level
    ) {
        parent::__construct($facility, $level, true);
    }

    protected function write(array $record): void
    {
        $header = $this->getHeader($this->logLevels[$record['level']], $record['datetime']);

        // not /\R/: without the u flag it also matches single bytes of multibyte characters (e.g. C3 85)
        $lines = preg_split('/\r\n|\r|\n/', (string)$record['formatted'], -1, PREG_SPLIT_NO_EMPTY);
        if (count($lines) > self::MAX_LINES_PER_RECORD) {
            $lines = array_slice($lines, 0, self::MAX_LINES_PER_RECORD);
            $lines[] = '(further lines of this record are cut)';
        }
        foreach ($lines as $line) {
            $this->send($header . mb_strcut($line, 0, self::MAX_LINE_LENGTH));
        }
    }

    protected function getDefaultFormatter(): FormatterInterface
    {
        // keep line breaks and stack traces, write() sends one syslog message per line
        $formatter = new LineFormatter('%channel%.%level_name%: %message% %context% %extra%', null, true, true);
        $formatter->includeStacktraces(true);

        return $formatter;
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
        $this->stream = null;
    }

    private function getHeader(int $severity, \DateTimeInterface $dateTime): string
    {
        return '<' . ($this->facility + $severity) . '>1 ' . $dateTime->format(\DateTime::RFC3339) . ' '
            . substr(gethostname() ?: '-', 0, 255) . ' ' . $this->ident . ' ' . (getmypid() ?: '-') . ' - - ';
    }

    /**
     * @throws \RuntimeException if the server cannot be reached; the caller swallows it.
     */
    private function send(string $message): void
    {
        if (isset(self::$failedTargets[$this->getTarget()])) {
            return;
        }
        if (!is_resource($this->stream)) {
            $stream = @stream_socket_client(
                $this->getTarget(),
                $errorCode,
                $errorMessage,
                self::TIMEOUT_SECONDS
            );
            if ($stream === false) {
                $this->markFailed("Syslog connection to '{$this->host}:{$this->port}' failed: '$errorMessage'.");
            }
            stream_set_timeout($stream, self::TIMEOUT_SECONDS);
            $this->stream = $stream;
        }

        $payload = $this->transport === 'tcp' ? $message . "\n" : $message;
        if (@fwrite($this->stream, $payload) !== strlen($payload)) {
            $this->close();
            $this->markFailed("Writing to syslog '{$this->host}:{$this->port}' failed.");
        }
    }

    private function getTarget(): string
    {
        // IPv6 literals need brackets in a stream target
        $host = str_contains($this->host, ':') ? "[{$this->host}]" : $this->host;

        return "{$this->transport}://$host:{$this->port}";
    }

    /**
     * The logging handler swallows the exception, so report once in PHP's own error log.
     */
    private function markFailed(string $reason): never
    {
        self::$failedTargets[$this->getTarget()] = true;
        error_log(__METHOD__ . " - $reason Nothing more is sent to syslog in this process.");

        throw new \RuntimeException($reason);
    }
}
