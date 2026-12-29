# Dammaanad API — Setup and Test Procedures (Lab 05, updated for Lab 06 Phase 3)

## Lab 06 Phase 3 — results on 2026-12-23

All runs use the disposable `test` database. The scripts refuse
`dammaanad_db` and `dammaanad_test`.

| Suite | Kind | Result |
|---|---|---|
| `C:\xampp\php\php.exe tests\e2e_replay.php` | Automated browser end-to-end (headless Edge driving the real UI against the PHP built-in server) | 653 passed, 0 failed, 0 PHP warnings: public 14, roles 221, staff 59, manager 33, administrator 37, customer 43, responsive 246 |
| `tests/frontend.html` (headless Edge) | Automated frontend unit | 105 passed, 0 failed |
| `C:\xampp\php\php.exe tests\api_integration.php` | Automated API | 197 passed, 0 failed (adds 4 checks for the claim `customerId` and `q` filters) |
| `C:\xampp\php\php.exe tests\run.php` | Automated business rules | 88 passed, 0 failed |
| `C:\xampp\php\php.exe tests\postman_replay.php` | Automated Postman replay | 109 requests, 113 tests: 112 passed, 1 skipped, 0 failed, 0 script errors |
| `php -l` | Syntax | 36 files, 0 errors |
| Postman Desktop, 109 requests | Manual, human-reported before Phase 3 | 113 passed, 0 failed, 0 skipped, 0 errors |

`tests/e2e_replay.php [group,...]` recreates `test` from
`database/database.sql` and `database/seed.sql`, creates five accounts with
random passwords that are never printed, and drops its tables on exit. The
only API change in Phase 3 is additive: claim list and detail display fields
and the `q`/`customerId` list filters (see `API_DESIGN.md`).

Not covered by automation: a physical phone camera, paper printing and PDF
output, screen readers. These remain manual checks.


## Lab 06 Phase 2 — automated tests and Postman changes

### Test suites

All database tests use a disposable database named `test` (or `*_test`). Every
script refuses any other name. `dammaanad_db` is never opened, and each run
drops only the Dammaanad tables it created in `test`.

| Command (run from the project root) | What it covers | Result on 2026-12-23 |
|---|---|---|
| `C:\xampp\php\php.exe tests\run.php` | Business rules: claim transition matrix, transfer coverage dates, password policy, session fingerprints, QR token and URL, LIKE escaping, plus temporary-table database rules | 88 passed, 0 failed |
| `C:\xampp\php\php.exe tests\api_integration.php` | 193 HTTP checks through the PHP built-in server: Lab 05 schema fallback, migrations 001–003 applied twice, authentication, roleless refusal, user directory, sessions ended by role/password/activation changes, profile and password, permission matrix, ownership, product items, duplicate warranty, QR reissue and old-token invalidation, claim transitions, repairs, replacement eligibility and transfer, reports, dashboards, throttling, fresh `database.sql` equal to the migrated schema, `seed.sql` load | 193 passed, 0 failed |
| `C:\xampp\php\php.exe tests\postman_replay.php` | Runs the whole Postman collection (109 requests) in headless Microsoft Edge against the PHP built-in server and `test`, with the collection's own test scripts. Counts one test per `pm.test()`, like the Postman Runner | 109 requests, 113 tests: 112 passed, 1 skipped, 0 failed, 0 script errors, 0 requests without tests |
| Headless Edge: `msedge --headless=new --dump-dom http://localhost/lab3/tests/frontend.html` | Frontend helpers, translations (including the Phase 2 error codes and `transferred` status), module loading | 81 passed, 0 failed |
| `php -l` on every PHP file | Syntax | 35 files, 0 errors |

The skipped test is "session cookie is HttpOnly" in request 2: browsers never
let scripts read `Set-Cookie`. Postman Desktop can read it, so there it runs
as a normal test. `tests/api_integration.php` checks the same flags (HttpOnly,
SameSite=Strict) from the raw response headers. Newman was not used because
Node.js is not installed. Postman itself was not run against `dammaanad_db`
for this report.

**Correction (2026-12-23).** Earlier versions of this table and of
`web/README.md` reported "210 assertions passed, 1 skipped" for the replay.
That number was not an assertion count. The old runner wrapped every request
script in an extra test of its own and counted it as well as the real
`pm.test()` blocks inside it: 101 real tests + 108 test-script wrappers + 2
pre-request wrappers = 211, minus 1 skipped = 210. The runner now counts only
`pm.test()` calls. It reports a script that throws outside any test as a
script error, and lists requests with no tests. A run fails if either is
non-zero. The assertion count (`pm.expect()` and
`pm.response.to.have.status()` calls in the file) is a separate figure: 415
in the current collection.

### Human-reported Postman Desktop run (before the QA pass)

On 2026-12-23 the user ran the previous 108-request version of the
collection in Postman Desktop against an isolated `dammaanad_test` database
and reported: 108 requests selected, 101 tests passed, 0 failed, 0 skipped,
0 errors. Eight sign-in requests showed 0 passed / 0 failed in the Grid view
because their checks were not inside a `pm.test()`. That is a human-reported
result and was not repeated by the assistant. The corrected collection
described below has not yet been run in Postman Desktop.

Optional environment variables: `TEST_DB_NAME`, `TEST_DB_USER`,
`TEST_DB_PASS`, `TEST_DB_HOST`, `TEST_DB_PORT`, `MYSQL_CLI`, `TEST_API_PORT`,
`EDGE_PATH`.

### Postman QA pass (2026-12-23): 109 requests, 113 tests

Every request now registers at least one `pm.test()`. The 108 existing
requests keep their method, URL, body and pre-request script; only their test
scripts changed. One request was added.

