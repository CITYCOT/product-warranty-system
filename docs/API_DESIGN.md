# Dammaanad REST API Design

## Status and conventions

This document defines the shared JSON REST API contract. The local PHP
implementation covers every listed operation (Lab 05, extended in Lab 06
Phase 2). The web client uses it; the Flutter client is planned. Phase 2
behaviour is verified by `tests/api_integration.php` and the Postman
collection (see API_TESTS.md). Both
clients are designed to use the same API and database (FR-16). Routes use
`/api/v1`, HTTPS in production, UTF-8 JSON, UTC timestamps in RFC 3339
format, and opaque numeric resource IDs unless noted. The local API uses a
native PHP server-side session cookie and a CSRF token on mutations.
Production identity/session operations still require review.

All routes other than health, sign-in, and public QR verification require
authentication. The role permissions below are final for Lab 06 (see
ROLE_PERMISSIONS.md); the API is authoritative and clients must not rely on
UI-only checks.

After successful sign-in, the API sets an HttpOnly, SameSite=Strict session
cookie scoped to `/lab3/api/v1` and returns a CSRF token in the response.
Mutation requests include `X-CSRF-Token`; Postman manages the cookie jar and
stores the CSRF token as a collection variable. Sessions expire after an
idle timeout or an absolute lifetime. `DELETE /auth/session` destroys the
server-side session and expires the cookie.

## Authorization summary (implemented, Lab 06 Phase 2)

The final role policy, its reasoning and the account/session rules are in
[ROLE_PERMISSIONS.md](ROLE_PERMISSIONS.md). In short:

| Capability | Customer | Staff | Manager | Administrator |
|---|---|---|---|---|
| Sign in / sign out / profile / own password | Yes | Yes | Yes | Yes |
| Accounts and roles | No | No | No | Yes |
| Register customers, products, items, warranties | No | Yes | Yes | No (read-only) |
| Search and view warranties | Own | All | All | All |
| Revoke warranty | No | No | Yes | Yes |
| Reissue QR code | Own | Yes | Yes | No |
| Public QR verification | Yes | Yes | Yes | Yes |
| Submit claim | Own warranty | Yes | No | No |
| Decide, resolve, close claim; manage repairs | No | Yes | Yes | No (read-only) |
| Request / finalize replacement | No | Yes | No | No |
| Decide replacement | No | No | Yes | No |
| Reports | No | No | Yes | Yes |
| Dashboard | Personal | Operational | Management | System |

Accounts without a role cannot sign in (`403 ACCOUNT_ROLE_REQUIRED`). Every
request also applies record-level scope: customers only reach records linked
to their own customer record and receive `404` for anything else.

## Endpoint catalog

All routes are under `/api/v1`. "New" marks endpoints added in Phase 2;
"Changed" marks changed behaviour or permissions.

