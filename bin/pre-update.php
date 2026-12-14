#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * O3-Shop pre-update helper — fold the compilation metapackage into the shop root.
 *
 * Background (o3-shop/o3-shop#162, #149):
 * Historically an O3-Shop install's root composer.json only `require`s
 * `o3-shop/shop-metapackage-ce`, and that metapackage carries the full pinned
 * component set (o3-shop/* components, Symfony, Doctrine, …) plus the
 * `replace: oxid-esales/oxideshop-metapackage-ce` lineage marker.
 *
 * We are moving to a self-contained root: the components live directly in the
 * shop root composer.json and the metapackage indirection is dropped. For a
 * *fresh* install the new project template already ships that way; an *existing*
 * install, however, still `require`s the metapackage by name, so a plain
 * `composer update` to the metapackage-free release would no longer resolve.
 *
 * This script bridges that gap. Run it ONCE, before `composer update`, on an
 * existing install. It rewrites the root composer.json to the self-contained
 * shape by inlining the *currently installed* metapackage's `o3-shop/*`
 * components and its `replace` (read from vendor/, so the installed component
 * versions are kept — no versions are hard-coded here), then removes the
 * metapackage self-require. The metapackage's third-party pins (symfony,
 * doctrine, …) are NOT copied: they are a frozen OXID 6.4.3 snapshot that
 * blocks 2.0; shop-ce's own ranges decide those (o3-shop/o3-shop#149).
 * It then pins the `o3-shop/*` entries to the newest 2.x release of
 * o3-shop/o3-shop on Packagist: the newest stable one as soon as one exists,
 * until then the newest beta/RC (o3-shop/o3-shop#162).
 *
 * Safe to re-run: it does nothing when the pins already match that release,
 * and moves them along when a newer one is out.
 *
 * Usage:
 *   php bin/pre-update.php [--root=<dir>] [--dry-run]
 *
 *   --root=<dir>  Shop root that holds composer.json + vendor/ (default: cwd).
 *   --dry-run     Show what would change; write nothing.
 *
 * Exit codes: 0 = done or nothing to do; 1 = error (bad input / metapackage
 * not installed / write failure).
 */

const METAPACKAGE = 'o3-shop/shop-metapackage-ce';
const PROJECT_VERSIONS_URL = 'https://repo.packagist.org/p2/o3-shop/o3-shop.json';

/**
 * Fold a metapackage's dependency set into a root composer manifest.
 *
 * Pure transformation so it can be unit-tested without touching the filesystem.
 * Only `o3-shop/*` requires move over; the metapackage's pins win on conflict
 * (it is the compilation), the root's own other requires stay untouched, and
 * the metapackage self-require is always dropped.
 *
 * @param array $root        decoded root composer.json
 * @param array $metapackage decoded metapackage composer.json
 * @return array{0: array, 1: array{require:int, replace:int}} new root + counts
 */
function foldMetapackageIntoRoot(array $root, array $metapackage): array
{
    $require = $root['require'] ?? [];
    unset($require[METAPACKAGE]);

    $addedRequire = 0;
    foreach (($metapackage['require'] ?? []) as $package => $constraint) {
        if ($package === METAPACKAGE || strpos($package, 'o3-shop/') !== 0) {
            continue; // never re-introduce the metapackage; no third-party pins
        }
        $require[$package] = $constraint;
        $addedRequire++;
    }

    $replace = $root['replace'] ?? [];
    $addedReplace = 0;
    foreach (($metapackage['replace'] ?? []) as $package => $constraint) {
        $replace[$package] = $constraint;
        $addedReplace++;
    }

    $root['require'] = $require;
    if ($replace !== []) {
        $root['replace'] = $replace;
    }

    return [$root, ['require' => $addedRequire, 'replace' => $addedReplace]];
}

/**
 * Decode a composer.json file, aborting with a clear message on failure.
 */
/**
 * Packagist p2 lists versions minified: each entry only holds the keys that
 * differ from the entry before it ("__unset" drops one).
 */
function expandMinified(array $versions): array
{
    $expanded = [];
    $current = [];
    foreach ($versions as $version) {
        foreach ($version as $key => $value) {
            if ($value === '__unset') {
                unset($current[$key]);
            } else {
                $current[$key] = $value;
            }
        }
        $expanded[] = $current;
    }
    return $expanded;
}

/** Newest 2.x stable release if one exists, otherwise the newest 2.x beta/RC; null if neither. */
function newestProjectRelease(array $minifiedVersions): ?array
{
    $stable = null;
    $preRelease = null;
    foreach (expandMinified($minifiedVersions) as $version) {
        $normalized = $version['version_normalized'] ?? '';
        if (!preg_match('/^2\.\d+\.\d+\.\d+(-(?:alpha|beta|RC)\d*)?$/i', $normalized, $match)) {
            continue; // other majors and dev branches
        }
        if (isset($match[1])) {
            if ($preRelease === null || version_compare($normalized, $preRelease['version_normalized'], '>')) {
                $preRelease = $version;
            }
        } elseif ($stable === null || version_compare($normalized, $stable['version_normalized'], '>')) {
            $stable = $version;
        }
    }
    return $stable ?? $preRelease;
}

/**
 * Sets every o3-shop/* require of $release in the root, raises the root's
 * existing o3-shop/* require-dev entries, and loosens minimum-stability for a
 * pre-release. Other requirements stay as they are.
 */
function pinToRelease(array $root, array $release): array
{
    foreach (['require', 'require-dev'] as $section) {
        foreach (($release[$section] ?? []) as $package => $constraint) {
            if (strpos($package, 'o3-shop/') !== 0) {
                continue;
            }
            if ($section === 'require' || isset($root[$section][$package])) {
                $root[$section][$package] = $constraint;
            }
        }
    }

    if (preg_match('/-(alpha|beta|RC)/i', $release['version_normalized'], $match)) {
        $order = ['dev' => 0, 'alpha' => 1, 'beta' => 2, 'rc' => 3, 'stable' => 4];
        $needed = strtolower($match[1]);
        if (($order[strtolower($root['minimum-stability'] ?? 'stable')] ?? 4) > $order[$needed]) {
            $root['minimum-stability'] = $needed === 'rc' ? 'RC' : $needed;
            $root['prefer-stable'] = true;
        }
    }

    return $root;
}

function fetchProjectVersions(): array
{
    $json = @file_get_contents(PROJECT_VERSIONS_URL);
    $data = $json === false ? null : json_decode($json, true);
    $versions = $data['packages']['o3-shop/o3-shop'] ?? null;
    if (!is_array($versions)) {
        fail('Could not read the o3-shop/o3-shop releases from ' . PROJECT_VERSIONS_URL);
    }
    return $versions;
}

function loadComposerJson(string $path): array
{
    if (!is_file($path)) {
        fail("Not found: $path");
    }
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data)) {
        fail("Invalid JSON: $path (" . json_last_error_msg() . ')');
    }
    return $data;
}

