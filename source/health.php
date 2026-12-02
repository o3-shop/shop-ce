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

/**
 * Health endpoint for monitoring and container health checks: GET /health (or /health.php).
 * No session, no shop config, no templates. Public output is statuses only; details go to the log.
 */

require_once __DIR__ . '/bootstrap.php';

use OxidEsales\EshopCommunity\Internal\Container\ContainerFactory;
use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthCheckServiceInterface;

header('Content-Type: application/json');
header('Cache-Control: no-store');

try {
    $report = ContainerFactory::getInstance()
        ->getContainer()
        ->get(HealthCheckServiceInterface::class)
        ->check();
    http_response_code($report->getHttpStatusCode());
    echo json_encode($report);
} catch (\Throwable $exception) {
    // the container itself failed (e.g. no compiled container and an unwritable tmp dir)
    http_response_code(503);
    echo '{"status":"fail","checks":{}}';
}
