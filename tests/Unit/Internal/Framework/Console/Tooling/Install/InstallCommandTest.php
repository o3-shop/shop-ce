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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\Install;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\EnvFileCheck;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Install\InstallCommand;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\FakeProcessRunner;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\TempProject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class InstallCommandTest extends TestCase
{
    private const ENV = "O3SHOP_CONF_DBHOST=db\nO3SHOP_CONF_DBPORT=3306\nO3SHOP_CONF_DBNAME=shop\nO3SHOP_CONF_DBUSER=u\n"
        . "O3SHOP_CONF_SHOPURL=http://shop.test/\nO3SHOP_CONF_SHOPDIR=/x/source/\nO3SHOP_CONF_COMPILEDIR=/x/source/tmp/\n";
    private const OPTIONS = ['--admin-email' => 'admin@shop.test', '--admin-password' => 'secret123'];
    /** an existing country and a seeded aLanguageParams with 'de' */
    private const SEEDED = [
        'oxcountry WHERE OXISOALPHA2' => ['countryId'],
        "OXVARNAME = 'aLanguageParams'" => ['a:1:{s:2:"de";a:1:{s:6:"active";s:1:"0";}}'],
    ];

    private TempProject $project;
    /** @var array<string, string|false> */
    private array $envBackup = [];

    protected function setUp(): void
    {
        $this->project = new TempProject();
        foreach (EnvFileCheck::REQUIRED as $key) {
            $this->envBackup[$key] = getenv($key);
            putenv($key);
        }
        file_put_contents($this->project->root . '/.env', self::ENV);
        chmod($this->project->root . '/.env', 0640);
        mkdir($this->project->root . '/source/Setup/Sql', 0777, true);
        file_put_contents($this->project->root . '/source/Setup/Sql/database_schema.sql', "CREATE TABLE schema_marker (x int);\n");
        file_put_contents($this->project->root . '/source/Setup/Sql/initial_data.sql', "# comment\nINSERT INTO initial_marker VALUES (1);\n");
    }

    protected function tearDown(): void
    {
        foreach ($this->envBackup as $key => $value) {
            putenv($value === false ? $key : "$key=$value");
        }
        $this->project->remove();
    }

    private function tester(FakeProcessRunner $runner, ?FakePdo $pdo = null): CommandTester
    {
        $pdo ??= new FakePdo(self::SEEDED);

        return new CommandTester(new InstallCommand($this->project->paths(), $runner, fn () => $pdo));
    }

    private function console(string $command): array
    {
        return [PHP_BINARY, $this->project->root . '/bin/oe-console', $command];
    }

    public function testDefaultInstallRunsStepsInOrder(): void
    {
        $runner = new FakeProcessRunner();
        $pdo = new FakePdo(self::SEEDED);
        $tester = $this->tester($runner, $pdo);

        $this->assertSame(0, $tester->execute(self::OPTIONS, ['interactive' => false]), $tester->getDisplay());

        $root = $this->project->root;
        $this->assertSame([
            [PHP_BINARY, $root . '/vendor/bin/oe-eshop-db_migrate', 'migrations:migrate'],
            [PHP_BINARY, $root . '/vendor/bin/oe-eshop-db_views_generate'],
            $this->console('theme:activate'),
            $this->console('cache:clear'),
        ], $runner->calls);
        $this->assertContains('CREATE DATABASE `shop` CHARACTER SET utf8 COLLATE utf8_general_ci', $pdo->statements);
        $schema = array_search('CREATE TABLE schema_marker (x int);', $pdo->statements, true);
        $initial = array_search('INSERT INTO initial_marker VALUES (1);', $pdo->statements, true);
        $this->assertNotFalse($schema);
        $this->assertGreaterThan($schema, $initial);
        $this->assertStringContainsString("UPDATE oxshops SET OXVERSION = '6.0.0'", implode("\n", $pdo->statements));
        $this->assertStringContainsString('UPDATE oxuser SET OXUSERNAME = ?', implode("\n", $pdo->statements));
        $display = $tester->getDisplay();
        $this->assertStringContainsString('✔ cache clear', $display);
        $this->assertStringContainsString('http://shop.test/admin/', $display);
        $this->assertStringContainsString('admin@shop.test', $display);
    }

    public function testAdminPasswordIsStoredForPasswordVerifyWithEmptySalt(): void
    {
        $pdo = new FakePdo(self::SEEDED);
        $this->tester(new FakeProcessRunner(), $pdo)->execute(self::OPTIONS, ['interactive' => false]);

        $sql = current(array_filter(array_keys($pdo->params), fn (string $sql) => str_starts_with($sql, 'UPDATE oxuser')));
        $this->assertIsString($sql);
        $this->assertStringContainsString("OXPASSSALT = ''", $sql);
        [$email, $hash] = $pdo->params[$sql];
        $this->assertSame('admin@shop.test', $email);
        $this->assertTrue(password_verify('secret123', $hash));
    }

    public function testDemodataRunsMigrationsBeforeDemoDataAndInstallsAssets(): void
    {
        $sql = $this->project->root . '/vendor/o3-shop/shop-demodata-ce/src';
        mkdir($sql, 0777, true);
        file_put_contents($sql . '/demodata.sql', "INSERT INTO demo_marker VALUES (1);\n");
        $runner = new FakeProcessRunner();
        $pdo = new FakePdo(self::SEEDED);

        $this->assertSame(0, $this->tester($runner, $pdo)->execute(self::OPTIONS + ['--demodata' => true], ['interactive' => false]));

        $root = $this->project->root;
        $this->assertSame([PHP_BINARY, $root . '/vendor/bin/oe-eshop-db_migrate', 'migrations:migrate'], $runner->calls[0]);
        $this->assertSame([PHP_BINARY, $root . '/vendor/bin/oe-eshop-demodata_install'], $runner->calls[1]);
        $this->assertContains('INSERT INTO demo_marker VALUES (1);', $pdo->statements);
        $this->assertNotContains('INSERT INTO initial_marker VALUES (1);', $pdo->statements);
    }

    public function testDemodataWithoutPackageFailsBeforeAnyChange(): void
    {
        $runner = new FakeProcessRunner();
        $pdo = new FakePdo(self::SEEDED);
        $tester = $this->tester($runner, $pdo);

        $this->assertSame(1, $tester->execute(self::OPTIONS + ['--demodata' => true], ['interactive' => false]));
        $this->assertStringContainsString('shop-demodata-ce', $tester->getDisplay());
        $this->assertSame([], $pdo->statements);
    }

    public static function invalidOptions(): array
    {
        return [
            'bad email' => [['--admin-email' => 'nope'], 'not a valid email'],
            'short password' => [['--admin-password' => '12345'], 'at least 6 characters'],
            'bad lang' => [['--lang' => 'deu'], '2-letter language code'],
            'bad country' => [['--country' => 'D1'], 'ISO alpha-2'],
        ];
    }

    /** @dataProvider invalidOptions */
    public function testInvalidOptionsFail(array $options, string $message): void
    {
        $runner = new FakeProcessRunner();
        $tester = $this->tester($runner);

        $this->assertSame(1, $tester->execute($options + self::OPTIONS, ['interactive' => false]));
        $this->assertStringContainsString($message, $tester->getDisplay());
        $this->assertSame([], $runner->calls);
    }

    public function testMissingPasswordFailsWhenNotInteractive(): void
    {
        $tester = $this->tester(new FakeProcessRunner());

        $this->assertSame(1, $tester->execute(['--admin-email' => 'admin@shop.test'], ['interactive' => false]));
        $this->assertStringContainsString('at least 6 characters', $tester->getDisplay());
    }

    public function testMissingPasswordIsAskedWhenInteractive(): void
    {
        $tester = $this->tester(new FakeProcessRunner());
        $tester->setInputs(['secret123']);

        $this->assertSame(0, $tester->execute(['--admin-email' => 'admin@shop.test']), $tester->getDisplay());
        $this->assertStringContainsString('Admin password', $tester->getDisplay());
    }

    public function testPlaceholderEnvFailsWithDoctorHint(): void
    {
        file_put_contents($this->project->root . '/.env', str_replace('DBHOST=db', 'DBHOST=<dbHost>', self::ENV));
        $pdo = new FakePdo();
        $tester = $this->tester(new FakeProcessRunner(), $pdo);

        $this->assertSame(1, $tester->execute(self::OPTIONS, ['interactive' => false]));
        $this->assertStringContainsString('O3SHOP_CONF_DBHOST', $tester->getDisplay());
        $this->assertStringContainsString('vendor/bin/o3 shop:doctor', $tester->getDisplay());
        $this->assertSame([], $pdo->statements);
    }

    public function testMissingEnvFails(): void
    {
        unlink($this->project->root . '/.env');

        $this->assertSame(1, $this->tester(new FakeProcessRunner())->execute(self::OPTIONS, ['interactive' => false]));
    }

    public function testAlreadyInstalledDatabaseIsLeftAlone(): void
    {
        $runner = new FakeProcessRunner();
        $pdo = new FakePdo(['information_schema.SCHEMATA' => [1], 'information_schema.TABLES' => [1]] + self::SEEDED);
        $tester = $this->tester($runner, $pdo);

        $this->assertSame(1, $tester->execute(self::OPTIONS, ['interactive' => false]));
        $this->assertStringContainsString("The shop is already installed in database 'shop'. Nothing was changed.", $tester->getDisplay());
        $this->assertStringNotContainsString('partly installed', $tester->getDisplay());
        $this->assertSame([], $runner->calls);
        foreach ($pdo->statements as $statement) {
            $this->assertStringStartsWith('SELECT', $statement);
        }
    }

    public function testExistingEmptyDatabaseIsUsed(): void
    {
        $pdo = new FakePdo(['information_schema.SCHEMATA' => [1]] + self::SEEDED);

        $this->assertSame(0, $this->tester(new FakeProcessRunner(), $pdo)->execute(self::OPTIONS, ['interactive' => false]));
        $this->assertStringNotContainsString('CREATE DATABASE', implode("\n", $pdo->statements));
    }

    public function testStopsAtFailingSubprocess(): void
    {
        $migrate = PHP_BINARY . ' ' . $this->project->root . '/vendor/bin/oe-eshop-db_migrate migrations:migrate';
        $runner = new FakeProcessRunner([$migrate => 1]);
        $pdo = new FakePdo(self::SEEDED);
        $tester = $this->tester($runner, $pdo);

        $this->assertSame(1, $tester->execute(self::OPTIONS, ['interactive' => false]));
        $this->assertCount(1, $runner->calls);
        $this->assertStringContainsString('✖ migrations failed', $tester->getDisplay());
        $this->assertStringContainsString("Database 'shop' is only partly installed", $tester->getDisplay());
        $this->assertStringNotContainsString('UPDATE oxuser', implode("\n", $pdo->statements));
    }

    public function testThemeActivationFailureIsOnlyAWarning(): void
    {
        $runner = new FakeProcessRunner([implode(' ', $this->console('theme:activate')) => 1]);
        $tester = $this->tester($runner);

        $this->assertSame(0, $tester->execute(self::OPTIONS, ['interactive' => false]));
        $this->assertStringContainsString('! theme activation failed', $tester->getDisplay());
        $this->assertSame($this->console('cache:clear'), end($runner->calls));
    }

    public function testUnknownCountryFails(): void
    {
        $pdo = new FakePdo(["OXVARNAME = 'aLanguageParams'" => self::SEEDED["OXVARNAME = 'aLanguageParams'"]]);
        $tester = $this->tester(new FakeProcessRunner(), $pdo);

        $this->assertSame(1, $tester->execute(self::OPTIONS + ['--country' => 'XX'], ['interactive' => false]));
        $this->assertStringContainsString("Unknown country 'XX'", $tester->getDisplay());
        $this->assertStringNotContainsString('UPDATE oxcountry', implode("\n", $pdo->statements));
    }

    public function testUnknownLanguageFails(): void
    {
        $tester = $this->tester(new FakeProcessRunner());

        $this->assertSame(1, $tester->execute(self::OPTIONS + ['--lang' => 'fr'], ['interactive' => false]));
        $this->assertStringContainsString("Language 'fr' is not set up", $tester->getDisplay());
    }

    public function testConnectionFailureFails(): void
    {
        $command = new InstallCommand($this->project->paths(), new FakeProcessRunner(), fn () => throw new \PDOException('refused'));
        $tester = new CommandTester($command);

        $this->assertSame(1, $tester->execute(self::OPTIONS, ['interactive' => false]));
        $this->assertStringContainsString('Cannot connect to the database server: refused', $tester->getDisplay());
    }
}
