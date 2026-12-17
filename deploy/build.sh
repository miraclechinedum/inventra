#!/usr/bin/env bash
# Builds a production release locally, because the server has no Composer and no Node.js.
#
#   deploy/build.sh [--allow-dirty]
#
# The release is built from a clean copy of the committed source (HEAD), never from the working
# tree's vendor/ or node_modules/, so development dependencies and local files cannot leak into
# production. --allow-dirty builds from tracked and untracked-but-not-ignored files instead and marks
# the release as dirty.
#
# Output: $INVENTRA_DEPLOY_HOME/builds/<release-id>/{app,public}. The last line printed is the build
# directory.
set -euo pipefail

. "$(dirname "$0")/lib.sh"

allow_dirty=0
for arg in "$@"; do
    case "$arg" in
        --allow-dirty) allow_dirty=1 ;;
        *) die "Unknown option: $arg" ;;
    esac
done

require_local_tools git php composer npm tar shasum openssl

cd "$REPO_ROOT"

revision="$(git rev-parse HEAD)"
short="$(git rev-parse --short=10 HEAD)"
dirty=""
if [ -n "$(git status --porcelain)" ]; then
    if [ "$allow_dirty" -eq 0 ]; then
        git status --short >&2
        die "The working tree has uncommitted changes. Commit them, or pass --allow-dirty to deploy them as-is."
    fi
    dirty="-dirty"
    warn "Building from uncommitted changes; this release cannot be reproduced from Git."
fi

release_id="$(date -u +%Y%m%d-%H%M%S)-$short$dirty"
work="$INVENTRA_DEPLOY_HOME/work"
out="$INVENTRA_DEPLOY_HOME/builds/$release_id"

case "$work" in
    "$INVENTRA_DEPLOY_HOME"/work) ;;
    *) die "Refusing to use an unexpected work directory: $work" ;;
esac

info "Preparing a clean source tree for $release_id"
rm -rf "$work"
mkdir -p "$work" "$out/app" "$out/public"

if [ -z "$dirty" ]; then
    git archive --format=tar HEAD | tar -xf - -C "$work"
else
    git ls-files -z --cached --others --exclude-standard \
        | while IFS= read -r -d '' file; do [ -e "$file" ] && printf '%s\0' "$file"; done \
        | tar --null -T - -cf - | tar -xf - -C "$work"
fi

[ ! -e "$work/.env" ] || die "A .env file reached the build tree; refusing to continue."

info "Installing production PHP dependencies (composer install --no-dev)"
(cd "$work" && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --no-scripts)

info "Building frontend assets (npm ci && npm run build)"
(cd "$work" && npm ci --no-audit --no-fund && npm run build)

[ -f "$work/public/build/manifest.json" ] || die "The Vite manifest was not produced."
[ ! -e "$work/public/hot" ] || die "public/hot exists; it would point production at a Vite dev server."

# Boot the release the way production will, without a database: package discovery, then every cache
# that `php artisan optimize` builds on the server. A broken provider, route or Blade view fails here,
# before anything is uploaded. Every file this writes is excluded from the release below.
info "Verifying the release boots and its caches compile"
mkdir -p "$work/bootstrap/cache" "$work/storage/framework/views" "$work/storage/framework/cache" "$work/storage/logs"
(
    cd "$work"
    export APP_ENV=production APP_DEBUG=false APP_URL="$INVENTRA_SITE_URL" \
        APP_KEY="base64:$(openssl rand -base64 32)" DB_CONNECTION=mysql LOG_CHANNEL=stderr
    php artisan package:discover --no-ansi >/dev/null
    php artisan optimize --no-ansi >/dev/null
    php artisan --version
)

info "Assembling the release"
(cd "$work" && tar -cf - \
    --exclude='bootstrap/cache/*' --exclude='database/*.sqlite*' --exclude='.DS_Store' \
    app bootstrap config database resources routes vendor artisan composer.json composer.lock) \
    | tar -xf - -C "$out/app"

# The server keeps its own index.php (pointed at ../inventra_app) and .htaccess (HTTPS and host
# rules), so neither is part of a release.
(cd "$work/public" && tar -cf - \
    --exclude='./index.php' --exclude='./.htaccess' --exclude='./hot' --exclude='./storage' --exclude='.DS_Store' .) \
    | tar -xf - -C "$out/public"

[ ! -e "$out/public/index.php" ] || die "public/index.php reached the release."
[ ! -e "$out/public/.htaccess" ] || die "public/.htaccess reached the release."
[ -f "$out/app/vendor/autoload.php" ] || die "vendor/autoload.php is missing from the release."
[ ! -d "$out/app/vendor/phpunit" ] || die "Development dependencies reached the release."

if find "$out" -name '.env*' -o -name '*.pem' -o -name '*.key' -o -name 'auth.json' | grep -q .; then
    die "A secret-bearing file reached the release; refusing to continue."
fi

if grep -rIl --exclude-dir=vendor -e 'inventra\.test' -e 'localhost:5173' "$out" | grep -q .; then
    grep -rIl --exclude-dir=vendor -e 'inventra\.test' -e 'localhost:5173' "$out" >&2
    die "The release references a local development URL."
fi

cat > "$out/app/REVISION" <<EOF
release=$release_id
commit=$revision
dirty=$([ -n "$dirty" ] && echo yes || echo no)
built_at=$(date -u +%Y-%m-%dT%H:%M:%SZ)
EOF

# Shared hosting runs PHP as the account user: owner-writable, world-readable, nothing executable
# except artisan.
find "$out" -type d -exec chmod 755 {} +
find "$out" -type f -exec chmod 644 {} +
chmod 755 "$out/app/artisan"

ok "Release $release_id: $(find "$out/app" -type f | wc -l | tr -d ' ') application files, $(find "$out/public" -type f | wc -l | tr -d ' ') public files"
echo "$out"
