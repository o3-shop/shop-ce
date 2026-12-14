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
            ->addArgument('package', InputArgument::REQUIRED, 'Composer package with an optional constraint: vendor/package, vendor/package:^1.2, vendor/package=^1.2 or "vendor/package ^1.2"')
            ->addOption('no-activate', null, InputOption::VALUE_NONE, 'Install the module but do not activate it')
            ->setHelp('Activation and cache clear apply to the default shop; the console has no --shop-id option, so for other shops use --no-activate and run module:activate per shop.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $requirement = trim((string) $input->getArgument('package'));
        [$package, $constraint] = [...preg_split('/[:= ]/', $requirement, 2), null];
        $package = strtolower((string) $package); // composer lowercases the vendor directory
        if (!preg_match('~^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$~', $package) || $constraint === '') {
            $output->writeln("<error>✖ '$requirement' is not a valid vendor/package[:constraint]. Nothing was run.</error>");
            return self::INVALID;
        }
        $root = $this->paths->root();
        $alreadyInstalled = is_dir($root . '/vendor/' . $package);

        if (!$this->step('composer require', [...($this->composer)(), 'require', '--no-interaction', $constraint === null ? $package : "$package:$constraint"], $output)) {
            return self::FAILURE;
        }
        if ($alreadyInstalled) {
            $output->writeln($this->paths->isPublicLayout()
                ? "<comment>'$package' was already installed; its files were replaced by the installed version.</comment>"
                : "<comment>'$package' was already installed; existing module files are kept.</comment>");
        }

        // later steps run as subprocesses so they load the code composer just installed
        $console = [PHP_BINARY, is_file($root . '/o3') ? $root . '/o3' : $root . '/vendor/bin/o3'];
        $modulePath = $this->modulePath($package);
        $moduleId = $this->moduleId($package, $modulePath, $output);
        if ($moduleId === null) {
            return $this->fail($package, $alreadyInstalled, $output);
        }

        $steps = ['module:install-configuration' => [...$console, 'module:install-configuration', $modulePath]];
        if (!$input->getOption('no-activate')) {
            $steps['module:activate'] = [...$console, 'module:activate', $moduleId];
        }
        $steps['cache:clear'] = [...$console, 'cache:clear'];

        foreach ($steps as $label => $command) {
            if (!$this->step($label, $command, $output)) {
                return $this->fail($package, $alreadyInstalled, $output);
            }
        }

        return self::SUCCESS;
    }

    private function fail(string $package, bool $alreadyInstalled, OutputInterface $output): int
    {
        $output->writeln($alreadyInstalled
            ? "<comment>'$package' was installed before this run, so it is not removed. To undo the composer change, restore composer.json and composer.lock from before and run composer install.</comment>"
            : "<comment>'$package' stays required. To undo, run: composer remove $package</comment>");

        return self::FAILURE;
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

    private function moduleId(string $package, string $modulePath, OutputInterface $output): ?string
    {
        $composerJson = $this->paths->root() . '/vendor/' . $package . '/composer.json';
        $json = is_file($composerJson) ? json_decode((string) file_get_contents($composerJson), true) : null;
        if (($json['type'] ?? null) !== 'oxideshop-module') {
            $output->writeln("<error>✖ '$package' is installed but is not an O3/OXID module (composer type is not 'oxideshop-module'). Later steps were not run.</error>");
            return null;
        }
        // read, not included: metadata.php is not executed
        $metadata = is_file($modulePath . '/metadata.php') ? (string) file_get_contents($modulePath . '/metadata.php') : '';
        if (!preg_match('~[\'"]id[\'"]\s*=>\s*[\'"]([^\'"]+)[\'"]~', $metadata, $match)) {
            $output->writeln("<error>✖ Could not read the module id from '$modulePath/metadata.php'. Later steps were not run.</error>");
            return null;
        }

        return $match[1];
    }
}
