#!/bin/bash

function getMyPath() {
  # Version 1.0.1
  source="${BASH_SOURCE[1]}"
  while [ -h "$source" ]; do
    dir="$(cd -P "$(dirname "$source")" && pwd)"
    source="$(readlink "$source")"
    [[ $source != /* ]] && source="$dir/$source"
  done
  cd -P "$(dirname "$source")" && pwd
}

check_docker_compose() {
    if command -v docker &> /dev/null && docker compose version &> /dev/null; then
        DOCKER_COMPOSE="docker compose"
    elif command -v docker-compose &> /dev/null; then
        DOCKER_COMPOSE="docker-compose"
    else
        echo "Error: Neither 'docker compose' nor 'docker-compose' found"
        exit 1
    fi
    echo "Using command: $DOCKER_COMPOSE"
}

# Wait until the shop container is actually serving before returning.
# After `up -d` returns, the shop entrypoint still runs composer install, the
# DB schema + demodata import and theme setup (~1-2 min on a first run) before
# Apache answers requests. The compose healthcheck (`test ! -f
# /tmp/o3setup-running` + GET /health) flips to "healthy" only once that work is done, so we
# poll it and show progress dots. Note: with the current healthcheck timing
# (interval 5s / retries 20 / start_period 5s) a long first-run setup can make
# the container report "unhealthy" transiently before it goes "healthy" — so we
# treat only "healthy" as done and keep waiting through anything else until the
# timeout. Must be called from the docker/ dir (where $DOCKER_COMPOSE resolves).
wait_for_shop() {
    local shop_cid status i
    local timeout=180   # up to 180 * 2s = 6 minutes

    shop_cid=$($DOCKER_COMPOSE ps -q shop)
    if [ -z "$shop_cid" ]; then
        echo "Warning: could not locate the shop container; skipping the readiness wait."
        return 0
    fi

    echo "Installing Composer dependencies, importing the database + demo data and setting up themes."
    echo "This can take 1-2 minutes on the first run — the shop is not reachable until it finishes."
    printf "Waiting for the shop to become ready"

    for ((i = 1; i <= timeout; i++)); do
        status=$(docker inspect --format '{{.State.Health.Status}}' "$shop_cid" 2>/dev/null || echo starting)
        if [ "$status" = "healthy" ]; then
            echo " ready."
            return 0
        fi
        printf "."
        sleep 2
    done

    echo
    echo "Timed out after $((timeout * 2))s waiting for the shop to become healthy (last status: '$status')."
    echo "Recent shop container logs:"
    docker logs --tail 40 "$shop_cid"
    return 1
}

start_containers() {
    MY_DIR=$(getMyPath)
    cd "$MY_DIR/docker" || { echo "Error: Docker directory not found"; exit 1; }
    check_docker_compose

    # Ensure the shared network exists (idempotent)
    docker network create o3shop-shared 2>/dev/null || true

    if $IS_WORKTREE; then
        MAIN_REPO_DIR=$(echo "$MY_DIR" | sed 's|/.claude/worktrees/.*||')
        MAIN_PROJECT="o3shop-$(basename "$MAIN_REPO_DIR")"
        DB_CONTAINER=$(docker ps -q \
            --filter "label=com.docker.compose.service=db" \
            --filter "label=com.docker.compose.project=$MAIN_PROJECT")
        if [ -z "$DB_CONTAINER" ]; then
            echo "ERROR: Shared MariaDB is not running."
            echo "  Start the main repo first: cd $MAIN_REPO_DIR && ./docker.sh start"
            exit 1
        fi
        DBROOT=$(grep "^O3SHOP_CONF_DBROOT=" "$MY_DIR/.env.example" | cut -d= -f2- | tr -d '"')
        echo "Creating database ${O3SHOP_CONF_DBNAME} in shared MariaDB..."
        # MariaDB 11 images ship no `mysql` binary, MySQL images no `mariadb`: use whichever exists.
        if ! docker exec "$DB_CONTAINER" sh -c 'exec "$(command -v mariadb || command -v mysql)" "$@"' db-client \
            -uroot -p"${DBROOT}" -e \
            "CREATE DATABASE IF NOT EXISTS \`${O3SHOP_CONF_DBNAME}\`;
             GRANT ALL ON \`${O3SHOP_CONF_DBNAME}\`.* TO 'o3shop'@'%';"; then
            echo "ERROR: Could not create database ${O3SHOP_CONF_DBNAME} in the shared MariaDB (see message above)."
            exit 1
        fi
    fi

    COMPOSE_PROFILES=""
    $IS_WORKTREE || COMPOSE_PROFILES="--profile db"

    echo "Pulling latest Docker images..."
    $DOCKER_COMPOSE pull
    echo "Starting Docker containers..."
    $DOCKER_COMPOSE $COMPOSE_PROFILES up -d
    if [ $? -ne 0 ]; then
        echo "Error: Failed to start Docker containers"
        exit 1
    fi

    wait_for_shop || exit 1

    echo "Docker containers started successfully"
    $DOCKER_COMPOSE ps
    echo "
+----------------+------------------------------------------+
| Credentials    |                                          |
+----------------+------------------------------------------+
| Shop URL       | http://localhost:${O3SHOP_PORT_HTTP}      |
| Admin URL      | http://localhost:${O3SHOP_PORT_HTTP}/admin/ |
| Shop URL (SSL) | https://localhost:${O3SHOP_PORT_HTTPS} (self-signed) |
| Admin Login    | admin@example.com                        |
| Admin Password | admin123                                 |
+----------------+------------------------------------------+
| Mailpit URL    | http://localhost:${O3SHOP_PORT_MAILPIT}   |
+----------------+------------------------------------------+
| Adminer URL    | http://localhost:${O3SHOP_PORT_ADMINER}   |
| DB Root User   | root                                     |
| DB Root PW     | supersecret                              |
| Database       | ${O3SHOP_CONF_DBNAME}                    |
+----------------+------------------------------------------+
"
    return 0
}

stop_containers() {
    MY_DIR=$(getMyPath)
    cd "$MY_DIR/docker" || { echo "Error: Docker directory not found"; exit 1; }
    check_docker_compose

    # When stopping the main repo, tear down all worktree stacks first
    if ! $IS_WORKTREE; then
        WORKTREE_PROJECTS=$(docker ps \
            --format '{{index .Labels "com.docker.compose.project.working_dir"}}|{{index .Labels "com.docker.compose.project"}}' \
            2>/dev/null \
            | awk -F'|' '$1 ~ /\.claude\/worktrees\// {print $2}' \
            | sort -u)
        for project in $WORKTREE_PROJECTS; do
            echo "Stopping worktree stack: $project"
            $DOCKER_COMPOSE -p "$project" down
        done
    fi

    echo "Stopping Docker containers..."
    $DOCKER_COMPOSE down
    if [ $? -eq 0 ]; then
        echo "Docker containers stopped successfully"
    else
        echo "Error: Failed to stop Docker containers"
        exit 1
    fi
}

rebuild_containers() {
    MY_DIR=$(getMyPath)
    rm -f "$MY_DIR/runned.txt"
    rm -f "$MY_DIR/source/tmp/"*.txt
    rm -f "$MY_DIR/source/tmp/"*.php
    rm -f "$MY_DIR/source/tmp/smarty/"*.php
    cd "$MY_DIR/docker" || { echo "Error: Docker directory not found"; exit 1; }
    check_docker_compose

    docker network create o3shop-shared 2>/dev/null || true

    COMPOSE_PROFILES=""
    $IS_WORKTREE || COMPOSE_PROFILES="--profile db"

    echo "Pulling latest Docker images..."
    $DOCKER_COMPOSE pull
    $DOCKER_COMPOSE build --no-cache
    echo "Starting Docker containers..."
    $DOCKER_COMPOSE $COMPOSE_PROFILES up -d
    if [ $? -eq 0 ]; then
        echo "Docker containers started successfully"
        $DOCKER_COMPOSE ps
        return 0
    else
        echo "Error: Failed to start Docker containers"
        exit 1
    fi
}

run_tests() {
  GREEN='\033[0;32m'
  YELLOW='\033[1;33m'
  RED='\033[0;31m'
  NC='\033[0m'

  MY_DIR=$(getMyPath)
  cd "$MY_DIR/docker" || { echo "Error: Docker directory not found"; exit 1; }
  check_docker_compose

  if ! $DOCKER_COMPOSE ps shop 2>/dev/null | grep -q "Up\|running"; then
      echo -e "${RED} ✗ shop container is NOT running – aborting. ${NC}"
      exit 1
  fi

  echo -e "${GREEN}✓ shop container is running – executing tests${NC}"

  # Clear the application cache before the suite — stale Smarty / module /
  # container caches have masked real failures in the past (a stale class map
  # let a deleted class still resolve, an old Smarty template hid a syntax
  # fix, etc.). Cheap to run; eliminates a class of false-greens.
  echo -e "${GREEN}✓ Clearing application cache (oe:cache:clear)...${NC}"
  $DOCKER_COMPOSE exec shop php /var/www/html/bin/oe-console oe:cache:clear || {
      echo -e "${RED} ✗ oe:cache:clear failed – aborting before tests run. ${NC}"
      exit 1
  }

  $DOCKER_COMPOSE exec shop ./run-tests.sh "$@"
}

run_php_cs_fixer() {
  GREEN='\033[0;32m'
  RED='\033[0;31m'
  NC='\033[0m'

  MY_DIR=$(getMyPath)
  cd "$MY_DIR/docker" || { echo "Error: Docker directory not found"; exit 1; }
  check_docker_compose

  if ! $DOCKER_COMPOSE ps shop 2>/dev/null | grep -q "Up\|running"; then
      echo -e "${RED} ✗ shop container is NOT running – aborting. ${NC}"
      exit 1
  fi

  if $DOCKER_COMPOSE exec shop php-cs-fixer --version &> /dev/null; then
      echo -e "${GREEN}✓ Running php-cs-fixer...${NC}"
      $DOCKER_COMPOSE exec shop php-cs-fixer fix || true
  else
      echo -e "${RED}php-cs-fixer not found in shop container. Please install it!${NC}"
      exit 1
  fi

  cd "$MY_DIR"
}

run_quarantine_tests() {
  GREEN='\033[0;32m'
  RED='\033[0;31m'
  NC='\033[0m'

  MY_DIR=$(getMyPath)
  cd "$MY_DIR/docker" || { echo "Error: Docker directory not found"; exit 1; }
  check_docker_compose

  if ! $DOCKER_COMPOSE ps shop 2>/dev/null | grep -q "Up\|running"; then
      echo -e "${RED} ✗ shop container is NOT running – aborting. ${NC}"
      exit 1
  fi

  echo -e "${GREEN}✓ Running quarantine tests (slow / special tests)${NC}"
  $DOCKER_COMPOSE exec shop ./run-tests.sh --quarantine
}

toggle_xdebug() {
  GREEN='\033[0;32m'
  YELLOW='\033[1;33m'
  RED='\033[0;31m'
  NC='\033[0m'

  MY_DIR=$(getMyPath)
  local dist="$MY_DIR/docker/xdebug/zz-xdebug-debug.ini.dist"
  local active="$MY_DIR/docker/xdebug/zz-xdebug-debug.ini"

  # status needs no container and no docker — just report host-file presence.
  if [ "$1" = "status" ]; then
      if [ -f "$active" ]; then
          echo -e "${GREEN}xdebug step debugging: ON${NC}"
      else
          echo -e "${YELLOW}xdebug step debugging: OFF${NC} (coverage-only default)"
      fi
      return 0
  fi

  if [ "$1" != "on" ] && [ "$1" != "off" ]; then
      echo "Usage: $0 xdebug <on|off|status>"
      exit 1
  fi

  cd "$MY_DIR/docker" || { echo "Error: Docker directory not found"; exit 1; }
  check_docker_compose

  if ! $DOCKER_COMPOSE ps shop 2>/dev/null | grep -q "Up\|running"; then
      echo -e "${RED} ✗ shop container is NOT running – start it first with './docker.sh start'. ${NC}"
      exit 1
  fi

  if [ "$1" = "on" ]; then
      if [ ! -f "$dist" ]; then
          echo -e "${RED}Template not found: $dist${NC}"
          exit 1
      fi
      cp "$dist" "$active" || { echo -e "${RED}Failed to write $active${NC}"; exit 1; }
      $DOCKER_COMPOSE exec shop apache2ctl graceful || { echo -e "${RED}Apache reload failed; the PHP config is unchanged until the next restart.${NC}"; exit 1; }
      echo -e "${GREEN}✓ xdebug step debugging ENABLED.${NC}"
      echo -e "${YELLOW}  → Start your IDE's debug listener on port 9003, then load a page.${NC}"
      echo -e "${YELLOW}  → Connection log: $DOCKER_COMPOSE exec shop cat /tmp/xdebug.log${NC}"
      echo -e "${YELLOW}  → Setup guide: docs/development/xdebug-step-debugging.md${NC}"
  else
      rm -f "$active"
      $DOCKER_COMPOSE exec shop apache2ctl graceful || { echo -e "${RED}Apache reload failed; the PHP config is unchanged until the next restart.${NC}"; exit 1; }
      echo -e "${GREEN}✓ xdebug step debugging DISABLED (coverage-only).${NC}"
  fi

  cd "$MY_DIR"
}

run_npm_audits() {
  GREEN='\033[0;32m'
  RED='\033[0;31m'
  YELLOW='\033[1;33m'
  NC='\033[0m'

  MY_DIR=$(getMyPath)
  cd "$MY_DIR/docker" || { echo "Error: Docker directory not found"; exit 1; }
  check_docker_compose

  if ! $DOCKER_COMPOSE ps shop 2>/dev/null | grep -q "Up\|running"; then
      echo -e "${RED} ✗ shop container is NOT running – aborting. ${NC}"
      exit 1
  fi

  # Themes audited as part of the regular test suite. Wave's production
  # dependencies (jQuery 3.7.1, Bootstrap 4.6.2 incl. Popper, jQuery UI widget factory) audit clean since
  # o3-shop/o3-shop#173; its build tooling (grunt) still carries glob/minimatch
  # advisories with no patched release, which --omit=dev below keeps out of the gate.
  local audit_themes=("o3-theme" "wave")

  # Audit only the theme's production dependencies (--omit=dev: bootstrap,
  # @popperjs/core, splide; wave: jquery, jquery-ui, bootstrap), which are bundled
  # into out/. The build tooling (gulp/grunt, del, …) is skipped: its known advisory (GHSA-vfj7-8cjw-p6xm in
  # braces, no patched version) would otherwise block every test run — see
  # o3-shop/o3-shop#243. Not covered: hand-vendored copies in out/…/js —
  # PhotoSwipe 4.1.1 (a devDependency, o3-shop#245) and jQuery 2.2.4 (not in
  # package.json, loaded only with the theme option activateJquery, o3-shop#246).
  echo "---------------------------"
  echo "Running npm audit (runtime dependencies):"
  echo "---------------------------"

  for theme in "${audit_themes[@]}"; do
      local theme_path="source/Application/views/${theme}"
      if ! $DOCKER_COMPOSE exec shop test -f "/var/www/html/${theme_path}/package.json"; then
          echo -e "${YELLOW}⚠ Skipping npm audit for ${theme} — no package.json found.${NC}"
          continue
      fi
      if ! $DOCKER_COMPOSE exec shop test -f "/var/www/html/${theme_path}/package-lock.json"; then
          # An old dev checkout still on the theme's 1.x branch; npm audit would fail with ENOLOCK.
          echo -e "${YELLOW}⚠ Skipping npm audit for ${theme} — no package-lock.json found (theme checkout on an old branch?). Fix: git -C ${theme_path} checkout b-2.0${NC}"
          continue
      fi
      echo -e "${GREEN}✓ Auditing ${theme_path}...${NC}"
      if ! $DOCKER_COMPOSE exec -w "/var/www/html/${theme_path}" shop npm audit --omit=dev; then
          echo -e "${RED}"
          echo "================================================================================"
          echo " ✗ npm audit reported vulnerabilities in ${theme}."
          echo "================================================================================"
          echo -e "${NC}"
          echo "What to do:"
          echo ""
          echo "  1. Re-read the report above (advisory titles + affected packages)."
          echo ""
          echo "  2. Apply the auto-fix (preferred — patch/minor bumps only):"
          echo ""
          echo "       $DOCKER_COMPOSE exec -w /var/www/html/${theme_path} \\"
          echo "                   shop npm audit fix --omit=dev"
          echo ""
          echo "     If only 'npm audit fix --omit=dev --force' resolves it, review the breaking"
          echo "     changes carefully before accepting (it may bump a major version)."
          echo ""
          echo "  3. Rebuild the theme bundle so the fix lands in the runtime CSS/JS:"
          echo ""
          echo "       $DOCKER_COMPOSE exec -w /var/www/html/${theme_path} \\"
          echo "                   shop $([ "$theme" = wave ] && echo 'npm run build' || echo 'npx gulp prod')"
          echo ""
          echo "  4. Commit the updated package-lock.json (and rebuilt out/...) inside"
          echo "     the ${theme} repo — NOT shop-ce. Themes are separate git repos."
          echo ""
          echo "  5. Re-run './docker.sh test-all' to confirm the gate is now green."
          echo ""
          echo "If a vuln cannot be fixed promptly (e.g. no patch upstream), document the"
          echo "reason in .claude/memory/project_${theme}-dep-audit.md and raise it with"
          echo "the team. Do not silence this gate."
          echo ""
          exit 1
      fi
      echo -e "${GREEN}✓ npm audit clean for ${theme} (runtime dependencies).${NC}"
  done

  cd "$MY_DIR"
}

run_composer_audit() {
  RED='\033[0;31m'
  NC='\033[0m'
  cd "$MY_DIR/docker" || { echo "Error: Docker directory not found"; exit 1; }
  check_docker_compose
  echo "---------------------------"
  echo "Running composer audit:"
  echo "---------------------------"
  # Known advisories are ignored in composer.json (config.policy.advisories).
  $DOCKER_COMPOSE exec -w /var/www/html shop composer audit --locked --abandoned=report \
    || { echo -e "${RED}✗ composer audit found vulnerable packages. Update them (composer update <package>) before continuing.${NC}"; exit 1; }
  cd "$MY_DIR"
}

run_full_test_with_cs_fixer() {
  run_composer_audit
  run_npm_audits
  run_php_cs_fixer
  echo ""
  echo "---------------------------"
  echo "Now running tests:"
  echo "---------------------------"
  run_tests
}

run_full_test_with_coverage() {
  run_composer_audit
  run_npm_audits
  run_php_cs_fixer
  echo ""
  echo "---------------------------"
  echo "Now running tests with coverage:"
  echo "---------------------------"
  run_tests --coverage
  TEST_EXIT_CODE=$?
  if [ $TEST_EXIT_CODE -ne 0 ]; then
    return $TEST_EXIT_CODE
  fi

  echo ""
  echo "---------------------------"
  echo "Checking coverage threshold:"
  echo "---------------------------"

  check_docker_compose

  $DOCKER_COMPOSE exec shop php /var/www/html/bin/check-coverage-threshold.php \
    --clover /var/www/html/coverage/coverage.xml \
    --threshold "${COVERAGE_THRESHOLD:-90}"
}

MY_DIR=$(getMyPath)

# Detect whether we are running inside a git worktree
IS_WORKTREE=false
[[ "$MY_DIR" == *".claude/worktrees/"* ]] && IS_WORKTREE=true

# Compose project name: unique per checkout directory
COMPOSE_PROJECT_NAME="o3shop-$(basename "$MY_DIR")"

# Port block: deterministic hash of directory name for worktrees
if $IS_WORKTREE; then
    HASH=$(echo -n "$(basename "$MY_DIR")" | cksum | cut -d' ' -f1)
    BLOCK=$(( HASH % 90 ))
    O3SHOP_PORT_HTTP=$(( 9000 + BLOCK * 10 ))
    O3SHOP_PORT_ADMINER=$(( O3SHOP_PORT_HTTP + 1 ))
    O3SHOP_PORT_MAILPIT=$(( O3SHOP_PORT_HTTP + 2 ))
    O3SHOP_PORT_SMTP=$(( O3SHOP_PORT_HTTP + 3 ))
    O3SHOP_PORT_HTTPS=$(( O3SHOP_PORT_HTTP + 4 ))
    O3SHOP_CONF_DBNAME="o3shop_${O3SHOP_PORT_HTTP}"
else
    O3SHOP_PORT_HTTP=8080
    O3SHOP_PORT_ADMINER=8081
    O3SHOP_PORT_MAILPIT=8025
    O3SHOP_PORT_SMTP=1025
    O3SHOP_PORT_HTTPS=8443
fi

# Bootstrap .env if missing
if [ ! -f "$MY_DIR/.env" ]; then
    cp "$MY_DIR/.env.example" "$MY_DIR/.env" || { echo "Failed to copy .env.example to .env"; exit 1; }
    echo "Created .env file from example"
fi

# For worktrees: patch project .env with the computed DBNAME and SHOP URLs so
# the shop installer uses the right database and generates correct URLs.
# SSLSHOPURL is stripped and re-written with an explicit value too: .env.example
# defines it as "${O3SHOP_CONF_SHOPURL}", and since we re-append SHOPURL at the
# end, that interpolation would become a forward reference Dotenv cannot resolve
# (leaving the literal "${O3SHOP_CONF_SHOPURL}" in every SSL link). Writing it
# explicitly avoids the ordering trap entirely.
if $IS_WORKTREE; then
    grep -v "^O3SHOP_CONF_DBNAME=\|^O3SHOP_CONF_SHOPURL=\|^O3SHOP_CONF_SSLSHOPURL=" "$MY_DIR/.env" > "$MY_DIR/.env.tmp"
    echo "O3SHOP_CONF_DBNAME=\"${O3SHOP_CONF_DBNAME}\"" >> "$MY_DIR/.env.tmp"
    echo "O3SHOP_CONF_SHOPURL=\"http://localhost:${O3SHOP_PORT_HTTP}\"" >> "$MY_DIR/.env.tmp"
    echo "O3SHOP_CONF_SSLSHOPURL=\"http://localhost:${O3SHOP_PORT_HTTP}\"" >> "$MY_DIR/.env.tmp"
    mv "$MY_DIR/.env.tmp" "$MY_DIR/.env"
fi

# O3SHOP_DB_IMAGE sticks once set (docker/.env is rebuilt on every call), so a later plain start
# cannot recreate the db container with an older image on a newer datadir.
DB_IMAGE_KEPT="${O3SHOP_DB_IMAGE:-$(grep "^O3SHOP_DB_IMAGE=" "$MY_DIR/docker/.env" 2>/dev/null | cut -d= -f2-)}"

# Always regenerate docker/.env so port vars and project name are current
{
    [ -n "$DB_IMAGE_KEPT" ] && echo "O3SHOP_DB_IMAGE=${DB_IMAGE_KEPT}"
    grep "^O3SHOP_CONF_DBUSER=" "$MY_DIR/.env.example"
    grep "^O3SHOP_CONF_DBPWD=" "$MY_DIR/.env.example"
    grep "^O3SHOP_CONF_DBROOT=" "$MY_DIR/.env.example"
    if $IS_WORKTREE; then
        echo "O3SHOP_CONF_DBNAME=${O3SHOP_CONF_DBNAME}"
    else
        grep "^O3SHOP_CONF_DBNAME=" "$MY_DIR/.env.example"
    fi
    echo "O3SHOP_PORT_HTTP=${O3SHOP_PORT_HTTP}"
    echo "O3SHOP_PORT_HTTPS=${O3SHOP_PORT_HTTPS}"
    echo "O3SHOP_PORT_ADMINER=${O3SHOP_PORT_ADMINER}"
    echo "O3SHOP_PORT_MAILPIT=${O3SHOP_PORT_MAILPIT}"
    echo "O3SHOP_PORT_SMTP=${O3SHOP_PORT_SMTP}"
    echo "O3SHOP_PHP_VERSION=${O3SHOP_PHP_VERSION:-8.2}"
    echo "COMPOSE_PROJECT_NAME=${COMPOSE_PROJECT_NAME}"
} > "$MY_DIR/docker/.env"

case "$1" in
    start)
        start_containers || exit 127
        ;;
    stop)
        stop_containers || exit 127
        ;;
    rebuild)
        rebuild_containers || exit 127
        ;;
    test)
        shift
        run_tests "$@" || exit 127
        ;;
    test-all)
        run_full_test_with_cs_fixer || exit 127
        ;;
    test-all-coverage)
        run_full_test_with_coverage || exit 127
        ;;
    quarantine)
        run_quarantine_tests || exit 127
        ;;
    cs-fixer)
        run_php_cs_fixer || exit 127
        ;;
    phpstan)
        shift
        cd "$MY_DIR/docker" && check_docker_compose && $DOCKER_COMPOSE exec shop vendor/bin/phpstan analyse --memory-limit=2G "$@" || exit 127
        ;;
    rector)
        shift
        cd "$MY_DIR/docker" && check_docker_compose && $DOCKER_COMPOSE exec shop vendor/bin/rector process --dry-run "$@" || exit 127
        ;;
    xdebug)
        shift
        toggle_xdebug "$@" || exit 127
        ;;
    playwright)
        shift
        cd "$MY_DIR/tests/Acceptance/playwright" || exit 127
        if [ ! -d node_modules ]; then
            echo "Installing Playwright dependencies (one-time)..."
            npm install || exit 127
            npx playwright install chromium || exit 127
        fi
        export SHOP_CONTAINER="${COMPOSE_PROJECT_NAME}-shop-1"
        npx playwright test "$@" || exit 127
        ;;
    *)
        echo "Usage: $0 <command> [options]"
        echo ""
        echo "Commands:"
        echo "  start        Start Docker containers"
        echo "  stop         Stop Docker containers"
        echo "  rebuild      Rebuild Docker containers from scratch"
        echo ""
        echo "  test         Run unit tests (pass extra args to phpunit)"
        echo "  test-all     Run php-cs-fixer, then full test suite"
        echo "  test-all-coverage  Run php-cs-fixer, then full test suite with coverage report"
        echo "  cs-fixer     Run php-cs-fixer on the entire codebase"
        echo "  phpstan      Run PHPStan (new errors only; old ones are in phpstan-baseline.neon)"
        echo "  rector       Show Rector's proposed refactorings (dry run)"
        echo "  xdebug       Toggle step debugging: $0 xdebug <on|off|status>"
        echo "  quarantine   Run slow/special @group quarantine tests only"
        echo "  playwright   Run the Playwright browser test suite (auto-installs deps on first run)"
        echo ""
        echo "Options for 'test':"
        echo "  --fast           Skip shop install, call phpunit directly"
        echo "  --coverage       Generate coverage reports (clover, html, junit)"
        echo "  --all-failures   Don't stop at the first failure — run the full"
        echo "                   suite and collect every failure in one pass."
        echo "                   Use when one fix dominoes into many test"
        echo "                   updates (seed-data changes, fixture renames)."
        echo ""
        echo "Examples:"
        echo "  $0 start"
        echo "  $0 test --fast tests/Unit/Core/ConfigTest.php"
        echo "  $0 test --all-failures"
        echo "  $0 test-all"
        echo "  $0 quarantine"
        exit
        ;;
esac

exit 0
