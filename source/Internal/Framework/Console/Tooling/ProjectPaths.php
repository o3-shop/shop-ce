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

use OxidEsales\EshopCommunity\Internal\Transition\Utility\PublicLayout;

/**
 * Paths of the project the console runs in. Needs no shop boot.
 */
final class ProjectPaths
{
    public function __construct(private readonly string $root)
    {
    }

    public static function detect(): self
    {
        $root = (string) realpath(\Composer\InstalledVersions::getRootPackage()['install_path']);

        return new self(rtrim($root, '/\\'));
    }

    public function root(): string
    {
        return $this->root;
    }

    public function isPublicLayout(): bool
    {
        return PublicLayout::isUsedBy($this->root);
    }

    public function sourcePath(): string
    {
        return $this->isPublicLayout() ? $this->shopPackagePath() . '/source' : $this->root . '/source';
    }

    /** vendor/o3-shop/shop-ce in a project, the root when shop-ce itself is the root package. */
    public function shopPackagePath(): string
    {
        $vendor = $this->root . '/vendor/o3-shop/shop-ce';

        return is_dir($vendor . '/source') ? $vendor : $this->root;
    }

    public function themesPath(): string
    {
        return $this->isPublicLayout() ? $this->root . '/var/themes' : $this->sourcePath() . '/Application/views';
    }

    /** `php o3` once the project has the ./o3 file, else the vendor/bin/o3 that Composer always links. */
    public function consoleCommand(): string
    {
        return is_file($this->root . '/o3') ? 'php o3' : 'vendor/bin/o3';
    }

    public function packagesPath(): string
    {
        return $this->root . '/packages';
    }

    /** read by bootstrap.php: while it exists the storefront answers 503 */
    public function maintenanceFlag(): string
    {
        return $this->root . '/var/maintenance';
    }

    public function envFile(): string
    {
        return $this->root . '/.env';
    }
}
