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

use Composer\Json\JsonManipulator;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProcessRunner;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Writes a new package to packages/<vendor>/<name>/ and requires it from the root composer.json.
 */
final class PackageScaffolder
{
    private const PACKAGES_REPOSITORY = 'packages/*/*';

    /** @param \Closure(): list<string> $composer the composer argv prefix, resolved only when requiring */
    public function __construct(
        private readonly ProjectPaths $paths,
        private readonly ProcessRunner $runner,
        private readonly \Closure $composer
    ) {
    }

    public function consoleCommand(): string
    {
        return $this->paths->consoleCommand();
    }

    /** Start of a "Next:" line: with --no-require the package still has to be required. */
    public function requireStep(string $package, bool $require): string
    {
        return $require ? '' : "run <info>composer require $package:@dev</info>, then ";
    }

    public static function assertPackageName(string $name): void
    {
        // Composer's own name rule
        if (!preg_match('{^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$}', $name)) {
            throw new \InvalidArgumentException("'$name' is not a valid package name (vendor/name, lowercase).");
        }
    }

    /**
     * @param array<string, string> $files path relative to the package => content
     */
    public function create(string $package, array $files, bool $require, OutputInterface $output): int
    {
        self::assertPackageName($package);
        $dir = $this->paths->packagesPath() . '/' . $package;
        if (file_exists($dir)) {
            throw new \RuntimeException("'$dir' already exists. Nothing was written.");
        }
        foreach ($files as $relative => $content) {
            $file = $dir . '/' . $relative;
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0775, true);
            }
            file_put_contents($file, $content);
        }
        $this->addPathRepository();
        $output->writeln("<info>Created $dir</info>");

        if (!$this->paths->isPublicLayout()) {
            $output->writeln(
                '<comment>Legacy source/ layout: Composer copies the package into source/, so changes need '
                . "\"composer update $package\". vendor/o3-shop/shop-ce/bin/convert-to-public-layout.php "
                . 'switches to the public layout, where changes apply at once.</comment>'
            );
        }

        return $require
            ? $this->runner->run([...($this->composer)(), 'require', "$package:@dev"], $this->paths->root(), $output)
            : 0;
    }

    private function addPathRepository(): void
    {
        $file = $this->paths->root() . '/composer.json';
        $root = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $repositories = $root['repositories'] ?? [];
        foreach ($repositories as $repository) {
            if (is_array($repository) && ($repository['url'] ?? '') === self::PACKAGES_REPOSITORY) {
                return;
            }
        }
        // JsonManipulator edits the text in place: formatting and empty objects ("require-dev": {}) survive.
        // Prepended, because Composer prefers earlier repositories (same rule as convert-to-public-layout.php).
        $manipulator = new JsonManipulator((string) file_get_contents($file));
        if (!$manipulator->addRepository('', ['type' => 'path', 'url' => self::PACKAGES_REPOSITORY], false)) {
            throw new \RuntimeException("Could not add the packages repository to '$file'. Add {\"type\": \"path\", \"url\": \"" . self::PACKAGES_REPOSITORY . '"} to its repositories by hand.');
        }
        file_put_contents($file, $manipulator->getContents());
    }
}
