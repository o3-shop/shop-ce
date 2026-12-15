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

namespace OxidEsales\EshopCommunity\Core;

use OxidEsales\Eshop\Core\Database\Adapter\ResultSetInterface;
use OxidEsales\Eshop\Core\Exception\SystemComponentException;
use OxidEsales\EshopCommunity\Internal\Container\ContainerFactory;
use OxidEsales\EshopCommunity\Internal\Framework\Database\CompatibilityChecker\DatabaseCheckerBridgeInterface;
use OxidEsales\EshopCommunity\Internal\Framework\Templating\Loader\TemplateLoaderInterface;

/**
 * System requirements class.
 */
class SystemRequirements
{
    public const MODULE_STATUS_UNABLE_TO_DETECT = -1;
    public const MODULE_STATUS_BLOCKS_SETUP = 0;
    public const MODULE_STATUS_FITS_MINIMUM_REQUIREMENTS = 1;
    public const MODULE_STATUS_OK = 2;

    public const MODULE_GROUP_ID_SERVER_CONFIG = 'server_config';
    public const MODULE_ID_MOD_REWRITE = 'mod_rewrite';
    public const MODULE_ID_MYSQL_VERSION = 'mysql_version';

    /**
     * System required modules
     *
     * @var array
     */
    protected $_aRequiredModules = null;

    /**
     * System requirements status
     *
     * @var bool
     */
    protected $_blSysReqStatus = null;

    /**
     * Columns that should not be check for collation
     *
     * @var array
     */
    protected $_aException = ['OXDELIVERY' => 'OXDELTYPE', 'OXSELECTLIST' => 'OXIDENT'];

    /**
     * Columns to check for collation
     *
     * @var array
     */
    protected $_aColumns = [
        'OXID',
        'OXOBJECTID',
        'OXARTICLENID',
        'OXACTIONID',
        'OXARTID',
        'OXUSERID',
        'OXADDRESSUSERID',
        'OXCOUNTRYID',
        'OXSESSID',
        'OXITMID',
        'OXPARENTID',
        'OXAMITEMID',
        'OXAMTASKID',
        'OXVENDORID',
        'OXMANUFACTURERID',
        'OXROOTID',
        'OXATTRID',
        'OXCATID',
        'OXDELID',
        'OXDELSETID',
        'OXITMARTID',
        'OXFIELDID',
        'OXROLEID',
        'OXCNID',
        'OXANID',
        'OXARTICLENID',
        'OXCATNID',
        'OXDELIVERYID',
        'OXDISCOUNTID',
        'OXGROUPSID',
        'OXLISTID',
        'OXPAYMENTID',
        'OXDELTYPE',
        'OXROLEID',
        'OXSELNID',
        'OXBILLCOUNTRYID',
        'OXDELCOUNTRYID',
        'OXPAYMENTID',
        'OXCARDID',
        'OXPAYID',
        'OXIDENT',
        'OXDEFCAT',
        'OXBASKETID',
        'OXPAYMENTSID',
        'OXORDERID',
        'OXVOUCHERSERIEID',
    ];

    /**
     * Installation requirements info url
     *
     * @var string
     */
    protected $_sReqInfoUrl = 'https://docs.o3-shop.com/en/latest/User/Installation/SystemRequirements.html';

    /**
     * Installation preparation info url
     *
     * @var string
     */
    protected $_sPreparationInfoUrl = 'https://docs.o3-shop.com/en/latest/User/Installation/NewInstallation.html';

    /**
     * Module or system configuration mapping with installation requirements info url anchor
     *
     * @var array
     */
    protected $_aInfoMap = [
        'php_version'        => 'php',
        'mod_rewrite'        => 'webserver',
        'mysql_version'      => 'database',

        'allow_url_fopen'    => 'php',
        'request_uri'        => 'php',
        'ini_set'            => 'php',
        'memory_limit'       => 'php',
        'file_uploads'       => 'php',
        'session_autostart'  => 'php',

        'php_xml'            => 'php',
        'j_son'              => 'php',
        'i_conv'             => 'php',
        'tokenizer'          => 'php',
        'mysql_connect'      => 'php',
        'gd_info'            => 'php',
        'gd_freetype'        => 'php',
        'mb_string'          => 'php',
        'curl'               => 'php',
        'bc_math'            => 'php',
        'open_ssl'           => 'openssl',
        'soap'               => 'php',
    ];

    /**
     * Module or system configuration mapping with installation preparations info url anchor
     *
     * @var array
     */
    protected $_aPreparationInfoMap = [
        'server_permissions' => 'adjust-file-and-directory-permissions',
    ];

    /**
     * Class constructor. The constructor is defined in order to be possible to call parent::__construct() in modules.
     *
     * @return void
     */
    public function __construct()
    {
    }

    /**
     * Only used for convenience in UNIT tests by doing so we avoid
     * writing extended classes for testing protected or private methods
     *
     * @param string $sMethod Methods name
     * @param array  $aArgs   Argument array
     *
     * @throws SystemComponentException Throws an exception if the called method does not exist or is not accessible
     * in current class
     *
     * @return string
     */
    public function __call($sMethod, $aArgs)
    {
        if (defined('OXID_PHP_UNIT')) {
            if (str_starts_with($sMethod, 'UNIT')) {
                $sMethod = str_replace('UNIT', '_', $sMethod);
            }
            if (method_exists($this, $sMethod)) {
                return call_user_func_array([& $this, $sMethod], $aArgs);
            }
        }

        throw new \OxidEsales\Eshop\Core\Exception\SystemComponentException(
            "Function '$sMethod' does not exist or is not accessible! (" . static::class . ')' . PHP_EOL
        );
    }

