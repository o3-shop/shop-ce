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

/**
 * Shop configuration. Every value comes from the environment (`.env` in the
 * project root), with the default given here when the variable is missing.
 * This file lives in the core package: do not edit it, set O3SHOP_CONF_*
 * variables in `.env` instead (see `.env.example`).
 *
 * It is included with $this bound to the object that receives the values
 * (ConfigFile, Config, BootstrapConfigFileReader).
 */

if (!defined('O3SHOP_ENV_LOADED')) {
    $o3RootPath = \Composer\InstalledVersions::getRootPackage()['install_path'];
    \Dotenv\Dotenv::createImmutable($o3RootPath)->safeLoad();
    define('O3SHOP_ENV_LOADED', true);
    unset($o3RootPath);
}

$o3Env = static function (string $name, $default, string $type = 'string') {
    $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
    if ($value === false || $value === null) {
        return $default;
    }
    switch ($type) {
        case 'bool':
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        case 'int':
            return (int) $value;
        case 'list':
            $items = array_values(array_filter(array_map(trim(...), explode(',', (string) $value)), strlen(...)));
            return $items === [] ? $default : $items;
        case 'json':
            $decoded = json_decode((string) $value, true);
            return is_array($decoded) ? $decoded : $default;
        default:
            return (string) $value;
    }
};

// Any other setting: O3SHOP_CONF_<exact setting name>, e.g. O3SHOP_CONF_toscaUrl or O3SHOP_CONF_iTroLimit.
// The name starts with a lowercase letter, so it never clashes with the documented UPPERCASE variables
// below, which are applied afterwards and win. The type follows OXID's prefixes: bl = bool, i = int,
// a = list (comma separated) or JSON ([…] / {…}); anything else is a string.
foreach (array_merge(getenv() ?: [], $_SERVER, $_ENV) as $o3Variable => $o3Value) {
    if (!is_string($o3Value) || !preg_match('/^O3SHOP_CONF_([a-z][A-Za-z0-9_]*)$/', (string) $o3Variable, $o3Match)) {
        continue;
    }
    $o3Name = $o3Match[1];
    $this->$o3Name = match (true) {
        (bool) preg_match('/^bl[A-Z]/', $o3Name) => filter_var($o3Value, FILTER_VALIDATE_BOOLEAN),
        (bool) preg_match('/^i[A-Z]/', $o3Name) => (int) $o3Value,
        (bool) preg_match('/^a[A-Z]/', $o3Name) => $o3Env($o3Variable, [], str_starts_with(ltrim($o3Value), '[') || str_starts_with(ltrim($o3Value), '{') ? 'json' : 'list'),
        default => $o3Value,
    };
}

// Database (required; the placeholders send an unconfigured shop to setup)
$this->dbType = $o3Env('O3SHOP_CONF_DBTYPE', 'pdo_mysql');
$this->dbCharset = $o3Env('O3SHOP_CONF_DBCHARSET', 'utf8');
$this->dbHost = $o3Env('O3SHOP_CONF_DBHOST', '<dbHost>');
$this->dbPort = $o3Env('O3SHOP_CONF_DBPORT', '<dbPort>');
$this->dbName = $o3Env('O3SHOP_CONF_DBNAME', '<dbName>');
$this->dbUser = $o3Env('O3SHOP_CONF_DBUSER', '<dbUser>');
$this->dbPwd = $o3Env('O3SHOP_CONF_DBPWD', '<dbPwd>');
$this->dbDriverOptions = $o3Env('O3SHOP_CONF_DBDRIVEROPTIONS', [], 'json');
$this->dbUnixSocket = $o3Env('O3SHOP_CONF_DBUNIXSOCKET', null);
$this->aSlaveHosts = $o3Env('O3SHOP_CONF_SLAVEHOSTS', null, 'list');

// URLs and paths (required)
$this->sShopURL = $o3Env('O3SHOP_CONF_SHOPURL', '<sShopURL>');
$this->sSSLShopURL = $o3Env('O3SHOP_CONF_SSLSHOPURL', null);
$this->sAdminSSLURL = $o3Env('O3SHOP_CONF_ADMINSSLURL', null);
$this->sShopDir = $o3Env('O3SHOP_CONF_SHOPDIR', '<sShopDir>');
$this->sCompileDir = $o3Env('O3SHOP_CONF_COMPILEDIR', '<sCompileDir>');
$this->sLogDir = $o3Env('O3SHOP_CONF_LOG_DIR', 'log');

// Setup
$this->blAllowSelfSignedCertificates = $o3Env('O3SHOP_CONF_ALLOWSELFSIGNEDCERTIFICATES', false, 'bool');
$this->blDelSetupDir = $o3Env('O3SHOP_CONF_DELSETUPDIR', true, 'bool');

