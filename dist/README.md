# Public layout entry points

`shop-composer-plugin` copies this directory to `<project>/public/` when the project opts into the
public layout (`"extra": {"oxideshop": {"layout": "public"}}` in the root `composer.json`).
Each file only requires its counterpart in `vendor/o3-shop/shop-ce/source/`.

`setup/index.php` is published as `public/Setup/index.php` only while `.env` is not configured
(it still contains `<dbHost>`); the setup wizard removes it after a successful installation.

`modules/.gitignore` and `themes/.gitignore` are copied to the project once (never overwritten): they ignore
the Composer links; projects un-ignore their own modules and themes with `!/<dir>/` lines.