    /**
     * Returns config instance
     *
     * @return \oxConfig
     */
    public function getConfig()
    {
        return \OxidEsales\Eshop\Core\Registry::getConfig();
    }

    /**
     * Possibility to mock isAdmin() function as we do not extend oxsuperconfig.
     *
     * @return bool
     */
    public function isAdmin()
    {
        return isAdmin();
    }

    /**
     * Sets system required modules
     *
     * @return array
     */
    public function getRequiredModules()
    {
        if ($this->_aRequiredModules == null) {
            $aRequiredPHPExtensions = [
                'php_xml',
                'j_son',
                'i_conv',
                'tokenizer',
                'mysql_connect',
                'gd_info',
                'gd_freetype',
                'mb_string',
                'curl',
                'bc_math',
                'open_ssl',
                'soap',
            ];

            $aRequiredPHPConfigs = [
                'allow_url_fopen',
                'request_uri',
                'ini_set',
                'memory_limit',
                'unicode_support',
                'file_uploads',
                'session_autostart',
            ];

            $aRequiredServerConfigs = [
                'php_version',
                'mod_rewrite',
                'server_permissions',
                'mysql_version',
            ];

            if ($this->isAdmin()) {
                $aRequiredServerConfigs[] = 'mysql_version';
            }
            $this->_aRequiredModules = array_fill_keys($aRequiredServerConfigs, 'server_config') +
                                       array_fill_keys($aRequiredPHPConfigs, 'php_config') +
                                       array_fill_keys($aRequiredPHPExtensions, 'php_extennsions')
            ;
        }

        return $this->_aRequiredModules;
    }

    /**
     * Checks if curl extension is loaded
     *
     * @return integer
     */
    public function checkCurl()
    {
        return extension_loaded('curl') ? 2 : 1;
    }

    /**
     * Checks if mbstring extension is loaded
     *
     * @return integer
     */
    public function checkMbString()
    {
        return extension_loaded('mbstring') ? 2 : 1;
    }

    /**
     * Path of the shop configuration file (.env in the project root).
     */
    protected function getEnvFilePath(): string
    {
        return \OxidEsales\Eshop\Core\ConfigFile::getEnvFilePath();
    }

    /**
     * Checks if permissions on servers are correctly setup
     *
     * @param string $sPath    check path [optional]
     * @param int    $iMinPerm min permission level, default 777 [optional]
     *
     * @return int
     */
    public function checkServerPermissions($sPath = null, $iMinPerm = 777)
    {
        clearstatcache();
        $sPath = $sPath ?: getShopBasePath();

        // the configuration (.env) must be read-only in the admin and writable for setup
        $sFullPath = $this->getEnvFilePath();
        if (
            !is_readable($sFullPath) ||
            ($this->isAdmin() && is_writable($sFullPath)) ||
            (!$this->isAdmin() && !is_writable($sFullPath))
        ) {
            return 0;
        }

        $sTmp = O3_PUBLIC_LAYOUT ? INSTALLATION_ROOT_PATH . '/var/tmp/' : "$sPath/tmp/";
        $config = new \OxidEsales\Eshop\Core\ConfigFile();
        $sCfgTmp = $config->getVar('sCompileDir');
        if ($sCfgTmp && !str_contains($sCfgTmp, '<sCompileDir')) {
            $sTmp = $sCfgTmp;
        }

        $aPathsToCheck = [
            $sPath . 'out/pictures/promo/',
            $sPath . 'out/pictures/master/',
            $sPath . 'out/pictures/generated/',
            $sPath . 'out/pictures/media/', // @deprecated, use out/media instead
            $sPath . 'out/media/',
            O3_PUBLIC_LAYOUT ? dirname(OX_LOG_FILE) . '/' : $sPath . 'log/',
            $sPath . '../var/',
            $sTmp,
        ];

        // Try to create the folders, in case they do not yet exist. In case it fails, the error handling later will handle it
        // Direct instantiation (not oxNew) is intentional: this method runs during setup where the Registry/UtilsObject
        // chain is not yet fully initialised, mirroring the same pattern used in bootstrap.php.
        $fileSystem = new \OxidEsales\EshopCommunity\Core\FileSystem\FileSystem();
        $shopParentPath = dirname(rtrim(realpath($sPath) ?: $sPath, DIRECTORY_SEPARATOR));
        foreach ($aPathsToCheck as $sPathToCheck) {
            try {
                $fileSystem->createDirIfNotExists($sPathToCheck, $sPath, 0700);
            } catch (\InvalidArgumentException $e) {
                // Path may be outside $sPath (e.g. ../var/ or a configured compile dir outside source/)
                try {
                    $fileSystem->createDirIfNotExists($sPathToCheck, $shopParentPath, 0700);
                } catch (\InvalidArgumentException | \RuntimeException $e) {
                    trigger_error(
                        sprintf('Could not create required directory "%s": %s', $sPathToCheck, $e->getMessage()),
                        E_USER_WARNING
                    );
                }
            } catch (\RuntimeException $e) {
                trigger_error(
                    sprintf('Could not create required directory "%s": %s', $sPathToCheck, $e->getMessage()),
                    E_USER_WARNING
                );
            }
        }

        $iModStat = 2;
        $sPathToCheck = reset($aPathsToCheck);
        while ($sPathToCheck) {
            // missing file/folder?
            if (!file_exists($sPathToCheck)) {
                $iModStat = 0;
                break;
            }

            if (is_dir($sPathToCheck)) {
                // adding subfolders
                $aSubF = glob($sPathToCheck . '*', GLOB_ONLYDIR);
                if (is_array($aSubF)) {
                    foreach ($aSubF as $sNewFolder) {
                        $aPathsToCheck[] = $sNewFolder . '/';
                    }
                }
            }

            // testing if file permissions >= $iMinPerm
            if (!is_readable($sPathToCheck) || !is_writable($sPathToCheck)) {
                $iModStat = 0;
                break;
            }

            $sPathToCheck = next($aPathsToCheck);
        }

        return $iModStat;
    }

