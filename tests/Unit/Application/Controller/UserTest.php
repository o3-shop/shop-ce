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

namespace OxidEsales\EshopCommunity\Tests\Unit\Application\Controller;

use Exception;
use oxDb;
use oxField;
use oxRegistry;
use oxTestModules;

/**
 * Testing user class
 */
class UserTest extends \OxidTestCase
{
    protected $_oUser = [];

    /**
     * Initialize the fixture.
     *
     * @return null
     */
    protected function setUp(): void
    {
        parent::setUp();

        // setting up user
        $this->setupUsers();
    }

    /**
     * Tear down the fixture.
     *
     * @return null
     */
    protected function tearDown(): void
    {
        if ($this->_oUser) {
            $this->_oUser->delete();
        }

        parent::tearDown();
    }

    /**
     * Setting up users
     */
    protected function setupUsers()
    {
        $myDB = oxDb::getDB();
        $sTable = getViewName('oxuser');
        $iLastCustNr = ( int ) $myDB->getOne('select max( oxcustnr ) from ' . $sTable) + 1;
        $this->_oUser = oxNew('oxuser');
        $this->_oUser->oxuser__oxshopid = new oxField($this->getConfig()->getShopId(), oxField::T_RAW);
        $this->_oUser->oxuser__oxactive = new oxField(1, oxField::T_RAW);
        $this->_oUser->oxuser__oxrights = new oxField('user', oxField::T_RAW);
        $this->_oUser->oxuser__oxusername = new oxField('test@oxid-esales.com', oxField::T_RAW);
        $this->_oUser->oxuser__oxpassword = new oxField(crc32('Test@oxid-esales.com'), oxField::T_RAW);
        $this->_oUser->oxuser__oxcustnr = new oxField($iLastCustNr + 1, oxField::T_RAW);
        $this->_oUser->oxuser__oxcountryid = new oxField('testCountry', oxField::T_RAW);
        $this->_oUser->save();

        $sQ = 'insert into oxaddress ( oxid, oxuserid, oxaddressuserid, oxcountryid ) values ( "test_user", "' . $this->_oUser->getId() . '", "' . $this->_oUser->getId() . '", "testCountry" ) ';
        $myDB->Execute($sQ);
    }

    public function testGetMustFillFields()
    {
        $this->getConfig()->setConfigParam('aMustFillFields', ['bb' => 'aa']);
        $oUserView = oxNew('user');
        $this->assertEquals(['aa' => 'bb'], $oUserView->getMustFillFields());
    }

    public function testGetShowNoRegOption()
    {
        $this->getConfig()->setConfigParam('blOrderDisWithoutReg', true);
        $oUserView = oxNew('user');
        $this->assertFalse($oUserView->getShowNoRegOption());
    }

    public function testGetLoginOption()
    {
        $this->setRequestParameter('option', 1);
        $oUserView = oxNew('user');
        $this->assertEquals(1, $oUserView->getLoginOption());
    }

    public function testGetLoginOptionIfNotLogedIn()
    {
        $this->setRequestParameter('option', 2);
        $oUserView = oxNew('user');
        $this->assertEquals(0, $oUserView->getLoginOption());
    }

    /**
     * Tests User::getOrderRemark() when not logged in and form was't submited
     */
    public function testGetOrderRemarkNoRemark()
    {
        // Ensure no leftover request parameter from other tests
        $this->setRequestParameter('order_remark', null);

        // get user returns false (not logged in)
        $oUserView = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getUser']);
        $oUserView->expects($this->once())->method('getUser')->will($this->returnValue(false));

        // not connected and no post (will return false)
        $this->assertFalse($oUserView->getOrderRemark());
    }

    /**
     * Tests User::getOrderRemark() when a remark was posted
     */
    public function testGetOrderRemarkFromPost()
    {
        // getting order remark from post
        $this->setRequestParameter('order_remark', 'test');

        // a posted remark wins, the login state is not needed
        $oUserView = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getUser']);
        $oUserView->expects($this->never())->method('getUser');
        $this->assertEquals('test', $oUserView->getOrderRemark());
    }

    /**
     * A logged-in shopper's posted remark wins over the stored one, e.g. when the
     * user step is shown again after switching the shipping address.
     */
    public function testGetOrderRemarkPostedWinsOverSessionWhenLoggedIn()
    {
        $this->getSession()->setVariable('ordrem', 'stored remark');
        $this->setRequestParameter('order_remark', 'typed remark');
        $oUserView = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getUser']);
        $oUserView->method('getUser')->will($this->returnValue(true));
        $this->assertEquals('typed remark', $oUserView->getOrderRemark());
    }

    /**
     * A remark the logged-in shopper cleared stays cleared.
     */
    public function testGetOrderRemarkPostedEmptyClearsSessionRemarkWhenLoggedIn()
    {
        $this->getSession()->setVariable('ordrem', 'stored remark');
        $this->setRequestParameter('order_remark', '');
        $oUserView = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getUser']);
        $oUserView->method('getUser')->will($this->returnValue(true));
        $this->assertFalse($oUserView->getOrderRemark());
    }

