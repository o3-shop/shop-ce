---
name: public-layout
description: 2.0 opt-in "public layout" (shop/themes/modules stay in vendor/) — path roles, detection and the traps found while building it
type: reference
---

Opt-in via root composer.json `"extra": {"oxideshop": {"layout": "public"}}` (shop-composer-plugin).
Runtime detection: shop-ce `PublicLayout::isUsedBy()` (dependency-free; paths.php requires it before the
autoloader) and `Facts::isPublicLayout()` in shop-facts for the tools — same rule, one per package.

Path roles: `OX_BASE_PATH`/`sShopDir`/`getShopBasePath()` = docroot (URLs are built by stripping sShopDir,
so it must stay the docroot); `O3_SOURCE_PATH` = shop code; `getShopConfigDir()` = dir of bootstrap.custom.php (config/; settings come from
.env since #304/#359);
`OX_LOG_FILE` = var/log; `Config::getViewsDir()` = themes/. In the legacy layout all of them resolve to
the same values as before.

Traps:
- Tests override `getShopBasePath()` (testing-library) — legacy path lookups must keep going through it
  (`getShopConfigDir()` falls back to it).
- health.php runs before the bootstrap: it must take the project root from paths.php
  (`INSTALLATION_ROOT_PATH`), `dirname(__DIR__)` is the shop package when the shop runs from vendor/.
- `Context::getAdminLogFilePath()` must not call `Registry::getConfig()` — Config needs the DB logger,
  which needs Context → ServiceCircularReferenceException in oe-console. Use `dirname(OX_LOG_FILE)`.
- Classic modules (gdpr-optin, tinymce-editor) autoload from `../../../source/modules/<target>` (the
  legacy copy). The plugin rewrites these on pre-autoload-dump; without it events are "not callable".
- Theme lang files were built as `getAppDir().'views/'` — must be `getViewsDir()`.
- Tools that find the shop on their own: oe-console (Facts), migrations (Facts), views generator
  (`generate_views.php` walks up for source/bootstrap.php), demodata installer (Facts::getOutPath).
- `__DIR__` resolves symlinks: module code runs from vendor/ even when reached via modules/<link>.
- shop-ce CI installs from the committed composer.lock (released components). shop-ce code must not call
  new shop-facts methods before they are released and the lock is bumped — that is why shop-ce has its own
  PublicLayout. bin/release never raises a caret floor that still matches ("parsimony"): raise it by hand.
- The legacy generated_services.yaml imports `../../source/modules/...`; the shop prunes imports whose file is
  gone, so converting must rewrite them to `../../modules/` before renaming source/.
- `pkill -f "<pattern>"` inside `docker exec sh -c '...'` kills its own shell if the pattern is in the script.
