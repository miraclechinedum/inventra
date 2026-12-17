# Takes an on-demand backup without changing the site. Run by deploy/backup.sh.
#
#   bash backup.sh <root> <backup-id> <php> <with-database: yes|no>

# shellcheck source=deploy/remote/common.sh
. "$(dirname "$0")/common.sh"

[ "$#" -eq 4 ] || { echo "usage: backup.sh <root> <backup-id> <php> <yes|no>" >&2; exit 2; }

init_paths "$1"
BACKUP_ID="$2"
PHP="$3"
WITH_DATABASE="$4"
RUN="$TOOL/runs/$BACKUP_ID"
LOCK_HELD=0
mkdir -p "$RUN" "$TOOL/tmp"

trap 'release_lock' EXIT

acquire_lock "$BACKUP_ID"
backup_code "$TOOL/backups/$BACKUP_ID/code.tar.gz"
if [ "$WITH_DATABASE" = yes ]; then
    backup_database "$TOOL/backups/$BACKUP_ID/database.sql.gz"
fi
set_status SUCCEEDED
record_history "$BACKUP_ID" BACKUP "database=$WITH_DATABASE"