    /**
     * Tests User::getOrderRemark() when not logged in and form was submited
     */
    public function testGetOrderRemarkFromSession()
    {
        // setting the variable, nothing posted
        $this->setRequestParameter('order_remark', null);
        $this->getSession()->setVariable('ordrem', 'test');
        $oUserView = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getUser']);
        $oUserView->expects($this->once())->method('getUser')->will($this->returnValue(true));
        $this->assertEquals('test', $oUserView->getOrderRemark());
    }

    public function testIsNewsSubscribed()
    {
        $this->setRequestParameter('blnewssubscribed', null);
        $oUserView = oxNew('user');
        $this->assertFalse($oUserView->isNewsSubscribed());
    }

    public function testIsNewsSubscribedIfUserIsLogedIn()
    {
        $oNewsSubscribed = $this->getMock(\OxidEsales\Eshop\Application\Model\NewsSubscribed::class, ['getOptInStatus']);
        $oNewsSubscribed->expects($this->once())->method('getOptInStatus')->will($this->returnValue(true));
        $oUser = $this->getMock(\OxidEsales\Eshop\Application\Model\User::class, ['getNewsSubscription']);
        $oUser->expects($this->once())->method('getNewsSubscription')->will($this->returnValue($oNewsSubscribed));
        $oUserView = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getUser']);
        $oUserView->expects($this->once())->method('getUser')->will($this->returnValue($oUser));
        $this->assertTrue($oUserView->isNewsSubscribed());
    }

    /**
     * A logged-in shopper's posted newsletter choice wins over the stored one.
     */
    public function testIsNewsSubscribedPostedSubscriptionWinsWhenLoggedIn()
    {
        $this->setRequestParameter('blnewssubscribed', '1');
        $oUserView = $this->getUserViewWithNewsOptIn(0);
        $this->assertTrue((bool) $oUserView->isNewsSubscribed());
    }

    public function testIsNewsSubscribedPostedUnsubscriptionWinsWhenLoggedIn()
    {
        $this->setRequestParameter('blnewssubscribed', '0');
        $oUserView = $this->getUserViewWithNewsOptIn(1);
        $this->assertFalse((bool) $oUserView->isNewsSubscribed());
    }

    /**
     * User view whose logged-in user has the given stored newsletter opt-in status.
     */
    private function getUserViewWithNewsOptIn(int $optInStatus): \OxidEsales\Eshop\Application\Controller\UserController
    {
        $oNewsSubscribed = $this->getMock(\OxidEsales\Eshop\Application\Model\NewsSubscribed::class, ['getOptInStatus']);
        $oNewsSubscribed->method('getOptInStatus')->will($this->returnValue($optInStatus));
        $oUser = $this->getMock(\OxidEsales\Eshop\Application\Model\User::class, ['getNewsSubscription']);
        $oUser->method('getNewsSubscription')->will($this->returnValue($oNewsSubscribed));
        $oUserView = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getUser']);
        $oUserView->method('getUser')->will($this->returnValue($oUser));

        return $oUserView;
    }

    public function testShowShipAddress()
    {
        $oUserView = oxNew('user');

        $this->getSession()->setVariable('blshowshipaddress', false);
        $this->assertFalse($oUserView->showShipAddress());

        $this->getSession()->setVariable('blshowshipaddress', true);
        $this->assertTrue($oUserView->showShipAddress());
    }

    /**
     * Test view render.
     *
     * @return null
     */
    public function testRender()
    {
        $oUserView = oxNew('User');
        $this->assertEquals('page/checkout/user.tpl', $oUserView->render());
    }

    public function testRenderDoesNotCleanReservationsIfOff()
    {
        $this->getConfig()->setConfigParam('blPsBasketReservationEnabled', false);

        $oS = $this->getMock(\OxidEsales\Eshop\Core\Session::class, ['getBasketReservations']);
        $oS->expects($this->never())->method('getBasketReservations');

        $oU = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getSession']);
        $oU->expects($this->any())->method('getSession')->will($this->returnValue($oS));

        $oU->render();
    }

    public function testRenderDoesCleanReservationsIfOn()
    {
        $this->getConfig()->setConfigParam('blPsBasketReservationEnabled', true);

        $oR = $this->getMock('stdclass', ['renewExpiration']);
        $oR->expects($this->once())->method('renewExpiration')->will($this->throwException(new Exception('call is ok')));

        // Production uses Registry::getSession(), not $this->getSession()
        $oS = $this->getMock(\OxidEsales\Eshop\Core\Session::class, ['getBasketReservations']);
        $oS->expects($this->once())->method('getBasketReservations')->will($this->returnValue($oR));
        \OxidEsales\Eshop\Core\Registry::set(\OxidEsales\Eshop\Core\Session::class, $oS);

        $oU = oxNew(\OxidEsales\Eshop\Application\Controller\UserController::class);

        try {
            $oU->render();
        } catch (Exception $e) {
            $this->assertEquals('call is ok', $e->getMessage());

            return;
        }
        $this->fail('exception should have been thrown');
    }

