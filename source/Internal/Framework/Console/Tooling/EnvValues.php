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

namespace OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling;

use Dotenv\Dotenv;

/**
 * The .env values as the shop will see them, without loading them into the process.
 */
final class EnvValues
{
    /**
     * @return array<string, string>|null null when the file is missing or unreadable
     */
    public static function read(string $envFile): ?array
    {
        if (!is_file($envFile) || !is_readable($envFile)) {
            return null;
        }
        $values = Dotenv::parse((string) file_get_contents($envFile));
        foreach (array_keys($values) as $key) {
            // the shop loads .env immutably: a real environment variable wins
            $real = getenv($key);
            if ($real !== false) {
                $values[$key] = $real;
            }
        }

        return $values;
    }
}
