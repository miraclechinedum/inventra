# Server-side helpers, sourced by the other scripts in this directory. Runs under the server's bash.
#
# Every path is derived from the deployment root passed by the caller. Nothing outside it is
# written, and nothing is deleted from the application or the document root: files are only added
# or replaced. Two paths are never written at all: inventra_app/.env and inventra_app/storage.

set -Eeuo pipefail
umask 022

init_paths() {
    ROOT="$HOME/$1"
    APP="$ROOT/inventra_app"
    PUB="$ROOT/public_html"
    TOOL="$ROOT/.deploy"
    [ -d "$APP" ] && [ -d "$PUB" ] && [ -d "$TOOL" ] || { echo "Deployment root is incomplete: $ROOT" >&2; exit 2; }
}

log() { printf '[%s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }

set_status() { printf '%s\n' "$1" > "$RUN/status"; }

record_history() {
    printf '%s\t%s\t%s\t%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$1" "$2" "$3" >> "$TOOL/history.log"
}

artisan() { (cd "$APP" && "$PHP" artisan --no-ansi --no-interaction "$@"); }

acquire_lock() {
    if ! mkdir "$TOOL/lock" 2>/dev/null; then
        log "Another deployment holds $TOOL/lock ($(cat "$TOOL/lock/owner" 2>/dev/null || echo unknown))."
        log "If no deployment is running, remove that directory by hand and retry."
        return 1
    fi
    printf '%s pid=%s\n' "$1" "$$" > "$TOOL/lock/owner"
    LOCK_HELD=1
}

release_lock() {
    if [ "${LOCK_HELD:-0}" -eq 1 ]; then
        rm -f "$TOOL/lock/owner"
        rmdir "$TOOL/lock" 2>/dev/null || true
        LOCK_HELD=0
    fi
}

maintenance_is_on() { [ -f "$APP/storage/framework/down" ]; }

# Leaves maintenance mode even when artisan itself cannot boot, so a failure can never strand the
# site behind the 503 page.
leave_maintenance() {
    artisan up >/dev/null 2>&1 || true
    if maintenance_is_on; then
        rm -f "$APP/storage/framework/down" "$APP/storage/framework/maintenance.php"
    fi
    if maintenance_is_on; then
        log "Could not leave maintenance mode; run 'php artisan up' in $APP."
        return 1
    fi
    log "Maintenance mode is off."
}

# Ran migration names from the live database, one per line, sorted.
ran_migrations() {
    artisan tinker --execute='foreach (DB::table("migrations")->pluck("migration") as $m) { echo $m, PHP_EOL; }' \
        | grep -E '^[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[A-Za-z0-9_]+$' | LC_ALL=C sort -u
}

# Migrations shipped in a release that the live database has not run, one per line, sorted.
pending_migrations() {
    local release_app="$1" ran
    ran="$(ran_migrations)" || { log "Could not read the migration history."; return 1; }
    [ -n "$ran" ] || { log "The migration history is empty; refusing to treat every migration as pending."; return 1; }
    find "$release_app/database/migrations" -maxdepth 1 -type f -name '*.php' -printf '%f\n' \
        | sed 's/\.php$//' | LC_ALL=C sort -u \
        | LC_ALL=C comm -23 - <(printf '%s\n' "$ran" | sed '/^$/d')
}

# Code backup: the application and document root as they are now, without .env (it is never
# changed, so it never needs restoring), storage (never written) and generated caches.
backup_code() {
    local target="$1"
    mkdir -p "$(dirname "$target")"
    chmod 700 "$(dirname "$target")"
    tar -czf "$target" -C "$ROOT" \
        --exclude='inventra_app/.env' --exclude='inventra_app/.env.*' \
        --exclude='inventra_app/storage' --exclude='inventra_app/bootstrap/cache/*.php' \
        --exclude='public_html/.well-known' \
        inventra_app public_html || { log "The code backup failed."; return 1; }
    gzip -t "$target" || { log "The code backup is corrupt."; return 1; }
    chmod 600 "$target"
    log "Code backup: $target ($(du -h "$target" | cut -f1))"
}

# Database backup through a client option file that exists only for the duration of the dump, so
# the password never appears in a command line, a process list or a log.
backup_database() {
    local target="$1" dump cnf database
    dump="$(command -v mariadb-dump || command -v mysqldump || true)"
    [ -n "$dump" ] || { log "Neither mariadb-dump nor mysqldump is available."; return 1; }
    mkdir -p "$TOOL/tmp" "$(dirname "$target")"
    cnf="$(umask 077 && mktemp "$TOOL/tmp/client.XXXXXX")"
    database="$("$PHP" "$TOOL/bin/db-client-config.php" "$APP" "$cnf")" || { rm -f "$cnf"; return 1; }
    if ! "$dump" --defaults-extra-file="$cnf" --single-transaction --quick --no-tablespaces --hex-blob \
        --default-character-set=utf8mb4 "$database" | gzip -c > "$target"; then
        rm -f "$cnf"
        return 1
    fi
    rm -f "$cnf"
    chmod 600 "$target"
    gzip -t "$target" || { log "The database backup is corrupt."; return 1; }
    gzip -dc "$target" | tail -n 1 | grep -q 'Dump completed' || { log "The database dump is incomplete."; return 1; }
    log "Database backup: $target ($(du -h "$target" | cut -f1))"
}

# Copies a release (or an extracted backup) over the live directories. Adds and replaces files only;
# .env, storage and generated caches are excluded on the application side, and the server-owned
# .well-known on the public side.
sync_into_live() {
    local source_app="$1" source_public="$2" itemized
    itemized="$(mktemp "$TOOL/tmp/sync.XXXXXX")"
    rsync -rlpt --checksum --itemize-changes \
        --exclude='/.env' --exclude='/.env.*' --exclude='/storage/' --exclude='/bootstrap/cache/' --exclude='/public/' \
        "$source_app/" "$APP/" > "$itemized" || { rm -f "$itemized"; log "Copying application files failed."; return 1; }
    log "Application files added or replaced: $(grep -c '^>f' "$itemized" || true)"
    rsync -rlpt --checksum --itemize-changes \
        --exclude='/.well-known/' --exclude='/storage' \
        "$source_public/" "$PUB/" > "$itemized" || { rm -f "$itemized"; log "Copying public files failed."; return 1; }
    log "Public files added or replaced: $(grep -c '^>f' "$itemized" || true)"
    rm -f "$itemized"
    chmod 755 "$APP/artisan" || return 1
    mkdir -p "$APP/bootstrap/cache" "$APP/storage/app/private" "$APP/storage/framework/cache/data" \
        "$APP/storage/framework/sessions" "$APP/storage/framework/views" "$APP/storage/logs" || return 1
}

# Clears compiled configuration, routes, events and views, re-discovers packages, then rebuilds every
# cache. The application cache store is deliberately left alone: it holds login throttling state,
# which a deployment must not reset.
rebuild_caches() {
    artisan config:clear >/dev/null || return 1
    artisan route:clear >/dev/null || return 1
    artisan event:clear >/dev/null || return 1
    artisan view:clear >/dev/null || return 1
    artisan package:discover >/dev/null || return 1
    artisan optimize || return 1
}

http_status() {
    curl -sS -o /dev/null -w '%{http_code}' --max-time 20 "$@" || echo 000
}

# Health checks against the public URL. With a cookie jar, they run through the maintenance bypass.
verify_site() {
    local jar="${1:-}" path code asset body
    local cookie=()
    if [ -n "$jar" ]; then cookie=(-b "$jar"); fi

    for path in /up / /login /privacy /terms; do
        code="$(http_status ${cookie[@]+"${cookie[@]}"} "$SITE$path")"
        [ "$code" = 200 ] || { log "Health check failed: $path returned $code"; return 1; }
    done

    body="$(curl -sS --max-time 20 ${cookie[@]+"${cookie[@]}"} "$SITE/")"
    grep -qF "$MARKER" <<<"$body" || { log "Health check failed: the homepage does not contain '$MARKER'"; return 1; }

    asset="$("$PHP" -r '$m = json_decode(file_get_contents($argv[1]), true); foreach ($m as $e) { if (isset($e["file"]) && str_ends_with($e["file"], ".css")) { echo $e["file"]; break; } }' "$PUB/build/manifest.json")"
    [ -n "$asset" ] || { log "Health check failed: no stylesheet in the Vite manifest"; return 1; }
    code="$(http_status "$SITE/build/$asset")"
    [ "$code" = 200 ] || { log "Health check failed: build/$asset returned $code"; return 1; }

    log "Health checks passed (/up, /, /login, /privacy, /terms, homepage content, build/$asset)."
}

# Opens a maintenance-bypass session for health checks while the site is down for visitors.
bypass_session() {
    local secret="$1" jar="$2"
    curl -sS -o /dev/null --max-time 20 -c "$jar" "$SITE/$secret" || true
    grep -q 'laravel_maintenance' "$jar" 2>/dev/null
}

# Restores application and public files from a code backup (no .env, no storage, no database).
restore_code() {
    local archive="$1" extract
    extract="$TOOL/tmp/restore-$(date -u +%Y%m%d%H%M%S)"
    mkdir -p "$extract" || return 1
    tar -xzf "$archive" -C "$extract" || { log "Could not extract $archive."; return 1; }
    [ -f "$extract/inventra_app/artisan" ] && [ -d "$extract/public_html" ] || { log "Backup $archive is incomplete."; return 1; }
    log "Restoring files from $archive"
    sync_into_live "$extract/inventra_app" "$extract/public_html" || return 1
    rm -rf -- "$extract"
}

# Files in the live application that the release does not contain. They are reported, never deleted:
# removing them is a separate, explicitly approved step.
report_stale_files() {
    local release_app="$1" report="$2"
    LC_ALL=C comm -13 \
        <(cd "$release_app" && find . -type f | LC_ALL=C sort) \
        <(cd "$APP" && find . -type f -not -path './storage/*' -not -path './bootstrap/cache/*' \
            -not -path './public/*' -not -name '.env' -not -name '.env.*' -not -name '.htaccess' | LC_ALL=C sort) \
        > "$report" || true
    local count
    count="$(wc -l < "$report" | tr -d ' ')"
    if [ "$count" -gt 0 ]; then
        log "$count live file(s) are not part of this release (not deleted; listed in $report)."
        grep -E '^\./database/migrations/' "$report" | sed 's/^/  stale migration: /' || true
    fi
}
