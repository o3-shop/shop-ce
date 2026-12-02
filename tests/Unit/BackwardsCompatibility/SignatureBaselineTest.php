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

namespace OxidEsales\EshopCommunity\Tests\Unit\BackwardsCompatibility;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

// declares the v1.7.3 class Conf, which is not autoloadable
require_once getShopBasePath() . '/Setup/functions.php';

/**
 * O3 1.x / OXID 6.4 modules extend core classes through the oxNew chain and override their
 * public/protected methods. Such an override stops compiling, or its callers get a TypeError,
 * as soon as HEAD declares the method stricter than v1.7.3 did. This test compares every
 * class, interface and trait under source/ that existed at v1.7.3 with its HEAD declaration.
 *
 * Baseline:  signature-baseline-v1.7.3.json (regenerate: see generate-signature-baseline.php)
 * Allowlist: signature-baseline-allowlist.json (reviewed exceptions, each with a reason)
 */
class SignatureBaselineTest extends TestCase
{
    private const BASELINE = __DIR__ . '/signature-baseline-v1.7.3.json';
    private const ALLOWLIST = __DIR__ . '/signature-baseline-allowlist.json';

    /** @var array<string, list<string>>|null */
    private static $violations;

    public function testNoV173SignatureBecameStricter(): void
    {
        $unexpected = array_diff_key(self::violations(), self::allowlist());
        ksort($unexpected);

        $this->assertEmpty(
            $unexpected,
            "\n\nSAFE HARBOUR VIOLATION: v1.7.3 signatures made stricter\n" .
            "=======================================================\n\n" .
            "Modules written for O3 1.x / OXID 6.4 override these methods with their v1.7.3\n" .
            "signature. They no longer compile ('must be compatible') or get a TypeError at HEAD.\n\n" .
            'Changes (' . count($unexpected) . "):\n" . self::format($unexpected) . "\n\n" .
            "What to do:\n" .
            "  - Restore the v1.7.3 signature; document new types in PHPDoc instead.\n" .
            "  - Only for a reviewed, deliberate break: add the key with its reason to\n" .
            "    tests/Unit/BackwardsCompatibility/signature-baseline-allowlist.json\n"
        );
    }

    public function testAllowlistHasNoStaleEntries(): void
    {
        $stale = array_diff_key(self::allowlist(), self::violations());

        $this->assertEmpty(
            $stale,
            "\n\nThese signature-baseline-allowlist.json entries no longer match a change; remove them:\n  - " .
            implode("\n  - ", array_keys($stale)) . "\n"
        );
    }

    /**
     * @return array<string, list<string>> "Class" or "Class::method" => reasons
     */
    private static function violations(): array
    {
        if (self::$violations !== null) {
            return self::$violations;
        }
        $baseline = json_decode(file_get_contents(self::BASELINE), true, 512, JSON_THROW_ON_ERROR);
        $violations = [];

        foreach ($baseline as $class => $entry) {
            if (!class_exists($class) && !interface_exists($class) && !trait_exists($class)) {
                $violations[$class][] = 'class removed';
                continue;
            }
            $reflection = new ReflectionClass($class);
            if (empty($entry['final']) && $reflection->isFinal()) {
                $violations[$class][] = 'class made final';
            }
            if (PHP_VERSION_ID >= 80200 && $reflection->isReadOnly()) {
                $violations[$class][] = 'class made readonly';
            }
            foreach ($entry['methods'] ?? [] as $name => $old) {
                $reasons = $reflection->hasMethod($name)
                    ? self::stricterChanges($old, $reflection->getMethod($name))
                    : ['method removed'];
                if ($reasons) {
                    $violations["{$class}::{$name}"] = $reasons;
                }
            }
        }

        return self::$violations = $violations;
    }

    /**
     * @param array<string, mixed> $old one method entry of the baseline
     *
     * @return list<string>
     */
    private static function stricterChanges(array $old, ReflectionMethod $new): array
    {
        $reasons = [];
        $visibility = $new->isPublic() ? 'public' : ($new->isProtected() ? 'protected' : 'private');
        // Widening protected -> public breaks too: a protected module override may not narrow it again.
        if ($visibility !== $old['visibility']) {
            $reasons[] = "visibility {$old['visibility']} -> {$visibility}";
        }
        if (!empty($old['static']) !== $new->isStatic()) {
            $reasons[] = $new->isStatic() ? 'made static' : 'made non-static';
        }
        if (empty($old['final']) && $new->isFinal()) {
            $reasons[] = 'made final';
        }
        $class = $new->getDeclaringClass()->getName();
        if ($new->hasReturnType() && !self::sameType($old['return'] ?? null, (string) $new->getReturnType(), $class)) {
            $reasons[] = 'return type ' . ($old['return'] ?? 'none') . ' -> ' . $new->getReturnType();
        }

        $newParams = $new->getParameters();
        foreach ($old['params'] ?? [] as $position => $oldParam) {
            $param = $newParams[$position] ?? null;
            if ($param === null) {
                if (empty($oldParam['variadic'])) {
                    $reasons[] = 'parameter #' . ($position + 1) . ' removed';
                }
                continue;
            }
            $label = "parameter \${$param->getName()}";
            $type = $param->hasType() ? (string) $param->getType() : null;
            // Any change breaks someone: a narrower type breaks callers, a wider one typed overrides.
            if (!self::sameType($oldParam['type'] ?? null, $type, $class)) {
                $reasons[] = "{$label} type " . ($oldParam['type'] ?? 'none') . ' -> ' . ($type ?? 'none');
            }
            if (!empty($oldParam['default']) && !$param->isDefaultValueAvailable() && !$param->isVariadic()) {
                $reasons[] = "{$label} lost its default";
            }
            if (!empty($oldParam['byRef']) !== $param->isPassedByReference()) {
                $reasons[] = "{$label} by-reference changed";
            }
            if (!empty($oldParam['variadic']) !== $param->isVariadic()) {
                $reasons[] = "{$label} variadic changed";
            }
        }
        foreach (array_slice($newParams, count($old['params'] ?? [])) as $param) {
            if (!$param->isOptional()) {
                $reasons[] = "new required parameter \${$param->getName()}";
            }
        }

        return $reasons;
    }

    /**
     * PHP 8.5 reflection reports `self` as the class name, so both spellings count as the same type.
     */
    private static function sameType(?string $old, ?string $new, string $class): bool
    {
        $normalize = static fn (?string $type): string => strtolower(
            preg_replace('/(?<![\w\\\\])self(?![\w\\\\])/i', $class, str_replace('\\' . $class, $class, $type ?? ''))
        );

        return $normalize($old) === $normalize($new);
    }

    /**
     * @return array<string, string> key => reason
     */
    private static function allowlist(): array
    {
        return json_decode(file_get_contents(self::ALLOWLIST), true, 512, JSON_THROW_ON_ERROR)['allowlist'];
    }

    /**
     * @param array<string, list<string>> $violations
     */
    private static function format(array $violations): string
    {
        $lines = [];
        foreach ($violations as $key => $reasons) {
            $lines[] = "  - {$key}: " . implode('; ', $reasons);
        }

        return implode("\n", $lines);
    }
}
