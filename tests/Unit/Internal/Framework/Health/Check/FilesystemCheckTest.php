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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Health\Check;

use OxidEsales\EshopCommunity\Internal\Framework\Health\Check\FilesystemCheck;
use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;
use PHPUnit\Framework\TestCase;

class FilesystemCheckTest extends TestCase
{
    public function testWritableCompileDirIsOk(): void
    {
        $this->assertSame('ok', $this->createCheck(sys_get_temp_dir())->check());
    }

    public function testMissingOrUnwritableCompileDirThrows(): void
    {
        // tests run as root, where chmod cannot make a directory unwritable; a missing one is not writable either
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Compile directory '/does/not/exist' is not writable");

        $this->createCheck('/does/not/exist')->check();
    }

    private function createCheck(string $compileDir): FilesystemCheck
    {
        $context = $this->createMock(BasicContextInterface::class);
        $context->method('getCacheDirectory')->willReturn($compileDir);

        return new FilesystemCheck($context);
    }
}
