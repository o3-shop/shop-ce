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
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class ModuleRequireCommand extends Command
{
    /** @param \Closure(): list<string> $composer */
    public function __construct(
        private readonly ProjectPaths $paths,
        private readonly ProcessRunner $runner,
        private readonly \Closure $composer
    ) {
        parent::__construct('module:require');
    }

    protected function configure(): void
    {
        $this->setDescription('Installs a module with composer require, installs its configuration, activates it and clears the cache.')
            ->addArgument('package', InputArgument::REQUIRED, 'Composer package, with an optional version constraint: vendor/package or vendor/package:^1.2')
            ->addOption('no-activate', null, InputOption::VALUE_NONE, 'Install the module but do not activate it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $requirement = (string) $input->getArgument('package');
        $package = explode(':', $requirement, 2)[0];
        $root = $this->paths->root();

        if (!$this->step('composer require', [...($this->composer)(), 'require', '--no-interaction', $requirement], $output)) {
            return self::FAILURE;
        }

        // later steps run as subprocesses so they load the code composer just installed
        $console = [PHP_BINARY, is_file($root . '/o3') ? $root . '/o3' : $root . '/vendor/bin/o3'];
        $modulePath = $this->modulePath($package);
        $moduleId = $this->moduleId($modulePath);
        if ($moduleId === null) {
            $output->writeln("<error>✖ '$package' is installed but is not an O3/OXID module (no metadata.php with an id in '$modulePath'). Later steps were not run.</error>");
            return self::FAILURE;
        }

        $steps = ['module:install-configuration' => [...$console, 'module:install-configuration', $modulePath]];
        if (!$input->getOption('no-activate')) {
            $steps['module:activate'] = [...$console, 'module:activate', $moduleId];
        }
        $steps['cache:clear'] = [...$console, 'cache:clear'];

        foreach ($steps as $label => $command) {
            if (!$this->step($label, $command, $output)) {
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /** @param list<string> $command */
    private function step(string $label, array $command, OutputInterface $output): bool
    {
        $output->writeln("<comment>$label</comment>");
        if ($this->runner->run($command, $this->paths->root(), $output) !== 0) {
            $output->writeln("<error>✖ $label failed. Later steps were not run.</error>");
            return false;
        }
        $output->writeln("<info>✔ $label</info>");

        return true;
    }

    /** Where the shop composer plugin put the module: the package's target-directory, default its name. */
    private function modulePath(string $package): string
    {
        $composerJson = $this->paths->root() . '/vendor/' . $package . '/composer.json';
        $json = is_file($composerJson) ? json_decode((string) file_get_contents($composerJson), true) : null;
        $target = $json['extra']['oxideshop']['target-directory'] ?? $package;
        $modules = $this->paths->isPublicLayout() ? $this->paths->root() . '/var/modules' : $this->paths->sourcePath() . '/modules';

        return $modules . '/' . $target;
    }

    private function moduleId(string $modulePath): ?string
    {
        $metadata = $modulePath . '/metadata.php';
        if (!is_file($metadata)) {
            return null;
        }
        /** @var array<string, mixed> $aModule */
        $aModule = (static function (string $file): array {
            /** @var array<string, mixed> $aModule */
            $aModule = [];
            include $file;

            return $aModule;
        })($metadata);

        return isset($aModule['id']) ? (string) $aModule['id'] : null;
    }
}
