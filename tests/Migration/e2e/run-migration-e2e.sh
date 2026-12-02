#!/usr/bin/env bash
#
# End-to-end migration verification driver (o3-shop/o3-shop#206, Phase 3 of #152).
#
# Migrates a real OXID 6.4.3 CE demodata database (the committed fixture) up to a
# development o3-shop, then gates on `oe:migrate:verify` and app-level asserts.
# Self-contained: spins up its own throwaway DB + PHP containers, so it runs the
# same way locally and in CI (GitHub Actions ubuntu-latest has Docker).
#
# Usage:
#   run-migration-e2e.sh              # run every phase in order (local)
#   run-migration-e2e.sh <phase>      # run a single phase (CI runs one step per phase)
#
# Phases (in order): start-db · load-fixture · provision · install · configure ·
#                    migrate · verify · asserts · cleanup
#
# Parameters (env vars):
#   DB_IMAGE          DB service image            (default: mariadb:10.11; also tested: mariadb:11.8, mysql:8.0)
#   PHP_VERSION       PHP version for o3-shop      (default: 8.2)
#   TARGET_VERSION    COMPOSER_ROOT_VERSION        (default: dev-b-1.7)
#   MIGRATION_E2E_RUN stable id for container names so separate phase invocations
#                     (CI steps) share the same containers (default: o3mig-$$)
#   KEEP=1            leave containers running after an all-phases run (debugging)
#
# TARGET_VERSION note: the intent (#206) is to migrate to the *development* line
# so regressions surface. `dev-b-1.7` is the b-1.7 dev line and resolves via the
# `branch-alias` in composer.json ("dev-b-1.7": "1.7-dev"), which makes the
# shop-ce root satisfy o3-shop/shop-composer-plugin's `^1.2.0`. `1.7.x-dev` is an
# equivalent numeric form. `dev-main` does NOT resolve — shop-ce has no `main`
# branch (its development line is b-1.7), so there is deliberately no alias for it.
#
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$HERE/../../.." && pwd)"

: "${DB_IMAGE:=mariadb:10.11}"
: "${PHP_VERSION:=8.2}"
: "${TARGET_VERSION:=dev-b-1.7}"
: "${MIGRATION_E2E_RUN:=o3mig-$$}"

FIXTURE="$HERE/fixtures/oxid-6.4.3-ce-demodata.sql.gz"
DBNAME=o3migrate
RUN_ID="$MIGRATION_E2E_RUN"
NET="${RUN_ID}-net"; DBC="${RUN_ID}-db"; PHPC="${RUN_ID}-php"; SIDECAR="${RUN_ID}-decode"

# MariaDB 11 images dropped the mysql symlink; MariaDB >= 10.5 ships `mariadb`, MySQL only `mysql`.
# Pick the client inside the container, so registry-prefixed image names work too.
dbcli() { docker exec -i "$DBC" sh -c 'exec "$(command -v mariadb || command -v mysql)" "$@"' dbcli "$@"; }

dbq() { dbcli -uroot -proot -N -e "$1" </dev/null; }        # scalar query helper

# ---- phases ---------------------------------------------------------------

phase_start_db() {
    [ -f "$FIXTURE" ] || { echo "Fixture not found: $FIXTURE (run build-oxid643-fixture.sh)"; exit 1; }
    docker rm -f "$DBC" >/dev/null 2>&1 || true
    docker network create "$NET" >/dev/null 2>&1 || true

    echo "Starting database: $DB_IMAGE"
    local db_extra=""
    case "$DB_IMAGE" in mariadb*) db_extra="--default-authentication-plugin=mysql_native_password" ;; esac
    docker run -d --name "$DBC" --network "$NET" \
        -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE="$DBNAME" \
        "$DB_IMAGE" $db_extra >/dev/null

    # `mysqladmin ping` answers before the root password is applied — poll a real auth'd query.
    echo "Waiting for database to become auth-ready..."
    for _ in $(seq 1 60); do
        dbcli -uroot -proot -e "SELECT 1" </dev/null >/dev/null 2>&1 && { echo "Database ready."; return 0; }
        sleep 2
    done
    echo "Database never became auth-ready"; exit 1
}

