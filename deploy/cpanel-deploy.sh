#!/bin/bash
# ARENA deploy for cPanel shared hosting (sports.ivinarpark.academy).
#
# cPanel's Git Version Control runs this from .cpanel.yml after it pulls the
# `production` branch. That branch is built by deploy/build-production.sh
# and already holds vendor/ and the built front end, so the host needs PHP
# only: no Node, no Composer, no rsync. It can also be run by hand over SSH:
#   cd ~/repositories/IvinarParkSports && git pull && bash deploy/cpanel-deploy.sh
#
# Layout on the server:
#   ~/repositories/IvinarParkSports   the cPanel clone (production branch)
#   ~/arena                           the app, outside the web root (.env lives here)
#   ~/public_html/sports              the subdomain's document root: public/ only,
#                                     with an index.php that boots ~/arena
#
# Override the folders with ARENA_APP_DIR / ARENA_WEB_DIR if the host differs.

set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP="${ARENA_APP_DIR:-$HOME/arena}"
WEB="${ARENA_WEB_DIR:-$HOME/public_html/sports}"

say() { printf '[arena-deploy] %s\n' "$*"; }
fail() { say "ERROR: $*" >&2; exit 1; }

# --- PHP: the CLI binary must be 8.3+ (cPanel's default `php` may be older) ---
PHP=""
for candidate in \
    "${ARENA_PHP:-}" \
    /opt/cpanel/ea-php84/root/usr/bin/php \
    /opt/cpanel/ea-php83/root/usr/bin/php \
    /usr/local/bin/php \
    "$(command -v php || true)"; do
    if [ -n "$candidate" ] && [ -x "$candidate" ] \
        && "$candidate" -r 'exit(PHP_VERSION_ID >= 80300 && extension_loaded("pdo_mysql") ? 0 : 1);' 2>/dev/null; then
        PHP="$candidate"
        break
    fi
done
[ -n "$PHP" ] || fail "No PHP 8.3+ CLI with pdo_mysql found. Set ARENA_PHP in .cpanel.yml to the ea-php83/84 binary."
say "Using $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

[ -f "$REPO/vendor/autoload.php" ] || fail "vendor/ is missing: deploy the 'production' branch, not 'main'."
[ -f "$REPO/public/build/manifest.json" ] || fail "public/build is missing: deploy the 'production' branch, not 'main'."

mkdir -p "$APP" "$WEB"

artisan() { (cd "$APP" && "$PHP" artisan "$@"); }

# mirror SRC DST [KEEP...]: make DST's top level match SRC (shared hosts often
# lack rsync). Each entry is copied beside its old copy and then swapped in.
# Names in KEEP are neither copied nor deleted.
mirror() {
    local src="$1" dst="$2" name keep
    shift 2
    mkdir -p "$dst"
    for path in "$src"/* "$src"/.[!.]* "$src"/..?*; do
        [ -e "$path" ] || [ -L "$path" ] || continue
        name="$(basename "$path")"
        for keep in "$@"; do [ "$name" = "$keep" ] && continue 2; done
        rm -rf "$dst/.$name.arena-new"
        cp -a "$path" "$dst/.$name.arena-new"
        rm -rf "$dst/$name"
        mv "$dst/.$name.arena-new" "$dst/$name"
    done
    for path in "$dst"/* "$dst"/.[!.]* "$dst"/..?*; do
        [ -e "$path" ] || [ -L "$path" ] || continue
        name="$(basename "$path")"
        for keep in "$@"; do [ "$name" = "$keep" ] && continue 2; done
        [ -e "$src/$name" ] || [ -L "$src/$name" ] || rm -rf "$path"
    done
}

# --- Maintenance mode while files change (only once the app is installed) ---
LIVE=0
if [ -f "$APP/artisan" ] && [ -f "$APP/.env" ]; then
    LIVE=1
    artisan down --retry=15 || true
fi

# --- App code: everything except .env, storage and cached bootstrap files ---
say "Syncing app to $APP"
mirror "$REPO" "$APP" .git .env storage bootstrap public
mirror "$REPO/bootstrap" "$APP/bootstrap" cache

# Storage and bootstrap/cache: create the skeleton, never overwrite uploads or logs.
mkdir -p "$APP/storage" "$APP/bootstrap/cache"
cp -an "$REPO/storage/." "$APP/storage/" 2>/dev/null || true
chmod -R u+rwX "$APP/storage" "$APP/bootstrap/cache"

# Keep a copy of public/ beside the app so `public_path()` exists for artisan.
mirror "$REPO/public" "$APP/public" storage

# --- Web root: public/ files plus a bridge index.php ---
# Files cPanel or the host put there (SSL checks, PHP settings, logs) are kept.
say "Syncing public files to $WEB"
# Keep the PHP settings block that cPanel's MultiPHP tools write into .htaccess.
CPANEL_BLOCK=""
if [ -f "$WEB/.htaccess" ]; then
    CPANEL_BLOCK="$(sed -n '/^# BEGIN cPanel-generated/,/^# END cPanel-generated/p' "$WEB/.htaccess")"
fi
mirror "$REPO/public" "$WEB" index.php storage .well-known cgi-bin .user.ini php.ini error_log
if [ -n "$CPANEL_BLOCK" ]; then
    printf '\n%s\n' "$CPANEL_BLOCK" >> "$WEB/.htaccess"
fi

sed "s#__ARENA_APP_DIR__#${APP}#" "$REPO/deploy/index.php" > "$WEB/index.php.new"
mv "$WEB/index.php.new" "$WEB/index.php"

# Public uploads (school logos, athlete photos).
ln -sfn "$APP/storage/app/public" "$WEB/storage"

# --- First deploy: stop here until .env is in place ---
if [ ! -f "$APP/.env" ]; then
    say "Files are in place, but $APP/.env does not exist yet."
    say "Create it from $APP/.env.example (see docs/ops/deploy-cpanel.md), then deploy again."
    exit 0
fi

grep -q '^APP_KEY=base64:' "$APP/.env" || artisan key:generate --force

# --- Database and caches ---
say "Migrating"
artisan migrate --force
artisan optimize:clear
artisan optimize

if [ "$LIVE" -eq 1 ]; then
    artisan up
fi

say "Deployed $(cat "$REPO/BUILD" 2>/dev/null || echo 'unknown build')"
