#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * O3-Shop: convert an install from the legacy source/ layout to the public layout.
 *
 * Legacy layout: Composer copies the shop, its themes and its modules into source/, which is
 * docroot, code, config and log directory at once. Public layout: shop, themes and modules stay
 * in vendor/; the project keeps only public/ (docroot), config/, var/, modules/ and themes/.
 *
 * This script moves everything that belongs to the project out of source/:
 *   - bootstrap.custom.php                                        -> config/
 *   - log/                                                        -> var/log/
 *   - out/pictures, out/media, out/downloads, export/             -> public/
 *   - .htaccess, robots.txt, favicon.ico, offline.html            -> public/ (your edits are kept)
 *   - modules that were not installed by Composer                 -> modules/
 *   - themes that were not installed by Composer (+ their out/)   -> themes/ (+ public/out/)
 *   - modules/.gitignore, themes/.gitignore: ignore the Composer links, un-ignore the moved own entries
 * sets "extra.oxideshop.layout": "public" in composer.json, points .env at public/ and var/tmp/,
 * rewrites the module service imports in var/generated/generated_services.yaml to modules/,
 * and renames source/ to source.pre-public-layout/ (nothing is deleted).
 * Files you changed inside the Composer copies (e.g. cust_lang.php in a Composer theme) cannot
 * move into vendor/; they are listed so you can move them to a child theme or module.
 *
 * Usage (in the shop root, with a backup of files and database):
 *   php vendor/o3-shop/shop-ce/bin/convert-to-public-layout.php [--root=<dir>] [--dry-run]
 * then
 *   composer install           # publishes public/, links themes and modules
 *   point the web server's document root at public/ (FollowSymLinks)
 *   vendor/bin/oe-console oe:cache:clear
 *
 * Exit codes: 0 = done or nothing to do; 1 = error.
 */

namespace O3\PublicLayoutConverter;

const LEGACY_DIR = 'source';
const BACKUP_DIR = 'source.pre-public-layout';
const GENERATED_SERVICES = 'var/generated/generated_services.yaml';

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
 * Module services are imported relative to var/generated/; the shop drops imports whose file is gone,
 * so the legacy paths must point at modules/ before source/ is renamed.
 */
function rewriteServiceImports(string $yaml): string
{
    return str_replace('../../' . LEGACY_DIR . '/modules/', '../../modules/', $yaml);
}

/**
 * Pure planning step: what moves where, which .env values change, what needs manual work.
 *
 * @return array{moves: array<array{0:string,1:string}>, env: array<string,string>, manual: string[],
 *                gitignore: array{modules: string[], themes: string[]}}
 */
function planConversion(string $root, array $targets, string $env): array
{
    $source = "$root/" . LEGACY_DIR;
    $moves = [];
    $add = static function (string $from, string $to) use (&$moves, $source, $root): void {
        if (file_exists("$source/$from")) {
            $moves[] = ["$source/$from", "$root/$to"];
        }
    };

    // config.inc.php and cust_config.inc.php are no longer read (settings come from .env) and stay in the backup
    $add('bootstrap.custom.php', 'config/bootstrap.custom.php');
    foreach (entries("$source/log") as $entry) {
        $add("log/$entry", "var/log/$entry");
    }
    foreach (['out/pictures', 'out/media', 'out/downloads', 'export'] as $dir) {
        $add($dir, "public/$dir");
    }
    foreach (['.htaccess', 'robots.txt', 'favicon.ico', 'offline.html'] as $file) {
        $add($file, "public/$file");
    }

    $ownModules = customEntries("$source/modules", $targets['modules']);
    foreach ($ownModules as $entry) {
        $add("modules/$entry", "modules/$entry");
    }

    $manual = [];
    $ownThemes = [];
    foreach (entries("$source/Application/views") as $theme) {
        $composerOwned = $theme === 'admin' || in_array($theme, $targets['themes'], true);
        if (!$composerOwned) {
            $ownThemes[] = $theme;
            $add("Application/views/$theme", "themes/$theme");
            $add("out/$theme", "public/out/$theme");
            continue;
        }
        foreach (glob("$source/Application/views/$theme/*/cust_lang.php") ?: [] as $file) {
            $manual[] = substr($file, strlen($root) + 1)
                . ': belongs to a Composer theme copy, move it into a child theme (themes/<child>/<lang>/).';
        }
    }

    $envChanges = [];
    if (preg_match('/^O3SHOP_CONF_SHOPDIR=.*$/m', $env)) {
        $envChanges['O3SHOP_CONF_SHOPDIR'] = "$root/public/";
    }
    if (preg_match('/^O3SHOP_CONF_COMPILEDIR=["\']?(.*?)["\']?\s*$/m', $env, $match)
        && (str_starts_with($match[1], "$source/") || str_starts_with($match[1], LEGACY_DIR . '/'))
    ) {
        $envChanges['O3SHOP_CONF_COMPILEDIR'] = "$root/var/tmp/";
    }

    return [
        'moves' => $moves,
        'env' => $envChanges,
        'manual' => $manual,
        'gitignore' => [
            'modules' => unignoreLines(array_map(
                fn (string $entry) => is_dir("$source/modules/$entry") ? "$entry/" : $entry,
                $ownModules
            )),
            'themes' => unignoreLines(array_map(fn (string $theme) => "$theme/", $ownThemes)),
        ],
    ];
}

