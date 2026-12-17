# MariaDB 11.4.13 compatibility audit

**Date:** 2026-12-15
**Target:** Namecheap shared hosting, `11.4.13-MariaDB-cll-lve`, PHP 8.4.28
**Codebase:** Laravel 13.26.1, 77 migrations, working tree as of this date
**Scope:** fast, decision-oriented audit. No application code, migration, dependency, environment file,
production ZIP or existing database was changed.

## Executive verdict

**CONDITIONALLY COMPATIBLE — deployable on MariaDB 11.4.13.**

- No MariaDB incompatibility was found, statically or live.
- All 77 migrations ran successfully on a fresh MariaDB 11.4.13 database.
- The full automated suite (all 1,567 tests) ran against MariaDB: 1,564 passed, 2 skipped, 1 failed. The
  failure is a date-dependent test bug that fails identically on MySQL. No MariaDB-specific failure.

The conditions are:

1. Set `DB_CONNECTION=mariadb` in production.
2. Record the decision in the project contract, which still lists MariaDB as unsupported.
3. Run the post-deployment smoke check in `DEPLOYMENT-GUIDE.md` section 15.

## How it was tested

- **Isolated engine.** The Homebrew `mariadb@11.4` keg, version **11.4.13** (the same version as
  production), started with `--no-defaults` on its own throw-away data directory, port 3307 and socket in
  a scratch directory. Local MySQL 9.6 and its databases were never connected to or touched.
- **Scratch copy.** Tests ran from a scratch copy of the project with no `.env`. Only in that copy, the test
  bootstrap was pointed at the `mariadb` connection. The bootstrap refused to run unless the live server
  reported MariaDB 11.4 on port 3307. The database user existed only on the throw-away instance.
- **Static review** of every migration and of all raw SQL in `app/`.

## Findings summary

| Area | Finding | Severity | Evidence |
|---|---|---|---|
| Migrations | All 77 run on a fresh 11.4.13 database: once with the `mariadb` driver for schema inspection, once for the suite, and once with the `mysql` driver. Exit 0, about 39 s, 0 pending. | None | `php artisan migrate --force` → 77 `DONE`; `migrate:status` → 77 `Ran` |
| Migrations (raw SQL) | 52 migrations use raw SQL. All of it is portable: `ADD/DROP CONSTRAINT` (never `DROP CHECK`), `MODIFY` of ENUM lists, CHECKs using `CHAR_LENGTH`, `TRIM`, `CAST` and `UPPER`, `UPDATE … INNER JOIN`, `CONVERT_TZ` with numeric offsets, and `information_schema` lookups that avoid engine-specific columns. No `REGEXP`, generated columns, full-text or spatial indexes, triggers or procedures. | None | Static grep of `database/migrations` |
| SQL queries | Raw SQL in `app/` uses only `SUM`, `COALESCE`, `COUNT`, `MAX`, `ABS`, `DATE`, `DATE_FORMAT`, `CONCAT`, `REPLACE` and a boolean `ORDER BY`. No window functions, CTEs, lateral joins, `REPLACE INTO` or `ON DUPLICATE KEY`. Two `insertOrIgnore` calls (`INSERT IGNORE`, supported). | None | 42 `selectRaw`, 19 `DB::raw`, 4 `*Raw` clauses reviewed |
| JSON operations | 8 JSON columns become `LONGTEXT` with an implicit `json_valid()` CHECK. All are read and written only through Eloquent `array` casts; no JSON path queries or JSON SQL functions. MariaDB keeps object key order where MySQL re-sorts it; no code depends on stored key order. The discount cart fingerprint is rebuilt from canonicalised PHP arrays. | Low (documented difference) | `app/Models/*` casts; `app/Support/CartSnapshot.php` |
| Indexes and constraints | 48 tables (all InnoDB, `utf8mb4_unicode_ci`), 198 foreign keys (159 RESTRICT, 23 SET NULL, 16 CASCADE), 339 indexes (123 unique), 53 application CHECKs plus 8 `json_valid` CHECKs. All are created and enforced. | None | `information_schema` on the MariaDB schema |
| Laravel compatibility | Laravel 13.26.1 has a first-class MariaDB driver (connector, connection, query and schema grammars). Its only version gates (10.5.2 for column rename, 10.7 for native UUID) are below 11.4.13. Laravel strict mode sets the same `sql_mode` as on MySQL: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. | None | `vendor/laravel/framework/src/Illuminate/Database/*MariaDb*`; live `@@session.sql_mode` |
| Dependencies | Only Laravel itself talks to the database. dompdf, Livewire and Tinker have no engine coupling. `pdo_mysql` (mysqlnd, PHP 8.4) connects to 11.4.13 without issue. | None | `composer.lock`; live connection |
| Transactions | 68 `lockForUpdate`, 1 `sharedLock` (`LOCK IN SHARE MODE`), REPEATABLE READ by default (as MySQL), InnoDB row locks. The completed suite covered the sale, payment, return, refund, discount, purchase and expense transaction tests, and all 23 concurrency tests (including alert projection and staff-seat claims under concurrency). All passed. | None found | Both suite runs |
| Automated suite | All 1,567 tests ran in two parts. Part 1 (tests 1–1,247): 1,244 passed, 2 skipped, 1 failed. Part 2 (the remaining 320: Tenancy 129, Ui 31, WhatsAppAutomation 160, including the 3 staff-seat concurrency tests): 320 passed, 0 failed, 0 skipped, 2,514 assertions. The only failure is `ReportsDashboardTest::test_the_year_comparison_uses_the_matching_period_last_year`, a date-dependent test bug that fails on MySQL too in December. | None (coverage complete) | `phpunit.log`; `phpunit-remaining.log` and JUnit XML for part 2 |

