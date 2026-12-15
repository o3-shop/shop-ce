#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * O3-Shop: convert an install from the legacy source/ layout to the public layout.
 *
 * Legacy layout: Composer copies the shop, its themes and its modules into source/, which is
 * docroot, code, config and log directory at once. Public layout: shop, themes and modules stay
 * in vendor/. Your own code becomes Composer path packages in packages/ (part of your repository);
 * public/, var/ (incl. the module and theme links in var/modules, var/themes) and vendor/ are generated
 * and stay out of git.
 *
 * This script moves everything that belongs to the project out of source/:
 *   - own modules (not installed by Composer)            -> packages/<vendor>/<module>/ + composer.json
 *   - own themes (+ their out/ assets)                   -> packages/local/<theme>/ (+ out/) + composer.json
 *   - own directories in source/ with an autoload entry  -> packages/local/<dir>/ (library) + composer.json
 *   - autoload entries of the root composer.json that point into them move into their composer.json
 *   - bootstrap.custom.php                               -> config/
 *   - log/                                               -> var/log/
 *   - out/pictures, out/media, out/downloads, export/,
 *     .well-known/ (e.g. the Apple Pay domain file)     -> public/
 *   - .htaccess, robots.txt, favicon.ico, offline.html   -> public/ (kept in git if you changed them)
 *   - other own files and directories in source/          -> public/ (kept in git: verification files,
 *     webhook scripts, llms.txt, ...); an obsolete config.inc.php* / cust_config.inc.php stays in the backup
 * In composer.json it sets "extra.oxideshop.layout": "public", adds a path repository for packages/
 * and requires every new package; it extends .gitignore, points .env at public/ and var/tmp/, rewrites
 * the module service imports in var/generated/generated_services.yaml and renames source/ to
 * source.pre-public-layout/ (nothing is deleted).
 * It lists what needs your attention: files changed inside Composer copies and files it cannot place, then
 * what the moves break, most severe last, with a summary line ("2 blockers, 7 wrong targets, 41 to review"):
 *   REVIEW        heuristic matches (getShopBasePath().'log/', source/, bootstrap.php, ...), grouped by kind
 *   WRONG TARGET  a __DIR__ / dirname(__DIR__, n) . '/literal' path (in moved files and own scripts such as cron/, tools/, tests/)
 *                 that reaches another file after the move, with the corrected expression
 *   BLOCKER       such a path at top level of code that runs when config/bootstrap.custom.php is loaded (the file
 *                 and what it requires): it breaks the bootstrap, so composer update fails. The conversion refuses
 *                 to start unless --fix or --force is given. Guarded paths (file_exists(), is_file(), ...) and code
 *                 in function or class bodies are WRONG TARGET.
 * One entry per line; symlinked files and directories are neither resolved nor rewritten.
 * At the end it boots the shop bootstrap in a subprocess and prints the first fatal error.
 *
 * Usage (in the shop root, with a backup of files and database):
 *   php vendor/o3-shop/shop-ce/bin/convert-to-public-layout.php [--root=<dir>] [--dry-run] [--fix] [--force]
 * then run the composer update it prints, point the document root at public/ and clear the cache.
 *   --fix    rewrites the literal of every WRONG TARGET / BLOCKER in the moved files and your own scripts that stay
 *            (cron/, ...); --dry-run shows the diff
 *   --force  converts although blockers are left (exit code 3 all the same)
 *   --check  on a converted shop: dangling __DIR__ paths in config/, packages/, public/*.php and own scripts, then
 *            the boot check (a subprocess in the shop root, killed after 30 s); not combinable with the other flags
 *
 * Exit codes: 0 = done or nothing to do; 1 = error; 3 = blockers present: --dry-run (with --fix only those it cannot
 * rewrite), a refused run, a run that left blockers (--force, or a rewrite --fix had to skip), --check (also on a
 * failed boot).
 */

namespace O3\PublicLayoutConverter;

const LEGACY_DIR = 'source';
const BACKUP_DIR = 'source.pre-public-layout';
const GENERATED_SERVICES = 'var/generated/generated_services.yaml';
const PACKAGES_DIR = 'packages';
const PACKAGES_REPOSITORY = 'packages/*/*';
const DOCROOT_FILES = ['.htaccess', 'robots.txt', 'favicon.ico', 'offline.html'];

/** Generated or local-only: never committed in the public layout. */
const GITIGNORE_LINES = [
    '/vendor/',
    '/var/',
    '/public/*',
    '/.env',
    '/' . BACKUP_DIR . '/',
    '/*.pre-public-layout.bak',
];

const USAGE = 'Usage: php convert-to-public-layout.php [--root=<dir>] [--dry-run] [--fix] [--force]'
    . "\n       php convert-to-public-layout.php --check [--root=<dir>]";

/** Exit code of a --dry-run or --check that found blockers (or a --check whose boot failed). */
const EXIT_BLOCKERS = 3;

/** Own code outside packages/ that may build shop paths too (cron scripts, tools). */
const SCAN_SKIP_DIRS = ['vendor', 'var', 'public', 'config', 'node_modules', LEGACY_DIR, BACKUP_DIR, PACKAGES_DIR];

/** The shop's own entry points in public/ (generated, not project code). */
const SHOP_ENTRY_POINTS = '#/(index|widget|getimg|oxseo|health)\.php$#';

/** A file that moves to another directory (config/, public/) breaks every path it builds from its own location. */
const OWN_LOCATION_PATTERN = '#__DIR__|dirname\\(__FILE__\\)#';

/**
 * A path built from the file's own location with a literal: __DIR__ . '/x', dirname(__DIR__[, n]) . '/x',
 * dirname(dirname(__FILE__)) . '/x', __DIR__ . DIRECTORY_SEPARATOR . 'x'; optionally right after require/include
 * or inside file_exists()/is_file()/is_dir()/is_readable() (a guard). Only the literal is ever rewritten. Not resolved:
 * paths built with variables, constants other than DIRECTORY_SEPARATOR, or more than one literal.
 */
const RELATIVE_EXPRESSION = '#(?:(?<require>\b(?:require|include)(?:_once)?\b)\s*\(?\s*'
    . '|(?<guard>\b(?:file_exists|is_file|is_dir|is_readable)\s*\(\s*))?'
    . '(?<base>(?:dirname\(\s*)+(?:__DIR__|__FILE__)(?:\s*(?:,\s*\d+\s*)?\))+|__DIR__)'
    . '\s*\.\s*(?<separator>DIRECTORY_SEPARATOR\s*\.\s*)?(?<quote>[\'"])(?<literal>[^\'"$\\\\]*)\k<quote>#';

/**
 * The shop base path (getShopBasePath(), OX_BASE_PATH, sShopDir) is public/ in the new layout, so paths
 * into the docroot (out/, export/, modules/ through the link) and to the project root (../) still work.
 * conversionReport() adds what the conversion moves to public/.
 */
const DOCROOT_ENTRIES = ['', 'out', 'export', 'modules', '..', '.well-known'];

/** REVIEW groups: kind => [what the code does, the one-line replacement]. */
const REVIEW_KINDS = [
    'bootstrap' => ['requires source/bootstrap.php', 'require <project root>/vendor/o3-shop/shop-ce/source/bootstrap.php'],
    'config' => ['reads source/config.inc.php', 'settings come from .env: Registry::getConfig()->getConfigParam()'],
    'logtmp' => ["writes getShopBasePath().'log|tmp/'", "logs: dirname(OX_LOG_FILE), tmp: getConfigParam('sCompileDir') (both in var/)"],
    'basepath' => ['builds shop code paths from the base path', 'shop code is in vendor/o3-shop/shop-ce/source/ (O3_SOURCE_PATH)'],
    'source' => ['names the source/ directory', 'public/ (docroot), var/ (log, tmp) or vendor/o3-shop/shop-ce/source/ (shop code)'],
    'updir' => ['climbs out with ../../../', 'count the levels again from the new location'],
    'own' => ['builds a path from its own location (__DIR__) that cannot be resolved', 'check it against the new location'],
];

/**
 * Directories below modules/ and views/ that Composer packages were copied to.
 *
 * @param array $installed decoded vendor/composer/installed.json (Composer 1 list or Composer 2 object)
 * @return array{modules: string[], themes: string[]}
 */
function composerTargets(array $installed): array
{
    $targets = ['modules' => [], 'themes' => []];
    foreach ($installed['packages'] ?? $installed as $package) {
        $target = $package['extra']['oxideshop']['target-directory'] ?? null;
        $type = $package['type'] ?? '';
        if ($type === 'oxideshop-module') {
            $targets['modules'][] = trim($target ?? $package['name'], '/');
        } elseif ($type === 'oxideshop-theme' || $type === 'o3shop-theme') {
            $targets['themes'][] = trim($target ?? explode('/', $package['name'])[1], '/');
        }
    }

    return $targets;
}

/**
 * Module service imports are relative to var/generated/; the shop drops imports whose file is gone,
 * so the legacy paths must point at var/modules/ before source/ is renamed.
 */
