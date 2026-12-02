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

use Composer\Autoload\ClassLoader;
use OxidEsales\EshopCommunity\Core\Autoload\BackwardsCompatibilityClassMapProvider;

/**
 * Answers "does this class exist?" without running autoloaders. class_exists() is not
 * safe here: the shop's ModuleAutoload builds module chains (loading module classes)
 * for unknown names, and some library files run code when they are included.
 */
class ClassLocator
{
    /** @var array<string, string>|null lower-case 1.x alias (oxarticle) => unified class */
    private ?array $backwardsCompatibilityMap = null;

    public function exists(string $className): bool
    {
        return $this->resolve($className) !== null;
    }

    /**
     * Reflection of a shop or library class, or null if it does not exist. Only call this
     * for names that are not module classes.
     */
    public function reflect(string $className): ?\ReflectionClass
    {
        $resolved = $this->resolve($className);

        return $resolved === null ? null : new \ReflectionClass($resolved);
    }

    /**
     * Is $className the same as, a subclass of or an implementation of $parentName (1.x aliases resolved)?
     * Null when either class does not exist or cannot be loaded. Only call this for names that are not
     * module classes.
     */
    public function isA(string $className, string $parentName): ?bool
    {
        $className = $this->resolve($className);
        $parentName = $this->resolve($parentName);
        if ($className === null || $parentName === null) {
            return null;
        }
        try {
            return is_a($className, $parentName, true);
        } catch (\Throwable) {
            return null; // e.g. a library class whose own parent is not installed
        }
    }

    /**
     * The real class behind a class_alias() of a library class (e.g. the Symfony BC aliases
     * in Core/Compatibility), or null. The 1.x shop aliases (oxarticle) are not reported.
     */
    public function aliasTarget(string $className): ?string
    {
        $className = ltrim($className, '\\');
        if (
            isset($this->backwardsCompatibilityMap()[strtolower($className)])
            || !(class_exists($className, false) || interface_exists($className, false))
        ) {
            return null;
        }
        $realName = (new \ReflectionClass($className))->getName();

        return strcasecmp($realName, $className) === 0 ? null : $realName;
    }

    private function resolve(string $className): ?string
    {
        $className = ltrim($className, '\\');
        if (
            class_exists($className, false)
            || interface_exists($className, false)
            || trait_exists($className, false)
        ) {
            return $className;
        }

        $className = $this->backwardsCompatibilityMap()[strtolower($className)] ?? $className;

        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            if ($loader->findFile($className) !== false) {
                return $className;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function backwardsCompatibilityMap(): array
    {
        return $this->backwardsCompatibilityMap ??= (new BackwardsCompatibilityClassMapProvider())->getMap();
    }
}
