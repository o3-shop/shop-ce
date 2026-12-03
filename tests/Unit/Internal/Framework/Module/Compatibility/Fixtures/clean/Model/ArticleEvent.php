<?php

namespace CompatFixture\Clean\Model;

use Symfony\Contracts\EventDispatcher\Event;

class ArticleEvent extends Event
{
    public function isPropagationStopped(): bool
    {
        return false;
    }

    public function getArticle(): Article
    {
        return new Article();
    }
}
