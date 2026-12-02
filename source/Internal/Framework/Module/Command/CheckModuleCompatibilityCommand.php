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

namespace OxidEsales\EshopCommunity\Internal\Framework\Module\Command;

use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Finding;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\ModuleCompatibilityChecker;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\Dao\ProjectConfigurationDaoInterface;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Path\ModulePathResolverInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Static check of the installed modules against this shop version. Nothing of a module is
 * loaded, so a module that would crash the shop can still be checked.
 */
class CheckModuleCompatibilityCommand extends Command
{
    public function __construct(
        private ProjectConfigurationDaoInterface $projectConfigurationDao,
        private ModulePathResolverInterface $modulePathResolver,
        private ModuleCompatibilityChecker $checker
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('oe:module:check-compat')
            ->setDescription(
                'Checks installed modules for code that breaks or is deprecated in this shop version, '
                . 'without loading the modules.'
            )
            ->setHelp(
                'Reports overrides PHP rejects against the current shop and library classes, references to '
                . 'removed classes, deprecated service definitions and Smarty access via the template engine. '
                . 'Module code is only parsed, never loaded. Shop and library classes are loaded to compare '
                . 'signatures: an installed library that is itself incompatible with this PHP version stops the '
                . 'command with a fatal error that names the library.'
            )
            ->addArgument('module-id', InputArgument::OPTIONAL, 'Module to check. Default: every installed module.')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: table or json.', 'table')
            ->addOption('strict', null, InputOption::VALUE_NONE, 'Exit with 1 on warnings too.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $moduleId = $input->getArgument('module-id');
        $format = $input->getOption('format');
        if (!in_array($format, ['table', 'json'], true)) {
            $output->writeln(sprintf("<error>Unknown format '%s'. Use table or json.</error>", $format));

            return 1;
        }

        $modules = $this->installedModules();
        if ($moduleId !== null && !isset($modules[$moduleId])) {
            $output->writeln(sprintf("<error>Module '%s' is not installed.</error>", $moduleId));

            return 1;
        }

        $results = $this->checker->check($modules, $moduleId);
        $all = array_merge(...array_values($results));
        $errors = count(array_filter($all, static fn (Finding $finding): bool => $finding->isError()));
        $warnings = count($all) - $errors;

        if ($format === 'json') {
            $this->writeJson($output, $modules, $results, $errors, $warnings);
        } else {
            $this->writeTables($output, $results, $errors, $warnings);
        }

        return $errors > 0 || ($warnings > 0 && $input->getOption('strict')) ? 1 : 0;
    }

    /**
     * Every module of every shop configuration; a module installed in several shops is checked once.
     *
     * @return array<string, array{path: string, classExtensions: array<string, string>}>
     */
    private function installedModules(): array
    {
        $modules = [];
        foreach ($this->projectConfigurationDao->getConfiguration()->getShopConfigurations() as $shopId => $shop) {
            foreach ($shop->getModuleConfigurations() as $configuration) {
                $id = $configuration->getId();
                if (isset($modules[$id])) {
                    continue;
                }
                $classExtensions = [];
                foreach ($configuration->getClassExtensions() as $extension) {
                    $classExtensions[$extension->getShopClassName()] = $extension->getModuleExtensionClassName();
                }
                $modules[$id] = [
                    'path' => $this->modulePathResolver->getFullModulePathFromConfiguration($id, (int)$shopId),
                    'classExtensions' => $classExtensions,
                ];
            }
        }
        ksort($modules);

        return $modules;
    }

    /**
     * @param array<string, Finding[]> $results
     */
    private function writeTables(OutputInterface $output, array $results, int $errors, int $warnings): void
    {
        foreach ($results as $id => $findings) {
            $output->writeln(sprintf('<info>%s</info>: %s', $id, $findings === [] ? 'no problems found' : count($findings) . ' finding(s)'));
            if ($findings === []) {
                continue;
            }
            $table = new Table($output);
            $table->setHeaders(['Severity', 'Location', 'Problem', 'Fix']);
            foreach ($findings as $finding) {
                $table->addRow([
                    $finding->isError() ? '<error>error</error>' : '<comment>warning</comment>',
                    $finding->line > 0 ? $finding->file . ':' . $finding->line : $finding->file,
                    wordwrap($finding->message, 70, "\n", true),
                    wordwrap($finding->hint, 50, "\n", true),
                ]);
            }
            $table->render();
        }

        $output->writeln(sprintf(
            '%d module(s) checked: %d error(s), %d warning(s).',
            count($results),
            $errors,
            $warnings
        ));
    }

    /**
     * @param array<string, array{path: string, classExtensions: array<string, string>}> $modules
     * @param array<string, Finding[]> $results
     */
    private function writeJson(OutputInterface $output, array $modules, array $results, int $errors, int $warnings): void
    {
        $json = ['modules' => [], 'summary' => ['modules' => count($results), 'errors' => $errors, 'warnings' => $warnings]];
        foreach ($results as $id => $findings) {
            $json['modules'][] = [
                'id' => $id,
                'path' => $modules[$id]['path'],
                'findings' => array_map(static fn (Finding $finding): array => $finding->toArray(), $findings),
            ];
        }
        $output->writeln(json_encode(
            $json,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        ));
    }
}