phase_load_fixture() {
    echo "Fixture: $(basename "$FIXTURE") ($(du -h "$FIXTURE" | cut -f1) gzipped)"
    # Verify the committed checksum before loading, so fixture corruption or an accidental
    # re-dump is caught rather than silently exercised. The .sha256 holds a bare hash (as
    # written by build-oxid643-fixture.sh), so compare manually — portable across sha256sum
    # (CI/Linux) and shasum (macOS).
    local sha_file="$HERE/fixtures/oxid-6.4.3-ce-demodata.sha256"
    if [ -f "$sha_file" ]; then
        local sha_expected sha_actual
        sha_expected="$(tr -d '[:space:]' < "$sha_file")"
        if command -v sha256sum >/dev/null 2>&1; then sha_actual="$(sha256sum "$FIXTURE" | awk '{print $1}')"
        else sha_actual="$(shasum -a 256 "$FIXTURE" | awk '{print $1}')"; fi
        [ "$sha_expected" = "$sha_actual" ] \
            || { echo "FAIL: fixture checksum mismatch (expected $sha_expected, got $sha_actual)"; exit 1; }
        echo "Fixture checksum OK ($sha_actual)"
    else
        echo "WARNING: no fixture checksum file ($sha_file) — skipping integrity check"
    fi
    case "$DB_IMAGE" in
        mysql:*)
            # MySQL 8.0 removed ENCODE()/DECODE(), so the OXID-encrypted oxconfig /
            # oxuserpayments columns can't be decoded on the target. Decode them on a
            # throwaway MariaDB sidecar (which still has DECODE()), then load the
            # decoded result into MySQL 8. The o3-shop decode migrations then
            # skipIf(MySQL80) harmlessly — the data is already plaintext.
            echo "MySQL 8 target -> decoding OXID columns via MariaDB sidecar ($SIDECAR)"
            docker rm -f "$SIDECAR" >/dev/null 2>&1 || true
            docker run -d --name "$SIDECAR" --network "$NET" \
                -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE="$DBNAME" \
                mariadb:10.11 --default-authentication-plugin=mysql_native_password >/dev/null
            for _ in $(seq 1 60); do
                docker exec "$SIDECAR" mariadb -uroot -proot -e "SELECT 1" >/dev/null 2>&1 && break
                sleep 2
            done
            echo "  - loading fixture into sidecar"
            gunzip -c "$FIXTURE" | docker exec -i "$SIDECAR" mariadb -uroot -proot "$DBNAME"
            echo "  - decoding oxconfig.OXVARVALUE / oxuserpayments.OXVALUE"
            docker exec -i "$SIDECAR" mariadb -uroot -proot "$DBNAME" < "$HERE/lib/decode-mysql8.sql"
            # Transfer only BASE TABLES (views are regenerated later by db_views_generate), so we no
            # longer need --force to swallow MariaDB view-definition errors — a genuine base-table
            # import failure now fails the phase loudly. Load under a relaxed sql_mode so the decoded,
            # non-UTF8 bytes (oxconfig.OXVARVALUE / oxuserpayments.OXVALUE) survive MySQL 8's default
            # strict mode instead of being silently skipped (matching the sidecar decode).
            echo "  - transferring decoded base tables to MySQL 8 (views regenerated later)"
            local base_tables
            base_tables=$(docker exec "$SIDECAR" mariadb -uroot -proot -N -e \
                "SELECT table_name FROM information_schema.tables WHERE table_schema='$DBNAME' AND table_type='BASE TABLE'")
            # shellcheck disable=SC2086  # word-splitting is intentional: pass each table as its own arg
            docker exec "$SIDECAR" mariadb-dump -uroot -proot --no-tablespaces --single-transaction "$DBNAME" $base_tables \
                | dbcli -uroot -proot --init-command="SET SESSION sql_mode=''" "$DBNAME"
            docker rm -f "$SIDECAR" >/dev/null 2>&1 || true
            ;;
        *)
            echo "Importing fixture into $DBNAME ..."
            gunzip -c "$FIXTURE" | dbcli -uroot -proot "$DBNAME"
            ;;
    esac
    # Make the import unmistakably visible in the log AND assert the invariants as hard gates.
    # (echo alone can't fail the phase: a failed $(dbq ...) inside an echo argument still exits 0
    # under `set -euo pipefail`, so a bad/empty load would scroll past to a misleading green.)
    local n_articles n_categories n_tables n_migrations
    n_articles=$(dbq "SELECT COUNT(*) FROM $DBNAME.oxarticles")
    n_categories=$(dbq "SELECT COUNT(*) FROM $DBNAME.oxcategories")
    n_tables=$(dbq "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DBNAME'")
    n_migrations=$(dbq "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DBNAME' AND table_name LIKE 'oxmigrations%'")
    echo "Imported OXID 6.4.3 database:"
    echo "  articles      = $n_articles"
    echo "  categories    = $n_categories"
    echo "  tables+views  = $n_tables"
    echo "  oxmigrations  = $n_migrations (expected 0 — pre-migration state)"
    [ "${n_articles:-0}" -gt 0 ] || { echo "FAIL: fixture load produced no articles"; exit 1; }
    [ "${n_migrations:-0}" -eq 0 ] || { echo "FAIL: fixture already migrated (oxmigrations table present)"; exit 1; }
}

