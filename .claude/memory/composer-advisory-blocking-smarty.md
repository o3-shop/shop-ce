---
name: composer-advisory-blocking-smarty
description: Composer >= 2.9 blocks o3-shop/smarty (replaces smarty/smarty 2.6.33) and EOL Symfony 3.4/4.4; how it is handled and why the replace stays
type: reference
---

Composer >= 2.9 refuses packages with Packagist security advisories by default, so a plain
`composer create-project o3-shop/o3-shop` failed (o3-shop/o3-shop#289).

- `o3-shop/smarty` declares `replace: smarty/smarty 2.6.33` and inherits all 15 upstream
  advisories. Triage (2026-11-30): 4 real, fixed in o3-shop/smarty#2 (math, mailto,
  escape:javascript, umask; `tests/security-regressions.php`), 1 patched earlier, 10 are
  Smarty 3/4 only. shop-ce's own `oxmailto` had the mailto eval pattern too (shop-ce#288).
- The `replace` must stay: `shop-unified-namespace-generator` and `shop-ide-helper` still
  require `smarty/smarty` by name.
- Fix = `config.policy.advisories.ignore-id` with exactly the triaged IDs + reasons in the
  **project root** (o3-shop/o3-shop#291). A dependency's own `config` (e.g. shop-ce's) does
  nothing for create-project. Prefer ignore-id over ignoring whole packages: new advisories
  still block.
- Check what blocks: resolve with `COMPOSER_NO_SECURITY_BLOCKING=1`, then
  `composer audit --locked` (it does not list advisories inherited via `replace`).
- 1.7 also trips on EOL Symfony 3.4/4.4 (`symfony/config` XXE, `symfony/yaml` DoS); only the
  Symfony 5.4 migration (shop-ce#276) removes those.
