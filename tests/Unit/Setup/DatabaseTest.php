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

namespace OxidEsales\EshopCommunity\Tests\Unit\Setup;

use Exception;
use oxDb;
use OxidEsales\EshopCommunity\Setup\Database;
use OxidEsales\EshopCommunity\Setup\Utilities;
use PDO;
use StdClass;

require_once getShopBasePath() . '/Setup/functions.php';

/**
 * Class TestSetupDatabase
 *
 * @package OxidEsales\EshopCommunity\Tests\Unit\Setup
 */
class TestSetupDatabase extends \OxidEsales\EshopCommunity\Setup\Database
{
    protected $sessionMock = null;
    protected $languageMock = null;

    public function __construct($sessionMock, $languageMock)
    {
        $this->sessionMock = $sessionMock;
        $this->languageMock = $languageMock;
    }

    /**
     * Returns requested instance object.
     * Test helper to mock session instance.
     *
     * @param string $instanceName instance name
     *
     * @return Core
     */
    public function getInstance($instanceName)
    {
        if ('session' === strtolower($instanceName)) {
            return $this->sessionMock;
        }
        if ('language' === strtolower($instanceName)) {
            return $this->languageMock;
        }

        return parent::getInstance($instanceName);
    }
}

/**
 * SetupDb tests
 */
class DatabaseTest extends \OxidTestCase
{
    /** @var array Queries will be logged here. */
    private $loggedQueries;

    /**
     * Resets logged queries.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->loggedQueries = new StdClass();
    }

    /**
     * Testing SetupDb::execSql()
     */
    public function testExecSqlBadConnection()
    {
        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['getConnection']);
        $database->expects($this->any())->method('getConnection')->will($this->throwException(new Exception('Test')));

