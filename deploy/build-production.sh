#!/usr/bin/env bash
# Build the `production` branch on this machine and push it to GitHub.
# The server pulls that branch and runs deploy/cpanel-deploy.sh (see docs/ops/deploy-cpanel.md).
#
# This does locally what .github/workflows/build-production.yml would do on
# GitHub, so deploys do not depend on GitHub Actions:
#   1. export the committed code (HEAD) to a temp folder
#   2. build the front end (public/build)
#   3. install Composer packages without dev dependencies
#   4. commit the result to the `production` branch and push it
#
# Run from Git Bash in the project folder:
#   bash deploy/build-production.sh            # build HEAD and push
#   bash deploy/build-production.sh --no-push  # build and commit only
#
# Composer: uses `composer` from PATH, or set COMPOSER_PHAR to a composer.phar.

set -euo pipefail

PUSH=1
[ "${1:-}" = "--no-push" ] && PUSH=0

say() { printf '\033[1;33m==> %s\033[0m\n' "$*"; }
fail() { printf '\033[1;31mERROR: %s\033[0m\n' "$*" >&2; exit 1; }

ROOT="$(git rev-parse --show-toplevel)"
cd "$ROOT"

if [ -n "${COMPOSER_PHAR:-}" ]; then
    composer() { php "$COMPOSER_PHAR" "$@"; }
elif ! command -v composer >/dev/null; then
    [ -f /c/teamtruth/composer.phar ] || fail "Composer not found. Set COMPOSER_PHAR=/path/to/composer.phar"
    composer() { php /c/teamtruth/composer.phar "$@"; }
fi

# --- Only committed, pushed code gets deployed ---
[ -z "$(git status --porcelain)" ] || fail "Commit or stash your changes first: only committed code is deployed."

SHA="$(git rev-parse HEAD)"
SHORT="$(git rev-parse --short HEAD)"
BRANCH="$(git rev-parse --abbrev-ref HEAD)"

git fetch -q origin
if [ "$BRANCH" != "main" ]; then
    say "Warning: building from '$BRANCH', not main."
fi
if ! git merge-base --is-ancestor "$SHA" origin/main 2>/dev/null; then
    say "Warning: $SHORT is not on origin/main yet. Push main first so GitHub has the source too."
fi

WORK="$(mktemp -d)"
DIST="$WORK/dist"
cleanup() {
    git worktree remove --force "$DIST" >/dev/null 2>&1 || true
    rm -rf "$WORK"
}
trap cleanup EXIT

# --- 1. Export the committed code ---
say "Exporting $SHORT"
mkdir -p "$WORK/app"
git archive HEAD | tar -x -C "$WORK/app"
rm -rf "$WORK/app/tests" "$WORK/app/.github" "$WORK/app/.githooks"

# --- 2. Front end ---
say "Building the front end"
npm ci --no-audit --no-fund --loglevel=error
# The shared host has no Reverb, so its pages poll. Blank the socket
# settings so this PC's .env (a local Reverb) is not baked into the build;
# values already in the environment win over .env in Vite.
VITE_REVERB_APP_KEY= VITE_REVERB_HOST= VITE_REVERB_PORT= VITE_REVERB_SCHEME= npm run build
cp -r public/build "$WORK/app/public/build"

# --- 3. Composer packages for production ---
say "Installing Composer packages (no dev)"
(
    cd "$WORK/app"
    composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --optimize-autoloader --no-scripts
)
echo "$SHA $(date -u +%Y-%m-%dT%H:%MZ)" > "$WORK/app/BUILD"

# --- 4. Commit to the production branch ---
say "Committing to the production branch"
git worktree prune
if git ls-remote --exit-code --heads origin production >/dev/null 2>&1; then
    git fetch -q origin production
    git worktree add -q -B production "$DIST" origin/production
else
    git worktree add -q --detach "$DIST"
    (cd "$DIST" && git checkout -q --orphan production && git rm -rq --cached . && git clean -fdxq)
fi

find "$DIST" -mindepth 1 -maxdepth 1 ! -name .git -exec rm -rf {} +
cp -a "$WORK/app/." "$DIST/"

# vendor/ and public/build are ignored on main; this branch ships them.
printf '%s\n' '/node_modules' '.env' '/public/hot' '/public/storage' '/storage/*.key' > "$DIST/.gitignore"

cd "$DIST"
git -c core.longpaths=true -c core.safecrlf=false add -A -f .

if git diff --cached --quiet; then
    say "Nothing changed since the last production build."
    exit 0
fi

git commit -q -m "Build $SHA"
say "Committed build of $SHORT to production ($(git rev-parse --short HEAD))"

if [ "$PUSH" -eq 1 ]; then
    say "Pushing production to GitHub"
    git push -q origin production
    say "Done. Now run the server step in docs/ops/deploy-cpanel.md (ssh arena-cpanel ...)."
else
    say "Not pushed (--no-push). Push later with: git push origin production"
fi
