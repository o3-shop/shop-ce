<?php

namespace CompatFixture\Missing;

use Symfony\Component\Debug\ExceptionHandler;
use Symfony\Component\EventDispatcher\Event;

class Listener extends ExceptionHandler
{
    public function onEvent(Event $event): Helper
    {
        return new Helper();
    }
}
