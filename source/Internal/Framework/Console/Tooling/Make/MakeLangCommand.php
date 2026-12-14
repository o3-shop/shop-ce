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

/**
 * A language pack is a module: active modules' Application/translations/<lang>/*_lang.php and
 * Application/views/admin/<lang>/*_lang.php load after the shop's and the theme's.
 */
final class MakeLangCommand extends Command
{
    public function __construct(private readonly ProjectPaths $paths, private readonly PackageScaffolder $scaffolder)
    {
        parent::__construct('make:lang');
    }

    protected function configure(): void
    {
        $this->setDescription('Creates a language pack module from an existing language.')
            ->addArgument('code', InputArgument::REQUIRED, 'Language code, e.g. fr')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'Language to copy', 'en')
            ->addOption('theme', null, InputOption::VALUE_REQUIRED, 'Also copy this theme\'s translations')
            ->addOption('no-require', null, InputOption::VALUE_NONE, 'Do not run composer require');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $code = strtolower((string) $input->getArgument('code'));
        $from = strtolower((string) $input->getOption('from'));
        if (!preg_match('/^[a-z]{2,3}(_[a-z]{2})?$/i', $code) || !preg_match('/^[a-z]{2,3}(_[a-z]{2})?$/i', $from)) {
            $output->writeln('<error>Language codes look like "fr" or "pt_br".</error>');
            return self::FAILURE;
        }
        $app = $this->paths->sourcePath() . '/Application';
        $copies = [
            "$app/translations/$from/lang.php" => "Application/translations/$code/shop_lang.php",
            "$app/translations/$from/translit_lang.php" => "Application/translations/$code/translit_lang.php",
            "$app/views/admin/$from/lang.php" => "Application/views/admin/$code/admin_lang.php",
            "$app/views/admin/$from/help_lang.php" => "Application/views/admin/$code/help_lang.php",
        ];
        $theme = $input->getOption('theme');
        if ($theme !== null) {
            $themeLang = $this->paths->themesPath() . "/$theme/$from/lang.php";
            if (!preg_match('/^[A-Za-z0-9_-]+$/', (string) $theme) || !is_file($themeLang)) {
                $output->writeln("<error>Theme '$theme' has no '$from' translations ($themeLang).</error>");
                return self::FAILURE;
            }
            $copies[$themeLang] = "Application/translations/$code/theme_{$theme}_lang.php";
        }
        if (!is_file("$app/translations/$from/lang.php")) {
            $output->writeln("<error>Language '$from' not found in $app/translations.</error>");
            return self::FAILURE;
        }

        $id = 'lang_' . strtolower($code);
        $files = [
            'composer.json' => json_encode([
                'name' => "local/lang-$code",
                'description' => "Language pack '$code'",
                'type' => 'oxideshop-module',
                'extra' => ['oxideshop' => ['target-directory' => "local/lang-$code"]],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
            'metadata.php' => "<?php\n\n\$sMetadataVersion = '2.1';\n\n\$aModule = [\n"
                . "    'id'          => '$id',\n"
                . "    'title'       => 'Language pack $code',\n"
                . "    'description' => 'Translations for the shop language \"$code\".',\n"
                . "    'version'     => '1.0.0',\n"
                . "    'author'      => 'local',\n"
                . "];\n",
            'README.md' => "# Language pack $code\n\nCopied from '$from'. Translate the files in Application/, then"
                . " activate with `{$this->scaffolder->consoleCommand()} module:activate $id` and add '$code' in Admin → Master Settings → Languages.\n",
        ];
        foreach ($copies as $source => $target) {
            if (is_file($source)) {
                $files[$target] = (string) preg_replace(
                    '/^\$sLangName\s*=.*$/m',
                    "\$sLangName = '$code';",
                    (string) file_get_contents($source),
                    1
                );
            }
        }

        $require = !$input->getOption('no-require');
        $result = $this->scaffolder->create("local/lang-$code", $files, $require, $output);
        if ($result === 0) {
            $step = $this->scaffolder->requireStep("local/lang-$code", $require);
            $output->writeln("Next: translate the files, {$step}run <info>{$this->scaffolder->consoleCommand()} module:activate $id</info>, then add '$code' in Admin → Master Settings → Languages.");
        }

        return $result;
    }
}
