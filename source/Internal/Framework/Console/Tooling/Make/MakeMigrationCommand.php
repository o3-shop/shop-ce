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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Module migrations live in <module>/migration/ (migrations.yml + data/Version*.php); the shop's migration
 * run picks them up for every configured module.
 */
final class MakeMigrationCommand extends Command
{
    public function __construct(private readonly ProjectPaths $paths)
    {
        parent::__construct('make:migration');
    }

    protected function configure(): void
    {
        $this->setDescription('Creates a Doctrine migration in a module (and its migration/migrations.yml if missing).')
            ->addArgument('module', InputArgument::REQUIRED, 'Module id or package name, e.g. acme_hello or acme/hello');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            [$dir, $id] = ($locator = new ModuleLocator($this->paths))->find((string) $input->getArgument('module'));
        } catch (\RuntimeException $e) {
            $output->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
            return self::FAILURE;
        }

        $config = "$dir/migration/migrations.yml";
        $directory = 'data';
        if (is_file($config)) {
            try {
                $yaml = Yaml::parseFile($config);
            } catch (ParseException $e) {
                $output->writeln('<error>' . OutputFormatter::escape("$config is not valid YAML: {$e->getMessage()}") . '</error>');
                return self::FAILURE;
            }
            $namespace = is_array($yaml) && is_string($yaml['migrations_namespace'] ?? null) ? trim($yaml['migrations_namespace'], '\\') : '';
            $directory = is_array($yaml) && is_string($yaml['migrations_directory'] ?? null) ? $yaml['migrations_directory'] : 'data';
            if ($namespace === '' || !preg_match('{^(?!/)(?!.*\.\.)[\w./-]+\z}', $directory)) {
                $output->writeln('<error>' . OutputFormatter::escape($config) . ' needs a migrations_namespace and a migrations_directory inside the module.</error>');
                return self::FAILURE;
            }
        } else {
            $composer = is_file("$dir/composer.json") ? json_decode((string) file_get_contents("$dir/composer.json"), true) : null;
            $psr4 = array_keys($composer['autoload']['psr-4'] ?? []);
            $slug = preg_replace('/\W+/', '_', $id);
            $namespace = ($psr4 !== [] ? trim((string) $psr4[0], '\\') : str_replace(' ', '', ucwords(str_replace('_', ' ', $slug)))) . '\\Migrations';
            if (!preg_match('/^[A-Za-z_]\w*(\\\\[A-Za-z_]\w*)*\z/', $namespace)) {
                $output->writeln('<error>' . OutputFormatter::escape("Cannot derive a valid PHP namespace from module id '$id'.") . ' Add a PSR-4 autoload entry to the module composer.json first.</error>');
                return self::FAILURE;
            }
            if (!is_dir(dirname($config)) && !@mkdir(dirname($config), 0775, true) && !is_dir(dirname($config))) {
                $output->writeln('<error>' . OutputFormatter::escape('Could not create the directory ' . dirname($config) . '.') . '</error>');
                return self::FAILURE;
            }
            if (@file_put_contents(
                $config,
                "name: $id migrations\nmigrations_namespace: " . $namespace . "\ntable_name: {$slug}_migrations\nmigrations_directory: data\n"
            ) === false) {
                $output->writeln('<error>' . OutputFormatter::escape("Could not write $config.") . '</error>');
                return self::FAILURE;
            }
            $output->writeln("<info>Created $config</info>");
        }

        $version = 'Version' . gmdate('YmdHis');
        $file = "$dir/migration/$directory/$version.php";
        if (file_exists($file)) {
            $output->writeln('<error>' . OutputFormatter::escape("'$file'") . ' already exists. Wait a second and run it again.</error>');
            return self::FAILURE;
        }
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0775, true) && !is_dir(dirname($file))) {
            $output->writeln('<error>' . OutputFormatter::escape('Could not create the directory ' . dirname($file) . '.') . '</error>');
            return self::FAILURE;
        }
        $written = @file_put_contents($file, <<<PHP
<?php

declare(strict_types=1);

namespace $namespace;

use Doctrine\\DBAL\\Schema\\Schema;
use Doctrine\\Migrations\\AbstractMigration;

final class $version extends AbstractMigration
{
    public function up(Schema \$schema): void
    {
        // \$this->addSql('...');
    }

    public function down(Schema \$schema): void
    {
    }
}

PHP);
        if ($written === false) {
            $output->writeln('<error>' . OutputFormatter::escape("Could not write $file.") . '</error>');
            return self::FAILURE;
        }
        $output->writeln("<info>Created $file</info>");
        $output->writeln('Fill in up(). ' . $locator->nextSteps($dir, $id, true));

        return self::SUCCESS;
    }
}
