<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility;

use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Analyser\ModuleCompatibilityAnalyserInterface;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Parses modules and runs every compatibility analyser on them.
 */
class ModuleCompatibilityChecker
{
    /** Entries in the module root whose code never runs in the shop (dot files are skipped everywhere). */
    private const SKIPPED = ['tests', 'test', 'node_modules', 'rector.php', 'ecs.php'];

    /** The module's bundled dependencies: only read for the class names they declare. */
    private const VENDOR = 'vendor';

    private Parser $parser;

    /**
     * @param iterable<ModuleCompatibilityAnalyserInterface> $analysers
     */
    public function __construct(private iterable $analysers)
    {
        $this->parser = (new ParserFactory())->createForHostVersion();
    }

    /**
     * @param array<string, array{path: string, classExtensions: array<string, string>}> $modules
     *        module id => module directory and its metadata.php extensions (shop class => module class)
     * @param string|null $onlyModuleId analyse only this module; the others are still read so their
     *                                  classes are known and never autoloaded
     *
     * @return array<string, Finding[]> module id => findings
     */
    public function check(array $modules, ?string $onlyModuleId = null): array
    {
        $parsed = [];
        $moduleClasses = [];
        foreach ($modules as $id => $module) {
            $parsed[$id] = $this->parseDirectory($module['path']);
            $moduleClasses += $parsed[$id]['vendorClasses'];
            foreach ($parsed[$id]['files'] as $statements) {
                $moduleClasses += $this->declaredClasses($statements);
            }
        }

        $findings = [];
        foreach ($modules as $id => $module) {
            if ($onlyModuleId !== null && $id !== $onlyModuleId) {
                continue;
            }
            $source = new ModuleSource(
                (string)$id,
                $module['path'],
                $parsed[$id]['files'],
                $this->extendedShopClasses($module['classExtensions']),
                $moduleClasses
            );
            $findings[$id] = $parsed[$id]['errors'];
            foreach ($this->analysers as $analyser) {
                array_push($findings[$id], ...$analyser->analyse($source));
            }
            $findings[$id] = $this->withoutRepeatedClasses($findings[$id]);
        }

        return $findings;
    }

    /**
     * Drops a warning about a missing class when an error on the same line already names that class
     * (e.g. an override PHP cannot check because of it).
     *
     * @param Finding[] $findings
     *
     * @return Finding[]
     */
    private function withoutRepeatedClasses(array $findings): array
    {
        $errors = array_filter($findings, static fn (Finding $finding): bool => $finding->isError());

        return array_values(array_filter(
            $findings,
            static fn (Finding $warning): bool => $warning->className === null || array_filter(
                $errors,
                static fn (Finding $error): bool => $error->file === $warning->file && $error->line === $warning->line
                    && str_contains($error->message, "'" . $warning->className . "'")
            ) === []
        ));
    }

    /**
     * @param array<string, string> $classExtensions shop class => module class
     *
     * @return array<string, string> lower-case module class => shop class
     */
    private function extendedShopClasses(array $classExtensions): array
    {
        $extended = [];
        foreach ($classExtensions as $shopClass => $moduleClass) {
            // metadata 1.x extends with paths (oe/mymodule/models/myarticle); the class is the file name
            $moduleClass = str_contains($moduleClass, '/') ? basename($moduleClass) : $moduleClass;
            $extended[strtolower(ltrim($moduleClass, '\\'))] = $shopClass;
        }

        return $extended;
    }

    /**
     * @param Node[] $statements
     *
     * @return array<string, true> lower-case class-like names
     */
    private function declaredClasses(array $statements): array
    {
        $classes = [];
        foreach ((new NodeFinder())->findInstanceOf($statements, ClassLike::class) as $classLike) {
            if ($classLike->namespacedName !== null) {
                $classes[strtolower($classLike->namespacedName->toString())] = true;
            }
        }

        return $classes;
    }

    /**
     * @return array{files: array<string, Node[]>, vendorClasses: array<string, true>, errors: Finding[]}
     */
    private function parseDirectory(string $path): array
    {
        $result = ['files' => [], 'vendorClasses' => [], 'errors' => []];
        $path = rtrim($path, '/');
        if (!is_dir($path)) {
            $result['errors'][] = new Finding(
                Finding::ERROR,
                '',
                0,
                sprintf("Module directory '%s' does not exist.", $path),
                'Install the module files or remove the module from the shop configuration.'
            );

            return $result;
        }

        $directories = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $file): bool => !str_starts_with($file->getFilename(), '.')
                && !($file->getPath() === $path && in_array(strtolower($file->getFilename()), self::SKIPPED, true))
        );
        $files = [];
        foreach (new \RecursiveIteratorIterator($directories) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        foreach ($files as $file) {
            $relativePath = substr($file, strlen($path) + 1);
            $isVendor = stripos($relativePath, self::VENDOR . '/') === 0;
            try {
                $statements = $this->parser->parse((string)file_get_contents($file)) ?? [];
            } catch (Error $error) {
                if ($isVendor) {
                    continue; // not the module's own code
                }
                $result['errors'][] = new Finding(
                    Finding::ERROR,
                    $relativePath,
                    max(0, $error->getStartLine()),
                    sprintf("PHP cannot parse this file: '%s'.", $error->getRawMessage()),
                    'Fix the syntax; PHP 8.2+ rejects it.'
                );
                continue;
            }
            $statements = (new NodeTraverser(new NameResolver()))->traverse($statements);
            if ($isVendor) {
                $result['vendorClasses'] += $this->declaredClasses($statements); // the syntax tree is dropped
            } else {
                $result['files'][$relativePath] = $statements;
            }
        }

        return $result;
    }
}
