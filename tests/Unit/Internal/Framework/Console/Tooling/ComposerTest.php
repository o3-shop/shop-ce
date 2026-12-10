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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Composer;
use PHPUnit\Framework\TestCase;

final class ComposerTest extends TestCase
{
    public function testUsesComposerPharInProjectRoot(): void
    {
        $root = sys_get_temp_dir() . '/o3composer-' . bin2hex(random_bytes(4));
        mkdir($root);
        touch($root . '/composer.phar');

        $this->assertSame([PHP_BINARY, $root . '/composer.phar'], Composer::command($root, fn () => null));
        unlink($root . '/composer.phar');
        rmdir($root);
    }

    public function testPrefersComposerOnPath(): void
    {
        $this->assertSame(['/usr/bin/composer'], Composer::command('/tmp', fn () => '/usr/bin/composer'));
    }

    public function testFailsWithoutComposer(): void
    {
        $this->expectExceptionMessage('Composer not found');
        Composer::command('/nonexistent', fn () => null);
    }
}
