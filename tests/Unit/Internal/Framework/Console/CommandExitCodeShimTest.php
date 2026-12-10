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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console;

use OxidEsales\EshopCommunity\Internal\Framework\Console\CommandExitCodeShim;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;

final class CommandExitCodeShimTest extends TestCase
{
    public function testCommandWithoutIntReturnRunsWithExitCodeZero(): void
    {
        $command = new class ('legacy') extends Command {
            protected function execute(InputInterface $input, OutputInterface $output)
            {
            }
        };

        $this->assertSame(0, CommandExitCodeShim::wrap($command)->run(new ArrayInput([]), new NullOutput()));
    }

    public function testCommandDeclaringIntIsReturnedUnchanged(): void
    {
        $command = new class ('modern') extends Command {
            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                return 3;
            }
        };

        $this->assertSame(3, CommandExitCodeShim::wrap($command)->run(new ArrayInput([]), new NullOutput()));
    }
}
