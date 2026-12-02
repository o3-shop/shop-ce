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

namespace OxidEsales\EshopCommunity\Core;

/**
 * Decorator for
 */
class AdminLogSqlDecorator
{
    protected $table = 'oxadminlog';

    /**
     * Injects argument to admin log insert sql.
     *
     * @param string $originalSql
     * @return string
     */
    public function prepareSqlForLogging($originalSql)
    {
        $userId = $this->getUserId();

        return "insert into {$this->table} (oxuserid, oxsql) values ('{$userId}', " . $this->quote($originalSql) . ')';
    }

    /**
     * Get currently logged in admin user id
     *
     * @return string|null
     */
    protected function getUserId()
    {
        $user = oxNew(\OxidEsales\Eshop\Application\Model\User::class);
        if ($user->loadAdminUser()) {
            return $user->getId();
        }

        return null;
    }

    /**
     * Quotes the string for saving in database field;
     *
     * @param string $str
     *
     * @return string
     */
    protected function quote($str)
    {
        return \OxidEsales\Eshop\Core\DatabaseProvider::getDb()->quote($str);
    }
}
