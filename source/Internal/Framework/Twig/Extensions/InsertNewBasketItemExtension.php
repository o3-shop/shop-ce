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

use OxidEsales\EshopCommunity\Internal\Transition\Adapter\TemplateLogic\InsertNewBasketItemLogicTwig;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Class InsertNewBasketItemExtension
 *
 * @package OxidEsales\EshopCommunity\Internal\Framework\Twig\Extensions
 */
class InsertNewBasketItemExtension extends AbstractExtension
{
    /**
     * @var InsertNewBasketItemLogicTwig
     */
    private $newBasketItemLogic;

    /**
     * InputHelpExtension constructor.
     *
     * @param InsertNewBasketItemLogicTwig $newBasketItemLogic
     */
    public function __construct(InsertNewBasketItemLogicTwig $newBasketItemLogic)
    {
        $this->newBasketItemLogic = $newBasketItemLogic;
    }

    /**
     * @return TwigFunction[]
     */
    public function getFunctions(): array
    {
        return [new TwigFunction('insert_new_basket_item', $this->insertNewBasketItem(...), ['needs_environment' => true, 'is_safe' => ['html']])];
    }

    /**
     * @param Environment $env
     * @param array       $params
     *
     * @return string
     */
    public function insertNewBasketItem(Environment $env, $params): string
    {
        return $this->newBasketItemLogic->getNewBasketItemTemplate($params, $env);
    }
}
