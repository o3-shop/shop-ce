# Project Memory Index

<!--
HOW TO CLASSIFY NEW ENTRIES:
  [!] CRITICAL = always loaded at session start. Use for:
      - things that will cause bugs if ignored (pitfalls, gotchas)
      - conventions every agent must follow before touching code
  (no prefix) REFERENCE = loaded on demand. Use for:
      - how things work (architecture, patterns)
      - lookup knowledge only needed for specific tasks
When a [!] file grows large: split into sub-files, keep a short summary as [!],
add sub-files as reference entries.
-->

Shared memory for all Claude agents working in this repository. Read this first, then open relevant files for detail.

- [!] [Known Pitfalls](known-pitfalls.md) — bugs and mistakes already encountered in this repo
- [Issue-audit traps (2026-06-25)](issue-audit-2026-06-25-traps.md) — board-says-done ≠ code-says-done; #123/#189 not resolved by their siblings; #81 premise stale; close candidates #28/#13/#134
- [!] [Project Conventions](project-conventions.md) — PSR-12, DBAL patterns, namespace rules, Smarty usage
- [!] [Graceful degradation over fail-fast](feedback_graceful-degradation.md) — user-facing flows must not break on missing templates / lang keys / assets — fall back, log, don't block
- [Fetching official EU artwork](reference_eu-official-artwork-fetch.md) — EUR-Lex is WAF-gated; use publications.europa.eu CELLAR (xhtml/pdfa2a manifestations) + PyMuPDF to extract native-res regulation artwork
- [EU guarantee labels (#219)](reference_eu-guarantee-labels.md) — _isFieldEmpty zero-whitelist for inheritable int columns; serving artwork under out/pictures/ makes email embedding free; migrations on oxarticles must registerDoctrineTypeMapping('enum','string')
- [!] [Form input must survive errors](feedback_form-input-preservation.md) — when a form submission is rejected, re-render with submitted values — never make the user re-type
- [!] [Git / PR / merge workflow](feedback_git-pr-workflow.md) — wait-for-instruction cadence; never auto-push; squash-merge default; cs-fixer before every commit
- [Architecture](architecture.md) — DI wiring, module system, key architectural decisions
- [composer update auto-runs migrations](architecture_composer-auto-migrations.md) — since #192 post-update-cmd runs MigrationsRunner (migrate + view regen) behind a guard; skips safely when no DB; must be wired in the o3-shop distribution root too
- [Testing Patterns](testing-patterns.md) — PHPUnit setup, mocking, test structure conventions
- [Contact page Google Map](architecture_contact-page-google-maps.md) — map uses per-theme sGoogleMapsAddr (placeholder default), never the shop contact address; o3-shop#196
- [!] [Theme repos are external](architecture_theme-repos.md) — wave + o3-theme live in separate GitHub repos; their dirs in shop-ce are gitignored snapshots
- [!] [o3-theme migration](project_o3-theme-migration.md) — wave → o3-theme cutover before 2026-05-01; keep new storefront templates portable
- [o3-theme npm audit](project_o3-theme-dep-audit.md) — gate audits only runtime deps (--omit=dev) since #243; build-tool advisories (gulp/braces) no longer block test-all
- [!] [bin/release branch selection & execution gotchas](release-tooling-branch-selection.md) — `--to` does NOT pick the branch (only DefaultBranchResolver does); pre-flight runs last so a missing branch is a `Plan failed:` 404, not a gate error; live mode fires with no confirmation and bare `--dry-run` skips pre-flight entirely
- [!] [Module versioning: one line per shop line](module-versioning-convention.md) — shop-dependent modules branch `b-X.Y`, tag `vX.Y.n`, require shop-ce `~X.Y.0`; `main` follows the newest line; paypal-checkout first; bin/release enforces the tags via `ReleaseLine`
- [bin/release intermediate-node re-tag gap (fixed in shop-ce#157)](release-tooling-intermediate-node-retag-gap.md) — resolver used to "reuse" an intermediate node (the metapackage) while bumping its child pin; the planner now forces `cut-new-tag (downstream changed)`
- [!] [cs-fixer dirties nested clones](cs-fixer-pollutes-nested-clones.md) — ./docker.sh cs-fixer reformats testing-library/themes/demodata clones → aborts bin/release pre-flight; clean them before a cut
- [!] [ExitHandler interface-guard bug](shop-ce-exithandler-interface-guard-bug.md) — bootstrap.php uses class_exists() on the ExitHandlerInterface (always false) → fresh-install Setup redirect dies in a DB-error loop; fix: interface_exists()
- [tinymce-editor module](tinymce-editor-module.md) — admin WYSIWYG editor is a sibling repo; vendors TinyMCE in out/, no test suite; TinyMCE 7 upgrade notes (#194)
- [Module compatibility check](module-compat-check.md) — oe:module:check-compat: never autoload module classes; fixtures under tests/, not named *Test.php
- [!] [Xdebug step debugging](xdebug-step-debugging.md) — ./docker.sh xdebug on|off|status toggle; Colima needs extra_hosts host-gateway for host.docker.internal (the #82 blocker)
- [!] [Console commands & the PHP 7.4 floor](console-commands-and-php-floor.md) — Docker runs PHP 8.2 but the b-1.7 CI floor is 7.4 (b-2.0: 8.2) (no readonly/promotion/trailing-comma in params — slips past local tests); Symfony Console is v3.4 (no Command::SUCCESS, no `:int` on execute()); how to register a command; oe:theme:activate/deactivate/list (#122); b-2.0 `php o3`: lazy shop commands, tag `description` keeps `list` DB-free
- [Core CAPTCHA provider layer (#213)](captcha-provider-layer.md) — pluggable captcha; DI/import conventions; $this->getContainer() pattern; testing-library env gotchas
- [!] [Committed lock pinned to PHP 7.4 floor — never cache vendor/](ci-lockless-composer-vendor-cache.md) — composer.lock is COMMITTED (Dependabot) and MUST be pinned via config.platform.php=7.4.33 or `composer install` fails fast (exit 2) on the 7.4/8.0/8.1 matrix legs. Still never cache vendor/; cache ~/.cache/composer only.
- [Adding a system requirement](reference_adding-a-system-requirement.md) — setup screen + admin System Health are data-driven: 3 touch points (getRequiredModules + `check<CamelCase>()` derived name + `MOD_*`/`SYSREQ_*` lang keys), no template edits; status 0 blocks install
- [Adding a core admin controller](adding-a-core-admin-controller.md) — new core admin controller needs UnifiedNameSpaceClassMap + BackwardsCompatibilityClassMap + ShopControllerMapProvider entries + regenerate, else admin menu → main page
- [!] [Symfony 5.4: services private by default](symfony5-private-services-container-get.md) — container->get(X) throws ServiceNotFoundException "removed or inlined" unless X is public:true; the 3.4->5.4 migration left ContextInterface private (broke UserTest). Mark services fetched by id public; clear container_cache.php after.
- [Theme ↔ shop version compat](reference_theme-shop-version-compat.md) — guard new ViewConfig methods in theme templates with method_exists; old shops fatal otherwise
- [!] [OXID field escaping is two-layered](reference_oxid-field-escaping.md) — admin input is entity-encoded at request level AND Field T_TEXT `->value` htmlspecialchars()es again; use getRawFieldData()+html_entity_decode for GD/plaintext sinks; test text fields with `&`/quotes
- [wave-theme legacy CSS build](reference_wave-theme-legacy-build.md) — rebuilding committed styles.css needs a node:14 container (node-sass), a 3-deep symlink harness for the Gruntfile's ../../../out path, and bootstrap@4.3.1 (package.json's 4.1.3 pin doesn't match the committed CSS)
- [oe:migrate:status / oe:migrate:verify](migration-status-verify-commands.md) — #205 CLI; CE migration state read from oxmigrations_ce (doctrine 2.3.5 stores bare version timestamps) vs source/migration/data/Version*.php
- [Migration E2E matrix](migration-e2e-matrix.md) — #206 tests/Migration/e2e/: OXID 6.4.3 fixture build gotchas, dev-b-1.7 branch-alias, MySQL 8 decode-via-MariaDB-sidecar, phase-based driver + 8-cell GHA matrix
- [Twig engine resolution](twig-engine-resolution.md) — engine chosen per render call (admin=Smarty, storefront=theme's `templateEngine`, e-mails storefront); CMS stays Smarty; docs in docs/twig.md; theme-port pitfalls: ifcontent not Smarty-parsed, BasketItem __call throws, core-escaped getters need |raw; Smarty widget scope leak, T_RAW fields, CMS view data
- [Composer advisory blocking + Smarty](composer-advisory-blocking-smarty.md) — Composer ≥2.9 blocks o3-shop/smarty; ignore-id in the project root, replace must stay
- [Low local coverage = partial run](local-coverage-gate-partial-run.md) — stopOnFailure ends the run early; ~65 % locally vs ~90 % CI means a failing test, rerun with --all-failures
- [Public layout (2.0)](architecture_public-layout.md) — shop/themes/modules in vendor/: path roles, detection, traps (getShopBasePath test hook, classic module autoload, circular Context→Config)
