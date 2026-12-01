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
        // These change property declarations or return types, which modules redeclare
        // or override (fatal at compile time).
        Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector::class,
        Rector\Php81\Rector\Property\ReadOnlyPropertyRector::class,
        Rector\Php82\Rector\Class_\ReadOnlyClassRector::class,
        Rector\TypeDeclaration\Rector\ClassMethod\ReturnNeverTypeRector::class,
        Rector\Php80\Rector\Class_\StringableForToStringRector::class,
        // Misses a caught exception kept for a later rethrow (Basket::addToBasket()).
        Rector\Php80\Rector\Catch_\RemoveUnusedVariableInCatchRector::class,
        // The BC alias map names deprecated classes as strings on purpose.
        Rector\Php55\Rector\String_\StringClassNameToClassConstantRector::class => [
            __DIR__ . '/source/Core/Autoload/BackwardsCompatibilityClassMap.php',
        ],
    ])
    // Target version follows "require.php" in composer.json.
    ->withPhpSets();
