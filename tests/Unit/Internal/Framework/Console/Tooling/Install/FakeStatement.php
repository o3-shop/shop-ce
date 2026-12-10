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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\Install;

final class FakeStatement extends \PDOStatement
{
    /** @param list<mixed>|null $row */
    public function __construct(private readonly ?array $row, private readonly FakePdo $pdo, private readonly string $sql)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->pdo->params[$this->sql] = $params ?? [];

        return true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->row === null ? false : $this->row[$column];
    }

    public function rowCount(): int
    {
        return 1;
    }
}
