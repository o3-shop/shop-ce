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

/**
 * Wraps and provides getters for the shop configuration. The values come from
 * `.env` through the core file Core/config.inc.php; there is no project-level
 * config.inc.php any more.
 */
class ConfigFile
{
    use DynamicPropertiesTrait;

    /**
     * Initializes the instance. Loads the configuration from the core file.
     *
     * @param string|null $fileName Ignored. Kept so that callers passing the former
     *                              project config.inc.php keep working; use setFile()
     *                              to load an additional file on top.
     */
    public function __construct($fileName = null) // @phpstan-ignore constructor.unusedParameter
    {
        $this->_loadVars(self::getCoreConfigFilePath());
    }

    /**
     * Path of the core configuration file, which reads every value from `.env`.
     */
    public static function getCoreConfigFilePath(): string
    {
        return __DIR__ . DIRECTORY_SEPARATOR . 'config.inc.php';
    }

    /**
     * Path of the `.env` file in the project root (the directory of the root composer.json).
     */
    public static function getEnvFilePath(): string
    {
        return rtrim(\Composer\InstalledVersions::getRootPackage()['install_path'], '/\\')
            . DIRECTORY_SEPARATOR . '.env';
    }

    /**
     * Returns loaded variable value by name.
     *
     * @param string $varName Variable name
     *
     * @return mixed
     */
    public function getVar($varName)
    {
        return $this->$varName ?? null;
    }

    /**
     * Set config variable.
     *
     * @param string $varName Variable name
     * @param string $value   Variable value
     */
    public function setVar($varName, $value)
    {
        $this->$varName = $value;
    }

    /**
     * Checks by name if variable is set
     *
     * @param string $varName Variable name
     *
     * @return bool
     */
    public function isVarSet($varName)
    {
        return isset($this->$varName);
    }

    /**
     * Returns all loaded vars as an array
     *
     * @return array<string, mixed>
     */
    public function getVars()
    {
        return get_object_vars($this);
    }

    /**
     * Sets custom config file to include
     *
     * @param string $fileName custom configuration file name
     */
    public function setFile($fileName)
    {
        if (is_readable($fileName)) {
            $this->_loadVars($fileName);
        }
    }
    /**
     * Performs variable loading from configuration file by including the php file.
     * It works with current configuration file format well,
     * however in case the variable storage format is not satisfactory
     * this method is a subject to be changed.
     *
     * @param string $fileName Configuration file name
     */
    private function _loadVars($fileName) // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    {
        include $fileName;
    }
}