/**
 * modules/.gitignore and themes/.gitignore ignore everything at the top level (/*): these lines let your own
 * entries back in. An entry one level down (oe/mymodule next to Composer modules in oe/) needs its parent
 * re-included and the rest of the parent ignored again.
 *
 * @param string[] $entries paths relative to modules/ or themes/, directories with a trailing slash,
 *                          e.g. ["acme/", "oe/mymodule/", "functions.php"]
 * @return string[]
 */
function unignoreLines(array $entries): array
{
    $lines = [];
    foreach ($entries as $entry) {
        $parts = explode('/', rtrim($entry, '/'), 2);
        if (count($parts) === 2) {
            array_push($lines, "!/{$parts[0]}/", "/{$parts[0]}/*");
        }
        $lines[] = '!/' . $entry;
    }

    return array_values(array_unique($lines));
}

/**
 * Adds the lines missing from a .gitignore, creating it from shop-ce's template first.
 */
function extendGitignore(string $file, string $template, array $lines): string
{
    $content = is_file($file) ? (string) file_get_contents($file) : (string) @file_get_contents($template);
    $present = array_map('trim', explode("\n", $content));
    $missing = array_diff($lines, $present);
    if ($missing === []) {
        return $content;
    }

    return rtrim($content, "\n") . "\n# own entries (convert-to-public-layout.php)\n" . implode("\n", $missing) . "\n";
}

/**
 * Entries below modules/ that do not belong to a Composer module. A first-level directory that only
 * holds vendor subdirectories (e.g. modules/oe/) is split per module.
 *
 * @param string[] $composerTargets e.g. ["oe/gdproptin", "o3-shop/tinymce-editor"]
 * @return string[] paths relative to the modules directory
 */
function customEntries(string $modulesDir, array $composerTargets): array
{
    $custom = [];
    foreach (entries($modulesDir) as $entry) {
        if (in_array($entry, $composerTargets, true)) {
            continue;
        }
        $isVendorDir = (bool) array_filter($composerTargets, fn ($target) => str_starts_with($target, "$entry/"));
        if (!$isVendorDir) {
            $custom[] = $entry;
            continue;
        }
        foreach (entries("$modulesDir/$entry") as $child) {
            if (!in_array("$entry/$child", $composerTargets, true)) {
                $custom[] = "$entry/$child";
            }
        }
    }

    return $custom;
}

/** @return string[] */
function entries(string $dir): array
{
    return is_dir($dir) ? array_values(array_diff(scandir($dir) ?: [], ['.', '..'])) : [];
}