function rewriteServiceImports(string $yaml): string
{
    return str_replace('../../' . LEGACY_DIR . '/modules/', '../modules/', $yaml);
}

/**
 * Own modules below modules/: directories with a metadata.php that no Composer package was copied to.
 * Anything else that is not Composer's (functions.php, vendormetadata.php, logos) is returned as leftover.
 *
 * @param string[] $composerTargets e.g. ["oe/gdproptin", "o3-shop/tinymce-editor"]
 * @return array{modules: string[], leftovers: string[]} paths relative to modules/
 */
function findOwnModules(string $modulesDir, array $composerTargets): array
{
    $found = ['modules' => [], 'leftovers' => []];
    foreach (entries($modulesDir) as $entry) {
        if (in_array($entry, $composerTargets, true)) {
            continue;
        }
        if (is_file("$modulesDir/$entry/metadata.php")) {
            $found['modules'][] = $entry;
            continue;
        }
        if (!is_dir("$modulesDir/$entry")) {
            $found['leftovers'][] = $entry;
            continue;
        }
        foreach (entries("$modulesDir/$entry") as $child) {
            if (in_array("$entry/$child", $composerTargets, true)) {
                continue;
            }
            $found[is_file("$modulesDir/$entry/$child/metadata.php") ? 'modules' : 'leftovers'][] = "$entry/$child";
        }
    }

    return $found;
}

/**
 * Composer package name for a path: "tronet/troseo" stays, a single directory gets the vendor "local".
 */
function packageName(string $path): string
{
    $parts = explode('/', strtolower(trim($path, '/')), 2);
    if (count($parts) === 1) {
        array_unshift($parts, 'local');
    }

    return implode('/', array_map(
        fn (string $part) => trim((string) preg_replace('/[^a-z0-9_.-]+/', '-', $part), '-'),
        $parts
    ));
}

/**
 * Takes the autoload entries of the root composer.json that point into $legacyPath (e.g.
 * "source/modules/tronet/troseo") out of it and returns them relative to that directory.
 *
 * @return array{0: array, 1: array} [root composer.json without them, the package's autoload section]
 */
function moveAutoload(array $root, string $legacyPath): array
{
    $legacyPath = trim($legacyPath, '/');
    $packageAutoload = [];
    foreach (['autoload', 'autoload-dev'] as $section) {
        foreach ($root[$section] ?? [] as $type => $entries) {
            if (!is_array($entries)) {
                continue;
            }
            foreach ($entries as $key => $paths) {
                $remaining = [];
                foreach ((array) $paths as $path) {
                    $normalized = trim((string) preg_replace('#^\./#', '', (string) $path), '/');
                    if ($normalized !== $legacyPath && !str_starts_with($normalized, "$legacyPath/")) {
                        $remaining[] = $path;
                        continue;
                    }
                    $relative = ltrim(substr($normalized, strlen($legacyPath)), '/');
                    if ($relative !== '' && str_ends_with((string) $path, '/')) {
                        $relative .= '/';
                    }
                    if (is_int($key)) {
                        $packageAutoload[$type][] = $relative;
                    } else {
                        $packageAutoload[$type][$key] = $relative;
                    }
                }
                if ($remaining === []) {
                    unset($root[$section][$type][$key]);
                } else {
                    $root[$section][$type][$key] = is_array($paths) ? $remaining : $remaining[0];
                }
            }
            if (($root[$section][$type] ?? null) === []) {
                unset($root[$section][$type]);
            } elseif (isset($root[$section][$type]) && array_is_list($entries)) {
                $root[$section][$type] = array_values($root[$section][$type]);
            }
        }
        if (($root[$section] ?? null) === []) {
            unset($root[$section]);
        }
    }

    return [$root, $packageAutoload];
}

/**
 * composer.json of an own package: the existing one (if any) completed with type, target directory
 * and the autoload entries taken from the root composer.json.
 */
function packageComposerJson(?array $existing, string $name, string $type, array $autoload, array $oxideshop): array
{
    $package = $existing ?? ['name' => $name];
    $package['type'] ??= $type;
    foreach ($autoload as $autoloadType => $entries) {
        foreach ($entries as $key => $path) {
            if (is_int($key)) {
                $package['autoload'][$autoloadType][] = $path;
            } else {
                $package['autoload'][$autoloadType][$key] ??= $path;
            }
        }
    }
    foreach ($oxideshop as $key => $value) {
        $package['extra']['oxideshop'][$key] ??= $value;
    }

    return $package;
}

/**
 * Root composer.json: public layout, the packages/ path repository and a requirement per own package.
 *
 * @param string[] $packageNames
 */
function updateRootComposer(array $root, array $packageNames): array
{
    $root['extra']['oxideshop']['layout'] = 'public';

    $repositories = $root['repositories'] ?? [];
    $known = array_filter(
        $repositories,
        fn ($repository) => is_array($repository) && ($repository['url'] ?? '') === PACKAGES_REPOSITORY
    );
    if ($packageNames !== [] && $known === []) {
        // first: Composer prefers earlier repositories, and a registry may hold an older copy of an own module
        $repository = ['type' => 'path', 'url' => PACKAGES_REPOSITORY];
        if ($repositories !== [] && !array_is_list($repositories)) {
            $repositories = ['packages' => $repository] + $repositories;
        } else {
            array_unshift($repositories, $repository);
        }
        $root['repositories'] = $repositories;
    }
    foreach ($packageNames as $name) {
        $root['require'][$name] ??= '@dev';
    }

    return $root;
}

/**
 * Adds the missing lines to a .gitignore: everything Composer or the plugin generates stays out of git.
 *
 * @param string[] $extraLines e.g. "!/public/.htaccess" for docroot files you changed
 */
function extendGitignore(string $content, array $extraLines = []): string
{
    $present = array_map(trim(...), explode("\n", $content));
    $missing = array_values(array_diff(array_merge(GITIGNORE_LINES, $extraLines), $present));
    if ($missing === []) {
        return $content;
    }
    $prefix = trim($content) === '' ? '' : rtrim($content, "\n") . "\n\n";

    return $prefix . "# O3-Shop public layout: generated by Composer or local only\n" . implode("\n", $missing) . "\n";
}

/**
 * Files below $path (or $path itself) whose name matches $pattern; vendor/ and node_modules/ inside are skipped.
 *
 * @return string[] absolute paths
 */
function projectFiles(string $path, string $pattern = '/\.php$/'): array
{
    if (is_link($path)) {
        return []; // shortcut: symlinks are neither resolved nor rewritten, follow them once projects link own code
    }
    if (is_file($path)) {
        return preg_match($pattern, basename($path)) ? [$path] : [];
    }
    if (!is_dir($path)) {
        return [];
    }
    $directories = new \RecursiveCallbackFilterIterator(
        new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
        fn (\SplFileInfo $file): bool => !$file->isLink()
            && (!$file->isDir() || !in_array($file->getFilename(), ['vendor', 'node_modules'], true))
    );
    $files = [];
    foreach (new \RecursiveIteratorIterator($directories) as $file) {
        if (preg_match($pattern, $file->getFilename())) {
            $files[] = $file->getPathname();
        }
    }
    sort($files);

    return $files;
}

/**
 * PHP source with comments and docblocks blanked out: same length and newlines, so offsets and line numbers stay valid.
 */
function codeWithoutComments(string $php): string
{
    $code = '';
    foreach (token_get_all($php) as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $code .= is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)
            ? (string) preg_replace('/[^\n]/', ' ', $text)
            : $text;
    }

    return $code;
}

/**
 * Offset ranges of function, closure, arrow function and class bodies: code there does not run when the file is
 * required.
 *
 * @return list<array{0: int, 1: int}>
 */
