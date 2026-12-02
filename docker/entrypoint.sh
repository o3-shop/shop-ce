#!/bin/bash
set -e

# Define colors for output
GREEN='\033[0;32m'
BLUE='\033[0;34m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m' # No Color

# Log function
log() {
    echo -e "${BLUE}[$(date '+%Y-%m-%d %H:%M:%S')]${NC} $1"
}

# Error handling function
handle_error() {
    echo -e "${RED}[ERROR] $1${NC}"
    exit 1
}

# Function to set up environment files
setup_environment() {
    log "${YELLOW}Setting up environment files...${NC}"
    
    if [ ! -f .env ]; then
        cp .env.example .env || handle_error "Failed to copy .env.example to .env"
        log "Created .env file from example"
    else
        log ".env file already exists"
    fi
    
    if [ ! -f source/config.inc.php ]; then
        cp source/config.inc.php.dist source/config.inc.php || handle_error "Failed to copy config.inc.php.dist"
        log "Created config.inc.php from distribution template"
    else
        log "config.inc.php already exists"
    fi
}

# Clones a theme repo into source/Application/views/<theme> and symlinks
# source/out/<theme> at its in-tree out/<theme> so Apache serves assets
# directly out of the working tree.
#
# Args: <theme-name> <git-url> [<branch>, default main]
install_theme_from_git() {
    local theme="$1"
    local repo_url="$2"
    local branch="${3:-main}"
    local view_dir="source/Application/views/${theme}"
    local out_dir="source/out/${theme}"

    log "${YELLOW}Installing ${theme} theme...${NC}"

    if [ -d "$view_dir" ] && [ "$(ls -A "$view_dir")" ]; then
        if [ ! -d "$view_dir/.git" ]; then
            handle_error "$(cat <<EOF

Detected old detached snapshot at ${view_dir} (no .git/ subdirectory).
This is the layout the previous wget/unzip bootstrap produced. The entrypoint
now expects a git working tree there so you can pull/commit/push to
${repo_url} directly.

If you have NO uncommitted edits in ${view_dir}, run:

    ./docker.sh stop
    rm -rf ${view_dir} ${out_dir}
    ./docker.sh start

If you DO have uncommitted edits there — be careful: ${view_dir} is gitignored,
so nothing is version-controlled by anything. Steps:

    1. Copy your edits somewhere safe OUTSIDE ${view_dir} (e.g. ~/${theme}-edits/).
    2. Run the three commands above.
    3. After ./docker.sh start, ${view_dir} is a real ${theme} working tree.
       Replay your edits there, then commit and push to ${repo_url}.

Aborting so no work is destroyed.
EOF
            )"
        fi
        log "${theme}: working tree already present, skipping clone"
    else
        log "Cloning ${theme} (branch '${branch}') from ${repo_url}..."
        git clone --branch "$branch" "$repo_url" "$view_dir" \
            || handle_error "Failed to clone ${theme} branch '${branch}' from ${repo_url}"
    fi

    if [ -e "$out_dir" ] && [ ! -L "$out_dir" ]; then
        handle_error "$(cat <<EOF

${out_dir} exists and is a regular directory.
Expected: a symlink pointing to ../Application/views/${theme}/out/${theme}
(so Apache serves theme assets directly out of the working tree).

This is leftover content from the previous wget/unzip bootstrap. Safe to remove:
the canonical assets live under ${view_dir}/out/${theme} now.

Run:

    ./docker.sh stop
    rm -rf ${view_dir} ${out_dir}
    ./docker.sh start

(Removing ${view_dir} too keeps both paths in sync — the next start re-clones
the working tree and re-creates the symlink in one shot.)

Aborting.
EOF
        )"
    fi
    if [ ! -e "$out_dir" ]; then
        mkdir -p source/out || handle_error "Failed to create source/out"
        ln -s "../Application/views/${theme}/out/${theme}" "$out_dir" \
            || handle_error "Failed to create symlink ${out_dir} -> ../Application/views/${theme}/out/${theme}"
    fi

    log "${GREEN}${theme} theme ready${NC}"
}

install_theme() {
    install_theme_from_git wave https://github.com/o3-shop/wave-theme.git
}

install_o3_theme() {
    # O3-Theme 2.x (Twig) lives on b-2.0; main stays the Smarty 1.x line.
    install_theme_from_git o3-theme https://github.com/o3-shop/o3-Theme.git b-2.0
}

# Function to install dependencies
install_dependencies() {
    log "${YELLOW}Installing Composer dependencies...${NC}"
    # The release line's branch alias (e.g. dev-b-1.7), also on feature branches,
    # where composer would guess dev-main. See bin/composer-root-version.php.
    local root_version
    root_version=$(php bin/composer-root-version.php) || handle_error "Could not derive COMPOSER_ROOT_VERSION from composer.json"
    log "Composer root version: '${root_version}'."
    COMPOSER_ROOT_VERSION="$root_version" composer install --no-interaction --optimize-autoloader || handle_error "Composer installation failed"
    log "${GREEN}Dependencies installed successfully${NC}"
}

