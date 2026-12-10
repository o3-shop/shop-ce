# `php o3`: a console that works without a running shop

## Goal

Maintaining a shop from the command line should be as easy as `php artisan` in Laravel.
Today `vendor/bin/oe-console` boots the whole shop (`bootstrap.php`, DI container, shop
services) before it can even print `list`, so a fresh, broken or not-yet-configured shop
has no usable CLI. `php o3` fixes that and adds generators and maintenance commands.

## Scope of this cut

1. The `php o3` entry point with a lazy core (no shop, no database for `list`, `help`,
   `make:*`, `shop:*`).
2. Short command names; the old `oe:*` names stay as hidden aliases.
3. `make:module`, `make:theme`, `make:lang`.
4. `shop:update`, `shop:doctor`.

Out of scope (follow-up issues): `shop:install` (replaces `bin/o3-setup`),
`make:controller` / `make:command` inside a module, an interactive wizard.

## 1. Entry point

- `o3` in the project root, next to `composer.json`: a few lines that require
  `vendor/autoload.php` and run `OxidEsales\EshopCommunity\Internal\Framework\Console\O3Application`.
- shop-composer-plugin copies `o3` into the project root on install/update (like the
  other project files); `bin/convert-to-public-layout.php` adds it to converted projects.
  In the shop-ce repository itself `o3` is committed in the root.
- `vendor/bin/oe-console` stays and runs the same application, so existing scripts,
  CI jobs and OXID 6.4 documentation keep working.
- The process loads only the Composer autoloader and `.env`
  (`ConfigFile::getEnvFilePath()`, `safeLoad()`). No `bootstrap.php`, no container, no
  database connection.

## 2. Two kinds of commands

### Light commands

`make:*`, `shop:doctor`, `shop:update`. They live in
`source/Internal/Framework/Console/Tooling/` and are registered directly on the
application (not via the DI container). They receive a `ProjectPaths` value object
(project root, shop source path, layout, `.env` path) and must not use `Registry`,
`oxNew`, the container or the database. Exception: `shop:doctor`'s database check,
which opens one PDO connection from the `.env` credentials.

### Shop commands

Every `console.command` service: the core ones and those of modules. They are provided
by `ShopCommandLoader` (Symfony `CommandLoaderInterface`):

- `has()` / `getNames()` answer from the command cache `var/console-commands.php`
  (`[name => ['description' => …, 'aliases' => […], 'hidden' => bool]]`). It is written
  in `ContainerFactory::initializeContainer()` right after `$this->cache->put()`, and
  deleted in `resetContainer()` / cache invalidation, so it never drifts from the
  compiled container (module activation already resets the container).
- `get($name)` boots the shop: `--shop-id` handling as today, `bootstrap.php`, container,
  and returns the real service.
- No cache yet (first run, cleared `var/`): `getNames()` tries to boot the shop once to
  build it. If booting fails, `list` shows the light commands and one line
  `⚠ Shop commands unavailable: <exception message>. Run "php o3 shop:doctor".`
  No stack trace. Running a shop command in that state prints the same line, exit 1.
- Symfony `LazyCommand` wrappers carry name/description/aliases so `list` and `help`
  never instantiate a shop command.

## 3. Names

Core commands get short names; the `oe:*` names become hidden aliases on the same
`console.command` tag (`alias` attribute), so both run:

| New | Old (hidden alias) |
|---|---|
| `module:activate`, `module:deactivate`, `module:install-configuration`, `module:uninstall-configuration`, `module:apply-configuration`, `module:rebuild-configuration`, `module:refresh-settings`, `module:check-compat` | `oe:module:*` |
| `theme:activate`, `theme:deactivate`, `theme:list` | `oe:theme:*` |
| `cache:clear` | `oe:cache:clear` |
| `migrate:status`, `migrate:verify` | `oe:migrate:*` |
| `user:create`, `user:change-password` | `oe:user:*` |
| `template:check` | `o3:check-templates` |

Module commands keep their own names.

## 4. Generators

All generators write a package to `packages/<vendor>/<name>/`, then:

1. add the path repository `{"type": "path", "url": "packages/*/*"}` to the root
   `composer.json` if it is missing;
2. run `composer require <vendor>/<name>:@dev` (skipped with `--no-require`);
3. print the next step.

They refuse to overwrite an existing target directory. Package names are validated
against Composer's name rules before anything is written.

