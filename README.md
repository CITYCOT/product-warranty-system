# Dammaanad Product Warranty System

## Project Overview

Dammaanad is an academic proposal for digitizing warranty operations at a
hypothetical electronics retail store. The scenario includes paper-based
registration, difficulty verifying coverage when receipts are lost, manual
expiry calculations, IMEI/serial identification, claims, repairs,
manager-approved replacements, QR verification, and warranty reports.

The project proposes web and mobile applications, a shared REST API, and a
relational database. This workspace contains Lab 03 planning documents,
proposed Lab 04 design artifacts, and the local Lab 05 PHP API. It does not
claim that a real interview or client approval has occurred. Human-reported
Lab 05 test results are summarized below and are not independently verified;
web and mobile clients remain unimplemented.

## Initial Academic Scope

- User authentication and role management.
- Customer and product registration.
- IMEI and serial-number validation and warranty registration.
- Automatic expiry calculation and warranty status/search, including
  receipt-free lookup of an existing registration.
- QR-code verification.
- Claim submission and approve/reject workflow.
- Repair and replacement management, with manager approval before a
  replacement is finalized.
- Active, expired, and claim-related warranty reports.
- A dashboard with operational warranty and claim statistics.
- Shared REST API and relational database for web and mobile clients.

The exact business policies, permissions, data fields, and quality targets
remain proposed pending academic review.

## Separate Future Commercial Possibilities

The following are outside the initial academic scope unless separately
approved: point-of-sale or inventory integrations, automated email/SMS,
payments, multi-retailer commercial tenancy, external repair-provider
integrations, bulk migration, advanced analytics, and report exports.

## Proposed Architecture

The web and mobile applications use a shared REST API. The API applies
authentication, authorization, validation, warranty calculations, claim and
service workflows, verification, reports, and dashboard rules. A shared
relational database is the source of truth for users, customers, products,
identifiers, warranties, claims, repairs, and replacements. The clients do
not maintain separate warranty databases.

At the end of Lab 04, technology, deployment, identity-provider, and QR
implementation choices were not specified.

## Issue-Aligned Documentation

The `US-01` through `US-15` identifiers and titles in
[User Stories](docs/USER_STORIES.md) follow the supplied issue list. The
same IDs are used in [Requirements](docs/REQUIREMENTS.md),
[Backlog](docs/BACKLOG.md), and [Sprint Plan](docs/SPRINT_PLAN.md).
The shared API foundation is tracked separately as technical enabler
`EN-01`, preceded by planning enabler `EN-02`; the additional cross-cutting
API requirement is `FR-16`.

| Document | Purpose |
|---|---|
| [Meeting notes](docs/MEETING_NOTES.md) | Simulated exercise for the hypothetical academic scenario |
| [Requirements](docs/REQUIREMENTS.md) | Functional and measurable non-functional requirements, assumptions, and traceability |
| [SRS-lite](docs/SRS.md) | Scope, roles, system overview, business rules, and acceptance criteria |
| [User stories](docs/USER_STORIES.md) | The 15 issue-aligned stories with Given/When/Then criteria |
| [Product backlog](docs/BACKLOG.md) | MoSCoW priorities, Fibonacci estimates, dependencies, and proposed sprints |
| [Sprint plan](docs/SPRINT_PLAN.md) | Sprint 0 and a recalculated development roadmap |
| [AI activity log](AI_LOG.md) | AI-assisted drafting, revision activity, and verification limits |

## Status

The hypothetical scenario and supplied issue titles are planning inputs, not
verified client statements or evidence that GitHub issues were retrieved.
Priorities, estimates, and policy decisions are proposals. No commit or push
was made. Lab 05 backend implementation status is documented separately below.

## Lab 04 — Proposed Design and Architecture

The following artifacts record the Lab 04 academic design proposals; they
preserve the Lab 03 requirement and story identifiers, including open policy
decisions and proposed quality targets. The Lab 05 API implementation status
is described in its own section below.

| Artifact | Description |
|---|---|
| [System architecture](docs/ARCHITECTURE.md) | Layered web/Flutter/API/database architecture, data flow, security, and traceability |
| [Database design](docs/DATABASE_DESIGN.md) | Proposed MariaDB schema, relationships, constraints, normalization, and test scenarios |
| [REST API design](docs/API_DESIGN.md) | Proposed shared API routes, authorization, payloads, validation, and errors |
| [Use-case diagram](docs/diagrams/use-case.puml) | Roles and warranty/claims/service/report workflows |
| [Class diagram](docs/diagrams/class.puml) | Domain entities, types, operations, associations, and multiplicities |
| [Sequence diagram](docs/diagrams/sequence.puml) | Warranty registration, QR creation, search, and QR verification flows |
| [ERD](docs/diagrams/erd.puml) | Crow's-foot relationships corresponding to the proposed SQL schema |
| [Database schema](database/database.sql) | Non-destructive `dammaanad_db` InnoDB schema for MariaDB/MySQL |
| [Sample seed data](database/seed.sql) | Fictional Somali sample data with deliberately unusable password placeholders |
| [Migrations](database/migrations/) | Additive upgrades for an existing database (Lab 06 Phase 2), run in numeric order |
| [Role permissions](docs/ROLE_PERMISSIONS.md) | Final role and permission policy enforced by the API |

### XAMPP database setup (manual; not executed)

These import steps apply only to a separate, empty development database
after approval. They are **not** Lab 05 setup steps for the existing
`dammaanad_db`; do not rerun them against its existing 11 tables and 80 rows.

1. Start the XAMPP MySQL/MariaDB service.
2. Open phpMyAdmin or the MySQL command-line client.
3. Import `database/database.sql` to create the database and tables. The
   script uses `CREATE DATABASE IF NOT EXISTS` and does not drop existing
   databases or tables.
4. Import `database/seed.sql` once after schema creation to load fictional
   sample records. Its password values are unusable placeholders and cannot
   be used to sign in.
5. Confirm the installed MariaDB/MySQL version enforces the declared CHECK
   constraints; do not treat seed data as policy approval or test evidence.

No SQL was executed as part of this lab. Warranty durations, expiry
boundaries, identifier uniqueness scope, registration evidence, and role
permissions require human review. See
[Database Design](docs/DATABASE_DESIGN.md) and
[Requirements](docs/REQUIREMENTS.md).

### Project structure

```text
README.md
AI_LOG.md
docs/
  REQUIREMENTS.md
  SRS.md
  USER_STORIES.md
  BACKLOG.md
  SPRINT_PLAN.md
  MEETING_NOTES.md
  ARCHITECTURE.md
  DATABASE_DESIGN.md
  API_DESIGN.md
  API_TESTS.md
  diagrams/
    use-case.puml
    class.puml
    sequence.puml
    erd.puml
database/
  database.sql
  seed.sql
  demo_data_cleanup.sql
  migrations/
api/
  config/
  controllers/
  helpers/
  middleware/
  index.php
  .htaccess
postman/
  Dammaanad.postman_collection.json
```

## Lab 05 — PHP REST API (Local Development)

The `api/` directory now contains a native PHP 8.2/PDO REST API for the
documented warranty-management workflows. It uses server-side PHP sessions,
an HttpOnly/SameSite cookie, CSRF tokens for mutations, role checks and
parameterized PDO statements. The web and Flutter clients are not implemented.
The API is development code requiring the remaining verification listed in
[API test procedures](docs/API_TESTS.md).

### Existing database safety