## Critical issues

**None confirmed.** No construct was found that fails on MariaDB 11.4.13, and nothing failed when run.

### Potential risks (not blockers)

1. **CHECK violations are reported as "duplicate" by six SQLSTATE handlers.** MariaDB reports a CHECK
   violation as SQLSTATE `23000` (error 4025); MySQL uses `HY000` (3819). These handlers treat any `23000` as a
   uniqueness clash:
   - `app/Http/Controllers/Inventory/ProductController.php:339`
   - `app/Http/Controllers/CustomerController.php:455`
   - `app/Http/Controllers/StaffController.php:105` and `:159`
   - `app/Http/Controllers/Inventory/CategoryController.php:93`
   - `app/Actions/Profile/UpdateOwnProfile.php:104`

   Of the tables these write, only `products` has CHECKs (`products_current_stock_non_negative` and
   `products_reorder_level_non_negative`), and form validation rejects negative values first. The worst
   case is a misleading "That SKU is already in use" message instead of a server error. No data is
   corrupted, because the database still refuses the row. Foreign-key violations are already `23000` on
   MySQL, so this class of behaviour is not new. *Potential risk, low.*
2. **Native `UUID` column.** With the `mariadb` driver, `whatsapp_deliveries.request_id`
   (`2026_08_26_030000`, `$table->uuid('request_id')`) is created as MariaDB's native `UUID` type, not
   `char(36)`. No current code writes to this table (it is the retired receipt-delivery feature), so there is
   no runtime effect. *Potential risk, negligible.*
3. **Backfill migrations only ran on empty tables.** Data backfills (`UPDATE … JOIN`, `CONVERT_TZ`, the
   exactly-one-Business ownership backfill) did nothing on a fresh database. That is exactly the production
   case (a fresh install). It would matter only if an existing MySQL dataset were imported and then migrated.
   *Not applicable to this deployment.*
4. **Host server settings.** Shared hosting can set server variables differently (`max_allowed_packet`,
   `wait_timeout`, connection limits under CloudLinux LVE). These are operational settings, not
   compatibility issues. Confirm with the smoke test.

## Migration assessment

- **Ran successfully on MariaDB 11.4.13:** all 77, from an empty database, with the `mariadb` driver and
  also with the `mysql` driver.
- **Need additional testing:** none for a fresh install. Data-carrying backfill paths were not exercised
  (risk 3); a fresh install does not need them.
- **Confirmed incompatibilities:** none.
- **Can all 77 be expected to run in production:** yes, on a fresh, empty database with privileges to
  create, alter, index, reference and drop. No TRIGGER privilege is needed.

## Production recommendation

1. **Can we use Namecheap's MariaDB 11.4.13?** Yes, with `DB_CONNECTION=mariadb`. The `env.production.example`
   in the deployment ZIP defaults to `mysql`; change it when creating the production `.env`.
2. **Can we safely run all 77 migrations on it?** Yes. They completed on 11.4.13 from an empty database.
3. **Will the application work correctly after migration?** Yes, as far as automated tests can show. 1,564 of
   1,567 tests passed on MariaDB 11.4.13, 2 were skipped (also skipped on MySQL), and the one failure is a
   date bug that fails identically on MySQL.
4. **Any data-integrity risks?** None found. All 198 foreign keys and 53 CHECK constraints are created and
   enforced, and money and stock use `DECIMAL(15,2)`/`DECIMAL(15,3)`. The only engine difference touching
   integrity paths is the error-message classification in risk 1, which never lets bad data in.
5. **Must we insist on MySQL 8.0+?** No technical reason was found. The only reason is the project contract
   in `AGENTS.md` ("MariaDB is not supported"), which should be updated to record this decision if you deploy
   on MariaDB.
6. **Minimum additional testing before deployment:**
   - No further pre-deployment test runs are required: the remaining 320 tests have since passed on MariaDB.
   - After deploying, run the **post-migration smoke check** in `DEPLOYMENT-GUIDE.md` section 15: register a
     business, sign in and out, password reset, one product, one sale with payment, the receipt PDF, one
     report page, and confirm the scheduler log.

### Changes recommended (not implemented)

- Production `.env`: set `DB_CONNECTION=mariadb`. This is a deployment value, not a code change.
- Project documentation: once accepted, update `AGENTS.md` and `docs/production-runtime.md` to state
  MariaDB 11.4.x as a supported production engine, and record this audit as the evidence.
- Optional hardening: narrow the six `23000` handlers to the duplicate-key error code (1062), so a CHECK
  violation surfaces as an error rather than a "duplicate" message.
- Optional: make `ReportsDashboardTest::test_the_year_comparison_uses_the_matching_period_last_year`
  independent of the month it runs in.
