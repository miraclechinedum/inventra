# Shared helpers for the local deployment scripts. Compatible with the bash 3.2 that ships with macOS.

DEPLOY_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$DEPLOY_DIR/.." && pwd)"

# shellcheck source=deploy/config.sh
. "$DEPLOY_DIR/config.sh"

REMOTE_APP="$INVENTRA_REMOTE_ROOT/inventra_app"
REMOTE_PUBLIC="$INVENTRA_REMOTE_ROOT/public_html"
REMOTE_TOOL="$INVENTRA_REMOTE_ROOT/.deploy"

if [ -t 1 ]; then
    C_RED=$'\033[31m'; C_YELLOW=$'\033[33m'; C_GREEN=$'\033[32m'; C_BOLD=$'\033[1m'; C_RESET=$'\033[0m'
else
    C_RED=''; C_YELLOW=''; C_GREEN=''; C_BOLD=''; C_RESET=''
fi

info() { printf '%s==>%s %s\n' "$C_BOLD" "$C_RESET" "$*"; }
ok() { printf '%s  ok%s %s\n' "$C_GREEN" "$C_RESET" "$*"; }
warn() { printf '%swarn%s %s\n' "$C_YELLOW" "$C_RESET" "$*" >&2; }
die() { printf '%sfail%s %s\n' "$C_RED" "$C_RESET" "$*" >&2; exit 1; }

# Key authentication only, never a password prompt. Connection sharing is disabled: a multiplexed
# master that stalls makes rsync hang indefinitely, while a fresh connection per call fails fast.
# Keepalives end a dead connection instead of waiting on it.
SSH_OPTS="-o BatchMode=yes -o ControlMaster=no -o ControlPath=none -o ConnectTimeout=20 -o ServerAliveInterval=15 -o ServerAliveCountMax=4"
export RSYNC_RSH="ssh $SSH_OPTS"

remote() {
    # shellcheck disable=SC2086
    ssh $SSH_OPTS "$INVENTRA_SSH_HOST" "$@"
}

# Runs a local script on the server through stdin, so read-only checks leave no file behind.
remote_script() {
    local script="$1"
    shift
    # shellcheck disable=SC2086
    ssh $SSH_OPTS "$INVENTRA_SSH_HOST" bash -s -- "$@" < "$script"
}

# Requires the operator to type an exact phrase. Refuses when there is no terminal to type it in.
confirm_phrase() {
    local phrase="$1" prompt="$2" answer
    [ -t 0 ] || die "Confirmation required, but there is no interactive terminal."
    printf '%s\n%sType %s to continue:%s ' "$prompt" "$C_BOLD" "$phrase" "$C_RESET"
    IFS= read -r answer
    [ "$answer" = "$phrase" ] || die "Not confirmed. Nothing was changed."
}

require_local_tools() {
    local tool
    for tool in "$@"; do
        command -v "$tool" >/dev/null 2>&1 || die "Required local tool not found: $tool"
    done
}

sha256_of_stdin() {
    shasum -a 256 | cut -d' ' -f1
}

# Copies the server-side scripts into the tool directory. They are the tool's own files; nothing
# belonging to the application or to another site is touched.
sync_remote_tooling() {
    remote "mkdir -p '$REMOTE_TOOL/bin' '$REMOTE_TOOL/releases' '$REMOTE_TOOL/backups' '$REMOTE_TOOL/runs' '$REMOTE_TOOL/tmp' && chmod 700 '$REMOTE_TOOL'" \
        || die "Could not prepare $REMOTE_TOOL on the server."
    rsync -e "$RSYNC_RSH" -rlt "$DEPLOY_DIR/remote/" "$INVENTRA_SSH_HOST:$REMOTE_TOOL/bin/" \
        || die "Could not upload the server-side deployment scripts."
    remote "chmod 700 '$REMOTE_TOOL/bin' && chmod 600 '$REMOTE_TOOL/bin/'*" \
        || die "Could not restrict the deployment scripts' permissions."
}

# Starts a server-side job detached from this SSH session, then streams its log (on stderr) until
# it ends, and prints the job's final status on stdout.
# A dropped connection therefore never interrupts a deployment half-way: the job finishes on the
# server and `deploy/status.sh` shows how it ended.
run_detached() {
    local run_id="$1" script="$2"
    shift 2
    local run_dir="$REMOTE_TOOL/runs/$run_id" args pid
    args="$(printf '%q ' "$@")"
    pid="$(remote "mkdir -p '$run_dir' && nohup bash '$REMOTE_TOOL/bin/$script' $args > '$run_dir/run.log' 2>&1 < /dev/null & echo \$!")" \
        || die "Could not start $script on the server."
    remote "tail -n +1 --pid=$pid -f '$run_dir/run.log'" >&2 || warn "Lost the log stream; the job continues on the server. Check with deploy/status.sh $run_id"
    remote "cat '$run_dir/status' 2>/dev/null || echo UNKNOWN"
}