The existing `dammaanad_db` and its data must be preserved. **Do not import
`database/database.sql` or `database/seed.sql` over the existing database**
as part of Lab 05. The API uses the existing 11-table schema, including
`claim_status_history`. Lab 06 Phase 2 adds three additive migrations in
`database/migrations/` (warranty transfer links, password change flag, audit
index). They have not been run against `dammaanad_db`; apply them in order
after a backup (see [Database design](docs/DATABASE_DESIGN.md#migrations)).
Until migration 001 is applied, replacement finalization answers
`503 MIGRATION_REQUIRED`. PHP session state is stored by PHP, not in MariaDB.
Automated tests use only a disposable `test` database (see
[API test procedures](docs/API_TESTS.md)).

### Local configuration

The defaults target XAMPP on this machine (`127.0.0.1:3306`, database
`dammaanad_db`, local MySQL user `root` with an empty password). They are for
local development only. Prefer setting Apache-process environment variables
and restarting Apache; do not put real passwords in source control.

| Variable | Local default / purpose |
|---|---|
| `APP_ENV` | `local` |
| `APP_BASE_PATH` | `/lab3` |
| `API_BASE_PATH` | `/lab3/api/v1` |
| `DB_HOST` | `127.0.0.1` |
| `DB_PORT` | `3306` |
| `DB_NAME` | `dammaanad_db` |
| `DB_USER` | `root` (local only) |
| `DB_PASSWORD` | empty (local XAMPP default only) |
| `BUSINESS_TIMEZONE` | `Africa/Mogadishu` (Phase 5C; replaces `APP_TIMEZONE`, which is no longer read). Stored times are always UTC |
| `SESSION_IDLE_TIMEOUT` | `1800` seconds |
| `SESSION_ABSOLUTE_TIMEOUT` | `28800` seconds |
| `SESSION_NAME` | `DAMMAANADSESSID` |
| `CORS_ALLOWED_ORIGINS` | `http://localhost,http://127.0.0.1` |
| `WARRANTY_DATE_BOUNDARY` | `inclusive`; provisional, allowed values `inclusive` or `exclusive` |

Confirm Apache's PHP 8.2 configuration enables `pdo_mysql`, JSON, and PHP
sessions. `mbstring` is used when available; validation has a byte-length
fallback. Use HTTPS for non-local environments. Do not expose this local
configuration to a public network.

### Apache routing and health check

Enable `mod_rewrite`, permit `.htaccess` overrides for this project, and
restart Apache. The API base URL is
`http://localhost/lab3/api/v1`; an unauthenticated health check is
`GET http://localhost/lab3/api/v1/health`. A healthy response reports both
the API and database as `available`; if PDO cannot connect, the health route
returns HTTP 503 with database `unavailable`.

Only `web/` and `api/` are served. The project-root `.htaccess` refuses
everything else (Git metadata, `database/`, `tests/`, `cli/`, `docs/`,
`vendor/`, Composer files and backups); `web/.htaccess` and `api/.htaccess`
re-open their folder for `index.php` and static assets only, and directory
listings are off. These rules need `.htaccess` overrides: on a server with
`AllowOverride None`, copy them into the virtual host. The PHP scripts in
`tests/` also answer 404 to any web request; they run only from the command
line. Security headers come from `web/index.php` and `api/index.php`, not
from Apache.

If rewrite support cannot be enabled, use the router fallback:
`http://localhost/lab3/api/index.php?route=health`; append route segments to
`route`, for example `?route=auth/session`. Verify Apache accepts query
strings and that the API directory remains under the local project.

### Secure local test accounts

The seeded demo users have unusable password placeholders and cannot sign in.
Do not replace or edit those users. Create separate local-only accounts via
phpMyAdmin using the existing four role rows and the emails the Postman
collection expects: `administrator@example.com`, `manager@example.com`,
`staff@example.com`, and `api.customer.local@example.test`, plus a roleless
`api.role-test.local@example.test` account (these match
`database/demo_data_cleanup.sql`; see [API Tests](docs/API_TESTS.md)).

Generate a password hash locally with PHP's `password_hash($password,
PASSWORD_DEFAULT)` for a strong local test password. Do not put the password
or generated hash in this repository, Postman collection, screenshots, or
shared logs. In phpMyAdmin, insert one new `users` row per role using that
role's existing ID, a unique email, the generated hash, and `is_active=1`.
Then create a `customers` profile linked to the customer test user's ID via
`customers.user_id`; use a separate disposable user for role-assignment and
role-revocation tests. Check whether each email already exists before adding
it to avoid duplicate inserts. Do not use any existing seeded account for
mutating role tests.

Enter the four role-account passwords and the disposable role-test password
only into a private Postman environment (password values are blank in the
committed collection). The customer test account must have a linked profile
for ownership-scoped tests. Never use a seeded user as the disposable
role-test account.

### API contract and Postman

See [API Design](docs/API_DESIGN.md) for routes, authorization, payloads and
errors. The importable Postman v2.1 collection is
[Dammaanad.postman_collection.json](postman/Dammaanad.postman_collection.json).
Import it into Postman, set the four role-account passwords and separate
role-test password in a private environment, and retain the collection's
local `baseUrl`. Postman stores the HttpOnly session cookie in its cookie jar;
login tests extract the CSRF token
into a collection variable for mutation requests. The collection contains no
live token or real credential.

Run the request folders in order, with
`WarrantyRevocationController` last so the warranty remains available to
claim/replacement tests. Run it only against an isolated test database,
never `dammaanad_db`. Mutation tests create dedicated customer,
product, item, warranty, claim, repair, and replacement records; these
records are retained because the API intentionally provides no hard-delete
endpoint. `testUserId` is looked up from `testUserEmail` on each run, and the
role requests stop if that account is missing or is an administrator.

The Lab 06 collection has 109 requests and 113 `pm.test()` checks, with at
least one on every request. `tests/postman_replay.php` runs it automatically
against a disposable `test` database (112 passed, 1 skipped in a browser,
0 failed on 2026-12-23). Re-import steps are in
[API Tests](docs/API_TESTS.md#postman-import-and-safe-execution).

## Lab 06 Phase 3 — web frontend workflows

The web client at `http://localhost/lab3/web/` now covers every workflow for
the four roles: customer and product records with unit lookup, a guided
warranty registration wizard, warranty cards with local QR generation,
scanning and reissue, the full claim → repair/replacement → transfer
lifecycle, administrator user management, profile and password security,
and reports with CSV export. English/Somali and light/dark themes are
supported at widths from 360px to 1920px.

Start: run Apache and MariaDB in XAMPP, open `http://localhost/lab3/web/`,
and sign in with an account created by an administrator. Details, the role
matrix, automated test results (653 browser end-to-end checks, 105 frontend
unit tests) and known limitations are in [web/README.md](web/README.md) and
[API Tests](docs/API_TESTS.md).

## Lab 06 Phase 4 — UI/UX refinement and server-side account rules

- **Product catalog:** names and images show correctly. Before, they appeared
  as "[object HTMLSpanElement]".
- **Navigation:**
  - WORKSPACE links to the dashboard;
  - collapsible sidebar;
  - account menu;
  - accessible phone drawer and bottom bar.
- **Dashboards, charts, tables, claims and QR scanner:** refined. Real data
  only.
- **Server-side rules:**
  - temporary passwords must be changed before anything else
    (`403 PASSWORD_CHANGE_REQUIRED`);
  - the customer role and the customer record link are checked together.
- **Details:**
  - [web/README.md](web/README.md) ("Phase 4 changes");
  - [docs/API_DESIGN.md](docs/API_DESIGN.md) ("Phase 4 contract changes");
  - [docs/ROLE_PERMISSIONS.md](docs/ROLE_PERMISSIONS.md);
  - [docs/API_TESTS.md](docs/API_TESTS.md) ("Phase 4 verification").
- **Testing:** all tests run only against the disposable `test` database.

## Lab 06 Phase 5A — design audit and UI refinement

- **Compared with Stitch:** screen-by-screen review against the Stitch
  references.
- **Charts:** fixed text size on wide screens.
- **Phone tables:** labelled rows.
- **Registration wizard:** a live summary.
- **Repairs and replacements:**
  - totals by status;
  - progress lines;
  - "Next step" boxes;
  - side-by-side units.
- **Reports:** quick periods.
- **Printing:** clean A4 print, correct English plurals.
- **Details:** [web/README.md](web/README.md) ("Phase 5A changes") and
  [docs/API_TESTS.md](docs/API_TESTS.md) ("Phase 5A verification").

## Lab 06 Phase 5B — business rules, data integrity and final QA

- **Business rule:** a replacement cannot be finalized while a repair on the
  same claim is open.
  - The API returns 409 `OPEN_REPAIR_EXISTS` and names the repair.
  - Staff see the blocked state, with a link to the repair.
  - Repairs are never closed automatically.
- **One clock:** every stored time is now UTC, and the web app shows it in
  local time. Before this, creation times followed the server's local zone, so
  on a UTC+3 machine a record's own events appeared 3 hours before it was
  created.
- **Data integrity:**
  - [database/integrity_audit.sql](database/integrity_audit.sql) is a
    read-only audit with 25 checks.
  - The shipped seed has 27 findings, explained in
    [docs/DATA_INTEGRITY.md](docs/DATA_INTEGRITY.md).
  - The disposable test copy is corrected; `seed.sql` is unchanged and awaits
    the owner's decision.
- **Printing:** true A4 (210 × 297 mm), verified from the PDF files in Edge and
  Firefox. The warranty card fits one page; reports print every matching row,
  with headings on each page.
- **Accessibility:**
  - a skip link;
  - server validation errors are tied to their fields;
  - dialogs return focus to the control that opened them;
  - AA contrast for the badges that fell short;
  - 24 px touch targets.
- **Firefox:** every suite now also runs in Firefox 162 (Microsoft Store
  install) over WebDriver BiDi.
- **Details:** [web/README.md](web/README.md) ("Phase 5B changes") and
  [docs/API_TESTS.md](docs/API_TESTS.md) ("Phase 5B verification").

## Lab 06 Phase 5C — account recovery, email, notifications and data integrity

What changed:

- **Forgot password.** A "Forgot password?" link sits under the password field
  on the sign-in page. The reset email carries a single-use link that expires
  after 30 minutes.
  - The answer is the same whether or not the address has an account.
  - Requests are rate-limited per account and per IP address.
  - The link is built from `APP_PUBLIC_URL`, never from the request's Host
    header. The token travels in the URL fragment and the page removes it at
    once. Only its SHA-256 hash is stored.
  - After a reset, every session of the account ends, a temporary-password flag
    is cleared, and a security notice and email are sent. The person is not
    signed in automatically.
- **Email.**
  - Local development writes each message to a private capture folder outside
    the project (`MAIL_TRANSPORT=capture`).
  - Real delivery uses SMTP through PHPMailer with verified TLS
    (`MAIL_TRANSPORT=smtp`).
  - Production refuses to start recovery without SMTP over TLS and an https
    `APP_PUBLIC_URL`; it never falls back to capture.
  - There are 8 templates, each in English and Somali and in HTML and plain
    text.
- **Notifications.**
  - A bell in the header shows an unread badge, a dropdown of the newest six
    notices and full keyboard support.
  - A notification centre (`?page=module&module=notifications`) has All/Unread
    filters, paging, mark read and mark all read.
  - Read state is stored in the database.
  - Each role receives only notices its existing permissions already allow
    (see [docs/ROLE_PERMISSIONS.md](docs/ROLE_PERMISSIONS.md)).
- **Preferences.** Each user chooses in-app and email notices per category
  under **Settings**, plus an email language. Security alerts are mandatory and
  shown locked.
- **Expiry reminders.** Customers are reminded 30, 7 and 1 day before a
  warranty ends, and on its last day, using the business date in
  `BUSINESS_TIMEZONE`. Each reminder is sent once. Reminders are created by a
  command-line job, not by page visits.
- **Data integrity.**
  - **Business time zone:** `Africa/Mogadishu` by default; stored times are
    still UTC.
  - **Replacement coverage:** the remaining coverage is recorded when a
    manager approves a replacement, and the new unit receives that coverage
    from its issue day. A delay before issue no longer costs coverage, and an
    already-expired warranty is never created.
  - **IMEI:** 15 digits with a valid Luhn check digit, checked by both the API
    and the forms. Existing records are not changed.
  - **Seed:** the seed now contains its reviewed corrections.
  - **Read-only audit:** grew from 25 to 28 checks.
  - Details: [docs/DATA_INTEGRITY.md](docs/DATA_INTEGRITY.md).
- **Migrations** 004–006 are additive and listed in
  [database/migrations/README.md](database/migrations/README.md).

### Email configuration

Set these as environment variables of the Apache process (or of the scheduled
task), never in source control. A Gmail or other personal mailbox password is
not needed for development: the capture transport sends nothing.

| Variable | Default / purpose |
|---|---|
| `APP_PUBLIC_URL` | `http://localhost/lab3`. Trusted base of links in emails; must be `https://…` in production |
| `BUSINESS_TIMEZONE` | `Africa/Mogadishu`. Business dates (today, reminders, coverage); an invalid zone stops the API with 500 `CONFIGURATION_ERROR` |
| `MAIL_TRANSPORT` | `capture` outside production, required `smtp` in production; `disabled` turns email off (development only) |
| `MAIL_CAPTURE_DIR` | `%TEMP%\dammaanad-mail`. Must be outside the project and the web root; refused otherwise |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `no-reply@dammaanad.example`, `Dammaanad` |
| `SMTP_HOST`, `SMTP_PORT` | none, `587` |
| `SMTP_ENCRYPTION` | `starttls` (or `smtps`; `none` only outside production) |
| `SMTP_USERNAME`, `SMTP_PASSWORD` | Provider credentials (never logged or stored in the outbox) |
| `SMTP_CA_FILE` | Optional CA bundle; the certificate and host name are always verified |
| `SMTP_TIMEOUT`, `MAIL_MAX_ATTEMPTS` | `15` seconds, `5` attempts with growing back-off |
| `PASSWORD_RESET_TTL_MINUTES` | `30` (5–120) |
| `RECOVERY_MAX_PER_ACCOUNT`, `RECOVERY_MAX_PER_IP`, `RECOVERY_WINDOW_MINUTES` | `3`, `10`, `60` |
| `RESET_MAX_IP_FAILURES` | `20` invalid reset attempts per IP within `LOGIN_THROTTLE_WINDOW_MINUTES` (15) |
| `REMINDER_OFFSETS` | `30,7,1,0` days before expiry |
| `NOTIFICATION_POLL_SECONDS` | `60` (15–3600). How often an open page refreshes the bell's unread count; `0` refreshes only on page load, when the tab becomes visible and when the bell is opened (used by the headless browser tests) |
| `NOTIFICATION_RETENTION_DAYS`, `OUTBOX_RETENTION_DAYS`, `PASSWORD_RESET_RETENTION_DAYS` | `180`, `90`, `30` |

SMTP needs the PHPMailer dependency: run `composer install` in the project
folder (it creates the git-ignored `vendor/`). Capture mode does not need it.
Each captured message is an `.eml` file, which Outlook or Thunderbird opens,
plus an `.html` preview. Because the folder can contain reset links, never
place it inside the web root.

To preview every template without sending anything:
`C:\xampp\php\php.exe cli\mail_preview.php C:\Temp\dammaanad-previews`. This
writes 16 files with synthetic values and a dummy link.

### Reminders and email processing

`cli/notifications.php` creates the expiry reminders and delivers queued
emails. It runs only from the command line: `cli/.htaccess` denies web access,
and the scripts answer 404 to any web request.

```text
C:\xampp\php\php.exe cli\notifications.php status
C:\xampp\php\php.exe cli\notifications.php reminders --dry-run
C:\xampp\php\php.exe cli\notifications.php run            (reminders, then outbox)
C:\xampp\php\php.exe cli\notifications.php reminders --test-date=2027-01-23 --dry-run
C:\xampp\php\php.exe cli\maintenance.php --dry-run        (retention clean-up)
```

- `--dry-run` writes and sends nothing.
- `--test-date` is refused unless `APP_ENV` is `local` or `test`.
- Exit codes: 0 success, 1 error, 2 usage, 3 another run in progress.
- The commands use the same `DB_*` variables as the API, so set them for the
  database you mean. The default is `dammaanad_db`, which first needs
  migrations 004–006.

Scheduling is a manual step. Nothing registers a task automatically. An
example for Windows Task Scheduler, to review before running in an
administrator prompt:

```text
schtasks /Create /TN "Dammaanad notifications" /SC MINUTE /MO 15 ^
  /TR "\"C:\xampp\php\php.exe\" \"C:\xampp\htdocs\lab3\cli\notifications.php\" run" /RU SYSTEM
schtasks /Create /TN "Dammaanad maintenance" /SC DAILY /ST 03:30 ^
  /TR "\"C:\xampp\php\php.exe\" \"C:\xampp\htdocs\lab3\cli\maintenance.php\"" /RU SYSTEM
```

The task needs the same environment variables as Apache: set them
system-wide, or wrap the command in a `.cmd` file kept outside the web root.
Running `run` several times a day is safe, because each reminder and each email
is recorded once.

### Upgrading an existing database

1. Back up the database.
2. Run migrations 004, 005 and 006 in order
   ([database/migrations/README.md](database/migrations/README.md)).
3. Run `composer install` if SMTP will be used.
4. Set the email variables and restart Apache.
5. Run `cli\notifications.php status` to confirm the configuration.
6. Schedule the commands.

Rollback: restore the backup, or use the commented rollback section of each
migration. Without a migration, only its feature answers 503
`MIGRATION_REQUIRED`; sign-in and the warranty workflows keep working.

### Production requirements (not configured in this phase)

- HTTPS with an `https://` `APP_PUBLIC_URL`.
- An SMTP provider account with SPF, DKIM and DMARC set up for the sender
  domain.
- `APP_ENV=production`.
- A scheduled task for the notification and maintenance commands.
- A monitored administrator mailbox for `system.email_failed` alerts.

None of these was set up, and no external email was sent during this phase.

Details: [web/README.md](web/README.md) ("Phase 5C changes"),
[docs/API_DESIGN.md](docs/API_DESIGN.md), [docs/API_TESTS.md](docs/API_TESTS.md)
("Phase 5C verification").

## Lab 06 Phase 5D — HTTPS readiness, QR verification, CSV export and final refinement

What changed:

- **HTTPS readiness.** These are prepared and tested locally; HTTPS itself
  was not deployed.
  - QR links and reset links come only from `APP_PUBLIC_URL`.
  - The session cookie is `Secure` on https (`SESSION_COOKIE_SECURE=auto`,
    or `always`), and always `HttpOnly` and `SameSite=Strict`.
  - `X-Forwarded-Proto` and `X-Forwarded-For` are believed only from
    `TRUSTED_PROXIES`. Before, `X-Forwarded-Proto` was trusted from anyone.
  - Production refuses to run with an http public address, http CORS origins
    or invalid settings (500 `CONFIGURATION_ERROR`).
  - Security headers on the API and the web pages; optional HSTS
    (`HSTS_MAX_AGE`).
  - `php cli/check_config.php [--db]` checks a configuration and prints no
    secrets.
  - The Windows/XAMPP guide for testing on a phone (certificates, Apache
    virtual host, Android and iPhone trust, camera permissions, rollback) is
    [docs/HTTPS_SETUP.md](docs/HTTPS_SETUP.md), with an example virtual host
    in [deploy/apache/](deploy/apache/dammaanad-ssl.conf.example). Nothing in
    it was executed.
- **QR verification.**
  - Results explain what each status means. An expired code shows the end
    date; a transferred code says the coverage moved to the replacement
    product, with no empty date row.
  - An unknown code mentions that a newer code may have replaced it.
  - The camera card explains the permission and privacy before the browser
    asks, shows a "preparing the scanner" step, waits 30 s for an answer, and
    on an http page offers the https address when one is configured (no
    automatic redirect).
  - A public verification link removes the code from the address bar once
    read.
  - Physical phones were **not** tested: see
    [docs/QR_PHYSICAL_TESTING.md](docs/QR_PHYSICAL_TESTING.md).
- **CSV export.** "Download all matching rows" now streams every matching row
  from the server (`GET /reports/warranties/export`). The 5,000-row limit is
  gone.
  - The download has progress, a Cancel button, a meaningful file name,
    Somali headings, formula-injection protection and a UTF-8 byte-order
    mark.
  - Memory stays flat. Measured from 0 to 50,000 synthetic rows:
    [docs/CSV_EXPORT.md](docs/CSV_EXPORT.md).
- **Somali.** Six confirmed corrections were applied across the screens and
  emails. Phrases still needing a native speaker's review are listed in
  [docs/SOMALI_REVIEW.md](docs/SOMALI_REVIEW.md).
- **Notifications.**
  - The centre groups notices by day (Today, Yesterday, Earlier this week,
    Older) and shows the time with the relative age.
  - Older notices show the local date, which fixes a UTC off-by-one.
  - A replacement decision now goes to the staff member who requested it, not
    to every staff member. If that person is no longer active staff, it goes
    to all staff. See [docs/ROLE_PERMISSIONS.md](docs/ROLE_PERMISSIONS.md).
- **Emails.** All 8 templates (English and Somali, HTML and text) have:
  - a hidden preheader;
  - Outlook-safe width and button;
  - a mobile layout;
  - aligned header text;
  - a support line.
- **Password recovery.** The reset success screen has one "Go to sign in"
  button; the duplicate "Back to sign in" link is hidden.
- **Fixes found during the review:**
  - The report and CSV were missing purchase date and category.
  - Claim-related report pages could repeat or skip rows.
  - The export grew quadratically (about 25 s at 50,000 rows; about 1.4 s now).
  - The charts' screen-reader tables made the reports page scroll sideways.
  - The QR result title was misaligned.
  - The web app could not recognise the server's "incomplete export" marker.
  - Audit-log IP addresses ignored trusted proxies.

New documents:

- [docs/HTTPS_SETUP.md](docs/HTTPS_SETUP.md)
- [docs/QR_PHYSICAL_TESTING.md](docs/QR_PHYSICAL_TESTING.md)
- [docs/CSV_EXPORT.md](docs/CSV_EXPORT.md)
- [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md): prerequisites, configuration,
  email, scheduling, migrations, backup and rollback, deployment order
- [docs/MANUAL_VERIFICATION.md](docs/MANUAL_VERIFICATION.md)
- [docs/SOMALI_REVIEW.md](docs/SOMALI_REVIEW.md)

Phase 5D adds no database migration.

New configuration (all optional for local development):

| Variable | Default / purpose |
|---|---|
| `SESSION_COOKIE_SECURE` | `auto` (Secure on https, always in production) or `always` |
| `TRUSTED_PROXIES` | empty. Comma-separated proxy IPs allowed to set `X-Forwarded-Proto` / `X-Forwarded-For` |
| `HSTS_MAX_AGE` | `0` (off). Seconds; sent only on https pages |
| `CORS_ALLOWED_ORIGINS` | unchanged locally; now **empty by default in production** (the web app is same-origin) |

### Results (final run, 24 December 2026)

Every suite ran sequentially on the final code against the disposable `test`
database:

| Check | Result |
|---|---|
| `php -l` (59 PHP files outside `app/`, `stitch-reference/`, vendor) | 0 errors |
| `tests/run.php` | 115 passed, 0 failed |
| `tests/api_integration.php` (includes `tests/phase5d_integration.php`) | 477 passed, 0 failed (414 before Phase 5D) |
| `tests/postman_replay.php` | 133 requests, 137 tests: 136 passed, 1 skipped (HttpOnly cookie not readable in a browser), 0 failed |
| `tests/data_audit.php` | 11 passed, 0 failed |
| `tests/frontend.html` | 257 passed in Edge, 257 in Firefox (233 before) |
| `tests/print_check.php` | Edge 28 passed, Firefox 21 passed |
| `tests/keyboard_check.php` | 92 passed |
| `tests/e2e_replay.php` | 1145 passed, 0 failed, 0 integrity findings, in each of: Edge, Firefox, Edge reverse order, Firefox shuffled order (1114 before) |
| `tests/export_performance.php` | Every size from 0 to 50,000 rows complete and in order; 50,000 rows in about 1.4 s with 4 MB peak memory; interrupted download handled |

Details: [web/README.md](web/README.md) ("Phase 5D changes"),
[docs/API_TESTS.md](docs/API_TESTS.md) ("Phase 5D verification").

Not done in this phase:

- HTTPS deployment, certificate installation, firewall changes;
- physical phone tests and screen-reader tests;
- real email delivery;
- Chrome and Safari;
- a native-speaker Somali review.

The manual steps are in [docs/MANUAL_VERIFICATION.md](docs/MANUAL_VERIFICATION.md).

## Lab 06 Phase 6B — store catalog, inventory and product management

What changed (no sales, checkout or payment yet):

- **Database (migrations 007–009, additive):** categories, brands, catalog
  fields on products, variants with exact DECIMAL prices, product photos,
  serialized inventory units with primary and secondary IMEI (no identifier
  can be used twice, in either slot), eight unit statuses and a full status
  history. Existing products, units, warranties, claims, repairs and
  replacements are unchanged; older units stay "untracked". Every migration
  has a tested rollback. See
  [database/migrations/README.md](database/migrations/README.md).
- **API:** `/catalog-admin/*` (brands, products, variants, photos, publish,
  unpublish, archive, restore) and `/inventory/*` (summary, units, status
  changes, history). Stock is always counted from units. Products are
  archived, never deleted. Every change is audited. See
  [docs/API_DESIGN.md](docs/API_DESIGN.md) ("Phase 6B contract changes").
- **Roles:** managers and administrators manage the catalog; staff read it.
  Staff and managers receive units and change their status; administrators
  read inventory. Acquisition cost is entered by managers and visible to
  managers and administrators. Customers have no access. See
  [docs/ROLE_PERMISSIONS.md](docs/ROLE_PERMISSIONS.md).
- **Screens:** "Store catalog" and "Inventory", in English and Somali, light
  and dark, from 360 px to 1920 px. See [web/README.md](web/README.md)
  ("Phase 6B changes").
- **Photos:** JPEG, PNG or WebP up to 5 MB, checked by content and size, then
  re-encoded (large image and thumbnail, random file names). Originals and
  embedded data are not kept. Needs the PHP `gd` extension; without it,
  uploads answer 503 and everything else works.

Seed data (run only on a database you mean to change; the protected
databases are refused):

```text
php cli/catalog_seed.php plan                # dry run: the 47 store models
php cli/catalog_seed.php plan --apply        # drafts without specifications or prices
php cli/catalog_seed.php fixtures --apply    # small fictional set with demo prices and units
```

The plan holds only names, brands, categories and SKUs (35 smartphones, 12
laptops). Specifications, variants and verified prices come from
manufacturer sources in Phase 6C. Running the seed again creates nothing
twice.

New configuration (`api/config/config.php`, environment variables):
`PRODUCT_IMAGE_DIR`, `PRODUCT_IMAGE_URL`, `PRODUCT_IMAGE_MAX_BYTES`,
`PRODUCT_IMAGE_MAX_PIXELS`, `STAFF_DISCOUNT_LIMIT_PERCENT` (kept for the
sales phase). Hosting notes: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md),
section 7.

