# Change Log for O3-Shop Community Edition Core Component

All notable changes to this project will be documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [unreleased]

### Added
- The § 356a revocation form can be protected by the captcha framework like the other public forms: new form id
  `revocation`, enabled under Admin > CAPTCHA > Protected forms; works with any installed captcha provider module
  and needs the matching o3-theme/wave-theme release. The IP rate limit stays
  ([o3-shop/o3-shop#144](https://github.com/o3-shop/o3-shop/issues/144)).
- Send the shop log and PHP errors to a syslog server (UDP or TCP) with the `O3SHOP_CONF_LOG_SYSLOG_*` environment variables and optionally switch the file log off (`O3SHOP_CONF_LOG_FILE=0`), see `docs/syslog-logging.md`. Internal API: `ContextInterface` gains `getLogSyslogSettings()` and `MonologConfigurationInterface` gains `getSyslogConfiguration()`, custom implementations must add them. [o3-shop/o3-shop#287](https://github.com/o3-shop/o3-shop/issues/287)
- `php o3 make:block <module> <template> <block>` creates the block template under the module's
  `Application/views/blocks/` (mirroring the core template path) and registers it in `metadata.php`;
  `php o3 make:migration <module>` creates a Doctrine migration (and `migration/migrations.yml` if missing) in the
  module. `<module>` is the module id or package name ([o3-shop/o3-shop#312](https://github.com/o3-shop/o3-shop/issues/312)).
- `php o3 module:require vendor/package[:constraint] [--no-activate]`: `composer require`, `module:install-configuration`,
  `module:activate` and `cache:clear` in one command; stops at the first failing step and names it
  ([o3-shop/o3-shop#313](https://github.com/o3-shop/o3-shop/issues/313)).
- `php o3 shop:doctor` warns about known security advisories of the installed packages (`composer audit`) and about a newer shop
  release (same endpoint as the admin update check); both need no database and only warn; `--offline` skips them
  ([o3-shop/o3-shop#311](https://github.com/o3-shop/o3-shop/issues/311)).
- `php o3` console: lists and runs tooling without a database; `make:module`, `make:theme`, `make:lang`,
  `shop:doctor`, `shop:update`; short command names (`module:activate`, `cache:clear`, …) with the `oe:*` names
  kept as aliases. `convert-to-public-layout.php` adds `./o3` to the project.
- `php o3 shop:install --admin-email=… [--demodata] [--lang=de] [--country=DE]`: installs the shop from the command
  line with the database settings from `.env`, in the order of the web wizard; creates the database if missing and
  never touches one that already holds a shop (o3-shop/o3-shop#310).
- `php o3 shop:maintenance on|off|status`: the storefront answers 503 while the flag `var/maintenance` exists, checked
  in `bootstrap.php` before any shop code loads; the admin keeps working. `shop:update` runs in maintenance mode and
  leaves it on when a step fails (o3-shop/o3-shop#309).
- Public layout (opt-in, `"extra": {"oxideshop": {"layout": "public"}}` with shop-composer-plugin): the shop, its
  themes and modules stay in `vendor/`; the project keeps `public/` (document root), `config/`
  (`bootstrap.custom.php`), `var/` (logs in `var/log`, compile dir `var/tmp`, module and theme links in `var/modules`
  and `var/themes`) and `packages/` (own modules, themes and libraries as Composer path packages). The setup wizard runs from `public/Setup`.
  `bin/convert-to-public-layout.php [--dry-run]` converts an existing `source/` install and lists own code that a move
  breaks (`__DIR__ . '/...'` paths that reach another target from `packages/`). The legacy layout is unchanged.
- Health endpoint `GET /health` (fallback `/health.php`) for monitoring and Docker/Kubernetes probes: JSON
  `{"status":"ok|degraded|fail","checks":{"database":…,"filesystem":…,"shop":…,"mail":…}}`, HTTP 200 for
  `ok`/`degraded`, 503 for `fail`, `Cache-Control: no-store`, no session. Checks: database (`SELECT 1`) and writable
  `sCompileDir` are critical; SMTP reachability (only if `oxsmtp` is set, 2 s timeout, cached 60 s) only degrades.
  A deactivated shop reports `"shop":"offline"` with status `ok`/HTTP 200 (the application is healthy). The response
  holds statuses only; error details go to `oxideshop.log`, at most once per minute and check. An unreachable
  database answers 503 within ~2 s (connect/read timeout for this request only). Modules add checks by tagging a
  `HealthCheckInterface` service with `oxid.health.check`; a check that cannot be loaded or reuses a name is left out
  and logged (a broken one degrades the status). The dev Docker stack uses it as shop healthcheck.
- `oe:module:check-compat` console command: static check (nothing is loaded) of the installed modules for
  overrides PHP rejects against the 2.0 core, removed classes, legacy `service:method` factories in
  `services.yaml` and Smarty access via `getTemplateEngine()`. Table or `--format=json`, exit 1 on errors
  (`--strict`: on warnings too).
- Twig 3 engine core in `source/Internal/Framework/Twig/` (service `oxid_esales.templating.twig_engine`).
  Adopted OXID twig-component v1.1.0 (GPL-3.0) into the core, ported to Twig 3; adds the
  `twig/twig` dependency. The Twig cache lives in `<sCompileDir>/twig/` and is emptied by
  `TemplateCacheService::invalidateTemplateCache()` (and so by `oe:cache:clear`).
- Twig support in O3-Shop 2.0, see `docs/twig.md`: a theme selects its engine with `'templateEngine' => 'twig'|'smarty'`
  in `theme.php` (default `smarty`, inherited from the parent theme); admin and CMS content
  (`parseThroughSmarty`) stay Smarty; e-mails use the storefront engine; modules ship Twig page
  templates, own `@<moduleId>/` templates and extensions of theme templates (template chain ported
  from OXID twig-component v2.0.1, GPL-3.0); admin warnings for modules without Twig templates and
  for a Smarty child theme on a Twig parent. CMS content in Twig templates is parsed by Smarty as in
  1.x: `{% ifcontent %}` provides the content with its stored fields parsed by Smarty, and the new Twig function
  `include_content(ident, field = 'oxcontent', oxid = null)` replaces Smarty's `[{oxcontent}]`.
  **Upgrade note:** To keep a Smarty storefront, stay on O3-Theme 1.x *before* updating to O3-Shop 2.0;
  otherwise O3-Theme is updated to its Twig version. Open item: every released O3-Theme 1.x tag requires
  `o3-shop/shop-ce: ^1.2`, so pinning `o3-shop/o3-theme` to `^1` does not resolve next to O3-Shop 2.0 yet;
  that needs an O3-Theme 1.x release whose `composer.json` also allows shop-ce 2.0 (not released yet).
  Until then keep the theme checkout/package on the 1.x line manually. Module authors: see
  "O3-Theme 2.x for module authors" in `docs/twig.md`.
- console command `oe:module:refresh-settings` to re-apply the installed module configuration
  (templates, blocks, controllers, class extensions, events, services) to the shop without
  changing the module activation state. Module settings configured in the admin are kept.
  `--from-metadata` additionally merges the module's own metadata configuration into the
  project configuration first.
- Admin child theme: the config param `sAdminCustomTheme` (`O3SHOP_CONF_ADMINCUSTOMTHEME`) names a folder in
  `Application/views/` and `out/` whose templates, CSS/JS/images and language files override the admin theme
  file by file; the stock admin templates now request their CSS/JS/images by file name
  ([o3-shop/o3-shop#25](https://github.com/o3-shop/o3-shop/issues/25)). CSS `@import`/`url()` resolve relative to
  the child folder: a child `main.css` must import the stock files (e.g. `../../admin/src/main_facelift.css`) or
  bring its own rules. Existing installs need the `O3SHOP_CONF_ADMINCUSTOMTHEME` block from `config.inc.php.dist`
  in their `config.inc.php` to use the env variable; the DB value works without it.
- MariaDB 11 LTS (11.8) is supported next to MariaDB 10.11 (oldest supported) and MySQL 8.0; CI-tested via the
  migration e2e matrix. MariaDB 11 images no longer ship `mysql`/`mysqladmin`, so the CI DB health checks use the image's
  `healthcheck.sh`, and the worktree DB creation in `docker.sh` and the e2e script pick the client that exists; the code-quality jobs now use `mariadb:10.11`
  instead of 10.10. The docker stack can start another image via `O3SHOP_DB_IMAGE` (default `mariadb:10.11`).
  [o3-shop/o3-shop#81](https://github.com/o3-shop/o3-shop/issues/81)

### Changed
- `bin/pre-update.php` also pins the `o3-shop/*` requirements to the newest 2.x release of `o3-shop/o3-shop` (the newest stable once one exists, until then the newest beta/RC) and can be re-run to move to the next one. [o3-shop/o3-shop#162](https://github.com/o3-shop/o3-shop/issues/162)
- **BC break:** the configuration comes from `.env` only
  ([o3-shop/o3-shop#304](https://github.com/o3-shop/o3-shop/issues/304)). `source/config.inc.php` and
  `cust_config.inc.php` are no longer read: move custom values to `O3SHOP_CONF_*` variables in `.env` (all of
  them, with defaults, are listed in `.env.example`) and delete the files; the admin warns while they exist.
  A setting without a documented variable (e.g. one a module reads) is set with `O3SHOP_CONF_<exact setting
  name>`, e.g. `O3SHOP_CONF_toscaUrl`; the type follows the OXID prefix (`bl` bool, `i` int, `a` list/JSON).
  The values are loaded by the core file `Core/config.inc.php`, which only exists in
  `vendor/o3-shop/shop-ce`. `ConfigFile` ignores its path argument and always loads it; `setFile()` still adds
  a file on top. The admin and the system requirements check `.env`: readable and not writable by the web
  server (setup needs it writable).
- the v2 dev setup (`docker/entrypoint.sh`) and CI install O3-Theme 2.x (Twig, branch `b-2.0` of
  `o3-shop/o3-Theme`); `main` stays the Smarty 1.x line. An existing `source/Application/views/o3-theme`
  checkout is kept as is: switch it with `git -C source/Application/views/o3-theme switch b-2.0`.
- **Breaking:** O3-Shop 2.0 requires PHP 8.2 or newer; PHP 7.4, 8.0 and 8.1 are no longer supported (setup blocks them, CI tests 8.2) (o3-shop/o3-shop#134)
- public and protected methods that already existed in 1.7.3 keep their 1.7.3 signatures: no native parameter or return
  types were added to them, so OXID 6.4 / O3 1.x module overrides keep working. Their types are documented in PHPDoc
  only; `BackwardsCompatibilityTest` fails when a native type is added to a method of the v6 API snapshot
  (o3-shop/o3-shop#108).
- the v2 dev setup (`docker/entrypoint.sh`) and CI install O3-Theme 2.x (Twig, branch `b-2.0` of
  `o3-shop/o3-Theme`); `main` stays the Smarty 1.x line. An existing `source/Application/views/o3-theme`
  checkout is kept as is: switch it with `git -C source/Application/views/o3-theme switch b-2.0`.
- `oe:module:install-configuration` now refreshes the stored settings of the shops where the
  module is already active and exits non-zero when a refresh failed. It takes the same run lock
  and pre-write backup as `oe:module:refresh-settings --from-metadata`, restores the backup when
  the install or refresh fails, and deletes it only after a fully successful run. Deployment
  scripts need to account for the new exit code.

### Fixed
- `bin/convert-to-public-layout.php` resolves the `__DIR__`-relative paths of every moved file, not only of those
  moving to `packages/`: a `require __DIR__ . '/tronet/…'` in `bootstrap.custom.php` (moved to `config/`) was only a
  line among 64 to check, then `composer update` died on it. Own scripts that stay (`cron/`) are resolved too.
  Findings are now `BLOCKER` (an unguarded top-level path, required or used as a value, in code that runs when
  `bootstrap.custom.php` is loaded), `WRONG TARGET` (with the corrected
  expression) and grouped `REVIEW` (comments skipped, no duplicates), one entry per line, blockers last with a
  summary line; the conversion refuses blockers unless `--fix` (rewrites the literals, also in own scripts that stay)
  or `--force` is given, and exit code 3 means blockers are present (`--dry-run`, a refused run, a run that leaves
  some, `--check`). `--check` scans a converted shop for dangling paths and boots it in a subprocess
  (30 s timeout); the conversion runs that boot check at its end.
- `bin/release` also writes the tag into a module's `metadata.php` `version` (like `theme.php` for themes), so the admin module list shows the released version; gdpr-optin-module v2.3.5 still showed 1.0.1. [o3-shop/o3-shop#236](https://github.com/o3-shop/o3-shop/issues/236)
- `bin/release` marks the draft of a pre-release tag as pre-release and not latest, so a published RC or beta can no longer become "Latest"; pre-release detection follows Composer's stability rules (`-p1` is stable). [o3-shop/o3-shop#256](https://github.com/o3-shop/o3-shop/issues/256)
- admin login: no more `Undefined array key 2` warning per screen-size profile on every login page view; only the previously chosen profile carries the selected flag.
- A registered customer can change the email address to one a guest order used before; the guest record makes room instead of the change failing without a message. [o3-shop/o3-shop#96](https://github.com/o3-shop/o3-shop/issues/96)
- `composer install` on native Windows: the `oe:ide-helper:generate` script ran POSIX shell; it now runs
  `@php o3 ide-helper` (o3-shop/o3-shop#249).
- dead documentation links: the admin version-checker and module hints now point to
  docs.o3-shop.com, the scale price help drops its dead OXID link, and the storefront credits
  page links the GPL FAQ at gnu.org and points to `composer licenses --no-dev` for the
  third-party licenses instead of missing www.o3-shop.com pages. A migration rewrites the
  two dead links in the credits page of existing shops ([o3-shop/o3-shop#283](https://github.com/o3-shop/o3-shop/issues/283))
- the maintenance page of an offline shop and the one shown after a database error now answer with
  `503 Service Unavailable` and a `Retry-After` header instead of `500 Internal Server Error`
  ([o3-shop/o3-shop#26](https://github.com/o3-shop/o3-shop/issues/26)). Unexpected errors keep `500`.
  A custom `oxTriggerOfflinePageDisplay()` in `modules/functions.php` still sends its own status.
- search: the sorting is passed to `Search::getSearchArticles()` on every result page again (as before
  v1.7.0), so modules that replace `Search` and bring their own sort (e.g. D³ extsearch) work on page 1
  too. The core relevance ranking on page 1 of a fresh search is now opt-in via the new shop setting
  `blSearchRelevanceSort` (Master settings > Core settings > Settings > Search).
  [o3-shop/o3-shop#263](https://github.com/o3-shop/o3-shop/issues/263)
- login: `User::_ldapLogin()` no longer fails with a class-not-found error for the `LDAP` class, which
  does not exist in O3-Shop. It logs a warning and rejects the login with the normal wrong-login message.
  The method stays (deprecated) for modules overriding it. [o3-shop/o3-shop#295](https://github.com/o3-shop/o3-shop/issues/295)
- no more "Undefined property: Category::$_blIsVisible" warning on every page that renders the category
  tree: `Category::setHasVisibleSubCats()` resets the cached visibility instead of unsetting it, and
  `BaseModel::isPropertyLoaded()` no longer reads a declared property that was unset [shop-ce#275](https://github.com/o3-shop/shop-ce/issues/275)
- updating a shop from migration `20250924111451` no longer aborts at migration `20260427090000`
  (§356a revocation) with "Unknown database type enum requested" [o3-shop/o3-shop#237](https://github.com/o3-shop/o3-shop/issues/237)
- the revocation asset check (admin revocation settings, theme and language activation,
  `o3:check-templates`) looks for `.html.twig` templates under a Twig theme instead of reporting
  every revocation template as missing and blocking the save.
- installing a module configuration now refreshes the stored module settings of the shops
  where the module is already active. Previously the shop kept serving the settings derived
  from the previous configuration until the module was deactivated and activated again -
  a template map missing templates added to metadata.php, for example, made module templates
  render empty without any error. Refreshing also removes stored settings that the current
  module configuration no longer contains (including the last one), so dropped templates,
  blocks, events and class extensions do not linger.
- `oe:module:install-configuration` now reports a failed post-install refresh separately from
  a failed installation and isolates it per shop, instead of aborting the remaining shops and
  reporting the already-installed configuration as an installation failure.
- `oe:module:refresh-settings --from-metadata` now backs the affected shop configuration
  files up before writing and writes the project configuration once per run instead of once
  per module. A module with unreadable metadata no longer aborts the whole refresh; it is
  skipped and reported, and the command exits with a non-zero status.
- `oe:module:refresh-settings --from-metadata` validates the merged configuration before
  writing anything and refuses to run when the backup cannot be created, so an invalid or
  unrestorable configuration is never left on disk. If writing the configuration or a
  refresh fails, the shop configuration is restored from the backup (recreating the shops
  directory when the failed write removed it) and the database is re-applied from it. A
  `metadata.php` that declares a different module id is rejected instead of silently
  adding a second module entry, and shop ids that the database knows but the project
  configuration does not are skipped instead of aborting the run.
- `oe:module:refresh-settings --from-metadata` names each backup directory uniquely, so two
  runs within the same second no longer overwrite the first backup.
- `oe:module:refresh-settings` takes an exclusive lock for the whole read-merge-write cycle,
  so two concurrent runs cannot overwrite each other's configuration.
- `oe:module:refresh-settings` now invalidates the module cache after refreshing, so new
  templates, blocks and controllers become visible without a manual `oe:cache:clear`.
- `oe:module:refresh-settings` now seeds settings that are new in `metadata.php` with their
  defaults, while keeping the values configured by the shop owner.
- `oe:module:refresh-settings --from-metadata` writes the backup files with owner-only
  permissions as well, not just the backup directory.
- the unused `refreshActiveModule()` method was removed from the refresh service interface;
  callers use `refreshActiveModuleWithFailures()` and get the per-shop failures.
- `oe:module:refresh-settings --from-metadata` creates the backup directory with owner-only
  permissions (0700), since the shop configuration can contain credentials.
- A failed module configuration merge no longer leaves a partially updated class-extension
  chain behind: the chain is merged on a copy and only swapped in when every step succeeds.

### Removed
- `source/config.inc.php.dist` and `bin/import-env`, which rewrote `config.inc.php` from `.env`
  ([o3-shop/o3-shop#304](https://github.com/o3-shop/o3-shop/issues/304))
- unused language key `VERSION_UPDATE_LINK` ([o3-shop/o3-shop#283](https://github.com/o3-shop/o3-shop/issues/283))

### Security
- `o3-shop/smarty` `~2.6.38`: escapes the remaining raw attributes of `{html_options}`, `{html_select_date}`, `{html_select_time}` and `{html_image}` (GHSA-966m-5mq6-5q48), and `{html_image}` checks the secure dirs before it reads a file or URL in security mode. [o3-shop/o3-shop#289](https://github.com/o3-shop/o3-shop/issues/289)
- `phpmailer/phpmailer`: shop-ce now requires `^v7.4.0` (was `^v7.2.0`), and `composer.lock` has
  v7.4.1. It fixes the 8 advisories published on 2026-12-04 for versions below 7.4.0 (header and
  address injection, STARTTLS buffer data, IDN addresses, attachment file names, ReDoS in
  `html2text()`). [o3-shop/o3-shop#302](https://github.com/o3-shop/o3-shop/issues/302)
- `twig/twig`: shop-ce now requires `^3.32.1`. It fixes 4 security advisories (CVE-2026-156285 to
  CVE-2026-156288). The template loader now looks up a template's file on every call, so a process
  that handles several shops doesn't render another shop's template.

## [v1.2.0] - 2023-04-25

### Added
- mySQL 8 support
- dotEnv support for config.inc variables
- limited PHP 8.2 support
- bridge for TemplateBlockModuleSettingHandler service
- isPlain option for CMS items

### Changed
- don't use ENCODE / DECODE functions in oxconfig table (mySQL 8 compatibility)
- complete database migrations
- replace outdated favicon
- prevents duplicate tplblock entries

## [v1.1.0] - 2023-03-29

### Added
- database version checkers
- database version to system requirement check

### Changed
- Wave configuration settings, set Wave as default theme
- documentation URL
- removing the optional flow theme from the shop core package dependencies (still included in the metapackage)
- outdated setup favicon replaced
- system requirements documentation deep links

### Removed
- built-in credit card checks

### Fixed
- make database port configurable in setup process
- small template issues

## [v1.0.0] - 2023-03-05

### Fixed
- DB needs to return integer fields as string in PHP 8.1

### Changed
- Setup use https URL
- Shop URL is written in SSL and non-SSL configuration to prevent session parameter in URL
- allow PHP 8.1 as dependency

# [O3-Shop]

> All changes from this moment on will be published as O3-Shop.
> Earlier code components were created by OXID eSales AG and published under the GNU General Public License v3.0.

> The version number is reset to 1.0.0. All references to version numbers refer to the new versioning.

* * * * * * * * * *

## [6.10.3] - 2022-07-18

### Fixed
- Deadlock in oxseo table when deleting categories in backend [#0006762](https://bugs.oxid-esales.com/view.php?id=6762)

## [6.10.2] - 2022-05-17

### Fixed
- Error in coupon series during missconfiguration of value [PR-887](https://github.com/OXID-eSales/oxideshop_ce/pull/887)
- Error in multishop case, triggering return of wrong values from cookies [#0007306](https://bugs.oxid-esales.com/view.php?id=7306) [PR-888](https://github.com/OXID-eSales/oxideshop_ce/pull/888)
- Extend default VAT check service response errors list [#0007308](https://bugs.oxid-esales.com/view.php?id=7308) [PR-889](https://github.com/OXID-eSales/oxideshop_ce/pull/889)
- Fix cascading for deletion in Manufacturer- and Vendor-Model [#0006880](https://bugs.oxid-esales.com/view.php?id=6880)
- Add CSRF check to user creation [#0007059](https://bugs.oxid-esales.com/view.php?id=7059)
- Allow OXID-eSales plugins by default.

## [6.10.1] - 2022-02-02

### Fixed
- Updated doc links to the latest release [PR-877](https://github.com/OXID-eSales/oxideshop_ce/pull/877)
- Selection window to add an item to a discount is empty [#0007204](https://bugs.oxid-esales.com/view.php?id=7204)
- Improved reset password token generation algorithm [#0006394](https://bugs.oxid-esales.com/view.php?id=6394)

## [6.10.0] - 2021-12-02

### Added
- Configuration option `deactivateSmartyForCmsContent` to prevent Smarty from processing content added via CMS
- Method `OxidEsales\EshopCommunity\Core\Model\BaseModel::getRawFieldData()`
- Allows throwing own exception messages in admin login [PR-882](https://github.com/OXID-eSales/oxideshop_ce/pull/882)

### Changed
- Update `symfony/expression-language` component
- Execution of `smarty_function_oxeval` will be prevented with `deactivateSmartyForCmsContent` switched on
- Visibility of `OxidEsales\EshopCommunity\Core\Email::getRenderer` changed from private to protected [PR-846](https://github.com/OXID-eSales/oxideshop_ce/pull/846)

### Fixed
- Text message on `Payment Methods > RDFa` tab
- Docblock and other coding style fixes:
    - [PR-876](https://github.com/OXID-eSales/oxideshop_ce/pull/876)
    - [PR-885](https://github.com/OXID-eSales/oxideshop_ce/pull/885)
- Fix db fetchmode in SeoEncoder::loadFromDb [PR-879](https://github.com/OXID-eSales/oxideshop_ce/pull/879)
- Fix admin login box position and sizing [PR-880](https://github.com/OXID-eSales/oxideshop_ce/pull/880)
- Improve utf8 email handling [#0007275](https://bugs.oxid-esales.com/view.php?id=7275)
- Module configuration can't process theme-specific template extensions

### Removed
- Support for PHP 7.3

### Deprecated
- `Core\Model\BaseModel` methods:
  - `assignRecord()`
  - `getRecordByQuery()`

## [6.9.1] - 2022-05-17

### Fixed
- Text message on `Payment Methods > RDFa` tab
- Docblock and other coding style fixes:
    - [PR-876](https://github.com/OXID-eSales/oxideshop_ce/pull/876)
- Allow OXID-eSales plugins by default.

## [6.9.0] - 2021-07-27

### Added
- Added Northern Ireland due to Brexit regulations [PR-872](https://github.com/OXID-eSales/oxideshop_ce/pull/872)

### Fixed
- Use not extended OxidEsales\Eshop\Core\Module\Module in module chain generator error case. [PR-863](https://github.com/OXID-eSales/oxideshop_ce/pull/863)
- Remove duplicated/redundant error message in case of InputException in UserComponent. [PR-713](https://github.com/OXID-eSales/oxideshop_ce/pull/713)
- Docblock in SystemInfoController. [PR-864](https://github.com/OXID-eSales/oxideshop_ce/pull/864)
- Typo in Model/ActionList::fetchExistsActivePromotion method SQL. [PR-867](https://github.com/OXID-eSales/oxideshop_ce/pull/867)
- SettingChangedEvent dispatch moved to module setting dao, so its triggered during module settings change in admin. [PR-860](https://github.com/OXID-eSales/oxideshop_ce/pull/860)
- SQL performance issue in oxDeliverySetList::_getFilterSelect [#0006247](https://bugs.oxid-esales.com/view.php?id=6247) [PR-865](https://github.com/OXID-eSales/oxideshop_ce/pull/865)
- Fix css style of password type fields in admin [#0007249](https://bugs.oxid-esales.com/view.php?id=7249) [PR-873](https://github.com/OXID-eSales/oxideshop_ce/pull/873)
- Fix password checking script in admin module settings [#0007249](https://bugs.oxid-esales.com/view.php?id=7249) [PR-874](https://github.com/OXID-eSales/oxideshop_ce/pull/874)
- Fix moduleSettings existence requirement in environment file [#0007241](https://bugs.oxid-esales.com/view.php?id=7241) [PR-868](https://github.com/OXID-eSales/oxideshop_ce/pull/868)
- Fix cached delivery rules reuse [PR-869](https://github.com/OXID-eSales/oxideshop_ce/pull/869)

### Deprecated
- Management of Newsletter emails:
    - `Application\Controller\Admin\NewsletterList`
    - `Application\Controller\Admin\NewsletterMain`
    - `Application\Controller\Admin\NewsletterPlain`
    - `Application\Controller\Admin\NewsletterPreview`
    - `Application\Controller\Admin\NewsletterSelectionAjax`
    - `Application\Controller\Admin\NewsletterSelection`
    - `Application\Controller\Admin\NewsletterSend`
    - `Application\Model\Newsletter`
    - `Application\Controller\Admin\NewsletterMain::save()`
    - `Core\Email::sendNewsletterMail()`
    - `Application\Controller\AccountNewsletterController::_blNewsletter`
    - Language constants
        - `NEWSLETTER_DONE_GOTONEWSLETTE`
        - `NEWSLETTER_DONE_NEWSSEND`
        - `NEWSLETTER_DONE_TITLE`
        - `NEWSLETTER_MAIN_MODEL`
        - `NEWSLETTER_PLAIN_TEXT`
        - `NEWSLETTER_PREVIEW_HTML`
        - `NEWSLETTER_PREVIEW_PLAINTEXT`
        - `NEWSLETTER_SELECTION_SELMAILRESAVER`
        - `NEWSLETTER_SUBJECT`
        - `tbclnewsletter_main`
        - `tbclnewsletter_plain`
        - `tbclnewsletter_preview`
        - `tbclnewsletter_selection`
- Method
    - `Core\UtilsFile::_copyFile()`
    - `Core\UtilsFile::_moveImage()`

## [6.8.0] - 2021-04-13

### Added
- Support PHP 8.0

### Removed
- Support PHP 7.1 and 7.2

## [6.7.2] - 2021-07-21

### Changed
- Update PHPMailer to v6.5.0

### Fixed
- Usage of `tpl` request parameter in `Application\Component\UserComponent`
- Input parsing in `assign_adv` Smarty plugin

## [6.7.1] - 2021-04-13

### Fixed
- Fix order remark create date reset during review saving in admin with German time format [#0007217](https://bugs.oxid-esales.com/view.php?id=7217) [PR-857](https://github.com/OXID-eSales/oxideshop_ce/pull/857)

## [6.7.0] - 2021-03-25

### Deprecated
- Support for Module source-directory and target-directory in composer.json
    - Method:
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Install\DataObject\OxidEshopPackage::getPackageSourcePath()`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Install\DataObject\OxidEshopPackage::getTargetDirectory()`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Install\DataObject\OxidEshopPackage::setTargetDirectory()`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Install\DataObject\OxidEshopPackage::getSourceDirectory()`
- `OxidEsales\EshopCommunity\Core\Config::getModulesDir()`
- `Path` parameter from moduleConfiguration:
    - `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration::getPath()`
    - `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration::setPath()`
- Console commands for module configuration management:
    - `oe:module:install-configuration`
    - `oe:module:uninstall-configuration`


### Fixed
- Reset voucher reservations after logout [PR-845](https://github.com/OXID-eSales/oxideshop_ce/pull/845)
- Remove wrong docblock on OrderArticle model assign method [PR-850](https://github.com/OXID-eSales/oxideshop_ce/pull/850)
- Disable browser autocomplete for user passwords in admin interface [PR-851](https://github.com/OXID-eSales/oxideshop_ce/pull/851)
- Do not reuse already initialized widget control on widget loading [PR-757](https://github.com/OXID-eSales/oxideshop_ce/pull/757)
- Module template cache is not cleared on deactivation
- Wrong voucher calculation - discount sharing between user's baskets [#0006854](https://bugs.oxid-esales.com/view.php?id=6854)

## [6.6.0] - 2020-11-10

### Added
- Add remove module configuration command
- Support symfony's optional class for named services
- Add index to oxuser:oxrights to fix performance issue for oxuser table

### Changed
- Streamlined lang files for work with translation platforms [PR-833](https://github.com/OXID-eSales/oxideshop_ce/pull/833)
- Improve English translations [PR-843](https://github.com/OXID-eSales/oxideshop_ce/pull/843)

### Deprecated
- Use of two stars (**) for filter strings in modules composer blacklist-filter.
- Econda smarty plugin:
    - Classes:
        - `OxidEsales\Eshop\Core\Smarty\Plugin\Emos`
        - `OxidEsales\Eshop\Core\Smarty\Plugin\EmosAdapter`
        - `OxidEsales\Eshop\Core\Smarty\Plugin\EmosItem`
- Language Constants:
    - `NAVIGATION_NEWVERSIONAVAILABLE`
    - `UPDATEAPP_DIRNOTDELETED_WARNING`
- `\OxidEsales\EshopCommunity\Core\Module\ModuleTemplatePathCalculator`
- `\OxidEsales\EshopCommunity\Core\Config::getModuleTemplatePathCalculator()`
- `\OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\Handler\TemplatesModuleSettingHandler`
- `\OxidEsales\EshopCommunity\Internal\Framework\Config\DataObject\ShopConfigurationSetting::MODULE_TEMPLATES`
- `\OxidEsales\EshopCommunity\Core\Module\ModuleTemplateBlockContentReader`
- `\OxidEsales\EshopCommunity\Core\Module\ModuleTemplateBlockPathFormatter`
- Config option `aModuleTemplates`
- Support of metadata version 1, 1.1 and 1.2
    - Class:
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration\ClassWithoutNamespace`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataMapper\ModuleConfiguration\ClassesWithoutNamespaceDataMapper`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\Handler\ShopConfigurationClassesWithoutNamespaceHandler`
        - `OxidEsales\EshopCommunity\Core\Autoload\ModuleAutoload`
    - Method:
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration::addClassWithoutNamespace`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration::getClassesWithoutNamespace`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration::hasClassWithoutNamespaces`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\MetaData\Dao\MetaDataNormalizer::lowerCaseFileClassesNames`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\Validator\EventsValidator::isNamespacedClass`
        - `OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\EventSubscriber\DispatchLegacyEventsSubscriber::invalidateModuleCache`
    - Constant:
        -  `OxidEsales\EshopCommunity\Internal\Framework\Config\DataObject\ShopConfigurationSetting::MODULE_CLASSES_WITHOUT_NAMESPACES`
- `OxidEsales\EshopCommunity\Core\Module\ModuleTranslationPathFinder`
- `OxidEsales\EshopCommunity\Core\Language`:
    - Property:
        - `$_aActiveModuleInfo`
        - `$_aDisabledModuleInfo`
        - `$moduleTranslationPathFinder`
    - Method:
        - `_appendModuleLangFiles()`
        - `_getActiveModuleInfo()`
        - `_getDisabledModuleInfo()`
        - `getModuleTranslationPathFinder()`
- `OxidEsales\EshopCommunity\Core\Utils::getRemoteCachePath()`
- `OxidEsales\EshopCommunity\Core\ViewConfig::getServiceUrl()`
- `OxidEsales\EshopCommunity\Application\Controller\Admin\NavigationTree::$_sDynIncludeUrl`
- Language constants
    - `DYN_ECONDA_ACTIVE`
    - `DYN_ECONDA_ATTENTION`
    - `DYN_ECONDA_COPY_FILE`
    - `DYNSCREEN_TITLE`
    - `DYNSCREEN_LIST_SERVICE`
    - `LOAD_DYN_CONTENT_NOTICE`
    - `DYNSCREEN_LOCAL_TITLE`
    - `DYNSCREEN_LOCAL_TEXT`
    - `mxdynscreenlocal`
- Module blacklist-filter functionality
    - `OxidEsales\EshopCommunity\Internal\Framework\Module\Install\DataObject\OxidEshopPackage::getBlackListFilters()`
    - `OxidEsales\EshopCommunity\Internal\Framework\Module\Install\DataObject\OxidEshopPackage::setBlackListFilters()`

### Fixed
- Impossible save module settings from the admin area if module has services.yaml [#0007180](https://bugs.oxid-esales.com/view.php?id=7180)
- Collect unique article ids for seo links update [#0007167](https://bugs.oxid-esales.com/view.php?id=7167)
- Fix OXID in _set tables has wrong collation [#0007084](https://bugs.oxid-esales.com/view.php?id=7084)

## [6.5.6] - 2020-07-16

### Added
- Add module migrations
- New language constants in `Application/translations/[de/en]/lang.php` [PR-821](https://github.com/OXID-eSales/oxideshop_ce/pull/821)
    - `PAGE_TITLE_START`
- PHPCodeSniffer and PSR12 Coding guidelines

### Renamed
- Price alert is renamed to wished price

### Fixed
- MariaDB column default values must be trimmed [PR-796](https://github.com/OXID-eSales/oxideshop_ce/pull/796)
- Keep track of action type in Article model onChange method
- Module class extensions cannot be sorted in backend [#0007116](https://bugs.oxid-esales.com/view.php?id=7116)
- Take oxsort field into account for showing cross-seling articles [PR-738](https://github.com/OXID-eSales/oxideshop_ce/pull/738)
- Fix second page of article list load via SEO [#0007014](https://bugs.oxid-esales.com/view.php?id=7014) [PR-740](https://github.com/OXID-eSales/oxideshop_ce/pull/740)
- Fix using special symbols in smtp password [PR-806](https://github.com/OXID-eSales/oxideshop_ce/pull/806)
- Fix docblocks
    - [PR-815](https://github.com/OXID-eSales/oxideshop_ce/pull/815)
    - [PR-816](https://github.com/OXID-eSales/oxideshop_ce/pull/816)
- Fix Shop deletes savedbasket from all subshops when discarding reservation basket [#0007136](https://bugs.oxid-esales.com/view.php?id=7136)
- Fix a bug with composer uninstall if module has custom source  [#0007137](https://bugs.oxid-esales.com/view.php?id=7137)
- Fix composer update changes module state in yaml  [#0007130](https://bugs.oxid-esales.com/view.php?id=7130)

### Changed
- jQuery UI updated to v1.12.1
- Imports in `generated_services.yaml` changed from absolute paths to relative
- Updated PHPMailer to v6.1.6
- Make module deactivation possible if module service is missing in generated_services.yaml

### Deprecated
- News feature:
    - Classes:
        - `Application/Component/NewsComponent`
        - `Application/Controller/Admin/AdminNews`
        - `Application/Controller/Admin/NewsList`
        - `Application/Controller/Admin/NewsMainAjax`
        - `Application/Controller/Admin/NewsMain`
        - `Application/Controller/Admin/NewsText`
        - `Application/Controller/NewsController`
        - `Application/Model/NewsList`
        - `Application/Model/News`
    - Config options:
        - `blFooterShowNews`
        - `bl_perfLoadNewsOnlyStart`
        - `bl_perfLoadNews`
        - `sCntOfNewsLoaded`
    - Language Constants:
        - `LATEST_NEWS_AND_UPDATES_AT`
        - `LATEST_NEWS_NOACTIVENEWS`
        - `NEWS_LIST_MENUITEM`
        - `NEWS_LIST_MENUSUBITEM`
        - `NEWS_LIST_SHORTTEXT`
        - `NEWS_LIST_TITLE`
        - `NEWS_MAIN_NOTSHOWFORGROUP`
        - `NEWS_MAIN_SHORTDESC`
        - `NEWS_MAIN_SHOWFORGROUP`
        - `NEWS`
        - `ORDER_REMARK_NEWS`
        - `PAGE_TITLE_NEWS`
        - `SHOP_CONFIG_CNTOFNEWS`
        - `SHOP_MALL_MALLINHERIT_OXNEWS`
        - `SHOP_PERF_LOADNEWSONLYSTART`
        - `SHOP_PERF_LOADNEWS`
        - `USER_REMARK_NEWS`
        - `mxnews`
        - `tbclnews_main`
        - `tbclnews_mall`
        - `tbclnews_text`
        - `TOOLTIPS_NEWNEWS`

### Security
- [Bug 7134](https://bugs.oxid-esales.com/view.php?id=7134)

## [6.5.5] - 2020-05-05

### Deprecated
- Methods starting with underscore have been deprecated, these methods will be renamed

## [6.5.4] - 2020-04-21

### Deprecated
- Betanote:
    - Class: `OxidEsales\EshopCommunity\Application\Component\Widget\BetaNote`
    - Method: `OxidEsales\EshopCommunity\Core\Controller\BaseController::showBetaNote()`
- Suggest (Recommend Product) feature:
    - Class `OxidEsales\EshopCommunity\Application\Controller\SuggestController`
    - Method:
        - `OxidEsales\EshopCommunity\Core\ViewConfig::getShowSuggest`
        - `OxidEsales\EshopCommunity\Core\Email::sendSuggestMail`
    - Property:
        - `OxidEsales\EshopCommunity\Core\Email::$_sSuggestTemplate`
        - `OxidEsales\EshopCommunity\Core\Email::$_sSuggestTemplatePlain`
    - Language Constants:
        - `CARD_TO`
        - `CHECK`
        - `MESSAGE_ENTER_YOUR_ADDRESS_AND_MESSAGE`
        - `MESSAGE_RECOMMEND_CLICK_ON_SEND`
        - `PRODUCT_POST_CARD_FROM`
        - `RECOMMENDED_PRODUCTS`
        - `SHOP_CONFIG_ALLOW_SUGGEST_ARTICLE`
        - `HELP_SHOP_CONFIG_ALLOW_SUGGEST_ARTICLE`

### Fixed
- Change visibility of Session::setSessionCookie to protected for overwriting possibility [PR-785](https://github.com/OXID-eSales/oxideshop_ce/pull/785)
- Use cache directory from config file for the container cache: [#0007111](https://bugs.oxid-esales.com/view.php?id=7111)
- Get the correct path to admin menu file: [#0007126](https://bugs.oxid-esales.com/view.php?id=7126)

## [6.5.3] - 2020-03-25

### Fixed
- Issue with module controllers validator

### Changed
- Option `blSessionUseCookies` is no longer used in the Session class

## [6.5.2] - 2020-03-16

### Deprecated
- `OxidEsales\EshopCommunity\Application\Model\Article::getDeliveryDate()` [PR-768](https://github.com/OXID-eSales/oxideshop_ce/pull/768)
- Language Constants:
    - `SYSREQ_MYSQL_VERSION`
### Fixed
- Issue with session ID regeneration on user registration
- Problem with guest account update during checkout: [#0007109](https://bugs.oxid-esales.com/view.php?id=7109)
### Removed
- `OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\Handler\ShopConfigurationModuleSettingHandler`

## [6.5.1] - 2020-02-25

### Deprecated
- `OxidEsales\Eshop\Core\Config::getDecodeValueQuery()`
- `OxidEsales\Eshop\Core\Config::$sConfigKey`
- `OxidEsales\EshopCommunity\Core\Base::$_oRights`
- `OxidEsales\Eshop\Core\Config::DEFAULT_CONFIG_KEY`
- `Conf`
- `OxidEsales\Eshop\Core\Session::$_blStarted`
- `OxidEsales\Eshop\Application\Model\UserPayment::$_sPaymentKey`
- `OxidEsales\Eshop\Application\Model\UserPayment::getPaymentKey()`
- `OxidEsales\EshopCommunity\Core\SystemRequirements::checkMysqlVersion()`
- `OxidEsales\EshopCommunity\Core\SystemRequirements::checkPhpVersion()`
- `OxidEsales\EshopCommunity\Core\MailValidator`
- Language Constants:
    - `SYSREQ_PHP_VERSION`
    - `MOD_PHP_VERSION`
- Credit Card:
    - Class:
        - `OxidEsales\Eshop\Core\CreditCardValidator`
    - Function:
        - `OxidEsales\Eshop\Application\Controller\PaymentController::_filterDynData()`
        - `OxidEsales\Eshop\Application\Model\UserPayment::setStoreCreditCardInfo()`
        - `OxidEsales\Eshop\Application\Model\UserPayment::getStoreCreditCardInfo()`
        - `OxidEsales\Eshop\Application\Controller\PaymentController::getCreditYears()`
        - `OxidEsales\Eshop\Application\Controller\PaymentController::getDynDataFiltered()`
    - Property:
        - `OxidEsales\Eshop\Core\InputValidator::$_aRequiredCCFields`
        - `OxidEsales\Eshop\Core\InputValidator::$_aPossibleCCType`
        - `OxidEsales\Eshop\Application\Controller\PaymentController::$_blDynDataFiltered`
        - `OxidEsales\Eshop\Application\Model\UserPayment::$_blStoreCreditCardInfo`
        - `OxidEsales\Eshop\Application\Controller\PaymentController::$_aCreditYears`
    - Language Constants:
        - `CREDITCARD`
        - `PAYMENT_CREDITCARD`
        - `SHOP_CONFIG_STORECREDITCARDINFO`
        - `PAYMENT_RDFA_CREDITCARD`
        - `PAYMENT_RDFA_MASTERCARD`
        - `PAYMENT_RDFA_VISA`
        - `PAYMENT_RDFA_AMERICANEXPRESS`
        - `PAYMENT_RDFA_DINERSCLUB`
        - `PAYMENT_RDFA_DISCOVER`
        - `PAYMENT_RDFA_JCB`
        - `PAGE_CHECKOUT_PAYMENT_CREDITCARD`
        - `CARD_SECURITY_CODE_DESCRIPTION`
        - `HELP_SHOP_CONFIG_ATTENTION`
        - `CARD_MASTERCARD`
        - `CARD_SECURITY_CODE`
        - `CARD_VISA`

### Fixed
- Warnings in order discounts recalculation [PR-742](https://github.com/OXID-eSales/oxideshop_ce/pull/742)
- Require at least 3.4.26 DI component [PR-746](https://github.com/OXID-eSales/oxideshop_ce/pull/746)
- Fix return type annotation for `OxidEsales\EshopCommunity\Application\Model::load()` to `bool`
- Handle translated error message from validator in password change correctly [PR-731](https://github.com/OXID-eSales/oxideshop_ce/pull/731)
- Fix docblock and var name in NavigationController::_doStartUpChecks [PR-751](https://github.com/OXID-eSales/oxideshop_ce/pull/751)

### Added
- Support MariaDB (tested for MariaDB 10.4)
- Support PHP 7.3 and 7.4
- Utilizes Travis CI caching feature for faster builds
- Uninstall method for removing module
- Add possibility to overwrite the offline page [PR-755](https://github.com/OXID-eSales/oxideshop_ce/pull/755)
- Email validation extracted to service `OxidEsales\EshopCommunity\Internal\Domain\Email\EmailValidationService`
- Events:
    - `\OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\Event\ServicesYamlConfigurationErrorEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\AfterAdminAjaxRequestProcessedEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\AfterRequestProcessedEvent`

## [6.5.0] - 2019-11-07

### Added
- oe-console command: oe:module:apply-configuration
- Added new parameter to `executeQuery` method in `SeoEncoder` which allows to pass prepared statements parameters
- `OxidEsales\EshopCommunity\Internal\Framework\Database\QueryBuilderFactoryInterface`

### Changed
- Most of SELECT, DELETE, UPDATE and INSERT queries do use prepared statements
- Use 301(moved permanently) redirect on missing slash in the url - we had 302(moved temporary) earlier [PR-722](https://github.com/OXID-eSales/oxideshop_ce/pull/722)
- Updated jQuery library in admin panel to 3.4.1

### Deprecated
- `OxidEsales\EshopCommunity\Core\DatabaseProvider`
- `OxidEsales\EshopCommunity\Core\Database\Adapter\Doctrine\Database`
- `OxidEsales\EshopCommunity\Core\Database\Adapter\Doctrine\ResultSet`
- `OxidEsales\EshopCommunity\Core\Database\Adapter\DatabaseInterface`
- `OxidEsales\EshopCommunity\Core\Database\Adapter\ResultSetInterface`
- `OxidEsales\EshopCommunity\Application\Model\SmartyRenderer`
- `OxidEsales\EshopCommunity\Core\Email:$_oSmarty`
- `OxidEsales\EshopCommunity\Core\Email:_getSmarty()`
- `OxidEsales\EshopCommunity\Core\UtilsView:getSmarty()`
- `OxidEsales\EshopCommunity\Core\UtilsView:parseThroughSmarty()`
- `OxidEsales\EshopCommunity\Core\UtilsView:_fillCommonSmartyProperties()`
- `OxidEsales\EshopCommunity\Core\UtilsView:getSmartyPluginDirectories()`
- `OxidEsales\EshopCommunity\Core\UtilsView:getShopSmartyPluginDirectories()`
- `OxidEsales\EshopCommunity\Core\UtilsView:_smartyCompileCheck()`
- `OxidEsales\EshopCommunity\Core\UtilsView:_smartyDefaultTemplateHandler()`
- `oxfunctions:ox_get_template()`
- `oxfunctions:ox_get_timestamp()`
- `oxfunctions:ox_get_secure()`
- `oxfunctions:ox_get_trusted()`

### Removed
- Support of GD1 library dropped [PR-672](https://github.com/OXID-eSales/oxideshop_ce/pull/672)
- Not used files anymore:
    - source/xd_receiver.htm [PR-689](https://github.com/OXID-eSales/oxideshop_ce/pull/689)

### Fixed
- Metadata 1.2 support
- Fix issue with fetch_mode_changing. [Bug 6892](https://bugs.oxid-esales.com/view.php?id=6892)
- Improve gift registry search [#0006698](https://bugs.oxid-esales.com/view.php?id=6698)
- Fix admin query logging [#0006999](https://bugs.oxid-esales.com/view.php?id=6999). Information will be written to
  to `source/log/oxadmin.log`.
- Removed hardcoded "http://" in oxexturl field edit [#0006993](https://bugs.oxid-esales.com/view.php?id=6993) [PR-726](https://github.com/OXID-eSales/oxideshop_ce/pull/726)

## [6.4.0] - 2019-08-02

### Fixed
- Fixed return type in Basket::getDiscounts [PR-659](https://github.com/OXID-eSales/oxideshop_ce/pull/659)
- Remove unused variables, decrease complexity [PR-668](https://github.com/OXID-eSales/oxideshop_ce/pull/668)
- Cleanup return statement from ShopList model constructor [PR-677](https://github.com/OXID-eSales/oxideshop_ce/pull/677)
- Fix warning if discounts variable is not array [PR-678](https://github.com/OXID-eSales/oxideshop_ce/pull/678)
- Fix phpdoc types and set consistent returns in BaseController [PR-676](https://github.com/OXID-eSales/oxideshop_ce/pull/676)
- Fix checkIniSet method in SystemRequirements for php 7.2 [PR-681](https://github.com/OXID-eSales/oxideshop_ce/pull/681)
- Fixed bug maintenance mode when changing e-mail address as a guest [#0006965](https://bugs.oxid-esales.com/view.php?id=6965)
- Fixed bug no possibility to sort accessories of articles in backend [#0003609](https://bugs.oxid-esales.com/view.php?id=3609)
- Fix php 7.2 compatibility of tests.
- Fix Bank code validation bug in Direct Debit [#0006939](https://bugs.oxid-esales.com/view.php?id=6939)
- Incorrect default values from database-columns, if empty, on MariaDB [PR-709](https://github.com/OXID-eSales/oxideshop_ce/pull/709) [#0006914](https://bugs.oxid-esales.com/view.php?id=6914) [#0006888](https://bugs.oxid-esales.com/view.php?id=6888)
- Fix sql error in category sort ajax popup [PR-707](https://github.com/OXID-eSales/oxideshop_ce/pull/707) [#0006985](https://bugs.oxid-esales.com/view.php?id=6985)
- Use oxideshop.log in place of EXCEPTION_LOG in comments/translations [PR-708](https://github.com/OXID-eSales/oxideshop_ce/pull/708)
- Fixed the code to fit PSR-2 [PR-711](https://github.com/OXID-eSales/oxideshop_ce/pull/711)
- Improved form validation [#0006924](https://bugs.oxid-esales.com/view.php?id=6924)
- Fix typo in comment [PR-717](https://github.com/OXID-eSales/oxideshop_ce/pull/717) [PR-719](https://github.com/OXID-eSales/oxideshop_ce/pull/719)
- Remove unnecessary parameters in addErrorToDisplay function call in ForgetPasswordController [PR-716](https://github.com/OXID-eSales/oxideshop_ce/pull/716)

### Added
- New methods:
    - `OxidEsales\EshopCommunity\Core\Exception\ExceptionToDisplay::getValues` [PR-660](https://github.com/OXID-eSales/oxideshop_ce/pull/660)
    - `OxidEsales\EshopCommunity\Application\Model\Article::getStock` [PR-640](https://github.com/OXID-eSales/oxideshop_ce/pull/640)
    - `OxidEsales\EshopCommunity\Application\Controller\Admin::sortAccessoriesList()` [#0003609](https://bugs.oxid-esales.com/view.php?id=3609)
    - `OxidEsales\EshopCommunity\Application\Model\Article::getActionType`
    - `OxidEsales\EshopCommunity\Application\Model\Article::getStockStatusOnLoad`
    - `OxidEsales\EshopCommunity\Core\Base::dispatchEvent`
- Log a warnings for missused db method calls [PR-649](https://github.com/OXID-eSales/oxideshop_ce/pull/649)
- New blocks:
    - `admin_module_sortlist` in `admin/tpl/module_sortlist.tpl` [PR-534](https://github.com/OXID-eSales/oxideshop_ce/pull/534)
    - `admin_order_overview_info_items` in `admin/tpl/include/order_info.tpl` [PR-688](https://github.com/OXID-eSales/oxideshop_ce/pull/688/files)
    - `admin_order_overview_info_sumtotal` in `admin/tpl/include/order_info.tpl` [PR-688](https://github.com/OXID-eSales/oxideshop_ce/pull/688/files)
- Log missing translations [PR-520](https://github.com/OXID-eSales/oxideshop_ce/pull/520)
- New features:
    - Reset category filter [0002046](https://bugs.oxid-esales.com/view.php?id=2046)
    - O3-Shop console, which allows to register custom commands for modules and for components via `services.yaml`.
    - New command to activate module.
    - New command to deactivate module.
    - New oe-console command to install module configuration: oe:module:install-configuration
    - New parameter in config file to change database connection charset - `dbCharset` [PR-670](https://github.com/OXID-eSales/oxideshop_ce/pull/670)

- Events:
    - `\OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\Event\BeforeModuleDeactivationEvent`
    - `\OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\Event\FinalizingModuleActivationEvent`
    - `\OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\Event\FinalizingModuleDeactivationEvent`
    - `\OxidEsales\EshopCommunity\Internal\Framework\Config\Event\ShopConfigurationChangedEvent`
    - `\OxidEsales\EshopCommunity\Internal\Framework\Module\Setting\Event\SettingChangedEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\AfterModelDeleteEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\AfterModelInsertEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\AfterModelUpdateEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\AllCookiesRemovedEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\ApplicationExitEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\BasketChangedEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\BeforeHeadersSendEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\BeforeModelDeleteEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\BeforeModelUpdateEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\BeforeSessionStartEvent`
    - `\OxidEsales\EshopCommunity\Internal\Transition\ShopEvents\ViewRenderedEvent`
    - `\OxidEsales\EshopCommunity\Internal\Framework\Theme\Event\ThemeSettingChangedEvent`
- Interface:
    - `\OxidEsales\EshopCommunity\Internal\Domain\Authentication\Bridge\PasswordServiceBridgeInterface` as the new default
      for hashing passwords. See https://docs.oxid-esales.com/developer/en/6.2/project/password_hashing.html
- Constants
    - `\OxidEsales\EshopCommunity\Application\Model\User::USER_COOKIE_SALT`
- Directory
    - var/ directory, it contains files to which the application writes data during the course of its operation. Must be writable by the HTTP server and CLI user.

### Changed
- category_main form layout improvements [PR-585](https://github.com/OXID-eSales/oxideshop_ce/pull/585)
- Split config parameter initialization from application initialization [PR-628](https://github.com/OXID-eSales/oxideshop_ce/pull/628)
- Increase default quantity of productimages to 12 (from 7) [PR-514](https://github.com/OXID-eSales/oxideshop_ce/pull/514)
- Make adding template blocks more fast andn reliable [PR-580](https://github.com/OXID-eSales/oxideshop_ce/pull/580)
- Change email encoding to base64 [0006468](https://bugs.oxid-esales.com/view.php?id=6468) [PR-697](https://github.com/OXID-eSales/oxideshop_ce/pull/697)
- Support PHP 7.2
- Modules will not be disabled on class loading errors anymore, Error is just logged [PR-661](https://github.com/OXID-eSales/oxideshop_ce/pull/661)
- Use facts to calculate CE location [PR-685](https://github.com/OXID-eSales/oxideshop_ce/pull/685)
- Load SystemRequirements via oxNew [PR-694](https://github.com/OXID-eSales/oxideshop_ce/pull/694)
- Initialize the session only once [PR-699](https://github.com/OXID-eSales/oxideshop_ce/pull/699)
- Backwards compatibility break: `\OxidEsales\EshopCommunity\Application\Model\User::_dbLogin` will only called until the user successfully logs in the
  first time. Afterwards the password hash will have been recreated and a new authentication mechanism will be used. This
  breaks backwards compatibility for modules, which directly override `_dbLogin` or one of the methods in the call stack.
- Fix typo in ident for help near name/surname in `application/views/admin/tpl/shop_main.tpl` [PR-701](https://github.com/OXID-eSales/oxideshop_ce/pull/701)
    - Was `HELP_ENERAL_NAME` changed to `HELP_GENERAL_NAME`
- Drop support for PHP 7.0
- Use user from Order::validateOrder method in validatePayment as well [PR-706](https://github.com/OXID-eSales/oxideshop_ce/pull/706)
- Methods in the following classes return information based on the project configuration. [See documentation about module installation](https://docs.oxid-esales.com/developer/en/6.2/development/modules_components_themes/module/installation_setup/)
    - `\OxidEsales\EshopCommunity\source\Module\Core\Module`
    - `\OxidEsales\EshopCommunity\source\Module\Core\ModuleList`
- The variable `aDisabledModules` in database table `oxconfig` isn't used anymore.
- The variable `aModulePaths` in database table `oxconfig`: Module path will be added on module activation and removed on module deactivation.
- The classes in the folder `Core/Module/` now mainly use the project configuration as a basis for information.
- File `metadata.php` in a module: the key `id` is mandatory and custom php code won't be executed any more. [See Metadata documentation](https://docs.oxid-esales.com/developer/en/6.2/development/modules_components_themes/module/skeleton/metadataphp/) 
- Running tests on travis against all php versions [PR-700](https://github.com/OXID-eSales/oxideshop_ce/pull/700)
- Travis runs phpcs and tests scripts with calling the php directly, not relying on script shebang anymore.
- Updated Yui library components to version 2.9
- Do not trust input from outside for listtype. Catch PHP Fatal error and show normal page. [PR-714](https://github.com/OXID-eSales/oxideshop_ce/pull/714)

### Removed
- Removed old not used blAutoSearchOnCat option from shop_config tab [PR-654](https://github.com/OXID-eSales/oxideshop_ce/pull/654)
- Removed unnecessary class imports [PR-667](https://github.com/OXID-eSales/oxideshop_ce/pull/667)
- Removed deprecated `\OxidEsales\EshopCommunity\Core\Email::$Version` use `\PHPMailer\PHPMailer\PHPMailer::VERSION` instead
- The value for the password salt will not be stored in the database column `oxuser.OXPASSSALT` anymore, but in the password hash itself

### Deprecated
- `\OxidEsales\EshopCommunity\Application\Controller\StartController::getArticleList`
- `\OxidEsales\EshopCommunity\Internal\Domain\Authentication\Bridge\PasswordServiceBridgeInterface` was added as the new default
  for hashing passwords. Hashing passwords with MD5 and SHA512 is still supported in order support login with
  older password hashes. Therefor the methods and classes below might not be compatible with the current passhword hash
  any more:
    - `\OxidEsales\EshopCommunity\Application\Model\User::_dbLogin`
    - `\OxidEsales\EshopCommunity\Application\Model\User::_getLoginQuery`
    - `\OxidEsales\EshopCommunity\Application\Model\User::_getLoginQueryHashedWithMD5`
    - `\OxidEsales\EshopCommunity\Application\Model\User::encodePassword`
    - `\OxidEsales\EshopCommunity\Core\Hasher`
    - `\OxidEsales\EshopCommunity\Core\PasswordHasher`
    - `\OxidEsales\EshopCommunity\Core\PasswordSaltGenerator`
    - `\OxidEsales\EshopCommunity\Core\Sha512Hasher`
    - `\OxidEsales\EshopCommunity\Application\Model\User::formQueryPartForMD5Password`
    - `\OxidEsales\EshopCommunity\Application\Model\User::formQueryPartForSha512Password`
- `\OxidEsales\EshopCommunity\Core\Base::setConfig`
- `\OxidEsales\EshopCommunity\Core\Base::getConfig`
- `\OxidEsales\EshopCommunity\Core\Base::$_oSession`
- `\OxidEsales\EshopCommunity\Core\Base::setSession`
- `\OxidEsales\EshopCommunity\Core\Base::getSession`
- `\OxidEsales\EshopCommunity\Core\Email::$_oConfig`
- `\OxidEsales\EshopCommunity\Core\Email::setConfig`
- `\OxidEsales\EshopCommunity\Core\Email::getConfig`
- `blDoNotDisableModuleOnError` config option
- `OrderArticle::$_aOrderCache`
- `\OxidEsales\EshopCommunity\Application\Controller\Admin\ModuleConfiguration::_getModuleForConfigVars`
- `\OxidEsales\EshopCommunity\Application\Controller\Admin\ModuleConfiguration::__loadMetadataConfVars`
- `\OxidEsales\EshopCommunity\Core\Module\ModuleChainsGenerator::filterInactiveExtensions()` Now, there are only extensions of active modules in the class chain. No need to filter inactive extensions any more.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleChainsGenerator::cleanModuleFromClassChain()` If you want to clean a module from the class chain, deactivate the module.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleChainsGenerator::getDisabledModuleIds()` Use `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\Bridge\ShopConfigurationDaoBridgeInterface` instead to get inactive modules.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleChainsGenerator::getModuleDirectoryByModuleId()` Use `\OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\Bridge\ShopConfigurationDaoBridgeInterface` instead.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleSmartyPluginDirectoryValidator` Validation was moved to Internal\Framework\Module package and will be executed during the module activation.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleSmartyPluginDirectoryRepository::save` Module smarty plugins directory are stored in project configuration file now. Use appropriate Dao to save them.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleSmartyPluginDirectories::getWithRelativePath` Module smarty plugins directory are stored in project configuration file now. Use appropriate Dao to get them.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleSmartyPluginDirectories::add` Module smarty plugins directory are stored in project configuration file now. Use appropriate Dao to add them.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleSmartyPluginDirectories::set` Module smarty plugins directory are stored in project configuration file now. Use appropriate Dao to set them.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleSmartyPluginDirectories::remove` Module smarty plugins directory are stored in project configuration file now. Use appropriate Dao to remove them.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleExtensionsCleaner::cleanExtensions` will use internal module services instead aModulePaths
- `\OxidEsales\EshopCommunity\Core\Module\ModuleInstaller` Use service "OxidEsales\EshopCommunity\Internal\Framework\Module\Setup\Bridge\ModuleActivationBridgeInterface".
- `\OxidEsales\EshopCommunity\Core\Module\Module` Use service 'OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\Bridge\ShopConfigurationDaoBridgeInterface'.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleList` Use service 'OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\Bridge\ShopConfigurationDaoBridgeInterface'.
- `\OxidEsales\EshopCommunity\Core\Contract\IModuleValidator` Validation was moved to Internal\Framework\Module package and will be executed during the module activation.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleMetadataValidator` Validation was moved to Internal\Framework\Module package and will be executed during the module activation.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleCache` ModuleCache moved to Internal\Framework\Module package.
- `\OxidEsales\EshopCommunity\Core\Module\ModuleExtensionsCleaner` The whole chain is updated during module activation and deactivation in the database. We do not need this functionality any more
- `\OxidEsales\EshopCommunity\Core\Module\ModuleValidatorFactory` Module metadata validation moved to Internal\Framework\Module package
- `\OxidEsales\EshopCommunity\Core\Routing\Module\ClassProviderStorage` Use `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration\ModuleConfigurationDaoBridgeInterface`.
- `\OxidEsales\EshopCommunity\Core\Contract\ClassProviderStorageInterface` Use `OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration\ModuleConfigurationDaoBridgeInterface`.

## [6.3.8] - Unreleased

### Fixed
- Port missing resetFilter action [#0007051](https://bugs.oxid-esales.com/view.php?id=7051) [PR-739](https://github.com/OXID-eSales/oxideshop_ce/pull/739)

## [6.3.7] - 2020-03-16

### Deprecated
- `\OxidEsales\EshopCommunity\Application\Controller\StartController::getArticleList`

### Fixed
- Fix the host for checking the SystemRequirements->fsockopen to working one [#0006606](https://bugs.oxid-esales.com/view.php?id=6606) [PR-556](https://github.com/OXID-eSales/oxideshop_ce/pull/556)
- Fix more complex multiline query command detection [PR-734](https://github.com/OXID-eSales/oxideshop_ce/pull/734)
- Issue with session ID regeneration on user registration

## [6.3.6] - 2019-10-29

### Fixed
- Recover and use lost _preparePrice result in Article::_prepareModifiedPrice [PR-720](https://github.com/OXID-eSales/oxideshop_ce/pull/720)
- Load amount price list same way on frontend and backend [#0006671](https://bugs.oxid-esales.com/view.php?id=6671) [PR-712](https://github.com/OXID-eSales/oxideshop_ce/pull/712)
- Show product active check in admin panel when activation date has been set [#0006966](https://bugs.oxid-esales.com/view.php?id=6966)

## [6.3.5] - 2019-07-30

### Security
- [Bug 7002](https://bugs.oxid-esales.com/view.php?id=7002)

## [6.3.4] - 2019-05-24

### Changed
- Rename cust_lang.php files to cust_lang.php.dist
    - `source/Application/views/admin/de/cust_lang.php.dist`
    - `source/Application/views/admin/en/cust_lang.php.dist`

### Fixed
- Fix Bank code validation bug in Direct Debit [#0006939](https://bugs.oxid-esales.com/view.php?id=6939)

- Classes:
    - `OxidEsales\EshopCommunity\Core\Module\ModuleInstaller`
    - `OxidEsales\EshopCommunity\source\Module\Core\Module`
    - `OxidEsales\EshopCommunity\source\Module\Core\ModuleList`
    - `OxidEsales\EshopCommunity\Core\Contract\IModuleValidator `
    - `OxidEsales\EshopCommunity\Core\Module\ModuleMetadataValidator`

## [6.3.3] - 2019-04-16

### Fixed
- Ensure temp file in tmp directory [PR-683](https://github.com/OXID-eSales/oxideshop_ce/pull/683)
- Fix warning in inc_error.tpl [PR-690](https://github.com/OXID-eSales/oxideshop_ce/pull/690)
- Fix url protocol in version tags [PR-696](https://github.com/OXID-eSales/oxideshop_ce/pull/696)
- Use correct value for backing up the base language in email [PR-692](https://github.com/OXID-eSales/oxideshop_ce/pull/692)
- Read config parameter by getConfigParam, not by getRequestParam [#0006968](https://bugs.oxid-esales.com/view.php?id=6968) [PR-698](https://github.com/OXID-eSales/oxideshop_ce/pull/698)

## [6.3.2] - 2019-01-22

### Added
- Add method SystemEventHandler::onShopEnd() to be called for finishing actions e.g. from ShopControl::pageClose().

### Changed
- Call to SystemEventHandler::validateOnline() is now called as finishing action rather than startup.

### Deprecated
- `\OxidEsales\EshopCommunity\Core\Email::$Version` This fixes a missing deprecation in PHPMailer, which is the parent
  class of `\OxidEsales\EshopCommunity\Core\Email`. PHPMailer will be upgraded to version 6 in the next minor release
  of O3-Shop CE as PHPMailer 5 will be no longer maintained. Please note, that there are some breaking changes for
  code which extends `\OxidEsales\EshopCommunity\Core\Email`. The impact should be really small, but you should be
  familiar with them, as there are also changes in the SMTP and POP3 classes. Please read the
  [PHPMailer changelog](https://github.com/PHPMailer/PHPMailer/blob/master/changelog.md#version-60-august-28th-2017)

### Fixed
- Wrong behaviour from getOrderArticleSelectList when values from selectionlists and variantselections are selected [PR-507](https://github.com/OXID-eSales/oxideshop_ce/pull/507) [0006539](https://bugs.oxid-esales.com/view.php?id=6539)
- Fix SQL file upload error [Bug #5764](https://bugs.oxid-esales.com/view.php?id=5764)
- Fixed admin login display in Windows 7 IE11 [PR-671](https://github.com/OXID-eSales/oxideshop_ce/pull/671)
- Fix content page data of 8th+ language edit [PR-674](https://github.com/OXID-eSales/oxideshop_ce/pull/674)
- Fix unusable shop after activation of a module with migrated metadata (v2) [PR-663](https://github.com/OXID-eSales/oxideshop_ce/pull/663)
- Fix issue with shop roles readonly. [Bug 6851](https://bugs.oxid-esales.com/view.php?id=6851)

## [6.3.1] - 2018-10-16

### Added
- New settings:
  `includeProductReviewLinksInEmail` defines, if a link to the product review is included in order confirmation email
- Language constants `source/Application/views/admin/[de,en]/lang.php`:
  `SHOP_CONFIG_INCLUDE_PRODUCT_REVIEW_LINKS_IN_ORDER_EMAIL`

### Fixed
- Fix global variable name in startProfile [PR-651](https://github.com/OXID-eSales/oxideshop_ce/pull/651)
- Improve a check of module id in ModuleExtensionsCleaner::filterExtensionsByModuleId [PR-662](https://github.com/OXID-eSales/oxideshop_ce/pull/662)
- AccountReviewController extends correct AccountController [PR-664](https://github.com/OXID-eSales/oxideshop_ce/pull/664)
- Get correct oxid for attributes loaded by loadAttributesDisplayableInBasket [PR-452](https://github.com/OXID-eSales/oxideshop_ce/pull/452)
- Prevent usage of thankyou-controller in no order-context [PR-665](https://github.com/OXID-eSales/oxideshop_ce/pull/665)
- Send correct shop url to includeImages email template parser [PR-545](https://github.com/OXID-eSales/oxideshop_ce/pull/545)
- Wrong return value FrontendController.isVatIncluded [PR-666](https://github.com/OXID-eSales/oxideshop_ce/pull/666) [0006902](https://bugs.oxid-esales.com/view.php?id=6902)
- Fix filecache write/read race conditions [PR-658](https://github.com/OXID-eSales/oxideshop_ce/pull/658)
- Fix wrong variant article price calculation in rss [PR-498](https://github.com/OXID-eSales/oxideshop_ce/pull/498)
- Fix Syntax error in admin css [PR-669](https://github.com/OXID-eSales/oxideshop_ce/pull/669)

## [6.3.0] - 2018-07-31

### Added
- New blocks in `admin/tpl/voucherserie_groups.tpl`
    - `admin_voucherserie_relations`
    - `admin_voucherserie_groups_form`
    - `admin_voucherserie_categories_form`
    - `admin_voucherserie_articles_form`
- PSR3 Logger:
    - New settings:
        - `sLogLevel` in `config.inc.php`
    - New methods:
        - `OxidEsales\EshopCommunity\Core\Registry::getLogger`
        - `getLogger` in `overridablefunctions.php`
- Possibility to configure contact form required fields:
    - New settings:
        - `contactFormRequiredFields`
- Possibility for modules to add new smarty plugins:
    - New settings:
        - `moduleSmartyPluginDirectories`
    - New setting in module metadata.php
        - `smartyPluginDirectories`
- [Module metadata version 2.1](https://docs.oxid-esales.com/developer/en/6.1/modules/skeleton/metadataphp/version21.html)

### Changed
- Support for PHP 7.0 and 7.1, PHP 5.6 not supported any more
- Method visibility changed from private to protected [PR-636](https://github.com/OXID-eSales/oxideshop_ce/pull/636):
    - `OxidEsales\EshopCommunity\Core\Session::isSerializedBasketValid`
    - `OxidEsales\EshopCommunity\Core\Session::isClassInSerializedObject`
    - `OxidEsales\EshopCommunity\Core\Session::isClassOrNullInSerializedObjectAfterField`
    - `OxidEsales\EshopCommunity\Core\Session::isUnserializedBasketValid`
- Name attribute added to no wysiwyg textarea fields in admin

### Deprecated
- `writeToLog` in `bootstrap.php`
- `\OxidEsales\Eshop\Application\Model\FileChecker::class`
- `\OxidEsales\Eshop\Application\Model\FileCheckerResult::class`
- `\OxidEsales\EshopCommunity\Application\Controller\Admin\DiagnosticsMain::_checkOxidFiles`
- `\OxidEsales\EshopCommunity\Application\Controller\Admin\DiagnosticsMain::_getFileCheckReport`
- `\OxidEsales\EshopCommunity\Application\Controller\Admin\DiagnosticsMain::_getFilesToCheck`
- `\OxidEsales\EshopCommunity\Application\Model\Diagnostics::$_aFileCheckerExtensionList`
- `\OxidEsales\EshopCommunity\Application\Model\Diagnostics::$_aFileCheckerPathList`
- `\OxidEsales\EshopCommunity\Application\Model\Diagnostics::getFileCheckerExtensionList`
- `\OxidEsales\EshopCommunity\Application\Model\Diagnostics::getFileCheckerPathList`
- `\OxidEsales\EshopCommunity\Application\Model\Diagnostics::setFileCheckerExtensionList`
- `\OxidEsales\EshopCommunity\Application\Model\Diagnostics::setFileCheckerPathList`
- `\OxidEsales\EshopCommunity\Application\Model\FileChecker::class`
- `\OxidEsales\EshopCommunity\Application\Model\FileCheckerResult::class`
- `\OxidEsales\EshopCommunity\Core\Base::$_oConfig`
- `\OxidEsales\EshopCommunity\Core\Exception\ExceptionHandler::$_iDebug`
- `\OxidEsales\EshopCommunity\Core\Exception\ExceptionHandler::setIDebug`
- `\OxidEsales\EshopCommunity\Core\Exception\ExceptionHandler::writeExceptionToLog`
- `\OxidEsales\EshopCommunity\Core\Exception\ExceptionHandler::displayOfflinePage`
- `\OxidEsales\EshopCommunity\Core\Exception\ExceptionHandler::displayDebugMessage`
- `\OxidEsales\EshopCommunity\Core\Exception\ExceptionHandler::getFormattedException`
- `\OxidEsales\EshopCommunity\Core\Exception\StandardException::debugOut`
- `\OxidEsales\EshopCommunity\Core\OnlineCaller::_castExceptionAndWriteToLog`

### Removed
- Language constants `source/Application/views/admin/[de,en]/lang.php`:
    - `OXDIAG_CHKVERS_FULLREP`
    - `OXDIAG_CHKVERSION`
    - `OXDIAG_COLL_CHKV_FILE_GET`
    - `OXDIAG_COLL_CHKV_NOTINST`
    - `OXDIAG_COLLECT_CHKVERS`
    - `OXDIAG_COLLECT_CHKVERS_DURATION`
    - `OXDIAG_ERRORMESSAGEVERSIONDOESNOTEXIST`
    - `OXDIAG_ERRORMESSAGEWEBSERVICEISNOTREACHABLE`
    - `OXDIAG_ERRORMESSAGEWEBSERVICERETURNEDNOXML`
    - `OXDIAG_ERRORVERSIONCOMPARE`
    - `OXDIAG_FORM_LIST_ALL_FILES`
    - `OXDIAG_INTROINFORMATION`
    - `OXDIAG_INTROINFORMATION_DATA_TRANSMITTED`
    - `OXDIAG_INTROINFORMATION_FILENAME_TO_BE_CHECKED`
    - `OXDIAG_INTROINFORMATION_MD5_CHECKSUM`
    - `OXDIAG_INTROINFORMATION_MORE_INFORMATION`
    - `OXDIAG_INTROINFORMATION_NO_PERSONAL_INFO`
    - `OXDIAG_INTROINFORMATION_OXID_ESALES_BLOG`
    - `OXDIAG_INTROINFORMATION_REVISION_DETECTED`
    - `OXDIAG_INTROINFORMATION_VERSION_DETECTED`
    - `OXDIAG_OBSOLETE`

### Fixed
- Use error_404_handler in article list controller in place of outdated 404 handling [PR-643](https://github.com/OXID-eSales/oxideshop_ce/pull/643)
- Fix indents in config.inc.php.dist [PR-527](https://github.com/OXID-eSales/oxideshop_ce/pull/527)

## [6.2.4] - 2019-10-29

### Fixed
- Improve gift registry search [#0006698](https://bugs.oxid-esales.com/view.php?id=6698)
- Improve coupon concurrency using [#0006819](https://bugs.oxid-esales.com/view.php?id=6819)

### Security
- [Bug 7023](https://bugs.oxid-esales.com/view.php?id=7023)

## [6.2.3] - 2019-07-30

### Security
- [Bug 7002](https://bugs.oxid-esales.com/view.php?id=7002)

## [6.2.2] 2019-02-21

### Fixed
- Fix issue with shop roles readonly. [Bug 6851](https://bugs.oxid-esales.com/view.php?id=6851)

## [6.2.1] - 2018-07-31

### Added

### Changed
-  `\OxidEsales\EshopCommunity\Application\Component\BasketComponent::getPersistedParameters` filter simplified to allow
   arrays in persparams [PR-641](https://github.com/OXID-eSales/oxideshop_ce/pull/641)

### Deprecated

### Removed

### Fixed
- `\OxidEsales\EshopCommunity\Application\Controller\FrontendController::isVatIncluded` Fixed notices and performance
  improved [PR-642](https://github.com/OXID-eSales/oxideshop_ce/pull/642)

### Security
- [Bug 6818](https://bugs.oxid-esales.com/view.php?id=6818)

## [6.2.0] - 2018-03-27

### Added
- Possibility to delete shipping address via new method:
    - `OxidEsales\Eshop\Application\Component\UserComponent::deleteShippingAddress`
- Possibility to delete user account via new methods:
    - `OxidEsales\EshopCommunity\Application\Controller\AccountController::deleteAccount()`
    - `OxidEsales\EshopCommunity\Application\Controller\AccountController::isUserAllowedToDeleteOwnAccount()`
    - `OxidEsales\EshopCommunity\Application\Controller\AccountController::getAccountDeletionStatus()`
- Possibility for shop users to manage their reviews, configurable by admin:
    - New classes:
        - `OxidEsales\EshopCommunity\Application\Controller\AccountReviewController`
    - New methods:
        - `OxidEsales\EshopCommunity\Application\Controller\AccountController::isUserAllowedToManageOwnReviews`
        - `OxidEsales\EshopCommunity\Application\Controller\AccountController::getReviewAndRatingItemsCount`
        - `OxidEsales\EshopCommunity\Application\Controller\CompareController::isUserAllowedToManageOwnReviews`
        - `OxidEsales\EshopCommunity\Application\Controller\CompareController::getReviewAndRatingItemsCount`
        - `OxidEsales\EshopCommunity\Application\Model\Review::getProductReviewItemsCntByUserId`
        - `OxidEsales\EshopCommunity\Application\Model\Review::getReviewAndRatingListByUserId`
    - New language constants in `Application/translations/[de/en]/lang.php`:
        - `ERROR_REVIEW_AND_RATING_NOT_DELETED`
        - `MY_REVIEWS`
    - New language constants in `Application/views/admin/[de/en]/lang.php`:
        - `SHOP_CONFIG_ALLOW_USERS_MANAGE_REVIEWS`
        - `SHOP_CONFIG_ALLOW_USERS_MANAGE_PRODUCT_REVIEWS`
- For displaying recommendations feature new method introduced:
    - `OxidEsales\EshopCommunity\Core\ViewConfig::getShowSuggest()`
- New settings which are configurable in admin area:
    - `blAllowSuggestArticle` - it's possible to disable recommendation feature.
    - `blAllowUsersToDeleteTheirAccount` - it's possible to allow users to delete their account.
    - `blAllowUsersToManageTheirReviews` - it's possible to allow users to manage their reviews.
- New methods:
    - `OxidEsales\EshopCommunity\Application\Model\User::isMallAdmin()`
    - `OxidEsales\EshopCommunity\Core\Registry::getRequest` [PR-626](https://github.com/OXID-eSales/oxideshop_ce/pull/626)
- Filter by working title in admin Selection lists list [PR-632](https://github.com/OXID-eSales/oxideshop_ce/pull/632)
- Article _oAmountPriceInfo list have unit prices calculated if quantity set for product [PR-619](https://github.com/OXID-eSales/oxideshop_ce/pull/619)
    - `fbrutamountprice` and `fnetamountprice` available for usage in template
    - prices already preformatted with current language/currency settings
- `\OxidEsales\Eshop\Application\Model\Order::finalizeOrder` triggers a complete re-validation of the selected payment
  method.  
  New private methods:
    - `\OxidEsales\EshopCommunity\Application\Model\Order::isValidPaymentId`
    - `\OxidEsales\EshopCommunity\Application\Model\Order::isValidPayment`

### Changed
- Loading for non widget classes via `widget.php` entry point have been declined. To allow a class to be loaded
  via `widget.php` it must extend `\OxidEsales\Eshop\Application\Component\Widget\WidgetController`.
- `SeoEncoderArticle::_prepareArticleTitle` now uses `_getUrlExtension()` method in place of hardcoded `.html` extension [PR-634](https://github.com/OXID-eSales/oxideshop_ce/pull/634).
- Add ^ to version constraint on doctrine/dbal [PR-635](https://github.com/OXID-eSales/oxideshop_ce/pull/635)
- Model performance micro optimizations [PR-646](https://github.com/OXID-eSales/oxideshop_ce/pull/646)

### Deprecated
- Recommendations feature will be moved to separate module:
    - `OxidEsales\EshopCommunity\Application\Controller\SuggestController`
    - `OxidEsales\EshopCommunity\Core\ViewConfig::getShowSuggest()`
    - Config option - `blAllowSuggestArticle`
    - Language constants: `SHOP_CONFIG_ALLOW_SUGGEST_ARTICLE`, `HELP_SHOP_CONFIG_ALLOW_SUGGEST_ARTICLE`
- `sO3SHOPPHP` parameter in `config.inc.php`

### Removed

### Fixed
- Banner image upload is not working [PR-624](https://github.com/OXID-eSales/oxideshop_ce/pull/624)
- imagecreatefromjpeg can't handle sequential jpeg's correctly [PR-627](https://github.com/OXID-eSales/oxideshop_ce/pull/627)
- Support large module list in oxconfig table [PR-633](https://github.com/OXID-eSales/oxideshop_ce/pull/633)
- Use flow theme logo image in offline page [PR-637](https://github.com/OXID-eSales/oxideshop_ce/pull/637)
- Use correct performance checkbox for index page manufacturers [PR-625](https://github.com/OXID-eSales/oxideshop_ce/pull/625)
- VAT message for b2b users with valid company id [PR-495](https://github.com/OXID-eSales/oxideshop_ce/pull/495)

## [6.1.0] - 2018-01-23

### Added
- Added classes:
    - Core\Form\FormFieldsTrimmer
    - Core\Form\FormFieldsTrimmerInterface
- Template blocks:
    - admin_article_variant_selectlist
    - admin_article_variant_extended
    - admin_article_variant_language_edit
    - admin_article_variant_bottom_extended
    - admin_order_remark_type
    - admin_user_remark_type
- New methods:
    - `OxidEsales\EshopCommunity\Core\InputValidator::addValidationError`
    - `OxidEsales\EshopCommunity\Application\Controller\Admin\ActionsMain::checkAccessToEditAction()`
    - `OxidEsales\EshopCommunity\Application\Controller\Admin\AdminController::isNewEditObject()`
    - `OxidEsales\EshopCommunity\Application\Model\Actions::isDefault()`
    - `OxidEsales\EshopCommunity\Core\Model\BaseModel::isPropertyLoaded()`
    - `OxidEsales\EshopCommunity\Application\Controller\TextEditorHandler::disableTextEditor()`
    - `OxidEsales\EshopCommunity\Application\Controller\TextEditorHandler::isTextEditorDisabled()`
    - `OxidEsales\EshopCommunity\Application\Controller\Admin\AdminDetailsController::configureTextEditorHandler()`
    - `OxidEsales\EshopCommunity\Application\Controller\Admin\AdminDetailsController::getTextEditorHandler()`

### Changed
- In voucher series generation, if Coupon Number radio button checked, the number is marked as Required now. [PR-476](https://github.com/OXID-eSales/oxideshop_ce/pull/476)
- Display full field names in product filter dropdown. [PR-614](https://github.com/OXID-eSales/oxideshop_ce/pull/614)
- Use getAdminTplLanguageArray() in Admin only. [PR-592](https://github.com/OXID-eSales/oxideshop_ce/pull/592)
- Delivery dates from past shouldn't be displayed. [PR-543](https://github.com/OXID-eSales/oxideshop_ce/pull/543)
- Readme.md and Contributing.md files are updated.
- CSS adapted in O3-Shop Setup to reflect new design, extracted styles to separate file `Setup/out/src/main.css`
- The function isset on a not loaded property of a model with lazy loading loads the property if it's possible and returns true. To check if property is loaded use BaseModel::isPropertyLoaded()
- admin template `article_main.tpl`

### Deprecated
- \OxidEsales\EshopCommunity\Application\Controller\Admin\ArticleSeo::_getSaveObjectId
- \OxidEsales\EshopCommunity\Application\Component\Widget\ServiceMenu::getCompareItemsCnt
- \OxidEsales\EshopCommunity\Core\Utils::strRot13
- \OxidEsales\EshopCommunity\Core\InputValidator::_addValidationError
- \OxidEsales\EshopCommunity\Application\Model\Order::ORDER_STATE_INVALIDDElADDRESSCHANGED
- \OxidEsales\EshopCommunity\Application\Model\Diagnostics::$_sRevision
- \OxidEsales\EshopCommunity\Application\Model\Diagnostics::getRevision()
- \OxidEsales\EshopCommunity\Application\Model\Diagnostics::setRevision()
- \OxidEsales\EshopCommunity\Application\Model\FileChecker::$_sRevision
- \OxidEsales\EshopCommunity\Application\Model\FileChecker::setRevision()
- \OxidEsales\EshopCommunity\Application\Model\FileChecker::getRevision()
- \OxidEsales\EshopCommunity\Core\Config::getRevision()
- \OxidEsales\EshopCommunity\Core\Controller\BaseController::getRevision()

### Removed
- 'Your market' selection was removed from Setup wizard, as this value is no longer evaluated
- Database transaction was removed from finalizeOrder method. Fixes bug [#6736](https://bugs.oxid-esales.com/view.php?id=6736)

### Fixed
- [Missing translations](https://bugs.oxid-esales.com/view.php?id=6721)
- [Manufacturer Seo urls not properly stored in database](https://bugs.oxid-esales.com/view.php?id=6694)
- [Change robots.txt entry from "Disallow: /agb/" to "Disallow: /AGB/"](https://bugs.oxid-esales.com/view.php?id=6703)
- [Not trimmed ZIP-Codes"](https://bugs.oxid-esales.com/view.php?id=6693)
- [admin/oxajax.php needs to handle module not namespaced ajax container classes](https://bugs.oxid-esales.com/view.php?id=6729)
- [Compare links in lists do not work correctly](https://bugs.oxid-esales.com/view.php?id=5354)
- [Transparent gif looses transparency when generated to different size](https://bugs.oxid-esales.com/view.php?id=3194)
- Additional cache variable for Article::getAttributesDisplayableInBasket [PR-616](https://github.com/OXID-eSales/oxideshop_ce/pull/616)
- [RSS feed for categories not sorted desc by time](https://bugs.oxid-esales.com/view.php?id=6739)
- [VariantHandler always uses brutto price for MD Variants](https://bugs.oxid-esales.com/view.php?id=6761)
- Expire SEO links for correct shop id [PR-594](https://github.com/OXID-eSales/oxideshop_ce/pull/594)
- [Module with namespaces not working on Windows](https://bugs.oxid-esales.com/view.php?id=6737)

## [6.0.0] - 2017-11-17

### Fixed
- [in source/admin/oxajax.php ControllerClassNameResolver is not used for resolving container. Can't create custom drag&drop in mod](https://bugs.oxid-esales.com/view.php?id=6668)
- [admin/oxajax.php needs to handle module namespaced ajax container classes](https://bugs.oxid-esales.com/view.php?id=6711)
- [Disabled controls are not clearly visible as not writable](https://bugs.oxid-esales.com/view.php?id=6702)

## [6.0.0-rc.3] - 2017-11-02

### Changed
- `\OxidEsales\Eshop\Application\Controller\FrontendController::getUserSelectedSorting()`
  checks if element to sort is configured in Admin.
- Removed `exec()` calls in setup.
- Pagination has been changed:
  for example previously it was "Geschenke/100/", now it will be "Geschenke?pgNr=99".
  In addition these pages come with "robots" meta tag "noindex, follow".

### Deprecated
- `\OxidEsales\Eshop\Application\Controller\Admin\AdminController::$_sShopVersion`
- `\OxidEsales\Eshop\Application\Controller\Admin\AdminController::_getShopVersionNr()`
- `\OxidEsales\Eshop\Core\Config::getVersion()`
- In `oxshops` table field - `OXVERSION` is deprecated. This field value will not be updated anymore and will contain
  "6.0.0" value. To retrieve correct shop version `OxidEsales\Eshop\Core\ShopVersion::getVersion()` must be used.
- `\OxidEsales\Eshop\Core\Config::getEdition()`
- In `oxshops` table field - `OXEDITION` is deprecated. To retrieve O3-Shop edition
  facts component should be used: `\OxidEsales\Facts\Facts::getEdition()`.
- `\OxidEsales\Eshop\Application\Controller\Admin\ShopRdfa::submitUrl()`, because GR-Notify page feature was removed.
- `\OxidEsales\Eshop\Application\Controller\Admin\ShopRdfa::getHttpResponseCode()`, because GR-Notify page feature was
  removed.
- Template block in *Application/views/admin/tpl/shop_rdfa.tpl* - `admin_shop_rdfa_submiturl`, because GR-Notify page
  feature was removed.
- Config option blLoadDynContents as it's part of dynamic pages.
- `\OxidEsales\Eshop\Core\ShopControl::$_blHandlerSet`. This property is not used anymore.
- `\OxidEsales\Eshop\Core\WidgetControl::$_blHandlerSet`. This property is not used anymore.

### Removed
- Dynamic pages related code including.
- GR-Notify page feature.

### Fixed
- https://bugs.oxid-esales.com/view.php?id=6474 with PR#457
- https://bugs.oxid-esales.com/view.php?id=6155 with PR#431
- https://bugs.oxid-esales.com/view.php?id=6579 with PR#487
- https://bugs.oxid-esales.com/view.php?id=6465 with PR #458
- https://bugs.oxid-esales.com/view.php?id=6683
- https://bugs.oxid-esales.com/view.php?id=6695
- https://bugs.oxid-esales.com/view.php?id=6716

### Security
- https://bugs.oxid-esales.com/view.php?id=6678


## [6.0.0-rc.2] - 2017-08-15

### Added
- Integrate new Admin UI from digidesk backend UI Kit
- ddoe/wysiwyg-editor-module was added as requirement of O3-Shop Community Edition in composer.json
- Grace period reset email is sent on grace period reset.
- User and admin sessions are detached on E_ERROR type errors (in register_shutdown_function).
- Translation for GENERAL_ARTICLE_OXVARMAXPRICE, [Pull Request 572](https://github.com/OXID-eSales/oxideshop_ce/pull/572), [Pull Request 573](https://github.com/OXID-eSales/oxideshop_ce/pull/573)
- Added mkdir if folders not exist in _copyFile method, [Pull Request 590](https://github.com/OXID-eSales/oxideshop_ce/pull/590)

### Changed
- language constant `HELP_SHOP_CONFIG_SETORDELETECURRENCY`, [Pull Request 547](https://github.com/OXID-eSales/oxideshop_ce/pull/547)
- language constant `SHOP_CONFIG_SETORDELETECURRENCY`, [Pull Request 547](https://github.com/OXID-eSales/oxideshop_ce/pull/547)
- template `admin/tpl/shop_config.tpl`, [Pull Request 547](https://github.com/OXID-eSales/oxideshop_ce/pull/547)
- Css from admin login page moved to `out/admin/src/login.css`, [Pull Request 558](https://github.com/OXID-eSales/oxideshop_ce/pull/558)
- Database migrations and views regeneration is operating system independent which makes O3-Shop installable on Windows.
- Classes of the `\OxidEsales\Eshop\` namespace are real (empty) classes now and called [`unified namespace classes`](http://oxid-eshop-developer-documentation.readthedocs.io/en/latest/modules/using_namespaces_in_modules.html).
- [Pull Request 557: Remove duplicate directory separator](https://github.com/OXID-eSales/oxideshop_ce/pull/557)
- [Pull Request 561: Fixup basket wrapping calculation](https://github.com/OXID-eSales/oxideshop_ce/pull/561)
- Introduce colon and ellipsis, [Pull Request 579](https://github.com/OXID-eSales/oxideshop_ce/pull/579), [Pull Request 581](https://github.com/OXID-eSales/oxideshop_ce/pull/581)

### Deprecated
- iUtfMode in config.inc.php. This property will be removed in the future as the shop will always use UTF-8.
- Class Core/Email: Rename $SMTP_PORT to $smtpPort, [Pull Request 563](https://github.com/OXID-eSales/oxideshop_ce/pull/563)

### Removed
- Azure theme was extracted from the O3-Shop CE repository to [separate repository](https://github.com/OXID-eSales/azure-theme).
    - Azure theme should not be used for new projects.
    - In case there is a need to use azure theme, install it via command: `composer require oxid-esales/azure-theme:^1.4.1`.

### Fixed
- Date formatting in EXCEPTION_LOG.txt: textual representation of the day was replaced by numerical representation (01 to 31)
- iUtfMode in config.inc.php: backwards compatibility restored. This setting was removed, but it is introduced again, as some modules still might use it.
- BaseModel::_update(): backwards compatibility restored. Returns always true on success or throws an exception.
- Removed duplicate directory separators in vendor directory calculation methods, [Pull Request 557](https://github.com/OXID-eSales/oxideshop_ce/pull/557)
- BaseController::executeFunction throws ERROR_MESSAGE_SYSTEMCOMPONENT_CLASSNOTFOUND for metadata v2 modules in some cases, [#0006627](https://bugs.oxid-esales.com/view.php?id=6627)
- Template directories local class cache is cleared on smarty reinitialization [Change](https://github.com/OXID-eSales/oxideshop_ce/blob/90bf9facc7f7d80f48f72e631555d0ac29a3e061/source/Core/UtilsView.php#L82)
- Change primary key of database table `oxstates` to composite, [#0005029](https://bugs.oxid-esales.com/view.php?id=5029)
- Issue with basket reservations causing wrong stock levels in high load scenarios, [#0006102](https://bugs.oxid-esales.com/view.php?id=6102)
- Deactivating a module which extends basket causes shop maintenance mode, [#0006659](https://bugs.oxid-esales.com/view.php?id=6659)
- Pass along shopid to call to _loadFromDb(), [Pull Request 571](https://github.com/OXID-eSales/oxideshop_ce/pull/571)

## [6.0.0-rc.1] - 2017-04-07

### Added
- [Pull Request 425: Compatibility with Apache 2.4](https://github.com/OXID-eSales/oxideshop_ce/pull/425)
- [Metadata version 2.0](http://oxid-eshop-developer-documentation.readthedocs.io/en/latest/modules/metadata/version20.html)
- Added classes and methods:
    - ModuleChainsGenerator::getActiveChain()
    - ModuleList::parseModuleChains()
    - Core\Module\ModuleTranslationPathFinder

### Changed
- [Pull Request 550: replace intval with typecast](https://github.com/OXID-eSales/oxideshop_ce/pull/550)
- [Pull Request 555: Removed a commented debugging line](https://github.com/OXID-eSales/oxideshop_ce/pull/555)
- Module section `extend` in the file metadata.php gets validated since metadata version 2.0.
- Database columns were changed due to unification of O3-Shop editions.
- In case OXID development tools are installed, IDE Helper generator will be run on every composer install/update.
- Not loadable module classes are now shown in `Problematic files` section.
- Only backwards compatible classes (e.g oxarticle) or classes from virtual namespace can be extended by modules.
- PayPal module, which is compatible with O3-Shop, has been added to the compilation.
- Changed templates and blocks:
    - block `admin_order_overview_total`, file `admin/tpl/order_overview.tpl`.
    - template `admin/tpl/order_article.tpl`
    - template `admin/tpl/order_overview.tpl`
    - template `admin/tpl/include/order_info.tpl`

### Deprecated
- Azure theme is deprecated and in next release it will be removed from compilation.
- Deprecated classes and methods: Search for the notation `@deprecated` in the sourcecode.

### Removed
- config.inc.php options `iUtfMode`, `sDefaultDatabaseConnection` and `blSkipEuroReplace` because shop is utf-8.
- config.inc.php option `vendorDirectory`. Instead the constant VENDOR_PATH was introduced.

### Fixed
- Module deactivation/deletion/cleanup issues fixed which occured because of namespaces in modules.


## [6.0-beta.3] - 2017-03-14

## [6.0-beta.2] - 2017-12-13

## [6.0-beta.1] - 2016-11-30

[unreleased]: https://gitlab.o3-shop.com/o3/shop_ce/compare/v1.0.0...b-1.0
[v1.1.0]: https://gitlab.o3-shop.com/o3/shop_ce/-/compare/v1.0.0...v1.1.0
[v1.0.0]: https://gitlab.o3-shop.com/o3/shop_ce/-/tags/v1.0.0
[O3-Shop]: https://www.o3-shop.com/
[6.10.3]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.10.2...v6.10.3
[6.10.2]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.10.1...v6.10.2
[6.10.1]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.10.0...v6.10.1
[6.10.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.9.1...v6.10.0
[6.9.1]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.9.0...v6.9.1
[6.9.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.8.0...v6.9.0
[6.8.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.7.1...v6.8.0
[6.7.2]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.7.1...v6.7.2
[6.7.1]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.7.0...v6.7.1
[6.7.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.6.0...v6.7.0
[6.6.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.5.6...v6.6.0
[6.5.6]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.5.5...v6.5.6
[6.5.5]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.5.4...v6.5.5
[6.5.4]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.5.3...v6.5.4
[6.5.3]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.5.2...v6.5.3
[6.5.2]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.5.1...v6.5.2
[6.5.1]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.5.0...v6.5.1
[6.5.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.4.0...v6.5.0
[6.4.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.3.5...v6.4.0
[6.3.8]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.3.7...b-6.1.x
[6.3.7]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.3.6...v6.3.7
[6.3.6]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.3.5...v6.3.6
[6.3.5]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.3.4...v6.3.5
[6.3.4]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.3.3...v6.3.4
[6.3.3]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.3.2...v6.3.3
[6.3.2]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.3.1...v6.3.2
[6.3.1]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.3.0...v6.3.1
[6.3.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.2.1...v6.3.0
[6.2.4]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.2.3...v6.2.4
[6.2.3]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.2.2...v6.2.3
[6.2.2]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.2.1...v6.2.2
[6.2.1]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.2.0...v6.2.1
[6.2.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.1.0...v6.2.0
[6.1.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.0.0...v6.1.0
[6.0.0]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.0.0-rc.3...v6.0.0
[6.0.0-rc.3]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.0.0-rc.2...v6.0.0-rc.3
[6.0.0-rc.2]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.0.0-rc.1...v6.0.0-rc.2
[6.0.0-rc.1]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.0-beta.3...v6.0.0-rc.1
[6.0-beta.3]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.0-beta.2...v6.0-beta.3
[6.0-beta.2]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.0-beta.1...v6.0-beta.2
[6.0-beta.1]: https://github.com/OXID-eSales/oxideshop_ce/compare/v6.0-beta.1...v6.0-beta.2
