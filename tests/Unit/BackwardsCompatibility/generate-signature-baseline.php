#!/usr/bin/env php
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
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

/**
 * Generates signature-baseline-v1.7.3.json for SignatureBaselineTest: the public/protected
 * method signatures of every class, interface and trait under source/ at the v1.7.3 tag,
 * parsed statically (the old sources are never loaded). Run it once per baseline; the
 * baseline is a released tag, so regenerating should never change the file.
 *
 * Usage (from the repository root; git runs on the host, php in the shop container).
 * Do not extract below source/tmp/: the shop's cache clear empties it.
 *   mkdir .v1.7.3 && git archive v1.7.3 source | tar -x -C .v1.7.3
 *   docker exec o3shop-<worktree>-shop-1 php tests/Unit/BackwardsCompatibility/generate-signature-baseline.php .v1.7.3/source
 *   rm -rf .v1.7.3
 */

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

$rootDir = dirname(__DIR__, 3);
require_once $rootDir . '/vendor/autoload.php';

$oldSourceDir = $argv[1] ?? '';
if (!is_dir($oldSourceDir)) {
    fwrite(STDERR, "Usage: php {$argv[0]} <extracted v1.7.3 source/ directory>\n");
    exit(1);
}

/** Type as ReflectionType::__toString() prints it at HEAD: FQCN without leading \, builtins lower-case. */
function typeToString(?Node $type): ?string
{
    if ($type === null) {
        return null;
    }
    if ($type instanceof Node\NullableType) {
        return '?' . typeToString($type->type);
    }
    if ($type instanceof Node\UnionType) {
        return implode('|', array_map('typeToString', $type->types));
    }
    if ($type instanceof Node\Identifier) {
        return $type->toLowerString();
    }
    if ($type instanceof Node\Name) {
        return in_array($type->toLowerString(), ['self', 'static', 'parent'], true) ? $type->toLowerString() : $type->toString();
    }
    throw new RuntimeException('Unsupported type node ' . get_class($type));
}

$parser = (new ParserFactory())->createForNewestSupportedVersion();
$finder = new NodeFinder();
$snapshot = [];

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($oldSourceDir, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $traverser = new NodeTraverser();
    $traverser->addVisitor(new NameResolver());
    $ast = $traverser->traverse($parser->parse(file_get_contents($file->getPathname())));

    foreach ($finder->findInstanceOf($ast, Node\Stmt\ClassLike::class) as $classLike) {
        if ($classLike->namespacedName === null || $classLike instanceof Node\Stmt\Enum_) {
            continue; // anonymous class
        }
        $methods = [];
        foreach ($classLike->getMethods() as $method) {
            if ($method->isPrivate()) {
                continue;
            }
            $params = [];
            foreach ($method->params as $param) {
                $type = typeToString($param->type);
                // T $x = null is reported as ?T by reflection
                if ($type !== null && $type[0] !== '?' && strpos($type, '|') === false && $type !== 'mixed'
                    && $param->default instanceof Node\Expr\ConstFetch && $param->default->name->toLowerString() === 'null') {
                    $type = '?' . $type;
                }
                $params[] = array_filter([
                    'type'     => $type,
                    'default'  => $param->default !== null,
                    'variadic' => $param->variadic,
                    'byRef'    => $param->byRef,
                ]);
            }
            $methods[$method->name->toString()] = array_filter([
                'visibility' => $method->isPublic() ? 'public' : 'protected',
                'static'     => $method->isStatic(),
                'final'      => $method->isFinal(),
                // PHP 8 declares __toString(): string implicitly, reflection reports it with or without the type
                'return'     => typeToString($method->returnType) ?? ($method->name->toLowerString() === '__tostring' ? 'string' : null),
                'params'     => $params,
            ]);
        }
        ksort($methods, SORT_STRING | SORT_FLAG_CASE);
        $snapshot[$classLike->namespacedName->toString()] = array_filter([
            'final'   => $classLike instanceof Node\Stmt\Class_ && $classLike->isFinal(),
            'methods' => $methods,
        ]);
    }
}
ksort($snapshot);

// One line per method keeps the file reviewable without blowing it up to ~100k lines.
$out = "{\n";
$classLines = [];
foreach ($snapshot as $class => $entry) {
    $lines = [];
    if (!empty($entry['final'])) {
        $lines[] = '        "final": true';
    }
    $methodLines = [];
    foreach ($entry['methods'] ?? [] as $name => $signature) {
        $methodLines[] = '            ' . json_encode($name) . ': ' . json_encode($signature, JSON_UNESCAPED_SLASHES);
    }
    $lines[] = '        "methods": {' . ($methodLines ? "\n" . implode(",\n", $methodLines) . "\n        }" : '}');
    $classLines[] = '    ' . json_encode($class, JSON_UNESCAPED_SLASHES) . ": {\n" . implode(",\n", $lines) . "\n    }";
}
$out .= implode(",\n", $classLines) . "\n}\n";

$target = __DIR__ . '/signature-baseline-v1.7.3.json';
file_put_contents($target, $out);
json_decode($out, true, 512, JSON_THROW_ON_ERROR);

echo 'Wrote ' . count($snapshot) . ' classes, ' . array_sum(array_map(fn ($e) => count($e['methods'] ?? []), $snapshot)) . " methods to {$target}\n";
