# Dammaanad Lab 05 — API Setup and Test Procedures

## Status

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
and customer roles, plus a separate disposable role-test user. Generate a
`PASSWORD_DEFAULT` hash locally using the
installed PHP 8.2 `password_hash()` function; enter the password privately
and never write it or its hash into source control or the collection. In
phpMyAdmin, insert new users using the existing role IDs and unique emails:

- `api.admin.local@example.test`
- `api.manager.local@example.test`
- `api.staff.local@example.test`
- `api.customer.local@example.test`
- `api.role-test.local@example.test` (initial role: customer)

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
SELECT r.id, 'Local API Administrator', 'api.admin.local@example.test', '<LOCAL_HASH>', 1
FROM roles r WHERE r.name = 'administrator'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'api.admin.local@example.test');

INSERT INTO users (role_id, full_name, email, password_hash, is_active)
SELECT r.id, 'Local API Manager', 'api.manager.local@example.test', '<LOCAL_HASH>', 1
FROM roles r WHERE r.name = 'manager'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'api.manager.local@example.test');

INSERT INTO users (role_id, full_name, email, password_hash, is_active)
SELECT r.id, 'Local API Staff', 'api.staff.local@example.test', '<LOCAL_HASH>', 1
FROM roles r WHERE r.name = 'staff'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'api.staff.local@example.test');

INSERT INTO users (role_id, full_name, email, password_hash, is_active)
SELECT r.id, 'Local API Customer', 'api.customer.local@example.test', '<LOCAL_HASH>', 1
FROM roles r WHERE r.name = 'customer'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'api.customer.local@example.test');

INSERT INTO users (role_id, full_name, email, password_hash, is_active)
SELECT r.id, 'Disposable API Role Test', 'api.role-test.local@example.test', '<LOCAL_HASH>', 1
FROM roles r WHERE r.name = 'customer'
  AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'api.role-test.local@example.test');

INSERT INTO customers (user_id, full_name, email)
SELECT u.id, 'Local API Customer', 'api.customer.local@example.test'
FROM users u
WHERE u.email = 'api.customer.local@example.test'
  AND NOT EXISTS (SELECT 1 FROM customers c WHERE c.user_id = u.id);
```

After creating the disposable user, look up its ID with a read-only query
such as `SELECT id FROM users WHERE email = 'api.role-test.local@example.test';`
and set the collection's `testUserId`; set `testRoleId` to an existing role
ID and `testUserPassword` privately. The assignment/revocation Postman
requests change only that disposable user.

## API endpoint inventory

There are **34 HTTP method/route operations** in the local router:

| Controller / group | Operations |
|---|---|
| Health | `GET /health` |
| Auth | `POST /auth/session`, `DELETE /auth/session`, `GET /me` |
| User | `GET /roles`, `PUT /users/{id}/role`, `DELETE /users/{id}/role` |
| Customer | `GET/POST /customers`, `GET/PUT/PATCH /customers/{id}` |
| Product | `GET/POST /products`, `GET/PUT/PATCH /products/{id}`, `POST /products/{id}/items` |
| Warranty | `GET/POST /warranties`, `GET /warranties/{id}`, `POST /warranties/{id}/claims`, `POST /warranties/{id}/revoke`, `POST /verification/qr` |
| Claim | `GET /claims`, `GET /claims/{id}`, `POST /claims/{id}/decision` |
| Repair | `POST /claims/{id}/repairs`, `PATCH /repairs/{id}` |
| Replacement | `POST /claims/{id}/replacements`, `POST /replacements/{id}/decision`, `POST /replacements/{id}/finalize` |
| Report | `GET /reports/warranties` |
| Dashboard | `GET /dashboard` |

`PUT` replaces all supported customer/product fields; `PATCH` changes only
provided fields. Physical delete operations are intentionally absent to
preserve warranty and audit history. Unsupported methods on recognized routes
return 405. Unknown routes return 404.

## Authorization proposal implemented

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

Run folders in order:

1. Health, Auth, User
2. Customer
3. Product, ProductItem
4. Warranty
5. Claim, Repair, Replacement
6. Report, Dashboard
7. WarrantyRevocationController (run last so the dedicated warranty remains
   available to claim and replacement tests; includes a post-revocation
   roleless-user access check)

Requests that create records use fresh values and save resulting IDs as
collection variables. The API has no hard-delete route, so test-generated
rows remain in the database; clean up only through a separately approved,
carefully scoped manual procedure if necessary. The duplicate-serial test
only attempts an insert conflicting with a seed identifier and should not
change the seed record. Role mutation requests default to user ID 0 and must
not be run until configured with a dedicated disposable account.

## Human-reported Postman HTTP status results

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