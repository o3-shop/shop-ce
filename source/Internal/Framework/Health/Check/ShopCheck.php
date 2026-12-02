<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Internal\Framework\Health\Check;

use Doctrine\DBAL\Connection;
use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthCheckInterface;
use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;

/**
 * Reports a deactivated shop (storefront shows the offline page) as "offline".
 * Informational only: the application itself is healthy, so the status stays "ok".
 * Checks the default shop (shop-ID 1 in the Community Edition).
 */
class ShopCheck implements HealthCheckInterface
{
    public const OFFLINE = 'offline';

    /**
     * @param \Closure(): Connection $connection
     */
    public function __construct(
        private readonly \Closure $connection,
        private readonly BasicContextInterface $context
    ) {
    }

    public function getName(): string
    {
        return 'shop';
    }

    public function isCritical(): bool
    {
        return false;
    }

    public function check(): ?string
    {
        /** @var Connection $connection */
        $connection = ($this->connection)();
        $queryBuilder = $connection->createQueryBuilder()
            ->select('oxactive')
            ->from('oxshops')
            ->where('oxid = :shopId')
            ->setParameter('shopId', $this->context->getDefaultShopId());

        $active = $connection->fetchOne($queryBuilder->getSQL(), $queryBuilder->getParameters());
        if ($active === false) {
            throw new \RuntimeException("Shop with shop-ID '{$this->context->getDefaultShopId()}' does not exist");
        }

        return $active ? self::OK : self::OFFLINE;
    }
}
