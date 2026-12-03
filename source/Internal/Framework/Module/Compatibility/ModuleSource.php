<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility;

use PhpParser\Node;

/**
 * The parsed code of one module. Nothing of the module is loaded: loading an
 * incompatible class is the fatal error the check is meant to find.
 */
final class ModuleSource
{
    /**
     * @param array<string, Node[]> $files               parsed PHP files (path relative to $path => statements with
     *                                                   resolved names), test and vendor directories excluded
     * @param array<string, string> $extendedShopClasses lower-case module class => shop class it extends (metadata.php)
     * @param array<string, true>   $moduleClasses       lower-case names of the classes declared by every installed
     *                                                   module; these are never autoloaded
     */
    public function __construct(
        public readonly string $id,
        public readonly string $path,
        public readonly array $files,
        public readonly array $extendedShopClasses,
        public readonly array $moduleClasses
    ) {
    }

    public function isModuleClass(string $className): bool
    {
        $className = strtolower(ltrim($className, '\\'));

        // Foo_parent only exists once the module chain is built, which loads module classes.
        return isset($this->moduleClasses[$className]) || str_ends_with($className, '_parent');
    }
}
