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
 * It lists what needs your attention: files changed inside Composer copies, files it cannot place,
 * and code in your packages that builds paths into the shop (OX_BASE_PATH, source/, ...).
 *
 * Usage (in the shop root, with a backup of files and database):
 *   php vendor/o3-shop/shop-ce/bin/convert-to-public-layout.php [--root=<dir>] [--dry-run]
 * then run the composer update it prints, point the document root at public/ and clear the cache.
 *
 * Exit codes: 0 = done or nothing to do; 1 = error.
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

/** Patterns in own code that build paths into the shop, which now lives in vendor/. */
const PATH_PATTERN = '#OX_BASE_PATH|getShopBasePath\\(|INSTALLATION_ROOT_PATH|sShopDir|(?<![A-Za-z0-9_])source/|/\.\./\.\./\.\./|bootstrap\.php#';

/** Own code outside packages/ that may build shop paths too (cron scripts, tools). */
const SCAN_SKIP_DIRS = ['vendor', 'var', 'public', 'config', 'node_modules', 'tests', LEGACY_DIR, BACKUP_DIR, PACKAGES_DIR];

/** A file that moves to another directory (config/, public/) breaks every path it builds from its own location. */
const OWN_LOCATION_PATTERN = '#__DIR__|dirname\\(__FILE__\\)#';

/**
 * The shop base path (getShopBasePath(), OX_BASE_PATH, sShopDir) is public/ in the new layout, so paths
 * into the docroot (out/, export/, modules/ through the link) and to the project root (../) still work.
 */
const STILL_VALID_FROM_BASE_PATH = '#(getShopBasePath\(\)|OX_BASE_PATH|[\'"]sShopDir[\'"]\))\s*\.\s*[\'"]/?(out/|export|modules/|\.\./)#';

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
    $present = array_map('trim', explode("\n", $content));
    $missing = array_values(array_diff(array_merge(GITIGNORE_LINES, $extraLines), $present));
    if ($missing === []) {
        return $content;
    }
    $prefix = trim($content) === '' ? '' : rtrim($content, "\n") . "\n\n";

    return $prefix . "# O3-Shop public layout: generated by Composer or local only\n" . implode("\n", $missing) . "\n";
}

/**
 * Lines in own code that build paths into the shop; they break now that the shop lives in vendor/.
 *
 * @return string[] "path:line: code"
 */
function findShopPathUsages(string $dir, string $root, bool $movesToAnotherDirectory = false): array
{
    $hits = [];
    if (!file_exists($dir)) {
        return $hits;
    }
    $files = is_dir($dir)
        ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS))
        : [new \SplFileInfo($dir)];
    foreach ($files as $file) {
        if (!preg_match('/\.(php|tpl|twig)$/', $file->getFilename())) {
            continue;
        }
        foreach (file($file->getPathname()) ?: [] as $number => $line) {
            if (preg_match(STILL_VALID_FROM_BASE_PATH, $line)) {
                continue;
            }
            if (preg_match(PATH_PATTERN, $line) || $movesToAnotherDirectory && preg_match(OWN_LOCATION_PATTERN, $line)) {
                $hits[] = substr($file->getPathname(), strlen($root) + 1) . ':' . ($number + 1) . ': ' . trim($line);
            }
        }
    }

    return $hits;
}

/**
 * Relative paths (__DIR__ . '/...') in moved files that reach another target after the move, e.g. a file that
 * moves one level deeper or away from a neighbour it requires. Only targets that exist today count.
 *
 * @param array<array{0:string,1:string}> $moves
 * @return string[] "path:line: code (pointed to X, now to Y)", path as it is after the move
 */
function findBrokenRelativePaths(string $root, array $moves): array
{
    $source = "$root/" . LEGACY_DIR;
    usort($moves, fn (array $a, array $b): int => strlen($b[0]) <=> strlen($a[0])); // nested moves win
    $after = function (string $path) use ($moves, $source, $root): string {
        foreach ($moves as [$from, $to]) {
            if ($path === $from || str_starts_with($path, "$from/")) {
                return $to . substr($path, strlen($from));
            }
        }

        return str_starts_with("$path/", "$source/") ? "$root/" . BACKUP_DIR . substr($path, strlen($source)) : $path;
    };
    $relative = fn (string $path): string => $path === $root ? '.' : (str_starts_with($path, "$root/") ? substr($path, strlen($root) + 1) : $path);
    $hits = [];
    foreach ($moves as [$from]) {
        $files = is_dir($from)
            ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS))
            : (is_file($from) ? [new \SplFileInfo($from)] : []);
        foreach ($files as $file) {
            if (!str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            $path = $file->getPathname();
            $newDir = dirname($after($path));
            foreach (file($path) ?: [] as $number => $line) {
                preg_match_all('#__DIR__\s*\.\s*[\'"](/[^\'"]*)[\'"]#', $line, $matches);
                foreach ($matches[1] as $linkPath) {
                    $target = normalizePath(dirname($path) . $linkPath);
                    $now = normalizePath($newDir . $linkPath);
                    if (file_exists($target) && $now !== normalizePath($after($target))) {
                        $hits[] = $relative($after($path)) . ':' . ($number + 1) . ': ' . trim($line)
                            . ' (pointed to ' . $relative($target) . ', now to ' . $relative($now) . ')';
                    }
                }
            }
        }
    }

    return array_values(array_unique($hits));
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
 * @return array{moves: array<array{0:string,1:string}>, files: array<string,string>, packages: string[],
 *               env: array<string,string>, manual: string[]}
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
 * @return string[]
 */
