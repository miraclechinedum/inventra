# Restores application and public files from a code backup. Started detached by deploy/rollback.sh.
#
#   bash rollback.sh <root> <backup-id> <run-id> <php> <site-url> <health-marker>
#
# Restores code only. The database, .env and storage are never touched; when the backup also holds a
# database dump, restoring it is a separate manual step (see docs/production-deployment.md).

# shellcheck source=deploy/remote/common.sh
. "$(dirname "$0")/common.sh"

[ "$#" -eq 6 ] || { echo "usage: rollback.sh <root> <backup-id> <run-id> <php> <site-url> <marker>" >&2; exit 2; }

init_paths "$1"
BACKUP_ID="$2"
RUN_ID="$3"
PHP="$4"
SITE="$5"
MARKER="$6"

ARCHIVE="$TOOL/backups/$BACKUP_ID/code.tar.gz"
RUN="$TOOL/runs/$RUN_ID"
JAR="$RUN/bypass.cookies"
mkdir -p "$RUN" "$TOOL/tmp"

PHASE=starting
WENT_DOWN=0
SUCCEEDED=0
LOCK_HELD=0

finish() {
    local rc=$?
    set +e
    rm -f "$JAR"
    if [ "$SUCCEEDED" -ne 1 ]; then
        log "Rollback failed during: $PHASE (exit $rc)"
        if [ "$WENT_DOWN" -eq 1 ]; then
            leave_maintenance
        fi
        set_status ROLLBACK_FAILED
        record_history "$RUN_ID" ROLLBACK_FAILED "$PHASE"
    fi
    release_lock
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap '' HUP

set_status RUNNING
log "Rolling back to the code backed up before release $BACKUP_ID"
acquire_lock "$RUN_ID"

PHASE="checking the backup"
[ -f "$ARCHIVE" ] || { log "No code backup at $ARCHIVE."; exit 1; }
gzip -t "$ARCHIVE"

PHASE="backing up the current code"
backup_code "$TOOL/backups/$RUN_ID/code.tar.gz"

PHASE="entering maintenance mode"
secret="$("$PHP" -r 'echo bin2hex(random_bytes(24));')"
artisan down --retry=60 --secret="$secret" >/dev/null
WENT_DOWN=1
log "Maintenance mode is on."

PHASE="restoring files"
restore_code "$ARCHIVE"

PHASE="rebuilding caches"
rebuild_caches

PHASE="health checks (maintenance bypass)"
bypass_session "$secret" "$JAR" || { log "Could not open a maintenance bypass session."; exit 1; }
verify_site "$JAR"

PHASE="leaving maintenance mode"
artisan up >/dev/null
WENT_DOWN=0
log "Maintenance mode is off."

PHASE="public health checks"
verify_site ""

if [ -f "$ARCHIVE" ] && tar -xzOf "$ARCHIVE" inventra_app/REVISION > "$TOOL/current-release" 2>/dev/null; then
    :
else
    printf 'release=pre-tooling backup %s\n' "$BACKUP_ID" > "$TOOL/current-release"
fi

SUCCEEDED=1
set_status SUCCEEDED
record_history "$RUN_ID" ROLLED_BACK "to code from before $BACKUP_ID"
log "Rollback complete. Files added by later releases were left in place (nothing is deleted)."
if [ -f "$TOOL/backups/$BACKUP_ID/database.sql.gz" ]; then
    log "This backup also holds a database dump; the database was NOT restored."
fi
