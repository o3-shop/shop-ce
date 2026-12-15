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
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\NodeFinder;

/**
 * Methods and properties of module classes that PHP refuses to compile against the shop or
 * library class they extend (metadata.php "extend" chain or a plain extends/implements):
 * final / static / visibility / return type / parameter mismatches. The module class is
 * read from source; the parent is reflected (shop and library classes are safe to load).
 *
 * Types are compared by name. A difference this check cannot decide (subclass relations
 * involving module classes, self/static) is not reported.
 */
class IncompatibleOverrideAnalyser implements ModuleCompatibilityAnalyserInterface
{
    public function __construct(private ClassLocator $classLocator)
    {
    }

    public function analyse(ModuleSource $module): array
    {
        $findings = [];
        foreach ($module->files as $file => $statements) {
            foreach ((new NodeFinder())->findInstanceOf($statements, Class_::class) as $class) {
                foreach ($this->parents($class, $module) as $parentName) {
                    try {
                        $parent = $this->classLocator->reflect($parentName);
                        if ($parent !== null) { // missing parents are reported by MissingClassAnalyser
                            array_push($findings, ...$this->compare($class, $parent, $module, $file));
                        }
                    } catch (\Throwable $exception) {
                        // e.g. a library class whose own parent is not installed
                        $findings[] = new Finding(
                            Finding::WARNING,
                            $file,
                            $class->getStartLine(),
                            sprintf(
                                "%s cannot be compared with '%s': '%s'.",
                                $class->namespacedName?->toString() ?? (string)$class->name,
                                $parentName,
                                $exception->getMessage()
                            ),
                            'Check that the parent class and its dependencies are installed.'
                        );
                    }
                }
            }
        }

        return $findings;
    }

    /**
     * Shop and library classes (never module classes: loading one may build module chains).
     *
     * @return string[]
     */
    private function parents(Class_ $class, ModuleSource $module): array
    {
        $names = [];
        $className = $class->namespacedName?->toString() ?? '';
        $shopClass = $module->extendedShopClasses[strtolower($className)] ?? null;
        if ($shopClass !== null) {
            if (!$module->isModuleClass($shopClass)) { // a module extending another module's class
                $names[] = $shopClass;
            }
        } elseif ($class->extends !== null && !$module->isModuleClass($class->extends->toString())) {
            $names[] = $class->extends->toString();
        }
        foreach ($class->implements as $interface) {
            if (!$module->isModuleClass($interface->toString())) {
                $names[] = $interface->toString();
            }
        }

        return $names;
    }

    /**
     * @return Finding[]
     */
    private function compare(Class_ $class, \ReflectionClass $parent, ModuleSource $module, string $file): array
    {
        $findings = [];
        $className = $class->namespacedName?->toString() ?? (string)$class->name;
        foreach ($class->stmts as $statement) {
            if ($statement instanceof ClassMethod && $parent->hasMethod($statement->name->toString())) {
                $parentMethod = $parent->getMethod($statement->name->toString());
                foreach ($this->methodProblems($statement, $parentMethod, $module) as $problem) {
                    $findings[] = new Finding(
                        Finding::ERROR,
                        $file,
                        $statement->getStartLine(),
                        sprintf(
                            '%s::%s() is incompatible with %s::%s(): %s.',
                            $className,
                            $statement->name,
                            $parentMethod->getDeclaringClass()->getName(),
                            $parentMethod->getName(),
                            $problem
                        ),
                        'Declare it as in the parent: ' . $this->renderMethod($parentMethod)
                    );
                }
            }
            if ($statement instanceof Property) {
                foreach ($statement->props as $property) {
                    $name = $property->name->toString();
                    if (!$parent->hasProperty($name) || $parent->getProperty($name)->isPrivate()) {
                        continue;
                    }
                    $parentProperty = $parent->getProperty($name);
                    foreach ($this->propertyProblems($statement, $parentProperty) as $problem) {
                        $findings[] = new Finding(
                            Finding::ERROR,
                            $file,
                            $statement->getStartLine(),
                            sprintf(
                                '%s::$%s is incompatible with %s::$%s: %s.',
                                $className,
                                $name,
                                $parentProperty->getDeclaringClass()->getName(),
                                $name,
                                $problem
                            ),
                            'Declare it as in the parent: ' . $this->renderProperty($parentProperty)
                        );
                    }
                }
            }
        }

        return $findings;
    }

