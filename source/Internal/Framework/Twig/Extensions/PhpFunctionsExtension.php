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
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>.
 *
 * @copyright  Copyright © OXID eSales AG. All rights reserved.
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 *
 * Modified for O3-Shop (2026): adopted from OXID twig-component v1.1.0, ported to Twig 3.
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Internal\Framework\Twig\Extensions;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Class PhpFunctionsExtension
 *
 * @package OxidEsales\EshopCommunity\Internal\Framework\Twig\Extensions
 * @deprecated
 */
class PhpFunctionsExtension extends AbstractExtension
{
    /**
     * @return TwigFunction[]
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('count', 'count', ['deprecated' => true, 'alternative' => 'length']),
            new TwigFunction('empty', $this->twigEmpty(...), ['deprecated' => true, 'alternative' => 'length']),
            new TwigFunction('isset', $this->twigIsset(...), ['deprecated' => true, 'alternative' => 'is defined']),
        ];
    }

    /**
     * @param null $value
     *
     * @return bool
     */
    public function twigIsset($value = null): bool
    {
        return isset($value);
    }

    /**
     * PHP's empty() is a language construct, not a callable, so it needs a wrapper.
     *
     * @param mixed $value
     */
    public function twigEmpty($value = null): bool
    {
        return empty($value);
    }
}
