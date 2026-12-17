# Public website: deployment and Meta Business Verification readiness

Inventra's public website is served by the same Laravel application as the product. This document
covers what a reviewer must be able to see at `https://getinventra.app`, and the production settings
required to serve it. It complements, and does not replace, `docs/production-runtime.md`, which
remains the authoritative runtime and security contract.

## Public pages

| URL | Route name | View |
|---|---|---|
| `https://getinventra.app/` | `home` | `resources/views/home.blade.php` |
| `https://getinventra.app/about` | `about` | `resources/views/site/about.blade.php` |
| `https://getinventra.app/privacy` | `privacy` | `resources/views/site/privacy.blade.php` |
| `https://getinventra.app/terms` | `terms` | `resources/views/site/terms.blade.php` |

`/about-us`, `/privacy-policy` and `/terms-of-service` redirect permanently to the pages above. All
four pages are static, need no authentication, run no database queries, and are reachable by signed-in
users as well as guests. `/register` links to the Terms of Service and Privacy Policy.

Every page renders the shared footer (`resources/views/components/site-footer.blade.php`), which states
that Inventra is owned and operated by DANCHO RESOURCE LTD and shows the registered office, email and
phone number, with links to About, Privacy Policy and Terms of Service.

### Changing company details

The operator's published details live only in `config/company.php`: legal name, registered office,
email, phone, website and the legal pages' "Last updated" date. They are public identity, not secrets,
and they are deliberately separate from a subscribing Business's own `BusinessSettings`. When the
wording of the Privacy Policy or Terms of Service changes, update `legal_updated_at`. Run
`php artisan config:cache` again after any change in production.

### Search engines and crawlers

`public/robots.txt` allows `/`, `/about`, `/privacy` and `/terms`, and disallows everything else.
Application pages stay out of search indexes, and they require authentication regardless.

## Production settings required for getinventra.app

Set these in the production `.env`. Never commit that file. Values that are secrets are named here
but never written down.

- `APP_URL=https://getinventra.app`, exactly. The application enforces this host, so a request on any
  other hostname, including `www.getinventra.app`, is rejected. Choose one canonical host. Configure
  the web server to permanently redirect the other host (and all plain HTTP) to it before the request
  reaches Laravel.
- `APP_ENV=production` and `APP_DEBUG=false`.
- `APP_NAME=Inventra` is recommended. The local value is `Inventra Smart Trade`. `APP_NAME` is shown in
  page titles and the default mail sender name, and it derives the session cookie name unless
  `SESSION_COOKIE` is set.
- `SESSION_SECURE_COOKIE=true` and `SESSION_DOMAIN` unset (host-only cookie), as in
  `docs/production-runtime.md`.
- Mail: `MAIL_MAILER=smtp` with the provider's host, port, scheme, username and password.
  `MAIL_FROM_ADDRESS` should be an address on `getinventra.app`; the local configuration currently
  sends from a different domain. Publish SPF, DKIM and DMARC records for the sending domain, and test
  delivery of a password reset and an email verification.
- `info@getinventra.app` must be a working mailbox that someone monitors. It is published on every page
  and is the contact point for privacy requests.
- Database, cache, sessions, scheduler, logging, `TRUSTED_PROXIES` and CSP: follow
  `docs/production-runtime.md`.
- HTTPS: a valid certificate covering every hostname that is served or redirected. Enable HSTS only
  after HTTPS is confirmed (the application sends it only for secure production requests).

Before go-live, run `npm run build`, then `php artisan config:cache`, `php artisan route:cache` and
`php artisan view:cache` after the final environment values are in place. Confirm that `public/hot` is
absent.

## Meta Business Verification checklist

Meta's earlier rejection said reviewers could not find or verify the website. Before resubmitting:

1. `https://getinventra.app`, `/about`, `/privacy` and `/terms` load over HTTPS from outside your
   network, with no password protection, maintenance mode, IP or country restriction, or certificate
   warning.
2. The legal name, registered office address and phone number in the footer exactly match the
   company's registration documents and the details entered in Meta Business Manager.
3. The business email entered in Meta uses the website's domain (`info@getinventra.app`), and that
   mailbox can receive Meta's verification code.
4. Verify the domain in Meta Business Manager. The DNS TXT record method and the HTML file upload
   method need no code change; an uploaded verification file goes in `public/`. The meta-tag method
   would need a small, reviewed addition to the homepage `<head>`.
5. Where Meta asks for policy URLs (for example in the WhatsApp or Meta app settings), use
   `https://getinventra.app/privacy` and `https://getinventra.app/terms`.

## Open items before launch

- **Database engine conflict.** `docs/production-runtime.md` records the Namecheap host as running
  MariaDB 11.4 and documents MariaDB 11.4.x as supported, but `AGENTS.md` states that MySQL 8.0.19+ is
  the only supported engine and that MariaDB is not supported. Migrations added after the MariaDB
  compatibility pass have not been validated on MariaDB. Settle which engine production runs before the
  first production migration.
- **Legal review.** The Privacy Policy and Terms of Service describe the application as implemented.
  They should still be reviewed by a Nigerian legal practitioner before publication. In particular,
  review the NDPA controller/processor allocation, cross-border transfer wording, whether a Data
  Protection Officer or NDPC registration is required, the limitation of liability, and the choice of
  Lagos State courts.
- **Hosting location.** No document records the country where production data will be stored. The
  Privacy Policy's transfer section should be confirmed once hosting is chosen.
