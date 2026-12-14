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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\IdeHelperCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class IdeHelperCommandTest extends TestCase
{
    private TempProject $project;

    protected function setUp(): void
    {
        $this->project = new TempProject();
    }

    protected function tearDown(): void
    {
        $this->project->remove();
    }

    public function testSkipsWhenTheHelperIsNotInstalled(): void
    {
        $runner = new FakeProcessRunner();

        $this->assertSame(0, (new CommandTester(new IdeHelperCommand($this->project->paths(), $runner)))->execute([]));
        $this->assertSame([], $runner->calls);
    }

    public function testRunsTheHelperWithPhpAndPassesItsExitCode(): void
    {
        $helper = $this->project->root . '/vendor/bin/oe-eshop-ide_helper';
        mkdir(dirname($helper), 0777, true);
        touch($helper);
        $runner = new FakeProcessRunner([PHP_BINARY . ' ' . $helper => 3]);

        $this->assertSame(3, (new CommandTester(new IdeHelperCommand($this->project->paths(), $runner)))->execute([]));
        $this->assertSame([[PHP_BINARY, $helper]], $runner->calls);
    }
}
