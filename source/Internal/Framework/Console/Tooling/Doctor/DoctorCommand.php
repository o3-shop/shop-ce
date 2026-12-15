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

namespace OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor;

use OxidEsales\EshopCommunity\Core\ShopVersion;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\EnvValues;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class DoctorCommand extends Command
{
    private const ICONS = [CheckResult::OK => '<info>✔</info>', CheckResult::WARN => '<comment>!</comment>', CheckResult::FAIL => '<error>✖</error>'];

    /** @param \Closure(): list<DoctorCheck> $checks built on run, so a broken .env never breaks `list` */
    public function __construct(private readonly \Closure $checks)
    {
        parent::__construct('shop:doctor');
    }

    public static function defaultChecks(ProjectPaths $paths): \Closure
    {
        return static function () use ($paths): array {
            $env = EnvValues::read($paths->envFile());

            return [
                new PhpCheck(),
                new EnvFileCheck($paths),
                new DatabaseCheck($env),
                new DirectoriesCheck($paths, $env['O3SHOP_CONF_COMPILEDIR'] ?? null),
                new LayoutCheck($paths),
                new AdvisoriesCheck($paths),
                new ReleaseCheck(ShopVersion::getVersion(), $env),
            ];
        };
    }

    protected function configure(): void
    {
        $this->setDescription('Checks PHP, .env, database, directories, layout, security advisories and new releases. Needs no running shop.')
            ->addOption('offline', null, InputOption::VALUE_NONE, 'Skip the checks that use the network')
            ->setHelp(
                "The release check sends the shop version and the shop URL (O3SHOP_CONF_SHOPURL) to updates.o3-shop.com, like the admin update check without the module list.\n"
                . 'The advisory check runs `composer audit`, which contacts Composer\'s package sources. Use --offline to skip both.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failed = false;
        $offline = (bool) $input->getOption('offline');
        foreach (($this->checks)() as $check) {
            $result = $offline && $check instanceof NetworkCheck ? CheckResult::warn('Skipped (--offline).') : $check->run();
            $failed = $failed || $result->status === CheckResult::FAIL;
            $output->writeln(sprintf('%s %s: %s', self::ICONS[$result->status], $check->name(), OutputFormatter::escape($result->message)));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
