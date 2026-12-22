#!/usr/bin/env bash
# Runs an allow-listed Artisan command on production.
#
#   deploy/artisan.sh <command> [arguments...]
#
# Read-only commands run directly. Commands that change state require a typed confirmation. Anything
# else is refused: migrations go through `deploy/deploy.sh --migrate`, and destructive database
# commands (fresh, reset, refresh, rollback, wipe, seed) and tinker are never available here.
set -euo pipefail

. "$(dirname "$0")/lib.sh"

[ "$#" -ge 1 ] || die "usage: deploy/artisan.sh <command> [arguments...]"
command="$1"

read_only="about migrate:status db:show schedule:list route:list event:list list env inventra:check-return-valuations"
confirmed="optimize optimize:clear config:cache config:clear route:cache route:clear view:cache view:clear event:cache event:clear
    down up inventra:create-admin inventra:sync-plans inventra:reconcile-operational-alerts inventra:advance-subscriptions
    inventra:expire-discount-requests queue:retry schedule:run super-admin:create-owner super-admin:recover-owner"

in_list() {
    local item
    for item in $2; do [ "$item" = "$1" ] && return 0; done
    return 1
}

if in_list "$command" "$read_only"; then
    :
elif in_list "$command" "$confirmed"; then
    confirm_phrase "RUN" "Run 'php artisan $*' on $INVENTRA_SITE_URL?"
else
    die "'$command' is not on the allow-list. Migrations run only through deploy/deploy.sh --migrate."
fi

# A terminal is allocated so interactive commands (inventra:create-admin, super-admin:create-owner,
# super-admin:recover-owner) can prompt, including for hidden password input that never appears in
# this script's arguments or logs.
# shellcheck disable=SC2086
ssh -t $SSH_OPTS "$INVENTRA_SSH_HOST" "cd '$REMOTE_APP' && '$INVENTRA_REMOTE_PHP' artisan $(printf '%q ' "$@")"
