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

namespace OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor;

final class DatabaseCheck implements DoctorCheck
{
    /** @param array<string, string>|null $env null when .env could not be read */
    public function __construct(private readonly ?array $env)
    {
    }

    public function name(): string
    {
        return 'Database';
    }

    public function run(): CheckResult
    {
        if ($this->env === null) {
            return CheckResult::warn('Skipped: no readable .env.');
        }
        $host = $this->env['O3SHOP_CONF_DBHOST'] ?? '';
        $port = $this->env['O3SHOP_CONF_DBPORT'] ?? '3306';
        $name = $this->env['O3SHOP_CONF_DBNAME'] ?? '';
        try {
            new \PDO(
                "mysql:host=$host;port=$port;dbname=$name",
                $this->env['O3SHOP_CONF_DBUSER'] ?? '',
                $this->env['O3SHOP_CONF_DBPWD'] ?? '',
                // ATTR_TIMEOUT covers the TCP connect, not a hanging DNS resolver
                [\PDO::ATTR_TIMEOUT => 3, \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
            );
        } catch (\PDOException $e) {
            return CheckResult::fail("Cannot connect to '$name' at $host:$port: {$e->getMessage()}");
        }

        return CheckResult::ok("'$name' at $host:$port");
    }
}