| Check (disposable `test` database, synthetic data) | Result |
|---|---|
| `php -l` | 68 files, 0 errors |
| `tests/run.php` | 183 passed, 0 failed (124 before) |
| `tests/api_integration.php` (includes Phase 6B and the migration upgrade and rollback test) | 731 passed, 0 failed (477 before) |
| `tests/frontend.html` | 291 passed in Edge, 291 in Firefox (265 before) |
| `tests/postman_replay.php` | 137 tests: 136 passed, 1 skipped (HttpOnly cookie not readable in a browser), 0 failed |
| `tests/keyboard_check.php` / `tests/print_check.php` | 92 passed / Edge 28, Firefox 21 passed |
| `tests/data_audit.php` | 11 passed |
| `tests/e2e_replay.php` | 2101 passed, 0 failed, 0 integrity findings, in Edge and in Firefox (1901 before; new group `phase6b`: 173) |

Details: [docs/API_TESTS.md](docs/API_TESTS.md) ("Phase 6B verification").

Not done in this phase: the full catalog content (verified specifications,
prices and photos), the public storefront, reservations, orders, returns and
payments, deployment to LXI, and a native-speaker Somali review.

### Phase 6B final corrections

- **Stock badges:** "Low stock" now uses only variants that have units,
  each against its own level. A separate badge, "Some variants unavailable"
  / "Noocyada qaar waa dhammaadeen", appears when units remain but some
  variants are sold out. New filter `stock=partial`.
