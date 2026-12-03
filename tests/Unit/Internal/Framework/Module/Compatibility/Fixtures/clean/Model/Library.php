<?php

namespace CompatFixture\Clean\Model;

use Symfony\Component\Console\Application;
use OxidEsales\EshopCommunity\Internal\Framework\Event\ShopAwareEventDispatcher;

class Command extends \Symfony\Component\Console\Command\Command
{
    // "= null" makes the type nullable like the parent's ?Application
    public function setApplication(Application $application = null)
    {
    }
}

class Dispatcher extends ShopAwareEventDispatcher
{
    protected function callListeners(array|\Traversable $listeners, string $eventName, object $event)
    {
    }
}

class Container implements \Psr\Container\ContainerInterface
{
    // dropping the parent's parameter type widens it
    public function get($id)
    {
    }

    public function has($id)
    {
        return false;
    }
}

class Text implements \Stringable
{
    public function __toString()
    {
        return '';
    }
}
