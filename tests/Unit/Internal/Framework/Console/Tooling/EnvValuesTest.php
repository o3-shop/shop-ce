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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\EnvValues;
use PHPUnit\Framework\TestCase;

final class EnvValuesTest extends TestCase
{
    public function testParsesFileWithoutTouchingProcessEnv(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "O3SHOP_CONF_DBNAME=\"shop\"\nO3SHOP_CONF_TEST_ONLY_X=1\n");

        $values = EnvValues::read($file);

        $this->assertSame('shop', $values['O3SHOP_CONF_DBNAME']);
        $this->assertFalse(getenv('O3SHOP_CONF_TEST_ONLY_X'));
        unlink($file);
    }

    public function testRealEnvironmentWins(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "O3SHOP_CONF_TEST_ONLY_Y=file\n");
        putenv('O3SHOP_CONF_TEST_ONLY_Y=real');

        $this->assertSame('real', EnvValues::read($file)['O3SHOP_CONF_TEST_ONLY_Y']);
        putenv('O3SHOP_CONF_TEST_ONLY_Y');
        unlink($file);
    }

    public function testMissingFileGivesNull(): void
    {
        $this->assertNull(EnvValues::read('/nonexistent/.env'));
    }
}
