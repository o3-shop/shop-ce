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

namespace OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;

/**
 * Finds an existing module package by composer name (vendor/name), by module id or by directory name.
 */
final class ModuleLocator
{
    public function __construct(private readonly ProjectPaths $paths)
    {
    }

    /** @return array{0: string, 1: string} absolute module directory and module id */
    public function find(string $module): array
    {
        $roots = [$this->paths->packagesPath() . '/*/*', $this->paths->sourcePath() . '/modules/*'];
        foreach ($roots as $pattern) {
            foreach (glob($pattern, GLOB_ONLYDIR) ?: [] as $dir) {
                if (!is_file("$dir/metadata.php")) {
                    continue;
                }
                $id = self::readId("$dir/metadata.php");
                $name = basename(dirname($dir)) . '/' . basename($dir);
                if ($module === $id || $module === $name || $module === basename($dir)) {
                    return [$dir, $id ?? basename($dir)];
                }
            }
        }

        throw new \RuntimeException("Module '$module' not found in packages/ or source/modules/. Use its id or vendor/name.");
    }

    private static function readId(string $metadata): ?string
    {
        $aModule = (static function (string $file): mixed {
            include $file;
            return $aModule ?? null;
        })($metadata);

        return is_array($aModule) && is_string($aModule['id'] ?? null) ? $aModule['id'] : null;
    }
}
