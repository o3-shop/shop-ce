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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\EnvValues;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;

final class EnvFileCheck implements DoctorCheck
{
    public const REQUIRED = [
        'O3SHOP_CONF_DBHOST', 'O3SHOP_CONF_DBPORT', 'O3SHOP_CONF_DBNAME', 'O3SHOP_CONF_DBUSER',
        'O3SHOP_CONF_SHOPURL', 'O3SHOP_CONF_SHOPDIR', 'O3SHOP_CONF_COMPILEDIR',
    ];

    public function __construct(private readonly ProjectPaths $paths)
    {
    }

    public function name(): string
    {
        return '.env';
    }

    public function run(): CheckResult
    {
        $file = $this->paths->envFile();
        $values = EnvValues::read($file);
        if ($values === null) {
            return CheckResult::fail("'$file' is missing or not readable. Copy .env.example to .env and fill it in.");
        }
        $unset = array_values(array_filter(
            self::REQUIRED,
            fn (string $key) => trim($values[$key] ?? '') === '' || str_contains($values[$key], '<')
        ));
        if ($unset !== []) {
            return CheckResult::fail('Not set or still a setup placeholder: ' . implode(', ', $unset) . '.');
        }
        $warnings = [];
        if ((fileperms($file) & 0o022) !== 0) {
            $warnings[] = "'$file' is writable by group or others; the web server only needs to read it";
        }
        foreach (['config.inc.php', 'cust_config.inc.php'] as $legacy) {
            if (is_file($this->paths->sourcePath() . '/' . $legacy)) {
                $warnings[] = "$legacy is no longer read; move its values to .env and delete it";
            }
        }

        return $warnings === [] ? CheckResult::ok($file) : CheckResult::warn(implode('; ', $warnings) . '.');
    }
}
