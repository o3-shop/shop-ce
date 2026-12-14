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

namespace OxidEsales\EshopCommunity\Tests\Integration\Internal\Framework\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class O3ConsoleWithoutDatabaseTest extends TestCase
{
    private function o3(array $args): Process
    {
        $root = dirname(__DIR__, 5);
        $process = new Process(
            array_merge([PHP_BINARY, $root . '/o3'], $args),
            $root,
            ['O3SHOP_CONF_DBHOST' => 'nowhere.invalid']
        );
        $process->run();

        return $process;
    }

    public function testListWorksWithoutDatabase(): void
    {
        $process = $this->o3(['list']);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('module:activate', $process->getOutput());
        $this->assertStringContainsString('cache:clear', $process->getOutput());
        // Symfony 5.4 prints aliases as "[oe:...]" in the description; the old name must not be listed as a command of its own
        $this->assertDoesNotMatchRegularExpression('/^\s+oe:module:activate\s/m', $process->getOutput());
    }

    public function testHelpOfOldNameResolvesThroughAlias(): void
    {
        $process = $this->o3(['help', 'oe:module:activate']);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('module:activate', $process->getOutput());
    }
}
