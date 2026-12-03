---
name: module-compat-check
description: oe:module:check-compat internals and gotchas (never autoload module classes, fixture modules under tests/)
type: project
---
- `oe:module:check-compat` (b-2.0) parses modules with nikic/php-parser (a `require` dependency for that reason); analysers in `source/Internal/Framework/Module/Compatibility/Analyser/`, tagged `oxid.module.compatibility_analyser`.
- Never call `class_exists($name)` with autoload on a name that may be a module class: the shop's ModuleAutoload builds the extension chain and loads module code (the fatal the check exists to find). `ClassLocator` asks Composer's `findFile()` instead.
- Fixture modules live in `tests/Unit/Internal/Framework/Module/Compatibility/Fixtures/`; a fixture file named `*Test.php` would be collected by PHPUnit, and the Fixtures dir is excluded in `.php-cs-fixer.dist.php` because cs-fixer would modernise the 1.x-style code (`Foo $x = null` → `?Foo $x = null`) the tests depend on.
- Compare class types with `ClassLocator::isA()` (resolves 1.x aliases, null for missing classes), never `ReflectionClass::isSubclassOf()` (throws on a missing class).
- To check real modules without a composer install, their missing vendor deps are reported as missing classes (expected, not a false positive).