function bodyRanges(string $php): array
{
    $ranges = [];
    $stack = [];
    $pending = false;
    $previous = null;
    $offset = 0;
    $nesting = 0; // ( [ { depth
    $arrows = []; // open arrow functions: [start offset, nesting at fn]
    foreach (token_get_all($php) as $token) {
        [$id, $text] = is_array($token) ? [$token[0], $token[1]] : [$token, $token];
        // an arrow function's body ends at ; or , on its own level, or where its enclosing bracket closes
        $closes = in_array($id, [')', ']', '}'], true);
        $nesting -= $closes ? 1 : 0;
        while ($arrows !== [] && ($closes && $nesting < end($arrows)[1]
            || in_array($id, [';', ','], true) && $nesting === end($arrows)[1])) {
            $ranges[] = [array_pop($arrows)[0], $offset];
        }
        $nesting += in_array($id, ['(', '[', '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true) ? 1 : 0;
        if ($id === T_FN) {
            $arrows[] = [$offset, $nesting];
        }
        if (in_array($id, [T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true) && $previous !== T_DOUBLE_COLON) {
            $pending = true;
        } elseif ($id === ';') {
            $pending = false;
        } elseif ($id === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
            $stack[] = [$id === '{' && $pending, $offset];
            $pending = false;
        } elseif ($id === '}' && $stack !== []) {
            [$isBody, $start] = array_pop($stack);
            if ($isBody) {
                $ranges[] = [$start, $offset];
            }
        }
        if (!in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            $previous = $id;
        }
        $offset += strlen($text);
    }

    return $ranges;
}

/**
 * Paths a PHP file builds from its own location with a literal (RELATIVE_EXPRESSION), comments skipped.
 *
 * @return list<array{line: int, offset: int, literal: string, suffix: string, separator: bool, expression: string,
 *               up: int, require: ?string, guarded: bool, topLevel: bool}>
 *         offset: of the literal in the file; suffix: what is appended to the directory ('/' + literal with
 *         DIRECTORY_SEPARATOR); up: directory levels above the file's directory; require: 'require', 'include' or
 *         null; guarded: the same path is checked with file_exists()/is_file()/is_dir()/is_readable() in the same
 *         scope (top level, or the same function or class body); topLevel: not inside a function or class body
 */
function relativeExpressions(string $content): array
{
    preg_match_all(
        RELATIVE_EXPRESSION,
        codeWithoutComments($content),
        $matches,
        PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL
    );
    $bodies = bodyRanges($content);
    // the scope of an offset: the start of the innermost body around it, -1 at top level
    $scope = fn (int $at): int => max([-1, ...array_column(
        array_filter($bodies, fn (array $body): bool => $body[0] < $at && $at < $body[1]),
        0
    )]);
    $expressions = [];
    $guards = [];
    $keys = [];
    foreach ($matches as $match) {
        $base = (string) $match['base'][0];
        $separator = $match['separator'][0] !== null;
        $literal = (string) $match['literal'][0];
        $dirnames = substr_count($base, 'dirname(');
        if (!$separator && !str_starts_with($literal, '/') || substr_count($base, ')') !== $dirnames) {
            continue; // __DIR__ . 'x' (no slash) or unbalanced parentheses: not a path we can resolve
        }
        preg_match_all('/,\s*(\d+)/', $base, $levels);
        $up = $dirnames + array_sum(array_map(fn (string $n): int => (int) $n - 1, $levels[1]))
            - (str_contains($base, '__FILE__') ? 1 : 0);
        $suffix = ($separator ? '/' : '') . $literal;
        $start = (int) $match['base'][1];
        $end = $match[0][1] + strlen((string) $match[0][0]);
        $keys[] = $key = $scope($start) . "|$up|$suffix";
        if ($match['guard'][0] !== null) {
            $guards[$key] = true;
        }
        $expressions[] = [
            'line' => substr_count(substr($content, 0, $match[0][1]), "\n") + 1,
            'offset' => (int) $match['literal'][1],
            'literal' => $literal,
            'suffix' => $suffix,
            'separator' => $separator,
            'expression' => substr($content, $start, $end - $start),
            'up' => $up,
            'require' => $match['require'][0] === null ? null : (str_starts_with($match['require'][0], 'require') ? 'require' : 'include'),
            'guarded' => false,
            'topLevel' => $scope($start) === -1,
        ];
    }
    foreach ($expressions as $index => &$expression) {
        $expression['guarded'] = isset($guards[$keys[$index]]);
    }

    return $expressions;
}

/**
 * The move that takes $path along (the most specific one), or null.
 *
 * @param array<array{0:string,1:string}> $moves
 * @return array{0:string,1:string}|null
 */
function moveOf(array $moves, string $path): ?array
{
    $found = null;
    foreach ($moves as $move) {
        if (($path === $move[0] || str_starts_with($path, "$move[0]/")) && strlen($move[0]) > strlen($found[0] ?? '')) {
            $found = $move;
        }
    }

    return $found;
}

/**
 * Where a path of today is after the conversion: moved along with its move, or in the backup if it stays in source/.
 *
 * @param array<array{0:string,1:string}> $moves
 */
function movedPath(string $root, array $moves, string $path): string
{
    $move = moveOf($moves, $path);
    if ($move !== null) {
        return $move[1] . substr($path, strlen($move[0]));
    }
    $source = "$root/" . LEGACY_DIR;

    return str_starts_with("$path/", "$source/") ? "$root/" . BACKUP_DIR . substr($path, strlen($source)) : $path;
}

/**
 * Which path of today will be at $path after the conversion; '' if nothing will be there.
 *
 * @param array<array{0:string,1:string}> $moves
 */
function originalPath(string $root, array $moves, string $path): string
{
    $reverse = moveOf(array_map(fn (array $move): array => [$move[1], $move[0]], $moves), $path);
    if ($reverse !== null) {
        return $reverse[1] . substr($path, strlen($reverse[0]));
    }
    $source = "$root/" . LEGACY_DIR;
    $backup = "$root/" . BACKUP_DIR;
    if (!is_dir($source)) {
        return $path; // nothing converts (--check)
    }
    if (str_starts_with("$path/", "$backup/")) {
        return $source . substr($path, strlen($backup));
    }

    return moveOf($moves, $path) !== null || str_starts_with("$path/", "$source/") ? '' : $path;
}

/**
 * Paths built from a file's own location (RELATIVE_EXPRESSION) that reach another target after the moves, or none
 * at all: the old target is mapped through the moves and compared with what the expression resolves to then.
 * A BLOCKER breaks the bootstrap: an unguarded path (require, include or a value such as define() or an
 * assignment) at top level of a file that runs during it (config/bootstrap.custom.php and what it requires at top
 * level through such literals); composer's project-configuration step boots the shop and dies on it. Guarded paths,
 * code in function, closure or class bodies, and other files are WRONG TARGET. A target that existed before (or whose directory did)
 * gets the corrected expression as fix. Symlinked files are skipped.
 *
 * @param array<array{0:string,1:string}> $moves
 * @param string[]|null $files PHP files to scan, as they are today; default: every PHP file that moves
 * @return list<array{severity: string, file: string, line: int, code: string, was: ?string, now: string,
 *               fix: ?string, expression: string, source: string, path: string, offset: int, literal: string,
 *               replacement: ?string}> file: after the move, relative; source/path: absolute, before/after the move
 */
function relativePathFindings(string $root, array $moves, ?array $files = null): array
{
    $after = fn (string $path): string => movedPath($root, $moves, $path);
    $exists = fn (string $path): bool => ($today = originalPath($root, $moves, $path)) !== '' && file_exists($today);
    $relative = fn (string $path): string => str_starts_with($path, "$root/") ? substr($path, strlen($root) + 1) : $path;
    $ancestor = fn (string $dir, int $up): string => $up > 0 ? dirname($dir, $up) : $dir;
    $backup = "$root/" . BACKUP_DIR;
    $shopSource = "$root/vendor/o3-shop/shop-ce/source";
    $converting = is_dir("$root/" . LEGACY_DIR);
    // --fix rewrites only files below the project root; a required file outside it (shared with other projects) is only reported
    $realRoot = (string) realpath($root);
    $inProject = fn (string $path): bool => str_starts_with((string) realpath($path) . '/', "$realRoot/");

    // what runs during bootstrap: config/bootstrap.custom.php and everything it requires through literals
    $bootstrap = [];
    $queue = [originalPath($root, $moves, "$root/config/bootstrap.custom.php")];
    while (($file = array_shift($queue)) !== null) {
        if (isset($bootstrap[$file]) || !is_file($file) || is_link($file) || str_starts_with($file, "$root/vendor/")) {
            continue;
        }
        $bootstrap[$file] = true;
        foreach (relativeExpressions((string) file_get_contents($file)) as $expression) {
            if ($expression['require'] !== null && $expression['topLevel']) {
                $queue[] = normalizePath($ancestor(dirname($file), $expression['up']) . $expression['suffix']);
            }
        }
    }

    $files ??= array_merge([], ...array_map(fn (array $move): array => projectFiles($move[0]), $moves));
    $findings = [];
    foreach (array_unique(array_merge($files, array_keys($bootstrap))) as $file) {
        $content = (string) file_get_contents($file);
        $lines = explode("\n", $content);
        $newFile = $after($file);
        foreach (relativeExpressions($content) as $expression) {
            $newBase = $ancestor(dirname($newFile), $expression['up']);
            $old = normalizePath($ancestor(dirname($file), $expression['up']) . $expression['suffix']);
            $now = normalizePath($newBase . $expression['suffix']);
            $expected = $after($old);
            $inBackup = str_starts_with("$expected/", "$backup/");
            if ($inBackup && file_exists($shopSource . substr($expected, strlen($backup)))) {
                $expected = $shopSource . substr($expected, strlen($backup)); // a shop file: its copy in vendor/
                $inBackup = false;
            }
            // a guarded path may be missing on purpose (an optional local file)
            $works = $exists($now) || $expression['guarded'] || $expression['require'] === null && $exists(dirname($now));
            // the old target must have existed (legacy source/ held the shop's files); a path that is only built
            // (a log file not written yet) counts if its directory existed and moved along, not if it stays in the
            // backup (an optional local file that never existed)
            $existed = file_exists($old) || str_starts_with($expected, "$shopSource/")
                || $expression['require'] === null && !$expression['guarded'] && !$inBackup && file_exists(dirname($old));
            // still right; or it pointed nowhere before the conversion either (only --check reports that)
            if ($now === $expected ? $works || $converting && !$existed : !$existed) {
                continue;
            }
            $replacement = null;
            if ($now !== $expected && !$inBackup) {
                $replacement = ($expression['separator'] ? '' : '/') . relativePath($newBase, $expected);
                if (str_ends_with($expression['literal'], '/') && !str_ends_with($replacement, '/')) {
                    $replacement .= '/';
                }
            }
            $move = moveOf($moves, $old);
            $where = match (true) {
                $move !== null => 'moved to ' . $relative($move[1]) . (is_dir($move[0]) ? '/' : ''),
                str_starts_with($expected, "$shopSource/") => "the shop's file, in vendor/o3-shop/shop-ce/source/ now",
                $inBackup => 'stays in ' . BACKUP_DIR . '/, which you delete',
                default => 'not moved',
            };
            $findings[] = [
                // field evidence: value paths (not only requires) in bootstrap code broke the boot too
                'severity' => isset($bootstrap[$file]) && $expression['topLevel'] && !$expression['guarded']
                    ? 'BLOCKER' : 'WRONG TARGET',
                'file' => $relative($newFile),
                'line' => $expression['line'],
                'code' => trim($lines[$expression['line'] - 1]),
                'was' => $now === $expected ? null : $relative($old) . "  ($where)",
                'now' => $relative($now) . ($exists($now) ? '' : '  (does not exist)'),
                // the literal ends the expression, right before its closing quote; printed on one line
                'fix' => $replacement === null ? null : (string) preg_replace('/\s+/', ' ', substr_replace(
                    $expression['expression'],
                    $replacement,
                    -1 - strlen($expression['literal']),
                    strlen($expression['literal'])
                )),
                'target' => $expected,
                'expression' => $expression['expression'],
                'source' => $file,
                'path' => $newFile,
                'offset' => $expression['offset'],
                'literal' => $expression['literal'],
                'replacement' => $inProject($file) ? $replacement : null,
            ];
        }
    }

    return $findings;
}

/**
 * Lines in own code that may build paths into the shop, which lives in vendor/ now (heuristic, for review).
 * Comments are skipped, and so are paths RELATIVE_EXPRESSION resolves (relativePathFindings() checks those).
 *
 * @param string[] $docroot first path segments still found below the shop base path (public/)
 * @return list<array{file: string, line: int, kind: string}> file: absolute; kind: a key of REVIEW_KINDS
 */
function findShopPathUsages(string $dir, bool $movesToAnotherDirectory = false, array $docroot = DOCROOT_ENTRIES): array
{
    $hits = [];
    foreach (projectFiles($dir, '/\.(php|tpl|twig)$/') as $path) {
        $content = (string) file_get_contents($path);
        $isPhp = str_ends_with($path, '.php');
        foreach (explode("\n", $isPhp ? codeWithoutComments($content) : $content) as $number => $line) {
            if (!$isPhp && preg_match('#^\s*(//|\#|\*|/\*|\{\*|\{\#)#', $line)) {
                continue;
            }
            $kind = reviewKind($line, $movesToAnotherDirectory, $docroot);
            if ($kind !== null) {
                $hits[] = ['file' => $path, 'line' => $number + 1, 'kind' => $kind];
            }
        }
    }

    return $hits;
}

/**
 * @param string[] $docroot
 * @return string|null a key of REVIEW_KINDS
 */
function reviewKind(string $line, bool $movesToAnotherDirectory, array $docroot): ?string
{
    $line = (string) preg_replace(RELATIVE_EXPRESSION, '', $line);
    if (preg_match('#(?<!shop-ce/source/)\bbootstrap\.php#', $line)) {
        return 'bootstrap';
    }
    if (str_contains($line, 'config.inc.php')) {
        return 'config';
    }
    // a bare base path is fine; one with a suffix that is not in the docroot any more is not
    preg_match_all('#(?:getShopBasePath\(\)|OX_BASE_PATH|[\'"]sShopDir[\'"]\s*\))\s*\.\s*[\'"]/?([^/\'"]*)#', $line, $matches);
    foreach ($matches[1] as $segment) {
        if (!in_array($segment, $docroot, true)) {
            return in_array($segment, ['log', 'tmp'], true) ? 'logtmp' : 'basepath';
        }
    }

    return match (true) {
        (bool) preg_match('#(?<![A-Za-z0-9_])(?<!shop-ce/)source/#', $line) => 'source',
        str_contains($line, '/../../../') => 'updir',
        $movesToAnotherDirectory && preg_match(OWN_LOCATION_PATTERN, $line) => 'own',
        default => null,
    };
}

/**
 * What the conversion breaks, worked out before anything moves; main() uses it for the dry and the real run.
 * REVIEW never repeats a line that is a BLOCKER or WRONG TARGET; its paths are the ones after the move.
 *
 * @param array<array{0:string,1:string}> $moves
 * @return array{findings: list<array<string, mixed>>, review: list<array{file: string, line: int, kind: string}>}
 */
function conversionReport(string $root, array $moves): array
{
    // log/ and tmp/ do not move as a whole, but var/log and var/tmp take their place
    $equivalents = [];
    foreach (['log', 'tmp'] as $dir) {
        if (is_dir("$root/" . LEGACY_DIR . "/$dir")) {
            $equivalents[] = ["$root/" . LEGACY_DIR . "/$dir", "$root/var/$dir"];
        }
    }
    // what moves, and own scripts that stay (cron/, tools/): their paths into source/ break as well
    $files = array_merge([], ...array_map(\O3\PublicLayoutConverter\projectFiles(...), array_merge(
        array_column($moves, 0),
        ownTopLevelDirs($root)
    )));
    $findings = relativePathFindings($root, array_merge($moves, $equivalents), $files);
    $docroot = DOCROOT_ENTRIES;
    foreach ($moves as [, $to]) {
        if (str_starts_with($to, "$root/public/")) {
            $docroot[] = explode('/', substr($to, strlen("$root/public/")))[0];
        }
    }
    $hits = ownCodeOutsidePackages($root, $docroot);
    foreach ($moves as [$from, $to]) {
        $target = substr($to, strlen($root) + 1);
        if (str_starts_with($target, PACKAGES_DIR . '/')) {
            array_push($hits, ...findShopPathUsages($from, false, $docroot));
        } elseif (preg_match('#^(config/|public/[^/]+\.php$)#', $target)) {
            array_push($hits, ...findShopPathUsages($from, true, $docroot));
        }
    }
    $reported = array_flip(array_map(fn (array $finding): string => $finding['source'] . ':' . $finding['line'], $findings));
    $review = [];
    foreach ($hits as $hit) {
        $key = $hit['file'] . ':' . $hit['line'];
        if (!isset($reported[$key])) {
            $review[$key] ??= ['file' => substr(movedPath($root, $moves, $hit['file']), strlen($root) + 1)] + $hit;
        }
    }

    return ['findings' => $findings, 'review' => array_values($review)];
}

/**
 * --check on a converted shop: paths in config/, packages/, own public/*.php and own top-level directories
 * (cron/, tools/) that point nowhere now.
 *
 * @return list<array<string, mixed>> see relativePathFindings()
 */
function checkFindings(string $root): array
{
    $files = array_merge([], ...array_map(
        \O3\PublicLayoutConverter\projectFiles(...),
        ["$root/config", "$root/" . PACKAGES_DIR, ...ownTopLevelDirs($root)]
    ));
    foreach (glob("$root/public/*.php") ?: [] as $script) {
        if (!preg_match(SHOP_ENTRY_POINTS, $script) && !is_link($script)) {
            $files[] = $script;
        }
    }

    return relativePathFindings($root, [], $files);
}

/**
 * Boots the shop like composer's project-configuration step does: a fresh PHP process in $root requires the shop's
 * bootstrap.php, which loads config/bootstrap.custom.php last. Killed after $timeout seconds.
 *
 * @return string|null null if it boots, otherwise the first fatal error (file:line, relative to $root)
 */
function bootShop(string $root, int $timeout = 30): ?string
{
    $bootstrap = "$root/vendor/o3-shop/shop-ce/source/bootstrap.php";
    if (!is_file($bootstrap)) {
        return 'vendor/o3-shop/shop-ce/source/bootstrap.php not found';
    }
    // stdout and stderr into one file (both appending): no pipe can fill up and block the child
    $log = (string) tempnam(sys_get_temp_dir(), 'o3-boot-');
    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'html_errors=0',
            '-r', 'require $argv[1]; echo "\nO3_BOOTED\n";', '--', $bootstrap],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        $root
    );
    if (!is_resource($process)) {
        @unlink($log);

        return 'could not start ' . PHP_BINARY;
    }
    $deadline = microtime(true) + $timeout;
    while (($status = proc_get_status($process))['running'] && microtime(true) < $deadline) {
        usleep(50000);
    }
    if ($status['running']) {
        proc_terminate($process, 9);
        proc_close($process);
        @unlink($log);

        return "boot check timed out after {$timeout} s";
    }
    proc_close($process);
    $output = (string) file_get_contents($log);
    @unlink($log);
    if ($status['exitcode'] === 0 && str_contains($output, 'O3_BOOTED')) {
        return null;
    }
    $lines = array_values(array_filter(array_map(trim(...), explode("\n", $output))));
    $fatal = preg_grep('/(Fatal|Parse) error:/', $lines) ?: [end($lines) ?: "exit code {$status['exitcode']}"];

    return str_replace("$root/", '', (string) reset($fatal));
}

/**
 * Rewrites the literal of every finding that has a fix, in the file at its new place. A file is left alone when
 * its text changed or it would not parse any more.
 *
 * @param array<array-key, array<string, mixed>> $findings
 * @return array<array-key, array<string, mixed>> the findings that were not fixed (keys kept)
 */
function applyFixes(array $findings): array
{
    $byFile = [];
    foreach ($findings as $key => $finding) {
        if ($finding['replacement'] !== null) {
            $byFile[$finding['path']][$key] = $finding;
        }
    }
    foreach ($byFile as $path => $fixes) {
        if (is_link($path) || !is_file($path)) {
            continue;
        }
        $content = (string) file_get_contents($path);
        uasort($fixes, fn (array $a, array $b): int => $b['offset'] <=> $a['offset']); // back to front: offsets stay valid
        foreach ($fixes as $key => $fix) {
            if (substr($content, $fix['offset'], strlen($fix['literal'])) !== $fix['literal']) {
                unset($fixes[$key]);
                continue;
            }
            $content = substr_replace($content, $fix['replacement'], $fix['offset'], strlen($fix['literal']));
        }
        try {
            $parses = token_get_all($content, TOKEN_PARSE) !== [];
        } catch (\ParseError) {
            $parses = false;
        }
        if ($parses && $fixes !== [] && writeKeepingMode($path, $content)) {
            $findings = array_diff_key($findings, $fixes);
        }
    }

    return $findings;
}

/**
 * What --fix rewrites, as - / + lines: each affected line once (all its rewrites applied), multi-line expressions
 * in full.
 *
 * @param array<array<string, mixed>> $findings
 * @return string[]
 */
function fixDiff(array $findings): array
{
    $diff = [];
    foreach (findingsByLine($findings) as $group) {
        $fixes = array_filter($group, fn (array $finding): bool => $finding['replacement'] !== null);
        if ($fixes === []) {
            continue;
        }
        $content = (string) file_get_contents($group[0]['source']);
        $first = $group[0]['line'];
        $last = max(array_map(
            fn (array $fix): int => substr_count(substr($content, 0, $fix['offset'] + strlen($fix['literal'])), "\n") + 1,
            $fixes
        ));
        usort($fixes, fn (array $a, array $b): int => $b['offset'] <=> $a['offset']);
        $changed = $content;
        foreach ($fixes as $fix) {
            $changed = substr_replace($changed, $fix['replacement'], $fix['offset'], strlen($fix['literal']));
        }
        $diff[] = "  {$group[0]['file']}:$first";
        foreach (['-' => $content, '+' => $changed] as $sign => $text) {
            foreach (array_slice(explode("\n", $text), $first - 1, $last - $first + 1) as $line) {
                $diff[] = "    $sign " . trim($line);
            }
        }
    }

    return $diff;
}

/**
 * Findings grouped by file:line, in order: one line with several paths is one entry.
 *
 * @param array<array<string, mixed>> $findings
 * @return array<string, list<array<string, mixed>>>
 */
function findingsByLine(array $findings): array
{
    $groups = [];
    foreach ($findings as $finding) {
        $groups[$finding['file'] . ':' . $finding['line']][] = $finding;
    }

    return $groups;
}

/**
 * Resolves . and .. in an absolute path without touching the filesystem.
 */
function normalizePath(string $path): string
{
    $parts = [];
    foreach (explode('/', $path) as $part) {
        if ($part === '..') {
            array_pop($parts);
        } elseif ($part !== '' && $part !== '.') {
            $parts[] = $part;
        }
    }

    return '/' . implode('/', $parts);
}

/**
 * Pure planning step: what moves where, which files are written, what needs manual work.
 *
 * @param array    $installed  decoded vendor/composer/installed.json
 * @param array    $composer   decoded root composer.json
 * @param string[] $shopSource entries of vendor/o3-shop/shop-ce/source (what the shop itself brings)
 * @param object|null $originalComposer root composer.json decoded without assoc, to keep its empty objects
 * @return array{moves: array<array{0:string,1:string}>, files: array<string,string>, links: array<string,string>,
 *               packages: string[], env: array<string,string>, manual: string[]}
 */
function planConversion(
    string $root,
    array $installed,
    array $composer,
    string $env,
    string $gitignore,
    array $shopSource,
    ?object $originalComposer = null
): array {
    $source = "$root/" . LEGACY_DIR;
    $targets = composerTargets($installed);
    $moves = [];
    $files = [];
    $manual = [];
    $packageNames = [];
    $add = static function (string $from, string $to) use (&$moves, $source, $root): void {
        if (file_exists("$source/$from")) {
            $moves[] = ["$source/$from", "$root/$to"];
        }
    };
    $addPackage = static function (
        string $legacyPath,
        string $name,
        string $type,
        array $oxideshop
    ) use (&$composer, &$files, &$packageNames, &$moves, $root, $source): string {
        $existingFile = "$source/$legacyPath/composer.json";
        $existingJson = is_file($existingFile) ? (string) file_get_contents($existingFile) : '';
        $existing = $existingJson !== '' ? json_decode($existingJson, true) : null;
        $existingObjects = $existingJson !== '' ? json_decode($existingJson) : null;
        [$composer, $autoload] = moveAutoload($composer, LEGACY_DIR . "/$legacyPath");
        $package = packageComposerJson(is_array($existing) ? $existing : null, $name, $type, $autoload, $oxideshop);
        $packageDir = PACKAGES_DIR . '/' . $package['name'];
        $moves[] = ["$source/$legacyPath", "$root/$packageDir"];
        $files["$root/$packageDir/composer.json"] = encodeJson($package, is_object($existingObjects) ? $existingObjects : null);
        $packageNames[] = $package['name'];

        return $packageDir;
    };

    // own modules: the module path stays the target directory, so module ids and configuration do not change
    // var/modules links are created right away (Composer recreates them): the module service imports point into
    // var/modules, and the shop drops imports whose file is missing when it builds its container
    $links = [];
    foreach ($installed['packages'] ?? $installed as $package) {
        if (($package['type'] ?? '') === 'oxideshop-module') {
            $settings = $package['extra']['oxideshop'] ?? [];
            $target = trim($settings['target-directory'] ?? $package['name'], '/');
            $links["$root/var/modules/$target"] = rtrim("$root/vendor/{$package['name']}/" . ($settings['source-directory'] ?? ''), '/');
        }
    }
    $own = findOwnModules("$source/modules", $targets['modules']);
    foreach ($own['modules'] as $module) {
        $packageDir = $addPackage("modules/$module", packageName($module), 'oxideshop-module', ['target-directory' => $module]);
        $links["$root/var/modules/$module"] = "$root/$packageDir";
    }
    foreach ($own['leftovers'] as $leftover) {
        if (file_exists("$root/vendor/o3-shop/shop-ce/source/modules/$leftover")) {
            continue; // ships with the shop (functions.php.dist)
        }
        $manual[] = LEGACY_DIR . "/modules/$leftover: not a module, stays in the backup"
            . ($leftover === 'functions.php' ? ' (move its code into config/bootstrap.custom.php)' : '') . '.';
    }

    // own themes become theme packages; their assets move into the package's out/
    foreach (entries("$source/Application/views") as $theme) {
        if ($theme === 'admin' || in_array($theme, $targets['themes'], true)) {
            foreach (glob("$source/Application/views/$theme/*/cust_lang.php") ?: [] as $file) {
                $manual[] = substr($file, strlen($root) + 1)
                    . ': belongs to a Composer theme copy, move it into a child theme package.';
            }
            continue;
        }
        $packageDir = $addPackage(
            "Application/views/$theme",
            packageName($theme),
            'oxideshop-theme',
            ['target-directory' => $theme, 'assets-directory' => 'out']
        );
        $add("out/$theme", "$packageDir/out");
    }

    // own entries in out/ (not a theme's assets): served from the docroot, so public/out/ (kept in git)
    $ownThemes = array_diff(entries("$source/Application/views"), $targets['themes'], ['admin']);
    $keepInGitOut = [];
    $outHandled = array_merge(['pictures', 'media', 'downloads', 'admin'], $targets['themes'], $ownThemes);
    foreach (array_diff(entries("$source/out"), $outHandled, entries("$root/vendor/o3-shop/shop-ce/source/out")) as $entry) {
        if (str_starts_with($entry, '.')) {
            continue;
        }
        $add("out/$entry", "public/out/$entry");
        $keepInGitOut[] = "!/public/out/$entry";
    }

    // the legacy installer copied the shop's .env template to the project root; an unchanged copy goes into
    // the backup (the public layout has none), an adapted one is the project's and stays
    $envTemplate = "$root/vendor/o3-shop/shop-ce/source/Setup/.env.dist";
    if (is_file("$root/.env.dist") && is_file($envTemplate) && md5_file("$root/.env.dist") === md5_file($envTemplate)) {
        $moves[] = ["$root/.env.dist", "$source/project-root.env.dist"];
    }

    // project files
    $add('bootstrap.custom.php', 'config/bootstrap.custom.php');
    foreach (entries("$source/log") as $entry) {
        $add("log/$entry", "var/log/$entry");
    }
    foreach (['out/pictures', 'out/media', 'out/downloads', 'export', '.well-known'] as $dir) {
        $add($dir, "public/$dir");
    }
    // /public/* ignores public/out as a whole: re-include it and ignore its other entries again
    $keepInGit = $keepInGitOut === [] ? [] : ['!/public/out/', '/public/out/*', ...$keepInGitOut];
    if (is_dir("$source/.well-known")) {
        $keepInGit[] = '!/public/.well-known/'; // domain verification files (Apple Pay, ...)
    }
    foreach (DOCROOT_FILES as $file) {
        $add($file, "public/$file");
        $shopDefault = "$root/vendor/o3-shop/shop-ce/source/$file";
        if (is_file("$source/$file") && (!is_file($shopDefault) || md5_file("$source/$file") !== md5_file($shopDefault))) {
            $keepInGit[] = "!/public/$file";
        }
    }

    // own entries directly in source/: a library package if the root composer.json autoloads from it, otherwise
    // they were served from the docroot and move to public/ (kept in git); old config files stay in the backup
    $handled = [
        'modules', 'out', 'log', 'tmp', 'export', 'cache', 'Setup', '.well-known',
        'bootstrap.custom.php', ...DOCROOT_FILES,
    ];
    foreach (array_diff(entries($source), $shopSource, $handled) as $entry) {
        [, $autoload] = moveAutoload($composer, LEGACY_DIR . "/$entry");
        if ($autoload !== [] && is_dir("$source/$entry")) {
            $addPackage($entry, packageName($entry), 'library', []);
        } elseif (preg_match('/^(cust_)?config\.inc\.php/', $entry)) {
            $manual[] = LEGACY_DIR . "/$entry: old configuration file (settings come from .env), stays in the backup.";
            if (in_array($entry, ['config.inc.php', 'cust_config.inc.php'], true)) {
                foreach (configSettingsNotInEnv("$source/$entry", "$root/vendor/o3-shop/shop-ce/source/Core/config.inc.php") as $finding) {
                    $manual[] = LEGACY_DIR . "/$entry: $finding";
                }
            }
        } else {
            $add($entry, "public/$entry");
            $keepInGit[] = "!/public/$entry";
        }
    }

    foreach (findShopDirDeviations($source, "$root/vendor/o3-shop/shop-ce/source", $targets['themes']) as $path => $kind) {
        foreach ($moves as [$from]) {
            if ("$source/$path" === $from || str_starts_with("$source/$path", "$from/")) {
                continue 2; // moved anyway (e.g. out/<own dir> -> public/out/)
            }
        }
        $hint = match (true) {
            str_starts_with($path, 'Application/views/admin/'), str_starts_with($path, 'out/admin/')
                => 'admin customisation: move it into an admin child theme package (O3SHOP_CONF_ADMINCUSTOMTHEME)',
            $kind === 'changed' => 'a changed shop file (core patch): the shop in vendor/ replaces it',
            default => 'your file inside a shop directory: move it into a package or your project',
        };
        $manual[] = LEGACY_DIR . "/$path: $hint; stays in the backup.";
    }

    // autoload entries that still point into source/ cannot work any more
    foreach (['autoload', 'autoload-dev'] as $section) {
        $entries = $composer[$section] ?? [];
        array_walk_recursive($entries, function ($path) use (&$manual, $section): void {
            if (is_string($path) && preg_match('#^(\./)?' . LEGACY_DIR . '/#', $path)) {
                $manual[] = "composer.json $section: '$path' points into " . LEGACY_DIR . '/, which is gone.';
            }
        });
    }

    $files["$root/composer.json"] = encodeJson(updateRootComposer($composer, $packageNames), $originalComposer);
    $files["$root/.gitignore"] = extendGitignore($gitignore, $keepInGit);

    // only the source/ part changes, so container paths (/var/www/html/source) stay container paths
    $envChanges = [];
    foreach (['O3SHOP_CONF_SHOPDIR' => '/public/', 'O3SHOP_CONF_COMPILEDIR' => '/var/tmp/'] as $key => $replacement) {
        $value = envValue($env, $key);
        $suffix = $key === 'O3SHOP_CONF_SHOPDIR' ? LEGACY_DIR : LEGACY_DIR . '/tmp';
        if ($value !== null && preg_match('#^(.*?)/?' . preg_quote($suffix, '#') . '/?$#', $value, $match)) {
            $envChanges[$key] = $match[1] . $replacement;
        }
    }

    return [
        'moves' => $moves,
        'files' => $files,
        'links' => $links,
        'packages' => $packageNames,
        'env' => $envChanges,
        'manual' => $manual,
    ];
}

function envValue(string $env, string $key): ?string
{
    if (!preg_match('/^' . preg_quote($key, '/') . '=(.*)$/m', $env, $match)) {
        return null;
    }
    $value = trim((string) preg_replace('/\s+#.*$/', '', $match[1]));

    return trim($value, '"\'');
}

/**
 * Files in the shop's own directories of source/ that the shop does not ship ("own") or that differ from it
 * ("changed"). The legacy copy is replaced by the shop in vendor/, so these would silently stay behind.
 * Directories handled elsewhere (modules, logs, caches, uploads, themes) are skipped.
 *
 * @param string[] $composerThemes
 * @return array<string, string> path relative to source/ => "own"|"changed"
 */
function findShopDirDeviations(string $source, string $shopSource, array $composerThemes): array
{
    if (!is_dir($shopSource)) {
        return [];
    }
    $skip = ['modules', 'log', 'tmp', 'cache', 'export', 'Setup', '.well-known', 'out/pictures', 'out/media', 'out/downloads'];
    foreach (entries("$source/Application/views") as $theme) {
        if ($theme !== 'admin') {
            $skip[] = "Application/views/$theme";
            $skip[] = "out/$theme";
        }
    }
    foreach ($composerThemes as $theme) {
        $skip[] = "out/$theme";
    }
    $deviations = [];
    foreach (array_intersect(entries($source), entries($shopSource)) as $entry) {
        if (!is_dir("$source/$entry") || in_array($entry, $skip, true)) {
            continue;
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$source/$entry", \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($source) + 1);
            foreach ($skip as $skipped) {
                if (str_starts_with($path, "$skipped/")) {
                    continue 2;
                }
            }
            if (!is_file("$shopSource/$path")) {
                $deviations[$path] = 'own';
            } elseif (md5_file($file->getPathname()) !== md5_file("$shopSource/$path")) {
                $deviations[$path] = 'changed';
            }
        }
    }
    ksort($deviations);

    return $deviations;
}

/**
 * Settings a project's config.inc.php sets that the shop no longer reads from it (o3-shop/o3-shop#304: only
 * .env counts): custom keys without an .env variable, and keys set to a fixed value other than the default.
 * Only names are returned, never values (the file may hold passwords).
 *
 * @return string[]
 */
function configSettingsNotInEnv(string $projectConfig, string $coreConfig): array
{
    if (!is_file($projectConfig) || !is_file($coreConfig)) {
        return [];
    }
    // core file: $this->key = $o3Env('O3SHOP_CONF_KEY', default[, type]); (may span lines), plus the optional
    // ones only set when given: 'key' => 'O3SHOP_CONF_KEY'
    $coreSource = (string) file_get_contents($coreConfig);
    preg_match_all('/\$this->(\w+)\s*=\s*\$o3Env\(\s*\'(\w+)\'\s*,\s*(.*?)\s*(?:,\s*\'\w+\'\s*)?\);/s', $coreSource, $core, PREG_SET_ORDER);
    $known = [];
    foreach ($core as [, $key, $variable, $default]) {
        $known[$key] = ['variable' => $variable, 'default' => $default];
    }
    preg_match_all('/\'(\w+)\'\s*=>\s*\'(O3SHOP_CONF_\w+)\'/', $coreSource, $optional, PREG_SET_ORDER);
    foreach ($optional as [, $key, $variable]) {
        $known[$key] ??= ['variable' => $variable, 'default' => 'null'];
    }
    preg_match_all('/^\s*\$this->(\w+)\s*=\s*(.*?);/m', (string) file_get_contents($projectConfig), $project, PREG_SET_ORDER);
    $findings = [];
    foreach ($project as [, $key, $value]) {
        if (!isset($known[$key])) {
            $findings[$key] = "setting '$key' is not read any more: set it in .env as O3SHOP_CONF_$key (exact name).";
        } elseif (!preg_match('/\$_ENV|\$_SERVER|getenv\(/', $value)
            && preg_replace('/\s+/', '', $value) !== preg_replace('/\s+/', '', $known[$key]['default'])
        ) {
            $findings[$key] = "setting '$key' has a fixed value there: set it in .env as {$known[$key]['variable']}.";
        }
    }

    return array_values($findings);
}

/**
 * Relative path from directory $from to $to (both absolute).
 */
function relativePath(string $from, string $to): string
{
    $fromParts = explode('/', trim($from, '/'));
    $toParts = explode('/', trim($to, '/'));
    while ($fromParts !== [] && $toParts !== [] && $fromParts[0] === $toParts[0]) {
        array_shift($fromParts);
        array_shift($toParts);
    }

    return implode('/', array_merge(array_fill(0, count($fromParts), '..'), $toParts));
}

/**
 * Names of the own packages in packages/ (for the composer update after the conversion, also on a re-run).
 *
 * @return string[]
 */
function packagesOnDisk(string $root): array
{
    $names = [];
    foreach (glob("$root/" . PACKAGES_DIR . '/*/*/composer.json') ?: [] as $file) {
        $name = json_decode((string) file_get_contents($file), true)['name'] ?? null;
        if (is_string($name)) {
            $names[] = $name;
        }
    }
    sort($names);

    return $names;
}

/** @return string[] */
function entries(string $dir): array
{
    return is_dir($dir) ? array_values(array_diff(scandir($dir) ?: [], ['.', '..'])) : [];
}

/**
 * Decoding as array turned every {} into []: gives back an object wherever $original (decoded without assoc) had one.
 */
function restoreObjects(mixed $data, mixed $original): mixed
{
    if (!is_array($data) || !($original instanceof \stdClass || is_array($original))) {
        return $data;
    }
    foreach ($data as $key => $value) {
        $originalValue = is_array($original) ? ($original[$key] ?? null) : ($original->$key ?? null);
        $data[$key] = restoreObjects($value, $originalValue);
    }

    return $original instanceof \stdClass ? (object) $data : $data;
}

function encodeJson(array $data, ?object $original = null): string
{
    $data = restoreObjects($data, $original);

    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
}

/** Copies the shop's `o3` console into the project root unless it is there. */
function addConsoleEntryPoint(string $root, string $shopRoot): bool
{
    $target = "$root/o3";
    if (file_exists($target) || !is_file("$shopRoot/o3")) {
        return false;
    }

    return copy("$shopRoot/o3", $target) && chmod($target, 0755);
}

function setEnvValues(string $env, array $values): string
{
    foreach ($values as $key => $value) {
        $env = preg_replace('/^' . preg_quote($key, '/') . '=.*$/m', $key . '="' . $value . '"', $env);
    }

    return $env;
}

/**
 * Writes a file; a read-only file you own (e.g. .env, kept read-only on purpose) is made writable for the
 * write and gets its mode back afterwards.
 */
function writeKeepingMode(string $file, string $content): bool
{
    if (@file_put_contents($file, $content) !== false) {
        return true;
    }
    // is_writable() is not reliable (root in a container on a Docker Desktop mount): just try, then chmod and retry
    $mode = is_file($file) ? fileperms($file) & 0777 : null;
    if ($mode === null || !@chmod($file, $mode | 0200)) {
        return false;
    }
    $written = @file_put_contents($file, $content) !== false;
    @chmod($file, $mode);

    return $written;
}

/**
 * Everything the conversion needs to change must be changeable, checked before the first change.
 *
 * @return string[] problems
 */
function preflight(string $root, array $plan, string $envFile, string $servicesFile): array
{
    $problems = [];
    $files = array_keys($plan['files']);
    if ($plan['env'] !== []) {
        $files[] = $envFile;
    }
    $files[] = $servicesFile;
    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        // a real write test (is_writable() lies for root on Docker Desktop mounts); read-only files get
        // u+w for the test and their mode back, like writeKeepingMode() does for the real write
        $handle = @fopen($file, 'a');
        if ($handle === false) {
            $mode = fileperms($file) & 0777;
            if (@chmod($file, $mode | 0200)) {
                $handle = @fopen($file, 'a');
                @chmod($file, $mode);
            }
        }
        if ($handle === false) {
            $problems[] = "$file cannot be written (make it writable for this user, e.g. chmod u+w, or run as its owner)";
        } else {
            fclose($handle);
        }
    }
    $directories = [$root, "$root/" . LEGACY_DIR];
    foreach ($plan['moves'] as [$from]) {
        $directories[] = dirname($from);
    }
    foreach (array_unique($directories) as $directory) {
        $probe = "$directory/.o3-convert-write-test";
        if (is_dir($directory) && (!is_writable($directory) || @file_put_contents($probe, '') === false)) {
            $problems[] = "$directory is not writable (needed to move files out of it)";
        }
        @unlink($probe);
    }

    return $problems;
}

