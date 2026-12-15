<?php

namespace CompatFixture\Smarty;

use OxidEsales\EshopCommunity\Internal\Framework\Templating\TemplateRendererBridgeInterface;

class Renderer
{
    public function register(TemplateRendererBridgeInterface $bridge, $other): void
    {
        $renderer = $bridge->getTemplateRenderer();
        $smarty = $renderer->getTemplateEngine()->getSmarty();
        $renderer->getTemplateEngine()->setSmarty($smarty);
        $other->getSmarty();
        \OxidEsales\Eshop\Core\Registry::getUtilsView()->getSmarty();
    }
}