function setEnvValues(string $env, array $values): string
{
    foreach ($values as $key => $value) {
        $env = preg_replace('/^' . preg_quote($key, '/') . '=.*$/m', $key . '="' . $value . '"', $env);
    }

    return $env;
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
            fail("Unknown argument: $arg\nUsage: php convert-to-public-layout.php [--root=<dir>] [--dry-run]");
        }
    }
    $root = rtrim((string) realpath($root), '/');

    if (is_file("$root/public/index.php")) {
        info("Nothing to do: $root/public/index.php exists, the shop already uses the public layout.");
        exit(0);
    }
    foreach (['composer.json', LEGACY_DIR . '/index.php', 'vendor/composer/installed.json', 'vendor/o3-shop/shop-ce/dist/public/index.php'] as $required) {
        if (!file_exists("$root/$required")) {
            fail("Not found: $root/$required\nRun this in the root of a legacy O3-Shop install whose shop-ce supports the public layout.");
        }
    }
    if (file_exists("$root/" . BACKUP_DIR)) {
        fail("$root/" . BACKUP_DIR . ' exists from an earlier run. Restore or remove it first.');
    }

    $installed = json_decode((string) file_get_contents("$root/vendor/composer/installed.json"), true);
    $composer = json_decode((string) file_get_contents("$root/composer.json"), true);
    if (!is_array($installed) || !is_array($composer)) {
        fail('Could not read composer.json or vendor/composer/installed.json.');
    }
    $envFile = "$root/.env";
    $env = is_file($envFile) ? (string) file_get_contents($envFile) : '';

    $plan = planConversion($root, composerTargets($installed), $env);

    info("Converting $root to the public layout:");
    info('  - composer.json: set extra.oxideshop.layout = "public"');
    foreach ($plan['moves'] as [$from, $to]) {
        info('  - move ' . substr($from, strlen($root) + 1) . ' -> ' . substr($to, strlen($root) + 1));
    }
    foreach ($plan['env'] as $key => $value) {
        info("  - .env: $key=\"$value\"");
    }
    $servicesFile = "$root/" . GENERATED_SERVICES;
    $services = is_file($servicesFile) ? (string) file_get_contents($servicesFile) : '';
    if (rewriteServiceImports($services) !== $services) {
        info('  - ' . GENERATED_SERVICES . ': module service imports -> ../../modules/');
    }
    info('  - rename ' . LEGACY_DIR . '/ -> ' . BACKUP_DIR . '/');
    foreach ($plan['gitignore'] as $dir => $lines) {
        if ($lines !== []) {
            info("  - $dir/.gitignore: keep your own entries in git: " . implode(' ', $lines));
        }
    }
    foreach ($plan['manual'] as $item) {
        info("  ! manual: $item");
    }

    if ($dryRun) {
        info("\n--dry-run: nothing changed.");
        exit(0);
    }

    $composer['extra']['oxideshop']['layout'] = 'public';
    $json = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    if (!copy("$root/composer.json", "$root/composer.json.pre-public-layout.bak")
        || file_put_contents("$root/composer.json", $json) === false
    ) {
        fail('Could not update composer.json.');
    }

    foreach ($plan['moves'] as [$from, $to]) {
        if (file_exists($to)) {
            info('  skipped, target exists: ' . substr($to, strlen($root) + 1));
            continue;
        }
        if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0755, true) || !rename($from, $to)) {
            fail("Could not move $from to $to");
        }
    }

    foreach ($plan['gitignore'] as $dir => $lines) {
        $template = "$root/vendor/o3-shop/shop-ce/dist/$dir/.gitignore";
        if (!is_dir("$root/$dir")) {
            mkdir("$root/$dir", 0755, true);
        }
        if (file_put_contents("$root/$dir/.gitignore", extendGitignore("$root/$dir/.gitignore", $template, $lines)) === false) {
            fail("Could not write $root/$dir/.gitignore");
        }
    }

    if ($plan['env'] !== []) {
        copy($envFile, "$envFile.pre-public-layout.bak");
        if (file_put_contents($envFile, setEnvValues($env, $plan['env'])) === false) {
            fail("Could not write $envFile");
        }
    }

    if (rewriteServiceImports($services) !== $services
        && file_put_contents($servicesFile, rewriteServiceImports($services)) === false
    ) {
        fail("Could not write $servicesFile");
    }

    if (!rename("$root/" . LEGACY_DIR, "$root/" . BACKUP_DIR)) {
        fail('Could not rename ' . LEGACY_DIR . '/.');
    }

    info("\nDone. Next steps:");
    info('  1. composer install           (publishes public/, links themes and modules)');
    info('  2. set the document root to public/ (Apache: Options +FollowSymLinks)');
    info('  3. vendor/bin/oe-console oe:cache:clear');
    info('  4. check shop and admin, then delete ' . BACKUP_DIR . '/ and the *.pre-public-layout.bak files');
}

// Only run when executed directly (so the functions can be unit-tested via include).
if (isset($argv) && realpath($argv[0]) === realpath(__FILE__)) {
    main($argv);
}
