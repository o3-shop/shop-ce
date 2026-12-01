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

namespace OxidEsales\EshopCommunity\Tests\Unit\Core;

use OxidEsales\Facts\Facts;
use PHPUnit\Framework\TestCase;

/**
 * Core assigns these properties without declaring them. Declaring them in
 * core broke OXID 6.4 modules that redeclare them with a type or a stricter
 * visibility (fatal at compile time, e.g. a module's
 * `protected array $_aStaticUrlCache = [];`). So core leaves them undeclared
 * and marks the classes #[\AllowDynamicProperties] (no PHP 8.2+ deprecation).
 */
final class DynamicPropertyCompatibilityTest extends TestCase
{
    private const CORE = 'OxidEsales\\EshopCommunity\\';

    /**
     * @dataProvider undeclaredProperties
     */
    public function testPropertyStaysUndeclaredOnAClassThatAllowsDynamicProperties(string $class, string $property): void
    {
        $reflection = new \ReflectionClass(self::CORE . $class);

        $this->assertFalse(
            $reflection->hasProperty($property),
            "$class::\$$property must stay undeclared: modules redeclare it with their own type/visibility."
        );
        $this->assertCount(
            1,
            $reflection->getAttributes(\AllowDynamicProperties::class),
            "$class needs #[\\AllowDynamicProperties] (PHP 8.2+ deprecates dynamic properties)."
        );
    }

    public function undeclaredProperties(): array
    {
        return [
            ['Application\\Controller\\Admin\\AdminDetailsController', 'oCatTree'],
            ['Application\\Controller\\Admin\\ToolsList', 'aSQLs'],
            ['Application\\Controller\\Admin\\UserAddress', 'sSavedOxid'],
            ['Application\\Controller\\BasketController', '_iWrapCnt'],
            ['Application\\Controller\\ContactController', '_oUserData'],
            ['Application\\Controller\\ContentController', '_oDelList'],
            ['Application\\Controller\\FrontendController', '_sActiveLangAbbr'],
            ['Application\\Controller\\FrontendController', '_oPromoFinishedList'],
            ['Application\\Controller\\FrontendController', '_oPromoCurrentList'],
            ['Application\\Controller\\FrontendController', '_oPromoFutureList'],
            ['Application\\Controller\\FrontendController', '_blShowPromotions'],
            ['Application\\Controller\\ReviewController', '_iAllArtCnt'],
            ['Application\\Controller\\ThankYouController', '_oOrder'],
            ['Application\\Model\\Basket', '_isForOrderRecalculation'],
            ['Application\\Model\\Basket', 'aDiscounts'],
            ['Application\\Model\\Search', 'iActPage'],
            ['Core\\Exception\\ExceptionToDisplay', '_aMessageArgs'],
            ['Core\\SeoEncoder', '_aStaticUrlCache'],
            ['Core\\Utils', '_aFileCacheMeta'],
            ['Core\\ViewConfig', '_dBasketTimeLeft'],
        ];
    }

    /**
     * The real-world case (allfirewalls' trobugfix module). A compile error
     * cannot be caught in-process, so the class is declared in a PHP subprocess.
     */
    public function testModuleMayRedeclareAPropertyWithAType(): void
    {
        $code = 'require $argv[1];'
            . ' eval(\'class ModuleSeoEncoder extends \\\\' . self::CORE . 'Core\\\\SeoEncoder'
            . ' { protected array $_aStaticUrlCache = []; }\');'
            . ' echo "loaded";';
        $command = implode(' ', array_map('escapeshellarg', [
            PHP_BINARY,
            '-r',
            $code,
            (new Facts())->getVendorPath() . '/autoload.php',
        ])) . ' 2>&1';

        exec($command, $output, $exitCode);

        $this->assertSame(0, $exitCode, implode("\n", $output));
        $this->assertSame('loaded', end($output));
    }
}
