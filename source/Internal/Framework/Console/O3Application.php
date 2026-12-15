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

namespace OxidEsales\EshopCommunity\Internal\Framework\Console;

use Composer\InstalledVersions;
use OxidEsales\EshopCommunity\Internal\Container\ContainerFactory;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Composer;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor\DoctorCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\IdeHelperCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Install\InstallCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\MaintenanceCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeBlockCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeLangCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeMigrationCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeModuleCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\MakeThemeCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\PackageScaffolder;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ModuleRequireCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\SymfonyProcessRunner;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\UpdateCommand;
use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContext;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\Console\CommandLoader\FactoryCommandLoader;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\ArgvInput;
use Webmozart\PathUtil\Path;

/**
 * `php o3`: tooling commands run without a shop; shop commands boot it on first use.
 */
final class O3Application extends Application
{
    /**
     * @param Command[] $lightCommands
     */
    public function __construct(private readonly ShopCommandLoader $shopCommands, array $lightCommands, private readonly string $console = 'php o3')
    {
        parent::__construct('O3-Shop', (string) InstalledVersions::getPrettyVersion('o3-shop/shop-ce'));
        $this->setCommandLoader($shopCommands);
        $this->addCommands($lightCommands);
    }

    public static function create(): self
    {
        $boot = static function (): CommandLoaderInterface {
            $shopId = (int) (new ArgvInput())->getParameterOption('--shop-id', 0);
            if ($shopId !== 0) {
                $_POST['shp'] = $shopId;
            }
            require_once Path::join((new BasicContext())->getSourcePath(), 'bootstrap.php');

            /** @var \Symfony\Component\DependencyInjection\ContainerInterface $container */
            $container = ContainerFactory::getInstance()->getContainer();
            $loader = $container->get('console.command_loader');

            // Commands tagged without a name (legacy modules calling setName() in configure()) are not in the loader.
            $unnamed = [];
            $ids = $container->hasParameter('console.command.ids') ? $container->getParameter('console.command.ids') : [];
            foreach ($ids as $id) {
                try {
                    $command = $container->get($id);
                    $unnamed[(string) $command->getName()] = static fn (): Command => $command;
                } catch (\Throwable) {
                    // no name to show, so nothing to mark unavailable
                }
            }

            return $unnamed === [] ? $loader : new ChainCommandLoader($loader, new FactoryCommandLoader($unnamed));
        };

        $paths = ProjectPaths::detect();
        $runner = new SymfonyProcessRunner();
        $composer = fn () => Composer::command($paths->root());
        $scaffolder = new PackageScaffolder($paths, $runner, $composer);

        $console = $paths->consoleCommand();

        return new self(new ShopCommandLoader($boot, $console), [
            new MakeModuleCommand($scaffolder),
            new MakeThemeCommand($paths, $scaffolder),
            new MakeLangCommand($paths, $scaffolder),
            new MakeBlockCommand($paths),
            new MakeMigrationCommand($paths),
            new DoctorCommand(DoctorCommand::defaultChecks($paths)),
            new MaintenanceCommand($paths),
            new IdeHelperCommand($paths, $runner),
            new UpdateCommand($paths, $runner, $composer),
            new InstallCommand($paths, $runner),
            new ModuleRequireCommand($paths, $runner, $composer),
        ], $console);
    }

    public function getHelp(): string
    {
        $error = $this->shopCommands->bootError();

        return $error === null
            ? parent::getHelp()
            : parent::getHelp() . "\n\n<comment>" . OutputFormatter::escape($this->unavailableMessage($error)) . '</comment>';
    }

    public function find(string $name): Command
    {
        try {
            return parent::find($name);
        } catch (CommandNotFoundException $e) {
            $error = $this->shopCommands->bootError();
            if ($error === null) {
                throw $e;
            }
            throw new CommandNotFoundException($this->unavailableMessage($error), [], 1, $e);
        }
    }

    private function unavailableMessage(\Throwable $error): string
    {
        return sprintf('⚠ Shop commands unavailable: %s. Run "%s shop:doctor".', rtrim($error->getMessage(), '.'), $this->console);
    }
}