phase_provision() {
    echo "Starting PHP $PHP_VERSION container + provisioning (extensions, Composer)"
    docker rm -f "$PHPC" >/dev/null 2>&1 || true
    docker run -d --name "$PHPC" --network "$NET" -w /app "php:${PHP_VERSION}-cli" sleep infinity >/dev/null
    docker exec "$PHPC" bash -lc '
        set -e
        export DEBIAN_FRONTEND=noninteractive
        # php:7.4-cli / php:8.0-cli are Debian 11 "bullseye", whose packages moved
        # to archive.debian.org after its LTS ended (2026-08-31); deb.debian.org
        # answers 404 for them (o3-shop/o3-shop#262). Newer images are untouched.
        if grep -q "^VERSION_CODENAME=bullseye$" /etc/os-release; then
            printf "%s\n" \
                "deb http://archive.debian.org/debian bullseye main" \
                "deb http://archive.debian.org/debian bullseye-updates main" \
                "deb http://archive.debian.org/debian-security bullseye-security main" \
                > /etc/apt/sources.list
        fi
        apt-get update -qq
        apt-get install -y -qq git unzip libzip-dev libpng-dev libjpeg-dev libfreetype6-dev \
            libonig-dev libxml2-dev libicu-dev libxslt1-dev default-mysql-client >/dev/null
        docker-php-ext-configure gd --with-freetype --with-jpeg >/dev/null
        docker-php-ext-install -j"$(nproc)" pdo_mysql gd zip mbstring soap bcmath intl exif calendar >/dev/null 2>&1
        curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar -o /usr/local/bin/composer
        chmod +x /usr/local/bin/composer
    '
    # git archive keeps the working tree clean (no vendor/ written into the repo). NOTE: it copies
    # the COMMITTED tree at HEAD — uncommitted local edits (e.g. a WIP source/migration/data/
    # Version*.php) are NOT exercised. Commit first when iterating locally. See README caveat.
    echo "Copying o3-shop tree into container (git archive HEAD)"
    git -C "$REPO_ROOT" archive HEAD | docker exec -i "$PHPC" tar x -C /app
}

phase_install() {
    echo "composer update (COMPOSER_ROOT_VERSION=$TARGET_VERSION)"
    # --no-scripts: skip the post-update auto-migrate hook so we migrate explicitly below.
    docker exec -e COMPOSER_ROOT_VERSION="$TARGET_VERSION" -e COMPOSER_MEMORY_LIMIT=-1 "$PHPC" \
        composer update --no-interaction --no-scripts -d /app
}

