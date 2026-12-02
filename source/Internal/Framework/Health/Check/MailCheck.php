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

namespace OxidEsales\EshopCommunity\Internal\Framework\Health\Check;

use Doctrine\DBAL\Connection;
use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthCheckInterface;
use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;
use Symfony\Component\Filesystem\Path;

/**
 * TCP reachability of the SMTP server configured in the shop (oxshops.oxsmtp).
 * Skipped when no SMTP server is configured. The result is cached for a minute
 * so frequent probes of /health do not hammer the mail server or block workers.
 */
class MailCheck implements HealthCheckInterface
{
    private const CACHE_FILE = 'health_mail.cache';
    private const NOT_CONFIGURED = 'none';
    private const CACHE_TTL = 60;
    private const TIMEOUT = 2.0;
    private const DEFAULT_PORT = 25;

    /**
     * @param \Closure(): Connection $connection
     */
    public function __construct(
        private readonly \Closure $connection,
        private readonly BasicContextInterface $context
    ) {
    }

    public function getName(): string
    {
        return 'mail';
    }

    public function isCritical(): bool
    {
        return false;
    }

    public function check(): ?string
    {
        $cacheFile = Path::join((string) $this->context->getCacheDirectory(), self::CACHE_FILE);
        if (is_file($cacheFile) && filemtime($cacheFile) > time() - self::CACHE_TTL) {
            $cached = (string) @file_get_contents($cacheFile);
            if ($cached === self::NOT_CONFIGURED) {
                return null;
            }
            if ($cached === self::OK || $cached === self::FAIL) {
                // a cached failure was logged when it was probed
                return $cached;
            }
        }
        // concurrent requests keep using the previous result while this one probes
        @touch($cacheFile);

        $smtp = $this->getSmtpServer();
        if ($smtp === '') {
            $this->writeCache($cacheFile, self::NOT_CONFIGURED);
            return null;
        }

        // same format as Email::_isValidSmtpHost(): [scheme://]host[:port]
        preg_match('@^(?:[a-z0-9]+://)?(.*?)(?::(\d+))?$@i', $smtp, $match);
        $address = sprintf('%s:%d', $match[1], (int) ($match[2] ?? 0) ?: self::DEFAULT_PORT);
        $socket = @stream_socket_client('tcp://' . $address, $errorCode, $errorMessage, self::TIMEOUT);
        $this->writeCache($cacheFile, $socket ? self::OK : self::FAIL);
        if (!$socket) {
            throw new \RuntimeException("SMTP server '$address' is not reachable: '$errorMessage'");
        }
        fclose($socket);

        return self::OK;
    }

    /**
     * Write to a temporary file and rename it, so a concurrent reader never sees a half-written cache.
     */
    private function writeCache(string $cacheFile, string $value): void
    {
        $temporaryFile = $cacheFile . '.' . uniqid('', true);
        if (@file_put_contents($temporaryFile, $value) === false || !@rename($temporaryFile, $cacheFile)) {
            // drop the cache too: the touch() before the probe would otherwise keep an old result alive
            @unlink($temporaryFile);
            @unlink($cacheFile);
        }
    }

    private function getSmtpServer(): string
    {
        /** @var Connection $connection */
        $connection = ($this->connection)();
        $queryBuilder = $connection->createQueryBuilder()
            ->select('oxsmtp')
            ->from('oxshops')
            ->where('oxid = :shopId')
            ->setParameter('shopId', $this->context->getDefaultShopId());

        return trim((string) $connection->fetchOne($queryBuilder->getSQL(), $queryBuilder->getParameters()));
    }
}
