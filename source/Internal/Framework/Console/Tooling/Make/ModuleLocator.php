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
use Symfony\Component\Process\Process;

/**
 * Finds an existing module package by composer name (vendor/name), directory name or module id.
 * Modules Composer copies into the modules directory are never edited: the copy is overwritten on the next install.
 */
final class ModuleLocator
{
    public function __construct(private readonly ProjectPaths $paths)
    {
    }

    private function modulesPath(): string
    {
        return $this->paths->isPublicLayout() ? $this->paths->root() . '/var/modules' : $this->paths->sourcePath() . '/modules';
    }

    /** @return array{0: string, 1: string, 2: array<string, mixed>} absolute module directory, module id, loaded $aModule */
    public function find(string $module): array
    {
        $packages = $this->paths->packagesPath();
        $modules = $this->modulesPath();
        foreach ([[$packages, '/*/*'], [$modules, '/*/*'], [$modules, '/*']] as [$base, $pattern]) {
            $found = $this->search($module, $base, $pattern);
            if ($found !== null) {
                return $found;
            }
        }

        throw new \RuntimeException("Module '$module' not found in packages/ or the modules directory. Use its id or vendor/name.");
    }

    /** @return array{0: string, 1: string, 2: array<string, mixed>}|null */
    private function search(string $module, string $base, string $pattern): ?array
    {
        $dirs = array_filter(glob($base . $pattern, GLOB_ONLYDIR) ?: [], static fn (string $dir): bool => is_file("$dir/metadata.php"));
        $matches = array_values(array_filter(
            $dirs,
            static fn (string $dir): bool => $module === basename($dir) || $module === substr($dir, strlen($base) + 1)
        ));
        $loaded = [];
        if ($matches === []) {
            foreach ($dirs as $dir) {
                $loaded[$dir] = self::load("$dir/metadata.php");
                if (($loaded[$dir]['id'] ?? null) === $module) {
                    $matches[] = $dir;
                }
            }
        }
        if (count($matches) > 1) {
            throw new \RuntimeException("'$module' is ambiguous, it matches: " . implode(', ', $matches) . '. Use the module id or vendor/name.');
        }
        if ($matches === []) {
            return null;
        }
        $dir = $matches[0];
        $package = $this->composerOf($dir)['name'] ?? null;
        if ($base !== $this->paths->packagesPath() && is_string($package) && is_dir($this->paths->root() . "/vendor/$package")) {
            throw new \RuntimeException("This module is installed by Composer from '$package'; edit its source package instead.");
        }
        $aModule = $loaded[$dir] ?? self::load("$dir/metadata.php");
        if ($aModule === null) {
            throw new \RuntimeException("$dir/metadata.php could not be loaded.");
        }

        return [$dir, is_string($aModule['id'] ?? null) ? $aModule['id'] : basename($dir), $aModule];
    }

    /** @return array<string, mixed> */
    private function composerOf(string $dir): array
    {
        $composer = is_file("$dir/composer.json") ? json_decode((string) file_get_contents("$dir/composer.json"), true) : null;

        return is_array($composer) ? $composer : [];
    }

    /**
     * The $aModule of a metadata file, null if it does not load. Runs in its own PHP process:
     * a metadata.php may declare functions or classes, echo, or die.
     *
     * @return array<string, mixed>|null
     */
    public static function load(string $file): ?array
    {
        $process = new Process([
            PHP_BINARY, '-r',
            'ob_start(); (static function (string $f): void { include $f; ob_end_clean(); echo serialize($aModule ?? null); })($argv[1]);',
            '--', $file,
        ]);
        $process->run();
        $aModule = $process->isSuccessful() ? @unserialize($process->getOutput(), ['allowed_classes' => false]) : null;

        return is_array($aModule) ? $aModule : null;
    }

    /** What makes a change in the package effective: it is copied, configured and activated, then it runs. */
    public function nextSteps(string $dir, string $id, bool $migrations): string
    {
        $composer = $this->composerOf($dir);
        $package = is_string($composer['name'] ?? null) ? $composer['name'] : basename(dirname($dir)) . '/' . basename($dir);
        $console = $this->paths->consoleCommand();
        $fromPackages = str_starts_with($dir, $this->paths->packagesPath() . '/');
        if ($fromPackages) {
            $target = ($this->paths->isPublicLayout() ? 'var/modules/' : 'source/modules/')
                . ($composer['extra']['oxideshop']['target-directory'] ?? $package);
        } else {
            $target = ltrim(substr($dir, strlen($this->paths->root())), '/');
        }
        $reinstall = $fromPackages && !$this->paths->isPublicLayout()
            ? "composer reinstall $package (Composer copies the package into source/modules), then "
            : '';

        return "Next: {$reinstall}$console module:install-configuration $target, then $console module:activate $id"
            . ($migrations ? ', then vendor/bin/oe-eshop-db_migrate migrations:migrate' : '')
            . ($migrations ? '.' : '. The module configuration, not the files, holds the blocks.');
    }
}
