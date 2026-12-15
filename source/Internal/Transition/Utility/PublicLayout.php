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

namespace OxidEsales\EshopCommunity\Internal\Transition\Utility;

/**
 * Public layout: the shop stays in vendor/o3-shop/shop-ce and <root>/public is the docroot;
 * config/ and var/ (with the module and theme links in var/modules, var/themes) sit in the project root.
 * Legacy layout: the shop is copied to <root>/source, which is docroot, code and config dir at once.
 *
 * Deliberately free of dependencies: source/paths.php loads it before the autoloader. shop-facts
 * answers the same question for the tools (Facts::isPublicLayout()).
 */
final class PublicLayout
{
    public static function isUsedBy(string $shopRootPath): bool
    {
        if (!is_dir($shopRootPath . '/vendor/o3-shop/shop-ce/source')) {
            return false;
        }
        // fast path for web requests; public/ is generated, so a fresh clone or a just converted shop
        // has none yet: then the opt-in in the root composer.json decides
        if (is_file($shopRootPath . '/public/index.php')) {
            return true;
        }
        $composer = is_file($shopRootPath . '/composer.json')
            ? json_decode((string) file_get_contents($shopRootPath . '/composer.json'), true)
            : null;

        return ($composer['extra']['oxideshop']['layout'] ?? null) === 'public';
    }
}
