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

namespace OxidEsales\EshopCommunity\Tests\Unit\Core;

use OxidEsales\Eshop\Core\ConfigFile;

class OxConfigFileTest extends \OxidTestCase
{
    /** @var array<string, array{env: ?string, server: ?string, process: string|false}> each source restored on its own */
    private array $envBackup = [];

    protected function tearDown(): void
    {
        foreach ($this->envBackup as $name => $backup) {
            $this->writeEnv($name, null);
            if ($backup['env'] !== null) {
                $_ENV[$name] = $backup['env'];
            }
            if ($backup['server'] !== null) {
                $_SERVER[$name] = $backup['server'];
            }
            if ($backup['process'] !== false) {
                putenv("$name={$backup['process']}");
            }
        }
        $this->envBackup = [];
        parent::tearDown();
    }

    private function setEnv(string $name, ?string $value): void
    {
        if (!array_key_exists($name, $this->envBackup)) {
            $this->envBackup[$name] = ['env' => $_ENV[$name] ?? null, 'server' => $_SERVER[$name] ?? null, 'process' => getenv($name)];
        }
        $this->writeEnv($name, $value);
    }

    private function writeEnv(string $name, ?string $value): void
    {
        if ($value === null) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        } else {
            $_ENV[$name] = $_SERVER[$name] = $value;
            putenv("$name=$value");
        }
    }

    public function testGetVar()
    {
        $configFile = new ConfigFile();
        $configFile->setFile($this->createFile('config.inc.php', '<?php $this->testVar = "testValue";'));

        $this->assertSame('testValue', $configFile->getVar('testVar'));
    }

    public function testSetVar()
    {
        $configFile = new ConfigFile();
        $configFile->setVar('testVar', 'testValue');

        $this->assertSame('testValue', $configFile->getVar('testVar'));
    }

    public function testIsVarSet()
    {
        $configFile = new ConfigFile();
        $configFile->setFile($this->createFile('config.inc.php', '<?php $this->testVar = "testValue";'));

        $this->assertTrue($configFile->isVarSet('testVar'));
        $this->assertFalse($configFile->isVarSet('nonExistingVar'));
    }

    public function testGetVarsContainsCoreAndCustomValues()
    {
        $configFile = new ConfigFile();
        $configFile->setFile($this->createFile('config.inc.php', '<?php $this->testVar = "testValue";'));

        $vars = $configFile->getVars()['dynamicProperties'];
        $this->assertSame('testValue', $vars['testVar']);
        $this->assertArrayHasKey('dbHost', $vars);
    }

    public function testSetVarOverridesLoadedValue()
    {
        $configFile = new ConfigFile();
        $configFile->setVar('iDebug', 5);

        $this->assertSame(5, $configFile->getVar('iDebug'));
    }

    public function testLoadsCoreFileWhenPassedPathDoesNotExist()
    {
        $this->setEnv('O3SHOP_CONF_DBNAME', 'from_env');

        // OXID 6.4 modules still pass the old project path
        $configFile = new ConfigFile('/does/not/exist/config.inc.php');

        $this->assertSame('from_env', $configFile->getVar('dbName'));
    }

    public function testPassedLegacyFileIsNotLoaded()
    {
        $legacy = $this->createFile('config.inc.php', '<?php $this->legacyOnly = "x";');

        $configFile = new ConfigFile($legacy);

        $this->assertNull($configFile->getVar('legacyOnly'));
    }

    public function testGenericVariableSetsAnyOtherSettingByItsExactName()
    {
        $this->setEnv('O3SHOP_CONF_toscaUrl', 'https://tosca.example/script.js');
        $this->setEnv('O3SHOP_CONF_blTroFeature', 'false');
        $this->setEnv('O3SHOP_CONF_iTroLimit', '25');
        $this->setEnv('O3SHOP_CONF_aTroHosts', 'a.example, b.example');
        $this->setEnv('O3SHOP_CONF_aTroMap', '{"de": 1, "en": 2}');

        $configFile = new ConfigFile();

        $this->assertSame('https://tosca.example/script.js', $configFile->getVar('toscaUrl'));
        $this->assertFalse($configFile->getVar('blTroFeature'));
        $this->assertSame(25, $configFile->getVar('iTroLimit'));
        $this->assertSame(['a.example', 'b.example'], $configFile->getVar('aTroHosts'));
        $this->assertSame(['de' => 1, 'en' => 2], $configFile->getVar('aTroMap'));
    }

    public function testDocumentedVariableWinsOverTheGenericOne()
    {
        // blUseRightsRoles is a bitmask despite its bl prefix; its documented variable keeps the int type
        $this->setEnv('O3SHOP_CONF_USERIGHTSROLES', '2');
        $this->setEnv('O3SHOP_CONF_blUseRightsRoles', '0');

        $configFile = new ConfigFile();

        $this->assertSame(2, $configFile->getVar('blUseRightsRoles'));
    }

    public function testUppercaseVariablesAreNotGenericSettings()
    {
        $this->setEnv('O3SHOP_CONF_SOMETHINGUNKNOWN', 'x');

        $configFile = new ConfigFile();

        $this->assertNull($configFile->getVar('SOMETHINGUNKNOWN'));
    }

    public function testMissingEnvVariableFallsBackToDefault()
    {
        $this->setEnv('O3SHOP_CONF_ROBOTS', null);
        $this->setEnv('O3SHOP_CONF_BASKETRESERVATIONCLEANPERREQUEST', null);

        $configFile = new ConfigFile();

        $this->assertContains('googlebot', $configFile->getVar('aRobots'));
        $this->assertSame(200, $configFile->getVar('iBasketReservationCleanPerRequest'));
    }

    public function testFalsyEnvValueIsKept()
    {
        $this->setEnv('O3SHOP_CONF_SHOWUPDATEVIEWS', '0');
        $this->setEnv('O3SHOP_CONF_DEBUGSLOWQUERYTIME', '0');

        $configFile = new ConfigFile();

        $this->assertFalse($configFile->getVar('blShowUpdateViews'));
        $this->assertSame(0, $configFile->getVar('iDebugSlowQueryTime'));
    }

    public function testCommaListIsSplitAndEmptyListIsDefault()
    {
        $this->setEnv('O3SHOP_CONF_ALLOWEDUPLOADTYPES', 'jpg, png');
        $this->setEnv('O3SHOP_CONF_ROBOTSEXCEPT', '');
        $this->setEnv('O3SHOP_CONF_USERCOMPONENTNAMES', '');

        $configFile = new ConfigFile();

        $this->assertSame(['jpg', 'png'], $configFile->getVar('aAllowedUploadTypes'));
        $this->assertSame([], $configFile->getVar('aRobotsExcept'));
        $this->assertNull($configFile->getVar('aUserComponentNames'));
    }

    public function testUnconfiguredDatabaseKeepsSetupPlaceholder()
    {
        $this->setEnv('O3SHOP_CONF_DBHOST', null);

        $configFile = new ConfigFile();

        $this->assertSame('<dbHost>', $configFile->getVar('dbHost'));
    }

    public function testOptionalValueIsOnlySetWhenGiven()
    {
        $this->setEnv('O3SHOP_CONF_CONFIGKEY', null);
        $this->assertFalse((new ConfigFile())->isVarSet('sConfigKey'));

        $this->setEnv('O3SHOP_CONF_CONFIGKEY', 'myKey');
        $this->assertSame('myKey', (new ConfigFile())->getVar('sConfigKey'));
    }

    public function testCoreConfigFileLivesInCore()
    {
        $this->assertSame(
            realpath(VENDOR_PATH . '/../source/Core/config.inc.php') ?: realpath(getShopBasePath() . '/Core/config.inc.php'),
            realpath(ConfigFile::getCoreConfigFilePath())
        );
    }

    public function testEnvFilePathIsInProjectRoot()
    {
        $this->assertSame('.env', basename(ConfigFile::getEnvFilePath()));
        $this->assertDirectoryExists(dirname(ConfigFile::getEnvFilePath()) . '/vendor');
    }
}