// Shop
$this->edition = $o3Env('O3SHOP_CONF_EDITION', '');
$this->sO3SHOPPHP = $o3Env('O3SHOP_CONF_O3SHOPPHP', 'o3shop.php');
$this->aAllowedUploadTypes = $o3Env(
    'O3SHOP_CONF_ALLOWEDUPLOADTYPES',
    ['jpg', 'gif', 'png', 'pdf', 'mp3', 'avi', 'mpg', 'mpeg', 'doc', 'xls', 'ppt'],
    'list'
);
date_default_timezone_set($o3Env('O3SHOP_CONF_TIMEZONE', 'Europe/Berlin'));
$this->iUtfMode = $o3Env('O3SHOP_CONF_UTFMODE', 1, 'int');
$this->blUseCron = $o3Env('O3SHOP_CONF_USECRON', false, 'bool');
$this->blUseRightsRoles = $o3Env('O3SHOP_CONF_USERIGHTSROLES', 3, 'int');
$this->blShowUpdateViews = $o3Env('O3SHOP_CONF_SHOWUPDATEVIEWS', true, 'bool');
$this->blSkipViewUsage = $o3Env('O3SHOP_CONF_SKIPVIEWUSAGE', false, 'bool');
$this->iBasketReservationCleanPerRequest = $o3Env('O3SHOP_CONF_BASKETRESERVATIONCLEANPERREQUEST', 200, 'int');
$this->aUserComponentNames = $o3Env('O3SHOP_CONF_USERCOMPONENTNAMES', null, 'list');
$this->aMultiLangTables = $o3Env('O3SHOP_CONF_MULTILANGTABLES', null, 'list');
// @deprecated since v6.3.2 (2018-12-19); will be removed completely.
$this->blDoNotDisableModuleOnError = $o3Env('O3SHOP_CONF_DONOTDISABLEMODULEONERROR', false, 'bool');
$this->offlineWarningInterval = $o3Env('O3SHOP_CONF_OFFLINEWARNINGINTERVAL', 60 * 5, 'int');

// Logging and debugging
$this->sLogLevel = $o3Env('O3SHOP_CONF_LOG_LEVEL', 'error');
// Send the shop log (and PHP errors) to a syslog server; off as long as no host is set (docs/syslog-logging.md)
$this->aLogSyslog = [
    'host'      => $o3Env('O3SHOP_CONF_LOG_SYSLOG_HOST', ''),
    'port'      => $o3Env('O3SHOP_CONF_LOG_SYSLOG_PORT', '514'),
    'transport' => $o3Env('O3SHOP_CONF_LOG_SYSLOG_TRANSPORT', 'udp'),
    'ident'     => $o3Env('O3SHOP_CONF_LOG_SYSLOG_IDENT', 'o3shop'),
    'facility'  => $o3Env('O3SHOP_CONF_LOG_SYSLOG_FACILITY', 'local0'),
    'level'     => $o3Env('O3SHOP_CONF_LOG_SYSLOG_LEVEL', ''),
    'file'      => $o3Env('O3SHOP_CONF_LOG_FILE', '1'),
    'phpErrors' => $o3Env('O3SHOP_CONF_LOG_SYSLOG_PHP_ERRORS', '1'),
];
$this->blLogChangesInAdmin = $o3Env('O3SHOP_CONF_LOGCHANGESINADMIN', false, 'bool');
$this->blSeoLogging = $o3Env('O3SHOP_CONF_SEOLOGGING', false, 'bool');
$this->iDebug = $o3Env('O3SHOP_CONF_DEBUG', 0, 'int');
$this->blDebugTemplateBlocks = $o3Env('O3SHOP_CONF_DEBUGTEMPLATEBLOCKS', false, 'bool');
$this->iDebugSlowQueryTime = $o3Env('O3SHOP_CONF_DEBUGSLOWQUERYTIME', 20, 'int');
$this->sAdminEmail = $o3Env('O3SHOP_CONF_ADMINEMAIL', '');

// Session and cookies
$this->blForceSessionStart = $o3Env('O3SHOP_CONF_FORCESESSIONSTART', false, 'bool');
$this->blSessionUseCookies = $o3Env('O3SHOP_CONF_SESSIONUSECOOKIES', true, 'bool');
$this->aCookieDomains = $o3Env('O3SHOP_CONF_COOKIEDOMAINS', null, 'list');
$this->aCookiePaths = $o3Env('O3SHOP_CONF_COOKIEPATHS', null, 'list');
// IP addresses for which session/cookie id match and user agent change checks are off
$this->aTrustedIPs = $o3Env('O3SHOP_CONF_TRUSTEDIPS', [], 'list');

// Search engine robots, and the ones that keep non-static URLs
$this->aRobots = $o3Env(
    'O3SHOP_CONF_ROBOTS',
    [
        'googlebot', 'ultraseek', 'crawl', 'spider', 'fireball', 'robot', 'slurp', 'fast',
        'altavista', 'teoma', 'msnbot', 'bingbot', 'yandex', 'gigabot', 'scrubby',
    ],
    'list'
);
$this->aRobotsExcept = $o3Env('O3SHOP_CONF_ROBOTSEXCEPT', [], 'list');

// Optional values without a default: only set when given, so the class defaults stay in effect
$o3Optional = [
    // key for encoding config values in the DB; keep the one a shop already uses
    'sConfigKey' => 'O3SHOP_CONF_CONFIGKEY',
    // alternative image server
    'sAltImageUrl' => 'O3SHOP_CONF_ALTIMAGEURL',
    'sSSLAltImageUrl' => 'O3SHOP_CONF_SSLALTIMAGEURL',
    'sAltImageDir' => 'O3SHOP_CONF_ALTIMAGEDIR',
    'sSSLAltImageDir' => 'O3SHOP_CONF_SSLALTIMAGEDIR',
    // admin child theme folder in Application/views/ (and out/)
    'sAdminCustomTheme' => 'O3SHOP_CONF_ADMINCUSTOMTHEME',
];
foreach ($o3Optional as $o3Name => $o3Variable) {
    $o3Value = $o3Env($o3Variable, '');
    if ($o3Value !== '') {
        $this->$o3Name = $o3Value;
    }
}
unset($o3Env, $o3Optional, $o3Name, $o3Variable, $o3Value, $o3Match);