In the legacy `source/` layout the generators still work; they warn once that Composer
copies the package into `source/` (changes then need `composer update <pkg>`) and point
to `convert-to-public-layout.php`.

### `make:module <vendor>/<name>`

Options: `--namespace` (default `Vendor\Name` in StudlyCase), `--title`, `--no-require`.

```
packages/acme/hello/
  composer.json        type oxideshop-module, psr-4 Acme\Hello\ => src/,
                       extra.oxideshop.target-directory acme/hello
  metadata.php         metadataVersion 2.1, id acme_hello, title, version 1.0.0
  services.yaml        empty services block with _defaults autowire
  src/
  Application/translations/de/acme_hello_lang.php
  Application/translations/en/acme_hello_lang.php
  views/admin/de/acme_hello_admin_lang.php
  views/admin/en/acme_hello_admin_lang.php
  README.md
```

Next step printed: `php o3 module:activate acme_hello`.

### `make:theme <vendor>/<name>`

Options: `--parent` (default `o3-theme`), `--title`, `--no-require`.

Child theme package (type `oxideshop-theme`): `theme.php` with `parentTheme`, `tpl/`,
`out/`, `de/cust_lang.php`, `en/cust_lang.php`, `README.md`. Next step:
`php o3 theme:activate <id>`.

### `make:lang <code>`

Options: `--from` (default `en`), `--no-require`.

A language pack is a module package `packages/local/lang-<code>/` (id `lang_<code>`).
It contains copies of the `--from` language's shop translations
(`Application/translations/<code>/`), admin translations (`views/admin/<code>/`) and
active-theme translations, with the `charset` entry kept as UTF-8. Next steps printed:
activate the module, then add the language in Admin → Master Settings → Languages.
The command does not write the language list itself (that needs the database).

## 5. `shop:update`

Options: `--dry-run`, `--no-composer`.

Steps, each printed with ✔ / ✖; stops at the first failure and shows that step's output:

1. `shop:doctor` (in process; aborts on any ✖).
2. `composer update --no-interaction` (the `composer` on `PATH`, else `composer.phar` in
   the project root; skipped with `--no-composer`).
3. `php o3 migrate`, `php o3 views:generate`, `php o3 cache:clear`, each as a
   subprocess (`symfony/process`) so they run on the freshly updated code, not the
   classes already loaded before step 2.

`migrate` and `views:generate` are thin wrappers registered as shop commands around
`oe-eshop-db_migrate migrations:migrate` and `oe-eshop-db_views_generate`.

`--dry-run` prints the steps and runs only step 1.

## 6. `shop:doctor`

Each check is one class implementing `DoctorCheck` (`name()`, `run(ProjectPaths): CheckResult`
with status ok/warn/fail and one message). Exit 1 on any fail.

| Check | Fail | Warn |
|---|---|---|
| PHP | version < 8.2, missing pdo_mysql/gd/intl/mbstring/json/curl | |
| `.env` | missing or unreadable; a required `O3SHOP_CONF_*` empty or still a `<placeholder>` | writable for the current user (web server should only read it); leftover `config.inc.php` / `cust_config.inc.php` |
| Database | not reachable with the `.env` credentials (3 s timeout) | |
| Directories | `var/`, compile dir, `out/pictures`, `out/media`, `export/` not writable | |
| Layout | | legacy `source/` layout: hint to `convert-to-public-layout.php` |

The `.env` and permission logic reuses `NavigationController::getConfigurationWarnings()`
where it already exists, moved to a shared helper both call.

## 7. Testing

- `ShopCommandLoader`: cache present, cache missing and boot succeeds, boot fails
  (light commands still listed, warning line, exit 1 for a shop command).
- Generators: run into a temporary project directory; assert the file tree, decoded
  `composer.json`, `php -l` on every PHP file; the Composer runner is an interface,
  faked in tests.
- Doctor checks: one unit test per check.
- `shop:update`: step runner with a fake process runner (order, stop on failure,
  `--dry-run`).
- Integration: with no database reachable, `php o3 list` and
  `php o3 make:module acme/hello --no-require` exit 0; `php o3 oe:cache:clear` still
  resolves through the alias.

## Compatibility

- No signature changes to existing public/protected methods (OXID 6.4 modules).
- `oe-console` and every `oe:*` name keep working.
- Modules that register `console.command` services work unchanged; they appear in the
  command cache after the next container compile.
