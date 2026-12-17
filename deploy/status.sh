#!/usr/bin/env bash
# Shows the deployed release, recent deployment history and, optionally, one run's log. Read-only.
#
#   deploy/status.sh [<run-id>]
set -euo pipefail

. "$(dirname "$0")/lib.sh"

if [ "$#" -eq 1 ]; then
    case "$1" in *[!A-Za-z0-9._-]*) die "Invalid run id: $1" ;; esac
    remote "cat '$REMOTE_TOOL/runs/$1/run.log'; printf '\nStatus: '; cat '$REMOTE_TOOL/runs/$1/status' 2>/dev/null || echo unknown"
    exit 0
fi

remote "
    printf 'Current release:\n'; sed 's/^/  /' '$REMOTE_TOOL/current-release' 2>/dev/null || echo '  none deployed with this tooling yet'
    printf '\nLock: '; if [ -d '$REMOTE_TOOL/lock' ]; then cat '$REMOTE_TOOL/lock/owner'; else echo none; fi
    printf 'Maintenance mode: '; if [ -f '$REMOTE_APP/storage/framework/down' ]; then echo ON; else echo off; fi
    printf '\nRecent history (UTC, id, outcome, detail):\n'; tail -n 15 '$REMOTE_TOOL/history.log' 2>/dev/null | sed 's/^/  /' || echo '  none'
"