- **Somali:** the catalog and inventory wording was revised ("qalab" for a
  unit, plus the agreed terms such as "Ku dabaq" and "Kaydku wuu yar
  yahay").
- **IMEI integrity:** optional migration 010 (`product_item_imeis` and three
  triggers) makes the database refuse an IMEI used in the other IMEI column
  of another unit. It needs the `TRIGGER` privilege; without it, the
  application check still applies. See
  [database/migrations/README.md](database/migrations/README.md).
- **Older units:** managers link units registered before stock tracking,
  one at a time, with a confirmation and a reason. A unit with warranty or
  replacement history is linked as sold or replaced, never as stock. Each
  link is audited. Administrators can view these units; staff and customers
  cannot see them.
- **Sessions:** an unknown session cookie now gets `401` without a cookie,
  so a late request can no longer sign out a newer session.
- **Tests and cleanup:** new correction, print and layout checks; test
  processes remove only the temp files and servers they created.

| Check (disposable `test` database, synthetic data) | Result |
|---|---|
| `php -l` | 69 files, 0 errors |
| `tests/run.php` | 183 passed, 0 failed |
| `tests/api_integration.php` (Phase 6B, final corrections, migrations 001–010 and the upgrade and rollback test) | 799 passed, 0 failed (731 before the corrections) |
| `tests/frontend.html` | 300 passed in Edge, 300 in Firefox (291 before) |
| `tests/postman_replay.php` | 137 tests: 136 passed, 1 skipped (HttpOnly cookie not readable in a browser), 0 failed |
| `tests/keyboard_check.php` | 92 passed |
| `tests/print_check.php` | Edge 42, Firefox 30 passed (28 and 21 before; new: product page and unit record) |
| `tests/data_audit.php` | 11 passed |
| `tests/e2e_replay.php` | 2343 passed, 0 failed, 0 integrity findings, 0 PHP warnings, in Edge and in Firefox (2101 before; group `phase6b`: 415, was 173) |

Details: [docs/API_TESTS.md](docs/API_TESTS.md) ("Phase 6B final corrections").

Finalization (25 December 2026): migration 010 can now be rerun safely after
an interruption or a restore without triggers. It stops before any change
when an IMEI is used in both columns, and its verification is exact in both
directions. API integration: 816 passed, 0 failed (17 new checks). See
`docs/API_TESTS.md` ("Phase 6B finalization").

## Lab 06 Phases 6C–6L — store, sales, returns and deployment preparation

The warranty system stays at the centre: a device gets its warranty only
when it is **paid and handed over**, and every earlier feature (claims,
repairs, replacements, QR verification, notifications) works as before.
Payments and refunds are **simulated** (no money moves, no payment details
are collected). Prices are demonstration prices in USD; there is no VAT.

What changed:

- **Shop (landing page):** the public shop at `/lab3/web/` with search,
  filters, sorting, product pages with variants and credited photos (30 of
  47 models; the others show a neutral drawing), wishlist, comparison and
  cart. Somali is the default for a new visitor; a saved language is kept.
  Light and dark, 360 px to 1920 px.
- **Customer accounts:** registration with email confirmation, a dashboard
  with orders, devices and warranties, claims and returns, and a one-time
  code to link a purchase made in the store.
- **Checkout and orders:** free store pickup or delivery to a neighbourhood
  zone (administrator-configured demonstration fees). The server
  recalculates every price. Units are reserved for 24 hours; a customer may
  hold at most 3 unpaid online orders.
- **Simulated payments:** EVC Plus, ZAAD and eDahab (success, failure,
  cancellation, pending) and Pay at the store. Refunds are recorded by
  managers; a paid order that is still open is refunded by cancelling it.
- **Point of sale:** staff sell in the store; a discount over 5% per device
  waits for a manager.
- **Hand-over:** starts each device's warranty and QR code.
- **Returns:** within 7 days of hand-over, decided by a manager, then
  inspected and refunded or exchanged. A faulty returned unit goes back on
  sale only by a manager.
- **Reports:** sales report and CSV (paid orders only, marked as
  demonstration data).
- **Database:** migrations 011–014 (additive, each with a tested rollback).
  See [database/migrations/README.md](database/migrations/README.md) and
  [docs/DATABASE_DESIGN.md](docs/DATABASE_DESIGN.md).
- **API:** storefront, account, orders, payments, point of sale, returns,
  store settings and sales report endpoints. See
  [docs/API_DESIGN.md](docs/API_DESIGN.md) and
  [docs/ROLE_PERMISSIONS.md](docs/ROLE_PERMISSIONS.md).

Commands (run only against a database you mean to change; the protected
databases are refused):

```text
php cli/create_admin.php --email=... --name=...   # first administrator
php cli/catalog_seed.php store                    # dry run: 47 models, prices, photos, demo zones
php cli/catalog_seed.php store --apply
php cli/orders.php expire                         # cancel orders whose reservation ended
```

Deployment package (prepared, **not deployed**):
`php -d extension=zip deploy/build_package.php <output.zip>` builds the
upload for the LXI hosting: a private folder, the public folder, a database
install script without `CREATE DATABASE` or `USE`, optional triggers and
checksums. See [deploy/DEPLOY-LXI.md](deploy/DEPLOY-LXI.md).

New guides: [User manual](docs/USER_MANUAL.md),
[Administrator guide](docs/ADMIN_GUIDE.md),
[Local installation](docs/INSTALL.md),
[Known limitations](docs/LIMITATIONS.md),
[Presentation script](docs/PRESENTATION_SCRIPT.md),
[Photo credits](docs/IMAGE_CREDITS.md),
[Somali wording review](docs/SOMALI_REVIEW.md).

| Check (disposable `test` database, synthetic data) | Result |
|---|---|
| `php -l` | 84 files, 0 errors |
| `tests/run.php` | 183 passed, 0 failed, 0 skipped (the email template check is now an exact list of 15 templates in both languages) |
| `tests/api_integration.php` (Phases 5C–6K, the deployment package, a fresh install from the package, migrations 001–014 with upgrade and rollback) | 1156 passed, 0 failed (816 at the end of Phase 6B) |
| `tests/frontend.html` | 300 passed in Edge, 300 in Firefox |
| `tests/postman_replay.php` | 163 requests, 170 tests: 169 passed, 1 skipped (HttpOnly cookie not readable in a browser), 0 failed (137 tests before; new folder "StoreAndOrders (Phase 6C-6H)") |
| `tests/keyboard_check.php` | 92 passed, 0 failed |
| `tests/print_check.php` | Edge 50, Firefox 36 passed, 0 failed (42 and 30 before; new: order summary of an in-store sale) |
| `tests/data_audit.php` | 11 passed, 0 failed |
| `tests/e2e_replay.php`, headless Edge | 2627 passed, 1 failed (`1920px chart fills its card`: the intermittent headless-Edge timing failure explained in [docs/API_TESTS.md](docs/API_TESTS.md)); 0 integrity findings; 0 PHP warnings (2343 before; new group `phase6c`: 205) |
| `tests/e2e_replay.php`, headless Firefox | 2628 passed, 0 failed; 0 integrity findings; 0 PHP warnings |

Details: [docs/API_TESTS.md](docs/API_TESTS.md) ("Phases 6C–6L verification").

Not done: deployment to the hosting; SMTP, cron and the `TRIGGER` privilege
on the hosting are unverified; no real email was sent; no Safari, iOS or
Android testing; the Somali wording still needs a native-speaker review; 17
models have no licensed photo. See [docs/LIMITATIONS.md](docs/LIMITATIONS.md).

## RC2 — final engineering audit and corrections (25 December 2026)

A review of Phases 6B–6L before release. Nothing was committed, pushed or
deployed, no real email was sent, and no real payment was processed.

Corrections (details and root causes:
[docs/API_TESTS.md](docs/API_TESTS.md), "RC2 verification"):

- **Dashboard chart:** it now sizes itself the moment it is shown, instead of waiting for a rendered frame. That wait was the cause of the intermittent headless-Edge failure. It passed 10 of 10 runs in Edge and 3 of 3 in Firefox.
- **Security:**
  - sign-in accepts JSON only (no login CSRF);
  - an address without an account is throttled like an existing one;
  - an administrator's change of an email needs a new confirmation;
  - the confirmation email no longer repeats the typed name;
  - one customer's online orders that are not handed over yet may hold at most 10 devices, paid or not (`MAX_OPEN_ONLINE_UNITS`).
- **Command-line tools:** every tool that changes data refuses `dammaanad_db` and `dammaanad_test` unless the name is given explicitly. The existing Windows notification task keeps working, because it sets `DB_NAME` itself.
- **Email:** authenticated SMTP with verified TLS only, and the sender must be the sign-in mailbox. Each message has a hard time limit (`MAIL_MESSAGE_TIME_LIMIT`), and each outbox run has a time budget. Retries keep the same Message-ID; delivery is at least once. The LXI values confirmed by the provider are in `deploy/settings.example.php`; only the password is missing.
- **One scheduled task:** `php cli/cron.php` runs order expiry, the daily reminders (from 07:00 Somalia time), the daily clean-up and the email queue within 40 seconds. A lock prevents overlap, and a state file catches up missed days. `--dry-run` shows the plan. See [deploy/DEPLOY-LXI.md](deploy/DEPLOY-LXI.md), step 8.
- **Returns:** the "closed" filter lists every finished return.
- **Wording:** the owner's "Dukaanka kasoo qaado — Free" / "Store pickup — Free" is used everywhere, and pickup costs nothing in the API too. The printed order summary now lists each device with its IMEI or serial number, the warranty reference and dates, and the return limit.
- **Photos:** 32 of 47 models (Galaxy S22 and MacBook Air M2 added after review; three candidates rejected). See [docs/IMAGE_CREDITS.md](docs/IMAGE_CREDITS.md).

```text
php cli/cron.php --dry-run          # what the scheduled task would do now; changes nothing
php cli/cron.php                    # one run (exit 0 ok, 1 step failed, 2 usage/config, 3 busy)
php cli/check_config.php --db       # configuration check, prints no passwords
```

| Check (disposable `test` database, synthetic data) | Result |
|---|---|
| `php -l` | 88 files, 0 errors |
| `tests/run.php` | 183 passed, 0 failed |
| `tests/api_integration.php` | 1199 passed, 0 failed (1156 before RC2) |
| `tests/frontend.html` | 313 passed in Edge, 313 in Firefox |
| `tests/postman_replay.php` | 169 passed, 1 skipped, 0 failed |
| `tests/keyboard_check.php` | 92 passed, 0 failed |
| `tests/print_check.php` | Edge 51, Firefox 37 passed, 0 failed |
| `tests/data_audit.php` | 11 passed, 0 failed |
| `tests/e2e_replay.php`, headless Edge | 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; data audit after the run: 0 findings) |
| `tests/e2e_replay.php`, headless Firefox | 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; data audit after the run: 0 findings) |
| Deployment package, isolated audit of the delivered RC2 archive | 31 passed, 0 failed |

