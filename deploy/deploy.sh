#!/usr/bin/env bash
# Builds Inventra locally and deploys it to production.
#
#   deploy/deploy.sh [--dry-run] [--migrate] [--allow-dirty] [--build <build-dir>]
#
#   --dry-run      Build, then show what would change on the server and which migrations are pending.
#                  Reads from production; writes nothing there.
#   --migrate      Allow this deployment to run the pending migrations it lists, after a typed
#                  confirmation. Without it, a release with pending migrations is not activated.
#   --allow-dirty  Build from uncommitted changes (see build.sh).
#   --build DIR    Deploy an existing build directory instead of building again.
#
# Never written: the server's .env, storage/, the database (except approved migrations), and anything
# outside the deployment root. Nothing is deleted from the application or the document root.
set -euo pipefail

. "$(dirname "$0")/lib.sh"

dry_run=0
migrate=0
build_args=()
build_dir=""
while [ "$#" -gt 0 ]; do
    case "$1" in
        --dry-run) dry_run=1 ;;
        --migrate) migrate=1 ;;
        --allow-dirty) build_args+=(--allow-dirty) ;;
        --build) shift; build_dir="${1:-}"; [ -d "$build_dir/app" ] || die "Not a build directory: $build_dir" ;;
        *) die "Unknown option: $1" ;;
    esac
    shift
done

mkdir -p "$INVENTRA_DEPLOY_HOME/logs"
log_file="$INVENTRA_DEPLOY_HOME/logs/deploy-$(date -u +%Y%m%d-%H%M%S).log"
exec > >(tee -a "$log_file") 2>&1
info "Log: $log_file"

"$DEPLOY_DIR/preflight.sh"

if [ -z "$build_dir" ]; then
    build_dir="$("$DEPLOY_DIR/build.sh" ${build_args[@]+"${build_args[@]}"} | tee /dev/stderr | tail -n 1)"
fi
release_id="$(basename "$build_dir")"
[ -f "$build_dir/app/REVISION" ] || die "Build $build_dir has no REVISION file."

info "Comparing release $release_id with production (read-only)"
compare() {
    rsync -e "$RSYNC_RSH" -rlpt --checksum --dry-run --itemize-changes "$@" | grep -E '^[<>ch]f' || true
}
app_changes="$(compare --exclude='/.env' --exclude='/.env.*' --exclude='/storage/' --exclude='/bootstrap/cache/' --exclude='/public/' \
    "$build_dir/app/" "$INVENTRA_SSH_HOST:$REMOTE_APP/")"
public_changes="$(compare --exclude='/.well-known/' --exclude='/storage' "$build_dir/public/" "$INVENTRA_SSH_HOST:$REMOTE_PUBLIC/")"
count_lines() { if [ -z "$1" ]; then echo 0; else printf '%s\n' "$1" | wc -l | tr -d ' '; fi; }
info "Application files to add or replace: $(count_lines "$app_changes")"
info "Public files to add or replace: $(count_lines "$public_changes")"
if [ -n "$app_changes$public_changes" ]; then
    printf '%s\n%s\n' "$app_changes" "$public_changes" | sed '/^$/d' | awk '{print "    " $2}' | head -n 40
    [ "$(( $(count_lines "$app_changes") + $(count_lines "$public_changes") ))" -le 40 ] || echo "    ... (full list in $log_file)"
    printf '%s\n%s\n' "$app_changes" "$public_changes" >> "$log_file"
fi

ran="$(remote "cd '$REMOTE_APP' && '$INVENTRA_REMOTE_PHP' artisan tinker --no-ansi --execute='foreach (DB::table(\"migrations\")->pluck(\"migration\") as \$m) { echo \$m, PHP_EOL; }'" \
    | grep -E '^[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[A-Za-z0-9_]+$' | LC_ALL=C sort -u)" \
    || die "Could not read the production migration history."
[ -n "$ran" ] || die "The production migration history is empty; refusing to deploy over an uninitialised database."
pending="$(find "$build_dir/app/database/migrations" -maxdepth 1 -type f -name '*.php' -exec basename {} .php \; | LC_ALL=C sort -u \
    | LC_ALL=C comm -23 - <(printf '%s\n' "$ran"))"
approval=none
if [ -n "$pending" ]; then
    info "Pending migrations ($(count_lines "$pending")):"
    printf '%s\n' "$pending" | sed 's/^/    /'
else
    info "No pending migrations."
fi

if [ "$dry_run" -eq 1 ]; then
    ok "Dry run complete. Nothing was uploaded or changed on the server."
    exit 0
fi

if [ -n "$pending" ]; then
    [ "$migrate" -eq 1 ] || die "This release has pending migrations. Review them, then re-run with --migrate to approve them."
    confirm_phrase "MIGRATE" "These $(count_lines "$pending") migration(s) will run on the production database after a database backup."
    approval="$(printf '%s\n' "$pending" | sha256_of_stdin)"
fi

confirm_phrase "DEPLOY" "Deploy release $release_id to $INVENTRA_SITE_URL? The site is in maintenance mode for the copy and cache rebuild."

info "Uploading release $release_id"
sync_remote_tooling
previous="$(remote "ls -1 '$REMOTE_TOOL/releases' 2>/dev/null | grep -v '^$release_id\$' | tail -n 1" || true)"
link_dest=()
if [ -n "$previous" ]; then
    home="$(remote 'printf %s "$HOME"')"
    link_dest=(--link-dest="$home/$REMOTE_TOOL/releases/$previous/app")
fi
remote "mkdir -p '$REMOTE_TOOL/releases/$release_id'"
rsync -e "$RSYNC_RSH" -rlptz --checksum ${link_dest[@]+"${link_dest[@]}"} "$build_dir/app/" "$INVENTRA_SSH_HOST:$REMOTE_TOOL/releases/$release_id/app/"
rsync -e "$RSYNC_RSH" -rlptz --checksum "$build_dir/public/" "$INVENTRA_SSH_HOST:$REMOTE_TOOL/releases/$release_id/public/"
ok "Uploaded to $REMOTE_TOOL/releases/$release_id"

info "Activating on the server"
status="$(run_detached "$release_id" activate.sh \
    "$INVENTRA_REMOTE_ROOT" "$release_id" "$INVENTRA_REMOTE_PHP" "$INVENTRA_SITE_URL" "$INVENTRA_HEALTH_MARKER" "$approval" | tail -n 1)"

case "$status" in
    SUCCEEDED) ok "Deployed $release_id. Server log: $REMOTE_TOOL/runs/$release_id/run.log" ;;
    FAILED_ROLLED_BACK) die "Deployment failed and the previous code was restored. See the log above." ;;
    BLOCKED_UNAPPROVED_MIGRATIONS) die "Pending migrations changed since approval; nothing was changed. Re-run the deployment." ;;
    *) die "Deployment ended with status $status. Check deploy/status.sh $release_id before doing anything else." ;;
esac
