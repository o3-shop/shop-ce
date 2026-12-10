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

namespace OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class MakeModuleCommand extends Command
{
    public function __construct(private readonly PackageScaffolder $scaffolder)
    {
        parent::__construct('make:module');
    }

    protected function configure(): void
    {
        $this->setDescription('Creates a module package in packages/<vendor>/<name>/.')
            ->addArgument('name', InputArgument::REQUIRED, 'Package name, e.g. acme/hello')
            ->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'PHP namespace (default: Vendor\\Name)')
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'Module title (default: from the name)')
            ->addOption('no-require', null, InputOption::VALUE_NONE, 'Do not run composer require');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $package = (string) $input->getArgument('name');
        PackageScaffolder::assertPackageName($package);
        [$vendor, $name] = explode('/', $package);
        $namespace = trim((string) ($input->getOption('namespace') ?? self::studly($vendor) . '\\' . self::studly($name)), '\\');
        if (!preg_match('/^[A-Za-z_]\w*(\\\\[A-Za-z_]\w*)*$/', $namespace)) {
            $output->writeln("<error>'$namespace' is not a valid PHP namespace.</error>");
            return self::FAILURE;
        }
        $title = (string) ($input->getOption('title') ?? ucwords(str_replace(['-', '_', '.'], ' ', $name)));
        $id = preg_replace('/[^a-z0-9]+/', '_', "{$vendor}_{$name}");

        $files = [
            'composer.json' => json_encode([
                'name' => $package,
                'description' => $title,
                'type' => 'oxideshop-module',
                'autoload' => ['psr-4' => [$namespace . '\\' => 'src/']],
                'extra' => ['oxideshop' => ['target-directory' => $package]],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
            'metadata.php' => "<?php\n\n\$sMetadataVersion = '2.1';\n\n\$aModule = [\n"
                . "    'id'          => " . var_export($id, true) . ",\n"
                . "    'title'       => " . var_export($title, true) . ",\n"
                . "    'description' => '',\n"
                . "    'version'     => '1.0.0',\n"
                . "    'author'      => " . var_export($vendor, true) . ",\n"
                . "    'extend'      => [],\n"
                . "    'controllers' => [],\n"
                . "    'templates'   => [],\n"
                . "    'blocks'      => [],\n"
                . "    'settings'    => [],\n"
                . "    'events'      => [],\n"
                . "];\n",
            'services.yaml' => "services:\n  _defaults:\n    autowire: true\n    public: false\n",
            'src/.gitkeep' => '',
            'README.md' => "# $title\n\nActivate: `{$this->scaffolder->consoleCommand()} module:activate $id`\n",
        ];
        foreach (['de' => 'Deutsch', 'en' => 'English'] as $lang => $langName) {
            $langFile = "<?php\n\n\$sLangName = '$langName';\n\n\$aLang = [\n    'charset' => 'UTF-8',\n];\n";
            $files["Application/translations/$lang/{$id}_lang.php"] = $langFile;
            $files["Application/views/admin/$lang/{$id}_admin_lang.php"] = $langFile;
        }

        $require = !$input->getOption('no-require');
        $code = $this->scaffolder->create($package, $files, $require, $output);
        if ($code === 0) {
            $output->writeln('Next: ' . $this->scaffolder->requireStep($package, $require)
                . "<info>{$this->scaffolder->consoleCommand()} module:activate $id</info>");
        }

        return $code;
    }

    private static function studly(string $value): string
    {
        return str_replace(' ', '', ucwords(str_replace(['-', '_', '.'], ' ', $value)));
    }
}