Still not verified: anything on the LXI hosting (email sending, the
scheduled task, the `TRIGGER` privilege, visitor addresses behind a proxy).
Also not verified: Safari and real phones, and a native-speaker review of
the Somali. See [docs/LIMITATIONS.md](docs/LIMITATIONS.md) and
[docs/MANUAL_VERIFICATION.md](docs/MANUAL_VERIFICATION.md).

## RC3 — visual polish, MariaDB 10.11 and the update from RC2 (25 December 2026)

Final visual work, a database correction for the hosting's MariaDB 10.11, and
procedures for the hosting. Nothing was committed, pushed, merged or
deployed, no real email was sent, and no real payment was processed.

- **Logo:** a shield with a D and a check mark, drawn as SVG (`web/assets/icons.svg#brand-mark`). It is used in the shop, the sign-in page, the staff workspace, the browser tab (PNG icons rendered from the SVG) and the email header (text and colours only, no image).
- **Shop footer:** rebuilt in HTML, CSS and JavaScript from the owner-approved design:
  - the logo with the device picture (cut from the design picture, see [docs/IMAGE_CREDITS.md](docs/IMAGE_CREDITS.md));
  - shop, help and contact columns, where the contact details come from *Store settings*;
  - the current year and a link to warranty verification;
  - the academic disclosures, as before.