        $this->expectException('Exception');
        $this->expectExceptionMessage('Test');
        $database->execSql('select 1 + 1');
    }

    /**
     * Testing SetupDb::execSql()
     */
    public function testExecSql()
    {
        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['getConnection']);
        $database->expects($this->once())->method('getConnection')->will($this->returnValue($this->createConnection()));

        $result = $database->execSql('select 1 + 1')->fetch();
        $this->assertSame(2, (int)$result[0]);
    }

    /**
     * Testing SetupDb::queryFile()
     */
    public function testQueryFileNotExistingFile()
    {
        $setup = $this->getMock('Setup', ['getStep', 'setNextStep']);
        $setup->expects($this->once())->method('getStep')->with($this->equalTo('STEP_DB_INFO'));
        $setup->expects($this->once())->method('setNextStep');

        $language = $this->getMock('Language', ['getText']);
        $language->expects($this->once())->method('getText');

        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['getInstance']);

        $database->expects($this->exactly(2))
            ->method('getInstance')
            ->withConsecutive(
                [$this->equalTo('Setup')],
                [$this->equalTo('Language')]
            )
            ->willReturnOnConsecutiveCalls($setup, $language);

        $this->expectException('Exception');
        $database->queryFile(time());
    }

    /**
     * Testing SetupDb::queryFile()
     */
    public function testQueryFile()
    {
        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['getDatabaseVersion', 'parseQuery', 'execSql']);

        $database->expects($this->once())
            ->method('getDatabaseVersion')
            ->willReturn('5.1');

        $database->expects($this->once())
            ->method('parseQuery')
            ->willReturn([1, 2, 3]);

        $database->expects($this->exactly(4))
            ->method('execSql')
            ->withConsecutive(
                [$this->equalTo("SET @@session.sql_mode = ''")],
                [$this->equalTo(1)],
                [$this->equalTo(2)],
                [$this->equalTo(3)]
            );

        $database->queryFile(\OxidEsales\EshopCommunity\Core\ConfigFile::getCoreConfigFilePath());
    }

    /**
     * Testing SetupDb::getDatabaseVersion()
     */
    public function testGetDatabaseVersion()
    {
        $versionInfo = oxDb::getDb(oxDB::FETCH_MODE_ASSOC)->getAll("SHOW VARIABLES LIKE 'version'");
        $version = $versionInfo[0]['Value'];

        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['getConnection']);
        $database->expects($this->once())->method('getConnection')->will($this->returnValue($this->createConnection()));
        $this->assertEquals($version, $database->getDatabaseVersion());
    }

    /**
     * Testing SetupDb::getConnection()
     */
    public function testGetConnection()
    {
        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['openDatabase']);
        $database->expects($this->once())->method('openDatabase')->will($this->returnValue('testConnection'));

        $this->assertEquals('testConnection', $database->getConnection());
    }

    /**
     * Testing SetupDb::openDatabase().
     * Connection should not be established due to wrong access info.
     */
    public function testOpenDatabaseConnectionImpossible()
    {
        $parameters['dbHost'] = $this->getConfig()->getConfigParam('dbHost');
        $parameters['dbUser'] = $parameters['dbPwd'] = 'wrong_password';

        $sessionMock = $this->getMockBuilder('OxidEsales\\EshopCommunity\\Setup\\Session')->disableOriginalConstructor()->getMock();

        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['getInstance']);
        $database->expects($this->any())->method('getInstance')->will($this->returnValue($sessionMock));

        $this->expectException('Exception');

        $database->openDatabase($parameters);
    }

    /**
     * Testing SetupDb::openDatabase()
     */
    public function testOpenDatabaseImpossibleToSelectGivenDatabase()
    {
        $config = $this->getConfig();
        $parameters['dbHost'] = $config->getConfigParam('dbHost');
        $parameters['dbPort'] = $config->getConfigParam('dbPort') ? $config->getConfigParam('dbPort') : 3306;
        $parameters['dbUser'] = $config->getConfigParam('dbUser');
        $parameters['dbPwd'] = $config->getConfigParam('dbPwd');
        $parameters['dbName'] = 'wrong_database_name';

        $this->expectException('Exception');

        $sessionMock = $this->getMockBuilder('OxidEsales\\EshopCommunity\\Setup\\Session')->disableOriginalConstructor()->getMock();
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['getInstance']);
        $database->expects($this->any())->method('getInstance')->will($this->returnValue($sessionMock));

        $database->openDatabase($parameters);
    }

    /**
     * Testing SetupDb::openDatabase()
     */
    public function testOpenDatabaseWrongDbVersion()
    {
        $myConfig = $this->getConfig();
        $aParams['dbHost'] = $myConfig->getConfigParam('dbHost');
        $aParams['dbPort'] = $myConfig->getConfigParam('dbPort') ? $myConfig->getConfigParam('dbPort') : 3306;
        $aParams['dbUser'] = $myConfig->getConfigParam('dbUser');
        $aParams['dbPwd'] = $myConfig->getConfigParam('dbPwd');
        $aParams['dbName'] = time();

        $this->expectException('Exception');

        $sessionMock = $this->getMockBuilder('OxidEsales\\EshopCommunity\\Setup\\Session')->disableOriginalConstructor()->getMock();
        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['getDatabaseVersion', 'getInstance', 'userDecidedIgnoreDBWarning']);
        $database->expects($this->any())->method('getDatabaseVersion')->will($this->returnValue('5.6.53-0ubuntu0.14.04.1'));
        $database->expects($this->any())->method('getInstance')->will($this->returnValue($sessionMock));
        $database->expects($this->any())->method('userDecidedIgnoreDBWarning')->will($this->returnValue(false));
        $database->openDatabase($aParams);
    }

    /**
     * Testing SetupDb::openDatabase()
     */
    public function testOpenDatabaseWrongDbVersionUserDecidedNotIgnore()
    {
        $myConfig = $this->getConfig();
        $aParams['dbHost'] = $myConfig->getConfigParam('dbHost');
        $aParams['dbPort'] = $myConfig->getConfigParam('dbPort') ? $myConfig->getConfigParam('dbPort') : 3306;
        $aParams['dbUser'] = $myConfig->getConfigParam('dbUser');
        $aParams['dbPwd'] = $myConfig->getConfigParam('dbPwd');
        $aParams['dbName'] = time();

        $message = 'The installed database version does not fit system requirements!';
        $this->expectException('Exception');
        $this->expectExceptionMessage($message);

        $sessionMock = $this->getMockBuilder('OxidEsales\\EshopCommunity\\Setup\\Language')->disableOriginalConstructor()->getMock();
        $languageMock = $this->getMock(\OxidEsales\EshopCommunity\Setup\Language::class, ['getInstance', 'getLanguage'], [], '', false);
        $languageMock->expects($this->any())->method('getLanguage')->will($this->returnValue('en'));

        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock(\OxidEsales\EshopCommunity\Tests\Unit\Setup\TestSetupDatabase::class, ['getDatabaseVersion', 'userDecidedIgnoreDBWarning'], [$sessionMock, $languageMock]);
        $database->expects($this->any())->method('getDatabaseVersion')->will($this->returnValue('5.6.53-0ubuntu0.14.04.1'));
        $database->expects($this->any())->method('userDecidedIgnoreDBWarning')->will($this->returnValue(false));
        $database->openDatabase($aParams);
    }

    /**
     * Testing SetupDb::openDatabase().
     * User decided to ignore warning about not recommended MySQL version.
     * We get an error because the database was not yet created which is ok in this case.
     */
    public function testOpenDatabaseWrongDbVersionUserDecidedIgnore()
    {
        $myConfig = $this->getConfig();
        $aParams['dbHost'] = $myConfig->getConfigParam('dbHost');
        $aParams['dbPort'] = $myConfig->getConfigParam('dbPort') ? $myConfig->getConfigParam('dbPort') : 3306;
        $aParams['dbUser'] = $myConfig->getConfigParam('dbUser');
        $aParams['dbPwd'] = $myConfig->getConfigParam('dbPwd');
        $aParams['dbName'] = time();

        $this->expectException('Exception');
        $this->expectExceptionMessage('The installed database version does not fit system requirements!');

        $sessionMock = $this->getMockBuilder('OxidEsales\\EshopCommunity\\Setup\\Language')->disableOriginalConstructor()->getMock();
        $languageMock = $this->getMock(\OxidEsales\EshopCommunity\Setup\Language::class, ['getInstance', 'getLanguage'], [], '', false);
        $languageMock->expects($this->any())->method('getLanguage')->will($this->returnValue('en'));

        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock(\OxidEsales\EshopCommunity\Tests\Unit\Setup\TestSetupDatabase::class, ['getDatabaseVersion', 'userDecidedIgnoreDBWarning'], [$sessionMock, $languageMock]);
        $database->expects($this->any())->method('getDatabaseVersion')->will($this->returnValue('5.6.53-0ubuntu0.14.04.1'));
        $database->expects($this->any())->method('userDecidedIgnoreDBWarning')->will($this->returnValue(true));
        $database->openDatabase($aParams);
    }

    /**
     * Testing SetupDb::openDatabase()
     */
    public function testOpenDatabase()
    {
        $config = $this->getConfig();
        $parameters['dbHost'] = $config->getConfigParam('dbHost');
        $parameters['dbPort'] = $config->getConfigParam('dbPort') ? $config->getConfigParam('dbPort') : 3306;
        $parameters['dbUser'] = $config->getConfigParam('dbUser');
        $parameters['dbPwd'] = $config->getConfigParam('dbPwd');
        $parameters['dbName'] = $config->getConfigParam('dbName');

        $database = new Database();
        $this->assertTrue((bool) $database->openDatabase($parameters));
    }

    /**
     * Testing SetupDb::createDb()
     */
    public function testCreateDb()
    {
        $oSetup = $this->getMock('Setup', ['setNextStep', 'getStep']);
        $oSetup->expects($this->once())->method('setNextStep');
        $oSetup->expects($this->once())->method('getStep')->with($this->equalTo('STEP_DB_INFO'));

        $oLang = $this->getMock('Language', ['getText']);
        $oLang->expects($this->once())->method('getText')->with($this->equalTo('ERROR_COULD_NOT_CREATE_DB'));

        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['execSql', 'getInstance']);
        $database->expects($this->once())
            ->method('execSql')
            ->willThrowException(new Exception());
        $database->expects($this->exactly(2))
            ->method('getInstance')
            ->withConsecutive(
                [$this->equalTo('Setup')],
                [$this->equalTo('Language')]
            )
            ->willReturnOnConsecutiveCalls($oSetup, $oLang);

        $this->expectException('Exception');

        $database->createDb('');
    }

    /**
     * Testing SetupDb::saveShopSettings()
     */
    public function testSaveShopSettings()
    {
        $session = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Session', ['setSessionParam', 'getSessionParam'], [], '', null);

        $map = [
            ['check_for_updates', null],
            ['country_lang', null],
        ];
        if ($this->getTestConfig()->getShopEdition() == 'EE') {
            $map[] = ['send_technical_information_to_oxid', true];
        } else {
            $map[] = ['send_technical_information_to_oxid', false];
        }
        $session->expects($this->any())->method('getSessionParam')->will($this->returnValueMap($map));

        $setup = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Setup', ['getShopId']);
        $setup->expects($this->any())->method('getShopId')->will($this->returnValue(1));

        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['execSql', 'getInstance', 'getConnection']);
        $map = [
            ['Utilities', new Utilities()],
            ['Session', $session],
            ['Setup', $setup],
        ];
        $database->expects($this->any())->method('getInstance')->will($this->returnValueMap($map));
        $database->expects($this->any())->method('getConnection')->will($this->returnValue($this->createConnection()));

        $database->saveShopSettings(
            [
                'check_for_updates' => false,
                'sShopLang' => 'English',
            ]
        );
    }

    /**
     * Regression test for issue #170: a stock O3-Shop install must ship
     * with both German and English active by default. The install wizard's
     * `sShopLang` selection determines `sDefaultLang`, but it must not
     * deactivate the other seeded languages.
     */
    public function testSaveShopSettingsKeepsAllSeededLanguagesActive()
    {
        $session = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Session', ['setSessionParam', 'getSessionParam'], [], '', null);

        $map = [
            ['check_for_updates', null],
            ['country_lang', null],
        ];
        if ($this->getTestConfig()->getShopEdition() == 'EE') {
            $map[] = ['send_technical_information_to_oxid', true];
        } else {
            $map[] = ['send_technical_information_to_oxid', false];
        }
        $session->expects($this->any())->method('getSessionParam')->will($this->returnValueMap($map));

        $setup = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Setup', ['getShopId']);
        $setup->expects($this->any())->method('getShopId')->will($this->returnValue(1));

        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['execSql', 'getInstance', 'getConnection']);
        $instanceMap = [
            ['Utilities', new Utilities()],
            ['Session', $session],
            ['Setup', $setup],
        ];
        $database->expects($this->any())->method('getInstance')->will($this->returnValueMap($instanceMap));
        $pdo = $this->createConnection();
        $database->expects($this->any())->method('getConnection')->will($this->returnValue($pdo));

        // Seed aLanguageParams with both de and en active — the new
        // shipping default per issue #170.
        $seededParams = [
            'de' => ['baseId' => 0, 'active' => '1', 'sort' => '1'],
            'en' => ['baseId' => 1, 'active' => '1', 'sort' => '2', 'default' => false],
        ];
        $pdo->exec("delete from oxconfig where oxvarname = 'aLanguageParams'");
        $insert = $pdo->prepare(
            'insert into oxconfig (oxid, oxshopid, oxvarname, oxvartype, oxvarvalue) '
            . 'values (:oxid, :shopid, :name, :type, :value)'
        );
        $insert->execute([
            ':oxid'    => '39893a0ef6a6e11645d4beee4fd0cd51',
            ':shopid'  => 1,
            ':name'    => 'aLanguageParams',
            ':type'    => 'aarr',
            ':value'   => serialize($seededParams),
        ]);

        // Act: install wizard selects English as shop language.
        $database->saveShopSettings(
            [
                'check_for_updates' => false,
                'sShopLang' => 'en',
            ]
        );

        // Assert: both seeded languages remain active.
        $stmt = $pdo->query("select oxvarvalue from oxconfig where oxvarname = 'aLanguageParams'");
        $stored = unserialize($stmt->fetchColumn());

        $this->assertSame('1', $stored['de']['active'], 'German must remain active after the wizard picks English.');
        $this->assertSame('1', $stored['en']['active'], 'English must be active after the wizard picks English.');
    }

    /**
     * Testing SetupDb::writeAdminLoginData()
     */
    public function testWriteAdminLoginData()
    {
        $loginName = 'testLoginName';
        $password = 'testPassword';
        $passwordSalt = 'testSalt';

        $oUtils = $this->getMock('Utilities', ['generateUID']);
        $oUtils->expects($this->once())->method('generateUID')->will($this->returnValue($passwordSalt));

        $at = 0;
        /** @var Database|PHPUnit\Framework\MockObject\MockObject $database */
        $database = $this->getMock('OxidEsales\\EshopCommunity\\Setup\\Database', ['getInstance', 'execSql']);
        $database->expects($this->once())
            ->method('getInstance')
            ->with($this->equalTo('Utilities'))
            ->willReturn($oUtils);
        $database->expects($this->exactly(2))
            ->method('execSql')
            ->withConsecutive(
                [$this->equalTo("update oxuser set oxusername='{$loginName}', oxpassword='" . hash('sha512', $password . $passwordSalt) . "', oxpasssalt='{$passwordSalt}' where OXUSERNAME='admin'")],
                [$this->equalTo("update oxnewssubscribed set oxemail='{$loginName}' where OXEMAIL='admin'")]
            );
        $database->writeAdminLoginData($loginName, $password);
    }

    /**
     * @return PDO
     */
    protected function createConnection()
    {
        $config = $this->getConfig();
        $dsn = sprintf('mysql:dbname=%s;host=%s;port=%s', $config->getConfigParam('dbName'), $config->getConfigParam('dbHost'), $config->getConfigParam('dbPort'));
        $pdo = new PDO(
            $dsn,
            $config->getConfigParam('dbUser'),
            $config->getConfigParam('dbPwd'),
            [PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8']
        );

        return $pdo;
    }

    /**
     * Logs exec queries instead of executing them.
     * Prepared statements will be executed as usual and will not be logged.
     *
     * @return PDO
     */
    protected function createConnectionMock()
    {
        $config = $this->getConfig();
        $dsn = sprintf('mysql:host=%s;port=%s', $config->getConfigParam('dbHost'), $config->getConfigParam('dbPort'));
        $pdoMock = $this->getMock('PDO', ['exec'], [
            $dsn,
            $config->getConfigParam('dbUser'),
            $config->getConfigParam('dbPwd')]);

        $loggedQueries = $this->loggedQueries;
        $pdoMock->expects($this->any())
            ->method('exec')
            ->will($this->returnCallback(function ($query) use ($loggedQueries): void {
                $loggedQueries->queries[] = $query;
            }));

        return $pdoMock;
    }

    /**
     * Returns logged queries when mocked connection is used.
     *
     * @return array
     */
    protected function getLoggedQueries()
    {
        return $this->loggedQueries->queries;
    }
}
