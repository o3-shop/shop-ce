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

namespace OxidEsales\EshopCommunity\Internal\Framework\Logger;

use Monolog\ErrorHandler;
use Monolog\Logger;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Configuration\SyslogConfiguration;
use OxidEsales\EshopCommunity\Internal\Framework\Logger\Factory\SyslogHandlerFactory;

/**
 * Sends PHP warnings/errors and fatal errors to the syslog server, too.
 *
 * Uses Monolog's error handler on a separate, syslog-only logger (so nothing is duplicated into oxideshop.log).
 * The previous error handler is still called, so PHP's own error_log keeps working. Uncaught exceptions are
 * already logged by the shop's exception handler through the main logger.
 */
class PhpErrorSyslogRegistrar
{
    private static bool $fileLogSwitchedOff = false;

    /**
     * True once syslog works and the file log is switched off: bootstrap's last-resort fatal error
     * handler then must not write to the log file either.
     */
    public static function isFileLogSwitchedOff(): bool
    {
        return self::$fileLogSwitchedOff;
    }

    public static function register(array $settings): void
    {
        try {
            $configuration = SyslogConfiguration::fromArrayOrDisabled($settings);
            self::$fileLogSwitchedOff = false;
            if (!$configuration->isEnabled()) {
                return;
            }
            $handler = (new SyslogHandlerFactory())->create($configuration, 'warning');
            self::$fileLogSwitchedOff = !$configuration->isFileLogEnabled();
            if (!$configuration->isPhpErrorsEnabled()) {
                return;
            }
            $logger = new Logger('php');
            $logger->pushHandler($handler);

            $errorHandler = new ErrorHandler($logger);
            $errorHandler->registerErrorHandler([], true);
            $errorHandler->registerFatalHandler();
        } catch (\Throwable $exception) {
            error_log(__METHOD__ . " - Sending PHP errors to syslog is disabled: '{$exception->getMessage()}'.");
        }
    }
}
