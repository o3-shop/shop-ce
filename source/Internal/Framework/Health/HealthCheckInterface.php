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

/**
 * One check of the health endpoint. Register an implementation with the DI tag
 * "oxid.health.check" (core or module services.yaml) to add it to /health.
 *
 * Checks must be cheap: they run on every request to the endpoint.
 */
interface HealthCheckInterface
{
    public const OK = 'ok';
    public const FAIL = 'fail';

    /**
     * Key of the check in the JSON response, e.g. "database".
     */
    public function getName(): string;

    /**
     * A failing critical check turns the overall status into "fail" (HTTP 503),
     * a failing non-critical check only into "degraded" (HTTP 200).
     */
    public function isCritical(): bool;

    /**
     * Returns self::OK, self::FAIL or another public status word (e.g. "offline"),
     * or null to leave the check out of the response.
     * Throw on failure: the exception message is logged, never shown publicly.
     */
    public function check(): ?string;
}