- **Animations:** transform and opacity only. They stop when the visitor's device asks for less motion, when they are off screen and when printing; a pause button in the footer stops them too and the choice is remembered. Everything is visible without JavaScript.
- **WhatsApp button:**
  - appears only when *Store settings* holds a valid WhatsApp number (8 to 15 digits, no leading 0). No number is written in the code;
  - opens `https://wa.me/<number>` with the owner's greeting in Somali or English, which the visitor can edit; nothing is sent automatically;
  - on a product page, the message adds the product's public name and link.
- **Somali labels:** *Hubi dammaanadda*, *Isdiiwaangeli*, *Laabtoobyada*, *Qiimo-dhimis*, *Nala soo xiriir* (see [docs/SOMALI_REVIEW.md](docs/SOMALI_REVIEW.md)).
- **MariaDB 10.11:** nine foreign keys on columns that a CHECK constraint or a generated column also uses now have `ON UPDATE RESTRICT`. MariaDB 10.11 refuses `ON UPDATE CASCADE` there (error 1901). New migration `015_foreign_key_update_restrict.sql` converts older databases. Tested on MariaDB 10.4.32 and on a separate MariaDB 10.11.14 server: [docs/DATABASE_DESIGN.md](docs/DATABASE_DESIGN.md#mariadb-1011-compatibility-rc3-migration-015).
- **Hosting:**
  - `deploy/set-permissions.sh` sets least-privilege file modes (dry run first; never 0777, never `chown`);
  - [deploy/DEPLOY-LXI.md](deploy/DEPLOY-LXI.md) runs commands that need the database as one-off scheduled tasks, because SSH cannot reach the database there;
  - [deploy/UPDATE-RC2-TO-RC3.md](deploy/UPDATE-RC2-TO-RC3.md) updates the live site with only the changed files and no SQL.
- **Caching:** CSS, JavaScript, JSON and SVG are sent with `Cache-Control: no-cache`, so browsers load new modules after an update.

| Check (disposable databases, synthetic data) | Result |
|---|---|
| `php -l` | 89 files, 0 errors |
| `tests/run.php` | 184 passed, 0 failed, 0 skipped |
| `tests/api_integration.php` (MariaDB 10.4.32) | 1220 passed, 0 failed |
| `tests/api_integration.php` on a separate MariaDB 10.11.14 server | 1206 passed, 0 failed; 1 section skipped by design: 10.11 refuses the RC2 keys, so the RC2 database that 015 converts cannot exist there (those checks run on 10.4) |
| `tests/frontend.html` | Edge 321 passed, 0 failed; Firefox 321 passed, 0 failed |
| `tests/postman_replay.php` | 163 requests, 170 tests: 169 passed, 1 skipped, 0 failed |
| `tests/keyboard_check.php` | 92 passed, 0 failed |
| `tests/print_check.php` | Edge 51 passed, 0 failed; Firefox 37 passed, 0 failed |
| `tests/data_audit.php` | 11 passed, 0 failed |
| `tests/e2e_replay.php`, headless Edge | 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data audit after the run: 0 findings) |
| `tests/e2e_replay.php`, headless Firefox | 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data audit after the run: 0 findings) |
| `tests/storefront_visual_check.php` (new), Edge / Firefox | Edge 94 passed, 0 failed; Firefox 91 passed, 0 failed, 1 skipped (media emulation, Edge only) |
| RC2 to RC3 update, tested on a copy of the RC2 hosting layout (MariaDB 10.11.14) | 24 passed, 0 failed |
| Deployment package audit (isolated hosting layout) | 35 passed, 0 failed |

