# Read-only production checks, piped to the server's bash by deploy/preflight.sh. Writes nothing.
#
#   bash -s -- <root> <php> <site-url> < preflight.sh
#
# Prints one line per check: PASS, WARN or FAIL, a tab, and a message. Configuration values that are
# not secrets are shown; secrets (APP_KEY, passwords, tokens) are never read into the output.

set -uo pipefail

ROOT="$HOME/$1"
PHP="$2"
SITE="$3"
APP="$ROOT/inventra_app"
PUB="$ROOT/public_html"
TOOL="$ROOT/.deploy"

pass() { printf 'PASS\t%s\n' "$*"; }
warn() { printf 'WARN\t%s\n' "$*"; }
fail() { printf 'FAIL\t%s\n' "$*"; }

[ -d "$APP" ] && pass "Application directory: $APP" || { fail "Application directory missing: $APP"; exit 0; }
[ -d "$PUB" ] && pass "Document root: $PUB" || { fail "Document root missing: $PUB"; exit 0; }

if grep -q "dirname(__DIR__).'/inventra_app'" "$PUB/index.php" 2>/dev/null; then
    pass "public_html/index.php loads ../inventra_app"
else
    fail "public_html/index.php does not load ../inventra_app"
fi

if [ -f "$APP/.env" ]; then
    mode="$(stat -c %a "$APP/.env")"
    case "$mode" in
        600|640) pass ".env exists (mode $mode)" ;;
        *) warn ".env exists but is mode $mode; 600 is recommended" ;;
    esac
else
    fail ".env is missing"
fi

version="$("$PHP" -r 'echo PHP_VERSION;' 2>/dev/null)"
if "$PHP" -r 'exit(version_compare(PHP_VERSION, "8.4.1", ">=") ? 0 : 1);' 2>/dev/null; then
    pass "PHP $version ($PHP)"
else
    fail "PHP ${version:-not found} at $PHP; 8.4.1 or newer is required"
fi

for tool in rsync curl tar gzip sha256sum nohup; do
    command -v "$tool" >/dev/null 2>&1 && pass "Server tool: $tool" || fail "Server tool missing: $tool"
done
if command -v mariadb-dump >/dev/null 2>&1 || command -v mysqldump >/dev/null 2>&1; then
    pass "Database dump tool: $(command -v mariadb-dump || command -v mysqldump)"
else
    warn "No mariadb-dump or mysqldump; deployments with migrations cannot back up the database"
fi

for dir in storage storage/framework storage/logs bootstrap/cache; do
    [ -w "$APP/$dir" ] && pass "Writable: $dir" || fail "Not writable: $dir"
done

if [ -f "$APP/storage/framework/down" ]; then
    fail "The site is in maintenance mode"
else
    pass "The site is not in maintenance mode"
fi

if [ -d "$TOOL/lock" ]; then
    fail "A deployment lock exists: $(cat "$TOOL/lock/owner" 2>/dev/null)"
else
    pass "No deployment lock"
fi

if ! laravel="$(cd "$APP" && "$PHP" artisan --version --no-ansi 2>&1)"; then
    fail "artisan does not boot"
    exit 0
fi
pass "$laravel"

read -r -d '' probe <<'PHP'
$show = fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
foreach (['app.env', 'app.debug', 'app.url', 'app.maintenance.driver', 'database.default', 'mail.default', 'mail.from.address', 'session.driver', 'session.secure', 'queue.default'] as $key) {
    echo $key, '=', $show(config($key)), PHP_EOL;
}
try {
    DB::select('select 1');
    echo 'db.reachable=true', PHP_EOL;
    echo 'db.version=', DB::selectOne('select version() as v')->v, PHP_EOL;
    echo 'db.migrations_recorded=', DB::table('migrations')->count(), PHP_EOL;
} catch (Throwable $e) {
    echo 'db.reachable=false (', get_class($e), ')', PHP_EOL;
}
echo 'app.key_set=', config('app.key') ? 'true' : 'false', PHP_EOL;
$platform = App\Http\Middleware\UsePlatformSession::class;
echo 'session.platform_cookie_distinct=', method_exists($platform, 'cookieNamesCollide')
    ? ($platform::cookieNamesCollide((string) config('session.cookie'), (string) config('super_admin.session.cookie')) ? 'false' : 'true')
    : 'not_deployed', PHP_EOL;
PHP

declare -A cfg=()
while IFS='=' read -r key value; do
    [ -n "$key" ] && cfg["$key"]="$value"
done < <(cd "$APP" && "$PHP" artisan tinker --no-ansi --execute="$probe" 2>/dev/null | grep -E '^[a-z_.]+=')

[ "${cfg[app.env]:-}" = production ] && pass "APP_ENV=production" || fail "APP_ENV is '${cfg[app.env]:-unknown}', expected production"
[ "${cfg[app.debug]:-}" = false ] && pass "APP_DEBUG=false" || fail "APP_DEBUG is '${cfg[app.debug]:-unknown}', expected false"
[ "${cfg[app.url]:-}" = "$SITE" ] && pass "APP_URL=$SITE" || fail "APP_URL is '${cfg[app.url]:-unknown}', expected $SITE"
[ "${cfg[app.key_set]:-}" = true ] && pass "APP_KEY is set" || fail "APP_KEY is not set"
[ "${cfg[app.maintenance.driver]:-}" = file ] && pass "Maintenance driver: file" \
    || warn "Maintenance driver is '${cfg[app.maintenance.driver]:-unknown}'; the failure fallback assumes 'file'"
[ "${cfg[session.secure]:-}" = true ] && pass "Secure session cookies" || warn "SESSION_SECURE_COOKIE is not true"
case "${cfg[session.platform_cookie_distinct]:-}" in
    true) pass "Platform and business session cookies are distinct" ;;
    not_deployed) warn "The platform portal is not deployed yet; its session cookie was not checked" ;;
    *) fail "SUPER_ADMIN_SESSION_COOKIE is empty or matches SESSION_COOKIE; the platform portal refuses to run" ;;
esac

if [ "${cfg[db.reachable]:-}" = true ]; then
    pass "Database reachable: ${cfg[db.version]:-unknown} via '${cfg[database.default]:-unknown}' connection; ${cfg[db.migrations_recorded]:-?} migrations recorded"
else
    fail "Database not reachable: ${cfg[db.reachable]:-unknown}"
fi

case "${cfg[mail.from.address]:-}" in
    ''|*@example.com) warn "MAIL_FROM_ADDRESS is '${cfg[mail.from.address]:-unset}'; verification and password-reset mail will not deliver reliably" ;;
    *) pass "Mail sender: ${cfg[mail.from.address]} (${cfg[mail.default]:-unknown} mailer)" ;;
esac

if crontab -l 2>/dev/null | grep -F "$APP/artisan schedule:run" | grep -vq '^[[:space:]]*#'; then
    pass "Scheduler cron job present"
else
    warn "No cron job runs $APP/artisan schedule:run; scheduled tasks are not running"
fi

code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$SITE/up" || echo 000)"
[ "$code" = 200 ] && pass "$SITE/up returns 200" || fail "$SITE/up returns $code"

if [ -f "$TOOL/current-release" ]; then
    pass "Current release: $(grep '^release=' "$TOOL/current-release" | cut -d= -f2-)"
else
    warn "No release has been deployed with this tooling yet"
fi
printf 'INFO\tFree space on the home filesystem: %s\n' "$(df -h "$HOME" | awk 'NR==2 {print $4}')"
[ -d "$TOOL" ] && printf 'INFO\tDeployment tooling uses %s\n' "$(du -sh "$TOOL" | cut -f1)"
exit 0
