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

namespace OxidEsales\EshopCommunity\Internal\Framework\Health;

use OxidEsales\Eshop\Core\ConfigFile;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Configuration\MonologConfiguration;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Factory\MonologLoggerFactory;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Validator\PsrLoggerConfigurationValidator;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Filesystem\Path;

/**
 * Logger for the health endpoint, writing to the shop log file.
 * The shop logger (Psr\Log\LoggerInterface) reads its settings from the shop configuration,
 * which needs the database, but /health must be able to log while the database is down.
 */
class HealthLoggerFactory
{
    public function create(): LoggerInterface
    {
        $configFile = Registry::get(ConfigFile::class);
        // same location as Config::getLogsDir(): var/log in the public layout, else <sShopDir><sLogDir>
        $logFile = O3_PUBLIC_LAYOUT ? OX_LOG_FILE : Path::join(
            (string) $configFile->getVar('sShopDir'),
            (string) ($configFile->getVar('sLogDir') ?? 'log/'),
            'oxideshop.log'
        );

        return (new MonologLoggerFactory(
            new MonologConfiguration('OXID Logger', $logFile, LogLevel::WARNING),
            new PsrLoggerConfigurationValidator()
        ))->create();
    }
}
