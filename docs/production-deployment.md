# Production Deployment

How Inventra is built and deployed to production (Namecheap shared hosting, `https://getinventra.app`)
from a development machine over SSH. The tooling lives in [`deploy/`](../deploy).

## Architecture

The server has PHP 8.4 but no Composer and no Node.js, so every release is **built locally** and
uploaded complete:

```
 local machine                                     server (inventra-prod)
 ─────────────                                     ──────────────────────
 git HEAD ─► clean build tree                      ~/inventra_app/inventra-namecheap/
            composer install --no-dev                ├── inventra_app/      live Laravel app
            npm ci && npm run build                  │     ├── .env         never written by tooling
            artisan optimize (compile check)         │     └── storage/     never written by tooling
            ─► builds/<release>/{app,public}         ├── public_html/       document root
                        │                            │     ├── index.php    server-owned, never replaced
                        │ rsync (checksum,           │     ├── .htaccess    server-owned, never replaced
                        │  hard-links unchanged)     │     └── .well-known/ server-owned, never replaced
                        └──────────────────────────► └── .deploy/          tooling (mode 700)
                                                           ├── bin/         server-side scripts
                                                           ├── releases/<id>/{app,public}
                                                           ├── backups/<id>/code.tar.gz [, database.sql.gz]
                                                           ├── runs/<id>/run.log, status, stale-files.txt
                                                           ├── history.log, current-release
                                                           └── lock/        present only during a run
```

Activation runs **on the server, detached from the SSH session** (`nohup`), so a dropped connection
cannot interrupt a deployment half-way. The local script streams its log and reports the outcome.

### Guarantees

- `inventra_app/.env` and `inventra_app/storage/` are never uploaded, overwritten or deleted.
- Nothing outside `~/inventra_app/inventra-namecheap/` is written. Other sites on the account
  (`amtbinventory.app`, `faramaka`, the main domain) and the home directory's older Inventra backups,
  releases and scripts are never touched.
- Nothing is deleted from the application or the document root. Releases add and replace files;
  files a release no longer contains are listed in `runs/<id>/stale-files.txt` for review.
- Migrations run only with `--migrate`, a typed `MIGRATE` confirmation, and only the exact set of
  migrations that was shown when it was approved (checked again on the server under the lock).
  A database backup is taken first.
- Destructive database commands (`migrate:fresh|reset|refresh|rollback`, `db:wipe`, `db:seed`) and
  `tinker` are not available through the tooling at all.
- The site never stays in maintenance mode after a failure: the server-side script leaves
  maintenance mode on every exit path, falling back to removing the maintenance file if `artisan`
  itself cannot boot.
- The application cache store is never cleared by a deployment, because it holds login-throttling
  state. Configuration, route, event and view caches are cleared and rebuilt.
- Secrets are never printed: preflight reads only non-secret configuration, and the database backup
  uses a temporary 0600 client option file built from the application's own configuration.

## Commands

| Command | Effect on production |
|---|---|
| `deploy/preflight.sh` | Read-only checks (local toolchain, SSH, server configuration). |
| `deploy/deploy.sh --dry-run` | Builds locally, then lists the files that would change and the pending migrations. Read-only. |
| `deploy/deploy.sh` | Builds, uploads and activates a release (typed `DEPLOY` confirmation). |
| `deploy/deploy.sh --migrate` | As above, and runs the listed pending migrations (typed `MIGRATE` confirmation). |
| `deploy/status.sh [run-id]` | Current release, lock, maintenance state, history; or one run's log. Read-only. |
| `deploy/backup.sh [--with-database]` | Writes a backup to `.deploy/backups/`. Does not change the site. |
| `deploy/rollback.sh --list` / `<backup-id>` | Lists backups / restores code from one (typed `ROLLBACK` confirmation). |
| `deploy/artisan.sh <command>` | Allow-listed Artisan commands; state-changing ones need a typed `RUN`. |

Settings (SSH alias, deployment root, PHP binary, site URL, health-check text, local build directory)
are in [`deploy/config.sh`](../deploy/config.sh) and contain no secrets.

## What a deployment does

1. **Preflight** (read-only): PHP ≥ 8.4.1, server tools, writable `storage` and `bootstrap/cache`,
   `.env` present, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `APP_KEY` set, database
   reachable, not in maintenance mode, no deployment lock, `/up` returns 200. Warnings (not blocking):
   `.env` mode, mail sender, cron job, secure cookies, maintenance driver.
2. **Build** (local): from a clean `git archive` of HEAD. Refuses uncommitted changes unless
   `--allow-dirty`. Runs `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`,
   then boots the release in production mode and compiles every cache to catch broken providers,
   routes and views before upload. Fails if `.env`, keys, `public/hot`, development packages or a
   local URL (`inventra.test`, the Vite dev server) reach the release. Sets permissions to 755/644
   (`artisan` 755) and writes `REVISION` (release id, commit, dirty flag, build time).
3. **Compare** (read-only): `rsync --dry-run --checksum` against the live directories, and the release's
   migrations against the production `migrations` table.
