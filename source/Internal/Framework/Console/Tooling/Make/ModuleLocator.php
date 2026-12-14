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
 * Finds an existing module package by composer name (vendor/name), directory name or module id.
 * packages/ wins over source/modules/, which holds Composer's copies of the packages in the legacy layout.
 */
final class ModuleLocator
{
    public function __construct(private readonly ProjectPaths $paths)
    {
    }

    /** @return array{0: string, 1: string, 2: array<string, mixed>} absolute module directory, module id, loaded $aModule */
    public function find(string $module): array
    {
        foreach ([$this->paths->packagesPath() . '/*/*', $this->paths->sourcePath() . '/modules/*'] as $pattern) {
            $dirs = array_filter(glob($pattern, GLOB_ONLYDIR) ?: [], static fn (string $dir): bool => is_file("$dir/metadata.php"));
            $byName = array_values(array_filter(
                $dirs,
                static fn (string $dir): bool => $module === basename($dir) || $module === basename(dirname($dir)) . '/' . basename($dir)
            ));
            $loaded = [];
            if ($byName === []) {
                foreach ($dirs as $dir) {
                    $loaded[$dir] = self::load("$dir/metadata.php");
                    if (($loaded[$dir]['id'] ?? null) === $module) {
                        $byName[] = $dir;
                    }
                }
            }
            if (count($byName) > 1) {
                throw new \RuntimeException("'$module' is ambiguous, it matches: " . implode(', ', $byName) . '. Use the module id or vendor/name.');
            }
            if ($byName !== []) {
                $dir = $byName[0];
                $aModule = $loaded[$dir] ?? self::load("$dir/metadata.php");
                if ($aModule === null) {
                    throw new \RuntimeException("$dir/metadata.php could not be loaded.");
                }

                return [$dir, is_string($aModule['id'] ?? null) ? $aModule['id'] : basename($dir), $aModule];
            }
        }

        throw new \RuntimeException("Module '$module' not found in packages/ or source/modules/. Use its id or vendor/name.");
    }

    /** @return array<string, mixed>|null the $aModule of a metadata file, null if it does not load */
    public static function load(string $file): ?array
    {
        try {
            $aModule = (static function (string $file): mixed {
                include $file;
                return $aModule ?? null;
            })($file);
        } catch (\Throwable) {
            return null;
        }

        return is_array($aModule) ? $aModule : null;
    }

    /** What makes a change in the package effective: it is copied, configured and activated, then it runs. */
    public function nextSteps(string $dir, string $id, bool $migrations): string
    {
        $composer = is_file("$dir/composer.json") ? json_decode((string) file_get_contents("$dir/composer.json"), true) : null;
        $package = is_string($composer['name'] ?? null) ? $composer['name'] : basename(dirname($dir)) . '/' . basename($dir);
        $console = $this->paths->consoleCommand();
        $legacy = !$this->paths->isPublicLayout();
        $target = $legacy
            ? 'source/modules/' . ($composer['extra']['oxideshop']['target-directory'] ?? $package)
            : "vendor/$package";

        return 'Next: ' . ($legacy ? "composer reinstall $package (Composer copies the package into source/modules), then " : '')
            . "$console module:install-configuration $target, then $console module:activate $id"
            . ($migrations ? ', then vendor/bin/oe-eshop-db_migrate migrations:migrate' : '')
            . '. The module configuration, not the files, holds the blocks.';
    }
}
