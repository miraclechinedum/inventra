# Activates an uploaded release on the server. Started detached by deploy/deploy.sh, so it runs to
# completion even if the SSH connection drops.
#
#   bash activate.sh <root> <release-id> <php> <site-url> <health-marker> <approved-migrations-sha256|none>
#
# Order: lock -> verify release -> compare pending migrations with the approval -> back up code (and
# the database when migrations will run) -> maintenance mode -> copy files -> rebuild caches ->
# migrate (if approved) -> health checks through the maintenance bypass -> live -> public health checks.
#
# On any failure the EXIT trap restores the previous code from the backup taken by this run (unless
# migrations have started, see below), rebuilds caches and always leaves maintenance mode.

# shellcheck source=deploy/remote/common.sh
. "$(dirname "$0")/common.sh"

[ "$#" -eq 6 ] || { echo "usage: activate.sh <root> <release-id> <php> <site-url> <marker> <approved-sha|none>" >&2; exit 2; }

init_paths "$1"
RELEASE_ID="$2"
PHP="$3"
SITE="$4"
MARKER="$5"
APPROVED="$6"

RELEASE="$TOOL/releases/$RELEASE_ID"
RUN="$TOOL/runs/$RELEASE_ID"
BACKUP="$TOOL/backups/$RELEASE_ID"
JAR="$RUN/bypass.cookies"
mkdir -p "$RUN" "$TOOL/tmp"

PHASE=starting
WENT_DOWN=0
FILES_CHANGED=0
MIGRATIONS_STARTED=0
SUCCEEDED=0
BLOCKED=0
LOCK_HELD=0

finish() {
    local rc=$?
    set +e
    rm -f "$JAR"
    if [ "$SUCCEEDED" -eq 1 ]; then
        release_lock
        return
    fi

    log "Deployment failed during: $PHASE (exit $rc)"
    local outcome=FAILED_NO_CHANGES
    [ "$BLOCKED" -eq 1 ] && outcome=BLOCKED_UNAPPROVED_MIGRATIONS

    if [ "$FILES_CHANGED" -eq 1 ] && [ "$MIGRATIONS_STARTED" -eq 0 ]; then
        if restore_code "$BACKUP/code.tar.gz" && rebuild_caches >/dev/null; then
            outcome=FAILED_ROLLED_BACK
            log "Previous code restored from $BACKUP/code.tar.gz."
        else
            outcome=FAILED_ROLLBACK_INCOMPLETE
            log "Automatic restore did not complete; run deploy/rollback.sh $RELEASE_ID."
        fi
    elif [ "$MIGRATIONS_STARTED" -eq 1 ]; then
        # The schema may already be ahead of the previous code, so swapping the code back is not
        # automatically safer. Keep the new code, and leave the decision (fix forward, or restore code
        # and database from this run's backups) to the operator.
        outcome=FAILED_AFTER_MIGRATIONS
        log "Migrations had started; the new code was kept. Backups: $BACKUP (code.tar.gz, database.sql.gz)."
    fi

    if [ "$WENT_DOWN" -eq 1 ]; then
        leave_maintenance
    fi
    set_status "$outcome"
    record_history "$RELEASE_ID" "$outcome" "$PHASE"
    release_lock
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap '' HUP

set_status RUNNING
log "Activating release $RELEASE_ID"
acquire_lock "$RELEASE_ID"

PHASE="checking the release"
[ -f "$APP/.env" ] || { log "$APP/.env is missing."; exit 1; }
[ -f "$RELEASE/app/REVISION" ] && [ -f "$RELEASE/app/vendor/autoload.php" ] && [ -f "$RELEASE/public/build/manifest.json" ] \
    || { log "Release $RELEASE_ID is incomplete."; exit 1; }
! maintenance_is_on || { log "The site is already in maintenance mode; refusing to continue."; exit 1; }
sed 's/^/  /' "$RELEASE/app/REVISION"

PHASE="checking migrations"
pending="$(pending_migrations "$RELEASE/app")" || exit 1
if [ -n "$pending" ]; then
    pending_sha="$(printf '%s\n' "$pending" | sha256sum | cut -d' ' -f1)"
    log "Pending migrations:"
    printf '%s\n' "$pending" | sed 's/^/  /'
    if [ "$APPROVED" != "$pending_sha" ]; then
        log "These migrations were not approved for this run. Nothing was changed."
        BLOCKED=1
        exit 3
    fi
    log "Migrations approved for this run."
else
    log "No pending migrations."
fi

PHASE="backing up"
backup_code "$BACKUP/code.tar.gz"
if [ -n "$pending" ]; then
    backup_database "$BACKUP/database.sql.gz"
fi

PHASE="entering maintenance mode"
secret="$("$PHP" -r 'echo bin2hex(random_bytes(24));')"
artisan down --retry=60 --secret="$secret" >/dev/null
WENT_DOWN=1
log "Maintenance mode is on."

PHASE="copying files"
FILES_CHANGED=1
sync_into_live "$RELEASE/app" "$RELEASE/public"
report_stale_files "$RELEASE/app" "$RUN/stale-files.txt"

# Caches are rebuilt before migrating, so migrations boot with the new release's configuration and
# package discovery rather than the previous release's cached copies.
PHASE="rebuilding caches"
rebuild_caches

if [ -n "$pending" ]; then
    PHASE="running migrations"
    MIGRATIONS_STARTED=1
    artisan migrate --force
fi

PHASE="health checks (maintenance bypass)"
bypass_session "$secret" "$JAR" || { log "Could not open a maintenance bypass session."; exit 1; }
verify_site "$JAR"

PHASE="leaving maintenance mode"
artisan up >/dev/null
WENT_DOWN=0
log "Maintenance mode is off."

PHASE="public health checks"
verify_site ""

cp "$RELEASE/app/REVISION" "$TOOL/current-release"
SUCCEEDED=1
set_status SUCCEEDED
record_history "$RELEASE_ID" SUCCEEDED "$(grep '^commit=' "$RELEASE/app/REVISION" | cut -d= -f2)"
log "Release $RELEASE_ID is live."
