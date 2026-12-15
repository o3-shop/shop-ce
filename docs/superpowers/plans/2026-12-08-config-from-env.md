# Configuration from `.env` only — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remove the project-level `source/config.inc.php`; load all configuration from `.env` through a core-only config file.

**Architecture:** `config.inc.php.dist` becomes `source/Core/config.inc.php` (vendor-only), reading every value from `O3SHOP_CONF_*` with defaults. Every loader points at it via `ConfigFile::getCoreConfigFilePath()`; `.env` permission checks use `ConfigFile::getEnvFilePath()`.

**Tech Stack:** PHP 8.2+, vlucas/phpdotenv, Composer 2 runtime API, PHPUnit 9.

**Spec:** `docs/superpowers/specs/2026-12-08-config-from-env-design.md`

## Global Constraints

- 2.x keeps OXID 6.4 module compatibility: no signature changes on public/protected methods; `ConfigFile` API stays.
- Env names: `O3SHOP_CONF_` + var name without type prefix, upper case; existing names unchanged.
- Unconfigured shop: DB/URL/path defaults are the setup placeholders (`<dbHost>`, …).
- All commands via `./docker.sh` / the shop container, never on the host.

## Review Focus

- `.env` missing entirely (fresh install): no exception, setup redirect still works → test in Task 1.
- Env value `0` / `""` for a boolean or int must not fall back to the default → test in Task 1.
- Empty list variable (`O3SHOP_CONF_ROBOTSEXCEPT=""`) → today's default (`[]`), not `['']` → test in Task 1.
- OXID 6.4 module calling `new ConfigFile(getShopBasePath() . '/config.inc.php')` with no such file → still gets the values → test in Task 1.
- Old `source/config.inc.php` left after upgrade: ignored, admin warns → test in Task 3.

---

### Task 1: Core config file and `ConfigFile`

**Files:**
- Create: `source/Core/config.inc.php` (moved from `source/config.inc.php.dist`, which is deleted)
- Modify: `source/Core/ConfigFile.php`
- Test: `tests/Unit/Core/OxConfigFileTest.php`

**Interfaces:**
- Produces: `ConfigFile::__construct($fileName = null)` (argument ignored, loads the core file); `public static function getCoreConfigFilePath(): string` (`__DIR__ . '/config.inc.php'`); `public static function getEnvFilePath(): string` (project root from `\Composer\InstalledVersions::getRootPackage()['install_path']` + `.env`).

- [ ] Tests: `testLoadsCoreFileWhenPassedPathDoesNotExist`, `testMissingEnvVariableFallsBackToDefault` (`aRobots` contains `googlebot`, `iBasketReservationCleanPerRequest === 200`), `testFalsyEnvValueIsKept` (`O3SHOP_CONF_SHOWUPDATEVIEWS=0` → `false`), `testCommaListIsSplitAndEmptyListIsDefault` (`O3SHOP_CONF_ALLOWEDUPLOADTYPES="jpg, png"` → `['jpg','png']`; `O3SHOP_CONF_ROBOTSEXCEPT=""` → `[]`), `testUnconfiguredDatabaseKeepsPlaceholder` (no `O3SHOP_CONF_DBHOST` → `'<dbHost>'`). Set/unset env via `$_ENV` + `putenv` in the test; restore in `tearDown`.
- [ ] Run `./docker.sh test --fast tests/Unit/Core/OxConfigFileTest.php` → FAIL.
- [ ] Implement: env reader in the core file reads `$_ENV`, then `getenv()`; `safeLoad()`; casts per type prefix (`bl` bool via `FILTER_VALIDATE_BOOLEAN`, `i` int, `a` comma list, `dbDriverOptions` JSON); `O3SHOP_CONF_TIMEZONE` default `Europe/Berlin`.
- [ ] Run the test → PASS. Commit.

### Task 2: Loaders use the core file

**Files:** `source/bootstrap.php`, `source/Core/Config.php` (`_loadVarsFromFile`, drop `_loadCustomConfig` call and body to a no-op kept for BC), `source/Core/Edition/EditionSelector.php`, `source/Core/Module/ModuleVariablesLocator.php`, `source/Core/ShopIdCalculator.php`, `source/Core/DatabaseProvider.php` (message text), `source/Internal/Transition/Utility/BasicContext.php`, `source/health.php`, `source/migration/data/Version20260715090000.php`, `source/Core/SystemRequirements.php` (ConfigFile construction only).

- [ ] `bootstrap.php`: require autoload before the debug check; `BootstrapConfigFileReader` includes `ConfigFile::getCoreConfigFilePath()`; drop the "config file missing" branch; registry `ConfigFile` built without a path.
- [ ] `getConfigFilePath()` returns `ConfigFile::getCoreConfigFilePath()`; `health.php` checks `.env` readability instead.
- [ ] Update tests that build `config.inc.php` paths (`tests/Unit/Core/ConfigTest.php`, `EditionSelectorTest.php`, `DatabaseTest.php`, `ShopStateServiceTest.php`) to the new behaviour.
- [ ] Run `./docker.sh test` → PASS. Commit.

### Task 3: `.env` permission checks and legacy warning

**Files:** `NavigationController.php`, `SystemRequirements::checkServerPermissions()`, `source/Setup/Controller.php` (`blWritableConfig` → `.env`), admin/setup lang files (`SETUP_CONFIGPERMISSIONS_WARNING`, new `LEGACY_CONFIG_FILE_WARNING`).

- [ ] Tests: admin warns when `.env` writable; warns when `source/config.inc.php` exists (`LEGACY_CONFIG_FILE_WARNING`); `checkServerPermissions()` returns `0` for a writable `.env` in admin, `0` for a read-only `.env` in setup.
- [ ] Implement, run tests → PASS. Commit.

### Task 4: Setup, Docker, CI, docs

**Files:** `source/Setup/Utilities.php` + `Setup.php` (stop writing/reading `config.inc.php`), `bin/import-env` (delete), `docker/entrypoint.sh`, `.github/workflows/code-quality.yml`, `.github/actions/setup-shop/action.yml`, `tests/Migration/e2e/*.sh`, `.gitignore`, `.env.example`, `source/Setup/.env.dist`, `CHANGELOG.md`, `UPGRADE-2.0-BETA.md`, Setup unit tests.

- [ ] `.env.example` / `.env.dist`: every variable with its default (commented when it equals the code default).
- [ ] Run `./docker.sh test-all` → PASS. Commit.

### Task 5: shop-facts and shop-composer-plugin

- [ ] shop-facts `b-2.0`: `ConfigFile` default path = shop-ce core file (`vendor/o3-shop/shop-ce/source/Core/config.inc.php`, or `source/Core/config.inc.php` when shop-ce is the root). PR.
- [ ] shop-composer-plugin `b-2.0`: stop copying `config.inc.php.dist`. PR.
- [ ] shop-ce lock needs the new shop-facts: ask Nick for a shop-facts tag.
