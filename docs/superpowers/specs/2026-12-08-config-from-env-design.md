# Configuration from `.env` only (o3-shop/o3-shop#304)

## Intent

2.0 drops the project-level `source/config.inc.php`. Every configuration value
comes from `.env`, and the admin security check looks at `.env` permissions.
Today `config.inc.php.dist` is already a thin layer over `.env` plus ~28 fixed
defaults; shops copy and edit it, so configuration lives in two places.

## Decisions (Nick, 2026-12-08)

- The config file moves into the core package where nobody edits it:
  `source/Core/config.inc.php`. The composer plugin never copies `Core/**` into
  the project (`blacklist-filter`), so in an installed shop it exists only in
  `vendor/o3-shop/shop-ce/source/Core/`.
- It reads **every** value from `.env` (`O3SHOP_CONF_*`), with a default when
  the variable is missing. `.env.example` lists every variable with its default.
- The admin warns if `.env` is not readable or is writable by the web server.

## Approaches considered

1. **Core include file (chosen).** Same `$this->x = …` include format as today,
   so `ConfigFile`, `Config::_loadVarsFromFile()`, `BootstrapConfigFileReader`
   and shop-facts' `ConfigFile` keep their loading mechanics; only the path
   changes. Smallest change, stays compatible with OXID 6.4 modules.
2. A new config class with typed getters. Cleaner API, but every reader of
   `ConfigFile` and shop-facts would change; a 3.0 topic.
3. Keep `source/config.inc.php` as a deprecated override. Rejected: Nick wants
   every value from `.env`.

## Design

- `source/Core/config.inc.php` (from `config.inc.php.dist`):
  - loads `.env` from the project root
    (`\Composer\InstalledVersions::getRootPackage()['install_path']`) with
    `safeLoad()`, so a missing `.env` does not throw;
  - every one of the 46 values reads `O3SHOP_CONF_<NAME>` (name without the
    type prefix, upper case, e.g. `aRobots` -> `O3SHOP_CONF_ROBOTS`). Existing
    variable names stay. Lists are comma-separated; empty list -> today's
    default (`array()` or `null`). Booleans/ints are cast. `dbDriverOptions`
    is JSON;
  - required DB/URL/path values default to today's setup placeholders
    (`<dbHost>` …), so an unconfigured shop still redirects to setup
    (`DatabaseProvider::isDatabaseConfigured()` checks for `<`);
  - the timezone becomes `O3SHOP_CONF_TIMEZONE` (default `Europe/Berlin`).
- `ConfigFile::__construct($fileName = null)` always loads the core file; the
  argument is ignored (callers and OXID 6.4 modules that pass
  `…/config.inc.php` keep working). `setFile()` is unchanged.
- `Config::_loadVarsFromFile()`, `bootstrap.php` (`BootstrapConfigFileReader`,
  the "config missing" error, the `ConfigFile` registry entry),
  `EditionSelector`, `ModuleVariablesLocator`, `ShopIdCalculator`,
  `BasicContext::getConfigFilePath()`, `health.php` and migration
  `Version20260715090000` use the core file.
- `cust_config.inc.php` is no longer loaded.
- Permission checks: `NavigationController` (admin start warning) and
  `SystemRequirements::checkServerPermissions()` check `.env` (admin: readable
  and not writable; setup: writable, setup writes the DB settings there).
  Language strings reworded.
- Legacy warning: while `source/config.inc.php` or `source/cust_config.inc.php`
  exists, the admin start page says the file is no longer read and its values
  belong in `.env`.
- Removed: `source/config.inc.php.dist`, `bin/import-env`, setup writing
  `config.inc.php`, the copy in `docker/entrypoint.sh`, the CI copies
  (`code-quality.yml`, `setup-shop` action, migration-e2e scripts),
  `/source/config.inc.php` in `.gitignore`.
- `.env.example` and `source/Setup/.env.dist` list every variable with its
  default. CHANGELOG notes the BC break; `UPGRADE-2.0-BETA.md` gets a step.

## Other packages

- **shop-facts** (`Facts\Config\ConfigFile`) looks for
  `source/config.inc.php` itself. PR on `b-2.0`: load the core file
  (`vendor/o3-shop/shop-ce/source/Core/config.inc.php`, or
  `source/Core/config.inc.php` when shop-ce is the root). shop-ce's lock then
  needs a shop-facts version that has it (a new tag; Nick decides).
- **shop-composer-plugin** creates `config.inc.php` from the `.dist` file on
  install. PR on `b-2.0`: stop doing that.
- **testing-library** passes a path to `ConfigFile`, which is now ignored; no
  change needed.

## Non-goals

- No typed config API, no change to how DB-stored settings override file values.
- No automatic migration of values from an old `config.inc.php` into `.env`.
