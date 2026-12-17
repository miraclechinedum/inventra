#!/usr/bin/env bash
# Takes an on-demand backup of the production code, and optionally the database, without changing
# the site. Backups are written to the deployment tooling directory on the server (mode 0600).
#
#   deploy/backup.sh [--with-database]
set -euo pipefail

. "$(dirname "$0")/lib.sh"

with_database=no
case "${1:-}" in
    '') ;;
    --with-database) with_database=yes ;;
    *) die "usage: deploy/backup.sh [--with-database]" ;;
esac

backup_id="$(date -u +%Y%m%d-%H%M%S)-manual"
sync_remote_tooling
remote "bash '$REMOTE_TOOL/bin/backup.sh' '$INVENTRA_REMOTE_ROOT' '$backup_id' '$INVENTRA_REMOTE_PHP' '$with_database'" \
    || die "Backup failed."
ok "Backup $backup_id written to $REMOTE_TOOL/backups/$backup_id"