    /**
     * @return string[]
     */
    private function methodProblems(ClassMethod $method, \ReflectionMethod $parent, ModuleSource $module): array
    {
        if ($parent->isPrivate()) {
            return [];
        }
        if ($parent->isFinal()) {
            return ['the parent method is final'];
        }

        $problems = [];
        if ($method->isStatic() !== $parent->isStatic()) {
            $problems[] = $parent->isStatic() ? 'the parent method is static' : 'the parent method is not static';
        }
        if ($this->visibilityRank($method->flags) < $this->visibilityRank($this->reflectionFlags($parent))) {
            $problems[] = 'the visibility is narrower than the parent\'s';
        }
        // PHP does not check constructor signatures unless the parent's is abstract
        if ($parent->isConstructor() && !$parent->isAbstract()) {
            return $problems;
        }

        $returnType = $method->getReturnType();
        if (!$parent->hasReturnType() || ($returnType === null && $method->name->toLowerString() === '__tostring')) {
            // nothing to compare; PHP adds ": string" to __toString() implicitly
        } elseif ($returnType === null) {
            $problems[] = sprintf('the return type %s is missing', $parent->getReturnType());
        } elseif (
            ($missing = $this->missingClasses(
                $this->typeNames($returnType),
                $this->reflectionTypeNames($parent->getReturnType()),
                $parent->getDeclaringClass()->getName(),
                false,
                $module
            )) !== []
        ) {
            array_push($problems, ...$missing);
        } elseif (!$this->isSubtype($this->typeNames($returnType), $this->reflectionTypeNames($parent->getReturnType()), $module)) {
            $problems[] = sprintf('the return type is not compatible with %s', $parent->getReturnType());
        }

        $parameters = $method->getParams();
        $parentParameters = $parent->getParameters();
        $variadic = $parameters !== [] && end($parameters)->variadic;
        if (!$variadic && count($parameters) < count($parentParameters)) {
            $problems[] = sprintf('it takes %d parameter(s), the parent %d', count($parameters), count($parentParameters));
        }
        foreach ($parameters as $position => $parameter) {
            $parentParameter = $parentParameters[$position] ?? null;
            if ($parentParameter === null) {
                if ($parameter->default === null && !$parameter->variadic) {
                    $problems[] = sprintf('the additional parameter #%d must be optional', $position + 1);
                }
                continue;
            }
            if ($parameter->default === null && !$parameter->variadic && $parentParameter->isOptional()) {
                $problems[] = sprintf('parameter #%d must be optional as in the parent', $position + 1);
            }
            if ($parameter->byRef !== $parentParameter->isPassedByReference()) {
                $problems[] = sprintf('parameter #%d differs in pass-by-reference', $position + 1);
            }
            $missing = $parameter->type === null || !$parentParameter->hasType() ? [] : $this->missingClasses(
                $this->typeNames($parameter->type),
                $this->reflectionTypeNames($parentParameter->getType()),
                $parent->getDeclaringClass()->getName(),
                true,
                $module
            );
            array_push($problems, ...$missing);
            if (
                $parameter->type !== null
                && $missing === []
                && !$this->isSubtype(
                    $parentParameter->hasType() ? $this->reflectionTypeNames($parentParameter->getType()) : ['mixed'],
                    $this->parameterTypeNames($parameter),
                    $module
                )
            ) {
                $problems[] = sprintf(
                    'the type of parameter #%d is narrower than the parent\'s %s',
                    $position + 1,
                    $parentParameter->getType() ?? 'mixed (none)'
                );
            }
        }

        return $problems;
    }

