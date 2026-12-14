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
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class MakeThemeCommand extends Command
{
    public function __construct(private readonly ProjectPaths $paths, private readonly PackageScaffolder $scaffolder)
    {
        parent::__construct('make:theme');
    }

    protected function configure(): void
    {
        $this->setDescription('Creates a child theme package in packages/<vendor>/<name>/.')
            ->addArgument('name', InputArgument::REQUIRED, 'Package name, e.g. acme/mytheme; the theme id is the name part')
            ->addOption('parent', null, InputOption::VALUE_REQUIRED, 'Parent theme id', 'o3-theme')
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'Theme title (default: from the name)')
            ->addOption('no-require', null, InputOption::VALUE_NONE, 'Do not run composer require');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $package = (string) $input->getArgument('name');
        PackageScaffolder::assertPackageName($package);
        [$vendor, $id] = explode('/', $package);
        $parentId = (string) $input->getOption('parent');
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $parentId)) {
            $output->writeln("<error>Parent theme id '$parentId' may only contain letters, digits, '_' and '-'.</error>");
            return self::FAILURE;
        }
        $parentFile = $this->paths->themesPath() . "/$parentId/theme.php";
        if (!is_file($parentFile)) {
            $output->writeln("<error>Parent theme '$parentId' not found in {$this->paths->themesPath()}.</error>");
            return self::FAILURE;
        }
        /** @var array<string, mixed> $parent */
        $parent = (static function (string $file): array {
            /** @var array<string, mixed> $aTheme */
            $aTheme = [];
            include $file;
            return $aTheme;
        })($parentFile);
        $title = (string) ($input->getOption('title') ?? ucwords(str_replace(['-', '_', '.'], ' ', $id)));

        $theme = [
            'id' => $id,
            'title' => $title,
            'description' => '',
            'version' => '1.0.0',
            'author' => $vendor,
            'parentTheme' => $parentId,
            'parentVersions' => [(string) ($parent['version'] ?? '')],
        ];
        if (isset($parent['templateEngine'])) {
            $theme['templateEngine'] = $parent['templateEngine'];
        }

        $files = [
            'composer.json' => json_encode([
                'name' => $package,
                'description' => $title,
                'type' => 'oxideshop-theme',
                'extra' => ['oxideshop' => ['target-directory' => $id, 'assets-directory' => 'out']],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
            'theme.php' => "<?php\n\n\$aTheme = " . var_export($theme, true) . ";\n",
            'tpl/.gitkeep' => '',
            'out/.gitkeep' => '',
            'README.md' => "# $title\n\nChild theme of $parentId. Activate: `{$this->scaffolder->consoleCommand()} theme:activate $id`\n",
        ];
        foreach (['de' => 'Deutsch', 'en' => 'English'] as $lang => $langName) {
            $files["$lang/lang.php"] = "<?php\n\n\$sLangName = '$langName';\n\n\$aLang = [\n    'charset' => 'UTF-8',\n];\n";
        }

        $require = !$input->getOption('no-require');
        $code = $this->scaffolder->create($package, $files, $require, $output);
        if ($code === 0) {
            $output->writeln('Next: ' . $this->scaffolder->requireStep($package, $require)
                . "<info>{$this->scaffolder->consoleCommand()} theme:activate $id</info>");
        }

        return $code;
    }
}
