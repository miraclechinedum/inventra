#!/usr/bin/env bash
# Read-only checks of the local toolchain and the production server. Changes nothing anywhere.
#
#   deploy/preflight.sh
#
# Exits non-zero when any check FAILs; WARN lines are reported but do not block a deployment.
set -euo pipefail

. "$(dirname "$0")/lib.sh"

failures=0

info "Local toolchain"
for tool in git php composer node npm rsync ssh tar shasum openssl curl; do
    if command -v "$tool" >/dev/null 2>&1; then ok "$tool"; else warn "missing: $tool"; failures=$((failures + 1)); fi
done
if php -r 'exit(version_compare(PHP_VERSION, "8.4.1", ">=") ? 0 : 1);'; then
    ok "PHP $(php -r 'echo PHP_VERSION;') (builds the production autoloader)"
else
    warn "Local PHP $(php -r 'echo PHP_VERSION;') is older than 8.4.1, which composer.lock requires"
    failures=$((failures + 1))
fi

cd "$REPO_ROOT"
if [ -n "$(git status --porcelain)" ]; then
    warn "Uncommitted changes; deploy.sh will refuse them unless --allow-dirty is passed"
else
    ok "Working tree clean at $(git rev-parse --short HEAD) ($(git rev-parse --abbrev-ref HEAD))"
fi

info "SSH connection to $INVENTRA_SSH_HOST"
if who="$(remote 'echo "$(whoami)@$(hostname)"' 2>&1)"; then
    ok "$who"
else
    die "Cannot connect with key authentication: $who"
fi

info "Production checks (read-only)"
while IFS=$'\t' read -r level message; do
    case "$level" in
        PASS) ok "$message" ;;
        WARN) warn "$message" ;;
        FAIL) printf '%sfail%s %s\n' "$C_RED" "$C_RESET" "$message" >&2; failures=$((failures + 1)) ;;
        INFO) printf '    %s\n' "$message" ;;
        *) [ -n "$level" ] && printf '    %s %s\n' "$level" "$message" ;;
    esac
done < <(remote_script "$DEPLOY_DIR/remote/preflight.sh" "$INVENTRA_REMOTE_ROOT" "$INVENTRA_REMOTE_PHP" "$INVENTRA_SITE_URL")

if [ "$failures" -gt 0 ]; then
    die "$failures check(s) failed."
fi
ok "Preflight passed."
