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

namespace OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class MaintenanceCommand extends Command
{
    public function __construct(private readonly ProjectPaths $paths)
    {
        parent::__construct('shop:maintenance');
    }

    protected function configure(): void
    {
        $this->setDescription('Switches the storefront maintenance page (503) on or off; the admin keeps working.')
            ->addArgument('state', InputArgument::OPTIONAL, 'on, off or status', 'status');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $flag = $this->paths->maintenanceFlag();
        $state = $input->getArgument('state');

        if ($state === 'on') {
            if (!is_dir(dirname($flag)) && !@mkdir(dirname($flag), 0775, true) && !is_dir(dirname($flag))) {
                $output->writeln('<error>✖ Could not create ' . dirname($flag) . '.</error>');
                return self::FAILURE;
            }
            if (@file_put_contents($flag, date(DATE_ATOM) . PHP_EOL) === false) {
                $output->writeln("<error>✖ Could not write $flag.</error>");
                return self::FAILURE;
            }
        } elseif ($state === 'off') {
            if (is_file($flag) && !@unlink($flag)) {
                $output->writeln("<error>✖ Could not remove $flag.</error>");
                return self::FAILURE;
            }
        } elseif ($state !== 'status') {
            $output->writeln("<error>Unknown state '$state'. Use on, off or status.</error>");
            return self::INVALID;
        }

        $output->writeln(is_file($flag)
            ? '<comment>Maintenance mode is on: the storefront answers 503, the admin works.</comment>'
            : '<info>Maintenance mode is off.</info>');

        return self::SUCCESS;
    }
}
