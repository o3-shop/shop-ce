<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2022 OXID eSales AG (https://www.oxid-esales.com)
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

// Shop path constants. Loaded by bootstrap.php and health.php.

/**
 * Public layout: this file stays in <root>/vendor/o3-shop/shop-ce/source and <root>/public is the docroot;
 * config/ and var/ (with the module and theme links in var/modules, var/themes) sit in the project root (see PublicLayout).
 * health.php reads these constants before bootstrap.php.
 * Legacy layout: the shop is copied to <root>/source, which is docroot, code and config dir at once.
 */
$o3ProjectRoot = dirname(__DIR__, 4);
// only the shop in vendor/ runs the public layout. A legacy source/ copy never does, and it has no
// Internal/ directory (the composer plugin does not copy it), so PublicLayout is loaded only in vendor/.
$o3RunsFromVendor = basename(dirname(__DIR__, 3)) === 'vendor' && basename(dirname(__DIR__)) === 'shop-ce';
if ($o3RunsFromVendor) {
    require_once __DIR__ . '/Internal/Transition/Utility/PublicLayout.php';
}
define(
    'O3_PUBLIC_LAYOUT',
    $o3RunsFromVendor && \OxidEsales\EshopCommunity\Internal\Transition\Utility\PublicLayout::isUsedBy($o3ProjectRoot)
);
unset($o3RunsFromVendor);
define('INSTALLATION_ROOT_PATH', O3_PUBLIC_LAYOUT ? $o3ProjectRoot : dirname(__DIR__));
unset($o3ProjectRoot);
define(
    'OX_BASE_PATH',
    INSTALLATION_ROOT_PATH . DIRECTORY_SEPARATOR . (O3_PUBLIC_LAYOUT ? 'public' : 'source') . DIRECTORY_SEPARATOR
);
// shop code: Core, Application, Internal, migrations; the same directory as OX_BASE_PATH in the legacy layout
define('O3_SOURCE_PATH', __DIR__ . DIRECTORY_SEPARATOR);
define(
    'OX_LOG_FILE',
    (O3_PUBLIC_LAYOUT ? INSTALLATION_ROOT_PATH . DIRECTORY_SEPARATOR . 'var' : rtrim(OX_BASE_PATH, DIRECTORY_SEPARATOR))
    . DIRECTORY_SEPARATOR . 'log' . DIRECTORY_SEPARATOR . 'oxideshop.log'
);
define('OX_OFFLINE_FILE', OX_BASE_PATH . 'offline.html');
define('VENDOR_PATH', INSTALLATION_ROOT_PATH . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR);