4. **Approve**: `MIGRATE` (only with `--migrate` and pending migrations), then `DEPLOY`.
5. **Upload** to `.deploy/releases/<id>/`, hard-linking files unchanged since the previous release.
6. **Activate** on the server, under a lock:
   1. re-verify the release and the pending-migration set against the approval;
   2. back up live code to `.deploy/backups/<id>/code.tar.gz` (no `.env`, no `storage`), and the
      database to `database.sql.gz` when migrations will run;
   3. `php artisan down --retry=60 --secret=<random>`;
   4. copy the release into `inventra_app/` and `public_html/` (add/replace only), record stale files;
   5. clear configuration/route/event/view caches, `package:discover`, `php artisan optimize`;
   6. `php artisan migrate --force` (approved runs only);
   7. health checks through the maintenance bypass: `/up`, `/`, `/login`, `/privacy`, `/terms` return
      200, the homepage contains `DANCHO RESOURCE LTD`, and a built stylesheet is served;
   8. `php artisan up`, then the same health checks publicly.
7. **Report**: status `SUCCEEDED`, the log at `.deploy/runs/<id>/run.log`, a line in `history.log`,
   and a local log in `~/inventra-deployment/logs/`.

### When something fails

| Failure point | Automatic action | Status |
|---|---|---|
| Before any file is copied | Nothing to undo; leaves maintenance mode if entered. | `FAILED_NO_CHANGES` |
| Unapproved or changed migration set | Stops before backup and maintenance mode. | `BLOCKED_UNAPPROVED_MIGRATIONS` |
| After copying, before migrations | Restores code from this run's backup, rebuilds caches, leaves maintenance mode. | `FAILED_ROLLED_BACK` |
| During or after migrations | Keeps the new code (the schema may be ahead of the old code), leaves maintenance mode. Decide: fix forward, or restore code and database from this run's backups. | `FAILED_AFTER_MIGRATIONS` |
| Restore itself failed | Leaves maintenance mode; run `deploy/rollback.sh <id>`. | `FAILED_ROLLBACK_INCOMPLETE` |

A stale lock (no deployment running, `.deploy/lock` present) is never removed automatically; check
`deploy/status.sh`, then remove the directory by hand.

## Rollback

```bash
deploy/rollback.sh --list          # backups: <id>  <size>  code.tar.gz [database.sql.gz]
deploy/rollback.sh <release-id>    # restore the code as it was just before <release-id>
```

Rollback backs up the current code first (as `<timestamp>-rollback`), restores application and
public files, rebuilds caches and runs the same health checks. It does not delete files added by
later releases and never touches the database, `.env` or `storage`.

**Database restore is deliberately manual.** Restoring `database.sql.gz` replaces production data
and needs an explicit decision. If approved, the procedure is: `deploy/artisan.sh down`, restore the
dump with the `mariadb` client into the production database (credentials from cPanel, entered
interactively, never on the command line), then roll back the code to the matching backup.

## Retention

Releases share unchanged files through hard links, so each costs only its changed files. Backups
are about 20 MB of code each, plus the database dump when taken. Nothing is pruned automatically;
review with `deploy/rollback.sh --list` and remove old `.deploy/backups/<id>` and
`.deploy/releases/<id>` directories by hand when space is needed. Keep at least the two most recent.

## First deployment

The live installation predates this tooling (it was uploaded from `inventra-namecheap-production.zip`),
so the first run differs only in that there is no previous release to hard-link against and no
`current-release` yet. The procedure:

1. Commit the changes to be deployed; the build refuses uncommitted work.
2. `deploy/preflight.sh` and resolve every FAIL.
3. `deploy/deploy.sh --dry-run` and review the listed file changes and pending migrations
   (none are expected: the current 77 migrations have all run).
4. `deploy/deploy.sh` and type `DEPLOY`.
5. Check `deploy/status.sh` and `runs/<id>/stale-files.txt`.

## Outstanding production prerequisites

Each needs a production change and is applied separately, with approval:

- **Scheduler cron job** is missing for this site. Add in cPanel > Cron Jobs (every minute if the plan
  allows, otherwise every five minutes):
  `/usr/local/bin/php /home/<user>/inventra_app/inventra-namecheap/inventra_app/artisan schedule:run >> /dev/null 2>&1`
- **Mail sender**: `MAIL_FROM_ADDRESS` is unset, so mail is sent from `hello@example.com`. Set it, and
  `MAIL_FROM_NAME=Inventra`, in `.env`, then `deploy/artisan.sh optimize`.
- **`.env` permissions**: currently 644; set to 600.
- **`www.getinventra.app` returns 400**: enable the commented canonical-host block in
  `public_html/.htaccess` (the certificate already covers `www`).
- **Leftover directory** `~/inventra_app/inventra-name/` holds another `.env`; review and remove it.
- **Database driver**: production connects with `DB_CONNECTION=mysql` to MariaDB 11.4.14. The
  compatibility audit recommends `mariadb`; this stays unchanged until that change is separately
  verified and approved.
- **Content-Security-Policy** is empty in production; a hardening item, not a deployment blocker.
- **First Administrator** for business 1 ("Inventra Smart Trade"):
  `deploy/artisan.sh inventra:create-admin --business=1` (interactive; the password is typed into
  the hidden prompt on the server).
- **Platform owner** (after the platform migrations run): `deploy/artisan.sh super-admin:create-owner`,
  then sign in at `/super-admin/login` and enrol the authenticator. A lost password or second factor
  is restored with `deploy/artisan.sh super-admin:recover-owner --password` or `--mfa`. Both are
  interactive and need a typed `RUN`.
