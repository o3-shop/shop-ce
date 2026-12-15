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
 *
 * Not covered: a fatal PHP error inside the bootstrap or a check still ends in the bootstrap's
 * shutdown handler (HTML offline page, HTTP 500) - probes treat that as unhealthy, too.
 */

use OxidEsales\Eshop\Core\ConfigFile;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\EshopCommunity\Internal\Container\ContainerFactory;
use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthCheckServiceInterface;
use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthLoggerFactory;
use Symfony\Component\Filesystem\Path;

const HEALTH_FAIL_RESPONSE = '{"status":"fail","checks":{}}';

header('Content-Type: application/json');
header('Cache-Control: no-store');

// without a readable .env the shop is unconfigured (the bootstrap would send it to setup);
// paths.php knows the project root, which is not the parent directory when the shop runs from vendor/
require_once __DIR__ . '/paths.php';
if (!is_readable(INSTALLATION_ROOT_PATH . '/.env')) {
    http_response_code(503);
    error_log('health.php - The shop configuration file .env is not readable.');
    exit(HEALTH_FAIL_RESPONSE);
}

require_once __DIR__ . '/bootstrap.php';

try {
    // an unreachable database answers fast with 503 instead of hanging the probe:
    // connect timeout (dropped packets) and read timeout (server accepts but does not answer), this request only
    ini_set('mysqlnd.net_read_timeout', '2');
    $configFile = Registry::get(ConfigFile::class);
    // not persistent: the read timeout must not stick to a pooled connection used by shop requests later;
    // an ATTR_TIMEOUT configured by the operator wins
    $configFile->setVar(
        'dbDriverOptions',
        array_replace((array) $configFile->getVar('dbDriverOptions'), [\PDO::ATTR_PERSISTENT => false])
        + [\PDO::ATTR_TIMEOUT => 2]
    );

    $report = ContainerFactory::getInstance()
        ->getContainer()
        ->get(HealthCheckServiceInterface::class)
        ->check();
    http_response_code($report->getHttpStatusCode());
    echo json_encode($report);
} catch (\Throwable $exception) {
    // the container itself failed (e.g. no compiled container and an unwritable tmp dir)
    http_response_code(503);
    echo HEALTH_FAIL_RESPONSE;
    $message = 'health.php - The health check could not run: \'' . str_replace(["\r", "\n"], ' ', $exception->getMessage()) . '\'.';
    try {
        // at most once per minute, like the check failures
        $marker = Path::join((string) Registry::get(ConfigFile::class)->getVar('sCompileDir'), 'health_log_container');
        if (!is_file($marker) || filemtime($marker) <= time() - 60) {
            @touch($marker);
            (new HealthLoggerFactory())->create()->error($message, ['exception' => $exception::class]);
        }
    } catch (\Throwable) {
        error_log($message);
    }
}