| Method and route | Purpose | Roles; principal responses |
|---|---|---|
| `GET /health` | API/database availability | Public; 200, 503 |
| `POST /auth/session` | Sign in (Changed: throttled, roleless refused, camelCase profile) | Public; 200, 401, 403 `ACCOUNT_ROLE_REQUIRED`, 422, 429 `LOGIN_THROTTLED` |
| `DELETE /auth/session` | Sign out | Authenticated; 204 |
| `GET /me` | Current profile (Changed: `customerId`, `passwordChangeRequired`, customer contact fields) | Authenticated; 200, 401 |
| `PATCH /me` | Update own profile (New) | Authenticated; 200, 403 `REAUTHENTICATION_FAILED`, 409 `EMAIL_IN_USE`, 422 |
| `POST /me/password` | Change own password (New) | Authenticated; 200, 403, 422, 429 |
| `GET /roles` | List roles | Administrator; 200 |
| `GET /users` | User directory: `q`, `role` (`none` for roleless), `status` (`active`/`inactive`), pagination (New) | Administrator; 200, 422 |
| `POST /users` | Create account with a one-time temporary password (New) | Administrator; 201, 404, 409, 422 |
| `GET /users/{id}` | One account (New) | Administrator; 200, 404 |
| `PATCH /users/{id}` | Name, sign-in email, `isActive`, customer link (New) | Administrator; 200, 404, 409, 422 |
| `POST /users/{id}/password-reset` | Assisted password reset (New) | Administrator; 200, 404, 409 |
| `PUT /users/{id}/role` | Assign/change role (Changed: ends the user's sessions) | Administrator; 200, 404, 409, 422 |
| `DELETE /users/{id}/role` | Revoke role (Changed: ends the user's sessions) | Administrator; 204, 404, 409 |
| `GET /customers`, `GET /customers/{id}` | Search / view customers (Changed: administrator read-only) | Staff, manager, administrator; customer own record; 200, 404 |
| `POST /customers`, `PUT`/`PATCH /customers/{id}` | Register / update customer (Changed: name change syncs the linked account) | Staff, manager (customer own record); 201/200, 403, 422 |
| `GET /products`, `GET /products/{id}` | Catalog | All roles; 200, 404 |
| `POST /products`, `PUT`/`PATCH /products/{id}` | Catalog maintenance | Staff, manager; 201/200, 409, 422 |
| `POST /products/{id}/items` | Register a unit | Staff, manager; 201, 409, 422 |
| `GET /products/{id}/items` | Units of one product (New) | Staff, manager, administrator; 200, 404, 422 |
| `GET /product-items` | Units: `q`, `serialNumber`, `imei`, `productId`, `availability`, pagination (New) | Staff, manager, administrator; 200, 422 |
| `GET /product-items/{id}` | Unit detail with warranty history (New) | Staff, manager, administrator; 200, 404 |
| `GET /warranties` | Search (Changed: `status` filter, transfer fields) | All roles, customers own; 200, 422 |
| `POST /warranties` | Register (Changed: `qr.verificationUrl`) | Staff, manager; 201, 404, 409, 422 |
| `GET /warranties/{id}` | View (Changed: `transferredAt`, `transferredFromWarrantyId`, `transferredToWarrantyId`) | All roles, customers own; 200, 404 |
| `POST /warranties/{id}/revoke` | Revoke (Changed: 409 `WARRANTY_TRANSFERRED`) | Manager, administrator; 200, 404, 409 |
| `POST /warranties/{id}/qr-token` | Reissue QR code (New) | Staff, manager, owning customer; 201, 404, 409, 429 |
| `POST /verification/qr` | Public check (Changed: `transferred` status, rate limit) | Public; 200, 404 `QR_NOT_FOUND`, 429 |
| `POST /warranties/{id}/claims` | Submit claim (Changed: managers removed) | Customer (own), staff; 201, 404, 409, 422 |
| `GET /claims` | List (Changed: `warrantyId` filter; administrator read-only) | All roles, customers own; 200, 422 |
| `GET /claims/{id}` | View (Changed: `repairs[]`, `replacements[]`, `allowedTransitions`) | All roles, customers own; 200, 404 |
| `POST /claims/{id}/decision` | Approve / reject | Staff, manager; 200, 404, 409, 422 |
| `POST /claims/{id}/status` | Resolve or close (New) | Staff, manager; 200, 404, 409 `INVALID_STATE`/`CLAIM_HAS_OPEN_WORK`, 422 |
| `POST /claims/{id}/repairs` | Open repair | Staff, manager; 201, 409, 422 |
| `GET /repairs` | List: `status`, `claimId`, `warrantyId`, `q`, pagination (New) | All roles, customers own; 200, 422 |
| `GET /repairs/{id}` | Detail with history (New) | All roles, customers own; 200, 404 |
| `PATCH /repairs/{id}` | Update repair | Staff, manager; 200, 404, 409, 422 |
| `POST /claims/{id}/replacements` | Request replacement (Changed: staff only) | Staff; 201, 409 |
| `GET /replacements` | List: `status`, `claimId`, `warrantyId`, `q`, pagination (New) | All roles, customers own; 200, 422 |
| `GET /replacements/{id}` | Detail (New) | All roles, customers own; 200, 404 |
| `POST /replacements/{id}/decision` | Approve / reject | Manager; 200, 404, 409, 422 |
| `POST /replacements/{id}/finalize` | Issue unit and transfer coverage (Changed: staff only, transfer) | Staff; 200, 404, 409, 422, 503 `MIGRATION_REQUIRED` |
| `GET /reports/warranties` | Report by `category`: active, expired, revoked, transferred (New), claim-related (Changed: manager and administrator) | Manager, administrator; 200, 422 |
| `GET /reports/summary` | Counts and monthly registrations for `from`/`to` (New) | Manager, administrator; 200, 422 |
| `GET /dashboard` | Role-specific summary (Changed: every role) | All roles; 200, 422 |

Unsupported methods on a known route return `405 METHOD_NOT_ALLOWED` with an
accurate `Allow` header.

### Field names

Responses use camelCase. Two Lab 05 names are kept for older clients: the
sign-in response's `user.full_name` (same value as `user.fullName`), and the
Lab 05 shapes of the repair and replacement mutation responses. New list and
detail endpoints use the nested shapes shown below.

## Phase 2 request and response shapes

### Sign-in and profile

`POST /auth/session` → `200`

```json
{
  "data": {
    "user": {
      "id": 9, "fullName": "Aamina Maxamuud Warsame", "full_name": "Aamina Maxamuud Warsame",
      "email": "api.customer.local@example.test", "role": "customer", "customerId": 11,
      "passwordChangeRequired": false, "createdAt": "2026-05-01 09:00:00",
      "phone": "+252 61 000 0000", "contactEmail": null
    },
    "csrfToken": "<token>"
  }
}
```

`phone` and `contactEmail` appear only for customers. `GET /me` returns the
same `user` object plus `csrfToken`.

`PATCH /me` accepts `fullName`, `email` (sign-in email: needs
`currentPassword`), and for customers `phone` and `contactEmail`. Any other
field, including `role`, returns `422`. Customers' `fullName`, `phone` and
`contactEmail` update their customer record too.

`POST /me/password` `{ "currentPassword": "…", "newPassword": "…" }` →
`{ "passwordChanged": true, "otherSessionsEnded": true }`. Password policy:
10–72 characters, no leading or trailing spaces, not the email address, at
least 4 different characters. Detail codes: `PASSWORD_TOO_SHORT`,
`PASSWORD_TOO_LONG`, `PASSWORD_WHITESPACE`, `PASSWORD_MATCHES_EMAIL`,
`PASSWORD_TOO_SIMPLE`, `PASSWORD_UNCHANGED`.

### User directory

`GET /users?q=amina&role=customer&status=active&page=1&limit=20` returns
items like:

```json
{
  "id": 9, "fullName": "Aamina Maxamuud Warsame", "email": "api.customer.local@example.test",
  "roleId": 4, "role": "customer", "isActive": true, "passwordChangeRequired": false,
  "customerId": 11, "lastSignInAt": "2026-12-20 08:14:03",
  "createdAt": "2026-05-01 09:00:00", "updatedAt": "2026-12-20 08:14:03"
}
```

`POST /users` `{ "fullName", "email", "roleId", "customerId" }`. The
`customerId` field is required for the customer role and refused for others. The
account name defaults to the customer record name. The response is the user plus
`temporaryPassword` (shown once). `PATCH /users/{id}` accepts `fullName`,
`email`, `isActive` and `customerId` (`null` unlinks). Roles change only
through `/users/{id}/role`. `POST /users/{id}/password-reset` `{}` returns
`{ "userId", "temporaryPassword", "passwordChangeRequired", "sessionsEnded": true }`.

### Product items

`GET /product-items?availability=in_stock&productId=4`:

```json
{
  "id": 31, "productId": 4, "sku": "PH-SAM-A15", "brand": "Samsung", "model": "Galaxy A15",
  "category": "Smartphone", "serialNumber": "SN-A15-0031", "imei": "356789012340031",
  "createdAt": "2026-12-01 10:00:00", "availability": "in_stock", "currentWarrantyId": null,
  "issuedAsReplacement": false,
  "eligibility": { "warrantyRegistration": true, "replacement": true }
}
```

`availability` is `in_stock` (never registered or issued), `under_warranty`
(has current coverage) or `previously_registered`. The filter also accepts
`eligible_for_warranty` (no current coverage). `eligibility.replacement` is
true only for in-stock units. `GET /product-items/{id}` adds `warranties[]`
(id, customer, dates, status) and `issuedByReplacement`.

### Repairs and replacements

`GET /repairs/{id}`:

```json
{
  "id": 12, "claimId": 7, "claimStatus": "in_repair", "warrantyId": 3, "customerId": 11,
  "customerName": "Aamina Maxamuud Warsame",
  "product": { "id": 4, "sku": "PH-SAM-A15", "brand": "Samsung", "model": "Galaxy A15", "category": "Smartphone" },
  "serialNumber": "SN-A15-0007", "imei": "356789012340007", "status": "in_progress",
  "openedAt": "2026-12-10 09:00:00", "completedAt": null,
  "createdAt": "…", "updatedAt": "…", "notes": "…", "createdBy": 8,
  "history": [{ "event": "opened", "occurredAt": "…" }, { "event": "updated", "occurredAt": "…" }]
}
```

`notes` and `createdBy` are left out for customers. Replacements use the same
claim, customer and product fields, plus `originalSerialNumber`,
`originalImei`, `status`, `decisionAt`, `decisionReason`,
`replacementProductItemId`, `replacementSerialNumber`, `replacementImei`,
`replacementWarrantyId` and `finalizedAt`. `requestedBy` and `decisionBy` are
shown to staff roles only.

`GET /claims/{id}` adds `repairs[]`, `replacements[]` and
`allowedTransitions` (the subset of `resolved`/`closed` allowed now).

`POST /claims/{id}/status` `{ "status": "resolved" | "closed", "reason": "…" }`.

### Replacement finalization and warranty transfer

`POST /replacements/{id}/finalize` `{ "replacementProductItemId": 205 }` (staff)
→ the Lab 05 replacement object plus:

```json
"transfer": {
  "originalWarrantyId": 920, "replacementWarrantyId": 941,
  "coverageStart": "2026-12-23", "expiresOn": "2027-05-09", "coverageDurationDays": 138,
  "qr": { "opaqueToken": "<returned once>", "verificationUrl": "http://localhost/lab3/web/?page=verify#token=<token>" }
}
```

The original warranty becomes `transferred` and keeps its history. The new
warranty covers the replacement unit for the same customer until the original
expiry date. The claim moves to `resolved`.

### QR codes

Registration, finalization and reissue return
`qr: { opaqueToken, verificationUrl }`. The URL carries the token in the
fragment (`#token=`), so browsers do not send it to the server in the request
line or `Referer`. It works for printing and phone cameras.

`POST /warranties/{id}/qr-token` `{}` → `201`

```json
{ "warrantyId": 920, "qr": { "opaqueToken": "…", "verificationUrl": "…" }, "previousCodeInvalidated": true, "reissuedAt": "2026-12-23T10:15:00Z" }
```

`POST /verification/qr` may now answer
`{ "codeRecognized": true, "warrantyStatus": "transferred", "expiresOn": null }`
for a unit that was replaced. Revoked, unknown and superseded (reissued) codes return
the generic `404 QR_NOT_FOUND`. Each unrecognised code is audited without the
token, and an address with 30 within 15 minutes gets `429 RATE_LIMITED`.

### Dashboard and summary report

`GET /dashboard?from=YYYY-MM-DD&to=YYYY-MM-DD` (both optional; charts default to
the last 12 months, at most 36):

- every staff role: `role`, `customers.total`, `products.catalog/items`,
  `warranties` (`total`, `active`, `expired`, `revoked`, `transferred`),
  `claims`, `repairs` and `replacements` status maps, `expiringSoon`
  (`withinDays`, `total`), and `charts` with `range`, `monthlyRegistrations[]`
  (`month`, `customers`, `productItems`, `warranties`, `claims`),
  `warrantyStatus` and `claimStatus`;
- manager and administrator: `pendingApprovals` (`replacements`, `claims`);
- administrator: `users` (`total`, `active`, `inactive`, `withoutRole`,
  `byRole`) and `system.migrations` (which migrations are applied);
- staff: `workload` (`claimsAwaitingDecision`,
  `approvedClaimsWithoutService`, `openRepairs`,
  `replacementsAwaitingManager`, `replacementsReadyToFinalize`,
  `registeredByMe`);
- customer: `customerId`, own `warranties`, `claims`, `repairs`,
  `replacements`, `expiringSoon` with up to 5 `items`, and own `charts`.

Every figure is counted from stored records. Months without records are
reported as 0, and nothing is estimated.

`GET /reports/summary?from&to` returns the same status maps limited to
records created in the range, plus `monthlyRegistrations`.

## Lab 05 request and response examples

### Customer/product/warranty registration (FR-03–FR-07)

```http
POST /api/v1/warranties
Cookie: DAMMAANADSESSID=<session-cookie>
Content-Type: application/json
X-CSRF-Token: <csrf-token>
```

```json
{
  "customerId": 18,
  "productItemId": 204,
  "purchaseDate": "2026-05-10",
  "coverageStart": "2026-05-10",
  "coverageDurationDays": 365,
  "receiptReference": null
}
```

The duration and date examples are illustrative, not approved policy. The
server validates references and identifiers, calculates `expiresOn` using
the approved rule, generates a high-entropy opaque QR token, stores only its
hash, and commits the warranty/audit event atomically.

```json
{
  "data": {
    "id": 920,
    "status": "active",
    "coverageStart": "2026-05-10",
    "expiresOn": "2027-05-09",
    "qr": { "opaqueToken": "<returned-once-token>" }
  }
}
```

Successful creation returns `201 Created`. The raw QR token must be returned
only when created and must not be logged or persisted in plaintext.

### Warranty lookup without receipt (FR-05, FR-08)

```http
GET /api/v1/warranties?imei=356789012340001
Cookie: DAMMAANADSESSID=<session-cookie>
```

Search accepts one approved search key at a time (customer, product, IMEI,
or serial) and returns only records in caller scope. The original receipt is
not required to find an existing registration. A no-match search returns
`200` with an empty paginated array; it must never imply coverage.

### Privacy-limited QR check (FR-09)

```http
POST /api/v1/verification/qr
Content-Type: application/json
```

```json
{ "opaqueToken": "<scanned-opaque-token>" }
```

```json
{
  "data": {
    "codeRecognized": true,
    "warrantyStatus": "active",
    "expiresOn": "2027-05-09"
  }
}
```

`codeRecognized` reports that the QR token maps to a registration; it does
not mean that coverage is active. `warrantyStatus` communicates the computed
coverage state. The response contains no customer name, contact details,
receipt reference, or raw database identifiers. Invalid, unknown, or revoked
token cases return a generic `404` result so they are not represented as a
valid registration. Unrecognised codes are rate limited per network address
(Phase 2).

### Claim submission and decision (FR-10–FR-11)

```http
POST /api/v1/warranties/920/claims
Cookie: DAMMAANADSESSID=<session-cookie>
Content-Type: application/json
X-CSRF-Token: <csrf-token>
```

```json
{ "description": "Device intermittently loses its network connection." }
```

```http
POST /api/v1/claims/501/decision
Cookie: DAMMAANADSESSID=<session-cookie>
Content-Type: application/json
X-CSRF-Token: <csrf-token>
```

```json
{ "decision": "rejected", "reason": "Inspection found no covered defect." }
```

Claim creation verifies that the authenticated customer owns the warranty,
or that the user has permission for staff-assisted entry. Decision updates
the claim and appends a `claim_status_history` row in one transaction.
Invalid state transitions return `409 Conflict`.

### Repair and replacement (FR-12–FR-13)

```json
{ "status": "in_progress", "notes": "Diagnostic assessment started." }
```

is submitted to `POST /api/v1/claims/501/repairs`. For a replacement,
authorized staff submits a request under the claim, then a manager decides:

```json
{ "decision": "approved", "reason": "Approved after service assessment." }
```

Only after manager approval may authorized staff call the finalize route.
Mutation requests also include the session cookie and `X-CSRF-Token`:

```json
{ "replacementProductItemId": 205 }
```

The API performs authorization, state checks, and finalization within a
transaction. Pending/rejected requests return `409`; a non-manager decision
returns `403`.

### Reports and dashboard (FR-14–FR-15)

```http
GET /api/v1/reports/warranties?category=expired&from=2026-01-01&to=2026-12-31
GET /api/v1/dashboard
Cookie: DAMMAANADSESSID=<session-cookie>
```

Report categories are `active`, `expired`, `revoked`, `transferred` and
`claim-related`. Report and
dashboard status/date/scope semantics must match; CSV export is not included.
The dashboard is Should (FR-15); warranty reports are Must (FR-14).

## Validation and error contract

Requests reject unknown/invalid references, empty required fields, malformed
IMEI, duplicate identifiers, out-of-scope access, invalid dates/durations,
and invalid workflow transitions. Validation behavior must be consistent
across clients and the shared API.

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "One or more fields are invalid.",
    "details": [
      { "field": "imei", "code": "INVALID_FORMAT", "message": "Expected 15 digits." }
    ],
    "requestId": "opaque-correlation-id"
  }
}
```

| HTTP status | Meaning |
|---|---|
| 200 | Successful read/update/decision |
| 201 | Resource created |
| 204 | Successful sign-out with no body |
| 400 | Malformed JSON or invalid request syntax |
| 401 | Missing/invalid authentication; generic invalid sign-in |
| 403 | Authenticated but not authorized or outside scope |
| 404 | Resource not found; generic unknown/invalid QR response |
| 409 | Duplicate identifier, conflicting state, or approval precondition |
| 422 | Syntactically valid request with field/business validation errors |
| 429 | Rate limited: `LOGIN_THROTTLED` (sign-in, password confirmation) or `RATE_LIMITED` (QR verification and reissue); includes `Retry-After` |
| 503 | Database unavailable, or `MIGRATION_REQUIRED` when a feature needs a pending migration |
| 500 | Unexpected server failure; generic public response, correlated internally |

Errors must not disclose whether a password/email pair partly matched, reveal
private records, or contain SQL/internal stack details. Mutations use
transactions; failures return explicit non-success responses.

## Validation traceability

| FR / user stories | API support |
|---|---|
| FR-01 / US-01 | Session create/delete and current-user routes |
| FR-02 / US-02 | Administrator-protected role assignment, change, and revoke |
| FR-03 / US-03 | Customer create/read/update with field/scope checks |
| FR-04 / US-04 | Product catalog create/read/update |
| FR-05 / US-05 | Item identifier creation/search, format/duplicate checks |
| FR-06 / US-06 | Warranty registration with customer/item and purchase details |
| FR-07 / US-07 | Server expiry calculation; approved boundary needed |
| FR-08 / US-08 | Authenticated receipt-free search by customer/product/IMEI/serial |
| FR-09 / US-09 | Opaque QR verification with minimal public response |
| FR-10 / US-10 | Customer-owned warranty claim submission |
| FR-11 / US-11 | Claim decision, reason, and status history |
| FR-12 / US-12 | Claim-linked repair create/update |
| FR-13 / US-13 | Replacement request, manager decision, approval-gated finalization |
| FR-14 / US-14 | Active, expired, claim-related scoped reports |
| FR-15 / US-15 | Authenticated scoped summary dashboard (Should) |
| FR-16 | One shared contract, validation and authorization across clients |

## Open decisions and verification

Confirm OQ-01 authentication/session model, OQ-02 roles and permissions,
OQ-03 required fields, OQ-04 identifier rules, OQ-05 initial registration
evidence, OQ-06 warranty formula/boundary, OQ-07/08 claim states/decisions,
OQ-09 repair fields, OQ-10 replacement review, OQ-11 QR disclosure/revocation,
OQ-12 report measures, and OQ-13 privacy/retention/service targets. API
contract tests, negative role/ownership tests, consistency tests between
clients, and NFR performance/security tests remain proposed; none is claimed
as run.

Rate limits (Phase 2) count recent rows in `audit_logs`, so no extra table is
needed; migration 003 adds an index for those counts. Limits are configured
in `api/config/config.php` (`LOGIN_*`, `QR_*`) and can be overridden with
environment variables.