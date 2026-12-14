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
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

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
            [$dir, $id] = (new ModuleLocator($this->paths))->find((string) $input->getArgument('module'));
        } catch (\RuntimeException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        $config = "$dir/migration/migrations.yml";
        if (is_file($config)) {
            preg_match('/^migrations_namespace:\s*[\'"]?([^\'"\s]+)/m', (string) file_get_contents($config), $m);
            $namespace = trim($m[1] ?? '', '\\');
            if ($namespace === '') {
                $output->writeln("<error>$config has no migrations_namespace.</error>");
                return self::FAILURE;
            }
        } else {
            $composer = is_file("$dir/composer.json") ? json_decode((string) file_get_contents("$dir/composer.json"), true) : null;
            $psr4 = array_keys($composer['autoload']['psr-4'] ?? []);
            $namespace = ($psr4 !== [] ? trim((string) $psr4[0], '\\') : str_replace(' ', '', ucwords(str_replace('_', ' ', $id)))) . '\\Migrations';
            @mkdir("$dir/migration/data", 0775, true);
            file_put_contents(
                $config,
                "name: $id migrations\nmigrations_namespace: " . $namespace . "\ntable_name: {$id}_migrations\nmigrations_directory: data\n"
            );
            $output->writeln("<info>Created $config</info>");
        }

        $version = 'Version' . gmdate('YmdHis');
        $file = "$dir/migration/data/$version.php";
        if (file_exists($file)) {
            $output->writeln("<error>'$file' already exists. Wait a second and run it again.</error>");
            return self::FAILURE;
        }
        is_dir(dirname($file)) || mkdir(dirname($file), 0775, true);
        file_put_contents($file, <<<PHP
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
        $output->writeln("<info>Created $file</info>");
        $output->writeln('Next: fill in up(), then run <info>vendor/bin/oe-eshop-db_migrate migrations:migrate</info> (the module must be installed).');

        return self::SUCCESS;
    }
}