Still not verified: anything on the LXI hosting, including the update itself;
PHP 8.4 (every local run used PHP 8.2.12); the permissions script's effect on
real file modes; and real email clients.
The site owner's reports about the live site were not checked by the
developers. See [docs/LIMITATIONS.md](docs/LIMITATIONS.md).

## RC4 — product photos, account menu and light theme (28 December 2026)

Branch `feature/rc4-ui-product-fixes` from `main` (`47fd824`). Nothing was
committed, pushed, merged or deployed, no real email was sent, and no real
payment was processed.

- **Product photos:**
  - every catalogue photo was checked again against its product (brand, model, generation, variant) on a contact sheet of all 47 products; 31 of the 32 RC3 photos stay, byte for byte;
  - a photo review replaced the RC3 ThinkPad T14 photo, which shows the Gen 2 AMD model, with a photo of the Gen 2 (Intel) model that the shop sells (identified from its processor sticker and fingerprint reader against Lenovo's specifications; screen content blurred; the pictured unit has a Nordic keyboard, which the English and Somali alt texts state, and no specification was changed);
  - three licensed photos were added: Galaxy S23, MacBook Air 13-inch M4 and MacBook Pro 14-inch (2021) with M1 Pro. The first M1 Pro photo was withdrawn in the review because it does not show the chip; the photo used instead is a still from the owner's unboxing video, which names the M1 Pro. 35 of 47 models have a photo; for the other 12 no photo of exactly that model with suitable rights was found, and they keep the labelled drawing (never a similar model's photo). A blue Tecno Spark 20 picture was found but not used, because the shop does not sell that colour. Openverse kept refusing requests for five of the laptops, so they were searched only on Commons and Flickr. The MacBook Air M4's on-screen prices are blurred, and the review confirmed that none can be read. See [docs/IMAGE_AUDIT_RC4.md](docs/IMAGE_AUDIT_RC4.md) and [docs/IMAGE_CREDITS.md](docs/IMAGE_CREDITS.md);
  - root causes fixed: the product page cut off portrait photos (23 of 35, since RC3) at the bottom of its square frame; the workspace screens always drew the type drawing; the warranty, claim, repair, replacement, product, unit, dashboard and order-list APIs returned no photo; the order, device and point-of-sale screens showed no picture; some styles cropped photos (`object-fit: cover`); checkout listed no pictures;
  - photos now appear in the shop, product page, comparison, cart, checkout, my orders, my devices, my warranties, claims, repairs, replacements, dashboards, point of sale and the staff product and catalogue screens, always whole (`object-fit: contain`) in light and dark mode, with the drawing as the fallback;
  - `cli/catalog_images.php` (`status`, `add`, `rollback`) adds the photos to an existing database and retires the withdrawn ones: only missing photos are added, only photos the project shipped itself are retired (by their exact stored names; never a store photo), nothing else changes, and a journal allows an exact rollback.
