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

namespace OxidEsales\EshopCommunity\Tests\Integration\Internal\Framework\Console;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\EnvValues;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Installs into a throwaway database on the dev MySQL; never touches the shop's own database. */
final class ShopInstallCommandTest extends TestCase
{
    private string $root;
    private string $database;
    /** @var array<string, string> */
    private array $env;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 5);
        $values = EnvValues::read($this->root . '/.env') ?? [];
        if (($values['O3SHOP_CONF_DBROOT'] ?? '') === '') {
            $this->markTestSkipped('Needs O3SHOP_CONF_DBROOT in .env: the shop user may not create databases.');
        }
        $this->database = 'o3_install_test_' . bin2hex(random_bytes(3));
        // root may create the database; real env vars win over .env, also in the install's subprocesses
        $this->env = [
            'O3SHOP_CONF_DBNAME' => $this->database,
            'O3SHOP_CONF_DBUSER' => 'root',
            'O3SHOP_CONF_DBPWD' => $values['O3SHOP_CONF_DBROOT'],
        ];
    }

    protected function tearDown(): void
    {
        if (isset($this->database)) {
            $this->pdo()->exec("DROP DATABASE IF EXISTS `$this->database`");
        }
    }

    private function pdo(): \PDO
    {
        $values = EnvValues::read($this->root . '/.env') ?? [];

        return new \PDO(
            sprintf('mysql:host=%s;port=%s', $values['O3SHOP_CONF_DBHOST'], $values['O3SHOP_CONF_DBPORT']),
            'root',
            $this->env['O3SHOP_CONF_DBPWD'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
    }

    private function install(): Process
    {
        $process = new Process(
            [PHP_BINARY, $this->root . '/o3', 'shop:install', '--admin-email=install@example.com', '--admin-password=secret123', '--no-interaction'],
            $this->root,
            $this->env,
            null,
            600
        );
        $process->run();

        return $process;
    }

    public function testInstallsIntoFreshDatabaseAndRefusesASecondRun(): void
    {
        $process = $this->install();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        $pdo = $this->pdo();
        $pdo->exec("USE `$this->database`");
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM oxshops')->fetchColumn());
        $admin = $pdo->query("SELECT OXRIGHTS, OXPASSWORD, OXPASSSALT FROM oxuser WHERE OXUSERNAME = 'install@example.com'")->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('malladmin', $admin['OXRIGHTS']);
        $this->assertStringStartsWith('$2y$', $admin['OXPASSWORD']);
        $this->assertTrue(password_verify('secret123', $admin['OXPASSWORD']));
        $this->assertSame('', $admin['OXPASSSALT']);
        $this->assertSame('de', $pdo->query("SELECT OXVARVALUE FROM oxconfig WHERE OXVARNAME = 'sDefaultLang'")->fetchColumn());
        $this->assertSame('1', (string) $pdo->query("SELECT OXACTIVE FROM oxcountry WHERE OXISOALPHA2 = 'DE'")->fetchColumn());

        $second = $this->install();
        $this->assertSame(1, $second->getExitCode());
        $this->assertStringContainsString('already installed', $second->getOutput());
    }
}
