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

    /** @var resource|null */
    private $stream = null;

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

        foreach (preg_split('/\R/', (string)$record['formatted'], -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $this->send($header . substr($line, 0, self::MAX_LINE_LENGTH));
        }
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
            . (gethostname() ?: '-') . ' ' . $this->ident . ' ' . (getmypid() ?: '-') . ' - - ';
    }

    /**
     * @throws \RuntimeException if the server cannot be reached; the caller swallows it.
     */
    private function send(string $message): void
    {
        if (!is_resource($this->stream)) {
            $stream = @stream_socket_client(
                "{$this->transport}://{$this->host}:{$this->port}",
                $errorCode,
                $errorMessage,
                self::TIMEOUT_SECONDS
            );
            if ($stream === false) {
                throw new \RuntimeException("Syslog connection to '{$this->host}:{$this->port}' failed: '$errorMessage'.");
            }
            stream_set_timeout($stream, self::TIMEOUT_SECONDS);
            $this->stream = $stream;
        }

        if (@fwrite($this->stream, $this->transport === 'tcp' ? $message . "\n" : $message) === false) {
            $this->close();
            throw new \RuntimeException("Writing to syslog '{$this->host}:{$this->port}' failed.");
        }
    }
}
