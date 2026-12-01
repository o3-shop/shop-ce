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
 *
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\PHPStan;

use OxidEsales\EshopCommunity\Core\Model\BaseModel;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\PropertiesClassReflectionExtension;
use PHPStan\Reflection\PropertyReflection;

/**
 * Teaches PHPStan the database fields of OXID models: BaseModel::__get()/__set()
 * expose every column as a public `<table>__<column>` property holding a Field
 * (e.g. $article->oxarticles__oxtitle). Registered in phpstan.neon.dist.
 */
final class ModelFieldPropertiesExtension implements PropertiesClassReflectionExtension
{
    public function hasProperty(ClassReflection $classReflection, string $propertyName): bool
    {
        return self::isFieldName($propertyName) && self::isModel($classReflection);
    }

    public function getProperty(ClassReflection $classReflection, string $propertyName): PropertyReflection
    {
        return new ModelFieldPropertyReflection($classReflection);
    }

    public static function isFieldName(string $propertyName): bool
    {
        return (bool) preg_match('/^[a-z0-9_]+__[a-z0-9_]+$/i', $propertyName);
    }

    private static function isModel(ClassReflection $classReflection): bool
    {
        return $classReflection->getName() === BaseModel::class
            || in_array(BaseModel::class, $classReflection->getParentClassesNames(), true);
    }
}