    /**
     * @return string[]
     */
    private function propertyProblems(Property $property, \ReflectionProperty $parent): array
    {
        $problems = [];
        if ($property->isStatic() !== $parent->isStatic()) {
            $problems[] = $parent->isStatic() ? 'the parent property is static' : 'the parent property is not static';
        }
        $parentFlags = ($parent->isPublic() ? Modifiers::PUBLIC : 0) | ($parent->isProtected() ? Modifiers::PROTECTED : 0);
        if ($this->visibilityRank($property->flags) < $this->visibilityRank($parentFlags)) {
            $problems[] = 'the visibility is narrower than the parent\'s';
        }
        $type = array_map(strtolower(...), $property->type === null ? [] : $this->typeNames($property->type));
        $parentType = array_map(strtolower(...), $parent->hasType() ? $this->reflectionTypeNames($parent->getType()) : []);
        sort($type);
        sort($parentType);
        if ($type !== $parentType && !$this->containsUndecidable($type)) {
            $problems[] = $parent->hasType()
                ? sprintf('the type must be %s', $parent->getType())
                : 'the parent property has no type';
        }

        return $problems;
    }

    /**
     * Classes in an override's type that do not exist where PHP has to load them to check the override:
     * a compile-time fatal error ("Could not check compatibility").
     *
     * A return type is checked class by class: a class not named in the parent's type is loaded unless
     * the parent returns mixed. A parameter type only has to accept the parent's types: PHP loads the
     * override's classes only when a parent class (or the Traversable of iterable) is not named in it.
     *
     * @param string[] $own            the override's type
     * @param string[] $parent         the parent's type
     * @param string   $declaringClass the class self/static in the parent's type stand for
     *
     * @return string[] problems
     */
    private function missingClasses(
        array $own,
        array $parent,
        string $declaringClass,
        bool $isParameter,
        ModuleSource $module
    ): array {
        if (in_array('&', $own, true) || in_array('&', $parent, true) || in_array('mixed', $parent, true)) {
            return [];
        }
        $parent = array_map(
            static fn (string $type): string => in_array($type, ['self', 'static'], true) ? $declaringClass : $type,
            $parent
        );
        $named = static fn (string $class, array $types): bool => array_filter(
            $types,
            static fn (string $type): bool => strcasecmp(ltrim($type, '\\'), ltrim($class, '\\')) === 0
        ) !== [];

        if ($isParameter) {
            $required = array_filter($parent, fn (string $type): bool => !$this->isBuiltin($type));
            if (in_array('iterable', $parent, true) && !in_array('iterable', $own, true)) {
                $required[] = \Traversable::class;
            }
            $unmatched = array_filter($required, static fn (string $class): bool => !$named($class, $own));
            if ($unmatched === [] || array_intersect($own, ['mixed', 'object']) !== []) {
                return [];
            }
        }

        $problems = [];
        foreach ($own as $type) {
            if (
                $this->isBuiltin($type) || in_array($type, ['self', 'static', 'parent'], true) || $named($type, $parent)
                || $module->isModuleClass($type) || $this->classLocator->exists($type)
            ) {
                continue;
            }
            $problems[] = sprintf("class '%s' does not exist, so PHP cannot check the compatibility (fatal)", $type);
        }

        return $problems;
    }

