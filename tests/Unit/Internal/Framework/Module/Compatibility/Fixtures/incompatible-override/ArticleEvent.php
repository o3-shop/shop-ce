<?php

namespace CompatFixture\Override;

class ArticleEvent extends \Symfony\Contracts\EventDispatcher\Event
{
    public function isPropagationStopped()
    {
        return false;
    }
}
