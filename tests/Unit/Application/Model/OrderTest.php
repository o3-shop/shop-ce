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
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

namespace OxidEsales\EshopCommunity\Tests\Unit\Application\Model;

use oxField;
use OxidEsales\Eshop\Application\Model\Order;
use oxRegistry;

/**
 * Order model unit tests.
 */
class OrderTest extends \OxidTestCase
{
    /**
     * GHSA-9mf4-236v-hqrh (read side): a request-supplied deladrid must be ignored.
     * The delivery address comes from the session only, which is set server-side by
     * User::_assignAddress() to the caller's own addresses.
     */
    public function testGetDelAddressInfoIgnoresRequestDeladrid()
    {
        $oDb = $this->getDb();
        $sCountryId = $oDb->getOne('select oxid from oxcountry where oxactive = "1"');

        $sOwnUserId = $this->createTestUser('ghsa-9mf4-own@o3-shop.com');
        $oDb->Execute('insert into oxaddress (oxid, oxuserid, oxaddressuserid, oxcountryid) values ("ghsa9mf4ownaddr", "' . $sOwnUserId . '", "' . $sOwnUserId . '", "' . $sCountryId . '")');

        $sForeignUserId = $this->createTestUser('ghsa-9mf4-foreign@o3-shop.com');
        $oDb->Execute('insert into oxaddress (oxid, oxuserid, oxaddressuserid, oxcountryid) values ("ghsa9mf4frgnaddr", "' . $sForeignUserId . '", "' . $sForeignUserId . '", "' . $sCountryId . '")');

        // the session points at the caller's own address; the request tries to swap in a foreign one
        oxRegistry::getSession()->setVariable('deladrid', 'ghsa9mf4ownaddr');
        $this->setRequestParameter('deladrid', 'ghsa9mf4frgnaddr');

        $oOrder = oxNew(Order::class);
        $oDelAddress = $oOrder->getDelAddressInfo();

        $this->assertNotNull($oDelAddress);
        $this->assertEquals('ghsa9mf4ownaddr', $oDelAddress->getId());

        // with no session value, a request deladrid must yield nothing - not the foreign address
        oxRegistry::getSession()->setVariable('deladrid', null);
        $oDelAddress = $oOrder->getDelAddressInfo();
        $this->assertNull($oDelAddress);
    }

    private function createTestUser($sUserName)
    {
        $oUser = oxNew('oxUser');
        $oUser->oxuser__oxshopid = new oxField($this->getConfig()->getShopId(), oxField::T_RAW);
        $oUser->oxuser__oxusername = new oxField($sUserName, oxField::T_RAW);
        $oUser->oxuser__oxpassword = new oxField(crc32($sUserName), oxField::T_RAW);
        $oUser->oxuser__oxactive = new oxField(1, oxField::T_RAW);
        $oUser->oxuser__oxrights = new oxField('user', oxField::T_RAW);
        $oUser->oxuser__oxsal = new oxField('mr', oxField::T_RAW);
        $oUser->oxuser__oxfname = new oxField($sUserName, oxField::T_RAW);
        $oUser->oxuser__oxlname = new oxField($sUserName, oxField::T_RAW);
        $oUser->oxuser__oxcountryid = new oxField('testCountry', oxField::T_RAW);
        $oUser->save();

        return $oUser->getId();
    }
}