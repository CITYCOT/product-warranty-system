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
| `APP_TIMEZONE` | `UTC` |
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