# Function to configure and start Apache
# listen_on_host_port <container port> <host port> <vhost file>: idempotent, no-op if the host port is empty or equal
listen_on_host_port() {
    local container_port="$1" host_port="$2" vhost="$3"
    [ -z "$host_port" ] || [ "$host_port" = "$container_port" ] && return 0
    grep -qx "Listen ${host_port}" /etc/apache2/ports.conf || echo "Listen ${host_port}" >> /etc/apache2/ports.conf
    sed -i -E "s/<VirtualHost (\*|_default_):${container_port}>/<VirtualHost \1:${container_port} \1:${host_port}>/" "$vhost"
}

start_apache() {
    log "${YELLOW}Configuring and starting Apache...${NC}"
    
    # Enable Apache modules
    a2enmod rewrite || handle_error "Failed to enable Apache rewrite module"
    a2enmod ssl || handle_error "Failed to enable Apache ssl module"

    # The shop URL names the host port (e.g. http://localhost:8080). Listen on it inside the container too, so
    # requests the shop or the tests make to their own URL from inside the container (HTTP integration tests,
    # dynamic image generator) reach Apache instead of failing with "connection refused" (cURL error 7).
    listen_on_host_port 80 "${O3SHOP_PORT_HTTP:-}" /etc/apache2/sites-available/000-default.conf
    listen_on_host_port 443 "${O3SHOP_PORT_HTTPS:-}" /etc/apache2/sites-available/default-ssl.conf

    log "${GREEN}Starting Apache...${NC}"
    rm /tmp/o3setup-running

    apache2-foreground
}

install_testing_library() {
    local repo_url="https://github.com/o3-shop/testing-library.git"
    local satellite_dir="testing-library"
    local symlink_path="vendor/o3-shop/testing-library"

    log "${YELLOW}Installing testing-library satellite...${NC}"

    # The satellite working tree lives at the project top level, not under
    # vendor/, so PhpStorm's Composer integration doesn't auto-exclude it
    # and developers see modified-file indicators inside it without per-IDE
    # config. We symlink vendor/o3-shop/testing-library -> ../../testing-library
    # so composer's autoloader and every path that references the vendor
    # location keeps working unchanged.

    if [ -d "$satellite_dir" ] && [ "$(ls -A "$satellite_dir")" ]; then
        if [ ! -d "$satellite_dir/.git" ]; then
            handle_error "$(cat <<EOF

Detected detached snapshot at ./${satellite_dir}/ (no .git/ subdirectory).
The entrypoint expects a git working tree there so testing-library changes
can be committed and pushed back to ${repo_url} directly.

Run:

    ./docker.sh stop
    rm -rf ${satellite_dir} ${symlink_path}
    ./docker.sh start

Aborting so no work is destroyed.
EOF
            )"
        fi
        log "testing-library: satellite working tree already present, skipping clone"
    else
        log "Cloning testing-library from ${repo_url}..."
        # testing-library branches per shop line; b-2.0 is the O3-Shop 2.0 line.
        git clone --branch b-2.0 "$repo_url" "$satellite_dir" \
            || handle_error "Failed to clone testing-library from ${repo_url}"
    fi

    # Replace the composer-installed real directory with a symlink.
    # Composer puts a real directory here after install_dependencies; we
    # swap it out so the working tree at ./${satellite_dir}/ is used instead.
    if [ -e "$symlink_path" ] && [ ! -L "$symlink_path" ]; then
        log "Replacing composer-installed ${symlink_path} with symlink to satellite..."
        rm -rf "$symlink_path" \
            || handle_error "Failed to remove composer-installed ${symlink_path}"
    fi

    # PHP resolves __DIR__ to the real path of the git clone, so the
    # testing-library's three-level-up vendor path calculation misses.
    # A vendor symlink makes the fallback path resolve to the shop's vendor/.
    if [ ! -e "$satellite_dir/vendor" ]; then
        ln -s "../vendor" "$satellite_dir/vendor" \
            || handle_error "Failed to create ${satellite_dir}/vendor symlink"
    fi

    if [ ! -e "$symlink_path" ]; then
        mkdir -p "$(dirname "$symlink_path")" \
            || handle_error "Failed to create $(dirname "$symlink_path")"
        ln -s "../../${satellite_dir}" "$symlink_path" \
            || handle_error "Failed to symlink ${symlink_path} -> ../../${satellite_dir}"
    fi

    log "${GREEN}testing-library ready${NC}"
}

