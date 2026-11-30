<?php

/**
 * Rector refactors method bodies only. OXID 6.4 modules extend core classes and
 * override protected/public methods and properties, so any rule that changes a
 * signature (parameter/return/property types, renamed or removed parameters)
 * would fatal those modules and is skipped below.
 *
 * Run: vendor/bin/rector process --dry-run
 */

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/source/Application',
        __DIR__ . '/source/Core',
        __DIR__ . '/source/Internal',
        __DIR__ . '/source/Setup',
    ])
    ->withSkip([
        __DIR__ . '/source/Application/views',
        // A module override may take the "extra" arguments core passes.
        Rector\Php71\Rector\FuncCall\RemoveExtraParametersRector::class,
    ])
    // Target version follows "require.php" in composer.json.
    ->withPhpSets();
