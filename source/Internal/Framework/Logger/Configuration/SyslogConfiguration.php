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

namespace OxidEsales\EshopCommunity\Internal\Framework\Logger\Configuration;

use Psr\Log\LogLevel;

/**
 * Settings for sending the shop log to a syslog server, read from the `aLogSyslog` config parameter
 * (filled from the O3SHOP_CONF_LOG_SYSLOG_* environment variables in config.inc.php).
 * Syslog is disabled as long as no host is configured.
 */
class SyslogConfiguration
{
    public const TRANSPORT_UDP = 'udp';
    public const TRANSPORT_TCP = 'tcp';

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $transport,
        private readonly string $ident,
        private readonly string $facility,
        private readonly ?string $level,
        private readonly bool $fileLogEnabled,
        private readonly bool $phpErrorsEnabled
    ) {
    }

    /**
     * @param array $settings Keys: host, port, transport, ident, facility, level, file, phpErrors.
     *
     * @throws \InvalidArgumentException on an unknown transport, an out of range port or an unknown level.
     */
    public static function fromArray(array $settings): self
    {
        $transport = strtolower(trim((string)($settings['transport'] ?? ''))) ?: self::TRANSPORT_UDP;
        if (!in_array($transport, [self::TRANSPORT_UDP, self::TRANSPORT_TCP], true)) {
            throw new \InvalidArgumentException("Syslog transport '$transport' is not supported, use 'udp' or 'tcp'.");
        }

        $port = (int)(($settings['port'] ?? '') !== '' ? $settings['port'] : 514);
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException("Syslog port '$port' is not a valid port number.");
        }

        $level = strtolower(trim((string)($settings['level'] ?? ''))) ?: null;
        if ($level !== null && !in_array($level, (new \ReflectionClass(LogLevel::class))->getConstants(), true)) {
            throw new \InvalidArgumentException("Syslog log level '$level' is not a PSR-3 log level.");
        }

        return new self(
            trim((string)($settings['host'] ?? '')),
            $port,
            $transport,
            self::sanitizeIdent((string)($settings['ident'] ?? '')),
            strtolower(trim((string)($settings['facility'] ?? ''))) ?: 'local0',
            $level,
            self::toBool($settings['file'] ?? null),
            self::toBool($settings['phpErrors'] ?? null)
        );
    }

    /**
     * Like fromArray(), but a bad setting must not break the shop: it is reported to PHP's error log
     * and syslog stays disabled.
     */
    public static function fromArrayOrDisabled(array $settings): self
    {
        try {
            return self::fromArray($settings);
        } catch (\InvalidArgumentException $exception) {
            error_log(__METHOD__ . " - Syslog logging is disabled: '{$exception->getMessage()}'.");

            return self::fromArray([]);
        }
    }

    /**
     * RFC 5424 APP-NAME: 1 to 48 printable ASCII characters without spaces.
     */
    private static function sanitizeIdent(string $ident): string
    {
        $ident = substr((string)preg_replace('/[^!-~]/', '-', trim($ident)), 0, 48);

        return $ident !== '' ? $ident : 'o3shop';
    }

    /**
     * Empty or unparsable values (e.g. `VAR=` from a compose file) mean the default: on.
     */
    private static function toBool(mixed $value): bool
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return true; // filter_var() would turn '' into false
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    public function isEnabled(): bool
    {
        return $this->host !== '';
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    public function getTransport(): string
    {
        return $this->transport;
    }

    public function getIdent(): string
    {
        return $this->ident;
    }

    public function getFacility(): string
    {
        return $this->facility;
    }

    /**
     * Minimum level for syslog, null means the shop's general log level.
     */
    public function getLevel(): ?string
    {
        return $this->level;
    }

    public function isFileLogEnabled(): bool
    {
        return $this->fileLogEnabled;
    }

    public function isPhpErrorsEnabled(): bool
    {
        return $this->phpErrorsEnabled;
    }
}