function fail(string $message): void
{
    fwrite(STDERR, "ERROR: $message\n");
    exit(1);
}

function info(string $message): void
{
    fwrite(STDOUT, "$message\n");
}

/**
 * Shop path usages in the project's own top-level directories (cronjobs/, tools/, ...).
 *
 * @param string[] $docroot
 * @return list<array{file: string, line: int, kind: string}>
 */
function ownCodeOutsidePackages(string $root, array $docroot = DOCROOT_ENTRIES): array
{
    $usages = [];
    foreach (ownTopLevelDirs($root) as $dir) {
        array_push($usages, ...findShopPathUsages($dir, false, $docroot));
    }

    return $usages;
}

/**
 * The project's own top-level directories (cronjobs/, tools/, ...), absolute.
 *
 * @return string[]
 */
function ownTopLevelDirs(string $root): array
{
    return array_values(array_map(fn (string $entry): string => "$root/$entry", array_filter(
        entries($root),
        fn (string $entry): bool => is_dir("$root/$entry") && !is_link("$root/$entry") && !str_starts_with($entry, '.')
            && !in_array($entry, SCAN_SKIP_DIRS, true)
    )));
}

/**
 * REVIEW grouped by kind, then WRONG TARGET, then BLOCKER (last, so it is on screen when the run ends), then a
 * one-line summary.
 *
 * @param array<array<string, mixed>> $findings see relativePathFindings()
 * @param list<array{file: string, line: int, kind: string}> $review
 */
