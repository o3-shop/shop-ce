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

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Integration\Application\Model;

use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\TestingLibrary\UnitTestCase;

final class UserTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        $this->_getDbRestore()->restoreTable('oxuser');
        $this->_getDbRestore()->restoreTable('oxaddress');
        $this->_getDbRestore()->restoreTable('oxremark');
        $this->_getDbRestore()->restoreTable('oxobject2group');

        parent::tearDown();
    }

    /**
     * Test, that during the deletion of a user all user data is deleted due to transaction commit.
     */
    public function testUserDeletionTransactionCommit()
    {
        $userId = 'testUserIdDeletionTransactionC';
        $addressId = 'testAddrIdDeletionTransactionC';
        $this->addUserData($userId, $addressId);
        $user = oxNew(\OxidEsales\Eshop\Application\Model\User::class);
        if (false === $user->load($userId)) {
            $this->fail('User cannot be loaded: ' . $userId);
        }

        $user->delete();

        $this->assertUserDataDeletedAfterTransactionCommit(
            $userId,
            $addressId
        );
    }

    /**
     * Test, that during the deletion of a user no user data is deleted due to transaction rollback.
     */
    public function testUserDeletionTransactionRollback()
    {
        $userId = 'testUserDeletionTransactionR';
        $addressId = 'testAddrIdDeletionTransactionR';
        $this->addUserData($userId, $addressId);
        $userMock = $this->getMockBuilder(\OxidEsales\Eshop\Application\Model\User::class)
            ->setMethods(['deleteAdditionally'])
            ->getMock();
        $userMock->expects($this->any())
            ->method('deleteAdditionally')
            // Use an exception, which is most probably not thrown in real code
            ->will($this->throwException(new \OverflowException()));
        if (false === $userMock->load($userId)) {
            $this->fail('User cannot be loaded: ' . $userId);
        }

        $exceptionThrown = false;
        try {
            $userMock->delete();
        } catch (\OverflowException $exception) {
            $exceptionThrown = true;
        }

        $this->assertTrue($exceptionThrown, 'An exception has been thrown');
        $this->assertUserDataNotDeletedAfterTransactionRollback(
            $userId,
            $addressId
        );
    }

    public function testSetUpdateKeyWillPersistResetPasswordToken(): void
    {
        $userId = uniqid('user', true);
        $user = oxNew(User::class);
        $user->setId($userId);
        $this->assertEmpty($user->getFieldData('oxuser__oxupdatekey'));

        $user->setUpdateKey();

        $user = oxNew(User::class);
        $user->load($userId);
        $token = $user->getFieldData('oxuser__oxupdatekey');
        $this->assertEquals(32, strlen($token));
    }

    public function testSetUpdateKeyWillPersistExpectedPasswordTokenExpirationTime(): void
    {
        $userId = uniqid('user', true);
        $user = oxNew(User::class);
        $user->setId($userId);
        $this->assertEmpty($user->getFieldData('oxuser__oxupdateexp'));

        $user->setUpdateKey();

        $user = oxNew(User::class);
        $user->load($userId);
        $tokenExpirationTime = $user->getFieldData('oxuser__oxupdateexp');
        $nowPlusExpiration = time() + $user->getUpdateLinkTerm();
        $this->assertLessThanOrEqual(1, $nowPlusExpiration - $tokenExpirationTime);
    }

    /**
     * A registered customer may take over the address of a guest (a row
     * without a password): the guest row makes room. o3-shop/o3-shop#96
     */
    public function testChangeUserDataTakesOverTheAddressOfAGuest(): void
    {
        $customer = $this->createCustomer('customer96', 'customer96@example.com', 'secret-96');
        $this->createCustomer('guest96', 'guest96@example.com', '');
        $this->addAddress('customerAddr96', 'customer96');

        $customer->changeUserData('customer96@example.com', $customer->getFieldData('oxpassword'), $customer->getFieldData('oxpassword'), $this->invoiceAddress('guest96@example.com'), []);

        $reloaded = oxNew(User::class);
        $reloaded->load('customer96');
        $this->assertSame('guest96@example.com', $reloaded->getFieldData('oxusername'));
        $this->assertFalse(oxNew(User::class)->load('guest96'), 'guest row replaced');
        $this->assertSame('1', (string) $this->getDb()->getOne("select count(*) from oxaddress where oxid = 'customerAddr96'"), 'customer data kept');
    }

    public function testRejectedChangeKeepsTheGuest(): void
    {
        $customer = $this->createCustomer('customer96', 'customer96@example.com', 'secret-96');
        $this->createCustomer('guest96', 'guest96@example.com', '');
        $invoiceAddress = $this->invoiceAddress('guest96@example.com');
        $invoiceAddress['oxuser__oxlname'] = '';

        try {
            $customer->changeUserData('customer96@example.com', $customer->getFieldData('oxpassword'), $customer->getFieldData('oxpassword'), $invoiceAddress, []);
            $this->fail('An empty last name must be rejected.');
        } catch (\OxidEsales\Eshop\Core\Exception\InputException $exception) {
        }

        $this->assertTrue(oxNew(User::class)->load('guest96'), 'guest row kept');
    }

    public function testChangeUserDataStillRefusesTheAddressOfARegisteredCustomer(): void
    {
        $customer = $this->createCustomer('customer96', 'customer96@example.com', 'secret-96');
        $this->createCustomer('other96', 'other96@example.com', 'other-96');

        try {
            $customer->changeUserData('customer96@example.com', $customer->getFieldData('oxpassword'), $customer->getFieldData('oxpassword'), $this->invoiceAddress('other96@example.com'), []);
            $this->fail('The address of a registered customer must be rejected.');
        } catch (\OxidEsales\Eshop\Core\Exception\UserException $exception) {
        }

        $this->assertTrue(oxNew(User::class)->load('other96'));
    }

    public function testFailedSaveKeepsTheGuest(): void
    {
        $this->createCustomer('customer96', 'customer96@example.com', 'secret-96');
        $this->createCustomer('guest96', 'guest96@example.com', '');
        $customer = $this->getMockBuilder(User::class)->onlyMethods(['save'])->getMock();
        $customer->method('save')->willThrowException(new \RuntimeException('save failed'));
        $customer->load('customer96');

        try {
            $customer->changeUserData('customer96@example.com', $customer->getFieldData('oxpassword'), $customer->getFieldData('oxpassword'), $this->invoiceAddress('guest96@example.com'), []);
            $this->fail('The failing save must surface.');
        } catch (\RuntimeException $exception) {
        }

        $this->assertTrue(oxNew(User::class)->load('guest96'), 'guest row restored by the rollback');
    }

    private function createCustomer(string $id, string $userName, string $password): User
    {
        $this->setConfigParam('aMustFillFields', ['oxuser__oxlname']);
        $this->setRequestParameter('user_password', 'secret-96');
        $user = oxNew(User::class);
        $user->setId($id);
        $user->assign($this->invoiceAddress($userName) + [
            'oxuser__oxshopid' => 1,
            'oxuser__oxrights' => 'user',
            'oxuser__oxactive' => 1,
        ]);
        if ($password !== '') {
            $user->setPassword($password);
        }
        $user->save();
        $user->load($id);

        return $user;
    }

    private function invoiceAddress(string $userName): array
    {
        return [
            'oxuser__oxusername' => $userName,
            'oxuser__oxfname' => 'Erika',
            'oxuser__oxlname' => 'Mustermann',
            'oxuser__oxstreet' => 'Hauptstr.',
            'oxuser__oxstreetnr' => '1',
            'oxuser__oxzip' => '10115',
            'oxuser__oxcity' => 'Berlin',
            'oxuser__oxcountryid' => 'a7c40f631fc920687.20179984',
        ];
    }

    private function addAddress(string $addressId, string $userId): void
    {
        $this->getDb()->execute("insert into oxaddress (oxid, oxuserid) values ('$addressId', '$userId')");
    }

    /**
     * Assert that user data is deleted after transaction commit
     *
     * @param string $userId Id of the user to be deleted
     * @param string $addressId Id of the address to be delete
     */
    private function assertUserDataDeletedAfterTransactionCommit($userId, $addressId)
    {
        $user = oxNew(\OxidEsales\Eshop\Application\Model\User::class);
        $userAddress = oxNew(\OxidEsales\Eshop\Application\Model\Address::class);

        $this->assertFalse($user->load($userId), 'User has been deleted');
        $this->assertFalse($userAddress->load($addressId), 'User address has been deleted');
    }

    /**
     * Assert that user data is NOT deleted after transaction rollback
     *
     * @param string $userId Id of the user to not be deleted
     * @param string $addressId Id of the address not to be delete
     */
    private function assertUserDataNotDeletedAfterTransactionRollback($userId, $addressId)
    {
        $user = oxNew(\OxidEsales\Eshop\Application\Model\User::class);
        $userAddress = oxNew(\OxidEsales\Eshop\Application\Model\Address::class);

        $this->assertTrue($user->load($userId), 'User has not been deleted');
        $this->assertTrue($userAddress->load($addressId), 'User address has not been deleted');
    }

    /**
     * @param string $userId Id of the user to be added
     */
    /**
     * @param string $userId Id of the user to be added
     * @param string $addressId Id of the address to be added
     */
    private function addUserData($userId, $addressId)
    {
        $user = oxNew(\OxidEsales\Eshop\Application\Model\User::class);
        $user->setId($userId);
        if (!$user->save()) {
            $this->fail('User cannot be saved: ' . $userId);
        }

        $userAddress = oxNew(\OxidEsales\Eshop\Application\Model\Address::class);
        $userAddress->setId($addressId);
        $userAddress->oxaddress__oxuserid = new \OxidEsales\Eshop\Core\Field($userId, \OxidEsales\Eshop\Core\Field::T_RAW);
        if (!$userAddress->save()) {
            $this->fail('User address cannot be saved: ' . $addressId);
        }
    }
}