phase_configure() {
    echo "Configuring o3-shop (.env + config.inc.php) -> $DBC/$DBNAME"
    docker exec "$PHPC" bash -lc "
        set -e; cd /app
        cp .env.example .env
        sed -i \
          -e 's|^O3SHOP_CONF_DBHOST=.*|O3SHOP_CONF_DBHOST=\"$DBC\"|' \
          -e 's|^O3SHOP_CONF_DBNAME=.*|O3SHOP_CONF_DBNAME=\"$DBNAME\"|' \
          -e 's|^O3SHOP_CONF_DBUSER=.*|O3SHOP_CONF_DBUSER=\"root\"|' \
          -e 's|^O3SHOP_CONF_DBPWD=.*|O3SHOP_CONF_DBPWD=\"root\"|' \
          -e 's|^O3SHOP_CONF_SHOPDIR=.*|O3SHOP_CONF_SHOPDIR=\"/app/source\"|' \
          -e 's|^O3SHOP_CONF_COMPILEDIR=.*|O3SHOP_CONF_COMPILEDIR=\"/app/source/tmp\"|' \
          -e 's|^O3SHOP_CONF_SHOPURL=.*|O3SHOP_CONF_SHOPURL=\"http://localhost/\"|' \
          .env
        cp source/config.inc.php.dist source/config.inc.php
        mkdir -p source/tmp source/log && chmod -R 777 source/tmp source/log
    "
}

phase_migrate() {
    # NOTE (known-pitfalls): oe-eshop-db_migrate's 2nd arg is the EDITION filter, not a flag —
    # pass ONLY 'migrations:migrate'. Views regeneration is a separate, mandatory step.
    echo "Running migrations:migrate"
    docker exec "$PHPC" bash -lc 'cd /app && php vendor/bin/oe-eshop-db_migrate migrations:migrate'
    echo "Regenerating database views"
    docker exec "$PHPC" bash -lc 'cd /app && php vendor/bin/oe-eshop-db_views_generate'
    echo "Applied migrations recorded: $(dbq "SELECT COUNT(*) FROM $DBNAME.oxmigrations_ce")"
}

phase_verify() {
    echo "oe:migrate:verify (gate — non-zero fails the run)"
    docker exec "$PHPC" bash -lc 'cd /app && php bin/oe-console oe:migrate:verify'
}

phase_asserts() {
    if [ -x "$HERE/asserts/run-asserts.sh" ]; then
        "$HERE/asserts/run-asserts.sh" "$PHPC" "$DBC" "$NET"
    else
        echo "(app asserts script not present — skipping)"
    fi
}

phase_cleanup() {
    if [ "${KEEP:-0}" = "1" ]; then echo "KEEP=1 -> leaving containers up"; return 0; fi
    echo "Removing containers + network"
    docker rm -f "$DBC" "$PHPC" "$SIDECAR" >/dev/null 2>&1 || true
    docker network rm "$NET" >/dev/null 2>&1 || true
}

# ---- dispatch -------------------------------------------------------------

run_phase() {
    case "$1" in
        start-db)     phase_start_db ;;
        load-fixture) phase_load_fixture ;;
        provision)    phase_provision ;;
        install)      phase_install ;;
        configure)    phase_configure ;;
        migrate)      phase_migrate ;;
        verify)       phase_verify ;;
        asserts)      phase_asserts ;;
        cleanup)      phase_cleanup ;;
        *) echo "Unknown phase: $1"; echo "Phases: start-db load-fixture provision install configure migrate verify asserts cleanup"; exit 2 ;;
    esac
}

if [ "$#" -ge 1 ] && [ "$1" != "all" ]; then
    # Single-phase mode (CI runs one step per phase; no trap — cleanup is its own step).
    run_phase "$1"
else
    # All-phases mode (local): run in order with cleanup on exit.
    trap phase_cleanup EXIT
    for p in start-db load-fixture provision install configure migrate verify asserts; do
        printf '\n==== %s ====\n' "$p"
        run_phase "$p"
    done
    printf '\n==== E2E OK  DB=%s  PHP=%s  TARGET=%s ====\n' "$DB_IMAGE" "$PHP_VERSION" "$TARGET_VERSION"
fi
