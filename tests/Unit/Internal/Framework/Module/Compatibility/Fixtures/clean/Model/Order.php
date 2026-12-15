<?php

namespace CompatFixture\Clean\Model;

use Acme\Bundled\Helper;

class Order extends Order_parent
{
    // oxBasket is the 1.x alias of the parent's Basket type
    public function finalizeOrder(\oxBasket $oBasket, $oUser, $blRecalculatingOrder = false)
    {
        return (new Helper())->run();
    }
}
