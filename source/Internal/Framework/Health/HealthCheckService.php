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

namespace OxidEsales\EshopCommunity\Internal\Framework\Health;

use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Filesystem\Path;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * Runs all services tagged "oxid.health.check": the critical ones first, the non-critical ones
 * only while no critical check failed (with the database down, the shop/mail checks would only repeat it).
 *
 * A check that cannot be loaded (e.g. a module check whose constructor throws) or whose name clashes
 * with an earlier one is left out and logged; a broken check makes the status "degraded".
 * Failures are logged at most once per minute and check, so frequent probes do not flood the log.
 */
class HealthCheckService implements HealthCheckServiceInterface
{
    private const LOG_INTERVAL = 60;

    /**
     * @param ServiceProviderInterface $checks services implementing HealthCheckInterface
     */
    public function __construct(
        private readonly ServiceProviderInterface $checks,
        private readonly LoggerInterface $logger,
        private readonly BasicContextInterface $context
    ) {
    }

    public function check(): HealthReport
    {
        $status = HealthReport::OK;
        /** @var array<string, HealthCheckInterface> $critical */
        $critical = [];
        /** @var array<string, HealthCheckInterface> $nonCritical */
        $nonCritical = [];
        // the locator is sorted by service id; the run order comes from isCritical()
        foreach ($this->getServiceIdsCoreFirst() as $serviceId) {
            try {
                /** @var HealthCheckInterface $check */
                $check = $this->checks->get($serviceId);
                $name = $check->getName();
                $isCritical = $check->isCritical();
            } catch (\Throwable $exception) {
                $status = HealthReport::DEGRADED;
                $this->log(
                    $serviceId,
                    LogLevel::ERROR,
                    __METHOD__ . " - Health check service '$serviceId' could not be loaded and is left out: "
                    . "'{$exception->getMessage()}'.",
                    $exception
                );
                continue;
            }
            if (isset($critical[$name]) || isset($nonCritical[$name])) {
                $this->log(
                    $serviceId,
                    LogLevel::WARNING,
                    __METHOD__ . " - Health check service '$serviceId' uses the name '$name' of another check "
                    . 'and is left out.'
                );
                continue;
            }
            if ($isCritical) {
                $critical[$name] = $check;
            } else {
                $nonCritical[$name] = $check;
            }
        }

        $results = [];
        foreach ([[true, $critical], [false, $nonCritical]] as [$isCritical, $checks]) {
            if ($status === HealthReport::FAIL) {
                break;
            }
            foreach ($checks as $name => $check) {
                $result = $this->run($name, $check, $isCritical);
                if ($result === null) {
                    continue;
                }
                $results[$name] = $result;
                if ($result === HealthCheckInterface::FAIL) {
                    $status = $isCritical ? HealthReport::FAIL : HealthReport::DEGRADED;
                }
            }
        }

        return new HealthReport($status, $results);
    }

    /**
     * Core checks first, so on a name clash a module check cannot replace a core one.
     *
     * @return string[]
     */
    private function getServiceIdsCoreFirst(): array
    {
        $serviceIds = array_keys($this->checks->getProvidedServices());
        $isCore = static fn (string $serviceId): bool => str_starts_with($serviceId, 'OxidEsales\\EshopCommunity\\');

        return [...array_filter($serviceIds, $isCore), ...array_filter($serviceIds, fn ($id) => !$isCore($id))];
    }

    private function run(string $name, HealthCheckInterface $check, bool $isCritical): ?string
    {
        $level = $isCritical ? LogLevel::ERROR : LogLevel::WARNING;
        try {
            $result = $check->check();
        } catch (\Throwable $exception) {
            $this->log($name, $level, __METHOD__ . " - Health check '$name' failed: '{$exception->getMessage()}'.", $exception);
            return HealthCheckInterface::FAIL;
        }
        if ($result === HealthCheckInterface::FAIL) {
            $this->log($name, $level, __METHOD__ . " - Health check '$name' reported '$result'.");
        }

        return $result;
    }

    private function log(string $key, string $level, string $message, ?\Throwable $exception = null): void
    {
        try {
            // shortcut: rate limit via file mtime; with an unwritable tmp dir every failure is logged
            $marker = Path::join((string) $this->context->getCacheDirectory(), 'health_log_' . md5($key));
            if (is_file($marker) && filemtime($marker) > time() - self::LOG_INTERVAL) {
                return;
            }
            @touch($marker);
            $this->logger->log(
                $level,
                str_replace(["\r", "\n"], ' ', $message),
                $exception ? ['exception' => $exception::class] : []
            );
        } catch (\Throwable) {
            // an unwritable log file must not turn the health answer into an error
        }
    }
}
