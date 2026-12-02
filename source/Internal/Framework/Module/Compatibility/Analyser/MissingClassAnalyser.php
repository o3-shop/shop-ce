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

    public function __construct(private ClassLocator $classLocator)
    {
    }

    public function analyse(ModuleSource $module): array
    {
        $findings = [];
        foreach ($module->files as $file => $statements) {
            $reported = [];
            foreach ($this->referencedNames($statements) as [$name, $fatal]) {
                $className = $name->toString();
                $key = strtolower($className) . ':' . $name->getStartLine();
                if (isset($reported[$key]) || $module->isModuleClass($className)) {
                    continue;
                }
                $finding = $this->check($className, $file, $name->getStartLine(), $fatal);
                if ($finding !== null) {
                    $reported[$key] = true;
                    $findings[] = $finding;
                }
            }
        }

        return $findings;
    }

    private function check(string $className, string $file, int $line, bool $fatal): ?Finding
    {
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
            sprintf(
                $fatal
                    ? "Class '%s' does not exist in O3-Shop 2.0."
                    : "Class '%s' does not exist in O3-Shop 2.0; this type check or catch never matches.",
                $className
            ),
            $hint
        );
    }

    /**
     * Class names in places where PHP needs the class (functions and constants excluded), each with
     * whether a missing class is fatal there. Foo::class, instanceof, catch and type declarations do
     * not load the class.
     *
     * @param Node[] $statements
     *
     * @return array<array{Name, bool}>
     */
    private function referencedNames(array $statements): array
    {
        $names = [];
        foreach ((new NodeFinder())->find($statements, static fn (Node $node): bool => true) as $node) {
            $fatal = true;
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
                $fatal = false;
                $candidates = match (true) {
                    $node instanceof Expr\Instanceof_ => [$node->class],
                    $node instanceof Stmt\Catch_ => $node->types,
                    $node instanceof Node\Param,
                    $node instanceof Stmt\Property => [$node->type],
                    $node instanceof Node\FunctionLike => [$node->getReturnType()],
                    default => [],
                };
            }
            foreach ($candidates as $candidate) {
                foreach ($this->namesOf($candidate) as $name) {
                    $names[] = [$name, $fatal];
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