function ownCodeOutsidePackages(string $root): array
{
    $usages = [];
    foreach (entries($root) as $entry) {
        if (is_dir("$root/$entry") && !str_starts_with($entry, '.') && !in_array($entry, SCAN_SKIP_DIRS, true)) {
            array_push($usages, ...findShopPathUsages("$root/$entry", $root));
        }
    }

    return $usages;
}

/**
 * @param string[] $usages
 */
function reportPathUsages(array $usages): void
{
    if ($usages === []) {
        return;
    }
    info("\n  ! Your code builds paths into the shop, which now lives in vendor/ (check these):");
    foreach ($usages as $usage) {
        info("    $usage");
    }
}

/**
 * @param string[] $brokenPaths
 */
function reportBrokenPaths(array $brokenPaths): void
{
    if ($brokenPaths === []) {
        return;
    }
    info("\n  ! Moved files whose relative paths now reach another target (fix these):");
    foreach ($brokenPaths as $line) {
        info("    $line");
    }
}

// ---- CLI --------------------------------------------------------------------

function main(array $argv): void
{
    $root = getcwd();
    $dryRun = false;
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--dry-run') {
            $dryRun = true;
        } elseif (str_starts_with($arg, '--root=')) {
            $root = substr($arg, strlen('--root='));
        } else {
            fail("Unknown argument: $arg\nUsage: php convert-to-public-layout.php [--root=<dir>] [--dry-run]");
        }
    }
    $root = rtrim((string) realpath($root), '/');
    $relative = fn (string $path) => substr($path, strlen($root) + 1);

    if (is_file("$root/public/index.php")) {
        info("Nothing to do: $root/public/index.php exists, the shop already uses the public layout.");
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

    // own code that moves one level deeper into packages/ (source/tronet -> packages/local/tronet)
    $brokenPaths = findBrokenRelativePaths($root, array_values(array_filter(
        $plan['moves'],
        fn (array $move): bool => str_starts_with($relative($move[1]), PACKAGES_DIR . '/')
    )));

    if ($dryRun) {
        reportBrokenPaths($brokenPaths);
        $usages = ownCodeOutsidePackages($root);
        foreach ($plan['moves'] as [$from, $to]) {
            if (str_starts_with($relative($to), PACKAGES_DIR . '/')) {
                array_push($usages, ...findShopPathUsages($from, $root));
            } elseif (preg_match('#^(config/|public/[^/]+\.php$)#', $relative($to))) {
                array_push($usages, ...findShopPathUsages($from, $root, true));
            }
        }
        reportPathUsages($usages);
        if (!file_exists("$root/o3")) {
            info('  would add ./o3 (run "php o3 list")');
        }
        info("\n--dry-run: nothing changed.");
        exit(0);
    }

    // check everything before the first change: a half-converted shop is worse than none
    $problems = preflight($root, $plan, $envFile, $servicesFile);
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

    foreach ($plan['moves'] as [$from, $to]) {
        if (file_exists($to)) {
            info('  skipped, target exists: ' . $relative($to));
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

    $usages = array_merge(
        findShopPathUsages("$root/" . PACKAGES_DIR, $root),
        findShopPathUsages("$root/config", $root, true),
        ownCodeOutsidePackages($root)
    );
    foreach (glob("$root/public/*.php") ?: [] as $script) {
        if (!preg_match('#/(index|widget|getimg|oxseo|health)\.php$#', $script)) { // the shop's own entry points
            array_push($usages, ...findShopPathUsages($script, $root, true));
        }
    }
    reportBrokenPaths($brokenPaths);
    reportPathUsages($usages);

    info("\nDone. Next steps:");
    $packages = packagesOnDisk($root);
    $update = $packages === [] ? 'composer update --lock' : 'composer update ' . implode(' ', $packages);
    info("  1. $update");
    info('     (installs your packages, publishes public/, links themes and modules)');
    info('  2. set the document root to public/ (Apache: Options +FollowSymLinks)');
    info('  3. vendor/bin/oe-console oe:cache:clear');
    info('  4. check shop and admin; commit (source/ leaves the repository, packages/ comes in),');
    info('     then delete ' . BACKUP_DIR . '/ and the *.pre-public-layout.bak files');
}

// Only run when executed directly (so the functions can be unit-tested via include).
if (isset($argv) && realpath($argv[0]) === realpath(__FILE__)) {
    main($argv);
}