/**
 * Encode a composer manifest the way Composer itself writes it:
 * 4-space indent, unescaped slashes/unicode, trailing newline.
 */
function encodeComposerJson(array $data): string
{
    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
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
            fail("Unknown argument: $arg\nUsage: php bin/pre-update.php [--root=<dir>] [--dry-run]");
        }
    }

    $rootFile = rtrim($root, '/') . '/composer.json';
    $metaFile = rtrim($root, '/') . '/vendor/' . METAPACKAGE . '/composer.json';

    $rootData = loadComposerJson($rootFile);
    $newRoot = $rootData;

    if (isset($rootData['require'][METAPACKAGE])) {
        if (!is_file($metaFile)) {
            fail(
                "'" . METAPACKAGE . "' is required but not installed at:\n  $metaFile\n"
                . "Run 'composer install' first so the exact pinned set can be read from vendor/."
            );
        }
        [$newRoot, $counts] = foldMetapackageIntoRoot($rootData, loadComposerJson($metaFile));
        info('Folding ' . METAPACKAGE . ' into ' . $rootFile . ':');
        info("  - remove require '" . METAPACKAGE . "'");
        info("  - inline {$counts['require']} o3-shop/* component pins from the metapackage (third-party pins are dropped)");
        info("  - add {$counts['replace']} replace entr" . ($counts['replace'] === 1 ? 'y' : 'ies'));
    }

    $release = newestProjectRelease(fetchProjectVersions());
    if ($release === null) {
        fail('No 2.x release of o3-shop/o3-shop found on Packagist.');
    }
    $pinned = pinToRelease($newRoot, $release);
    info("Pinning the o3-shop/* components to o3-shop/o3-shop {$release['version']}:");
    foreach (['require', 'require-dev'] as $section) {
        foreach (($pinned[$section] ?? []) as $package => $constraint) {
            $before = $rootData[$section][$package] ?? null;
            if ($before !== $constraint && strpos($package, 'o3-shop/') === 0) {
                info("  - $section $package: " . ($before ?? '(new)') . " -> $constraint");
            }
        }
    }
    $newRoot = $pinned;

    if ($newRoot === $rootData) {
        info("Nothing to do: $rootFile already matches o3-shop/o3-shop {$release['version']}.");
        exit(0);
    }

    if ($dryRun) {
        info("\n--dry-run: no files written. Resulting composer.json would be:\n");
        info(encodeComposerJson($newRoot));
        exit(0);
    }

    $backup = $rootFile . '.pre-update.bak';
    if (is_file($backup)) {
        $backup = $rootFile . '.pre-update.' . date('YmdHis') . '.bak'; // keep the first, original backup
    }
    if (!copy($rootFile, $backup)) {
        fail("Could not write backup: $backup");
    }
    if (file_put_contents($rootFile, encodeComposerJson($newRoot)) === false) {
        fail("Could not write: $rootFile");
    }

    info("\nDone. Backup written to " . basename($backup) . '.');
    info('Next step: run  composer update -W  to install that release.');
}

// Only run when executed directly (so the functions can be unit-tested via include).
if (isset($argv) && realpath($argv[0]) === realpath(__FILE__)) {
    main($argv);
}
