<?php

namespace CompatFixture\Clean\Model;

use Symfony\Contracts\EventDispatcher\Event;

class Article extends Article_parent
{
    public function getLink($iLang = null, $blMain = false, $extra = null)
    {
        return parent::getLink($iLang, $blMain);
    }

    public function createEvent(): Event
    {
        return new Event();
    }
}