    public function testRenderReturnsToBasketIfReservationOnAndBasketEmpty()
    {
        oxTestModules::addFunction('oxutils', 'redirect($url, $blAddRedirectParam = true, $iHeaderCode = 301)', '{throw new Exception($url);}');

        $this->getConfig()->setConfigParam('blPsBasketReservationEnabled', true);
        $this->setRequestParameter('sslredirect', 'forced');

        $oR = $this->getMock('stdclass', ['renewExpiration']);
        $oR->expects($this->once())->method('renewExpiration')->will($this->returnValue(null));

        $oB = $this->getMock(\OxidEsales\Eshop\Application\Model\Basket::class, ['getProductsCount']);
        $oB->expects($this->once())->method('getProductsCount')->will($this->returnValue(0));

        // Production uses Registry::getSession(), not $this->getSession()
        $oS = $this->getMock(\OxidEsales\Eshop\Core\Session::class, ['getBasketReservations', 'getBasket']);
        $oS->expects($this->once())->method('getBasketReservations')->will($this->returnValue($oR));
        $oS->expects($this->any())->method('getBasket')->will($this->returnValue($oB));
        \OxidEsales\Eshop\Core\Registry::set(\OxidEsales\Eshop\Core\Session::class, $oS);

        $oO = oxNew(\OxidEsales\Eshop\Application\Controller\UserController::class);

        try {
            $oO->render();
        } catch (Exception $e) {
            $this->assertEquals($this->getConfig()->getShopHomeURL() . 'cl=basket', $e->getMessage());

            return;
        }
        $this->fail('no Exception thrown in redirect');
    }

    public function testIsDownloadableProductWarning()
    {
        $myConfig = $this->getConfig();
        $myConfig->setConfigParam('blEnableDownloads', true);

        $oB = $this->getMock(\OxidEsales\Eshop\Application\Model\Basket::class, ['hasDownloadableProducts']);
        $oB->expects($this->once())->method('hasDownloadableProducts')->will($this->returnValue(true));

        $oS = $this->getMock(\OxidEsales\Eshop\Core\Session::class, ['getBasket']);
        $oS->expects($this->any())->method('getBasket')->will($this->returnValue($oB));

        // Production uses Registry::getSession(), not $this->getSession()
        \OxidEsales\Eshop\Core\Registry::set(\OxidEsales\Eshop\Core\Session::class, $oS);

        $oO = oxNew(\OxidEsales\Eshop\Application\Controller\UserController::class);

        $this->assertTrue($oO->isDownloadableProductWarning());
    }

    public function testISDownloadableProductWarningFalse()
    {
        $myConfig = $this->getConfig();
        $myConfig->setConfigParam('blEnableDownloads', true);

        $oS = $this->getMock(\OxidEsales\Eshop\Core\Session::class, ['getBasket']);
        $oS->expects($this->any())->method('getBasket')->will($this->returnValue(false));

        $oO = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getSession']);
        $oO->expects($this->any())->method('getSession')->will($this->returnValue($oS));

        $this->assertFalse($oO->isDownloadableProductWarning());
    }

    public function testIsDownloadableProductWarningFeatureOff()
    {
        $myConfig = $this->getConfig();
        $myConfig->setConfigParam('blEnableDownloads', false);

        $oB = oxNew('oxBasket');

        $oS = $this->getMock(\OxidEsales\Eshop\Core\Session::class, ['getBasket']);
        $oS->expects($this->any())->method('getBasket')->will($this->returnValue($oB));

        $oO = $this->getMock(\OxidEsales\Eshop\Application\Controller\UserController::class, ['getSession']);
        $oO->expects($this->any())->method('getSession')->will($this->returnValue($oS));

        $this->assertFalse($oO->isDownloadableProductWarning());
    }

    /**
     * Testing user::getBreadCrumb()
     *
     * @return null
     */
    public function testGetBreadCrumb()
    {
        $oUser = oxNew('User');
        $aResult = [];
        $aResults = [];

        $aResult['title'] = oxRegistry::getLang()->translateString('ADDRESS', oxRegistry::getLang()->getBaseLanguage(), false);
        $aResult['link'] = $oUser->getLink();

        $aResults[] = $aResult;

        $this->assertEquals($aResults, $oUser->getBreadCrumb());
    }

    /**
     * Testing user::modifyBillAddress()
     *
     * @return null
     */
    public function testModifyBillAddress()
    {
        $this->setConfigParam('blnewssubscribed', true);

        $oUser = oxNew('User');
        $this->assertEquals($this->getRequestParameter('blnewssubscribed'), $oUser->modifyBillAddress());
    }
}