- **Account menu:** initials, full name and role, then *My profile*, *Settings* and *Sign out* for every role; *Change password* is no longer in the menu.
- **Settings:** *Appearance* (Light, Dark), *Language* (English, Somali), *Security* > *Change password* (current, new, confirm, *Update password*), account and notifications. *My profile* keeps the personal details. Password rules, sessions, roles and the mandatory change after a reset are unchanged.
- **Theme:** light for every first visit and new account, whatever the device's setting; dark applies at once from the header toggle or Settings, is applied before the first paint (no flash) and survives refreshes and signing out and in. Light is listed before Dark everywhere.
- **Hosting update:** [deploy/UPDATE-RC3-TO-RC4.md](deploy/UPDATE-RC3-TO-RC4.md) (changed files only, no SQL, photo step as a one-off scheduled task, rollback).

| Check (disposable databases, synthetic data, MariaDB 10.11.14 test server) | Result |
|---|---|
| `php -l` | 92 files, 0 errors |
| `tests/run.php` | 184 passed, 0 failed, 0 skipped |
| `tests/api_integration.php` | 1206 passed, 0 failed; 1 section skipped by design, as in RC3 (10.11 cannot hold the RC2 keys that 015 converts) |
| `tests/frontend.html` | Edge 337 passed, 0 failed; Firefox 337 passed, 0 failed |
| `tests/postman_replay.php` | 163 requests, 170 tests: 169 passed, 1 skipped, 0 failed |
| `tests/keyboard_check.php` | 92 passed, 0 failed |
| `tests/print_check.php` | Edge 51 passed, 0 failed; Firefox 37 passed, 0 failed |
| `tests/data_audit.php` | 11 passed, 0 failed |
| `tests/e2e_replay.php`, headless Edge | 2685 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; data audit after the run: 0 findings) |
| `tests/e2e_replay.php`, headless Firefox | 2685 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; data audit after the run: 0 findings). In the first full run of the first RC4 build, one group timed out with no result; it then passed alone and in every later full run, cause unknown ([docs/API_TESTS.md](docs/API_TESTS.md#rc4-verification-product-photos-account-menu-and-light-theme-28-december-2026)) |
| `tests/storefront_visual_check.php` | Edge 94 passed, 0 failed; Firefox 91 passed, 0 failed, 1 skipped (media emulation, Edge only) |
| `tests/rc4_ui_check.php` (new): photos on every screen (right product, whole, not cut off by their frame), theme, account menu, Settings › Security, mandatory change | Edge 99 passed, 0 failed; Firefox 99 passed, 0 failed |
| `tests/rc4_catalog_images.php` (new): photo update, retirement of withdrawn photos and exact rollback | 28 passed, 0 failed |
| Deployment package audit (isolated hosting layout) | 37 passed, 0 failed (the RC3 checks with 35 photos, plus the photo tool run from the package) |
| RC3 to RC4 update, tested on a copy of the RC3 hosting layout | 32 passed, 0 failed (no SQL; the photo step: 4 photos added, the RC3 T14 photo retired; permissions dry run; rollback of the photos, then the files) |
| Before and after screenshots, 15 views, Edge and Firefox | before: Edge 25 passed, Firefox 25 passed (23 pictures each); after: Edge 26 passed, 0 failed, Firefox 26 passed, 0 failed (24 pictures each) |
| Photo review screenshots: the reviewed products on every screen, light and dark, Edge and Firefox | before and after: 38 passed, 0 failed in each of the four runs (35 pictures each) |

Still not verified: anything on the LXI hosting, including the update itself;
PHP 8.4 (every local run used PHP 8.2.12); MariaDB 10.4 for this release
(the runs used the separate MariaDB 10.11.14 server, the hosting's version);
real phones, Safari and screen readers. See
[docs/LIMITATIONS.md](docs/LIMITATIONS.md).

## Lab 05 testing report — human-reported, 2026-12-22

- All **56 Postman requests** reportedly returned their expected HTTP status
  codes after the replacement fix. The per-request expected/reported code
  table and test case IDs are in [API Tests](docs/API_TESTS.md). This is
  status-code reporting only; no Postman assertion export was provided, so
  this README does not claim that every automated assertion passed.
- API health and database connectivity were reported as passing.
- PHP syntax validation reportedly passed for all 18 PHP files **before**
  the final ReplacementController revision. Syntax validation after that
  revision remains pending.
- Replacement creation initially returned 409, followed by three dependent
  404 responses. A pending replacement record was found in the database.
  After the controller revision, approval and finalization were reported
  successful, the database status was confirmed as `finalized`, and a fresh
  replacement request returned 201.

These are human-provided results, not independently verified in this
documentation update. Schema/foreign-key validation, preservation of all
existing records, full response-body assertions, and remaining production
and client verification are still outstanding. See
[API Tests](docs/API_TESTS.md) for details and limitations.