function report(array $findings, array $review): void
{
    $groups = [];
    foreach ($review as $hit) {
        $groups[$hit['kind']][$hit['file']][] = $hit['line'];
    }
    if ($groups !== []) {
        info("\nREVIEW: your code may build paths into the shop, which lives in vendor/ now (heuristic):");
    }
    foreach (REVIEW_KINDS as $kind => [$label, $replacement]) {
        if (!isset($groups[$kind])) {
            continue;
        }
        $items = [];
        foreach ($groups[$kind] as $file => $lines) {
            $items[] = "$file:" . implode(',', $lines);
        }
        $count = count(array_merge(...array_values($groups[$kind])));
        info("  $label ($count in " . count($items) . ' file' . (count($items) === 1 ? '' : 's') . "): $replacement");
        info('    ' . wordwrap(implode(', ', $items), 110, "\n    "));
    }
    $titles = [
        'WRONG TARGET' => 'paths built from the file\'s own location that reach another place now (or none)',
        'BLOCKER' => 'breaks the bootstrap (code that runs when config/bootstrap.custom.php is loaded)',
    ];
    $groups = findingsByLine($findings);
    $counts = [];
    foreach ($titles as $severity => $title) {
        // a line is as severe as its most severe path
        $lines = array_filter($groups, fn (array $group): bool => ($severity === 'BLOCKER') === (blockers($group) !== []));
        $counts[$severity] = count($lines);
        if ($lines !== []) {
            info("\n$severity: $title");
        }
        foreach ($lines as $group) {
            info("  {$group[0]['file']}:{$group[0]['line']}: {$group[0]['code']}");
            foreach ($group as $finding) {
                if (count($group) > 1) {
                    info('    ' . preg_replace('/\s+/', ' ', $finding['expression']));
                }
                if ($finding['was'] !== null) {
                    info("    was: {$finding['was']}");
                }
                info("    now: {$finding['now']}");
                info('    fix: ' . ($finding['fix'] ?? 'none known, adjust the path by hand'));
            }
        }
    }
    info(sprintf(
        "\n%d blocker%s, %d wrong target%s, %d to review",
        $counts['BLOCKER'],
        $counts['BLOCKER'] === 1 ? '' : 's',
        $counts['WRONG TARGET'],
        $counts['WRONG TARGET'] === 1 ? '' : 's',
        count($review)
    ));
}

