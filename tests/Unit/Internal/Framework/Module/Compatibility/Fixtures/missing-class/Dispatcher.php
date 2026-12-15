<?php

namespace CompatFixture\Missing;

class Dispatcher extends \OxidEsales\EshopCommunity\Internal\Framework\Event\ShopAwareEventDispatcher
{
    public function dispatch($event, $eventName = null): \Gone\Event
    {
    }

    protected function callListeners(\Gone\Listeners|array $listeners, string $eventName, object $event)
    {
    }
}
