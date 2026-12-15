<?php

namespace CompatFixture\Override;

class StoppableEvent implements \Psr\EventDispatcher\StoppableEventInterface
{
    public function isPropagationStopped()
    {
        return false;
    }
}
