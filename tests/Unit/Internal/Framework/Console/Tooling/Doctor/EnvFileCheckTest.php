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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\Doctor;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\CheckResult;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\EnvFileCheck;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\TempProject;
use PHPUnit\Framework\TestCase;

final class EnvFileCheckTest extends TestCase
{
    private TempProject $project;
    /** @var array<string, string|false> */
    private array $envBackup = [];

    protected function setUp(): void
    {
        $this->project = new TempProject();
        // other tests may leave O3SHOP_CONF_* in the process env, which EnvValues lets win over the file
        foreach (EnvFileCheck::REQUIRED as $key) {
            $this->envBackup[$key] = getenv($key);
            putenv($key);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->envBackup as $key => $value) {
            putenv($value === false ? $key : "$key=$value");
        }
        $this->project->remove();
    }

    private function writeEnv(string $content, int $mode = 0640): void
    {
        file_put_contents($this->project->root . '/.env', $content);
        chmod($this->project->root . '/.env', $mode);
    }

    private const VALID = "O3SHOP_CONF_DBHOST=db\nO3SHOP_CONF_DBPORT=3306\nO3SHOP_CONF_DBNAME=shop\nO3SHOP_CONF_DBUSER=u\n"
        . "O3SHOP_CONF_SHOPURL=http://x\nO3SHOP_CONF_SHOPDIR=/x/source/\nO3SHOP_CONF_COMPILEDIR=/x/source/tmp/\n";

    public function testMissingFileFails(): void
    {
        $this->assertSame(CheckResult::FAIL, (new EnvFileCheck($this->project->paths()))->run()->status);
    }

    public function testValidFileIsOk(): void
    {
        $this->writeEnv(self::VALID);
        $this->assertSame(CheckResult::OK, (new EnvFileCheck($this->project->paths()))->run()->status);
    }

    public function testPlaceholderFails(): void
    {
        $this->writeEnv(str_replace('DBHOST=db', 'DBHOST=<dbHost>', self::VALID));
        $result = (new EnvFileCheck($this->project->paths()))->run();
        $this->assertSame(CheckResult::FAIL, $result->status);
        $this->assertStringContainsString('O3SHOP_CONF_DBHOST', $result->message);
    }

    public function testWorldWritableWarns(): void
    {
        $this->writeEnv(self::VALID, 0666);
        $this->assertSame(CheckResult::WARN, (new EnvFileCheck($this->project->paths()))->run()->status);
    }

    public function testLeftoverConfigFileWarns(): void
    {
        $this->writeEnv(self::VALID);
        touch($this->project->root . '/source/config.inc.php');
        $result = (new EnvFileCheck($this->project->paths()))->run();
        $this->assertSame(CheckResult::WARN, $result->status);
        $this->assertStringContainsString('config.inc.php', $result->message);
    }
}
