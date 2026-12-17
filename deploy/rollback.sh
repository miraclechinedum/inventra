#!/usr/bin/env bash
# Lists code backups, or restores one.
#
#   deploy/rollback.sh --list
#   deploy/rollback.sh <backup-id>
#
# A backup named after a release holds the code as it was immediately before that release went live,
# so `deploy/rollback.sh <release-id>` undoes that release. Code only: the database, .env and storage
# are never restored by this script.
set -euo pipefail

. "$(dirname "$0")/lib.sh"

[ "$#" -eq 1 ] || die "usage: deploy/rollback.sh --list | <backup-id>"

if [ "$1" = --list ]; then
    remote "cd '$REMOTE_TOOL/backups' 2>/dev/null && for d in \$(ls -1 | sort); do printf '%s\t%s\t%s\n' \"\$d\" \"\$(du -sh \"\$d\" | cut -f1)\" \"\$(ls \"\$d\" | tr '\n' ' ')\"; done" \
        || die "No backups found."
    exit 0
fi

backup_id="$1"
case "$backup_id" in
    *[!A-Za-z0-9._-]*|'') die "Invalid backup id: $backup_id" ;;
esac
remote "test -f '$REMOTE_TOOL/backups/$backup_id/code.tar.gz'" || die "No code backup named $backup_id."

mkdir -p "$INVENTRA_DEPLOY_HOME/logs"
run_id="$(date -u +%Y%m%d-%H%M%S)-rollback"
log_file="$INVENTRA_DEPLOY_HOME/logs/$run_id.log"
exec > >(tee -a "$log_file") 2>&1

confirm_phrase "ROLLBACK" "Restore the application code backed up before $backup_id on $INVENTRA_SITE_URL? The database is not changed."

sync_remote_tooling
status="$(run_detached "$run_id" rollback.sh \
    "$INVENTRA_REMOTE_ROOT" "$backup_id" "$run_id" "$INVENTRA_REMOTE_PHP" "$INVENTRA_SITE_URL" "$INVENTRA_HEALTH_MARKER" | tail -n 1)"

[ "$status" = SUCCEEDED ] || die "Rollback ended with status $status. See $log_file."
ok "Rollback complete. The code from before this rollback is in backup $run_id."
