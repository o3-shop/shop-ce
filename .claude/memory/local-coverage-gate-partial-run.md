---
name: local-coverage-gate-partial-run
description: a low local coverage % (~65 %) usually means stopOnFailure ended the run early, not missing tests; rerun with --all-failures
type: reference
---

`tests/phpunit.xml` has `stopOnFailure="true"`. When one test fails, the
coverage run stops there and `check-coverage-threshold.php` reads a clover
report covering only the tests that ran — e.g. 64 % after 4501 of ~10000
tests, while CI reports ~90.7 %. So a far-too-low local coverage number is a
symptom: find the failure first.

- Compare `Tests: N` with CI's count (~10000 on b-1.7, Nov 2026).
- Collect every failure in one pass: `./run-tests.sh --all-failures --coverage`.
- Typical cause on worktree stacks (ports 9000+): tests that assert
  `localhost:8080` or read `O3SHOP_CONF_SHOPURL` / `O3SHOP_CONF_SSLSHOPURL`
  instead of their own fixture URL (shop-ce#285 fixed RssfeedTest + ConfigTest).
