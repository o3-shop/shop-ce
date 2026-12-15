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

/**
 * Adds an entry to the 'blocks' array of a module's metadata.php as a text edit, so comments and
 * formatting survive. Returns null when the file's shape cannot be edited safely.
 */
final class MetadataBlocks
{
    private const OPEN = ['[', '(', '{'];
    private const CLOSE = [']', ')', '}'];

    /** @param array{template: string, block: string, file: string} $block */
    public static function entry(array $block, string $indent): string
    {
        $lines = ["$indent    ["];
        foreach ($block as $key => $value) {
            $lines[] = "$indent        " . var_export($key, true) . ' => ' . var_export($value, true) . ',';
        }
        $lines[] = "$indent    ],";

        return implode("\n", $lines);
    }

    /**
     * @param array{template: string, block: string, file: string} $block
     * @param string $dir directory of the metadata.php the source comes from
     */
    public static function add(string $source, array $block, string $dir): ?string
    {
        try {
            $tokens = token_get_all($source, TOKEN_PARSE);
        } catch (\ParseError) {
            return null;
        }
        $offsets = [];
        $position = 0;
        foreach ($tokens as $i => $token) {
            $offsets[$i] = $position;
            $position += strlen(is_array($token) ? $token[1] : $token);
        }
        $text = static fn (int $i): string => is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
        $significant = static fn (int $i): bool => !is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
        $next = static function (int $i) use ($tokens, $significant): ?int {
            for ($i++; $i < count($tokens); $i++) {
                if ($significant($i)) {
                    return $i;
                }
            }
            return null;
        };
        $previous = static function (int $i) use ($significant): int {
            while (!$significant(--$i)) {
            }
            return $i;
        };
        // string contents are never structure
        $struct = static fn (int $i): string => is_array($tokens[$i]) && $tokens[$i][0] === T_ENCAPSED_AND_WHITESPACE ? '' : $text($i);
        // "${v}" and "{$v}" inside strings open a brace too
        $opens = static fn (int $i): bool => in_array($struct($i), self::OPEN, true)
            || (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true));
        $closeOf = static function (int $open) use ($tokens, $struct, $opens): ?int {
            $depth = 0;
            for ($i = $open; $i < count($tokens); $i++) {
                $t = $struct($i);
                if ($opens($i)) {
                    $depth++;
                } elseif (in_array($t, self::CLOSE, true)) {
                    $depth--;
                    if ($depth === 0) {
                        return $i;
                    }
                }
            }
            return null;
        };
        // the opening bracket of the array that starts after token $i
        $arrayAfter = static function (int $i) use ($tokens, $next, $text): ?int {
            $open = $next($i);
            if ($open !== null && is_array($tokens[$open]) && $tokens[$open][0] === T_ARRAY) {
                $open = $next($open);
            }
            return $open !== null && in_array($text($open), ['[', '('], true) ? $open : null;
        };

        // $aModule = [ ... ];
        $module = null;
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$aModule') {
                $eq = $next($i);
                $module = $eq !== null && $text($eq) === '=' ? $arrayAfter($eq) : null;
                break;
            }
        }
        $moduleClose = $module === null ? null : $closeOf($module);
        if ($module === null || $moduleClose === null) {
            return null;
        }

        // direct child 'blocks' => [ ... ]
        $blocksOpen = null;
        $keyOffset = 0;
        $depth = 0;
        for ($i = $module; $i < $moduleClose; $i++) {
            $t = $struct($i);
            if ($opens($i)) {
                $depth++;
            } elseif (in_array($t, self::CLOSE, true)) {
                $depth--;
            } elseif ($depth === 1 && is_array($tokens[$i]) && $tokens[$i][0] === T_CONSTANT_ENCAPSED_STRING && trim($t, '\'"') === 'blocks') {
                $arrow = $next($i);
                $before = $previous($i);
                // only a key: 'blocks' => ... right after "[" or ","
                if ($arrow === null || !is_array($tokens[$arrow]) || $tokens[$arrow][0] !== T_DOUBLE_ARROW
                    || !in_array($text($before), [',', '[', '('], true)) {
                    continue;
                }
                $blocksOpen = $arrayAfter($arrow);
                if ($blocksOpen === null) {
                    return null;
                }
                $keyOffset = $offsets[$i];
                break;
            }
        }

        $lineIndent = static function (int $offset) use ($source): string {
            $start = (int) strrpos(substr($source, 0, $offset), "\n") + 1;
            preg_match('/^[ \t]*/', substr($source, $start, $offset - $start), $m);
            return $m[0];
        };

        if ($blocksOpen === null) {
            $open = $module;
            $close = $moduleClose;
            $indent = '    ';
            $body = "\n$indent'blocks' => [\n" . self::entry($block, $indent) . "\n$indent],";
        } else {
            $open = $blocksOpen;
            $close = $closeOf($blocksOpen);
            if ($close === null) {
                return null;
            }
            $indent = $lineIndent($keyOffset);
            $body = "\n" . self::entry($block, $indent);
        }
        $eol = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $body = str_replace("\n", $eol, $body);
        $last = $previous($close);
        $comma = $text($last) === ',' || $last === $open ? '' : ',';
        $at = $offsets[$last] + strlen($text($last));
        if ($last === $open && trim(substr($source, $at, $offsets[$close] - $at)) === '') {
            // empty array: replace the whitespace between its brackets
            $result = substr($source, 0, $at) . $body . $eol . ($blocksOpen === null ? '' : $indent) . substr($source, $offsets[$close]);
        } else {
            // a comment on the same line stays behind the item it belongs to
            $end = $at;
            if (preg_match('/\G[ \t]*(?:\/\/|#)[^\n]*/', $source, $m, 0, $at)) {
                $end += strlen($m[0]);
            }
            $result = substr($source, 0, $at) . $comma . substr($source, $at, $end - $at) . $body . substr($source, $end);
        }

        return self::keepsEverything($source, $result, $block, $dir) ? $result : null;
    }

    /**
     * Runs old and new source: the new one must hold the old blocks plus the entry and every other key unchanged.
     * Both run from one temp file next to the original, so __DIR__, __FILE__ and relative includes resolve as in the real file.
     */
    private static function keepsEverything(string $old, string $new, array $block, string $dir): bool
    {
        $file = @tempnam($dir, '.o3meta');
        if ($file === false) {
            return false;
        }
        try {
            $before = self::evaluate($file, $old);
            $after = self::evaluate($file, $new);
        } finally {
            @unlink($file);
        }
        if ($before === null || $after === null) {
            return false;
        }
        $expected = $before;
        $expected['blocks'] = [...($before['blocks'] ?? []), $block];

        return $after === $expected;
    }

    /** @return array<string, mixed>|null */
    private static function evaluate(string $file, string $source): ?array
    {
        return file_put_contents($file, $source) === false ? null : ModuleLocator::load($file);
    }
}
