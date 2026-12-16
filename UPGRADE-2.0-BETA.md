# Updating O3-Shop 1.7 to 2.0 beta

> Beta: test on a copy of your shop, never on production.

## Requirements

- PHP 8.2 or newer
- A backup of the database and the shop directory

## Steps

Run everything in the shop root (the directory with `composer.json` and `vendor/`).

1. Switch `composer.json` to 2.0. `pre-update.php` removes the metapackage
   (2.0 no longer has `o3-shop/shop-metapackage-ce`), and pins every `o3-shop/*`
   package to the newest 2.0 release: the newest beta/RC while 2.0 is in beta,
   the stable release as soon as there is one. It sets `minimum-stability` for a
   beta, raises `o3-shop/testing-library` and `o3-shop/shop-ide-helper` in
   `require-dev`, and keeps your own packages. Use the 2.0 version of the script:
   the one shipped with 1.7.3 also copies the old Symfony/Doctrine pins, which
   block 2.0. Run it again later to move to the next beta.

   ```bash
   curl -fsSLo pre-update.php https://raw.githubusercontent.com/o3-shop/shop-ce/b-2.0/bin/pre-update.php
   php pre-update.php --dry-run   # shows the changes
   php pre-update.php
   rm pre-update.php
   ```

   An exact `phpunit/phpunit` pin of your own (e.g. `8.5.57`) in `require-dev`
   blocks `o3-shop/testing-library` 2.x, which needs PHPUnit 9.6: remove it.

2. Update the packages, run the migrations, regenerate the views, and clear the cache:

   ```bash
   composer update --no-interaction
   vendor/bin/oe-eshop-db_migrate migrations:migrate
   vendor/bin/oe-eshop-db_views_generate
   vendor/bin/o3 cache:clear
   ```

3. From `v2.0.0-beta3` on, `source/config.inc.php` and
   `cust_config.inc.php` are no longer read: move every value you changed
   there to an `O3SHOP_CONF_*` variable in `.env` (`vendor/o3-shop/shop-ce/.env.example` lists them
   all with their defaults), then delete both files. A setting without a
   listed variable (e.g. one a module reads, such as `toscaUrl`) is set with
   its exact name after the prefix: `O3SHOP_CONF_toscaUrl="…"`. The type
   follows the OXID prefix (`bl…` bool, `i…` int, `a…` comma list or JSON).
   Make `.env` readable but not writable for the web server.

4. Check the storefront, the admin, and that your modules are still active.

`vendor/bin/o3` (or `php o3` where the project has the file) is the new console. It works
without a database: `php o3 shop:doctor` checks the setup, `php o3 shop:update` runs step 3
in one go, `php o3 make:module acme/hello` creates a module package. The old
`oe-console` and `oe:*` command names keep working.

## Optional: move to the public layout

From `v2.0.0-beta3` on, a shop can keep the shop itself, its
themes and its Composer modules in `vendor/`. Composer then no longer copies
them to `source/`. Your own modules, themes and libraries become Composer
packages in `packages/`, inside your repository. Everything else outside
`vendor/` is generated or local:

| Path | Content | In git |
|---|---|---|
| `composer.json`, `composer.lock` | Your shop's packages | yes |
| `packages/` | Your own modules, themes and libraries | yes |
| `config/` | `bootstrap.custom.php`, if you use one | yes |
| `.env` | Database, URLs, paths and all other settings | no |
| `public/` | Document root: entry points, `.htaccess`, `out/` (pictures, media, theme assets), `export/` | no (only files you changed) |
| `var/` | Logs (`var/log`), compiled templates (`var/tmp`), module configuration, and the links Composer creates to modules and themes (`var/modules`, `var/themes`) | no |

New installations use this layout. An updated shop keeps `source/` until you
convert it. Do steps 1 to 5 first, so the shop runs on 2.0 and its settings
are in `.env`, then:

1. See what the converter will do. It changes nothing with `--dry-run`:

   ```bash
   php vendor/o3-shop/shop-ce/bin/convert-to-public-layout.php --dry-run
   ```

   Your own code moves into packages. The module path stays the same, so
   module ids, settings and activation do not change:

   - every module in `source/modules` that Composer did not install moves to
     `packages/<vendor>/<module>/`;
   - every own theme moves to `packages/local/<theme>/`, its assets from
     `source/out/<theme>` to the theme's `out/`;
   - every own directory directly in `source/` that your `composer.json`
     autoloads from (a shared library) moves to `packages/local/<dir>/`.

   Each package gets a `composer.json` (an existing one is kept and
   completed). The autoload entries of your root `composer.json` that point
   into these directories move into the package's own `composer.json`. The
   root `composer.json` gets the path repository `packages/*/*`, requires
   every package with `@dev`, and opts into the layout with
   `"extra": {"oxideshop": {"layout": "public"}}`.

   Project files move too: `bootstrap.custom.php` to `config/`, the logs to
   `var/log/`, pictures, media, downloads, `export/` and `.well-known/` to
   `public/`, and your `.htaccess`, `robots.txt`, `favicon.ico` and
   `offline.html` to `public/`. Other files and directories of your own in
   `source/` or `source/out/` (webhook scripts, verification files such as
   `BingSiteAuth.xml`, `llms.txt`, PDFs) were served from the document root:
   they move to `public/` and stay in git. A leftover `config.inc.php` or
   `cust_config.inc.php` is not read any more (see step 4) and stays in the
   backup.

   The converter also changes `O3SHOP_CONF_SHOPDIR` and `O3SHOP_CONF_COMPILEDIR`
   in `.env` from `…/source/` and `…/source/tmp/` to `…/public/` and
   `…/var/tmp/`; only that part changes, so container paths such as
   `/var/www/html/source` stay valid. It extends `.gitignore` and renames
   `source/` to `source.pre-public-layout/`. Nothing is deleted.

   Lines marked `! manual` need you:
   - files you changed inside a Composer copy (e.g. a `cust_lang.php` in the
     wave theme): put them into a child theme or module of your own;
   - files it cannot place (e.g. `source/modules/functions.php`: move its code
     into `config/bootstrap.custom.php`).

   At the end it lists what the moves break, most severe last, with a summary
   line such as `2 blockers, 7 wrong targets, 41 to review`:
   - `BLOCKER`: a `__DIR__ . '/…'` path at top level of code that runs when
     `config/bootstrap.custom.php` is loaded (the file and what it requires),
     which points elsewhere after the move: a `require`/`include` as well as
     a value (`$file = __DIR__ . '/…'`, `define()`, an argument). It breaks
     the bootstrap, so `composer update` fails.
   - `WRONG TARGET`: a path built from the file's own location
     (`__DIR__ . '/…'`, `dirname(__DIR__, n) . '/…'`,
     `__DIR__ . DIRECTORY_SEPARATOR . '…'`) that reaches another file after
     the move. This covers moved files and your own scripts that stay
     (`cron/`, `tools/`, …), and in bootstrap code a path guarded by
     `file_exists()`/`is_file()`/`is_dir()`/`is_readable()` in the same scope
     or code inside a function, closure or class. A path to a file that did
     not exist before the move either (an optional local file) is not listed.
     A line with several paths is one entry. Each finding shows what it
     pointed to, where it points now and the corrected expression, e.g.
     `fix: __DIR__ . '/../packages/local/tronet/installTroLogger.php'`.
   - `REVIEW`: code that may build paths into the shop, grouped by kind with
     a replacement each (`requires source/bootstrap.php`,
     `writes getShopBasePath().'log|tmp/'`, …). The shop base path
     (`getShopBasePath()`, `sShopDir`) is now `public/`: paths into `out/`,
     `export/`, `modules/` and `../` still work and are not listed; comments
     are skipped.

   `--fix` rewrites the literal of every `BLOCKER` and `WRONG TARGET` that
   has a corrected expression, in the moved files and in your own scripts
   that stay (`cron/`, …); with `--dry-run` it shows the lines it would
   change. A path into a move that was skipped (its target existed) is left
   alone.

   Exit code 3 always means blockers are present: `--dry-run` (with `--fix`:
   only blockers it cannot rewrite), a conversion that refuses to start
   because of them (nothing is changed; fix them, add `--fix`, or add
   `--force`), and a conversion that leaves some behind (`--force`, or a
   rewrite `--fix` had to skip): the shop does not boot until you fix them,
   then run `--check`. 0 means done without blockers; 1 is an error.

