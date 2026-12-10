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
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Replaces the POSIX-only "if [ -f … ]" composer script, so composer install also works on native Windows. */
final class IdeHelperCommand extends Command
{
    public function __construct(private readonly ProjectPaths $paths, private readonly ProcessRunner $runner)
    {
        parent::__construct('ide-helper');
    }

    protected function configure(): void
    {
        $this->setDescription('Generates the IDE helper file (skipped when o3-shop/shop-ide-helper is not installed).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $helper = $this->paths->root() . '/vendor/bin/oe-eshop-ide_helper';
        if (!is_file($helper)) {
            $output->writeln('o3-shop/shop-ide-helper is not installed, skipping.', OutputInterface::VERBOSITY_VERBOSE);
            return self::SUCCESS;
        }

        return $this->runner->run([PHP_BINARY, $helper], $this->paths->root(), $output);
    }
}
