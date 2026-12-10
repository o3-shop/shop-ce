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
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class UpdateCommand extends Command
{
    /** @param \Closure(): list<string> $composer */
    public function __construct(
        private readonly ProjectPaths $paths,
        private readonly ProcessRunner $runner,
        private readonly \Closure $composer
    ) {
        parent::__construct('shop:update');
    }

    protected function configure(): void
    {
        $this->setDescription('Updates the shop in maintenance mode: doctor, composer update, migrations, views, cache clear.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Run the doctor and print the steps only')
            ->addOption('no-composer', null, InputOption::VALUE_NONE, 'Skip composer update');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<comment>shop:doctor</comment>');
        if ($this->getApplication()->find('shop:doctor')->run(new ArrayInput([]), $output) !== 0) {
            $output->writeln('<error>✖ shop:doctor found errors. Nothing was changed.</error>');
            return self::FAILURE;
        }

        $root = $this->paths->root();
        // later steps run as subprocesses so they load the code composer just installed
        $steps = [
            'migrations' => [PHP_BINARY, $root . '/vendor/bin/oe-eshop-db_migrate', 'migrations:migrate'],
            'views' => [PHP_BINARY, $root . '/vendor/bin/oe-eshop-db_views_generate'],
            'cache clear' => [PHP_BINARY, $this->paths->shopPackagePath() . '/bin/oe-console', 'cache:clear'],
        ];
        if (!$input->getOption('no-composer')) {
            $steps = ['composer update' => [...($this->composer)(), 'update', '--no-interaction']] + $steps;
        }

        if ($input->getOption('dry-run')) {
            foreach ($steps as $label => $command) {
                $output->writeln("would run $label: " . implode(' ', $command));
            }
            return self::SUCCESS;
        }

        // an owner who switched maintenance on before the update keeps it on afterwards
        $switchMaintenance = !is_file($this->paths->maintenanceFlag());
        if ($switchMaintenance && $this->maintenance('on', $output) !== 0) {
            return self::FAILURE;
        }

        foreach ($steps as $label => $command) {
            $output->writeln("<comment>$label</comment>");
            if ($this->runner->run($command, $root, $output) !== 0) {
                $output->writeln("<error>✖ $label failed. Later steps were not run.</error>");
                $output->writeln(sprintf(
                    '<comment>The storefront stays in maintenance. Fix the error, then run "%s shop:update" again'
                    . ' or "%1$s shop:maintenance off".</comment>',
                    $this->paths->consoleCommand()
                ));
                return self::FAILURE;
            }
            $output->writeln("<info>✔ $label</info>");
        }

        return $switchMaintenance ? $this->maintenance('off', $output) : self::SUCCESS;
    }

    private function maintenance(string $state, OutputInterface $output): int
    {
        return $this->getApplication()->find('shop:maintenance')->run(new ArrayInput(['state' => $state]), $output);
    }
}
