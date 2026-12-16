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

/**
 * Block templates mirror the core template path under Application/views/blocks/ (o3-shop/o3-shop#229).
 */
final class MakeBlockCommand extends Command
{
    public function __construct(private readonly ProjectPaths $paths)
    {
        parent::__construct('make:block');
    }

    protected function configure(): void
    {
        $this->setDescription('Creates a template block in a module and registers it in metadata.php.')
            ->addArgument('module', InputArgument::REQUIRED, 'Module id or package name, e.g. acme_hello or acme/hello')
            ->addArgument('template', InputArgument::REQUIRED, 'Core template, e.g. page/details/inc/productmain.tpl')
            ->addArgument('block', InputArgument::REQUIRED, 'Block name, e.g. details_productmain_title');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $template = (string) $input->getArgument('template');
        $block = (string) $input->getArgument('block');
        if (!preg_match('{^(?!/)(?!.*\.\.)[\w./-]+\.tpl\z}', $template) || !preg_match('/^\w+\z/', $block)) {
            $output->writeln('<error>The template looks like "page/details/inc/productmain.tpl", the block like "details_productmain_title".</error>');
            return self::FAILURE;
        }
        try {
            [$dir, $id, $aModule] = ($locator = new ModuleLocator($this->paths))->find((string) $input->getArgument('module'));
        } catch (\RuntimeException $e) {
            $output->writeln('<error>' . OutputFormatter::escape($e->getMessage()) . '</error>');
            return self::FAILURE;
        }

        $subdir = dirname($template) === '.' ? '' : dirname($template) . '/';
        $relative = "/Application/views/blocks/$subdir$block.tpl";
        $entry = ['template' => $template, 'block' => $block, 'file' => $relative];
        $metadata = "$dir/metadata.php";
        if (is_file($dir . $relative)) {
            $output->writeln('<error>' . OutputFormatter::escape("'$dir$relative'") . ' already exists. Nothing was written.</error>');
            return self::FAILURE;
        }
        foreach (is_array($aModule['blocks'] ?? null) ? $aModule['blocks'] : [] as $registered) {
            if (is_array($registered) && ($registered['template'] ?? null) === $template && ($registered['block'] ?? null) === $block) {
                $output->writeln('<error>' . OutputFormatter::escape("Block '$block' of '$template' is already registered in $metadata.") . ' Nothing was written.</error>');
                return self::FAILURE;
            }
        }

        $edited = MetadataBlocks::add((string) file_get_contents($metadata), $entry, dirname($metadata));
        if (!is_dir(dirname($dir . $relative)) && !@mkdir(dirname($dir . $relative), 0775, true) && !is_dir(dirname($dir . $relative))) {
            $output->writeln('<error>' . OutputFormatter::escape('Could not create the directory ' . dirname($dir . $relative) . '.') . ' Nothing was written.</error>');
            return self::FAILURE;
        }
        if (@file_put_contents($dir . $relative, "[{\$smarty.block.parent}]\n") === false) {
            $output->writeln('<error>' . OutputFormatter::escape("Could not write $dir$relative.") . '</error>');
            return self::FAILURE;
        }
        $output->writeln("<info>Created $dir$relative</info>");

        if ($edited === null) {
            $output->writeln('<error>Could not edit ' . OutputFormatter::escape($metadata) . " safely. Add this to its 'blocks' array by hand:</error>");
            $output->writeln(OutputFormatter::escape(MetadataBlocks::entry($entry, '')));
            $output->writeln($locator->nextSteps($dir, $id, false));
            return self::FAILURE;
        }
        if (@file_put_contents($metadata, $edited) === false) {
            $output->writeln('<error>' . OutputFormatter::escape("Could not write $metadata.") . " The block file was created; add this to its 'blocks' array by hand:</error>");
            $output->writeln(OutputFormatter::escape(MetadataBlocks::entry($entry, '')));
            return self::FAILURE;
        }
        $output->writeln("<info>Registered the block in $metadata</info>");
        $output->writeln($locator->nextSteps($dir, $id, false));

        return self::SUCCESS;
    }
}