function reportBoot(?string $error, string $note = ''): void
{
    info($error === null
        ? 'Boot check: the shop bootstrap with config/bootstrap.custom.php runs.'
        : "Boot check FAILED: $error$note");
}

/**
 * @param array<array<string, mixed>> $findings
 * @return array<array<string, mixed>>
 */
function blockers(array $findings): array
{
    return array_filter($findings, fn (array $finding): bool => $finding['severity'] === 'BLOCKER');
}

// ---- CLI --------------------------------------------------------------------

function main(array $argv): void
{
    $root = getcwd();
    $options = ['--dry-run' => false, '--check' => false, '--fix' => false, '--force' => false];
    foreach (array_slice($argv, 1) as $arg) {
        if (isset($options[$arg])) {
            $options[$arg] = true;
        } elseif (str_starts_with($arg, '--root=')) {
            $root = substr($arg, strlen('--root='));
        } else {
            fail("Unknown argument: $arg\n" . USAGE);
        }
    }
    ['--dry-run' => $dryRun, '--check' => $check, '--fix' => $fix, '--force' => $force] = $options;
    $root = rtrim((string) realpath($root), '/');
    $relative = fn (string $path) => substr($path, strlen($root) + 1);

    if ($check && ($fix || $force || $dryRun)) {
        fail("--check only reports; it does not combine with --fix, --force or --dry-run.\n" . USAGE);
    }
    if ($check) {
        info("Checking $root (relative paths in config/, packages/, public/*.php; then a boot):");
        $findings = checkFindings($root);
        report($findings, []);
        $boot = bootShop($root);
        reportBoot($boot);
        exit(blockers($findings) === [] && $boot === null ? 0 : EXIT_BLOCKERS);
    }

    if (is_file("$root/public/index.php")) {
        info("Nothing to do: $root/public/index.php exists, the shop already uses the public layout (--check checks it).");
        exit(0);
    }
    foreach (['composer.json', LEGACY_DIR . '/index.php', 'vendor/composer/installed.json'] as $file) {
        if (!file_exists("$root/$file")) {
            fail("Not found: $root/$file\nRun this in the root of a legacy O3-Shop install.");
        }
    }
    // the dry run only reads the install, so it also works before the shop is updated to a supporting release
    if (!file_exists("$root/vendor/o3-shop/shop-ce/dist/public/index.php")) {
        if (!$dryRun) {
            fail('The installed o3-shop/shop-ce does not support the public layout yet. Update it first (--dry-run works without).');
        }
        info("Note: the installed o3-shop/shop-ce does not support the public layout yet; update it before converting.\n");
    }
    if (file_exists("$root/" . BACKUP_DIR)) {
        fail("$root/" . BACKUP_DIR . ' exists from an earlier run. Restore or remove it first.');
    }

    $installed = json_decode((string) file_get_contents("$root/vendor/composer/installed.json"), true);
    $composerJson = (string) file_get_contents("$root/composer.json");
    $composer = json_decode($composerJson, true);
    if (!is_array($installed) || !is_array($composer)) {
        fail('Could not read composer.json or vendor/composer/installed.json.');
    }
    $envFile = "$root/.env";
    $env = is_file($envFile) ? (string) file_get_contents($envFile) : '';
    $gitignore = is_file("$root/.gitignore") ? (string) file_get_contents("$root/.gitignore") : '';

    $plan = planConversion($root, $installed, $composer, $env, $gitignore, entries("$root/vendor/o3-shop/shop-ce/source"), json_decode($composerJson));

    info("Converting $root to the public layout:");
    foreach ($plan['moves'] as [$from, $to]) {
        info('  - move ' . $relative($from) . ' -> ' . $relative($to));
    }
    foreach (array_keys($plan['files']) as $file) {
        info('  - write ' . $relative($file));
    }
    foreach ($plan['env'] as $key => $value) {
        info("  - .env: $key=\"$value\"");
    }
    $servicesFile = "$root/" . GENERATED_SERVICES;
    $services = is_file($servicesFile) ? (string) file_get_contents($servicesFile) : '';
    if (rewriteServiceImports($services) !== $services) {
        info('  - ' . GENERATED_SERVICES . ': module service imports -> ../modules/ (var/modules)');
    }
    info('  - rename ' . LEGACY_DIR . '/ -> ' . BACKUP_DIR . '/');
    foreach ($plan['manual'] as $item) {
        info("  ! manual: $item");
    }

    // worked out before anything moves: it needs the files where they are today
    $report = conversionReport($root, $plan['moves']);
    $unfixedBlockers = array_filter(
        blockers($report['findings']),
        fn (array $finding): bool => !$fix || $finding['replacement'] === null
    );

    if ($dryRun) {
        if (!file_exists("$root/o3")) {
            info('  would add ./o3 (run "php o3 list")');
        }
        $diff = $fix ? fixDiff($report['findings']) : [];
        if ($diff !== []) {
            info("\n--fix would rewrite (after the moves):\n" . implode("\n", $diff));
        }
        info("\n--dry-run: nothing changed.");
        report($report['findings'], $report['review']);
        exit($unfixedBlockers === [] ? 0 : EXIT_BLOCKERS);
    }

    // check everything before the first change: a half-converted shop is worse than none
    $problems = preflight($root, $plan, $envFile, $servicesFile);
    if ($unfixedBlockers !== [] && !$force) {
        report($report['findings'], $report['review']);
        $fixable = array_filter($unfixedBlockers, fn (array $finding): bool => $finding['replacement'] !== null);
        $message = count(findingsByLine($unfixedBlockers)) . ' BLOCKER(s) above break the bootstrap, composer update may fail: '
            . 'fix them in ' . LEGACY_DIR . '/' . ($fixable !== [] ? ', add --fix to rewrite them' : '') . ', or add --force to convert anyway';
        if ($problems === []) {
            fwrite(STDERR, "Nothing was changed. $message.\n");
            exit(EXIT_BLOCKERS);
        }
        $problems[] = $message;
    }
    if ($problems !== []) {
        fail("Nothing was changed. Fix these first:\n  - " . implode("\n  - ", $problems));
    }

    foreach (['composer.json', '.env', '.gitignore'] as $file) {
        $backup = "$root/$file.pre-public-layout.bak";
        if (is_file($backup)) {
            info("  kept the existing backup $file.pre-public-layout.bak (from an earlier run)");
            continue;
        }
        if (is_file("$root/$file") && !copy("$root/$file", $backup)) {
            fail("Could not back up $file.");
        }
    }

    $skipped = [];
    foreach ($plan['moves'] as [$from, $to]) {
        if (file_exists($to)) {
            info('  skipped, target exists: ' . $relative($to));
            $skipped[] = $to;
            continue;
        }
        if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0755, true) || !rename($from, $to)) {
            fail("Could not move $from to $to");
        }
    }

    foreach ($plan['links'] as $link => $target) {
        if (file_exists($link) || is_link($link) || !is_dir($target)) {
            continue;
        }
        if (!is_dir(dirname($link)) && !mkdir(dirname($link), 0755, true) || !symlink(relativePath(dirname($link), $target), $link)) {
            fail("Could not link $link");
        }
    }

    foreach ($plan['files'] as $file => $content) {
        if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0755, true) || !writeKeepingMode($file, $content)) {
            fail("Could not write $file");
        }
    }

    if ($plan['env'] !== [] && !writeKeepingMode($envFile, setEnvValues($env, $plan['env']))) {
        fail("Could not write $envFile");
    }

    if (rewriteServiceImports($services) !== $services && !writeKeepingMode($servicesFile, rewriteServiceImports($services))) {
        fail("Could not write $servicesFile");
    }

    if (addConsoleEntryPoint($root, dirname(__DIR__))) {
        info('Added ./o3: run "php o3 list".');
    }

    if (!rename("$root/" . LEGACY_DIR, "$root/" . BACKUP_DIR)) {
        fail('Could not rename ' . LEGACY_DIR . '/.');
    }

    $findings = $report['findings'];
    foreach ($findings as &$finding) {
        foreach ($skipped as $to) {
            if (str_starts_with($finding['target'] . '/', "$to/")) {
                $finding['replacement'] = null; // that target is not the moved file: leave the path alone
            }
        }
    }
    unset($finding);
    if ($fix) {
        $remaining = applyFixes($findings);
        foreach (array_diff_key($findings, $remaining) as $fixed) {
            info("  fixed {$fixed['file']}:{$fixed['line']}: {$fixed['fix']}");
        }
        $findings = $remaining;
    }

    info("\nDone. Next steps:");
    $packages = packagesOnDisk($root);
    $update = $packages === [] ? 'composer update --lock' : 'composer update ' . implode(' ', $packages);
    info("  1. $update");
    info('     (installs your packages, publishes public/, links themes and modules)');
    info('  2. set the document root to public/ (Apache: Options +FollowSymLinks)');
    info('  3. vendor/bin/o3 cache:clear');
    info('  4. check shop and admin; commit (source/ leaves the repository, packages/ comes in),');
    info('     then delete ' . BACKUP_DIR . '/ and the *.pre-public-layout.bak files;');
    info('     "convert-to-public-layout.php --check" checks the converted shop again at any time');

    report($findings, $report['review']);
    reportBoot(bootShop($root), ' (before the composer update a missing class of your packages is expected)');
    if (blockers($findings) !== []) {
        info("\n" . count(findingsByLine(blockers($findings))) . ' BLOCKER(s) left: the shop will not boot until they are fixed; '
            . 'fix them, then run "convert-to-public-layout.php --check".');
        exit(EXIT_BLOCKERS);
    }
}

// Only run when executed directly (so the functions can be unit-tested via include).
if (isset($argv) && realpath($argv[0]) === realpath(__FILE__)) {
    main($argv);
}
