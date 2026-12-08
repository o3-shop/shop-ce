<?php

// O3-Shop public layout: the setup wizard lives in vendor/o3-shop/shop-ce, this file hands the request over.
// Published only while the shop is not configured; the wizard deletes it when it is done.
require __DIR__ . '/../../vendor/o3-shop/shop-ce/source/Setup/index.php';
