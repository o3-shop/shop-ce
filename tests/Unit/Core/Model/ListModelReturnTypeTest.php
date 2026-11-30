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

namespace OxidEsales\EshopCommunity\Tests\Unit\Core\Model;

use OxidEsales\EshopCommunity\Core\Model\ListModel;
use PHPUnit\Framework\TestCase;

/**
 * PHP 8.1 added return types to the ArrayAccess/Iterator/Countable methods. An
 * implementation without a compatible return type triggers a deprecation when
 * the class is loaded, unless the method carries #[\ReturnTypeWillChange].
 * Real return types are not an option: modules override these methods untyped.
 */
final class ListModelReturnTypeTest extends TestCase
{
    /**
     * @dataProvider splMethods
     */
    public function testSplMethodIsMarkedReturnTypeWillChange(string $method): void
    {
        if (\PHP_VERSION_ID < 80000) {
            $this->markTestSkipped('Attributes need PHP 8; PHP 7.4 has no tentative return types.');
        }

        $attributes = (new \ReflectionMethod(ListModel::class, $method))->getAttributes(\ReturnTypeWillChange::class);

        $this->assertCount(1, $attributes, "ListModel::$method() needs #[\\ReturnTypeWillChange].");
    }

    public function splMethods(): array
    {
        $methods = ['offsetExists', 'offsetGet', 'offsetSet', 'offsetUnset', 'rewind', 'current', 'key', 'next', 'valid', 'count'];

        return array_combine($methods, array_map(fn ($method) => [$method], $methods));
    }
}