2. Convert, then install your packages. This also publishes `public/` and
   links themes and modules. The converter prints the exact command:

   ```bash
   php vendor/o3-shop/shop-ce/bin/convert-to-public-layout.php
   composer update acme/hello local/acmelib      # your packages, as printed
   vendor/bin/o3 cache:clear
   ```

3. Point the web server's document root at `public/`. It must follow symlinks
   (Apache: `Options +FollowSymLinks`, `AllowOverride All` for `.htaccess`).
   With the `php:*-apache` Docker image, the document root comes from
   `ENV APACHE_DOCUMENT_ROOT` in your Dockerfile: set it to
   `/var/www/html/public` and rebuild the image. Until then Apache answers
   every request with 404, because `source/` is gone.
   Make `var/`, `public/out/pictures`, `public/out/media`,
   `public/out/downloads` and `public/export` writable for the web server.

4. Check the storefront, the admin, and that your modules are still active.
   Then commit: `source/` leaves the repository and `packages/` comes in (git
   records your module files as moved). Delete `source.pre-public-layout/`
   and the `*.pre-public-layout.bak` files.

   The conversion ends with a boot check: it loads the shop bootstrap with
   `config/bootstrap.custom.php` in a separate PHP process and prints the
   first fatal error (it gives up after 30 seconds). Run the same check (plus
   a scan of `config/`, `packages/`, your `public/*.php` and own scripts for
   paths that point nowhere; an optional file behind `file_exists()` may be
   missing) on a converted shop at any time; it exits with code 3 on a
   blocker or a failed boot. Symlinked files and directories are skipped:

   ```bash
   php vendor/o3-shop/shop-ce/bin/convert-to-public-layout.php --check
   ```

To go back, restore the backup of the shop directory you made before the
update (see Requirements) and point the document root at `source/` again.
The converter also moved your own modules, uploads and config files, so
renaming `source.pre-public-layout/` back is not enough.

### Your own modules and themes

Write new modules as packages in `packages/<vendor>/<name>/`:

```json
{
  "name": "acme/hello",
  "type": "oxideshop-module",
  "autoload": { "psr-4": { "Acme\\Hello\\": "src/" } },
  "extra": { "oxideshop": { "target-directory": "acme/hello" } }
}
```

```bash
composer require acme/hello:@dev
```

Composer links the package into `vendor/` and `var/modules/acme/hello`. Changes in
`packages/` take effect immediately; only a change to the package's own
`composer.json` needs `composer update acme/hello`. A child theme works the
same way with `"type": "oxideshop-theme"` and its assets in `out/`. To move a
package into its own repository later, require it from there instead; the
package itself does not change.

**What changes for modules you wrote yourself:**

- They need a `composer.json` (the converter writes it) and are autoloaded
  through it. The root `composer.json` no longer lists their namespaces, so
  `composer install --no-dev` works.
- Code that builds paths into the shop (`OX_BASE_PATH . 'Application/...'`,
  `__DIR__ . '/../../../...'`, `source/...`) breaks: the shop lives in
  `vendor/o3-shop/shop-ce/source`. Use the shop's API (`Config::getViewsDir()`,
  `ViewConfig::getModulePath()`/`getModuleUrl()` and the like) instead.
- Patches to shop files (e.g. a script that edits `source/bootstrap.php`)
  have no copy to patch any more. Put your code into
  `config/bootstrap.custom.php`.
- Do not commit Composer modules or patched copies of them. A patch for a
  third-party module belongs in your build after `composer install`, or in a
  module of your own that extends it.

## New installation

```bash
composer create-project o3-shop/o3-shop my-shop v2.0.0-beta3
```

From `v2.0.0-beta3` on, new projects use the public layout
(see above): point the web server's document root at `my-shop/public/`
(following symlinks) and open `/Setup` in the browser to install. The
project's `.gitignore` keeps `vendor/`, `var/`, `public/` and `.env` out of
git: commit `.gitignore`, `composer.json`, `composer.lock` and `packages/`.
The template also brings its own `.github/`, `docker/demo/` and `LICENSE`, and
the install generates `.ide-helper.php`, `.phpstorm.meta.php` and
`test_config.yml`; delete or ignore what you don't need.
