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
 *
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\BackwardsCompatibility;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * oxNew() and Registry::get()/set() must get the unified class name (OxidEsales\Eshop\...).
 *
 * Inside the OxidEsales\EshopCommunity\... namespace an unqualified, unimported name such as
 * `Registry::get(DeliveryList::class)` resolves to the edition class OxidEsales\EshopCommunity\...\DeliveryList.
 * oxNew() then bypasses the module class chain, and Registry::get() keeps a second instance next to the one
 * stored under the unified name (a31569e1 did this in 30 places; the basket kept stale delivery prices).
 */
final class UnifiedNamespaceUsageTest extends TestCase
{
    private const SOURCE = __DIR__ . '/../../../source';

    /** files that work on edition classes on purpose */
    private const EXCLUDED_PATHS = [
        '/Core/UtilsObject.php',      // creates the class name provider itself
        '/migration/',                // runs before the unified namespace is generated
    ];

    public function testOxNewAndRegistryGetUnifiedClassNames(): void
    {
        $parser = method_exists(ParserFactory::class, 'createForNewestSupportedVersion')
            ? (new ParserFactory())->createForNewestSupportedVersion()
            : (new ParserFactory())->create(ParserFactory::PREFER_PHP7);
        $finder = new NodeFinder();
        $violations = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(realpath(self::SOURCE)));
        foreach ($files as $file) {
            $path = $file->getPathname();
            if (!str_ends_with($path, '.php') || preg_match('#/source/(tmp|modules|Application/views)/#', $path)) {
                continue;
            }
            foreach (self::EXCLUDED_PATHS as $excluded) {
                if (str_contains($path, $excluded)) {
                    continue 2;
                }
            }

            $ast = $parser->parse((string) file_get_contents($path));
            (new NodeTraverser(new NameResolver(null, ['preserveOriginalNames' => true])))->traverse($ast);

            $calls = $finder->find($ast, static function (Node $node): bool {
                if ($node instanceof Node\Expr\FuncCall && $node->name instanceof Node\Name) {
                    return strtolower($node->name->getLast()) === 'oxnew';
                }

                return $node instanceof Node\Expr\StaticCall
                    && $node->class instanceof Node\Name
                    && $node->class->getLast() === 'Registry'
                    && $node->name instanceof Node\Identifier
                    && in_array($node->name->toString(), ['get', 'set'], true);
            });

            foreach ($calls as $call) {
                $argument = $call->args[0]->value ?? null;
                if (!$argument instanceof Node\Expr\ClassConstFetch || !$argument->class instanceof Node\Name) {
                    continue;
                }
                $resolved = $argument->class->toString();
                $unified = 'OxidEsales\\Eshop\\' . substr($resolved, strlen('OxidEsales\\EshopCommunity\\'));
                if (str_starts_with($resolved, 'OxidEsales\\EshopCommunity\\') && class_exists($unified)) {
                    $violations[] = sprintf(
                        '%s:%d uses %s instead of \\%s',
                        substr($path, strlen((string) realpath(self::SOURCE)) + 1),
                        $call->getStartLine(),
                        $resolved,
                        $unified
                    );
                }
            }
        }

        $this->assertSame([], $violations, "oxNew()/Registry::get() with edition class names:\n" . implode("\n", $violations));
    }
}