    /**
     * returns host, port, base dir, ssl information as assotiative array, false on error
     * takes this info from .env (via oxConfig class)
     *
     * @return array
     * @deprecated underscore prefix violates PSR12, will be renamed to "getShopHostInfoFromConfig" in next major
     */
    protected function _getShopHostInfoFromConfig() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $sShopURL = $this->getConfig()->getConfigParam('sShopURL');
        if (preg_match('#^(https?://)?([^/:]+)(:([0-9]+))?(/.*)?$#i', $sShopURL, $m)) {
            $sHost = $m[2];
            $iPort = (int) $m[4];
            $blSsl = (strtolower($m[1]) == 'https://');
            if (!$iPort) {
                $iPort = $blSsl ? 443 : 80;
            }
            $sScript = rtrim($m[5], '/') . '/';

            return [
                'host' => $sHost,
                'port' => $iPort,
                'dir'  => $sScript,
                'ssl'  => $blSsl,
            ];
        }

        return false;
    }

    /**
     * returns host, port, base dir, ssl information as assotiative array, false on error
     * takes this info from .env (via oxConfig class)
     *
     * @return array
     * @deprecated underscore prefix violates PSR12, will be renamed to "getShopSSLHostInfoFromConfig" in next major
     */
    protected function _getShopSSLHostInfoFromConfig() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $sSSLShopURL = $this->getConfig()->getConfigParam('sSSLShopURL');
        if (preg_match('#^(https?://)?([^/:]+)(:([0-9]+))?(/.*)?$#i', $sSSLShopURL, $m)) {
            $sHost = $m[2];
            $iPort = (int) $m[4];
            $blSsl = (strtolower($m[1]) == 'https://');
            if (!$iPort) {
                $iPort = $blSsl ? 443 : 80;
            }
            $sScript = rtrim($m[5], '/') . '/';

            return [
                'host' => $sHost,
                'port' => $iPort,
                'dir'  => $sScript,
                'ssl'  => $blSsl,
            ];
        }

        return false;
    }

    /**
     * returns host, port, base dir, ssl information as assotiative array, false on error
     * takes this info from _SERVER variable
     *
     * @return array
     * @deprecated underscore prefix violates PSR12, will be renamed to "getShopHostInfoFromServerVars" in next major
     */
    protected function _getShopHostInfoFromServerVars() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        // got here from setup dir
        $sScript = $_SERVER['SCRIPT_NAME'];

        // Behind a reverse proxy / TLS terminator (DDEV, Traefik, nginx ingress, load balancer) the
        // PHP process sees the *internal* scheme/port (typically plain HTTP on 80) while the client
        // reached the proxy over HTTPS. Honor the forwarded headers so the mod_rewrite self-probe
        // dials the public scheme/port the proxy serves and loops back cleanly, instead of hitting an
        // HTTP->HTTPS redirect that would make the probe undeterminable. These headers are only used
        // for the local loopback probe (never for auth or URL generation), so trusting them here is
        // harmless: a spoofed value at worst makes the probe fail and degrade to a warning.
        $blForwardedHttps = (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
                && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (isset($_SERVER['HTTP_X_FORWARDED_SSL'])
                && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on');
        $blSsl = $blForwardedHttps || (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] == 'on'));

        if (!empty($_SERVER['HTTP_X_FORWARDED_PORT'])) {
            $iPort = (int) $_SERVER['HTTP_X_FORWARDED_PORT'];
        } elseif (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) || isset($_SERVER['HTTP_X_FORWARDED_SSL'])) {
            // a proxy terminated the connection: SERVER_PORT is the internal port, not the public one
            $iPort = $blSsl ? 443 : 80;
        } else {
            $iPort = (int) $_SERVER['SERVER_PORT'];
        }
        if (!$iPort) {
            $iPort = $blSsl ? 443 : 80;
        }
        $sScript = rtrim(dirname($sScript, 2), '/') . '/';

        return [
            'host' => $_SERVER['HTTP_HOST'],
            'port' => $iPort,
            'dir'  => $sScript,
            'ssl'  => $blSsl,
        ];
    }

    /**
     * returns host, port, current script, ssl information as assotiative array, false on error
     *
     * @return array
     * @deprecated underscore prefix violates PSR12, will be renamed to "getShopHostInfo" in next major
     */
    protected function _getShopHostInfo() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        if ($this->isAdmin()) {
            return $this->_getShopHostInfoFromConfig();
        }

        return $this->_getShopHostInfoFromServerVars();
    }

    /**
     * returns host, port, current script, ssl information as assotiative array, false on error
     * Takes ssl address from config so important only in admin.
     *
     * @return array
     * @deprecated underscore prefix violates PSR12, will be renamed to "getShopSSLHostInfo" in next major
     */
    protected function _getShopSSLHostInfo() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        if ($this->isAdmin()) {
            return $this->_getShopSSLHostInfoFromConfig();
        }

        return false;
    }

    /**
     * Checks if mod_rewrite extension is loaded.
     * Checks for all address.
     *
     * @return integer
     */
    public function checkModRewrite()
    {
        $iModStat = null;
        $aHostInfo = $this->_getShopHostInfo();
        $iModStat = $this->_checkModRewrite($aHostInfo);

        $aSSLHostInfo = $this->_getShopSSLHostInfo();
        // Don't need to check if mod status is already failed.
        if (0 != $iModStat && $aSSLHostInfo) {
            $iSSLModStat = $this->_checkModRewrite($aSSLHostInfo);

            // Send if failed, even if couldn't check another
            if (0 == $iSSLModStat) {
                return 0;
            } elseif (1 == $iSSLModStat || 1 == $iModStat) {
                return 1;
            }

            return min($iModStat, $iSSLModStat);
        }

        return $iModStat;
    }

    /**
     * Checks if mod_rewrite extension is loaded.
     * Checks for one address.
     *
     * @param array $aHostInfo host info to open socket
     *
     * @return integer
     * @deprecated underscore prefix violates PSR12, will be renamed to "isModeRewriteExtensionLoaded" in next major
     */
    protected function _checkModRewrite($aHostInfo) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $sOut = $this->_getModRewriteResponse($aHostInfo);

        if ($sOut !== false) {
            // The probe (POST oxseo.php?mod_rewrite_module_is=off) reached a server that answered.
            // Classify three ways instead of two, so an undeterminable answer does not block setup:
            //   - 'mod_rewrite_on'  -> the RewriteRule rewrote off->on, mod_rewrite is confirmed working
            //   - 'mod_rewrite_off' -> the request reached oxseo.php unrewritten, mod_rewrite is genuinely off
            //   - neither marker    -> a redirect / reverse proxy / TLS terminator (e.g. DDEV) answered;
            //                          we cannot tell, so warn instead of blocking the install
            if (str_contains($sOut, 'mod_rewrite_on')) {
                $iModStat = static::MODULE_STATUS_OK;
            } elseif (str_contains($sOut, 'mod_rewrite_off')) {
                $iModStat = static::MODULE_STATUS_BLOCKS_SETUP;
            } else {
                $iModStat = static::MODULE_STATUS_UNABLE_TO_DETECT;
            }
        } else {
            if (function_exists('apache_get_modules')) {
                // mod_rewrite missing from the loaded modules is positive proof it is absent;
                // its presence does not assure it is enabled for this host, so only flag the minimum.
                $iModStat = in_array('mod_rewrite', apache_get_modules())
                    ? static::MODULE_STATUS_FITS_MINIMUM_REQUIREMENTS
                    : static::MODULE_STATUS_BLOCKS_SETUP;
            } else {
                $iModStat = static::MODULE_STATUS_UNABLE_TO_DETECT;
            }
        }

        return $iModStat;
    }

    /**
     * Builds the stream context for the mod_rewrite self-probe.
     *
     * When the shop is reached over TLS and the operator has explicitly opted in via the
     * blAllowSelfSignedCertificates config flag (development only, default off), peer
     * verification is relaxed so the loopback probe can complete against a self-signed
     * certificate. In every other case certificate verification stays on.
     *
     * The flag is read from the DB-less ConfigFile (.env), never the DB-backed
     * Config: this probe runs during the Setup System Requirements step, before a database
     * is configured, so touching Config::getConfigParam() there would trigger a DB load and
     * break the requirements page on a fresh install. Same DB-less rationale as
     * checkServerPermissions() (which reads .env via ConfigFile too); here we use
     * the ConfigFile instance bootstrap.php already registered in the Registry.
     *
     * @param array $aHostInfo host info (host, port, dir, ssl)
     *
     * @return resource stream context
     * @deprecated underscore prefix violates PSR12, will be renamed to "buildModRewriteStreamContext" in next major
     */
    protected function _buildModRewriteStreamContext($aHostInfo) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $aOptions = [];
        $blAllowSelfSigned = (bool) \OxidEsales\Eshop\Core\Registry::get(\OxidEsales\Eshop\Core\ConfigFile::class)
            ->getVar('blAllowSelfSignedCertificates');
        if (!empty($aHostInfo['ssl']) && $blAllowSelfSigned) {
            $aOptions['ssl'] = [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ];
        }

        return stream_context_create($aOptions);
    }

    /**
     * Performs the mod_rewrite self-probe: opens a socket back to the shop and POSTs to
     * oxseo.php?mod_rewrite_module_is=off, returning the raw HTTP response.
     *
     * @param array $aHostInfo host info (host, port, dir, ssl)
     *
     * @return string|false the raw response, or false if the socket could not be opened
     */
    protected function _getModRewriteResponse($aHostInfo) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $sScheme = $aHostInfo['ssl'] ? 'ssl' : 'tcp';
        $sRemote = $sScheme . '://' . $aHostInfo['host'] . ':' . $aHostInfo['port'];
        $rContext = $this->_buildModRewriteStreamContext($aHostInfo);
        if (!($rFp = @stream_socket_client($sRemote, $iErrNo, $sErrStr, 10, STREAM_CLIENT_CONNECT, $rContext))) {
            return false;
        }

        $sReq = "POST {$aHostInfo['dir']}oxseo.php?mod_rewrite_module_is=off HTTP/1.1\r\n";
        $sReq .= "Host: {$aHostInfo['host']}\r\n";
        $sReq .= "User-Agent: O3-Shop setup\r\n";
        $sReq .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $sReq .= "Content-Length: 0\r\n"; // empty post
        $sReq .= "Connection: close\r\n\r\n";

        $sOut = '';
        fwrite($rFp, $sReq);
        while (!feof($rFp)) {
            $sOut .= fgets($rFp, 100);
        }
        fclose($rFp);

        return $sOut;
    }

    /**
     * Checks if activated allow_url_fopen and fsockopen on port 80 possible
     *
     * @return integer
     */
    public function checkAllowUrlFopen()
    {
        $resultAllowUrlFopen = @ini_get('allow_url_fopen');
        $resultAllowUrlFopen = strcasecmp('1', $resultAllowUrlFopen);

        if (0 === $resultAllowUrlFopen && 2 === $this->checkFsockopen()) {
            return 2;
        }
        return 1;
    }

    /**
     * Check if fsockopen on port 80 possible
     *
     * @return integer
     */
    public function checkFsockopen()
    {
        $result = 1;
        $iErrNo = 0;
        $sErrStr = '';
        if ($oRes = @fsockopen('olc.oxid-esales.com', 80, $iErrNo, $sErrStr, 10)) {
            $result = 2;
            fclose($oRes);
        }
        return $result;
    }

    /**
     * Checks supported PHP versions.
     *
     * @deprecated since v6.5.1 (2020-02-12)
     *
     * @return integer
     */
    public function checkPhpVersion()
    {
        $requirementFits = null;

        $minimalRequiredVersion = '8.2.0';
        $minimalRecommendedVersion = $minimalRequiredVersion;
        $maximalRecommendedVersion = '8.5.9999';

        $installedPhpVersion = $this->getPhpVersion();

        if (version_compare($installedPhpVersion, $minimalRequiredVersion, '<')) {
            $requirementFits = static::MODULE_STATUS_BLOCKS_SETUP;
        }

        if (
            is_null($requirementFits) &&
            version_compare($installedPhpVersion, $minimalRecommendedVersion, '>=') &&
            version_compare($installedPhpVersion, $maximalRecommendedVersion, '<=')
        ) {
            $requirementFits = static::MODULE_STATUS_OK;
        }

        $requirementFits ??= static::MODULE_STATUS_FITS_MINIMUM_REQUIREMENTS;

        return $requirementFits;
    }

    /**
     * Gets PHP version.
     *
     * @return float|string
     */
    public function getPhpVersion()
    {
        return PHP_VERSION;
    }

    /**
     * Checks if apache server variables REQUEST_URI or SCRIPT_URI are set
     *
     * @return integer
     */
    public function checkRequestUri()
    {
        return (isset($_SERVER['REQUEST_URI']) || isset($_SERVER['SCRIPT_URI'])) ? 2 : 0;
    }

    /**
     * Check if DOM extension is loaded
     *
     * @return integer
     */
    public function checkPhpXml()
    {
        return extension_loaded('dom') ? 2 : 0;
    }

    /**
     * Checks if JSON extension is loaded
     *
     * @return integer
     */
    public function checkJSon()
    {
        return extension_loaded('json') ? 2 : 0;
    }

    /**
     * Checks if iconv extension is loaded
     *
     * @return integer
     */
    public function checkIConv()
    {
        return extension_loaded('iconv') ? 2 : 0;
    }

    /**
     * Checks if tokenizer extension is loaded
     *
     * @return integer
     */
    public function checkTokenizer()
    {
        return extension_loaded('tokenizer') ? 2 : 0;
    }

    /**
     * Checks if bcmath extension is loaded
     *
     * @return integer
     */
    public function checkBcMath()
    {
        return extension_loaded('bcmath') ? 2 : 1;
    }

    /**
     * Checks if openssl extension is loaded
     *
     * @return integer
     */
    public function checkOpenSsl()
    {
        return extension_loaded('openssl') ? 2 : 1;
    }

    /**
     * Checks if SOAP extension is loaded
     *
     * @return integer
     */
    public function checkSoap()
    {
        return extension_loaded('soap') ? 2 : 1;
    }

    /**
     * Checks if mysql5 extension is loaded.
     *
     * @return integer
     */
    public function checkMysqlConnect()
    {
        $iModStat = extension_loaded('pdo_mysql') ? 2 : 0;
        return $iModStat;
    }

    /**
     * @param $installedVersion
     *
     * @return bool
     * @throws \OxidEsales\Eshop\Core\Exception\DatabaseConnectionException
     */
    public function checkDatabaseVersionIsAllowed($installedVersion = null): bool
    {
        if ($installedVersion === null) {
            $resultContainingDatabaseVersion = \OxidEsales\Eshop\Core\DatabaseProvider::getDb()->getRow("SHOW VARIABLES LIKE 'version'");
            $installedVersion = $resultContainingDatabaseVersion[1];
        }

        /** @var DatabaseCheckerBridgeInterface $dbChecker */
        $dbChecker = ContainerFactory::getInstance()->getContainer()->get(DatabaseCheckerBridgeInterface::class);
        return $dbChecker->version($installedVersion)->isAllowed();
    }

    /**
     * Checks if current mysql version matches requirements
     * @param string $installedVersion MySQL version
     * @return int
     *
     * @deprecated since O3 v1.0.0 (2020-02-12); method will be removed completely. Use checkDatabaseVersionIsAllowed() instead
     */
    public function checkMysqlVersion($installedVersion = null)
    {
        return static::MODULE_STATUS_OK;
    }

    /**
     * Checks if GDlib extension is loaded
     *
     * @return integer
     */
    public function checkGdInfo()
    {
        $iModStat = extension_loaded('gd') ? 1 : 0;
        $iModStat = function_exists('imagecreatetruecolor') ? 2 : $iModStat;
        $iModStat = function_exists('imagecreatefromgif') ? $iModStat : 0;
        $iModStat = function_exists('imagecreatefromjpeg') ? $iModStat : 0;
        $iModStat = function_exists('imagecreatefrompng') ? $iModStat : 0;

        return $iModStat;
    }

    /**
     * Checks if GD is built with FreeType support (imagettftext), required to
     * render text into images, e.g. the EU guarantee label.
     *
     * @return integer
     */
    public function checkGdFreetype()
    {
        return function_exists('imagettftext')
            ? static::MODULE_STATUS_OK
            : static::MODULE_STATUS_BLOCKS_SETUP;
    }

    /**
     * Checks if ini set is allowed
     *
     * @return integer
     */
    public function checkIniSet()
    {
        return (@ini_set('memory_limit', @ini_get('memory_limit')) !== false) ? 2 : 0;
    }

    /**
     * Checks memory limit.
     *
     * @param string $sMemLimit memory limit to compare with requirements
     *
     * @return integer
     */
    public function checkMemoryLimit($sMemLimit = null)
    {
        $sMemLimit ??= @ini_get('memory_limit');

        if ($sMemLimit) {
            $sDefLimit = $this->_getMinimumMemoryLimit();
            $sRecLimit = $this->_getRecommendMemoryLimit();

            $iMemLimit = $this->_getBytes($sMemLimit);

            if ($iMemLimit === '-1') {
                // -1 is equivalent to no memory limit
                $iModStat = 2;
            } else {
                $iModStat = ($iMemLimit >= $this->_getBytes($sDefLimit)) ? 1 : 0;
                $iModStat = $iModStat ? (($iMemLimit >= $this->_getBytes($sRecLimit)) ? 2 : $iModStat) : $iModStat;
            }
        } else {
            $iModStat = -1;
        }

        return $iModStat;
    }

    /**
     * Additional sql: do not check collation for \OxidEsales\Eshop\Core\SystemRequirements::$_aException columns
     *
     * @return string
     * @deprecated underscore prefix violates PSR12, will be renamed to "getAdditionalCheck" in next major
     */
    protected function _getAdditionalCheck() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $sSelect = '';
        foreach ($this->_aException as $sTable => $sColumn) {
            $sSelect .= 'and ( TABLE_NAME != "' . $sTable . '" and COLUMN_NAME != "' . $sColumn . '" ) ';
        }

        return $sSelect;
    }

    /**
     * Checks tables and columns (\OxidEsales\Eshop\Core\SystemRequirements::$_aColumns) collation
     *
     * @return array
     */
    public function checkCollation()
    {
        $myConfig = $this->getConfig();

        $aCollations = [];
        $sCollation = '';
        $sSelect = 'select TABLE_NAME, COLUMN_NAME, COLLATION_NAME from INFORMATION_SCHEMA.columns
                    where TABLE_NAME not like "oxv\_%" and table_schema = "' . $myConfig->getConfigParam('dbName') . '"
                    and COLUMN_NAME in ("' . implode('", "', $this->_aColumns) . '") ' . $this->_getAdditionalCheck() .
                   'ORDER BY TABLE_NAME, COLUMN_NAME DESC;';
        $aRez = \OxidEsales\Eshop\Core\DatabaseProvider::getDb()->getAll($sSelect);
        foreach ($aRez as $aRetTable) {
            if (!$sCollation) {
                $sCollation = $aRetTable[2];
            } else {
                if ($aRetTable[2] && $sCollation != $aRetTable[2]) {
                    $aCollations[$aRetTable[0]][$aRetTable[1]] = $aRetTable[2];
                }
            }
        }

        if ($this->_blSysReqStatus === null) {
            $this->_blSysReqStatus = true;
        }
        if (count($aCollations) > 0) {
            $this->_blSysReqStatus = false;
        }

        return $aCollations;
    }

    /**
     * Checks if database cluster is installed
     *
     * @return integer
     */
    public function checkDatabaseCluster()
    {
        return 2;
    }

    /**
     * Checks if PCRE unicode support is turned off/on. Should be on.
     *
     * @return integer
     */
    public function checkUnicodeSupport()
    {
        return (@preg_match('/\pL/u', 'a') == 1) ? 2 : 1;
    }

    /**
     * Checks if php_admin_flag file_uploads is ON
     *
     * @return integer
     */
    public function checkFileUploads()
    {
        $dUploadFile = -1;
        $sFileUploads = @ini_get('file_uploads');
        if ($sFileUploads !== false) {
            if ($sFileUploads && ($sFileUploads == '1' || strtolower($sFileUploads) == 'on')) {
                $dUploadFile = 2;
            } else {
                $dUploadFile = 1;
            }
        }

        return $dUploadFile;
    }

    /**
     * Checks system requirements status
     *
     * @return bool
     */
    public function getSysReqStatus()
    {
        if ($this->_blSysReqStatus == null) {
            $this->_blSysReqStatus = true;
            $this->getSystemInfo();
            $this->checkCollation();
        }

        return $this->_blSysReqStatus;
    }

    /**
     * Runs through modules array and checks if current system fits requirements.
     * Returns array with module info:
     *   array( $sGroup, $sModuleName, $sModuleState ):
     *     $sGroup       - group of module
     *     $sModuleName  - name of checked module
     *     $sModuleState - module state:
     *       -1 - unable to datect, should not block
     *        0 - missing, blocks setup
     *        1 - fits min requirements
     *        2 - exists required or better
     *
     * @return array $aSysInfo
     */
    public function getSystemInfo()
    {
        $aSysInfo = [];
        $aRequiredModules = $this->getRequiredModules();
        $this->_blSysReqStatus = true;
        foreach ($aRequiredModules as $sModule => $sGroup) {
            if (isset($aSysInfo[$sGroup]) && !$aSysInfo[$sGroup]) {
                $aSysInfo[$sGroup] = [];
            }
            $iModuleState = $this->getModuleInfo($sModule);
            $aSysInfo[$sGroup][$sModule] = $iModuleState;
            $this->_blSysReqStatus = $this->_blSysReqStatus && (bool) abs($iModuleState);
        }

        return $aSysInfo;
    }

    /**
     * Apply given filter function to all iterations of SystemRequirementInfo array.
     *
     * @param array    $systemRequirementsInfo
     * @param \Closure $filterFunction         Filter function used for the update of actual values; Function will
     *                                         receive the same arguments as provided from
     *                                         `iterateThroughSystemRequirementsInfo` method.
     *
     * @return array An array which is in the same format as the main input argument but with updated data.
     */
    public static function filter($systemRequirementsInfo, $filterFunction)
    {
        $iterator = static::iterateThroughSystemRequirementsInfo($systemRequirementsInfo);

        foreach ($iterator as [$groupId, $moduleId, $moduleState]) {
            $systemRequirementsInfo[$groupId][$moduleId] = $filterFunction($groupId, $moduleId, $moduleState);
        }

        return $systemRequirementsInfo;
    }

    /**
     * Returns passed module state
     *
     * @param string $sModule module name to check
     *
     * @return integer|null $iModStat
     */
    public function getModuleInfo($sModule = null)
    {
        if ($sModule) {
            $iModStat = null;
            $sCheckFunction = 'check' . str_replace(' ', '', ucwords(str_replace('_', ' ', $sModule)));
            $iModStat = $this->$sCheckFunction();

            return $iModStat;
        }

        return null;
    }

    /**
     * Returns true if given module state is acceptable for setup process to continue.
     *
     * @param array $systemRequirementsInfo
     * @return bool
     */
    public static function canSetupContinue($systemRequirementsInfo)
    {
        $iterator = static::iterateThroughSystemRequirementsInfo($systemRequirementsInfo);

        foreach ($iterator as [$groupId, $moduleId, $moduleState]) {
            if ($moduleState === static::MODULE_STATUS_BLOCKS_SETUP) {
                return false;
            }
        }

        return true;
    }

    /**
     * Iterates through given SystemRequirementsInfo returning three items:
     *
     *   - GroupId
     *   - ModuleId
     *   - ModuleState
     *
     * @param array $systemRequirementsInfo
     * @return \Generator Iterator which yields [group_id, module_id, module_state].
     */
    public static function iterateThroughSystemRequirementsInfo($systemRequirementsInfo)
    {
        foreach ($systemRequirementsInfo as $groupId => $modules) {
            foreach ($modules as $moduleId => $moduleState) {
                yield [$groupId, $moduleId, $moduleState];
            }
        }
    }

    /**
     * Returns or prints url for info about missing web service configuration
     *
     * @param string $sIdent Module identifier
     *
     * @return mixed
     */
    public function getReqInfoUrl($sIdent)
    {
        $sUrl = $this->_sReqInfoUrl;
        $aInfoMap = $this->_aInfoMap;
        $aPreparationInfoMap = $this->_aPreparationInfoMap;

        // only known will be anchored
        if (isset($aInfoMap[$sIdent])) {
            $sUrl .= '#' . $aInfoMap[$sIdent];
        } elseif (isset($aPreparationInfoMap[$sIdent])) {
            $sUrl = $this->_sPreparationInfoUrl . '#' . $aPreparationInfoMap[$sIdent];
        }

        return $sUrl;
    }

    /**
     * Parses and calculates given string form byte size value
     *
     * @param string $sBytes string form byte value (64M, 32K etc)
     *
     * @return int
     * @deprecated underscore prefix violates PSR12, will be renamed to "getBytes" in next major
     */
    protected function _getBytes($sBytes) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        $sBytes = trim($sBytes);
        $sLast = strtolower($sBytes[strlen($sBytes) - 1]);
        switch ($sLast) {
            // The 'G' modifier is available since PHP 5.1.0
            // gigabytes
            case 'g':
                $sBytes *= 1024;
                // megabytes
                // no break
            case 'm':
                $sBytes *= 1024;
                // kilobytes
                // no break
            case 'k':
                $sBytes *= 1024;
                break;
        }

        return $sBytes;
    }

    /**
     * check if given template contains the given block
     *
     * @param string $sTemplate  template file name
     * @param string $sBlockName block name
     *
     * @see getMissingTemplateBlocks
     *
     * @return bool
     * @deprecated underscore prefix violates PSR12, will be renamed to "checkTemplateBlock" in next major
     */
    protected function _checkTemplateBlock($sTemplate, $sBlockName) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        /** @var TemplateLoaderInterface $templateLoader */
        $templateLoader = $this->getContainer()->get('oxid_esales.templating.template.loader');
        if (!$templateLoader->exists($sTemplate)) {
            $templateLoader = $this->getContainer()->get('oxid_esales.templating.admin.template.loader');
            if (!$templateLoader->exists($sTemplate)) {
                return false;
            }
        }

        $sFile = $templateLoader->getContext($sTemplate);
        $sBlockNameQuoted = preg_quote($sBlockName, '/');

        return (bool) preg_match('/\[\{\s*block\s+name\s*=\s*([\'"])' . $sBlockNameQuoted . '\1\s*\}\]/is', $sFile);
    }

    /**
     * returns array of missing template block files:
     *  1. checks db for registered blocks
     *  2. checks each block if it exists in currently used theme templates
     * returned array components are of form array(module name, block name, template file)
     * only active (oxactive==1) blocks are checked
     *
     * @return array
     */
    public function getMissingTemplateBlocks()
    {
        $result = [];
        $analized = [];

        $blockRecords = $this->fetchBlockRecords();

        if ($blockRecords != false && $blockRecords->count() > 0) {
            while (!$blockRecords->EOF) {
                $template = $blockRecords->fields['OXTEMPLATE'];
                $blockName = $blockRecords->fields['OXBLOCKNAME'];

                if (isset($analized[$template], $analized[$template][$blockName])) {
                    $blockExistsInTemplate = $analized[$template][$blockName];
                } else {
                    $blockExistsInTemplate = $this->_checkTemplateBlock($template, $blockName);
                    $analized[$template][$blockName] = $blockExistsInTemplate;
                }

                if (!$blockExistsInTemplate) {
                    $result[] = [
                        'module'   => $blockRecords->fields['OXMODULE'],
                        'block'    => $blockName,
                        'template' => $template,
                    ];
                }

                $blockRecords->fetchRow();
            }
        }

        return $result;
    }

    /**
     * Fetch the active template blocks for the active shop and the active theme.
     *
     * @todo extract oxtplblocks query to ModuleTemplateBlockRepository
     *
     * @return ResultSetInterface The active template blocks for the active shop and the active theme.
     */
    protected function fetchBlockRecords()
    {
        $activeThemeId = oxNew(\OxidEsales\Eshop\Core\Theme::class)->getActiveThemeId();
        $config = $this->getConfig();
        $database = \OxidEsales\Eshop\Core\DatabaseProvider::getDb(\OxidEsales\Eshop\Core\DatabaseProvider::FETCH_MODE_ASSOC);

        $query = "select * from oxtplblocks where oxactive = 1 and oxshopid = :oxshopid and oxtheme in ('', :oxtheme)";

        return $database->select($query, [
            ':oxshopid' => $config->getShopId(),
            ':oxtheme' => $activeThemeId,
        ]);
    }

    /**
     * Check if correct AutoStart setting.
     *
     * @return bool
     */
    public function checkSessionAutostart()
    {
        $sStatus = (strtolower((string) @ini_get('session.auto_start')));

        return in_array($sStatus, ['on', '1']) ? 0 : 2;
    }

    /**
     * Return minimum memory limit by edition.
     *
     * @return string
     * @deprecated underscore prefix violates PSR12, will be renamed to "getMinimumMemoryLimit" in next major
     */
    protected function _getMinimumMemoryLimit() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        return '32M';
    }

    /**
     * Return recommend memory limit by edition.
     *
     * @return string
     * @deprecated underscore prefix violates PSR12, will be renamed to "getRecommendMemoryLimit" in next major
     */
    protected function _getRecommendMemoryLimit() // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        return '60M';
    }

    /**
     * @internal
     *
     * @return \Psr\Container\ContainerInterface
     */
    protected function getContainer()
    {
        return ContainerFactory::getInstance()->getContainer();
    }
}
