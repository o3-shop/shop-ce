<?php

namespace CompatFixture\Clean\Model;

use Symfony\Contracts\EventDispatcher\Event;

class Article extends Article_parent
{
    // PHP does not check constructor signatures
    public function __construct(int $required)
    {
        parent::__construct();
    }

    // variadic covers the parent's parameters
    public function getLink(...$arguments)
    {
        return parent::getLink(...$arguments);
    }

    // private in the parent: not an override
    public function resolveManufacturerTitle(int $other): int
    {
        return $other;
    }

    protected function _getAttribsString(&$sAttributeSql, &$iCnt)
    {
    }

    public function createEvent(): Event
    {
        return class_exists(\Some\Optional\Thing::class) ? new Event() : new Event();
    }
}