install_demodata() {
    local repo_url="https://github.com/o3-shop/shop-demodata-ce.git"
    local satellite_dir="shop-demodata-ce"
    local symlink_path="vendor/o3-shop/shop-demodata-ce"

    log "${YELLOW}Installing shop-demodata-ce...${NC}"

    # The satellite working tree lives at the project top level, not under
    # vendor/, so PhpStorm's Composer integration doesn't auto-exclude it
    # and developers see modified-file indicators inside it without per-IDE
    # config. We then symlink vendor/o3-shop/shop-demodata-ce -> ../../<sat>
    # so composer's autoloader and every code path that hardcodes the vendor
    # location (bin/o3-setup, Setup/Utilities::getActiveEditionDemodataPackagePath)
    # keeps working unchanged.

    if [ -e "$symlink_path" ] && [ ! -L "$symlink_path" ]; then
        handle_error "$(cat <<EOF

Detected an old non-symlink directory at ${symlink_path}.
This is the previous layout (real working tree inside vendor/). The entrypoint
now keeps the working tree at the project top level (./${satellite_dir}/) and
symlinks ${symlink_path} -> ../../${satellite_dir} so PhpStorm sees the
satellite outside vendor/.

If you have NO uncommitted edits in ${symlink_path}, run:

    ./docker.sh stop
    rm -rf ${symlink_path}
    ./docker.sh start

If you DO have uncommitted edits there — be careful: ${symlink_path} is
gitignored, so nothing is version-controlled by anything. Steps:

    1. Copy your edits somewhere safe OUTSIDE ${symlink_path}.
    2. Run the three commands above.
    3. After ./docker.sh start, ./${satellite_dir}/ is a real shop-demodata-ce
       working tree. Replay your edits there, commit, push to ${repo_url}.

Aborting so no work is destroyed.
EOF
        )"
    fi

    if [ -d "$satellite_dir" ] && [ "$(ls -A "$satellite_dir")" ]; then
        if [ ! -d "$satellite_dir/.git" ]; then
            handle_error "$(cat <<EOF

Detected detached snapshot at ./${satellite_dir}/ (no .git/ subdirectory).
The entrypoint expects a git working tree there so demodata tweaks can be
committed and pushed back to ${repo_url} directly.

Run:

    ./docker.sh stop
    rm -rf ${satellite_dir}
    ./docker.sh start

(Removing the symlink at ${symlink_path} too if it points to a stale target.)

Aborting so no work is destroyed.
EOF
            )"
        fi
        log "shop-demodata-ce: satellite working tree already present, skipping clone"
    else
        log "Cloning shop-demodata-ce from ${repo_url}..."
        git clone --branch main "$repo_url" "$satellite_dir" \
            || handle_error "Failed to clone shop-demodata-ce from ${repo_url}"
    fi

    if [ ! -e "$symlink_path" ]; then
        mkdir -p "$(dirname "$symlink_path")" \
            || handle_error "Failed to create $(dirname "$symlink_path")"
        ln -s "../../${satellite_dir}" "$symlink_path" \
            || handle_error "Failed to symlink ${symlink_path} -> ../../${satellite_dir}"
    fi

    log "${GREEN}shop-demodata-ce ready${NC}"
}

setup_db() {
  log "${YELLOW}Setting up the database"

  # Database connection parameters - match your PHP setup
  # Taken from .env so a stack can point at another DB container (e.g. MariaDB 11); defaults match the compose "db" service.
  local DB_HOST DB_PORT
  DB_HOST=$(sed -n 's/^O3SHOP_CONF_DBHOST="\{0,1\}\([^"]*\)"\{0,1\}$/\1/p' .env 2>/dev/null | tail -1)
  DB_PORT=$(sed -n 's/^O3SHOP_CONF_DBPORT="\{0,1\}\([^"]*\)"\{0,1\}$/\1/p' .env 2>/dev/null | tail -1)
  DB_HOST=${DB_HOST:-db}
  DB_PORT=${DB_PORT:-3306}
  local DB_USER="o3shop"
  local DB_PWD="o3shop"

  log "${YELLOW}Waiting for database container (timeout 2 mins)..."
  local timeout=120
  local start_time=$(date +%s)

  while ! mysqladmin ping -h "$DB_HOST" -u "$DB_USER" -p"$DB_PWD" --port "$DB_PORT" --silent; do
    log "${YELLOW}Database not ready - retrying in 5s..."
    sleep 5

    # Timeout check
    local current_time=$(date +%s)
    if [ $((current_time - start_time)) -ge $timeout ]; then
      log "${RED}Timeout reached - database not responding"
      exit 1
    fi
  done

  log "${GREEN}Database connection established"
  bin/o3-setup
}



