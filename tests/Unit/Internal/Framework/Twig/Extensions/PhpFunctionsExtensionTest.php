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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Twig\Extensions;

use OxidEsales\EshopCommunity\Internal\Framework\Twig\Extensions\PhpFunctionsExtension;
use PHPUnit\Framework\TestCase;

/**
 * `empty` was registered with the PHP language construct as its callback, which
 * is not callable: every template calling empty() (O3-Theme 2.x: My orders,
 * password, news, wishlist suggest) crashed with
 * 'Callback for function "empty" is not callable'.
 */
final class PhpFunctionsExtensionTest extends TestCase
{
    public function testEveryRegisteredFunctionIsCallable(): void
    {
        foreach ((new PhpFunctionsExtension())->getFunctions() as $function) {
            $this->assertIsCallable($function->getCallable(), $function->getName() . '() has no callable callback.');
        }
    }

    /**
     * @dataProvider emptyValues
     */
    public function testEmptyBehavesLikePhpEmpty($value, bool $expected): void
    {
        $this->assertSame($expected, (new PhpFunctionsExtension())->twigEmpty($value));
    }

    public function emptyValues(): array
    {
        return [
            'null' => [null, true],
            'empty array' => [[], true],
            'empty string' => ['', true],
            'zero' => [0, true],
            'string zero' => ['0', true],
            'array with item' => [[1], false],
            'text' => ['x', false],
            'list object' => [new \ArrayObject([1]), false],
        ];
    }
}
