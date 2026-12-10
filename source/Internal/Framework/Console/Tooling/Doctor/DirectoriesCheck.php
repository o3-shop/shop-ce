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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;

final class DirectoriesCheck implements DoctorCheck
{
    public function __construct(private readonly ProjectPaths $paths, private readonly ?string $compileDir)
    {
    }

    public function name(): string
    {
        return 'Directories';
    }

    public function run(): CheckResult
    {
        $root = $this->paths->root();
        $docroot = $this->paths->isPublicLayout() ? "$root/public" : "$root/source";
        $dirs = ["$docroot/out/pictures", "$docroot/out/media", "$docroot/export"];
        $dirs[] = $this->paths->isPublicLayout() ? "$root/var" : "$root/source/log";
        if ($this->compileDir !== null && !str_contains($this->compileDir, '<')) {
            $dirs[] = rtrim($this->compileDir, '/');
        }
        $bad = array_values(array_filter($dirs, fn (string $dir) => !is_dir($dir) || !is_writable($dir)));

        return $bad === []
            ? CheckResult::ok('All writable.')
            : CheckResult::fail('Missing or not writable: ' . implode(', ', $bad) . '.');
    }
}
