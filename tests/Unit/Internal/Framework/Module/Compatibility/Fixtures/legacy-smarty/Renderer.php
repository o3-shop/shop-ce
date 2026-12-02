<?php

namespace CompatFixture\Smarty;

class Renderer
{
    public function register($renderer, $other): void
    {
        $smarty = $renderer->getTemplateEngine()->getSmarty();
        $renderer->getTemplateEngine()->setSmarty($smarty);
        $other->getSmarty();
    }
}
