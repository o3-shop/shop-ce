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

namespace OxidEsales\EshopCommunity\Internal\Framework\Event;

use Psr\EventDispatcher\StoppableEventInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Contracts\EventDispatcher\Event;

class ShopAwareEventDispatcher extends EventDispatcher
{
    /**
     * Normalises the legacy Symfony 3.4 dispatch($eventName, $event) argument
     * order to the 5.x dispatch($event, $eventName) order, so OXID 6.4-era
     * modules and legacy core calls keep working after the Symfony upgrade.
     *
     * @param object|string $event
     * @param string|null   $eventName
     */
    public function dispatch($event, $eventName = null): object
    {
        if (is_string($event)) {
            [$event, $eventName] = [$eventName ?? new Event(), $event];
        }

        return parent::dispatch($event, $eventName);
    }

    /**
     * Skips listeners of shop aware subscribers that are not active in the current shop.
     * Symfony 5 calls callListeners() (doDispatch() was removed in Symfony 5.0).
     *
     * @param callable[] $listeners
     */
    protected function callListeners(iterable $listeners, string $eventName, object $event)
    {
        foreach ($listeners as $listener) {
            if ($event instanceof StoppableEventInterface && $event->isPropagationStopped()) {
                break;
            }
            if (
                is_array($listener) &&
                is_object($listener[0]) &&
                in_array(ShopAwareInterface::class, class_implements($listener[0])) &&
                ! $listener[0]->isActive()
            ) {
                continue;
            }
            call_user_func($listener, $event, $eventName, $this);
        }
    }
}