    /**
     * Is every type in $child accepted by $parent? Unknown relations count as compatible.
     *
     * @param string[] $child
     * @param string[] $parent
     */
    private function isSubtype(array $child, array $parent, ModuleSource $module): bool
    {
        if (in_array('mixed', $parent, true) || $this->containsUndecidable($child) || $this->containsUndecidable($parent)) {
            return true;
        }
        if (in_array('iterable', $child, true)) {
            $child = [...array_diff($child, ['iterable']), 'array', \Traversable::class];
        }
        foreach ($child as $type) {
            if ($type === 'never' || in_array($type, $parent, true)) {
                continue;
            }
            if (in_array($type, ['true', 'false'], true) && in_array('bool', $parent, true)) {
                continue;
            }
            if ($type === 'array' && in_array('iterable', $parent, true)) {
                continue;
            }
            if ($type === 'mixed' || $this->isBuiltin($type)) {
                return false;
            }
            // a class: compatible with object, or with a parent class / interface
            if (in_array('object', $parent, true) || $module->isModuleClass($type)) {
                continue;
            }
            $accepted = false;
            foreach ($parent as $parentType) {
                if ($parentType === 'iterable') {
                    $parentType = \Traversable::class;
                } elseif ($this->isBuiltin($parentType)) {
                    continue;
                }
                // null: a missing class (reported by MissingClassAnalyser), undecidable
                $accepted = $accepted || $module->isModuleClass($parentType)
                    || $this->classLocator->isA($type, $parentType) !== false;
            }
            if (!$accepted) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param string[] $types
     */
    private function containsUndecidable(array $types): bool
    {
        return array_intersect($types, ['self', 'static', 'parent', '&']) !== [];
    }

    private function isBuiltin(string $type): bool
    {
        return in_array($type, [
            'array', 'bool', 'callable', 'false', 'float', 'int', 'iterable', 'mixed',
            'never', 'null', 'object', 'string', 'true', 'void',
        ], true);
    }

    /**
     * @return string[]
     */
    private function parameterTypeNames(Node\Param $parameter): array
    {
        $types = $this->typeNames($parameter->type);
        // "Foo $x = null" is implicitly nullable
        $defaultsToNull = $parameter->default instanceof Node\Expr\ConstFetch
            && $parameter->default->name->toLowerString() === 'null';

        return $defaultsToNull ? [...$types, 'null'] : $types;
    }

    /**
     * @return string[] lower-case builtin names, class names as written; '&' marks an intersection
     */
    private function typeNames(Node $type): array
    {
        return match (true) {
            $type instanceof Node\NullableType => [...$this->typeNames($type->type), 'null'],
            $type instanceof Node\UnionType => array_merge(...array_map($this->typeNames(...), $type->types)),
            $type instanceof Node\IntersectionType => ['&'],
            $type instanceof Node\Identifier => [$type->toLowerString()],
            $type instanceof Node\Name => [$type->isSpecialClassName() ? $type->toLowerString() : $type->toString()],
            default => ['&'],
        };
    }

    /**
     * @return string[]
     */
    private function reflectionTypeNames(?\ReflectionType $type): array
    {
        if ($type instanceof \ReflectionNamedType) {
            $name = $type->isBuiltin() || in_array(strtolower($type->getName()), ['self', 'static'], true)
                ? strtolower($type->getName())
                : $type->getName();
            $nullable = $type->allowsNull() && !in_array($name, ['null', 'mixed'], true);

            return $nullable ? [$name, 'null'] : [$name];
        }
        if ($type instanceof \ReflectionUnionType) {
            return array_merge(...array_map($this->reflectionTypeNames(...), $type->getTypes()));
        }

        return ['&'];
    }

    private function visibilityRank(int $flags): int
    {
        return match (true) {
            ($flags & Modifiers::PRIVATE) !== 0 => 0,
            ($flags & Modifiers::PROTECTED) !== 0 => 1,
            default => 2,
        };
    }

    private function reflectionFlags(\ReflectionMethod $method): int
    {
        return $method->isPublic() ? Modifiers::PUBLIC : ($method->isProtected() ? Modifiers::PROTECTED : Modifiers::PRIVATE);
    }

    private function renderMethod(\ReflectionMethod $method): string
    {
        $parameters = array_map(
            static function (\ReflectionParameter $parameter): string {
                $rendered = ($parameter->hasType() ? $parameter->getType() . ' ' : '')
                    . ($parameter->isPassedByReference() ? '&' : '')
                    . ($parameter->isVariadic() ? '...' : '')
                    . '$' . $parameter->getName();
                if ($parameter->isDefaultValueAvailable()) {
                    $rendered .= ' = ' . ($parameter->getDefaultValueConstantName()
                        ?? str_replace(["\n", ' '], '', var_export($parameter->getDefaultValue(), true)));
                }

                return $rendered;
            },
            $method->getParameters()
        );

        return sprintf(
            '%s function %s(%s)%s',
            implode(' ', \Reflection::getModifierNames($method->getModifiers())),
            $method->getName(),
            implode(', ', $parameters),
            $method->hasReturnType() ? ': ' . $method->getReturnType() : ''
        );
    }

    private function renderProperty(\ReflectionProperty $property): string
    {
        return sprintf(
            '%s %s$%s',
            implode(' ', \Reflection::getModifierNames($property->getModifiers())),
            $property->hasType() ? $property->getType() . ' ' : '',
            $property->getName()
        );
    }
}
