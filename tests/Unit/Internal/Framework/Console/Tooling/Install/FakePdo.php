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

/** Records every statement; prepared reads answer with the first canned row whose key the SQL contains. */
final class FakePdo extends \PDO
{
    /** @var list<string> */
    public array $statements = [];
    /** @var array<string, list<mixed>> the params of the last execute() per prepared SQL */
    public array $params = [];

    /** @param array<string, list<mixed>> $rows SQL fragment => the row a read returns; reads match nothing return no row */
    public function __construct(private readonly array $rows = [])
    {
        parent::__construct('sqlite::memory:');
    }

    public function exec(string $statement): int|false
    {
        $this->statements[] = $statement;

        return 0;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->statements[] = $query;
        foreach ($this->rows as $fragment => $row) {
            if (str_contains($query, $fragment)) {
                return new FakeStatement($row, $this, $query);
            }
        }

        return new FakeStatement(null, $this, $query);
    }
}
