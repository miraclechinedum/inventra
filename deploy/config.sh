# Production deployment settings. Sourced by the scripts in deploy/.
#
# Nothing here is secret: credentials stay in the server's .env and in ~/.ssh. Every value can be
# overridden from the environment for a one-off run, e.g. INVENTRA_SSH_HOST=other ./deploy/deploy.sh.

# SSH host alias from ~/.ssh/config (key-only authentication, pinned host key).
INVENTRA_SSH_HOST="${INVENTRA_SSH_HOST:-inventra-prod}"

# Deployment root on the server, relative to the account's home directory. It holds the Laravel
# application, the domain's document root and the tool's own .deploy directory, and nothing outside
# it is ever written by these scripts.
INVENTRA_REMOTE_ROOT="${INVENTRA_REMOTE_ROOT:-inventra_app/inventra-namecheap}"

# Command-line PHP on the server; must be the same 8.4 build the web server uses.
INVENTRA_REMOTE_PHP="${INVENTRA_REMOTE_PHP:-/usr/local/bin/php}"

# Canonical production URL, used for health checks. Must equal APP_URL in the server's .env.
INVENTRA_SITE_URL="${INVENTRA_SITE_URL:-https://getinventra.app}"

# Text the rendered homepage must contain for a deployment to count as healthy.
INVENTRA_HEALTH_MARKER="${INVENTRA_HEALTH_MARKER:-DANCHO RESOURCE LTD}"

# Local working area for builds and deployment logs. Kept outside the repository so builds never
# pick up, or leave behind, files in the working tree.
INVENTRA_DEPLOY_HOME="${INVENTRA_DEPLOY_HOME:-$HOME/inventra-deployment}"
