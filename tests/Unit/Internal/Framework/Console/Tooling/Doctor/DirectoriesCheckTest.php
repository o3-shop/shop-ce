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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\Doctor;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\CheckResult;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\DirectoriesCheck;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\TempProject;
use PHPUnit\Framework\TestCase;

final class DirectoriesCheckTest extends TestCase
{
    public function testMissingDirectoryFails(): void
    {
        $project = new TempProject();
        $result = (new DirectoriesCheck($project->paths(), $project->root . '/source/tmp'))->run();

        $this->assertSame(CheckResult::FAIL, $result->status);
        $this->assertStringContainsString('source/tmp', $result->message);
        $project->remove();
    }

    public function testWritableDirectoriesAreOk(): void
    {
        $project = new TempProject();
        foreach (['source/tmp', 'source/out/pictures', 'source/out/media', 'source/export', 'source/log'] as $dir) {
            mkdir($project->root . '/' . $dir, 0777, true);
        }

        $this->assertSame(CheckResult::OK, (new DirectoriesCheck($project->paths(), $project->root . '/source/tmp'))->run()->status);
        $project->remove();
    }
}
