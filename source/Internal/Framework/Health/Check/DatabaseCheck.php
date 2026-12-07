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

class DatabaseCheck implements HealthCheckInterface
{
    /**
     * @param \Closure(): Connection $connection connects lazily, so a DB outage surfaces here and not in the container
     */
    public function __construct(private readonly \Closure $connection)
    {
    }

    public function getName(): string
    {
        return 'database';
    }

    public function isCritical(): bool
    {
        return true;
    }

    public function check(): ?string
    {
        ($this->connection)()->executeQuery('SELECT 1');

        return self::OK;
    }
}