| Area | Change |
|---|---|
| Sign-in requests (8 that had no tests, plus "Login - local administrator", "Login - administrator" and "Customer login") | The whole check runs inside `pm.test()`: status 200, expected role, positive user ID, email equal to the account variable, CSRF token a string of at least 32 characters, no password hash. The token is saved only after these pass |
| Role denials (#27, #34, #72, #76, #86, #98, #99, #100) | 403 **and** `error.code` `FORBIDDEN`. A missing or stale CSRF token returns 403 `CSRF_TOKEN_REQUIRED`, so a status-only check could pass for the wrong reason |
| 422 responses | `VALIDATION_FAILED` and the field in `error.details` (with the detail code where the API sets one). Covers #16, #25, #30, #31, #40, #43, #44, #49, #64 |
| 409 / 404 responses | Error code: `DUPLICATE_IDENTIFIER` (#45), `APPROVAL_REQUIRED` (#73), `QR_NOT_FOUND` (#54) |
| 401 responses | `UNAUTHENTICATED` (#6, and the new request, and "No session after rejected roleless sign-in") |
| Creates | ID is a positive integer before it is saved, plus the submitted values (customer, product, both items, warranty, claim status `submitted`, repair status `in_progress`, replacement) |
| Updates | The changed field comes back changed (customer phone, product description, assigned role ID, profile and account names) |
| Detail and list requests | The returned ID equals the saved variable. Search and list results include the record created by the run (lists are newest first) |
| Reports | Active, expired and transferred reports contain only rows with that status. The active report includes the replacement warranty. The transferred report includes the original warranty. The claim-related report has a `claimId` on every row and links the dedicated claim to the dedicated warranty |
| Logout | 204 with an empty body. New request **"Manager session ended after logout"** (`GET /me` → 401 `UNAUTHENTICATED`) between "Logout - manager" and "Reject sign-in for roleless account" |
| Role-test lookup | `testUserId` is reset to 0 first, then set only if exactly one non-administrator account matches `testUserEmail`. "List roles" saves `testRoleName` (new variable) and checks that it is not `administrator` |
| Variables | Account emails read with `pm.variables.get()`, so values set in a Postman environment are compared correctly |

The account email variables now match `database/demo_data_cleanup.sql`:

| Variable | Value |
|---|---|
| `adminEmail` | `administrator@example.com` |
| `managerEmail` | `manager@example.com` |
| `staffEmail` | `staff@example.com` |
| `customerEmail` | `api.customer.local@example.test` |
| `testUserEmail` | `api.role-test.local@example.test` (must have no role between runs) |

All five password variables and `csrfToken` are empty in the file.

### Postman collection, Phase 2 (108 requests, was 56)

Before running it against the local database, apply migrations 001–003 (see
DATABASE_DESIGN.md). Without migration 001, "Finalize approved replacement"
returns `503 MIGRATION_REQUIRED` and the transfer requests that follow fail.

Requests changed because the Phase 2 policy changed their expected result:

| Request | Lab 05 expectation | Phase 2 expectation |
|---|---|---|
| Current authenticated user | 200 | 200 and checks `fullName`, `customerId`, `passwordChangeRequired`, no password hash |
| Login – administrator | 200 | Also stores `adminUserId` and checks that `full_name` equals `fullName` |
| Customer login | 200 | Also checks `customerId` |
| Finalize approved replacement | Run as manager, 200 | Run as **staff** (new "Login – staff for finalization" before it), 200 with `transfer`; stores `testReplacementWarrantyId` |
| Reports (3 requests) | Ran in the manager session left by the replacement folder | New "Login – manager for reports" first |
| Dashboard statistics | 200 with sections | Also checks `role`, `pendingApprovals`, `charts` |
| Revoke dedicated warranty (API-054) | Revoke `testWarrantyId` → 200 | Renamed "Revoke replacement warranty"; revokes `testReplacementWarrantyId`. The original is now `transferred`, and a new request checks that revoking it gives `409 WARRANTY_TRANSFERRED` |
| Login – role-revoked user (API-055) | 200 with `role: null` | Renamed "Reject sign-in for roleless account": `403 ACCOUNT_ROLE_REQUIRED`. A new "Logout – manager" runs before it |
| Deny warranty access to role-revoked user (API-056) | 403 | Renamed "No session after rejected roleless sign-in": `401` |

New requests (52): user directory (find the role-test user, list, roleless
filter, view, self-deactivation 409, self reset 409, duplicate email 409,
customer account without record 422, unchanged-name update); customer
profile, unchanged-name profile update, role change refused, weak and wrong
password, customer dashboard, customer refused product items; product item
serial lookup, detail, in-stock list, invalid IMEI; duplicate warranty, status
filter, QR reissue, old and new QR checks; invalid claim transition; repair
list and detail with history; manager cannot finalize, replacement list and
detail, original warranty transferred, replacement warranty linked,
transferred QR status, claim detail with repair and replacement, claim on a
transferred warranty refused, staff refused reports, staff dashboard;
transferred report, summary report; an **AdministratorOversight** folder
(dashboard, read customers, cannot edit customers, cannot create products,
cannot decide replacements, read repairs, summary report).

`testUserId` is now looked up from `testUserEmail` by "Find role-test user in
the directory". The role requests only ever touch that account, and only when
it is not an administrator. New collection variables: `adminUserId`,
`customerFullName`, `testUserFullName`, `testPreviousQrToken`,
`testReplacementWarrantyId`, `testReplacementQrToken`. The five password
variables stay empty in the file.

The collection makes no lasting change to demonstration accounts. Its profile
and account updates write back each account's current name, and the password
tests are refused before anything changes. Each run still creates one test
customer, product, two items, a warranty, a claim, a repair, a replacement and
a replacement warranty, as in Lab 05.

### After running the demonstration cleanup

Section 1 of `database/demo_data_cleanup.sql` renames the administrator,
manager and staff test accounts. The collection's email variables already
use the new addresses (table above); passwords are unchanged. If you run the
collection against a database where the cleanup has **not** been committed,
set `adminEmail`, `managerEmail` and `staffEmail` in your Postman environment
to `api.admin.local@example.test`, `api.manager.local@example.test` and
`api.staff.local@example.test`.

## Lab 05 status (historical)

These procedures cover the local PHP 8.2 / XAMPP API. On 2026-12-22, the
user reported that all 56 requests in the Postman collection returned their
expected HTTP status codes after the replacement bug was fixed and retested.
The user also reported successful API health/database connectivity, PHP
syntax validation passing for all 18 PHP files **before** the final
ReplacementController revision, successful replacement approval and
finalization, a database status of `finalized`, and a fresh replacement
creation returning 201.

These are human-reported results, not independently verified here. The
individual response log/export and automated Postman assertion results were
not provided; this document records PASS for HTTP status validation only and
does not claim every assertion passed. PHP syntax validation of the revised
ReplacementController is still pending. No commands or SQL were executed for
this documentation update.

The API targets the existing `dammaanad_db` data set. Preserve its 11 tables
and 80 sample records. Do not run the schema or seed scripts against the
existing database as part of this lab.

## Backend architecture

`api/index.php` is the centralized `/api/v1` router. It maps routes to
controllers; helpers provide JSON output, validation, pagination, audit
events, and transaction handling. Middleware applies native PHP session
authentication, CSRF validation, role checks, and customer/warranty
ownership checks. Controllers use injected PDO with native prepared
statements to access the existing MariaDB schema.

Authentication uses an HttpOnly, SameSite=Strict PHP session cookie scoped
to `/lab3/api/v1`. Login rotates the session identifier and returns a CSRF
token; mutation requests require `X-CSRF-Token`. Sessions expire after an
idle timeout or an absolute lifetime. Logout destroys the server-side PHP
session and expires the cookie. Current role/active state is reloaded from
the database on protected requests.

Configuration reads environment variables (see the README). No real
credentials are stored in the repository. Public QR verification is the
only non-health, unauthenticated application operation and returns no
customer PII. Production deployment still requires HTTPS.

## Installation and routing

1. Start Apache and MariaDB from XAMPP. Do not import
   `database/database.sql` or `database/seed.sql`; existing data must remain
   unchanged.
2. Verify PHP 8.2 has `pdo_mysql`, JSON, and sessions enabled.
3. Configure Apache environment variables for DB access if XAMPP defaults
   differ. Never commit a database password.
4. Ensure `mod_rewrite` is enabled and `.htaccess` overrides are allowed.
5. Open `GET http://localhost/lab3/api/v1/health`. Expected: HTTP 200 and
   `{"data":{"api":"available","database":"available"}}` when MariaDB is
   reachable; HTTP 503 with `database: unavailable` when it is not.
6. If rewrites are unavailable, call
   `http://localhost/lab3/api/index.php?route=health`; use
   `?route=customers`, `?route=products`, etc. for other router paths.

API health/database connectivity are **HUMAN-REPORTED PASS**. Apache rewrite
and fallback routing remain **NOT INDEPENDENTLY VERIFIED**.

## Local test accounts (manual only)

Seed password placeholders intentionally cannot authenticate. Create four
new local-only users with distinct emails for administrator, manager, staff,
and customer roles, plus a separate disposable role-test user with **no
role**. Use these emails in a fresh isolated test database. A database that
went through `database/demo_data_cleanup.sql` already has them. Generate a
`PASSWORD_DEFAULT` hash locally using the
installed PHP 8.2 `password_hash()` function; enter the password privately
and never write it or its hash into source control or the collection. In
phpMyAdmin, insert new users using the existing role IDs and unique emails:

- `administrator@example.com`
- `manager@example.com`
- `staff@example.com`
- `api.customer.local@example.test`
- `api.role-test.local@example.test` (no role: `role_id` NULL; the
  collection assigns and then revokes a role, and expects sign-in to be
  refused with `ACCOUNT_ROLE_REQUIRED`)

Set `is_active=1`, use the generated hash in `password_hash`, and do not
modify seeded rows. Link the customer login to one new customer profile
through `customers.user_id`. For assignment/revocation tests, create another
disposable user and use only that user's ID; never mutate a seeded account or
the primary local administrator.

Set the passwords in a private Postman environment; the collection's
password variables are blank. The assistant did not initialize these
accounts; their setup for the reported login tests was not independently
verified.

Example additive inserts for phpMyAdmin are below. Replace each hash marker
with a locally generated `password_hash()` result and run each statement only
after confirming the email does not already exist. These examples create new
rows; they do not update or delete existing users.

```sql
INSERT INTO users (role_id, full_name, email, password_hash, is_active)
SELECT r.id, 'Administrator', 'administrator@example.com', '<LOCAL_HASH>', 1
FROM roles r WHERE r.name = 'administrator'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'administrator@example.com');

INSERT INTO users (role_id, full_name, email, password_hash, is_active)
SELECT r.id, 'Manager', 'manager@example.com', '<LOCAL_HASH>', 1
FROM roles r WHERE r.name = 'manager'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'manager@example.com');

INSERT INTO users (role_id, full_name, email, password_hash, is_active)
SELECT r.id, 'Staff', 'staff@example.com', '<LOCAL_HASH>', 1
FROM roles r WHERE r.name = 'staff'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'staff@example.com');

INSERT INTO users (role_id, full_name, email, password_hash, is_active)
SELECT r.id, 'Local API Customer', 'api.customer.local@example.test', '<LOCAL_HASH>', 1
FROM roles r WHERE r.name = 'customer'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'api.customer.local@example.test');

INSERT INTO users (role_id, full_name, email, password_hash, is_active)
SELECT NULL, 'Disposable API Role Test', 'api.role-test.local@example.test', '<LOCAL_HASH>', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'api.role-test.local@example.test');

INSERT INTO customers (user_id, full_name, email)
SELECT u.id, 'Local API Customer', 'api.customer.local@example.test'
FROM users u
WHERE u.email = 'api.customer.local@example.test'
  AND NOT EXISTS (SELECT 1 FROM customers c WHERE c.user_id = u.id);
```

"Find role-test user in the directory" looks up `testUserId` from
`testUserEmail` on every run; you do not set it by hand. Set
`testUserPassword` privately. `testRoleId` (default 3) must name an existing
non-administrator role; "List roles - administrator" fails otherwise. The
assignment/revocation requests change only that disposable user.

## API endpoint inventory

There are **51 HTTP method/route operations** in the local router (34 from
Lab 05, 17 added in Lab 06 Phase 2; see API_DESIGN.md for the full catalog):

| Controller / group | Operations |
|---|---|
| Health | `GET /health` |
| Auth | `POST /auth/session`, `DELETE /auth/session`, `GET /me` |
| Profile (Phase 2) | `PATCH /me`, `POST /me/password` |
| User | `GET /roles`, `PUT /users/{id}/role`, `DELETE /users/{id}/role`; Phase 2: `GET/POST /users`, `GET/PATCH /users/{id}`, `POST /users/{id}/password-reset` |
| Customer | `GET/POST /customers`, `GET/PUT/PATCH /customers/{id}` |
| Product | `GET/POST /products`, `GET/PUT/PATCH /products/{id}`, `POST /products/{id}/items`; Phase 2: `GET /products/{id}/items`, `GET /product-items`, `GET /product-items/{id}` |
| Warranty | `GET/POST /warranties`, `GET /warranties/{id}`, `POST /warranties/{id}/claims`, `POST /warranties/{id}/revoke`, `POST /verification/qr`; Phase 2: `POST /warranties/{id}/qr-token` |
| Claim | `GET /claims`, `GET /claims/{id}`, `POST /claims/{id}/decision`; Phase 2: `POST /claims/{id}/status` |
| Repair | `POST /claims/{id}/repairs`, `PATCH /repairs/{id}`; Phase 2: `GET /repairs`, `GET /repairs/{id}` |
| Replacement | `POST /claims/{id}/replacements`, `POST /replacements/{id}/decision`, `POST /replacements/{id}/finalize`; Phase 2: `GET /replacements`, `GET /replacements/{id}` |
| Report | `GET /reports/warranties`; Phase 2: `GET /reports/summary` |
| Dashboard | `GET /dashboard` |

`PUT` replaces all supported customer/product fields; `PATCH` changes only
provided fields. Physical delete operations are intentionally absent to
preserve warranty and audit history. Unsupported methods on recognized routes
return 405. Unknown routes return 404.

## Authorization (Lab 05, superseded)

The table below is the Lab 05 matrix, kept for the record. The current
policy is in [ROLE_PERMISSIONS.md](ROLE_PERMISSIONS.md).


| Operation | Allowed local roles |
|---|---|
| Role listing, assignment, revocation | Administrator |
| Customer/product/item/warranty registration and updates | Staff, manager, administrator |
| Customer's own profile/warranty/claim access | Customer, restricted to linked profile |
| Claim submission | Customer for own warranty; staff/manager/administrator-assisted entry |
| Claim decisions and repair work | Staff, manager, administrator (staff duties are provisional) |
| Replacement request/finalization | Staff or manager |
| Replacement approval/rejection and warranty revocation | Manager; administrator for warranty revocation |
| Reports | Staff, manager, administrator |
| Dashboard | Manager, administrator |
| QR check | Public narrow exception; minimal response |

This is a provisional role matrix because OQ-02 remains open. Role assignment
updates are effective on the next authenticated request. Revocation sets
`users.role_id` to NULL; the API denies access while no role is assigned. The
last active administrator cannot be revoked. Role separation for claims and
repairs requires human approval.

## Postman import and safe execution

Import `postman/Dammaanad.postman_collection.json` as a Postman Collection
v2.1 and set the four role-account passwords plus the disposable
role-test password in a private environment. Postman
automatically retains the session cookie; login scripts save the returned
CSRF token for mutation requests. Do not export/share an environment
containing credentials or session cookies.

Run it only against an isolated test database (for example
`dammaanad_test`), never `dammaanad_db`. The automated scripts in `tests/`
refuse both of those names and use the disposable `test` database instead.

**Re-importing after an update.** Postman keeps the old copy until you
replace it:

1. In Postman Desktop, delete the old "Dammaanad API - Local (Lab 06
   Phase 2)" collection, or choose **Replace** when the import dialog says
   it already exists.
2. **Import** → select `postman/Dammaanad.postman_collection.json`.
3. Collection variables keep their *current values* from earlier runs. Open
   the collection → **Variables** → **Reset all**, so the new email values
   and the cleared IDs take effect.
4. Select your private environment that holds the five passwords. Remove any
   old `adminEmail`, `managerEmail` or `staffEmail` values from it, because
   environment values override the collection.
5. Run the whole collection in order with the Collection Runner. Expected
   result: 109 requests, 113 tests, 0 failed, and every request showing at
   least one test in the Grid view.

Run folders in order:

1. Health, Auth, User
2. Customer
3. Product, ProductItem
4. Warranty
5. Claim, Repair, Replacement
6. Report, Dashboard
7. AdministratorOversight (Phase 2)
8. WarrantyRevocationController (run last; revokes the replacement warranty,
   signs out, confirms the session ended, and checks that the roleless
   account cannot sign in)

Requests that create records use fresh values and save resulting IDs as
collection variables. The API has no hard-delete route, so test-generated
rows remain in the database; clean up only through a separately approved,
carefully scoped manual procedure if necessary. The duplicate-serial test
only attempts an insert conflicting with a seed identifier and should not
change the seed record. Role mutation requests use the ID found by "Find
role-test user in the directory". If that lookup fails, `testUserId` stays 0
and the role requests fail rather than touching another account.

## Human-reported Postman HTTP status results (Lab 05)

The collection has 56 requests. Expected statuses below are transcribed from
the collection's status assertions. The user reported that each actual status
matched its expected status on the post-fix run. `PASS (HTTP)` records that
reported status match only; it is not evidence that every body, cookie,
database, or other Postman assertion passed. Individual response records
were not supplied.

| Test ID | Postman request name | Expected HTTP | Reported actual HTTP | Status |
|---|---|---:|---:|---|
| API-001 | Health check | 200 | 200 | PASS (HTTP) |
| API-002 | Login - local administrator | 200 | 200 | PASS (HTTP) |
| API-003 | Login - invalid credentials | 401 | 401 | PASS (HTTP) |
| API-004 | Current authenticated user | 200 | 200 | PASS (HTTP) |
| API-005 | Logout | 204 | 204 | PASS (HTTP) |
| API-006 | Protected endpoint without session | 401 | 401 | PASS (HTTP) |
| API-007 | Login - administrator | 200 | 200 | PASS (HTTP) |
| API-008 | List roles - administrator | 200 | 200 | PASS (HTTP) |
| API-009 | Assign role - dedicated user only | 200 | 200 | PASS (HTTP) |
| API-010 | Revoke role - dedicated user only | 204 | 204 | PASS (HTTP) |
| API-011 | Login - staff | 200 | 200 | PASS (HTTP) |
| API-012 | Register dedicated test customer | 201 | 201 | PASS (HTTP) |
| API-013 | List/search customers | 200 | 200 | PASS (HTTP) |
| API-014 | View dedicated customer | 200 | 200 | PASS (HTTP) |
| API-015 | Update dedicated customer | 200 | 200 | PASS (HTTP) |
| API-016 | Reject invalid customer | 422 | 422 | PASS (HTTP) |
| API-017 | Customer login | 200 | 200 | PASS (HTTP) |
| API-018 | Customer forbidden from listing all customers | 403 | 403 | PASS (HTTP) |
| API-019 | Login - staff | 200 | 200 | PASS (HTTP) |
| API-020 | Create dedicated product | 201 | 201 | PASS (HTTP) |
| API-021 | List/search products | 200 | 200 | PASS (HTTP) |
| API-022 | View dedicated product | 200 | 200 | PASS (HTTP) |
| API-023 | Update dedicated product | 200 | 200 | PASS (HTTP) |
| API-024 | Reject invalid product | 422 | 422 | PASS (HTTP) |
| API-025 | Create second item for replacement workflow | 201 | 201 | PASS (HTTP) |
| API-026 | Create dedicated item | 201 | 201 | PASS (HTTP) |
| API-027 | Reject item without identifiers | 422 | 422 | PASS (HTTP) |
| API-028 | Reject invalid IMEI | 422 | 422 | PASS (HTTP) |
| API-029 | Reject duplicate seeded serial without changing it | 409 | 409 | PASS (HTTP) |
| API-030 | Register dedicated warranty | 201 | 201 | PASS (HTTP) |
| API-031 | Search by serial number | 200 | 200 | PASS (HTTP) |
| API-032 | View dedicated warranty | 200 | 200 | PASS (HTTP) |
| API-033 | Verify valid QR | 200 | 200 | PASS (HTTP) |
| API-034 | Reject unknown QR | 404 | 404 | PASS (HTTP) |
| API-035 | Login - staff | 200 | 200 | PASS (HTTP) |
| API-036 | Submit claim for dedicated warranty | 201 | 201 | PASS (HTTP) |
| API-037 | List claims | 200 | 200 | PASS (HTTP) |
| API-038 | View dedicated claim and history | 200 | 200 | PASS (HTTP) |
| API-039 | Reject invalid claim decision | 422 | 422 | PASS (HTTP) |
| API-040 | Approve dedicated claim | 200 | 200 | PASS (HTTP) |
| API-041 | Create repair for dedicated claim | 201 | 201 | PASS (HTTP) |
| API-042 | Complete dedicated repair | 200 | 200 | PASS (HTTP) |
| API-043 | Request replacement for dedicated claim | 201 | 201 | PASS (HTTP) |
| API-044 | Staff forbidden from manager decision | 403 | 403 | PASS (HTTP) |
| API-045 | Block premature finalization | 409 | 409 | PASS (HTTP) |
| API-046 | Login - manager | 200 | 200 | PASS (HTTP) |
| API-047 | Manager approves replacement | 200 | 200 | PASS (HTTP) |
| API-048 | Finalize approved replacement | 200 | 200 | PASS (HTTP) |
| API-049 | Active warranty report | 200 | 200 | PASS (HTTP) |
| API-050 | Expired warranty report | 200 | 200 | PASS (HTTP) |
| API-051 | Claim-related warranty report | 200 | 200 | PASS (HTTP) |
| API-052 | Dashboard statistics | 200 | 200 | PASS (HTTP) |
| API-053 | Login - manager for final revocation | 200 | 200 | PASS (HTTP) |
| API-054 | Revoke dedicated warranty - manager only | 200 | 200 | PASS (HTTP) |
| API-055 | Login - role-revoked disposable user | 200 | 200 | PASS (HTTP) |
| API-056 | Deny warranty access to role-revoked user | 403 | 403 | PASS (HTTP) |

**Reported status summary:** 56/56 requests matched their expected HTTP
codes; no HTTP status mismatch was reported. This summary does not establish
that all Postman assertions passed.

## Manual test matrix and expected results

The four initial failures below were retested according to the user, and all
56 collection requests are reported as matching their expected HTTP statuses.
That report is not an independent validation of response bodies, Postman
assertions, or all underlying database effects. Remaining verification
limitations are listed at the end of this document.

### ReplacementController incident and correction

The user reported these results from the prior Postman run:

| Test ID / request | Expected | Initial reported actual | Post-fix reported actual | Status |
|---|---:|---:|---:|---|
| API-043 — Request replacement for dedicated claim | 201 | 409 | 201 (fresh request) | PASS (HTTP) |
| API-045 — Block premature finalization | 409 | 404 | 409 | PASS (HTTP) |
| API-047 — Manager approves replacement | 200 | 404 | 200 | PASS (HTTP) |
| API-048 — Finalize approved replacement | 200 | 404 | 200 | PASS (HTTP) |

Static inspection confirmed the response query joined `replacements` and
`product_items` but selected unqualified `created_at` and `updated_at`, which
exist in both tables. The API also previously mapped every SQLSTATE `23000`
to HTTP 409, rather than restricting that response to a duplicate-key
violation. Together these defects plausibly explain the first 409; the
specific database driver error from that run was not captured.

The replacement request transaction previously committed before loading its
response. Therefore, a response-query failure could return an error after the
replacement and audit row were already committed. The create, decision, and
finalization workflows now load their response data before commit, so a
response-query failure rolls back the transaction. The response query
qualifies all replacement columns, including both timestamps. Duplicate
conflict handling now checks the MySQL/MariaDB duplicate-entry driver code;
unexpected database errors log their SQLSTATE and driver code without
returning raw database details.

The Postman create-response assertion previously ran before ID extraction.
When the 201 assertion failed, `testReplacementId` was not extracted, and
the following requests used its default or stale value, explaining the
cascading 404s. The collection now resets that variable before creation,
extracts it only from a valid 201 response, and directs the tester to stop
the folder if creation fails. Manager-only approval and the 409 pending
finalization rule are unchanged.

The user confirmed that a pending replacement row existed after the initial
creation response failed, and later reported that approval/finalization
succeeded and the database row was confirmed `finalized`. A separate fresh
replacement creation then returned 201. This is human-reported evidence;
the record ID and database query output were not supplied. The current
schema's pending values satisfy its decision/finalization checks;
`claim_id`/`requested_by` and the audit actor must reference existing rows.
The DDL has no unique constraint on `claim_id`, so it permits multiple
replacement requests per claim. Preserve the existing finalized row; do not
delete or reset it.

If any replacement test still fails, capture the response body and request
ID, corresponding PHP error-log entry (including SQLSTATE and driver code),
and confirm the actual database constraints match `database/database.sql`.
The post-fix retest results in this report were provided by the user; no
runtime retest was performed by the assistant.

| Test | Request/action | Expected result |
|---|---|---|
| Health available | `GET /health` with DB online | 200; API/database both available |
| Health unavailable | `GET /health` with DB stopped | 503; no credentials/driver details |
| Invalid warranty boundary configuration | Set `WARRANTY_DATE_BOUNDARY` to an unsupported value | 500 generic configuration error; detail only in server log |
| Login success | Valid local account | 200; session cookie and CSRF token returned |
| Invalid login | Unknown email or incorrect password | Generic 401; no credential-part disclosure |
| Protected without login | `GET /me` after logout | 401 |
| Session identity | `GET /me` after login | 200; ID, display name, email, role, CSRF token |
| CSRF missing/invalid | Authenticated mutation without valid header | 403 |
| Logout | `DELETE /auth/session` with CSRF | 204; cookie expires; next protected call is 401 |
| Role restriction | Customer requests `GET /customers` | 403 |
| Role assignment | Admin changes a disposable test user's role | 200; audit event; subsequent request sees new role |
| Role revocation | Admin revokes a disposable user's role | 204; roleless login cannot access warranty data (403); last-admin attempt 409 |
| Customer validation | Create customer without a name | 422; no row should be created |
| Customer ownership | Customer reads another profile | 404 without disclosing its existence |
| Product validation | Empty required product fields | 422 |
| Identifier validation | Missing IDs or malformed IMEI | 422 |
| Duplicate identifier | Insert an already-used serial or IMEI | 409; no duplicate row |
| Warranty creation | Valid customer/item, coverage inputs | 201; expiry computed using configured boundary; QR raw token returned once |
| Receipt-free search | Search by existing customer/product/IMEI/serial | 200 matching permitted warranty; no receipt required |
| QR privacy | Valid opaque QR token | 200; recognized status and expiry only; no customer PII |
| QR invalid/revoked | Unknown or revoked token | Generic 404; never reported valid |
| Warranty revocation | Manager revokes dedicated warranty | 200 revoked; audit event; subsequent QR check 404 |
| Customer claim | Submit for own warranty | 201; claim plus initial history row in one transaction |
| Claim ownership | Submit for another customer's warranty | 404; no claim row |
| Claim decision | Authorized staff approves/rejects submitted claim | 200; status and history are updated atomically |
| Invalid claim transition | Decide claim not in submitted state | 409; prior state retained |
| Repair lifecycle | Create and complete claim repair | 201 then 200; completion date valid |
| Replacement access | Staff attempts manager decision | 403 |
| Premature replacement | Finalize pending request | 409; no finalized state |
| Replacement approval | Manager approves/rejects pending request | 200; decision user/time/reason recorded |
| Replacement finalization | Finalize approved request with different same-model item | 200; item identifiers returned for verification |
| Reports | Staff/manager requests active, expired, claim-related | 200; status/date filter and pagination consistent |
| Dashboard | Manager/admin requests dashboard | 200; customer/product/warranty/claim/repair aggregates |
| Error handling | Malformed JSON or unknown route | 400/404; JSON error; no stack, SQL, or credentials |

## Consistency and static review notes

- Controllers reference only columns in the existing Lab 04 schema:
  `roles`, `users`, `customers`, `products`, `product_items`, `warranties`,
  `claims`, `claim_status_history`, `repairs`, `replacements`, and
  `audit_logs`.
- Claim status and history writes, replacement transitions, warranty
  registration/revocation, and other audited mutations are transactional.
- Authentication does not add a bearer-token table; PHP stores session
  state outside MariaDB. No database migration is required by this design.
- `users.role_id` must be nullable for role revocation. This is true in the
  current schema design; if the actual local database differs, stop and
  request review of an additive `ALTER TABLE users MODIFY role_id ... NULL`
  migration. Do not apply it without approval.
- Global serial/IMEI uniqueness and the inclusive/exclusive expiry boundary
  remain provisional choices. `WARRANTY_DATE_BOUNDARY` supports either
  boundary; product-specific identifier policy still requires OQ-04 review.
- The database has no idempotency key or claim-request fingerprint. Exact
  retry deduplication is not promised; adding it would require an additive
  idempotency record/table migration for review. Unique product identifiers
  are enforced by validation and database unique keys.
- The schema has no replacement request description field; the current
  request records a claim-linked pending row only. Add a request-reason
  column only if human-approved replacement evidence requires it.
- The API does not expose hard deletes. Retention and soft-delete policy
  remain for human review.

## Remaining verification

- **HUMAN-REPORTED PASS, PRE-REVISION:** PHP syntax validation passed for all
  18 PHP files before the final ReplacementController revision. Syntax
  validation of the revised PHP files remains **NOT RUN**.
- **HUMAN-REPORTED PASS (HTTP STATUS ONLY):** All 56 Postman request statuses
  matched their expected codes. The Postman assertion summary/export and
  non-status assertions were not provided or independently checked.
- **HUMAN-REPORTED PASS:** API health and database connectivity succeeded.
  Schema compatibility and foreign-key/constraint behavior were not
  independently inspected.
- **HUMAN-REPORTED CONFIRMATION:** The replacement record reached
  `finalized`; record ID and query output were not supplied. Preservation of
  all 80 pre-existing sample records was not verified.
- **NOT INDEPENDENTLY VERIFIED:** Cross-role/customer ownership, CSRF,
  session/logout semantics, warranty calculations, QR privacy, claim history,
  replacement data integrity, report pagination, and dashboard contents.
- **NOT RUN / NOT REPORTED:** CORS, Apache rewrite/no-rewrite fallback,
  backup/restore, performance, production availability, accessibility,
  browser/mobile compatibility, TLS, and rate-limit verification.

Human approval is still needed for OQ-01–OQ-13, especially role permissions,
initial registration evidence, identifier rules, expiry semantics, claim/
repair workflow rules, QR disclosure/revocation, retention, and service
targets.

## Phase 4 verification (23 December 2026)

All runs used the disposable `test` database. `dammaanad_db` and
`dammaanad_test` were not written to.

New automated checks:

- `tests/api_integration.php`: "Customer role and account linking (Phase 4)"
  and "Mandatory password change, enforced by the API (Phase 4)". These cover
  every row of the table in API_DESIGN.md, CSRF ordering, logout while forced,
  that other accounts are unaffected, and recovery after the change.
- `tests/frontend.html`: the product catalog `[object HTMLSpanElement]`
  regression (`link()`/`node()` with DOM labels), busy buttons, copyable
  identifiers, filter reset, Somali and English dates ("15 Janaayo 2026",
  "23 Diseembar 2026", "3 Sep 2026"), compact numbers, chart summaries and zero
  months, claim next-step rules and the new error translations.
- `tests/e2e_runner.html`:
  - roles: the WORKSPACE link and product catalog for each role;
  - new `shell` group: sidebar collapse, account menu, mobile drawer and
    dashboard shortcut, Somali dates, and sign-in at 8 screen sizes in both
    themes;
  - customer: phone bottom bar;
  - responsive: 412 px and 1536 px added.

The Postman collection is unchanged. "Assign role" still passes: its response
now also contains `customerId`.

### Customer link review (read-only SQL)

```sql
-- customer role, no linked record
SELECT u.id, u.email FROM users u JOIN roles r ON r.id = u.role_id
LEFT JOIN customers c ON c.user_id = u.id WHERE r.name = 'customer' AND c.id IS NULL;
-- linked record, other role or none
SELECT u.id, u.email, r.name FROM customers c JOIN users u ON u.id = c.user_id
LEFT JOIN roles r ON r.id = u.role_id WHERE r.name IS NULL OR r.name <> 'customer';
```

Result on `dammaanad_db` (counts only, 23 December 2026): 0 and 0. No record
needs manual review.

## Phase 5A verification (23 December 2026)

No API change. All runs used disposable databases created by the test scripts.
`dammaanad_db` and `dammaanad_test` were neither read nor written in this
phase.

| Suite | Result |
|---|---|
| `php -l` | 36 files, 0 errors |
| `tests/run.php` | 88 passed, 0 failed, 0 skipped |
| `tests/api_integration.php` | 226 passed, 0 failed |
| `tests/postman_replay.php` | 113 tests: 112 passed, 1 skipped, 0 failed, 0 errors |
| `tests/frontend.html` (headless Edge) | 185 passed, 0 failed (Phase 4: 161) |
| `tests/e2e_replay.php` (8 groups) | 994 passed, 0 failed (Phase 4: 905); 0 server PHP warnings |

Browser: Microsoft Edge (Chromium) only. Firefox and Chrome are not installed
on the test machine and were not tested.

### Known workflow gap (reported, not changed)

`POST /replacements/{id}/finalize` moves the claim to `resolved` without the
open-repair check that `POST /claims/{id}/status` applies
(`CLAIM_HAS_OPEN_WORK`). `POST /claims/{id}/replacements` is also accepted while
a repair is open. A claim can therefore be resolved while one of its repairs is
still `requested` or `in_progress`. The seed data contains this case (CLM-000002
with RPR-000001). The web app now warns before finalizing in that situation.
Changing the API rule needs the owner's decision (see the Phase 5A report).

## Phase 5B verification (24 December 2026)

All runs used the disposable `test` database created by the test scripts.
`dammaanad_db` and `dammaanad_test` were neither read nor written in this
phase.

### API changes

- **Open-repair rule.** `POST /replacements/{id}/finalize` returns 409
  `OPEN_REPAIR_EXISTS` while a repair on the claim is open. This resolves the
  Phase 5A "Known workflow gap" with the owner's authorisation; details in
  `docs/API_DESIGN.md` and `docs/DATA_INTEGRITY.md`.
- **UTC clock.** The database connection uses UTC (`SET time_zone =
  '+00:00'`), so `created_at` defaults agree with the UTC event times.

### New integration checks (`tests/api_integration.php`)

| Scenario | Expected |
|---|---|
| Finalize while a repair is `requested` | 409 `OPEN_REPAIR_EXISTS`. Details name RPR-… and its status. Replacement stays approved, claim in repair, warranty active, unit in stock; repair not closed; no audit entry. |
| Same while the repair is `in_progress` | 409, same guarantees |
| Manager, administrator, customer try to finalize | 403; the role check comes before the rule |
| After the repair is completed | 200. Claim resolved, unit issued, coverage transferred. Audit order: repair.created, replacement.requested, replacement.approved, repair.updated ×2, replacement.finalized |
| A completed repair plus an open one | Only the open one is reported; after it is cancelled, finalization succeeds |
| Concurrent: finalization holds the claim lock | Repair creation waits (lock timeout), so no repair slips in |
| Concurrent: a repair insert holds the lock | Finalization waits, then is refused naming that repair |
| Creation time of an API record | Within 10 minutes of `UTC_TIMESTAMP()` (failed with an offset of 10,796 s before the fix) |
| Decision after request; repair after claim | Non-negative intervals (failed with −10,800 s before the fix) |
| Integrity audit on every record created by the run | No chronology finding (10 findings before the fix) |

### Results

| Check | Result |
|---|---|
| `php -l` (40 PHP files outside `app/`, `stitch-reference/`, vendor) | 0 errors |
| `tests/run.php` (business rules) | 88 passed, 0 failed |
| `tests/api_integration.php` | 261 passed, 0 failed |
| `tests/postman_replay.php` | 113 tests: 112 passed, 1 skipped (HttpOnly cookie not readable in a browser), 0 failed |
| `tests/data_audit.php` | 7 passed, 0 failed (27 seed findings, 0 on the corrected copy) |
| `tests/frontend.html` unit tests | 199 passed in Edge, 199 passed in Firefox |
| `tests/print_check.php`, Edge | 28 passed. Card 1 page and Somali card 1 page, report 6 pages; all 594.96 × 841.92 pt |
| `tests/print_check.php`, Firefox | 21 passed. Card 1 page and Somali card 1 page, report 6 pages; all 596 × 842 pt |
| `tests/keyboard_check.php` (Edge) | 78 passed, 0 failed |
| `tests/e2e_replay.php`, Edge, all groups | 1023 passed, 0 failed, 0 integrity findings |
| Same, Firefox 162 | 1023 passed, 0 failed, 0 integrity findings |
| Same, Edge, groups in reverse order and shuffled | 1023 passed each, 0 failed |

E2E groups: public 14, roles 266, shell 114, staff 64, manager 44,
replacement 27, admin 43, customer 51, responsive 400. Each group also passed
when run alone, in an earlier run on the same code before the summary
refresh. Every run reported 0 PHP errors or warnings in the server log.

Browsers: Microsoft Edge 159 (headless, DevTools protocol) and Firefox 162
(headless, WebDriver BiDi), both already installed. Chrome and Safari are not
installed and were not tested. Nothing was installed and no system setting was
changed.

## Phase 5C verification (24 December 2026)

All runs used the disposable `test` database created by the test scripts.
`dammaanad_db` and `dammaanad_test` were neither read nor written in this
phase. Email went to a private capture folder in the temp directory
(`MAIL_TRANSPORT=capture`), removed after each run. No external email was sent.
The suites ran one after another, never two at once, because they share the
`test` database.

### New integration checks (`tests/phase5c_integration.php`, run by `tests/api_integration.php`)

| Section | Checks | What is proved |
|---|---|---|
| IMEI check digit | 7 | Luhn failure, 14 digits and letters refused (422); a leading zero kept; serial-only units accepted; older invalid IMEIs are found, not changed, and reported by the audit |
| Recovery request | 18 | JSON only (415 for form posts); malformed address and unknown fields refused (422); known and unknown addresses get the same 202 answer; one email for the real account, none for the unknown one; link built from `APP_PUBLIC_URL`, not the Host or X-Forwarded-Host header; only the SHA-256 hash stored; outbox keeps no usable link; a new link invalidates the previous one; unknown and malformed links get the same 410 |
| Reset | 23 | Password policy and reuse refused; a concurrent reset on a link in use is refused and changes nothing; single use; every session ended; no automatic sign-in; old password refused, new one accepted; security notice, "password changed" email and administrator notice; audit without secrets; no token in the server log; expired links refused; deactivated and roleless accounts get the same 202 and no email; administrator reset, email change and profile password change invalidate open links; a 4th request in an hour answers 202 but sends nothing |
| Notification centre | 20 | Each role receives only its own kinds of notice; manager notices carry no customer contact details; another user's notice gives 404; session required (401); unread filter and count; mark one and mark all, stored in the database; pagination; unknown filter refused; no duplicate notice or email; nobody is notified about their own action |
| Preferences | 13 | Security notices locked (422 `MANDATORY_NOTIFICATION`); channels and categories a role does not have refused; switches and language validated and saved; emails follow the saved language; email-off and in-app-off each take effect on the next event, and turning email back on works |
| Email outbox and CLI | 18 | Status and usage; refused when run by a web server (404) and `cli/` denied to web requests; `--dry-run` sends nothing; delivery to capture marked sent with a Message-ID, never twice; failures retried with back-off, then marked failed with an administrator alert; stored error has no SMTP password; TLS to an unverifiable certificate refused; a capture folder inside the project refused; in production, unset transport, capture, unencrypted SMTP and an http link are configuration errors |
| Expiry reminders | 12 | 30, 7, 1 and 0 days, with a 20-day warranty catching up on the 30-day reminder; `--dry-run` records nothing; expired, revoked, transferred and far-off warranties skipped; emails queued; no repeats on the same day; email-off gives in-app only; bad `--test-date` and `--test-date` in production refused; retention `--dry-run` deletes nothing |
| Business time zone | 6 | Expiry and "registered today" switch at midnight Africa/Mogadishu (21:00 UTC); `BUSINESS_TIMEZONE=UTC` switches at UTC midnight; stored values unchanged; an invalid zone is a configuration error |
| Replacement coverage | 16 | Coverage left recorded at approval (inclusive count) and audited; used at completion (no extension, no loss); no coverage at approval needs review (409 `COVERAGE_REVIEW_REQUIRED`); two simultaneous completions, one succeeds; pre-migration approvals handled (409 `NO_APPROVAL_SNAPSHOT` when expired); the audit finds no shortened coverage |
| Role changes | 3 | After a role change, notices from the old role are hidden and give 404; the change is shown as a security notice |
| Delivery failure and configuration | 2 | An undeliverable recovery email still gives the same 202, invalidates the link and is audited; with email not configured, recovery answers 503 `RECOVERY_UNAVAILABLE` and never pretends to send |
| Rate limits | 15 | Per network address: recovery requests above `RECOVERY_MAX_PER_IP` refused (429 `RECOVERY_THROTTLED`) and repeated invalid reset links refused (429 `RESET_THROTTLED`); plus 13 checks that the earlier Phase 5C server logs have no PHP errors |

Total: 153 new checks (414 − 261).

### Results (final code, final run)

| Check | Result | Phase 5B |
|---|---|---|
| `php -l` (55 PHP files outside `app/`, `stitch-reference/`, `vendor/`) | 0 errors | 40 files, 0 errors |
| `tests/run.php` (business rules) | 115 passed, 0 failed | 88 |
| `tests/api_integration.php` | 414 passed, 0 failed (153 new) | 261 |
| `tests/postman_replay.php` | 127 requests, 131 tests: 130 passed, 1 skipped (HttpOnly cookie not readable in a browser), 0 failed | 113 tests, 112 passed, 1 skipped |
| `tests/data_audit.php` | 11 passed, 0 failed | 7 |
| `tests/frontend.html` unit tests | 233 passed in Edge, 233 passed in Firefox | 199 each |
| `tests/print_check.php`, Edge | 28 passed. Card 1 page, Somali card 1 page, report 6 pages; all 594.96 × 841.92 pt | 28 |
| `tests/print_check.php`, Firefox | 21 passed. Card 1 page and Somali card 1 page, report 6 pages; all 596 × 842 pt | 21 |
| `tests/keyboard_check.php` (Edge) | 92 passed, 0 failed (login tab order with the recovery link; notification bell) | 78 |
| `tests/e2e_replay.php`, Edge, all groups | 1114 passed, 0 failed, 0 integrity findings | 1023 |
| Same, Firefox 162 | 1114 passed, 0 failed, 0 integrity findings | 1023 |
| Same, Edge, groups in reverse order | 1114 passed, 0 failed, 0 integrity findings | 1023 |
| Same, Firefox, groups shuffled | 1114 passed, 0 failed, 0 integrity findings | 1023 |

E2E groups: public 14, roles 266, shell 114, staff 64, manager 44,
replacement 27, admin 43, customer 51, responsive 400, recovery 44 (new),
notifications 47 (new). Every run reported 0 PHP errors or warnings in the
API server log. No existing check was removed or weakened. Test-harness changes
made in this phase are listed, with their reasons, in `AI_LOG.md`.

Browsers: Microsoft Edge 159 (headless, DevTools protocol) and Firefox 162
(headless, WebDriver BiDi), both already installed. Chrome, Safari, screen
readers and physical phones were not tested. Nothing was installed and no
system setting was changed.

### Needs external configuration (not tested here)

- Real SMTP delivery: provider account, SPF, DKIM, DMARC, an https
  `APP_PUBLIC_URL` and `APP_ENV=production`. The SMTP path was tested only
  against local servers: TLS refusal, connection failure and retries.
- A scheduled reminder task (`schtasks` examples in the README). Not registered.

## Phase 5D verification (24 December 2026)

### New integration checks (`tests/phase5d_integration.php`, run by `tests/api_integration.php`)

63 checks:

- **Replacement notices**
  - The requesting staff member gets the decision; other staff do not; the
    customer still does.
  - If the requester is deactivated, every active staff member gets it.
- **Report rows**
  - `purchaseDate` and `category` are present.
  - The claim-related report, paged one row at a time, lists every
    warranty-claim pair exactly once, newest claim first.
- **CSV export**
  - 401 without a session; 403 for staff and for customers; 422 for an
    unknown category, an unknown language or a reversed range.
  - 200 for manager and administrator, with the content type, attachment file
    name, BOM, exact heading row and no internal fields.
  - Row count = `X-Export-Row-Count` = the paginated report total; same order;
    no duplicates; CRLF.
  - Formula prefix on a customer name and on a `+` category; commas, quotes
    and line breaks inside a cell; Unicode unchanged.
  - Somali headings and status words; claim-related columns, matching the
    paginated report pair for pair.
  - Zero rows gives the heading row only, with a dated file name; date filters
    are applied; `nosniff` and `no-store` headers.
- **HTTPS readiness**
  - Local http: no `Secure` flag. `X-Forwarded-Proto` from an untrusted
    client is ignored.
  - With `TRUSTED_PROXIES=127.0.0.1`, the cookie is Secure and the audit log
    and rate limits use the forwarded client address.
  - `SESSION_COOKIE_SECURE=always` sets Secure; an invalid value gives 500
    `CONFIGURATION_ERROR`.
  - Production with an http URL gives 500, with a generic message; the log
    names the setting. Production refuses http CORS origins.
  - Production with https runs, and its cookie is Secure and HttpOnly.
  - QR links use the https `APP_PUBLIC_URL`, with the code in the fragment. A
    URL with a query is refused.
  - `cli/check_config.php`: exit 0 when ready, 1 for production over http,
    no secrets printed; `--db --json` sees the test database.
  - API security headers.
- **QR states**
  - A replaced (reissued) code gives 404.
  - The current code verifies (upper case accepted) and returns only three
    fields.
  - Expired shows its end date. Revoked and malformed codes give 404.
- No PHP errors in any Phase 5D server log.

`tests/support.php`: `startServer()` now lets a test override `APP_ENV`,
`APP_PUBLIC_URL` and `QR_VERIFY_MAX_IP_FAILURES` (defaults unchanged), so the
production and HTTPS cases can be started.

### Export measurements (`tests/export_performance.php`)

New script: synthetic rows at 0, 1, 5,000, 5,001, 10,000 and 50,000, two
downloads each, with every file read back. It also runs one interrupted
download. Results: [CSV_EXPORT.md](CSV_EXPORT.md).

### Postman

Six requests were added (127 → 133 requests, 131 → 137 tests):

- export as CSV (content type, attachment name, heading row, row-count
  header, every row "Active");
- the Somali claim-related export;
- 422 for an unknown language and for a reversed range;
- 403 for staff;
- 401 without a session.

No secrets were added.

### Defects found by the new tests and fixed

1. **CSV purchase date and category were always empty.** The report query
   did not select them.
2. **Claim-related report pages could repeat or skip rows.** They were
   ordered by warranty only.
3. **The export grew quadratically.** A single join with `ORDER BY … LIMIT`
   sorted all remaining rows for every chunk: 25 s at 50,000 rows, now 1.4 s.
4. **On a client abort, PHP stopped the export mid-write**, so it was never
   logged or committed. It now stops cleanly at the next chunk.
5. **The audit log recorded the proxy address** instead of the client
   address.
6. **The production CORS default listed http origins.** On Windows an empty
   variable is dropped, so production could not be started without a
   setting. The default is now empty in production.
7. **The web app did not detect the server's incomplete-export marker**: it
   inspected too few bytes.

### Results

See the table in [web/README.md](../web/README.md) ("Phase 5D changes"):

- API 477;
- Postman 136 passed and 1 skipped;
- unit 257 per browser;
- E2E 1145 in each of four runs;
- print 28 (Edge) and 21 (Firefox);
- keyboard 92; data audit 11; business rules 115;
- export measurements all passing.

## Phase 5E: human-verified Postman Desktop run (24 December 2026)

The user ran the collection in Postman Desktop and verified the results.
The assistant did not repeat this run.

| Item | Result |
|---|---|
| Collection | `postman/Dammaanad.postman_collection.json`: 133 requests, 137 tests |
| Result | **137 passed, 0 failed, 0 skipped, 0 errors** |
| Duration | 32.377 s; average response time 148 ms |
| Server | PHP built-in server on `127.0.0.1:8088` (loopback only), running `tests/api_router.php` behind a guard that refuses every request unless the server is bound to `dammaanad_test` |
| Database | `dammaanad_test`, with migrations 001–006 installed. Never `dammaanad_db` |
| Email | Capture only, to a private folder outside XAMPP and the repository. Nothing was captured during the run |

In the automated replay (`tests/postman_replay.php`), "session cookie is
HttpOnly" is skipped, because browsers hide `Set-Cookie` from scripts.
Postman Desktop can read it, so here all 137 tests ran.

**Before the run.** The assistant checked read-only:

- the five collection accounts existed, were active and had the expected
  roles;
- the role-test account had no role;
- no account required a password change;
- there was no recent sign-in or recovery activity, so no rate limit applied;
- health answered 200.

**After the run.** The assistant checked read-only:

- **Accounts:** all five accounts kept their roles. The role-test account
  has no role again (assigned, then revoked).
- **Passwords:** the audit log records no password change or reset for any
  account. The weak and wrong-password requests were rejected, as designed.
- **Preferences:** the customer's notification preferences are back to the
  defaults.
- **Records added:** as designed, the collection added its own records: 1
  customer, 1 product, 2 product items, 2 warranties (registration and
  transfer), 1 claim, 1 repair, 1 replacement, and 47 audit entries. It also
  revoked its own replacement warranty.
- **Deletions:** no existing record was deleted.
- **Server:** stopped afterwards; port 8088 is free.

Earlier human-reported Postman Desktop runs in this file used the 108- and
109-request versions of the collection.

## Phase 5E: final four-role review fixes and cross-browser regression (24 December 2026)

The final four-role review found 0 Critical, 0 High, 2 Medium and 6 Low
defects. All eight are fixed. Every result below was produced by the
assistant on the disposable `test` database with synthetic data only;
`dammaanad_db` and `dammaanad_test` were not used.

| Defect | Fix | Regression checks (`phase5e` group) |
|---|---|---|
| M1 Stale QR result when a second verification link opens in the same tab | `warranties.js`: `hashchange` re-verifies each new `#token=` link, removes the code from the address bar, aborts the previous request and ignores late answers for an earlier code | Second link, unknown code, fragment without a code, a stubbed slow answer for the first link, Somali/dark/360 px |
| M2 Whole screens were `aria-live` regions | Removed from `#moduleView`, `#dashboardRoleContent`, `#publicVerifyRoot` and `#resetRoot`; one hidden `#screenAnnouncer` (`role="status"`, polite) says "{screen} is ready." / "{screen} waa diyaar." | No live region wraps a table, form or screen; announcement text per role and language; toasts keep their region |
| L1 Stale password-reset form when a second reset link opens in the same tab | `recovery.js`: one run per link (token in memory, abort signal, generation number); the previous token is cleared and its listeners removed; late answers are ignored | Newest link, then an ended link, then the newest again; a stubbed slow check; the reset still works exactly once; Somali/dark/360 px |
| L2 Customer wording ("Your claim…") shown to staff, managers and administrators | `service.js`: staff-facing explanations ("This claim…" / "Codsigan…"); customers keep their wording. Somali rejected wording: "Sababta diidmada waxaad ka arki kartaa taariikhda codsiga." | Every role × English and Somali × submitted, approved and rejected claims |
| L3 Somali administrator sidebar scrolled sideways (232/230) | `app.css`: the nav column is held to the sidebar width; long labels wrap | Sidebar width and unclipped labels, four roles × two languages × two themes at 1366 and 1920 px; collapsed sidebar |
| L4 Dashboard card note under its arrow at 360 px (Somali) | `app.css`: link cards reserve space for the arrow | Note text boxes against the arrow on every dashboard. This found the same overlap on the administrator, manager and staff dashboards and on the Somali customer dashboard at 1366 px; all fixed |
| L5 IMEI and serial number clipped on phone claim cards | `service.js` + `app.css`: identifiers in separate spans (same text); on phone cards the product block uses the full card width and each identifier wraps whole | Every role × two languages × 360/390/412 px; customer still sees only their own units and cannot open another customer's claim |
| L6 Truncated Somali labels in the customer's phone bottom bar | `app.js` + `i18n.js`: short labels "Dammaanado" and "La socodka"; `aria-label` and tooltip keep the full names | 360/390/412 px × two languages × two themes: no label cut off, full accessible names, contrast ≥ 4.5:1 |

**The new checks fail on the old code.** The `phase5e` group run against an
unchanged export of commit `2d01258` failed 167 of its then 741 checks,
covering all eight defects. In that scratch copy only, the dashboard wait
did not require the new announcement (the old code has none).

### Results (assistant-run)

| Suite | Result |
|---|---|
| `tests/e2e_replay.php`, headless Microsoft Edge | 1901 passed, 0 failed; 0 integrity findings; 0 PHP warnings |
| `tests/e2e_replay.php` with `E2E_BROWSER=firefox`, headless Firefox 162 (WebDriver BiDi) | 1901 passed, 0 failed; 0 integrity findings; 0 PHP warnings (see the note on one earlier Firefox run below) |
| `phase5e` group alone (both browsers) | 755 passed, 0 failed |
| `tests/frontend.html` (headless Edge) | 265 passed, 0 failed |
| `tests/keyboard_check.php` | 92 passed, 0 failed |
| `tests/print_check.php` | 28 passed, 0 failed |
| `tests/run.php` (business rules) | 124 passed, 0 failed |
| `tests/api_integration.php` (includes the Phase 5C and 5D sections) | 477 passed, 0 failed |
| `tests/data_audit.php` | 11 passed, 0 failed |
| `tests/postman_replay.php` | 133 requests, 137 tests: **136 passed, 1 skipped**, 0 failed, 0 script errors |
| `php -l` | 59 files, 0 errors |

The twelve existing E2E groups give the same counts as before the fixes
(1146 in each browser); `phase5e` adds 755. The business-rule, API, data
audit and Postman replay runs were made after the last backend change; this
phase changed no backend file.

**One Firefox run failed in a pre-existing group.** One earlier full Firefox
run on the final code had 4 failures, all in the existing `customer` group,
which this phase did not change: its first step, staff registering a fixture
warranty through the API, did not return 201, and the next checks had no
data. The group then passed 51/51 in two separate runs, and the next full
Firefox run passed 1901/1901. The cause was not identified: the check did not
record the HTTP status. Its failure message now includes the status and error
code (diagnostic text only; the assertion is unchanged). The Edge result
above was produced just before that message change.

### Postman: automated replay versus Postman Desktop

These are two different runs of the same 133-request, 137-test collection:

| | Automated replay (`tests/postman_replay.php`) | Postman Desktop run |
|---|---|---|
| Who ran it | The assistant, in this phase | The user, earlier on 24 December 2026 (recorded above) |
| Where | Headless Microsoft Edge running the collection's own test scripts against the PHP built-in server and the disposable `test` database | Postman Desktop against `127.0.0.1:8088` and `dammaanad_test` |
| Result | 136 passed, **1 skipped**, 0 failed | **137 passed, 0 skipped**, 0 failed |

The skipped test is "session cookie is HttpOnly" (request 2, "Login - local
administrator"). It reads the `Set-Cookie` response header, which browsers
never expose to scripts, so the replay cannot run it; the replay reports it
as skipped, never as passed. Postman Desktop can read the header, and there
the test ran and passed. `tests/api_integration.php` checks the same flags
(HttpOnly and SameSite=Strict) from the raw response headers; those checks
passed in this phase.

### Remaining limitations

- Tested in headless Edge and Firefox on Windows; phone widths are emulated.
  Safari, iOS and real Android devices were not tested.
- The phone product-row layout uses CSS `:has()` (Chrome/Edge 105+,
  Firefox 121+, Safari 15.4+). Older browsers keep the side-by-side label;
  the identifiers still wrap per segment, but the IMEI may break inside on
  a narrow card.
- Screen-reader announcements were checked through markup and text, not by
  listening with NVDA, JAWS or VoiceOver.
- The announcement for a module that fails to load is coded but has no
  automated check (the harness cannot force a load failure cleanly).
- If a password save for one reset link is already in flight when a second
  link is opened, it is not cancelled (aborting would not stop the server);
  its result is ignored on screen. If it succeeds, the server ends the other
  links as designed, and the newer link then shows the expired screen.
- The new Somali sentences (staff claim explanations, the rejected-claim
  wording and the two short labels) still need a native-speaker review
  (`docs/SOMALI_REVIEW.md`).

## Phase 6B verification: store catalog and inventory (24 December 2026)

Every result below was produced by the assistant on the disposable `test`
database with synthetic data only; `dammaanad_db` and `dammaanad_test` were
not used. The test helpers refuse both names.

### New integration checks (`tests/phase6b_integration.php`, run by `tests/api_integration.php`)

- **Permissions:** catalog and inventory routes for all four roles, without a
  session (401) and without a CSRF token (403), including uploads.
- **Brands and products:** creation, duplicate names, validation limits,
  slugs, specification keys, editing; the legacy product form refuses
  catalog-managed products (`CATALOG_MANAGED`).
- **Variants and prices:** exact decimal handling ("529.00" and "476.10" give
  a 10% discount), sale price not lower than the list price, zero or negative
  prices, too many decimals, duplicate SKUs, the last active variant; the
  database CHECK constraints refuse the same values when written directly.
- **Publication:** publishing an incomplete product lists what is missing;
  unpublish, archive (no DELETE route: 405), restore as draft.
- **Units and identifiers:** IMEI check digit, duplicate IMEI, duplicate serial
  number, a secondary IMEI equal to another unit's primary IMEI (and the
  reverse), and a secondary IMEI equal to the unit's own primary; the
  database refuses the same duplicates when written directly.
- **Stock:** bands derived from units (in stock, low stock, out of stock, not
  for sale) and the inventory summary; no stored counters.
- **Status changes:** every allowed and refused manual transition, the
  required reason, history rows, `returned` decided by managers only, older
  untracked units refused (`UNIT_NOT_TRACKED`), acquisition cost hidden from
  staff.
- **Workflow integration:** registering a warranty marks the unit `sold`;
  finalizing a replacement marks the replacement unit `replaced`; a unit
  under warranty cannot be returned to stock (`UNIT_UNDER_WARRANTY`).
- **Photos:** JPEG, PNG and WebP accepted and re-encoded; first photo becomes
  the main photo; a PNG with an appended script (polyglot) is re-encoded
  without it; GIF, SVG, text and oversized or undersized files refused;
  missing file; reorder, edit, replace, remove (the next photo becomes main);
  the 12-photo limit; files removed from disk. A second server without `gd`
  answers `503 IMAGE_PROCESSING_UNAVAILABLE`.
- **Concurrency:** two connections receiving the same IMEI: the second waits
  for the lock and is refused.
- **Seed tool:** dry run writes nothing; the plan applied twice (2 existing
  products reused, 45 created, nothing on the second run); fixtures applied
  twice (4 products, 5 variants, 10 units, 3 published); audit rows; the
  protected database refused with exit code 2.
- **No PHP warnings** in the server log of the Phase 6B section.

### Migration checks (`tests/phase6b_migrations.php`)

Starting from the schema and seed of commit `c0815da`: 007–009 applied twice
leave every existing row unchanged (data hash), the older units untracked,
nothing published and warranty links intact; the documented rollback for
009, 008 and 007 returns exactly the earlier schema fingerprint and data;
re-applying gives the same schema as a fresh `database/database.sql`.

### Results (final code, one sequential run)

| Suite | Result | Before Phase 6B (c0815da) |
|---|---|---|
| `php -l` | 68 files, 0 errors | 59 files |
| `tests/run.php` (business rules) | 183 passed, 0 failed | 124 |
| `tests/api_integration.php` (includes 5C, 5D, 6B and migrations) | 731 passed, 0 failed | 477 |
| `tests/frontend.html` | 291 passed in Edge 159, 291 in Firefox 162 | 265 |
| `tests/postman_replay.php` | 133 requests, 137 tests: 136 passed, 1 skipped (HttpOnly cookie not readable in a browser), 0 failed | same |
| `tests/keyboard_check.php` | 92 passed, 0 failed | 92 |
| `tests/print_check.php` | Edge 28 passed, Firefox 21 passed, 0 failed | same |
| `tests/data_audit.php` | 11 passed, 0 failed | 11 |
| `tests/e2e_replay.php`, headless Edge | 2101 passed, 0 failed; 0 integrity findings; 0 PHP warnings | 1901 |
| `tests/e2e_replay.php`, headless Firefox | 2101 passed, 0 failed; 0 integrity findings; 0 PHP warnings | 1901 |

E2E detail: the new `phase6b` group has 173 checks; the twelve earlier groups
have 1173 (1146 before: navigation checks for the two new screens in `roles`
and the confirmed account switch in `customer`); `phase5e` is unchanged at
755.

### Intermittent Firefox failure (`customer` group)

The Phase 5E note recorded one Firefox run where staff fixture registration
in the `customer` group did not return 201. A scratch script reproduced a
mechanism that explains it, against the PHP test server:

1. the customer signs in (200);
2. the test signs in as staff in the same cookie jar; `GET /me` answers 200;
3. a late request still carrying the customer's old session cookie arrives;
   it answers 401 and sends `Set-Cookie: DAMMAANADSESSID=deleted` (expired);
4. the browser drops the cookie, and the next staff request answers 401.

The runner's sign-in helpers now wait until the test frame has no requests in
progress, sign out, sign in, and confirm the account through `GET /me`; the
`customer` group checks that the staff session replaced the customer's. The
original intermittent failure was not caught again, so this is the most
likely cause rather than a proven one. The application's authentication code
was not changed (see the Phase 6C recommendations).

### Not tested here

- `gd` on the LXI hosting (locally loaded with a command-line flag only).
- Real product photos and their storage size.
- Safari, iOS and real Android devices.
- Print layout of the new catalog and inventory screens (print styles hide
  the editing tools; `tests/print_check.php` covers the earlier screens).
  Covered since the final corrections below.

## Phase 6B final corrections: verification (24–25 December 2026)

### New checks (`tests/phase6b_corrections.php`, run by `tests/api_integration.php`)

- **Mixed availability:**
  - one variant with units, another sold out: the available count, band
    `in_stock` or `low_stock` by the remaining variant's own level, and
    `someVariantsUnavailable: true`;
  - variant bands on their own thresholds;
  - the list and the product page agree;
  - the indicator clears when every variant has units again;
  - two active variants and no units: `out_of_stock`, without the indicator;
  - no active variant: `not_for_sale`, without the indicator;
  - the `low`, `partial`, `out` and `available` filters.
- **IMEI registry (migration 010), directly in SQL:**
  - cross-column duplicates refused in both directions, on insert and on
    update (error 1062);
  - a unit's own two IMEIs can be swapped;
  - a released IMEI can be reused;
  - the registry always equals the IMEIs in use;
  - two connections registering the same IMEI at the same time, one as a
    first and one as a second IMEI (and reversed): the second waits and is
    refused after the first commits, or succeeds if the first rolls back;
  - the API still answers 409 `DUPLICATE_IDENTIFIER` first.
- **Older units:**
  - roles: the list is refused to staff and customers; linking is refused
    to administrators and staff, and without the CSRF token;
  - search;
  - the status taken from history (sold, issued as replacement) or chosen by
    the manager when there is none, never a workflow status;
  - `CONFIRMATION_REQUIRED`, a missing status, `VARIANT_MISMATCH`,
    `LEGACY_STATUS_FIXED`, and `UNIT_ALREADY_TRACKED` for a second link;
  - the history event and audit entry;
  - the warranty's customer and status, and the replacement record,
    unchanged; no warranty added or removed;
  - stock changes only for the unit linked as in stock;
  - a linked unit leaves the list.
- **Sessions:**
  - a stale or made-up session cookie answers 401 with no `Set-Cookie`, and
    so does a request without a cookie;
  - a signed-in staff session survives a late request carrying an old
    cookie;
  - a known session without a user still gets an expiring cookie;
  - signing out still clears the cookie.
- **Cleanup:** the temporary TLS certificate is removed after the TLS check.
- **Migrations (`tests/phase6b_migrations.php`):**
  - 007–010 applied twice on the `c0815da` schema and data;
  - the registry holds exactly the IMEIs in use, with its three triggers;
  - the result equals a fresh `database.sql` (triggers included in the
    fingerprint);
  - the rollback (010, 009, 008, 007) restores the exact earlier schema and
    data;
  - the migrations re-apply after the rollback.

### Results (final code, one sequential run)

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

The E2E groups add:
- mixed-stock badges and filters;
- the older-unit flow for manager and administrator, with search;
- at every width and in both languages, on five Phase 6B screens: checks
  that no label is cut off, that no button, badge or identifier extends past
  its card, and that identifiers are fully visible.

The "extends past its card" check failed on the code before the CSS fix,
with the Somali "Noocyada qaar waa dhammaadeen" badge at 360 and 768 px.
In the full Edge run it then found a long synthetic serial number running
past its card in the inventory table at 360 px (Firefox wrapped it). Both
were fixed in CSS, and the full E2E suite was rerun in both browsers.

### Notes

- The final run started shortly after local midnight, so the two date fixes
  (business date instead of the UTC or PHP date) were exercised in the window
  where they matter.
- Temp folder: the `dmd*` listing before and after the final run is
  identical, and no PHP process remains.

## Phase 6B finalization: migration 010 review (25 December 2026)

The working tree was compared with the reviewed package
(`Dammaanad-Phase6B-Final-Review.zip`): the full diff was byte-identical.

Migration 010 was then reviewed and changed. The table and the triggers are
the same, so the schema is unchanged. What changed in section B:
- a conflict guard stops it before any change when an IMEI is used in both
  columns;
- triggers are created before the registry is filled;
- rows of the registry that no longer match their unit are removed, so a
  rerun repairs the registry;
- the verification compares both directions exactly.

New checks in `tests/phase6b_corrections.php` and
`tests/phase6b_migrations.php`:
- every registry comparison is exact in both directions (unit, slot and
  value), replacing the earlier count-based check;
- **Restore without triggers:** with the triggers removed, the dashboard
  reports 010 as not applied, and the API still refuses cross-column
  duplicates in both directions (inventory and the older unit screen);
- writes made meanwhile are detected (three unregistered IMEIs, one stale
  row);
- **Conflict:** an IMEI in both columns makes the rerun stop at the guard
  (error 1242) with no trigger created and the registry untouched;
- once resolved, the rerun succeeds, repairs the registry exactly and the
  database refuses duplicates again;
- **Interrupted run:** one trigger missing is reported as not applied and
  completed by a rerun; a further rerun changes nothing;
- section B order (guard, probe, then the first change) and that section B
  never writes to `product_items`.

The earlier migration would have failed the rerun case: its backfill kept
the stale row, so registering the reused IMEI would have hit a duplicate
key.

Result: `tests/api_integration.php` 816 passed, 0 failed (799 before; 17 new
checks).

## Phases 6C–6L verification: store, sales, returns and deployment package (25 December 2026)

All checks ran on the disposable `test` database with synthetic data, one
suite at a time. `dammaanad_db` and `dammaanad_test` were not used. No
external email was sent (capture transport).

### New integration checks (`tests/phase6c_commerce.php` and `tests/phase6k_deployment.php`, run by `tests/api_integration.php`)

| Section | Checks |
|---|---|
| Store settings and delivery zones (administrator), including duplicate names on rename | 19 |
| Public storefront, filters and data minimisation (stock shown as a band; no IMEI, serial, cost or supplier in public answers) | 30 |
| Quotes: server prices, stock and delivery fees | 10 |
| Customer registration and email confirmation | 23 |
| Server cart, guest cart merge, wishlist and addresses | 17 |
| Checkout, reservations, duplicates, overselling and the 3 unpaid orders limit | 26 |
| Simulated payments, including Pay at the store (409 `PAY_AT_STORE`) | 19 |
| Order statuses, hand-over and warranty activation | 28 |
| Cancellation, simulated refunds (`USE_RETURNS`, `CANCEL_TO_REFUND`, `IDEMPOTENCY_CONFLICT`) and reservation expiry | 21 |
| Point of sale, discount approval, receipt and purchase linking; store sales not cancelled or paid by the customer | 42 |
| Returns, inspection, refunds and exchanges; faulty units back on sale by managers only; a new request after a rejection | 26 |
| Sales reports | 9 |
| Authentication and role boundaries on every new endpoint | 6 |
| Simulated payments switched off | 3 |
| Store catalog seed: 47 models, verified specifications, demonstration prices, synthetic stock | 26 |
| Private settings file; production refuses an empty database name or user | 6 |
| First administrator (`cli/create_admin.php`) | 11 |
| Deployment package (`deploy/build_package.php`): checksums, layout, no private files or personal data, `install.sql` without `CREATE DATABASE` or `USE` | 8 |
| Fresh install from the package `install.sql` (imported twice), first administrator, store catalog, optional triggers equal to the migrated schema | 4 |
| Upgrade of a Phase 5E database with data through migrations 007–014, and rollback | 17 |

The `orders` command-line tool refusing the protected databases is checked
in the cancellation section.

### Other suites

- `tests/e2e_replay.php`: new group `phase6c` (205 checks): shop journey,
  filters, product page, cart, checkout with simulated payment, order and
  hand-over, customer devices, Somali and English, light and dark, 360 to
  1920 px without horizontal overflow. The store seed runs just before this
  group so earlier groups see only their own data. The overflow check now
  names the elements that extend past the screen.
- `tests/postman_replay.php`: new folder "StoreAndOrders (Phase 6C-6H)"
  with 30 requests (settings, catalog, unit reception, zones, quote with a
  changed price, checkout, simulated payment, status steps, hand-over,
  refund refused after hand-over, sales report, customer devices).
- `tests/run.php`: the email template check compares the exact list of 15
  templates in English and Somali (it counted 8 before).
- `tests/print_check.php`: new section "Order summary of an in-store sale"
  (8 checks in Edge, 6 in Firefox): a synthetic sale is paid (simulated)
  and handed over, then the staff "Print summary" is printed. It found two
  defects, both fixed: the printout showed the "Print summary" and "Back to
  orders" buttons, and it had no order number.
- `tests/keyboard_check.php` (no new checks): 5 bell checks failed because
  headless Edge stopped passing arrow keys to the page once the dashboard
  Tab loop had moved focus past the end of the page. A probe showed that
  the keys never reached the page and that the bell works in a fresh
  session; `tests/cdp.php` now sends arrow keys the way it already sent Home
  and End.
- `tests/e2e_replay.php`: the total line now lists groups without a result
  (one Firefox run lost two groups at browser start-up while printing "0
  failed"; its exit code was already 1), and a browser that fails to start
  is started again once, with a note in the log.
- `tests/e2e_runner.html`: when "chart fills its card" fails, the detail
  now says whether the chart redraws within 30 more seconds (diagnosis
  only; the check is unchanged).

### Results (final code, one sequential run)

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
| `tests/e2e_replay.php`, headless Edge | 2627 passed, 1 failed (`1920px chart fills its card`: the intermittent headless-Edge timing failure explained in [API_TESTS.md](API_TESTS.md)); 0 integrity findings; 0 PHP warnings (2343 before; new group `phase6c`: 205) |
| `tests/e2e_replay.php`, headless Firefox | 2628 passed, 0 failed; 0 integrity findings; 0 PHP warnings |


### Intermittent Edge failure: "chart fills its card"

The final full Edge run had one failure: `1920px chart fills its card`
(group `responsive`). This check has been intermittent in headless Edge
since Phase 5 (see "Chart width check" in `AI_LOG.md`). On 25 December the
group ran seven times in Edge: four passed, three failed (at 1366 px or
1920 px). With the new diagnosis, the failing run showed no rendering frames
during the whole 20 s wait (`rAF false`), and the chart redrew 0.1 s after
the check. The dashboard's resize code is not at fault: the browser drew no
frame in which it could run. The check passed in all three Firefox runs. It
was not loosened. RC2 found and corrected the cause; see "RC2 verification" below.

### Not tested here

- The LXI hosting itself: SMTP, cron, the `TRIGGER` privilege and PHP 8.4
  were not exercised (nothing was deployed).
- Safari, iOS and Android browsers, real phones and screen readers.
- Real email delivery (capture transport only).

## RC2 verification: final audit and corrections (25 December 2026)

All runs used the disposable `test` database and synthetic data, one suite at
a time, on the final code. `dammaanad_db` and `dammaanad_test` were not
written to; their last-change times were the same before and after.

| Check | Before RC2 | RC2 (final) |
|---|---|---|
| `php -l` | 84 files, 0 errors | 88 files, 0 errors |
| `tests/run.php` | 183 passed | 183 passed, 0 failed, 0 skipped |
| `tests/api_integration.php` | 1156 passed | 1199 passed, 0 failed |
| `tests/frontend.html` | 300 in Edge and in Firefox | 313 passed in Edge, 313 in Firefox, 0 failed |
| `tests/postman_replay.php` | 169 passed, 1 skipped | 163 requests, 170 tests: 169 passed, 1 skipped, 0 failed |
| `tests/keyboard_check.php` | 92 passed | 92 passed, 0 failed |
| `tests/print_check.php` | Edge 50, Firefox 36 | Edge 51, Firefox 37 passed, 0 failed |
| `tests/data_audit.php` | 11 passed | 11 passed, 0 failed |
| `tests/e2e_replay.php`, headless Edge | 2627 passed, 1 failed (chart) | 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; data audit after the run: 0 findings) |
| `tests/e2e_replay.php`, headless Firefox | 2628 passed | 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; data audit after the run: 0 findings) |
| Responsive group, Edge, 10 runs in a row | 4 of 7 runs passed before the fix | 10 of 10 passed (402 checks each, 8 chart checks each) |
| Responsive group, Firefox, 3 runs in a row | passed | 3 of 3 passed (402 checks each) |
| Deployment package audit (isolated copy laid out as `workspace/dammaanad` + `workspace/public_html`) | not run | 31 passed, 0 failed (run on the delivered RC2 deployment archive; it holds the same files as a fresh build) |
| Pickup wording and screenshots, 360 to 1920 px, Somali and English | not run | 36 passed, 0 failed |

The last code change was the built-in delivery note (owner's pickup wording), with its
regression check. The full Firefox E2E run started after it; the full integration suite
(1199/0) and the Edge storefront group (213/0) were run again after it. The other suites
ran just before it; none of them reads that text.

**New automated checks:**
- `tests/rc2_operations.php`, included in the integration suite:
  - every mutating command-line tool refuses the protected databases;
  - bounded email delivery against a local SMTP test server (`tests/smtp_fixture.php`): authentication, STARTTLS refused when not offered, self-signed certificates refused, temporary failure, slow server, hang after DATA, run budget, killed run, unique event key, the per-message limit kept below the run budgets;
  - production email settings for the LXI values;
  - the `cli/cron.php` dispatcher;
  - security corrections: sign-in is JSON only, and an administrator's email change needs a new confirmation.
- Other suites:
  - `phase6c_commerce.php`: at most 10 devices held online (`TOO_MANY_UNITS_HELD`); `?status=closed` lists the finished returns; the confirmation email has no typed name.
  - `api_integration.php` (Throttling): an address without an account is throttled like an existing one.
  - `print_check.php`: the printed order summary lists each device with its IMEI, serial number, warranty reference and dates.
  - `frontend.html`: 13 chart lifecycle checks.
  - `e2e_runner.html`: "chart fills its card as soon as it is drawn", and 1024 px in the catalog, inventory and storefront layout sweeps.

**Failures found during RC2 and how they were resolved (no reruns until a pass):**
1. *Production never falls back to local capture.* After the new rule that production SMTP must authenticate, this older test's "complete" production settings had no sign-in. The test data now includes a synthetic mailbox sign-in. Its assertion is unchanged, and the refusal without a sign-in is tested in `rc2_operations.php`.
2. *A run killed while sending leaves the row claimed*, which caused the next check to fail too. This was a real defect. With `MAIL_MESSAGE_TIME_LIMIT` equal to the outbox budget (30 s and 30 s), the outbox never started a message, so no email would ever be sent. The limit is now kept 5 s below both budgets, the outbox budget's minimum is 10 s, and `check_config.php` warns when it lowers the configured value. There is a new regression check.
3. The screenshot script (a scratch tool, not a repository test) first read the checkout before its summary had loaded. It now waits for the rendered summary and an enabled button. The pages were correct in both runs (see the screenshots).
4. The package audit (a scratch tool) first flagged two comment lines in `install.sql` that *say* there is no `CREATE DATABASE`, and two harmless `/lab3/` strings: the never-served private copy of `api/.htaccess`, and a fallback in `web/index.php`. The audit now ignores SQL comments and names those two known strings exactly.

**Chart fix (root cause).**
- **Cause.** The chart was drawn at a 640 px fallback and widened only by a `ResizeObserver` callback, which needs a rendered frame. Headless Edge under virtual time sometimes rendered no frame during the whole wait.
- **Fix.** The chart is now a `<chart-frame>` element that measures itself synchronously when attached, checks again in a microtask, then observes resizes. Hidden cards are drawn when shown, and the observer is disconnected when the element is removed.
- **Results.** Edge: 10 consecutive runs, all passed (402 checks, 8 chart checks each; 116 to 139 s per run). Firefox: 3 consecutive runs, all passed. The check was not loosened.

**Not tested here:** the LXI hosting itself, including sending email through `mail.lxi.be`, the dispatcher as a scheduled task there, the `TRIGGER` privilege, and the visitor address seen behind the hosting's proxy. Also not tested: PHP 8.3/8.4 (the local runs used 8.2.12), Safari, iOS, Android, screen readers and real email clients.

## RC3 verification: visual polish, MariaDB 10.11 and the update from RC2 (25 December 2026)

All runs used disposable databases and synthetic data, one suite at a time,
on the final code:
- the local `test` database on MariaDB 10.4.32;
- for the compatibility runs, a separate MariaDB 10.11.14 server started only for these tests.

`dammaanad_db` and `dammaanad_test` were not written to (same last-change
times before and after). The live site and its database were never contacted.

| Check | RC2 | RC3 (final) |
|---|---|---|
| `php -l` | 88 files, 0 errors | 89 files, 0 errors |
| `tests/run.php` | 183 passed | 184 passed, 0 failed, 0 skipped |
| `tests/api_integration.php`, MariaDB 10.4.32 | 1199 passed | 1220 passed, 0 failed |
| `tests/api_integration.php`, MariaDB 10.11.14 | not run | 1206 passed, 0 failed; 1 section skipped by design: 10.11 refuses the RC2 keys, so the RC2 database that 015 converts cannot exist there (those checks run on 10.4) |
| `tests/frontend.html` | 313 in Edge and in Firefox | Edge 321 passed, 0 failed; Firefox 321 passed, 0 failed |
| `tests/postman_replay.php` | 169 passed, 1 skipped | 163 requests, 170 tests: 169 passed, 1 skipped, 0 failed |
| `tests/keyboard_check.php` | 92 passed | 92 passed, 0 failed |
| `tests/print_check.php` | Edge 51, Firefox 37 | Edge 51 passed, 0 failed; Firefox 37 passed, 0 failed |
| `tests/data_audit.php` | 11 passed | 11 passed, 0 failed |
| `tests/e2e_replay.php`, headless Edge | 2680 passed | 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data audit after the run: 0 findings) |
| `tests/e2e_replay.php`, headless Firefox | 2680 passed | 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data audit after the run: 0 findings) |
| `tests/storefront_visual_check.php` (new), Edge | — | 94 passed, 0 failed |
| `tests/storefront_visual_check.php` (new), Firefox | — | 91 passed, 0 failed, 1 skipped (media emulation, Edge only) |
| MariaDB 10.11 SQL checks (scratch tool: install scripts, 015, the 007–015 path, errors) | — | 14 passed, 0 failed |
| RC2 to RC3 update on a copy of the RC2 hosting layout, MariaDB 10.11.14 (scratch tool) | — | 24 passed, 0 failed |
| Deployment package audit, isolated hosting layout (scratch tool) | 31 passed | 35 passed, 0 failed |
| Screenshots, 390 to 1920 px, Somali and English, light and dark (scratch tool) | — (RC2's 36 checks were a different tool: pickup wording and screenshots) | 18 passed, 0 failed |

**New automated checks:**
- `tests/storefront_visual_check.php` (new; Edge, or Firefox with `VISUAL_BROWSER=firefox`):
  - the shop at 320, 360, 390, 412, 768, 1024, 1366, 1440 and 1920 px, in Somali and English, light and dark: no sideways overflow, no script errors, no missing image or file, the logo and footer in place, the WhatsApp button never covering the footer links;
  - the owner's labels, and every footer link opening a real page;
  - the WhatsApp button: hidden without a number and with a local number, a `wa.me` link with the greeting when valid, the product line on product pages, no customer data in the message, and no button on the cart, checkout and account pages;
  - motion: the footer animation pauses off screen, the pause button works and is remembered, nothing is hidden without JavaScript, and in Edge also reduced motion and print;
  - the phone menu at 390 and 768 px: opens, closes and spans the width;
  - the dashboard chart at 1920 px;
  - the email header in the captured confirmation email, fitting 320 and 600 px.
- `tests/frontend.html`: `whatsappChatUrl` and `whatsappMessage`: valid numbers, separators, refused numbers, 8 and 15 digits, both greetings, the product line in both languages, and no product slug.
- `tests/phase6c_commerce.php`: a local number (061…) is saved, but the API gives no WhatsApp link for it.
- `tests/run.php`: the brand header in the HTML and text parts of an email.
- `tests/phase6b_migrations.php`: migration 015 on the RC2 schema (commit `03036c0`) with data:
  - exactly the nine keys are found;
  - applied twice, no row changes, and the result equals a fresh install;
  - an identifier change is refused;
  - the rollback and a reapply;
  - on servers that refuse the RC2 definitions, the section is skipped with the reason.
- `tests/api_integration.php`: 15 migration files; neither `database.sql` nor the package's `install.sql` holds a key MariaDB 10.11 refuses.
- `tests/phase6k_deployment.php`: `set-permissions.sh` in the package:
  - static checks: LF, no 0777, no `chown`, no recursive `chmod`;
  - with a POSIX shell (Git for Windows' sh here): `sh -n`, a dry run that changes nothing and finds every listed file, `--apply` writing a restore script that names package paths only, and an unknown option refused.
- `tests/support.php`:
  - the schema fingerprint now also compares foreign key rules and columns, CHECK clauses and generated expressions;
  - `foreignKeyActionConflicts()` (static check), `serverRefusesCascadeOnCheckedColumns()` (runtime probe) and `historicalSchemaForServer()`, which loads historical schemas on a server that refuses their old definitions.

**Failures found during RC3 and how they were resolved (no reruns until a pass):**
1. *A real RC3 regression, found in the screenshot review.* At 920 px and below, the open phone menu was narrow and centred: its links started 117 px from the edge at 390 px. Making the menu a grid (for the smooth opening) left the wide-screen `margin: 0 auto` on its list, and auto margins stop a grid item from stretching. Fixed with `margin-inline: 0`. The new check measures the list against the menu; a probe showed it fails with the old rule and passes with the fix, at 390 and 768 px. The first full suite run was stopped after `run.php` (184/0) when this was found, so every suite ran again on the final code.
2. *The dashboard status of 015 (found in a review of the RC3 code).* It counted only keys that still cascade. On a database where none of the nine keys exists it therefore reported 015 as installed. A probe compared the old query with the fixed one on four schemas:
   - on an empty database the old query said "installed", wrongly;
   - on the Lab 05, Phase 5E and RC2 schemas it was already right, because the two keys of `replacements` exist there and cascade.

   The status now needs all nine keys to exist and to use `RESTRICT`. `phase6b_migrations.php` checks it directly: not installed on RC2, installed after 015, not installed after the rollback, not installed without the keys, installed on a fresh install. `api_integration.php` checks that the dashboard reports it as not installed on the unmigrated schema. The second full suite run was stopped during the integration suite for this fix, and every suite ran again.
3. *Migration 015, first draft.* Dropping and re-adding a key of the same name in one `ALTER TABLE` fails on MariaDB 10.4 (errno 121). Now two steps: a conditional drop, then an add with `IF NOT EXISTS`.
4. *`phase6b_migrations.php`.* The list of nine rules came back in collation order, not byte order (a test defect). It is now sorted in PHP.
5. *`set-permissions.sh`* was very slow under Git for Windows, because it started processes for every file. It now reads all modes with one `stat` and changes them with one `chmod` per mode.
6. *`storefront_visual_check.php`, while it was being written:*
   - "WhatsApp button covers the QR link" at 390 and 412 px in English: the page was still growing (lazy images) when the test scrolled to the bottom. It now scrolls until the bottom is stable; the geometry was correct;
   - a fragment-only navigation never fired a load event;
   - the sign-in and verification pages were judged by a shop-only condition;
   - the confirmation email was read before it was written: the API answers 202 first and sends afterwards.

   Each was a test defect; the assertions were not loosened.
7. *Scratch tools.*
   - The update test expected 201 from registration; the API answers 202.
   - A label in the 10.11 checks claimed "10.5+", an unverified version. It now names 10.11.
   - The screenshot tool caught the phone footer with the sticky header and the skip link in the middle of the picture. A tall capture in headless Edge draws fixed elements at their place in the viewport. The full footer is now captured with the window as tall as the page, plus a separate phone-size view.
   - The WhatsApp tooltip was captured half faded, although the page already reported it fully shown. Headless Edge runs the fade on its own frames, so the picture caught it in the middle. For that one picture the tool now turns the fade off and checks the tooltip is fully shown first. The page itself is unchanged.

**MariaDB 10.11 evidence:**
- [DATABASE_DESIGN.md](DATABASE_DESIGN.md#mariadb-1011-compatibility-rc3-migration-015);
- the RC3 review archive, `02-DATABASE-COMPATIBILITY-REPORT.md`.

**Not tested here:**
- the LXI hosting and the live database, including the update itself;
- real file modes after `set-permissions.sh` (NTFS shows no change);
- PHP 8.3 and 8.4 (the local runs used 8.2.12);
- Safari, iOS and Android;
- screen readers, real email clients and the WhatsApp app;
- "reduce motion" in Firefox (its automation cannot emulate it).

## RC4 verification: product photos, account menu and light theme (28 December 2026)

This section gives the results of the first RC4 build. A photo review then
replaced two photos and extended `cli/catalog_images.php`; the results after
it are in [the next section](#rc4-photo-review-thinkpad-t14-and-macbook-pro-m1-pro-2829-december-2026).

All runs used disposable databases and synthetic data, one suite at a time,
on the code of the first RC4 build. They ran on a separate MariaDB 10.11.14 server (the
hosting's version), which was started only for these tests. The local
MariaDB 10.4.32 was not started for RC4. RC4 changes no table, column or key.

`dammaanad_db` and `dammaanad_test` were not written to: no file in their
folders changed after 24 December 2026. The live site and its database were
never contacted. No real email was sent and no real payment was processed.

| Check | RC3 | RC4, first build |
|---|---|---|
| `php -l` | 89 files, 0 errors | 92 files, 0 errors |
| `tests/run.php` | 184 passed | 184 passed, 0 failed, 0 skipped |
| `tests/api_integration.php`, MariaDB 10.11.14 | 1206 passed | 1206 passed, 0 failed; the same section skipped by design as in RC3 (10.11 refuses the RC2 keys, so the RC2 database that 015 converts cannot exist there) |
| `tests/frontend.html` | 321 in Edge and in Firefox | Edge 337 passed, 0 failed; Firefox 337 passed, 0 failed |
| `tests/postman_replay.php` | 169 passed, 1 skipped | 163 requests, 170 tests: 169 passed, 1 skipped, 0 failed |
| `tests/keyboard_check.php` | 92 passed | 92 passed, 0 failed |
| `tests/print_check.php` | Edge 51, Firefox 37 | Edge 51 passed, 0 failed; Firefox 37 passed, 0 failed |
| `tests/data_audit.php` | 11 passed | 11 passed, 0 failed |
| `tests/e2e_replay.php`, headless Edge | 2680 passed | 2685 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data audit after the run: 0 findings) |
| `tests/e2e_replay.php`, headless Firefox | 2680 passed | 2685 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data audit after the run: 0 findings). The first full run had one group without a result; see failure 4 below |
| `tests/storefront_visual_check.php` | Edge 94, Firefox 91 (+1 skipped) | Edge 94 passed, 0 failed; Firefox 91 passed, 0 failed, 1 skipped (media emulation, Edge only) |
| `tests/rc4_ui_check.php` (new), Edge / Firefox | — | Edge 98 passed, 0 failed; Firefox 98 passed, 0 failed |
| `tests/rc4_catalog_images.php` (new) | — | 20 passed, 0 failed |
| Deployment package audit, isolated hosting layout (scratch tool) | 35 passed | 37 passed, 0 failed (the RC3 checks with 35 photos, plus the photo tool run from the package) |
| RC3 to RC4 update on a copy of the RC3 hosting layout, MariaDB 10.11.14 (scratch tool) | 24 passed (RC2 to RC3) | 31 passed, 0 failed (no SQL; the photo step; permissions dry run; rollback of the photos, then the files) |
| Before and after screenshots, 15 views, Edge and Firefox (scratch tool) | — | before: Edge 25 passed, Firefox 25 passed (23 pictures each); after: Edge 26 passed, 0 failed, Firefox 26 passed, 0 failed (24 pictures each) |

**New automated checks:**
- `tests/rc4_ui_check.php` (new). It runs in Edge, or in Firefox with `RC4_BROWSER=firefox`. Its setup goes through the API: a simulated paid order, handed over; a claim with a repair; a claim with a replacement; and a second cart.
  - **Photos, through the API:**
    - for each of the 35 products with a reviewed photo, the catalogue serves exactly that file (same bytes, photo and thumbnail), and the other 12 get no picture;
    - these responses carry the right thumbnail, or `null` for the model without a photo: cart, warranties, devices, claims, repairs, replacements (list and detail), orders (`firstProductId`), staff products and staff warranties.
  - **Photos, on screen:** each screen shows the photo of its own product (by SKU), served as WebP, never broken, and the drawing only for a model without a photo. Each picture must also be shown whole: `object-fit: contain`, and the rectangle where the picture is actually drawn lies inside every frame that clips it (`overflow: hidden`). The screens:
    - shop listings (every page of both categories), product page (also at 390 px), the shop at 390 px, product without a photo, comparison, cart and checkout;
    - customer: my warranties, my devices, my orders, claim tracking, repairs, replacements, order details and dashboard;
    - staff: warranty lookup, claims, repairs, replacements, orders, products, point of sale and the admin catalogue;
    - dark mode.
  - **Theme:**
    - the first visit is light, with the system set to dark, on home, sign-in, warranty check and the shop, and nothing is saved;
    - dark applies at once from the toggle, survives a reload with no light flash (checked when the body is created) and is kept after signing out and in;
    - Settings lists Light before Dark, and the toggle and Settings stay in step.
  - **Account menu (administrator, manager, staff, customer; English and Somali):** avatar, full name and role, then exactly *My profile*, *Settings* and *Sign out*. There is no *Change password* entry and no email address. The menu also fits a 390 px screen.
  - **Password:**
    - the profile has no password form;
    - old `profile#change-password` links open *Settings* at the security section;
    - *Settings › Security* has Current, New and Confirm new password, and an *Update password* button;
    - weak, mismatched and wrong-current passwords are refused;
    - a valid change works: the new password signs in and the old one fails;
    - the Somali labels are checked, and the form fits at 390 px.
  - **Mandatory change after a reset:** the account can open only the change form, *Settings* sends it back there, and after the change the flag is cleared.
- `tests/rc4_catalog_images.php` (new) tests `cli/catalog_images.php` on an RC3-like database:
  - `status`, a dry run, and `add --apply`: a journal is written, primaries are set only where a product had none, the bytes are correct, and every other table is unchanged (`CHECKSUM TABLE`);
  - a second `add` changes nothing, and an existing journal is refused;
  - `rollback`: a journal from another database or another image folder is refused; the dry run changes nothing; the apply restores the earlier state exactly, promoting a later photo when needed; a second rollback skips everything;
  - the protected databases are refused.
- `tests/frontend.html`: 16 new checks:
  - the photo URL from each record shape;
  - `productImage` with and without a photo, and the fallback when a photo fails to load;
  - the store's `productImage` with strings and objects;
  - light on the first visit with a dark operating system;
  - dark applied, saved and announced to Settings;
  - saved choices kept;
  - the theme code no longer reads the operating system's colour scheme.
- `tests/e2e_replay.php` (runner):
  - the account menu has three items, the avatar initials and the role;
  - the profile has no password form;
  - the password change runs in *Settings › Security*;
  - an old `#change-password` link opens *Settings*;
  - signing out works from *Settings*.
- `tests/api_integration.php` and `tests/phase6k_deployment.php` take the photo count from the manifest (35; RC3 had 32). `tests/rc2_operations.php` checks that `catalog_images.php add --apply` refuses the protected databases.

**Failures found during RC4 and how they were resolved (no reruns until a pass):**
1. *A real defect from RC3, found in the screenshot review.* The product page cut off portrait photos at the bottom of its square frame. The Galaxy S23 showed only its upper half. 23 of the 35 photos are portrait. The frame is a grid square with `overflow: hidden`. Its single row grew to the photo's own height, and `height: 100%` then followed that row, not the square. The frame now has one fixed square cell (`grid-template: minmax(0, 1fr) / minmax(0, 1fr)`, and `min-height: 0` on the picture, as the shop cards already had).

   The RC4 check had passed, because it tested `object-fit` but not the drawn size. It now measures every picture against the frames that clip it. With the old rule this measurement failed in Edge, at 1440 and at 390 px ("drawn 532x1045 … in store-gallery-stage 580x580"); with the fix it passes in Edge and Firefox. No other frame failed it.

   Every browser suite, the packages, the package audit, the update test and the after-screenshots were run again after this fix. The PHP-only suites do not load the style sheets. The earlier runs and pictures are kept in the review archive.
2. *A real gap, found by the new check.* Checkout listed the order lines without any picture. Each line now shows its product photo (or the drawing) in a 48 px frame with `object-fit: contain` (`store-checkout.js`, `store.css`).
3. *`catalog_images.php rollback`, found in a review of the new tool before its test was written.* Rollback did not compare the image folder recorded in the journal with the current `PRODUCT_IMAGE_DIR`. It now refuses a journal written for another folder, as it already did for another database, and `tests/rc4_catalog_images.php` covers this.
4. *Firefox E2E, first full run: the `responsive` group gave no result.* One browser call did not answer within 60 seconds ("Timed out waiting for the browser."). The other 14 groups passed (2283 passed, 0 failed). The same group then passed on its own (402 passed, 0 failed, 100 s). Two later full runs passed, each with 2685 passed, 0 failed and all 15 groups; the second ran on the final code, after the gallery fix. The group itself is unchanged in RC4: staff pages at eight widths, in light and dark. No cause was found, so this is recorded as an unexplained intermittent timeout, not as fixed. Both logs are in the RC4 review archive.
5. *`tests/frontend.html`, while the new checks were added.* The new checks declared a `const` name the page's inline script already had, so the script stopped before reporting. This was a test defect.
6. *`tests/rc4_ui_check.php`, while it was being written.* These were test defects; no assertion was loosened:
   - a wrong column name in a setup query;
   - repairs were counted across the seed data instead of by claim;
   - cart lines carry the variant's SKU, so they are matched by product id;
   - a `null` image was treated as a missing field;
   - the Somali label of the theme radio was not allowed for;
   - a fragment-only navigation fires no load event;
   - the forced-change form was read before it was drawn;
   - an empty `src` was parsed as a URL;
   - staff screens also list seed records (whose products have no photo);
   - staff orders open on the "open" filter;
   - Firefox had not loaded lazy pictures yet when the dark-mode frame was measured.
7. *Scratch tools.*
   - The adapted update test first failed to patch, because a pattern occurred twice.
   - The update test read the photo tool's plain output with patterns that expected LF line ends. PHP on Windows writes CRLF, and the hosting writes LF. The tool's output was correct; the patterns now accept both.
   - The screenshot tool's staff orders view opened on the default "open" filter and showed no orders. The after views now show every status.
   - Openverse refused many photo searches with "too many requests". The models it could not search are named in `IMAGE_CREDITS.md`.

**Not tested here:**
- the LXI hosting and the live database, including the update and the photo step there;
- MariaDB 10.4 for RC4 (no schema change);
- PHP 8.3 and 8.4 (the local runs used 8.2.12);
- Safari, iOS and Android, real phones and screen readers;
- a native speaker's review of the new Somali texts.

## RC4 photo review: ThinkPad T14 and MacBook Pro M1 Pro (28–29 December 2026)

A review of the first RC4 build found that the ThinkPad T14 photo shows the
Gen 2 AMD (the shop sells the Gen 2 Intel) and that the first RC4 MacBook Pro
M1 Pro photo does not show its chip. Both photos were replaced and listed as
withdrawn in `manifest.json`. `cli/catalog_images.php` now also retires
withdrawn photos on an existing database, and restores them on rollback. The
evidence and sources are in [IMAGE_CREDITS.md](IMAGE_CREDITS.md) ("RC4 photo
review"). The results in the section above are those of the first RC4 build;
this section gives the results on the code and photos after the review.

All runs used disposable databases and synthetic data, one suite at a time, on
the separate MariaDB 10.11.14 test server. `dammaanad_db` and `dammaanad_test`
were not written to, and the live site and its database were never contacted.

**What the tests check for the photo review:**
- `tests/rc4_catalog_images.php` builds an RC3-like database. The RC3 T14
  photo (withdrawn) is the main photo, with a store photo beside it. A store
  photo is the MacBook Air M4's main photo. The first RC4 M1 Pro photo
  (withdrawn) is the main photo, with a store photo beside it and its
  replacement already stored but not as the main photo. In that edge case
  "add" skips the stored photo, so the retired main photo has no replacement
  in the run. It then checks:
  - `status`, and that a dry run (also with `--sku`) changes nothing;
  - an existing journal name is refused;
  - `add --apply`:
    - adds exactly the missing manifest photos;
    - retires exactly the two withdrawn rows, by their stored names, on their
      own products;
    - makes the replacement the main photo where the retired one was;
    - promotes the next photo (the store photo) where the run adds no
      replacement;
    - leaves every store photo and every other row and table untouched, and
      keeps the retired files;
  - a second `add` changes nothing;
  - `rollback`, as a dry run and then with `--apply`, removes the added rows
    and files. It restores the retired rows with their ids and main-photo
    flags, and gives the promoted photo its old place, so the database is
    exactly as before. A second rollback changes nothing;
  - a second update cycle: rollback keeps a main photo the store chose after
    the update (reported as `restoredNotPrimary`), and skips a retired photo
    whose files are gone;
  - journals for another database or image folder are refused, and the
    protected databases are refused before connecting.
- `tests/rc4_ui_check.php` checks that the catalogue API serves no withdrawn
  photo for any product, and that the T14 and M1 Pro cards serve exactly the
  reviewed files (same name derived from the bytes; manifest sources
  "ThinkPad T14.jpg" and "Apple Macbook Pro 14" 2021 - Back cover.png"). Its
  existing checks also cover these two photos: same bytes from the API, the
  right product on every screen, and drawn whole.
- `tests/api_integration.php` and `tests/phase6k_deployment.php` take the
  number of photos from the manifest (35).

| Check | RC4, first build | RC4 after the photo review (final) |
|---|---|---|
| `php -l` | 92 files, 0 errors | 92 files, 0 errors |
| `tests/run.php` | 184 passed | 184 passed, 0 failed, 0 skipped |
| `tests/api_integration.php`, MariaDB 10.11.14 | 1206 passed | 1206 passed, 0 failed; the same section skipped by design as in RC3 |
| `tests/frontend.html` | Edge 337, Firefox 337 | Edge 337 passed, 0 failed; Firefox 337 passed, 0 failed |
| `tests/postman_replay.php` | 169 passed, 1 skipped | 163 requests, 170 tests: 169 passed, 1 skipped, 0 failed |
| `tests/keyboard_check.php` | 92 passed | 92 passed, 0 failed |
| `tests/print_check.php` | Edge 51, Firefox 37 | Edge 51 passed, 0 failed; Firefox 37 passed, 0 failed |
| `tests/data_audit.php` | 11 passed | 11 passed, 0 failed |
| `tests/e2e_replay.php`, headless Edge | 2685 passed | 2685 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data integrity after the run: 0 findings) |
| `tests/e2e_replay.php`, headless Firefox | 2685 passed | 2685 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data integrity after the run: 0 findings) |
| `tests/storefront_visual_check.php` | Edge 94, Firefox 91 (+1 skipped) | Edge 94 passed, 0 failed; Firefox 91 passed, 0 failed, 1 skipped (media emulation, Edge only) |
| `tests/rc4_ui_check.php`, Edge / Firefox | 98 / 98 passed | Edge 99 passed, 0 failed; Firefox 99 passed, 0 failed (one new check: the withdrawn photos, T14 and M1 Pro) |
| `tests/rc4_catalog_images.php` | 20 passed | 28 passed, 0 failed |
| Deployment package audit, isolated hosting layout (scratch tool) | 37 passed | 37 passed, 0 failed (292 files, 35 photos; the photo tool run from the package: 35 stored, nothing to add or retire, 12 models without a photo) |
| RC3 to RC4 update on a copy of the RC3 hosting layout, MariaDB 10.11.14 (scratch tool) | 31 passed | 32 passed, 0 failed (no SQL; status: 4 photos to add and the RC3 T14 photo to retire; `add --apply`: added 4, retired 1, only `product_images` changed (+4 −1 rows), every earlier upload untouched, including the retired photo's files; the T14 shows the Gen 2 Intel photo and the M1 Pro its reviewed photo; rollback: the four rows and eight copied files removed, the RC3 T14 row back; then the files rolled back to RC3) |
| Before and after screenshots, 15 views (scratch tool) | after: Edge 26, Firefox 26 | after, taken again: Edge 26 passed, 0 failed; Firefox 26 passed, 0 failed (24 pictures each) |
| Photo review screenshots, 17 views in light and dark plus the T14 page in Somali (scratch tool) | — | before (first RC4 build): Edge 38 passed, Firefox 38 passed, 0 failed (35 pictures each); after: Edge 38 passed, Firefox 38 passed, 0 failed (35 pictures each) |

**Ordering of the runs:** the suites ran one at a time from 23:29 on 28 December to 01:44 on
29 December 2026. After the first full run the manifest's text changed: the
T14 alt texts and notes, and the reasons for the models without a photo. No
photo, file or code changed. Every suite that reads the manifest or loads the
catalogue from it was then run again: API integration (which includes the
Phase 6B, 6C and 6K and RC2 checks), E2E, the storefront visual check, the
RC4 UI check and the photo update test. The table shows the rerun; the first
run gave the same counts. `tests/run.php`, `tests/frontend.html`, Postman, the
keyboard and print checks and the data audit do not read the manifest. Their
results come from the first run, on the same code. The photo review
screenshots were taken before the text change, which does not change what the
pages show. The deployment and update archives were built, audited and tested
after it.

**Not tested here:** the update and the photo step on the LXI hosting; a
native speaker's review of the new Somali alt texts.