# bin/o3-setup and composer run as root here, so they leave the shop's writable
# directories root-owned. Apache (www-data) must write the Smarty/Twig compile
# dir, logs, generated pictures and exports, or the shop answers with HTTP 500
# and the dynamic image generator cannot create its 404 placeholder.
fix_writable_dirs() {
    log "${YELLOW}Making the shop's writable directories writable for the web user...${NC}"
    local web_user
    web_user=$(. /etc/apache2/envvars && echo "${APACHE_RUN_USER}:${APACHE_RUN_GROUP}")
    local dir
    for dir in source/tmp source/log source/export var; do
        mkdir -p "$dir" || handle_error "Failed to create $dir"
        chown -R "$web_user" "$dir" || handle_error "Failed to chown $dir to $web_user"
    done
    # source/out/pictures holds git-tracked demo pictures in the bind-mounted checkout: a
    # recursive chown would stop the developer's git from rewriting them. Only the directories
    # need to be writable for the web user (directory modes are not tracked by git).
    mkdir -p source/out/pictures/generated || handle_error "Failed to create source/out/pictures/generated"
    find source/out/pictures -type d -exec chmod a+rwx {} + || handle_error "Failed to make source/out/pictures writable"
    log "${GREEN}Writable directories owned by ${web_user}${NC}"
}

install_tinymce_editor() {
    local repo_url="https://github.com/o3-shop/tinymce-editor.git"
    local satellite_dir="tinymce-editor"
    local symlink_path="source/modules/o3-shop/tinymce-editor"

    log "${YELLOW}Installing tinymce-editor module satellite...${NC}"

    # Same satellite pattern as testing-library/shop-demodata-ce: the working
    # tree lives at the project top level (gitignored) so PhpStorm doesn't
    # auto-exclude it and developers see modified-file indicators without
    # per-IDE config. tinymce-editor is an oxideshop-module, so its home is
    # source/modules/<vendor>/<module> (not vendor/); we symlink that path
    # -> ../../../tinymce-editor so OXID discovers the module from the
    # working tree.

    if [ -d "$satellite_dir" ] && [ "$(ls -A "$satellite_dir")" ]; then
        if [ ! -d "$satellite_dir/.git" ]; then
            handle_error "$(cat <<EOF

Detected detached snapshot at ./${satellite_dir}/ (no .git/ subdirectory).
The entrypoint expects a git working tree there so tinymce-editor changes
can be committed and pushed back to ${repo_url} directly.

Run:

    ./docker.sh stop
    rm -rf ${satellite_dir} ${symlink_path}
    ./docker.sh start

Aborting so no work is destroyed.
EOF
            )"
        fi
        log "tinymce-editor: satellite working tree already present, skipping clone"
    else
        log "Cloning tinymce-editor from ${repo_url}..."
        git clone "$repo_url" "$satellite_dir" \
            || handle_error "Failed to clone tinymce-editor from ${repo_url}"
    fi

    # Replace any real directory at the module path with a symlink to the
    # satellite working tree.
    if [ -e "$symlink_path" ] && [ ! -L "$symlink_path" ]; then
        log "Replacing real ${symlink_path} with symlink to satellite..."
        rm -rf "$symlink_path" \
            || handle_error "Failed to remove ${symlink_path}"
    fi

    if [ ! -e "$symlink_path" ]; then
        mkdir -p "$(dirname "$symlink_path")" \
            || handle_error "Failed to create $(dirname "$symlink_path")"
        ln -s "../../../${satellite_dir}" "$symlink_path" \
            || handle_error "Failed to symlink ${symlink_path} -> ../../../${satellite_dir}"
    fi

    log "${GREEN}tinymce-editor module ready${NC}"
}

# Needs the project configuration from setup_db; same step as the CI E2E job.
register_tinymce_editor() {
    # Register once: re-running re-merges the module configuration on every start.
    if grep -qs '^  o3-tinymce-editor:' var/configuration/shops/1.yaml; then
        log "tinymce-editor: module configuration already registered"
        return 0
    fi
    log "${YELLOW}Registering tinymce-editor module configuration...${NC}"
    php bin/oe-console oe:module:install-configuration source/modules/o3-shop/tinymce-editor \
        || log "${RED}tinymce-editor registration failed; the shop starts without it. Run: php bin/oe-console oe:module:install-configuration source/modules/o3-shop/tinymce-editor${NC}"
}

# Main execution
main() {
    echo "setup is running" > /tmp/o3setup-running

    log "${GREEN}Starting shop setup...${NC}"

    setup_environment || exit 127
    install_dependencies || exit 127
    install_testing_library || exit 127
    install_demodata || exit 127
    install_tinymce_editor || exit 127
    # Clone the themes before setup_db: bin/o3-setup activates the default theme.
    install_theme || exit 127
    install_o3_theme || exit 127
    setup_db || exit 127
    register_tinymce_editor || exit 127
    fix_writable_dirs || exit 127
    start_apache || exit 127
}

# Run the script
main

# This line should never be reached as apache2-foreground should keep the container running
exit 1
