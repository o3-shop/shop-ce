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
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Internal\Framework\Health;

use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

class HealthCheckService implements HealthCheckServiceInterface
{
    /**
     * @param iterable<HealthCheckInterface> $checks
     */
    public function __construct(
        private readonly iterable $checks,
        private readonly LoggerInterface $logger
    ) {
    }

    public function check(): HealthReport
    {
        $status = HealthReport::OK;
        $results = [];

        foreach ($this->checks as $check) {
            if ($status === HealthReport::FAIL && !$check->isCritical()) {
                // the outcome is already "fail"; e.g. with the database down the shop/mail checks would only repeat it
                continue;
            }
            $name = $check->getName();
            try {
                $result = $check->check();
            } catch (\Throwable $exception) {
                $this->logFailure($check, $exception);
                $result = HealthCheckInterface::FAIL;
            }

            if ($result === null) {
                continue;
            }
            $results[$name] = $result;

            if ($result === HealthCheckInterface::FAIL) {
                $status = $check->isCritical() ? HealthReport::FAIL : HealthReport::DEGRADED;
            }
        }

        return new HealthReport($status, $results);
    }

    private function logFailure(HealthCheckInterface $check, \Throwable $exception): void
    {
        $name = $check->getName();
        $message = str_replace(["\r", "\n"], ' ', $exception->getMessage());
        try {
            $this->logger->log(
                $check->isCritical() ? LogLevel::ERROR : LogLevel::WARNING,
                __METHOD__ . " - Health check '$name' failed: '$message'.",
                ['exception' => $exception::class]
            );
        } catch (\Throwable) {
            // an unwritable log file must not turn the health answer into an error
        }
    }
}
