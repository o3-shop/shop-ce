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

namespace OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Analyser;

use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\ClassLocator;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Finding;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\ModuleSource;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;

/**
 * References to classes that do not exist in this shop: framework classes removed or
 * renamed by the 2.0 library updates (Symfony 3.4 -> 5.4, ...), and test-framework classes
 * used outside test directories (not installed with composer --no-dev).
 */
class MissingClassAnalyser implements ModuleCompatibilityAnalyserInterface
{
    /** Known replacements, matched by prefix (lower case => hint). */
    private const HINTS = [
        'symfony\component\debug\\' => 'Use the Symfony\Component\ErrorHandler component.',
    ];

    /** Test frameworks are dev dependencies: production installs do not have them. */
    private const TEST_ONLY_PREFIXES = [
        'codeception\\',
        'oxidesales\codeception\\',
        'oxidesales\testinglibrary\\',
        'phpunit\\',
    ];

    private const TYPE_ERROR = 'values of this class can never be passed or returned here';

    public function __construct(private ClassLocator $classLocator)
    {
    }

    public function analyse(ModuleSource $module): array
    {
        $findings = [];
        foreach ($module->files as $file => $statements) {
            $reported = [];
            foreach ($this->referencedNames($statements) as [$name, $consequence]) {
                $className = $name->toString();
                $key = strtolower($className) . ':' . $name->getStartLine();
                $index = $reported[$key] ?? null;
                // one finding per class and line; a fatal use replaces a non-fatal one
                if (
                    ($index !== null && ($findings[$index]->isError() || $consequence !== null))
                    || $module->isModuleClass($className)
                ) {
                    continue;
                }
                $finding = $this->check($className, $file, $name->getStartLine(), $consequence);
                if ($finding !== null) {
                    $reported[$key] = $index ?? count($findings);
                    $findings[$reported[$key]] = $finding;
                }
            }
        }

        return $findings;
    }

    /**
     * @param string|null $consequence what happens at this use if the class is missing; null: a fatal error
     */
    private function check(string $className, string $file, int $line, ?string $consequence): ?Finding
    {
        $fatal = $consequence === null;
        $lowerName = strtolower($className);
        foreach (self::TEST_ONLY_PREFIXES as $prefix) {
            if (str_starts_with($lowerName, $prefix)) {
                return new Finding(
                    $fatal ? Finding::ERROR : Finding::WARNING,
                    $file,
                    $line,
                    sprintf("Test framework class '%s' is used outside a test directory.", $className),
                    'Move the code to tests/; test frameworks are not installed in production.'
                );
            }
        }

        if ($this->classLocator->exists($className)) {
            $aliasTarget = $this->classLocator->aliasTarget($className);

            return $aliasTarget === null ? null : new Finding(
                Finding::WARNING,
                $file,
                $line,
                sprintf(
                    "Class '%s' was removed from its library; O3-Shop 2.0 only keeps a deprecated alias of '%s'.",
                    $className,
                    $aliasTarget
                ),
                sprintf('Use %s.', $aliasTarget)
            );
        }

        $hint = 'Update the module, or require the package that provides the class.';
        foreach (self::HINTS as $prefix => $knownHint) {
            if (str_starts_with($lowerName, $prefix)) {
                $hint = $knownHint;
                break;
            }
        }

        return new Finding(
            $fatal ? Finding::ERROR : Finding::WARNING,
            $file,
            $line,
            sprintf("Class '%s' does not exist in O3-Shop 2.0%s.", $className, $fatal ? '' : '; ' . $consequence),
            $hint,
            $fatal ? null : $className
        );
    }

    /**
     * Class names in places where PHP needs the class (functions and constants excluded), each with
     * what a missing class causes there: null for a fatal error. Foo::class, instanceof, catch and type
     * declarations do not load the class.
     *
     * @param Node[] $statements
     *
     * @return array<array{Name, string|null}>
     */
    private function referencedNames(array $statements): array
    {
        $names = [];
        foreach ((new NodeFinder())->find($statements, static fn (Node $node): bool => true) as $node) {
            $consequence = null;
            $candidates = match (true) {
                $node instanceof Expr\ClassConstFetch
                    && $node->name instanceof Node\Identifier && $node->name->toLowerString() === 'class' => [],
                $node instanceof Expr\New_,
                $node instanceof Expr\StaticCall,
                $node instanceof Expr\StaticPropertyFetch,
                $node instanceof Expr\ClassConstFetch => [$node->class],
                $node instanceof Stmt\Class_ => [$node->extends, ...$node->implements],
                $node instanceof Stmt\Interface_ => $node->extends,
                $node instanceof Stmt\TraitUse => $node->traits,
                default => null,
            };
            if ($candidates === null) {
                [$candidates, $consequence] = match (true) {
                    $node instanceof Expr\Instanceof_ => [[$node->class], 'this instanceof check never matches'],
                    $node instanceof Stmt\Catch_ => [$node->types, 'this catch block never runs'],
                    $node instanceof Node\Param,
                    $node instanceof Stmt\Property => [[$node->type], self::TYPE_ERROR],
                    $node instanceof Node\FunctionLike => [[$node->getReturnType()], self::TYPE_ERROR],
                    default => [[], null],
                };
            }
            foreach ($candidates as $candidate) {
                foreach ($this->namesOf($candidate) as $name) {
                    $names[] = [$name, $consequence];
                }
            }
        }

        return $names;
    }

    /**
     * @return Name[]
     */
    private function namesOf(mixed $node): array
    {
        return match (true) {
            $node instanceof Name => $node->isSpecialClassName() ? [] : [$node],
            $node instanceof Node\NullableType => $this->namesOf($node->type),
            $node instanceof Node\UnionType,
            $node instanceof Node\IntersectionType => array_merge(...array_map($this->namesOf(...), $node->types)),
            default => [],
        };
    }
}
