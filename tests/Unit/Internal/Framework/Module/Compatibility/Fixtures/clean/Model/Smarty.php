<?php

namespace CompatFixture\Clean\Model;

class Smarty
{
    public function read(object $wrapper): mixed
    {
        // getSmarty() on anything but the template engine is fine
        return $wrapper->getSmarty();
    }
}
