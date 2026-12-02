<?php

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Event;

use OxidEsales\EshopCommunity\Internal\Framework\Event\ShopAwareEventDispatcher;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\EventDispatcher\Event;

final class ShopAwareEventDispatcherTest extends TestCase
{
    public function testLegacyDispatchWithoutEventObjectCallsListeners(): void
    {
        $dispatcher = new ShopAwareEventDispatcher();
        $called = 0;
        $dispatcher->addListener('acme.cache_cleared', function () use (&$called) {
            $called++;
        });

        $dispatcher->dispatch('acme.cache_cleared');

        $this->assertSame(1, $called);
    }

    public function testLegacyArgumentOrderStillWorks(): void
    {
        $dispatcher = new ShopAwareEventDispatcher();
        $event = new Event();
        $received = null;
        $dispatcher->addListener('acme.event', function ($e) use (&$received) {
            $received = $e;
        });

        $dispatcher->dispatch('acme.event', $event);

        $this->assertSame($event, $received);
    }

    public function testNonStoppableEventObjectIsDispatched(): void
    {
        $dispatcher = new ShopAwareEventDispatcher();
        $event = new \stdClass();
        $received = null;
        $dispatcher->addListener(\stdClass::class, function ($e) use (&$received) {
            $received = $e;
        });

        $dispatcher->dispatch($event);

        $this->assertSame($event, $received);
    }
}
