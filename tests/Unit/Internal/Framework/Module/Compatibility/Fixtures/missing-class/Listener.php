<?php

namespace CompatFixture\Missing;

use Symfony\Component\Debug\ExceptionHandler;
use Symfony\Component\EventDispatcher\Event;

class Listener extends ExceptionHandler
{
    public function onEvent(Event $event): Helper
    {
        try {
            return $event instanceof \Some\Removed\Event ? new Helper() : new Helper();
        } catch (\Some\Removed\Exception $exception) {
            return new Helper();
        }
    }
}
