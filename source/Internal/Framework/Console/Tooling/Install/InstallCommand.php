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

namespace OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Install;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\CheckResult;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\EnvFileCheck;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\EnvValues;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProcessRunner;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;
use OxidEsales\EshopCommunity\Setup\Database;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The setup wizard's database steps (Setup\Controller::dbCreate()) without a web session.
 */
final class InstallCommand extends Command
{
    /** same minimum as the wizard, Setup\Controller::dirsWrite() */
    private const MIN_PASSWORD_LENGTH = 6;

    /** @var \Closure(array<string, string>): \PDO */
    private readonly \Closure $connect;

    /** @param (\Closure(array<string, string>): \PDO)|null $connect connects to the server, not to a database */
    public function __construct(
        private readonly ProjectPaths $paths,
        private readonly ProcessRunner $runner,
        ?\Closure $connect = null
    ) {
        parent::__construct('shop:install');
        $this->connect = $connect ?? static fn (array $env): \PDO => new \PDO(
            // charset=utf8 is the wizard's "SET NAMES utf8"
            sprintf('mysql:host=%s;port=%s;charset=utf8', $env['O3SHOP_CONF_DBHOST'], $env['O3SHOP_CONF_DBPORT']),
            $env['O3SHOP_CONF_DBUSER'],
            $env['O3SHOP_CONF_DBPWD'] ?? '',
            [\PDO::ATTR_TIMEOUT => 3, \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
    }

    protected function configure(): void
    {
        $this->setDescription('Installs the shop into the database from .env: schema, data, settings, admin user.')
            ->addOption('admin-email', null, InputOption::VALUE_REQUIRED, 'Login of the admin user')
            ->addOption('admin-password', null, InputOption::VALUE_REQUIRED, 'Password of the admin user; asked for if omitted')
            ->addOption('demodata', null, InputOption::VALUE_NONE, 'Install the demo data instead of the initial data')
            ->addOption('lang', null, InputOption::VALUE_REQUIRED, 'Default shop language code', 'de')
            ->addOption('country', null, InputOption::VALUE_REQUIRED, 'ISO alpha-2 code of the delivery country', 'DE');
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        if ($input->getOption('admin-password') === null) {
            $input->setOption('admin-password', (new SymfonyStyle($input, $output))->askHidden('Admin password'));
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = (string) $input->getOption('admin-email');
        $password = (string) $input->getOption('admin-password');
        $lang = strtolower((string) $input->getOption('lang'));
        $country = strtoupper((string) $input->getOption('country'));
        $demodataSql = $this->paths->root() . '/vendor/o3-shop/shop-demodata-ce/src/demodata.sql';

        $error = match (true) {
            filter_var($email, FILTER_VALIDATE_EMAIL) === false => "--admin-email '$email' is not a valid email address.",
            strlen($password) < self::MIN_PASSWORD_LENGTH => '--admin-password must have at least ' . self::MIN_PASSWORD_LENGTH . ' characters.',
            preg_match('/^[a-z]{2}$/', $lang) !== 1 => "--lang '$lang' is not a 2-letter language code.",
            preg_match('/^[A-Z]{2}$/', $country) !== 1 => "--country '$country' is not an ISO alpha-2 country code.",
            $input->getOption('demodata') && !is_file($demodataSql) => "--demodata needs the package o3-shop/shop-demodata-ce, but '$demodataSql' is missing.",
            default => null,
        };
        if ($error !== null) {
            $output->writeln('<error>✖ ' . OutputFormatter::escape($error) . ' Nothing was changed.</error>');
            return self::FAILURE;
        }

        $envCheck = (new EnvFileCheck($this->paths))->run();
        if ($envCheck->status === CheckResult::FAIL) {
            $output->writeln('<error>✖ .env: ' . OutputFormatter::escape($envCheck->message) . '</error>');
            $output->writeln(sprintf('Run "%s shop:doctor" for details. Nothing was changed.', $this->paths->consoleCommand()));
            return self::FAILURE;
        }
        /** @var array<string, string> $env not null: the check above read it */
        $env = EnvValues::read($this->paths->envFile());
        $name = $env['O3SHOP_CONF_DBNAME'];

        try {
            $pdo = ($this->connect)($env);
        } catch (\PDOException $e) {
            $output->writeln('<error>✖ Cannot connect to the database server: ' . OutputFormatter::escape($e->getMessage()) . '</error>');
            return self::FAILURE;
        }

        $root = $this->paths->root();
        $sqlDir = $this->paths->sourcePath() . '/Setup/Sql';
        $run = fn (array $command): \Closure => fn (): bool => $this->runner->run($command, $root, $output) === 0;
        $import = fn (string $file): \Closure => fn (): bool => $this->import($pdo, $file);
        $migrations = $run([PHP_BINARY, $root . '/vendor/bin/oe-eshop-db_migrate', 'migrations:migrate']);
        $console = $this->paths->shopPackagePath() . '/bin/oe-console';

        // order as in Setup\Controller::dbCreate() and installShopData()
        $steps = [
            "database '$name'" => fn (): bool => $this->prepareDatabase($pdo, $name),
            'database schema' => $import($sqlDir . '/database_schema.sql'),
        ];
        $steps += $input->getOption('demodata') ? [
            'migrations' => $migrations,
            'demo data' => $import($demodataSql),
            'demo data assets' => $run([PHP_BINARY, $root . '/vendor/bin/oe-eshop-demodata_install']),
        ] : [
            'initial data' => $import($sqlDir . '/initial_data.sql'),
            'migrations' => $migrations,
        ];
        $steps += [
            'shop settings' => fn (): bool => $this->saveShopSettings($pdo, $lang, $country),
            'admin user' => fn (): bool => $this->writeAdmin($pdo, $email, $password),
            'views' => $run([PHP_BINARY, $root . '/vendor/bin/oe-eshop-db_views_generate']),
            'theme activation' => $run([PHP_BINARY, $console, 'theme:activate']),
            'cache clear' => $run([PHP_BINARY, $console, 'cache:clear']),
        ];

        foreach ($steps as $label => $step) {
            $output->writeln("<comment>$label</comment>");
            try {
                $ok = $step();
            } catch (\PDOException | \RuntimeException $e) {
                $output->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
                $ok = false;
            }
            if (!$ok && $label === 'theme activation') {
                // the wizard only logs this too; the theme can be activated in the admin later
                $output->writeln('<comment>! theme activation failed. Activate a theme in the admin.</comment>');
                continue;
            }
            if (!$ok) {
                $output->writeln("<error>✖ $label failed. Later steps were not run.</error>");
                if ($label !== array_key_first($steps)) {
                    $output->writeln("<comment>Database '$name' is only partly installed. Drop it, fix the error,"
                        . ' then run shop:install again.</comment>');
                }
                return self::FAILURE;
            }
            $output->writeln("<info>✔ $label</info>");
        }

        $shopUrl = rtrim($env['O3SHOP_CONF_SHOPURL'], '/');
        $output->writeln(['', "Shop:  $shopUrl/", "Admin: $shopUrl/admin/", "Login: $email"]);

        return self::SUCCESS;
    }

    /** Creates the database if missing; refuses one that already holds a shop. Never drops anything. */
    private function prepareDatabase(\PDO $pdo, string $name): bool
    {
        $quoted = '`' . str_replace('`', '``', $name) . '`';
        if ($this->fetch($pdo, 'SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$name]) === false) {
            // charset and collation as in Setup\Database::createDb()
            $pdo->exec("CREATE DATABASE $quoted CHARACTER SET utf8 COLLATE utf8_general_ci");
        } elseif ($this->fetch($pdo, "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'oxshops'", [$name]) !== false) {
            throw new \RuntimeException("The shop is already installed in database '$name'. Nothing was changed.");
        }
        $pdo->exec("USE $quoted");

        return true;
    }

    /** As Setup\Database::queryFile(). */
    private function import(\PDO $pdo, string $file): bool
    {
        $sql = is_readable($file) ? file_get_contents($file) : false;
        if ($sql === false) {
            throw new \RuntimeException("Cannot read '$file'.");
        }
        $pdo->exec("SET @@session.sql_mode = ''");
        foreach ((new Database())->parseQuery($sql) as $statement) {
            $pdo->exec($statement);
        }

        return true;
    }

    /** As Setup\Database::saveShopSettings() plus the oxversion update of Setup\Controller::dbCreate(). */
    private function saveShopSettings(\PDO $pdo, string $lang, string $country): bool
    {
        $countryId = $this->fetch($pdo, 'SELECT OXID FROM oxcountry WHERE OXISOALPHA2 = ?', [$country]);
        if ($countryId === false) {
            throw new \RuntimeException("Unknown country '$country': no row in oxcountry has OXISOALPHA2 '$country'.");
        }
        $stored = $this->fetch($pdo, "SELECT OXVARVALUE FROM oxconfig WHERE OXVARNAME = 'aLanguageParams'");
        $languageParams = is_string($stored) ? unserialize($stored, ['allowed_classes' => false]) : false;
        if (!is_array($languageParams) || !isset($languageParams[$lang])) {
            $known = is_array($languageParams) ? implode(', ', array_keys($languageParams)) : 'none';
            throw new \RuntimeException("Language '$lang' is not set up in the shop data (known: $known).");
        }
        $languageParams[$lang]['active'] = '1';

        $pdo->exec("UPDATE oxcountry SET OXACTIVE = '0'");
        $pdo->prepare("UPDATE oxcountry SET OXACTIVE = '1' WHERE OXID = ?")->execute([$countryId]);
        $pdo->exec("DELETE FROM oxconfig WHERE OXVARNAME IN ('sDefaultLang', 'blSendShopDataToOxid', 'aLanguageParams')");
        $insert = $pdo->prepare('INSERT INTO oxconfig (OXID, OXSHOPID, OXVARNAME, OXVARTYPE, OXVARVALUE) VALUES (?, 1, ?, ?, ?)');
        $insert->execute([self::uid(), 'sDefaultLang', 'str', $lang]);
        $insert->execute([self::uid(), 'blSendShopDataToOxid', 'bool', '']);
        $insert->execute([self::uid(), 'aLanguageParams', 'aarr', serialize($languageParams)]);
        // deprecated column, the wizard sets this fixed value
        $pdo->exec("UPDATE oxshops SET OXVERSION = '6.0.0'");

        return true;
    }

    /**
     * As Setup\Database::writeAdminLoginData(), but with the hash User::isSamePassword() checks
     * (password_verify, empty salt) instead of the wizard's legacy sha512 + salt.
     */
    private function writeAdmin(\PDO $pdo, string $email, string $password): bool
    {
        $update = $pdo->prepare("UPDATE oxuser SET OXUSERNAME = ?, OXPASSWORD = ?, OXPASSSALT = '' WHERE OXUSERNAME = 'admin'");
        $update->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
        if ($update->rowCount() === 0) {
            throw new \RuntimeException("The data has no seed admin user (OXUSERNAME 'admin') in oxuser.");
        }
        $pdo->prepare("UPDATE oxnewssubscribed SET OXEMAIL = ? WHERE OXEMAIL = 'admin'")->execute([$email]);

        return true;
    }

    /** @param list<string> $params */
    private function fetch(\PDO $pdo, string $sql, array $params = []): mixed
    {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchColumn();
    }

    /** same shape as Setup\Utilities::generateUID() */
    private static function uid(): string
    {
        return bin2hex(random_bytes(16));
    }
}
