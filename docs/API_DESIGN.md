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

All routes other than health, sign-in, public QR verification and, since
Phase 6C, the public store routes (store settings, catalog, quote,
registration and email confirmation; listed in "Phase 6C–6H: store, orders,
payments, returns and reports") require authentication. The role permissions below are final for Lab 06 (see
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
| `POST /auth/session` | Sign in (Changed: throttled, roleless refused, camelCase profile; RC2: JSON only) | Public; 200, 401, 403 `ACCOUNT_ROLE_REQUIRED`, 415 `UNSUPPORTED_MEDIA_TYPE`, 422, 429 `LOGIN_THROTTLED` |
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
| `PUT /users/{id}/role` | Assign/change role (Changed: ends the user's sessions. Phase 4: body `{ roleId, customerId? }`; response `{ userId, roleId, customerId }`; customer role and link checked together) | Administrator; 200, 404, 409, 422 |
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
| `GET /claims` | List (Changed: `warrantyId` filter; administrator read-only. Phase 3, additive: `customerId` filter, `q` search over customer name, SKU, brand, model, serial and IMEI, and display fields `customerId`, `customerName`, `productId`, `sku`, `brand`, `model`, `category`, `serialNumber`, `imei`) | All roles, customers own (a `customerId` filter never widens a customer's scope); 200, 422 |
| `GET /claims/{id}` | View (Changed: `repairs[]`, `replacements[]`, `allowedTransitions`; Phase 3: same display fields as the list) | All roles, customers own; 200, 404 |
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
| `POST /replacements/{id}/finalize` | Issue unit and transfer coverage (Changed: staff only, transfer; Phase 5B: 409 `OPEN_REPAIR_EXISTS` while a repair on the claim is open) | Staff; 200, 404, 409, 422, 503 `MIGRATION_REQUIRED` |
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

**Open repairs block finalization (Phase 5B).** While any repair on the same
claim is `requested` or `in_progress`, the request is refused with `409` and
nothing changes. No unit is issued, no warranty is transferred, the claim keeps
its status, the repair is not closed automatically and no audit entry is
written:

```json
{ "error": { "code": "OPEN_REPAIR_EXISTS",
  "message": "Complete or cancel the open repair on this claim before finalizing the replacement.",
  "details": [ { "field": "repairId", "code": "REPAIR_OPEN", "message": "Repair RPR-000005 is still in progress.",
                 "repairId": 5, "repairStatus": "in_progress" } ] } }
```

Once staff complete or cancel the repair (`PATCH /repairs/{id}`), the same
request succeeds. The check runs inside the finalize transaction, after the
claim row is locked. Repair creation locks the same row, so a repair opened at
the same moment cannot slip past it. Requesting or approving a replacement while
a repair is open is still allowed; only issuing the unit waits. See
`docs/DATA_INTEGRITY.md`.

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
transaction. Pending/rejected requests return `409`, as does an approved
request while a repair on the claim is still open (`OPEN_REPAIR_EXISTS`); a
non-manager decision returns `403`.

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
| 403 | Authenticated but not authorized or outside scope; `PASSWORD_CHANGE_REQUIRED` while a temporary password is in use (Phase 4) |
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

## Phase 4 contract changes (23 December 2026)

### Mandatory password change

`requireAuth` now reads `users.password_change_required` (migration 002). When
it is true, every authenticated request other than the three below returns:

```json
{ "error": { "code": "PASSWORD_CHANGE_REQUIRED", "message": "Change your temporary password before continuing." } }
```

with HTTP 403. Allowed: `GET /me`, `POST /me/password`, `DELETE /auth/session`.
The CSRF check runs before this gate, so a write without a valid token still
returns `403 CSRF_TOKEN_INVALID`. A successful `POST /me/password` clears the
flag and normal access returns in the same session. Before migration 002 the
flag is treated as false.

### Customer role and account link

`PUT /users/{id}/role` accepts `{ "roleId": 4, "customerId": 12 }`. Other fields
give `422 INVALID_FIELDS`. The response is `{ "userId", "roleId", "customerId" }`
(`customerId` is null for non-customer accounts).

| Request | Result |
|---|---|
| Customer role, account not linked, no `customerId` | 422, detail `customerId` / `CUSTOMER_LINK_REQUIRED` |
| Customer role, account not linked, `customerId` of an unlinked record | 200; link and role saved in one transaction, audit `customer.account_linked` |
| Customer role, record already linked to another account | 409 `CUSTOMER_ALREADY_LINKED` |
| Customer role, account linked to a different record than `customerId` | 409 `CUSTOMER_LINK_CONFLICT` |
| Non-customer role with `customerId` | 422, detail `customerId` / `NOT_APPLICABLE` |
| Non-customer role for an account that is linked | 409 `CUSTOMER_LINK_CONFLICT` (unlink first) |

`PATCH /users/{id}` with `customerId: null` on a customer-role account returns
422 `CUSTOMER_LINK_REQUIRED`. No schema change was needed: `customers.user_id`
already has a unique index.

## Phase 5C contract changes (24 December 2026)

New endpoints (all under `/api/v1`):

| Method and route | Purpose | Roles; principal responses |
|---|---|---|
| `POST /auth/password-recovery` | Request a reset link: `{email, language?}` (`language` is `en` or `so`, for the email) | Public, JSON only; 202 always the same body, 415 `UNSUPPORTED_MEDIA_TYPE`, 422, 429 `RECOVERY_THROTTLED` (per IP), 503 `RECOVERY_UNAVAILABLE` or `MIGRATION_REQUIRED` |
| `POST /auth/password-reset/verify` | Check a link before showing the form: `{token}` | Public; 200 `{valid, email (masked), expiresAt}`, 410 `RESET_LINK_INVALID`, 429 `RESET_THROTTLED` |
| `POST /auth/password-reset` | Set the new password: `{token, newPassword}` | Public; 200 `{passwordReset, signInRequired, otherSessionsEnded}`, 410 `RESET_LINK_INVALID`, 422 (password policy, `PASSWORD_UNCHANGED`), 429 `RESET_THROTTLED` |
| `GET /notifications` | Own notices: `filter` (`all`, `unread`), `page`, `limit` | Every role; 200 with `meta {page, limit, total, pages, unread, filter}`, 422 |
| `GET /notifications/unread-count` | Badge count | Every role; 200 `{unread}` |
| `POST /notifications/{id}/read` | Mark one own notice read | Every role, CSRF; 200 `{id, read, unread}`, 404 |
| `POST /notifications/read-all` | Mark every own notice read | Every role, CSRF; 200 `{updated, unread: 0}` |
| `GET /me/notification-preferences` | Categories for the role, channels, email language, locked security alerts | Every role; 200 |
| `PUT /me/notification-preferences` | `{language?, preferences: [{category, inApp?, email?}]}` | Every role, CSRF; 200, 422 `MANDATORY_NOTIFICATION`, `CHANNEL_NOT_AVAILABLE`, `INVALID_VALUE` |

Recovery contract:

- **The same answer for every request.** `POST /auth/password-recovery`
  answers 202 with the same body whether the address belongs to an active
  account, an inactive or roleless account, or no account at all, and whether
  or not the per-account limit (3 per hour) was reached:
  `{accepted: true, message, expiresInMinutes}`.
- **The email goes after the answer**, so response timing does not reveal the
  account. Only the per-IP limit returns 429.
- **The token** is 32 random bytes, base64url-encoded (43 characters), sent in
  the link's fragment: `APP_PUBLIC_URL/web/?page=reset-password#token=…`.
  - Only its SHA-256 hash is stored.
  - It is valid for `PASSWORD_RESET_TTL_MINUTES` (30) and works once.
  - A newer link, a completed reset, an administrator's reset, a sign-in email
    change or a profile password change invalidates it.
  - An unknown, used, expired or invalidated token returns the same 410.
- **A successful reset** changes the password hash; the session fingerprint
  then ends every session of the account.
  - It also clears `password_change_required`, writes the audit event
    `auth.password_recovered` with details `{method: "recovery_link"}` (no
    secrets), and sends the mandatory security notice and email.
  - It does not create a session.

Notification object: `{id, category, type, entityType, entityId, params,
createdAt, readAt, read}`.

- **Display text.** The web app writes the text in English or Somali from
  `type` and `params`, so a notice always appears in the reader's language.
- **Kept out of `params`:** customer phone numbers, email addresses and staff
  identities.
- **Categories:** `security`, `account`, `system`, `warranty`, `reminder`,
  `claim`, `repair`, `replacement`.
- **Who receives what:**
  [ROLE_PERMISSIONS.md](ROLE_PERMISSIONS.md#who-receives-which-notice).

Changed behaviour:

- **Product items.** `POST /products/{id}/items`
  refuses an IMEI whose check digit fails the Luhn algorithm: 422 with detail
  `imei` / `INVALID_CHECK_DIGIT`. An IMEI is still optional when a serial
  number is given. Stored IMEIs are not re-validated.
- **Replacement decision.** `POST /replacements/{id}/decision` with `approved`
  records the coverage snapshot. `GET /replacements/{id}` returns it as
  `approvedOn`, `approvalExpiresOn` and `approvalRemainingDays`.
- **Replacement finalization.** `POST /replacements/{id}/finalize` gives the
  new warranty the remaining coverage counted from the issue day.
  - The response's `transfer` adds `originalExpiresOn`, `approvedOn`,
    `remainingDaysAtApproval` and `extensionDays`.
  - New 409 `COVERAGE_REVIEW_REQUIRED`, with details
    `NO_COVERAGE_AT_APPROVAL` or `NO_APPROVAL_SNAPSHOT`.
  - Without migration 004 it returns 503 `MIGRATION_REQUIRED`.
- **"Today".** Warranty status, eligibility and the dashboard's "today" counts
  use the business date in `BUSINESS_TIMEZONE` (default `Africa/Mogadishu`).
  An invalid zone returns 500 `CONFIGURATION_ERROR`.
- **Dashboard.** `system.migrations` lists six migrations.

## Phase 5D contract changes (24 December 2026)

### Streamed CSV export

`GET /reports/warranties/export?category=…&from=…&to=…&lang=en|so`

- **Roles:** manager and administrator. Staff and customers get 403
  `FORBIDDEN`; no session gets 401 `UNAUTHENTICATED`.
- **Parameters:** `category`, `from` and `to` are validated exactly like
  `GET /reports/warranties`, which returns 422 for an unknown category, a bad
  date or `from` after `to`. `lang` is `en` (default) or `so` (422 otherwise).
  It translates the column headings and status words only; names, products,
  serial numbers, IMEIs and references are never translated.
- **Response 200:**
  - `Content-Type: text/csv; charset=utf-8`
  - `Content-Disposition: attachment; filename="dammaanad-{category}-warranties_{from}_to_{to}_{YYYYMMDD-HHMMSS}Z.csv"`
    (`_all-dates_` when there is no date filter)
  - `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`
  - `X-Export-Row-Count: N`, the number of data rows that follow (exposed to
    CORS clients)
- **Body:** a UTF-8 byte-order mark, a heading row, then every matching row,
  newest warranty first. Claim-related rows come one per claim, newest claim
  first. Lines end with CRLF.
  - Columns: Warranty (`W-000001`), Customer, SKU, Brand, Model, Category,
    Serial number, IMEI, Purchase date, Coverage start, Expires, Status.
    Claim-related adds Claim (`CLM-000001`) and Claim status.
  - Every cell is quoted and inner quotes are doubled. A cell starting with
    `=`, `+`, `-`, `@`, tab or carriage return gets a leading apostrophe, so a
    spreadsheet does not run it as a formula.
- **Behaviour:**
  - There is no row limit; the old browser-side 5,000-row cap is gone.
  - Rows are read in chunks of 1,000 inside one read-only, consistent-snapshot
    transaction. Each chunk takes its warranty ids from the primary key alone,
    then joins the details for that id range. Memory stays flat, and records
    added during the download cannot shift or duplicate rows.
  - The session lock is released before streaming, so the person can keep
    using the app.
  - If the client disconnects, the server stops at the next chunk and ends the
    transaction.
  - If an error happens after the headers were sent, the file ends with a
    line starting `# EXPORT INCOMPLETE`. The web app refuses such a file
    (`EXPORT_INCOMPLETE`) and never saves a partial file as if it were
    complete.
- **Report list fix:** `GET /reports/warranties` rows now include
  `purchaseDate` and `category`, which were missing (and printed as empty
  columns in the CSV). Claim-related rows are ordered by warranty then claim,
  so pages no longer repeat or skip rows.

Measurements: [docs/CSV_EXPORT.md](CSV_EXPORT.md).

### HTTPS and deployment configuration

| Variable | Default | Meaning |
|---|---|---|
| `SESSION_COOKIE_SECURE` | `auto` | `auto`: the cookie is `Secure` when the request is https (or always in production). `always`: on every request. Any other value stops the API with 500 `CONFIGURATION_ERROR` |
| `TRUSTED_PROXIES` | empty | Comma-separated proxy IPs. Only requests from them may set `X-Forwarded-Proto` (https detection) and `X-Forwarded-For` (client address for rate limits and the audit log). Previously `X-Forwarded-Proto` was believed from anyone |
| `HSTS_MAX_AGE` | `0` | Web pages send `Strict-Transport-Security` only when this is above 0 and the request is https (capped at two years) |
| `CORS_ALLOWED_ORIGINS` | `http://localhost,http://127.0.0.1`; **empty in production** | The web app is same-origin, so production needs none unless set |

Every request now checks the deployment configuration. Before routing, the API
answers 500 `CONFIGURATION_ERROR` with a generic message, and writes the reasons
to the PHP error log only, when:

- `APP_PUBLIC_URL` is not an absolute http(s) URL, or contains a query,
  fragment or credentials;
- `SESSION_COOKIE_SECURE` or `TRUSTED_PROXIES` is invalid;
- in production, `APP_PUBLIC_URL` is not `https://`, or a CORS origin is not
  `https://`.

`php cli/check_config.php [--db] [--json]` runs the same checks from the
command line. It also warns about production risks: a `root` database user, an
empty database password, a localhost public address, or HSTS not set. It
exits with 0 when ready and 1 when not, and never prints secrets.

Security headers on every API response: `X-Content-Type-Options: nosniff`,
`Referrer-Policy: no-referrer`, `X-Frame-Options: DENY`. Web pages:
`nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`,
`X-Frame-Options: SAMEORIGIN`, `Permissions-Policy: camera=(self),
microphone=(), geolocation=()`.

The audit log's `ip_address` now uses the same client address as the rate
limits (`X-Forwarded-For` from a trusted proxy, otherwise the connection's
address).

### Unchanged

QR verification (`POST /verification/qr`) still answers only `{codeRecognized,
warrantyStatus, expiresOn}`, and `expiresOn` is null for a transferred
warranty. A reissued, revoked, unknown or malformed code gets the same 404
`QR_NOT_FOUND`.

## Phase 6B contract changes (24 December 2026)

Catalog management and serialized inventory. All new routes need a session;
writes need the CSRF header like every other write. Customers get
`403 FORBIDDEN` on all of them. Until migrations 007–009 are applied they
answer `503 MIGRATION_REQUIRED`. Roles: [ROLE_PERMISSIONS.md](ROLE_PERMISSIONS.md#changes-in-phase-6b-store-catalog-and-inventory).
The namespace is `/catalog-admin` because the public storefront (`/catalog`)
is Phase 6C.

### Money

Prices are US dollars, stored as `DECIMAL(10,2)` and handled as whole cents in
PHP (never floating point). Requests accept a JSON string (`"499.99"`) or
number (`499.99`) with at most two decimals, from 0.01 to 100,000.00.
Responses always use two-decimal strings. A variant's selling price (`price`)
is its sale price when one is set, otherwise its original price
(`listPrice`). The sale price must be lower than the original price
(`422 SALE_PRICE_NOT_LOWER`); `discountPercent` is rounded down, so the store
never advertises more than it gives. `priceIsDemo` is `true` until verified
prices are entered (Phase 6C).

### Catalog endpoints

| Method and path | Roles | Purpose |
|---|---|---|
| `GET /catalog-admin/categories` | staff, manager, administrator | The six store categories (English and Somali names, product counts) |
| `GET /catalog-admin/brands` | staff, manager, administrator | Brands with product counts |
| `POST /catalog-admin/brands` | manager, administrator | `{name, slug?}`; `409 BRAND_EXISTS` (case-insensitive name or slug) |
| `PATCH /catalog-admin/brands/{id}` | manager, administrator | `{name?, slug?, isActive?}`; a rename updates the brand text of its products |
| `GET /catalog-admin/products` | staff, manager, administrator | Filters `q` (name, brand, model, SKU), `brandId`, `categoryId`, `status` (`published`, `draft`, `archived`, `all`; default: not archived), `featured`, `condition`, `stock` (`available`, `low`, `out`, `partial`), `sort` (`updated`, `name`, `stock`, `price`), `page`, `limit`. `meta.canEdit` tells the screen whether to offer editing |
| `POST /catalog-admin/products` | manager, administrator | Requires `sku`, `brandId`, `categoryId`, `model`; optional `name` (default: brand and model), `slug` (default: generated and made unique), `descriptionEn`, `descriptionSo`, `specifications`, `releaseYear`, `warrantyDays`, `warrantySummaryEn`, `warrantySummarySo`, `isFeatured`. Created as a draft |
| `GET /catalog-admin/products/{id}` | staff, manager, administrator | Product with `images`, `variants` (each with stock per status), `untrackedUnits` and `permissions` |
| `PATCH /catalog-admin/products/{id}` | manager, administrator | Same fields as create |
| `POST /catalog-admin/products/{id}/publish` | manager, administrator | `409 PRODUCT_INCOMPLETE` lists what is missing (brand, category, name, English description, an active variant) |
| `POST .../unpublish`, `.../archive`, `.../restore` | manager, administrator | Archive also unpublishes and unfeatures; restore returns a draft. No delete |
| `POST /catalog-admin/products/{id}/variants` | manager, administrator | `{sku, condition, ramGb?, storageGb?, processor?, listPrice, salePrice?, priceIsDemo?, warrantyDays?, lowStockThreshold?}` |
| `PATCH /catalog-admin/variants/{id}` | manager, administrator | Same fields plus `isActive`; price changes are audited with old and new prices |
| `POST /catalog-admin/products/{id}/images` | manager, administrator | Multipart: `image` (file), `altEn` (required), `altSo`, `sourceNote`, `makePrimary` (`1` or `0`) |
| `PUT /catalog-admin/products/{id}/images/order` | manager, administrator | `{imageIds: [...]}`, every image of the product exactly once |
| `PATCH /catalog-admin/images/{id}` | manager, administrator | `{altEn?, altSo?, sourceNote?, isPrimary: true?}` |
| `POST /catalog-admin/images/{id}/file` | manager, administrator | Multipart `image`: replaces the picture, keeps description and position; old files are deleted |
| `DELETE /catalog-admin/images/{id}` | manager, administrator | `204`; the next image becomes primary; files are deleted |

Specifications are an object with optional text values (at most 200
characters each) for `processor`, `display`, `battery`, `rearCamera`,
`frontCamera`, `operatingSystem`, `connectivity` and `weight`; other keys are
refused (`UNKNOWN_SPECIFICATION`). RAM, storage and a laptop's processor
option are variant fields. Stock bands in product and variant answers:
`in_stock`, `low_stock` (1 up to the variant's low-stock level),
`out_of_stock`, and for a product without active variants `not_for_sale`.
`available` is the total over all active variants. A variant's band uses its
own low-stock level. The product band (changed in the final corrections):

| Product band | When |
|---|---|
| `not_for_sale` | no active variant |
| `out_of_stock` | no active variant has a unit in stock |
| `low_stock` | some units in stock, and a variant that has units is at or below its own low-stock level |
| `in_stock` | otherwise |

A sold-out variant no longer makes the product `low_stock`. It is reported
separately: `stock.someVariantsUnavailable` is `true` when units are in stock
but at least one active variant has none (`stock.outOfStockVariants` counts
them). The screens show the band with the available quantity and, next to it,
a separate "Some variants unavailable" badge. List filters: `stock=low` is
available > 0 with a low variant; `stock=partial` is available > 0 with a
sold-out variant; `stock=out` is nothing available; `stock=available` is
anything available.

Images: JPEG, PNG or WebP only, checked by content (file information and
image header must agree), at most 5 MB and 16 megapixels, 200 to 8000 pixels
per side, at most 12 per product. Every upload is decoded and re-encoded with
GD (EXIF orientation applied when the exif extension is present), so
metadata and anything appended to the file are discarded. Stored as WebP
(JPEG where WebP is unavailable): a large image (longest side 1200 px) and a
thumbnail (400 px), with random 32-character names; the uploaded file name is
never used. Without GD the upload answers `503 IMAGE_PROCESSING_UNAVAILABLE`.
Errors: `413 IMAGE_TOO_LARGE`, `415 UNSUPPORTED_IMAGE_TYPE`, `422`
(`IMAGE_TOO_SMALL`, `IMAGE_DIMENSIONS_TOO_LARGE`, `IMAGE_UNREADABLE`,
`UPLOAD_FAILED`), `409 IMAGE_LIMIT_REACHED`, `409 PRODUCT_ARCHIVED`.

### Inventory endpoints

| Method and path | Roles | Purpose |
|---|---|---|
| `GET /inventory/summary` | staff, manager, administrator | Units per status, tracked and untracked counts, up to 25 low-stock variants |
| `GET /inventory/units` | staff, manager, administrator | Tracked units; filters `q` (serial, either IMEI, product, SKU), `productId`, `variantId`, `status`, `condition` |
| `POST /inventory/units` | staff, manager | `{variantId, serialNumber?, imei?, secondaryImei?, color?, acquiredOn?, acquisitionSource?, acquisitionCost? (manager), supplierReference?, notes?}`; starts `in_stock` |
| `GET /inventory/units/{id}` | staff, manager, administrator | Unit with `history` (newest first), `currentWarrantyId`, `allowedTransitions` for the caller |
| `PATCH /inventory/units/{id}` | staff, manager | Details only; `acquisitionCost` and `variantId` (re-grade within the same product, unit in the store) are manager-only. Identifiers cannot change |
| `POST /inventory/units/{id}/status` | staff, manager | `{status, reason}` (reason at least 3 characters) |
| `GET /inventory/legacy-units` | manager, administrator | Units registered before stock tracking (no variant, no stock status); filter `q`, paging. Each answer gives counts only (`warrantyCount`, `activeWarrantyCount`, `issuedAsReplacement`), never a customer, plus `linkBasis`, `linkStatus` and `allowedStatuses` |
| `GET /inventory/legacy-units/{id}` | manager, administrator | One older unit with the product's active variants; `404` once it is linked |
| `POST /inventory/legacy-units/{id}/link` | manager | `{variantId, status?, reason, confirm: true}` (final corrections) |

Identifiers: a serial number or IMEI is required; a second IMEI needs a first
one and must differ from it. No identifier may repeat, including a first IMEI
of one unit used as the second IMEI of another, in either direction
(`409 DUPLICATE_IDENTIFIER` naming the field). The check runs in the same
transaction as the insert, with locking reads. The database's unique keys
cover each column on its own (no two first IMEIs, no two second IMEIs, no two
serial numbers); they cannot stop the same IMEI in the first column of one
unit and the second column of another. Optional migration 010 adds an
identifier registry (`product_item_imeis`, kept in step by triggers) that
refuses that case in the database too, whichever program writes. Without
010 the application check is the only cross-column guard. Acquisition cost is
shown only to managers and administrators (`null` for staff).

Linking an older unit (final corrections). Units registered before Phase 6B
stay untracked until a manager links them; nothing links them automatically.
The starting status comes from the unit's history, read again under locks in
the linking transaction: issued as a finalized warranty replacement →
`replaced`; any warranty, whether active, expired, revoked or transferred →
`sold`. Only a unit with neither may be given an everyday status chosen by
the manager (`in_stock`, `unavailable`, `damaged`, `under_repair`).
Previously sold or warranted devices therefore never become stock. Errors:
`422 VALIDATION_FAILED` with the detail code `CONFIRMATION_REQUIRED` without
`confirm: true`, `VARIANT_MISMATCH` for a variant of another product, or
`REQUIRED`/`INVALID_VALUE` for a short reason or a missing status;
`409 VARIANT_INACTIVE`; `409 LEGACY_STATUS_FIXED` when another status is sent
for a unit whose status comes from its history; `409 UNIT_ALREADY_TRACKED`.
Warranty registration locks the same unit row, so the two cannot interleave.
Warranties, owners, claims, repairs and replacements are not changed. Each
link writes an inventory history entry (`legacy_linked`, with the variant and
the basis) and an audit entry (`inventory.legacy_unit_linked`).

Status changes by hand: in stock → unavailable, damaged, under repair;
unavailable → in stock, damaged; damaged → under repair, unavailable; under
repair → in stock, damaged, unavailable; returned → in stock, damaged, under
repair, unavailable (manager only, `403 MANAGER_REQUIRED`). Other changes:
`409 INVALID_TRANSITION`; the same status: `409 STATUS_UNCHANGED`; back to
stock with an active warranty: `409 UNIT_UNDER_WARRANTY`; a unit registered
before stock tracking: `409 UNIT_NOT_TRACKED`.

### Changes to existing endpoints

- `POST /warranties`: a tracked unit must be in stock, sold or issued as a
  replacement (`409 UNIT_NOT_AVAILABLE` for damaged, under repair, reserved,
  returned or unavailable units). Registering a warranty for an in-stock unit
  marks it sold, in the same transaction, with a history entry
  (`warranty_registered`). Untracked units behave exactly as before.
- `POST /replacements/{id}/finalize`: a tracked replacement unit must be in
  stock (`409 REPLACEMENT_ITEM_UNAVAILABLE`); it becomes `replaced` (issued as
  a warranty replacement) with a history entry (`replacement_issued`).
- `GET /product-items`: `imei` also matches the second IMEI; the
  `eligible_for_warranty` filter leaves out tracked units that are not
  available. Unit answers add `stockStatus`, `secondaryImei`, `color` and
  `variantId` (all `null` for untracked units).
- `POST /products/{id}/items`: also refuses an IMEI used as any unit's second
  IMEI. Units registered here stay untracked.
- `PATCH /products/{id}`: changing the brand or category text of a product
  linked to the catalog answers `409 CATALOG_MANAGED` (edit it in the
  catalog). Products not linked to the catalog keep the old rules.
- `GET /dashboard`: `system.migrations` lists 007–010 (010 is optional:
  the application works without it).
- Any route that needs a session (final corrections): a request with an
  unknown or stale session cookie answers `401` without any `Set-Cookie`.
  Before, it sent an expiring cookie for the id it was given, and the browser
  could apply that after a new sign-in had already set a fresh cookie (seen
  as an intermittent Firefox sign-out in the end-to-end runner). A known
  session that has expired, or holds no signed-in user, is still ended with an
  expiring cookie, and signing out is unchanged.

### Unchanged

Warranty, claim, repair and replacement rules, QR verification, reports,
notifications, CSV export, every Phase 5 permission, and authentication apart
from the unknown-session answer above.

## Phase 6C–6H: store, orders, payments, returns and reports

Online store and sales, as implemented on 25 December 2026: the public
storefront (6C), customer accounts (6D), cart and online checkout (6E),
simulated payments (6F), the in-store point of sale, hand-over and purchase
linking (6G), and returns and sales reports (6H). Handlers:
`api/controllers/StorefrontController.php`, `AccountController.php`,
`OrderController.php`, `PosController.php`, `ReturnController.php`,
`StoreAdminController.php` and `SalesReportController.php`. Shared rules are in
`api/helpers/commerce.php`. All paths are under `/api/v1`.

### Rules for every new endpoint

**Access.**

- **Public routes.** These need no session and no CSRF token:
  - `GET /store/settings`, `GET /catalog/home`, `GET /catalog/products` and
    `GET /catalog/products/{slug}`;
  - `POST /catalog/quote`, `POST /auth/register` and `POST /auth/verify-email`.
    These three accept `Content-Type: application/json` only (otherwise
    `415 UNSUPPORTED_MEDIA_TYPE`), so a cross-site form cannot post to them.
  - RC2: `POST /auth/session` (sign-in) is JSON only as well. Before, a
    cross-site `text/plain` form whose body happened to be valid JSON could sign
    a visitor in to an account the attacker controls (login CSRF).
  - RC2: sign-in failures are also counted per email address, also for an
    address without an account (only a hash of the address is stored), so the
    `429 LOGIN_THROTTLED` answer does not reveal which addresses have accounts.

  They add to the public routes in "Status and conventions" and Phase 5C.
- **Every other route** needs a session. Writes need `X-CSRF-Token`, and the
  Phase 4 password-change gate applies. A role that is not listed for an
  endpoint gets `403 FORBIDDEN`.
- **Administrators** can read orders, returns and reports but cannot process
  them. This is the operational read-only rule of earlier phases.

**Migrations.** Without the migrations a feature needs, its endpoints answer
`503 MIGRATION_REQUIRED`:

| Feature | Migrations |
|---|---|
| Storefront catalog routes | 007–009 |
| Registration, email confirmation, store settings, delivery zones | 011 |
| Addresses, wishlist, cart, devices | 011 and 012 |
| Orders, payments, point of sale, purchase linking, link reviews, sales reports | 007–009 and 011–013 |
| Returns | 007–009 and 011–014 |

`GET /store/settings` works without them: it returns the default texts. Its
`storeReady` flag says whether the catalog and inventory migrations (007–009)
are applied, and `ordersReady` whether 011–013 are.

**Unknown fields.** Every new write endpoint that reads a body lists the fields
it accepts and refuses any other with `422 VALIDATION_FAILED`. The detail is
`body` / `INVALID_FIELDS`, or `INVALID_VALUE` on the named field where the
handler checks the body as a whole. For example, public registration refuses
`role` and `roleId`.

**JSON bodies.** An endpoint that reads a body needs a JSON object, even when
every field is optional: send `{}`. An empty body gives `400 INVALID_JSON`.
`PUT /me/wishlist/{productId}` and `POST /me/email-verification` read no body,
and `POST /returns/{id}/receive` accepts an empty body or `{}`.

**Server-side prices.** Money follows the Phase 6B rules: USD, handled in whole
cents, answered as two-decimal strings. Prices, discounts, delivery fees, stock
and payment status always come from the database.

- **What a client sends.** Online, a client says which variant, which colour
  and how many. At the counter, staff send which unit (`productItemId`) and an
  optional `discount`.
- **Checkout.** It sends only `expectedTotal`, the total the customer was shown.
  The server works out the total again under lock and refuses any difference
  with `409 PRICE_CHANGED`. The details give the new total.
- **Cart lines.** A line may carry `price`, the unit price the customer saw. It
  is only compared with the current price, never charged.
- **Stock.** Customers never see exact stock counts. Availability is a band
  (`in_stock`, `low_stock`, `out_of_stock`). A line that asks for more units
  than are free reports `availableQuantity`.

**Idempotency keys.** Checkout, counter sales, payments and refunds need a key.

- **Where to send it.** Use the `Idempotency-Key` header (CORS allows it) or
  the body field `idempotencyKey`. The header wins.
- **Format.** 8 to 64 letters, digits, `-` or `_`. A missing key returns `422`
  with detail `idempotencyKey` / `REQUIRED`. A malformed key returns
  `idempotencyKey` / `INVALID_VALUE`.
- **Repeats.** A request with a key that was already used is not processed
  again. It returns the first result with `200` (not `201`) and
  `meta.duplicate: true`. The body of the repeat is not compared with the first
  one.
- **Simultaneous requests.** Two requests with the same key at the same moment
  still give one order: a unique database key decides, and the other request
  gets the duplicate answer.

| Endpoint | Key is unique per | Repeat answer |
|---|---|---|
| `POST /orders` | customer | 200, the order first created with the key, `meta.duplicate: true` |
| `POST /pos/sales` | `customerId` | 200, the existing order, `meta.duplicate: true` |
| `POST /orders/{id}/payments` | order | 200, the payment first recorded, `meta.duplicate: true` |
| `POST /orders/{id}/refunds` | order; keys are shared with return refunds | 200, `meta.duplicate: true`. A key already used for a return's refund gives `409 IDEMPOTENCY_CONFLICT` |
| `POST /returns/{id}/refund` | order; keys are shared with order refunds | Once the return is `refunded`, any repeat answers 200 unchanged. A key already used for another refund gives `409 IDEMPOTENCY_CONFLICT` |

**Simulated payments.**

- **Nothing is charged** and no payment provider is contacted. The methods are
  `evc_plus`, `zaad`, `edahab` and `pay_at_store`, and the request chooses the
  result.
- **The `DEMO_PAYMENTS` switch** is `on` by default in development and `off` in
  production.
  - When it is off, these endpoints answer `503 PAYMENTS_UNAVAILABLE`: checkout,
    payments, payment resolution, order refunds and return refunds.
  - In production, `DEMO_PAYMENTS=on` also needs `ACADEMIC_DEMO_SITE=on`.
    Otherwise the Phase 5D configuration check answers every request with
    `500 CONFIGURATION_ERROR`.
- **No payment credentials, ever.** `assertNoPaymentCredentials` checks the
  bodies of checkout, counter sale, payment, payment resolution and both
  refunds. It runs before the field list.
  - It refuses a top-level field whose name, ignoring case and anything that is
    not a letter, is `pin`, `otp`, `password`, `cardNumber`, `card`, `cvv`,
    `cvc`, `expiry`, `iban`, `accountNumber`, `bankPassword`, `securityCode` or
    `passcode`.
  - The value does not matter. The answer is `422 VALIDATION_FAILED` with detail
    code `CREDENTIALS_NOT_ACCEPTED`, and nothing is stored.
- **Marking.** Payment and refund records carry `simulated: true` and the
  references `DEMO-PAY-…` and `DEMO-REF-…`. Payment, resolution and refund
  answers add `meta.simulated: true`. Orders carry `isDemo`, and the sales report
  carries `demonstrationData`.

**Reservations.** An order reserves specific units (stock status `reserved`) as
soon as it is created.

- **Holding time.** An unpaid order holds its units until `reservedUntil`, which
  is `ORDER_RESERVATION_HOURS` (24) after creation.
- **Expiry.** An unpaid `pending`, `confirmed`, `preparing` or
  `ready_for_pickup` order is cancelled at that time.
  - Its `cancelReason` becomes `reservation_expired`.
  - Its units go back to stock, and its pending payments are cancelled.
  - The check runs lazily, at most 10 orders at a time, on these requests:
    catalog reads and quotes, `GET /me/cart`, checkout, order reads, payments
    and `GET /pos/units`. `php cli/orders.php` runs it in bulk.
- **Limit.** A customer may hold at most `MAX_OPEN_UNPAID_ORDERS` (3) unpaid
  online orders at a time.

**Warranties start at hand-over.** A sold unit's warranty is created only once
the unit is paid for and handed over. That happens through
`POST /orders/{id}/handover`, or through an exchange.

- **Dates.** Coverage starts on the hand-over business date. The purchase date
  is the payment date.
- **Copied details.** The warranty keeps a copy of the sale price, the discount,
  the English and Somali terms, and the order number (`DE-YYMMDD-NNNNN`) as its
  receipt reference.

**Privacy and scope.**

- **Other customers' records.** Customers reach only their own orders, payments,
  returns, addresses and cart items. Another customer's resource answers
  `404 NOT_FOUND`, exactly like an unknown id. A payment answers "The requested
  payment was not found." in both cases.
- **Unit identifiers.** In an order, a unit's `serialNumber`, `imei` and
  `secondaryImei` are `null` for the customer until that unit has been handed
  over (unit status `sold`). Store roles always see them.
- **Storefront answers** never contain serial numbers, IMEIs, acquisition costs,
  supplier references, inventory notes or exact stock counts.
- **Order history notes.** A note written by a store user (staff, manager or
  administrator) is `null` for the customer. The customer sees their own notes
  and the system's. `by` (the actor's name) is shown to store roles only;
  `byRole` is shown to everyone.
- **Return details.** `decidedBy` and `inspectionNote` are `null` for customers.

**Notices.** Notifications use the new category `order` (see "Changes to
existing endpoints" below).

- **Customer.** Order events go to the customer in the app and, subject to
  their preferences, by email. They cover placement, payment, status changes,
  cancellation, reservation expiry and refunds. Return steps and link-review
  decisions are in-app notices.
- **Staff and managers** get in-app notices for new online orders, payments and
  cancellations.
- **Managers** are also told about discounts waiting for approval, return
  requests and purchase-link reviews.

### Storefront (public)

| Method and path | Request | Success; notable errors |
|---|---|---|
| `GET /store/settings` | none | 200 `{storeName, cityEn, citySo, phone, whatsapp, email, addressEn, addressSo, openingHoursEn, openingHoursSo, warrantyTermsEn, warrantyTermsSo, deliveryNoteEn, deliveryNoteSo, currency: "USD", pickupFee: "0.00", deliveryZones: [{id, nameEn, nameSo, fee, isDemo}], returnWindowDays, reservationHours, demoPayments, paymentMethods, storeReady, ordersReady, categories: [{slug, nameEn, nameSo}]}`. Business details that are not set are `null`, never invented. `paymentMethods` is empty when demo payments are off |
| `GET /catalog/home` | none | 200 `{featuredSmartphones, featuredLaptops, newArrivals, offers}` (up to 8 product cards each), `brands: [{slug, name, products}]`, `counts: {categorySlug: n}`; 503 `MIGRATION_REQUIRED` |
| `GET /catalog/products` | Query: `category` (slug), `brand` (comma list, at most 20 slugs), `q`, `minPrice`, `maxPrice`, `ram`, `storage` (comma lists of GB values), `condition` (`new`, `used`, `refurbished`), `warranty` (minimum days, 1–3650), `inStock=1`, `onSale=1`, `ids` (comma list, at most 48), `sort` (`featured` (default), `newest`, `price_asc`, `price_desc`, `name`), `page` (1–1000), `perPage` (1–48, default 12) | 200 product cards; `meta {page, perPage, total, pages, facets: {brands, ram, storage, warrantyDays, conditions, priceMin, priceMax}}`; 422 `INVALID_VALUE` / money codes |
| `GET /catalog/products/{slug}` | Slug: `a-z`, `0-9`, `-`, up to 160 characters | 200 product page: `id, slug, name, brand, brandSlug, model, category {slug, nameEn, nameSo}, descriptionEn, descriptionSo, specifications, releaseYear, warrantyDays, warrantySummaryEn/So` (store terms when the product has none), `isFeatured, images [{url, thumbUrl, width, height, altEn, altSo, credit}], variants [{id, sku, condition, ramGb, storageGb, processor, label, listPrice, price, discountPercent, warrantyDays, stockBand, colors [{name, stockBand}]}], whatsappUrl` (null unless a WhatsApp number is set) and `related` (up to 4 cards); 404 `NOT_FOUND` for an unpublished or archived product |
| `POST /catalog/quote` | JSON only. `{lines: [{variantId, quantity?, color?, price?}], fulfilment?: "pickup" \| "delivery", deliveryZoneId?}`. At most 20 lines; `quantity` 1–10 (default 1); `color` up to 40 characters; lines for the same variant and colour are merged | 200 quote (below). Nothing is stored. 415; 422 `INVALID_FIELDS`, `TOO_MANY_LINES`, `INVALID_VALUE`, `DELIVERY_ZONE_UNKNOWN` (unknown or inactive zone) |

Only published, non-archived products that have at least one active variant are
listed. A product card has `id, slug, name, brand, brandSlug, category,
isFeatured, releaseYear, priceFrom` (the cheapest active variant) and
`listPrice` (`null` when that variant has no discount). It also has
`maxDiscountPercent, defaultVariantId, variantCount, conditions, warrantyDays`
(the longest), `stockBand` and `image {url, thumbUrl, altEn, altSo}` or `null`.

**Quote and cart answer** (also used by `/me/cart`):

```json
{
  "lines": [{ "variantId": 12, "productId": 4, "slug": "…", "name": "…", "brand": "…", "sku": "…",
              "variantLabel": "8 GB / 256 GB", "condition": "new", "ramGb": 8, "storageGb": 256, "color": "Black",
              "quantity": 1, "listPrice": "499.00", "unitPrice": "449.00", "discountPercent": 10, "lineTotal": "449.00",
              "warrantyDays": 365, "stockBand": "in_stock", "availableQuantity": null, "image": "…",
              "status": "ok", "priceChanged": false }],
  "itemCount": 1, "subtotal": "449.00", "savings": "50.00", "deliveryFee": "0.00", "deliveryZoneId": null,
  "total": "449.00", "currency": "USD", "issues": [], "orderable": true
}
```

- **Line `status`.** One of `ok`, `unavailable`, `out_of_stock` or
  `insufficient_stock`. Only `ok` lines count in the totals.
- **`issues`.** A list of `{variantId, code}`. The codes are `UNAVAILABLE`,
  `WARRANTY_POLICY_MISSING` (no warranty period configured: such a product
  cannot be sold), `OUT_OF_STOCK`, `INSUFFICIENT_STOCK` and `PRICE_CHANGED`.
- **Delivery without a zone.** A delivery quote without `deliveryZoneId` adds
  the issue `{variantId: null, code: "DELIVERY_ZONE_REQUIRED"}`.
- **`orderable`.** `false` when there are no lines or any issue other than
  `PRICE_CHANGED`.

### Customer accounts

All routes except the first two need a signed-in customer; other roles get
`403 FORBIDDEN`. Addresses, wishlist, cart and devices also need the account to
be linked to a customer record (`409 CUSTOMER_PROFILE_REQUIRED`).

| Method and path | Request | Success; notable errors |
|---|---|---|
| `POST /auth/register` | Public, JSON only. `{fullName, email, phone, password, passwordConfirm, language?}`, other fields refused | 202 (below); 415; 422; 429 `REGISTRATION_THROTTLED`; 503 `REGISTRATION_UNAVAILABLE` (outgoing mail not configured) or `MIGRATION_REQUIRED` |
| `POST /auth/verify-email` | Public, JSON only. `{token}` (43 characters, from the link's fragment) | 200 `{emailVerified: true}`; 410 `VERIFICATION_LINK_INVALID`; 422 `INVALID_FIELDS`; 429 `RATE_LIMITED` (20 failed attempts per address per hour) |
| `POST /me/email-verification` | No body | 202 `{sent: true, email` (masked)`, expiresInHours}`; 409 `ALREADY_VERIFIED`; 429 `RATE_LIMITED` (3 per account per hour); 503 `EMAIL_UNAVAILABLE` |
| `GET /me/addresses` | none | 200 `[{id, label, recipientName, phone, deliveryZoneId, deliveryZoneEn, deliveryZoneSo, deliveryZoneActive, addressLine, directions, isDefault}]` |
| `POST /me/addresses` | `{recipientName, phone, addressLine, label?, directions?, deliveryZoneId?, isDefault?}` | 201 address; 409 `ADDRESS_LIMIT` (10); 422 `INVALID_FIELDS`, `INVALID_PHONE`, `DELIVERY_ZONE_UNKNOWN` |
| `PATCH /me/addresses/{id}` | Any of the same fields | 200 address; 404; 422 |
| `DELETE /me/addresses/{id}` | none | 204; 404 |
| `GET /me/wishlist` | none | 200 `[{productId, slug, name, available, image, addedAt}]` |
| `PUT /me/wishlist/{productId}` | No body | 200 `{productId, saved: true}` (adding twice is harmless); 404 for an unpublished product; 409 `WISHLIST_LIMIT` (100) |
| `DELETE /me/wishlist/{productId}` | none | 204 |
| `POST /me/wishlist/merge` | `{productIds: [...]}` (at most 100) | 200 `{added}`; unpublished ids are skipped; 422 |
| `GET /me/cart` | Query `fulfilment`, `deliveryZoneId` (optional, to include the delivery fee) | 200 quote answer; each line adds `cartItemId` |
| `POST /me/cart/items` | `{variantId, quantity?, color?}` (`price` is accepted but ignored: the line records the current price) | 200 cart; 409 `UNAVAILABLE` (not on sale), `CART_FULL` (20 lines); 422. The quantity is added to an existing line, capped at 10. Stock is not checked here: the cart shows each line's status |
| `PATCH /me/cart/items/{id}` | `{quantity?, acceptPrice?: true}`, at least one | 200 cart; 404; 409 `UNAVAILABLE`; 422 `INVALID_FIELDS` |
| `DELETE /me/cart/items/{id}` | none | 200 cart (not 204); 404 |
| `POST /me/cart/merge` | `{lines}` (same line format as the quote) | 200 cart plus `skippedUnavailable`; 409 `CART_FULL`; 422 |
| `GET /me/devices` | none | 200 devices (below); `meta {today, expiringWithinDays: 30}` |
| `POST /me/purchase-links` | `{code}` | 200 `{result: "linked", orderId}` or `{result: "already_linked"}`; 202 `{result: "review", reviewId}`; 403 `EMAIL_NOT_VERIFIED`; 422 `LINK_CODE_INVALID`; 429 `RATE_LIMITED` |

**Registration.**

- **The same answer for every accepted request:** 202 `{accepted: true,
  message, expiresInHours}`, whether the address is new or already has an
  account. The password is hashed in both cases, and the email is sent after
  the answer.
  - A new address gets a customer account (the customer role only) and a linked
    customer record. A confirmation link is emailed to
    `APP_PUBLIC_URL/web/?page=verify-email#token=…`.
  - A known address gets an "account exists" email instead, at most twice per
    hour.
- **Validation.** `fullName` is 2–160 characters (`INVALID_VALUE`). `email` must
  be valid (`INVALID_EMAIL`). `phone` must have 7–15 digits (`INVALID_PHONE`).
  `password` follows the Phase 2 policy (`PASSWORD_TOO_SHORT`,
  `PASSWORD_TOO_LONG`, `PASSWORD_WHITESPACE`, `PASSWORD_MATCHES_EMAIL`,
  `PASSWORD_TOO_SIMPLE`), and `passwordConfirm` must match it
  (`PASSWORD_MISMATCH`).
- **Language.** `language` is `en`; any other value means `so`.
- **Throttle.** `REGISTRATION_MAX_PER_IP` (5) registrations per network address
  per hour. The 429 answer carries `Retry-After`.
- **Confirmation links** carry 32 random bytes; only the SHA-256 hash is stored.
  - A link works once and lasts `EMAIL_VERIFICATION_TTL_HOURS` (24).
  - A newer link, or a change of sign-in email, invalidates it.
  - An unknown, used, expired or invalidated link, or one for an inactive
    account, gets the same 410.
- **Before confirming**, a new customer can sign in, but cannot place orders or
  link store purchases (`403 EMAIL_NOT_VERIFIED`).

**Devices** (`GET /me/devices`): one entry per warranty of the customer.

- **Fields.** `warrantyId, productId, slug, name, brand, model, color, image,
  pricePaid, discount, purchaseDate, handoverDate, coverageStart, expiresOn,
  receiptReference, termsEn, termsSo, replacesWarrantyId, replacedByWarrantyId,
  openClaims, canClaim`. The sale fields are `null` for warranties that were
  not created by a sale.
- **Progress fields**, computed from the stored dates and today's business date:
  - `status`: `upcoming`, `active`, `expiring` (30 days or fewer left),
    `expired`, `revoked` or `transferred`;
  - `remainingDays`, `elapsedDays`, `totalDays`;
  - `percentRemaining`, which is never 0 while the device is still covered.
- **`canClaim`** is true for an `active` or `expiring` warranty without an open
  claim.

**Purchase linking** attaches an in-store purchase to an online account.

- **The code.** Staff issue it with `POST /orders/{id}/link-code`. The customer
  needs a confirmed email address. Spaces, dashes and letter case in the code
  are ignored.
- **Automatic link.** The purchase is linked at once when:
  - the in-store customer record's email equals the account's confirmed email;
  - the record is not linked to another account;
  - the account has no purchases of its own.

  If the account has no customer record, the in-store record becomes its
  record. If it has one without purchases, the in-store record is merged into
  it.
- **Manager review.** Any other case goes to a manager (202). The review reason
  is `customer_already_linked`, `contact_mismatch` or `account_has_purchases`.
  A phone number, receipt number, email or IMEI alone never links records.
- **Single use.** The code is used up in both cases.
- **Invalid codes.** An unknown, used, revoked or expired code, or a code with
  5 failed attempts, gets the same `422 LINK_CODE_INVALID`.
- **Throttle.** After 5 failures per account, or 20 per network address, within
  an hour, the answer is `429 RATE_LIMITED`.

### Orders

Statuses: `pending`, `confirmed`, `preparing`, `ready_for_pickup`,
`out_for_delivery`, `delivered`, `completed`, `cancelled`, `returned`,
`refunded`. "Open" means `pending` through `out_for_delivery`.

- **`paymentStatus`:** `unpaid`, `paid`, `partially_refunded`, `refunded`.
- **`discountApproval`:** `not_required`, `pending`, `approved`, `rejected`.
- **`channel`:** `online`, `in_store`.
- **`fulfilment`:** `pickup`, `delivery`.

| Method and path | Roles | Request | Success; notable errors |
|---|---|---|---|
| `POST /orders` | customer | See "Checkout" | 201 order detail, `meta.duplicate: false`; repeat 200, `meta.duplicate: true`; 403 `EMAIL_NOT_VERIFIED`; 409 `TOO_MANY_OPEN_ORDERS`, `TOO_MANY_UNITS_HELD`, `CART_NOT_ORDERABLE`, `PRICE_CHANGED`, `INSUFFICIENT_STOCK`, `CUSTOMER_PROFILE_REQUIRED`, `CUSTOMER_MERGED`, `WARRANTY_POLICY_MISSING`; 422; 503 `PAYMENTS_UNAVAILABLE` |
| `GET /orders` | customer (own), staff, manager, administrator | Query: `status` (a status or `open`), `channel`, `fulfilment`, `paymentStatus`, `discountApproval=pending`, `q` (store roles only: order number, customer name, phone, email), `page`, `limit` (1–100, default 25) | 200 `[{id, orderNumber, channel, status, fulfilment, total, paymentMethod, paymentStatus, discountApproval, customerName, units, firstItem, reservedUntil, createdAt, isDemo}]`, `meta {page, limit, total, pages}`; 422 |
| `GET /orders/{id}` | customer (own), staff, manager, administrator | none | 200 order detail; 404 |
| `POST /orders/{id}/cancel` | customer (own online order), staff, manager | `{reason?}` (up to 200 characters) | 200 order detail; 403 `FORBIDDEN` (customer, in-store sale), `MANAGER_REQUIRED` (staff, order not unpaid); 409 `INVALID_STATE`, `PARTIALLY_HANDED_OVER` |
| `POST /orders/{id}/status` | staff, manager | `{status, note?}` (note up to 200 characters) | 200 order detail; 409 `INVALID_TRANSITION`, `PAYMENT_REQUIRED`, `DISCOUNT_APPROVAL_PENDING`; 422 `INVALID_VALUE`, `USE_CANCEL` |
| `POST /orders/{id}/payments` | customer (own online order), staff, manager | `{method, scenario?, idempotencyKey}` | 201 `{payment, order}`, `meta {duplicate: false, simulated: true}`; repeat 200 `meta.duplicate: true`; 403 `FORBIDDEN`; 409 `PAY_AT_STORE`, `ALREADY_PAID`, `RESERVATION_EXPIRED`, `INVALID_STATE`, `DISCOUNT_APPROVAL_PENDING`, `PAYMENT_PENDING`; 422 `CREDENTIALS_NOT_ACCEPTED`; 503 `PAYMENTS_UNAVAILABLE` |
| `POST /demo-payments/{id}/resolve` | customer (own online order), staff, manager | `{outcome: "success" \| "failure"}` and nothing else | 200 order detail, `meta.simulated: true`; 403 `FORBIDDEN`; 404; 409 `PAYMENT_NOT_PENDING`, `INVALID_STATE`; 422; 503 `PAYMENTS_UNAVAILABLE` |
| `POST /orders/{id}/handover` | staff, manager | `{confirmHandover: true, unitIds?}` | 200 `{warranties, remainingUnits, order}`; 409 `PAYMENT_REQUIRED`, `INVALID_STATE`, `NOTHING_TO_HAND_OVER`, `WARRANTY_POLICY_MISSING`, `WARRANTY_OVERLAP`; 422 `CONFIRMATION_REQUIRED`, `UNIT_NOT_PENDING` |
| `POST /orders/{id}/refunds` | manager | `{reason, idempotencyKey, amount?}` | 201 `{order}`, `meta {duplicate: false, simulated: true}`; repeat 200; 409 `USE_RETURNS`, `CANCEL_TO_REFUND`, `NOT_PAID`, `IDEMPOTENCY_CONFLICT`; 422 `REFUND_TOO_LARGE`, `CREDENTIALS_NOT_ACCEPTED`; 503 `PAYMENTS_UNAVAILABLE` |
| `POST /orders/{id}/discount-decision` | manager | `{decision: "approve" \| "reject", note?}` | 200 order detail; 409 `INVALID_STATE` (no discount waiting), `PARTIALLY_HANDED_OVER`; 422 |
| `POST /orders/{id}/link-code` | staff, manager | `{}` (an empty object; no fields) | 201 `{code, expiresAt, validForDays}`; 409 `INVALID_STATE`, `ALREADY_LINKED`; 422 `INVALID_FIELDS`; 429 `RATE_LIMITED` (5 codes per order per day) |

A customer asking for another customer's order, payment or return gets `404`,
as described under "Privacy and scope".

#### Checkout (`POST /orders`)

Body fields (any other is refused with `INVALID_FIELDS`):

| Field | Required | Meaning |
|---|---|---|
| `idempotencyKey` | yes (or the header) | Checked right after the field list. A repeat returns the order first created with the key |
| `fulfilment` | yes | `pickup` or `delivery` |
| `paymentMethod` | yes | `evc_plus`, `zaad`, `edahab` or `pay_at_store`. `pay_at_store` is for pickup only (`PAYMENT_METHOD_NOT_ALLOWED`) |
| `expectedTotal` | yes | The total the customer confirmed (zero allowed). Any difference gives `409 PRICE_CHANGED` |
| `lines` | no | Same format as the quote. Without it the server cart is ordered, and it is emptied on success. Empty gives `CART_EMPTY` |
| `deliveryZoneId` | delivery | Overrides a saved address's zone. Missing: `DELIVERY_ZONE_REQUIRED`. Unknown or inactive: `DELIVERY_ZONE_UNKNOWN` (never treated as free) |
| `addressId` | delivery, or `address` | One of the customer's saved addresses (detail `addressId` / `NOT_FOUND` otherwise) |
| `address` | delivery, or `addressId` | `{recipientName, phone, addressLine, directions?}` |
| `saveAddress` | no | `true` saves a typed `address` |

What happens, in one transaction:

1. **Checks before the transaction.**
   - Demo payments must be on, the customer's email confirmed and the customer
     record present.
   - Payment credentials and unknown fields are refused.
   - The key is checked; a repeat ends here.
   - Then `fulfilment`, `paymentMethod`, `expectedTotal`, the lines and the
     delivery address are validated.
2. **Open-order limits.** The customer row is locked, then the count of open
   unpaid online orders is checked (`TOO_MANY_OPEN_ORDERS`, 3 by default). RC2:
   then the devices held by the customer's online orders that are not handed
   over yet, paid or not, plus this order's must not exceed
   `MAX_OPEN_ONLINE_UNITS` (10 by default; `409 TOO_MANY_UNITS_HELD`). Simulated
   payments cost nothing, so without this a paid order could keep stock from
   other customers. Larger purchases are made at the store. A customer record
   merged into another gives `409 CUSTOMER_MERGED`.
3. **Fresh quote.** The variant rows are locked in id order and the quote is
   worked out again. Any blocking issue gives `409 CART_NOT_ORDERABLE`, whose
   details carry each line's issue code.
4. **Delivery fee and total.** The fee is read under lock and the total is
   compared. A difference, or a line `price` that no longer matches, gives
   `409 PRICE_CHANGED`. When the server cart is ordered, only `expectedTotal`
   is compared.
5. **Order and reservation.** The order is created as `pending` with
   `reservedUntil` set. Units are reserved, the earliest acquired first.
   - If units were taken meanwhile: `409 INSUFFICIENT_STOCK`.
   - Customer, product, variant and warranty details are copied onto the order,
     so later catalog changes do not rewrite it.
   - An order from the server cart empties the cart, and `saveAddress: true`
     saves the typed address.

The answer is the order detail with status `201`.

#### Status changes (`POST /orders/{id}/status`)

| From | To |
|---|---|
| `pending` | `confirmed`. Needs a successful payment unless the order is Pay at Store or an in-store sale (`409 PAYMENT_REQUIRED`) |
| `confirmed` | `preparing` |
| `preparing` | `ready_for_pickup` (pickup orders only, else `409 INVALID_TRANSITION`), `out_for_delivery` (paid delivery orders only, else `409 PAYMENT_REQUIRED`) |
| `out_for_delivery` | `preparing` |
| `delivered` | `completed` |

Other changes are not made by this endpoint:

- `cancelled` is refused (`422 USE_CANCEL`); use the cancel action.
- Any other pair gives `409 INVALID_TRANSITION`. For `completed` or
  `delivered`, the message points to hand-over.
- `ready_for_pickup` and `out_for_delivery` move on only through hand-over.
- The system makes the remaining changes:
  - a successful payment moves `pending` to `confirmed`;
  - hand-over moves an order to `completed`, or `delivered` for online delivery;
  - returns move it to `returned`, then `refunded`, and an exchange moves it
    back;
  - cancellation, discount rejection and reservation expiry move it to
    `cancelled`.
- While `discountApproval` is `pending` or `rejected`, every change is refused
  (`409 DISCOUNT_APPROVAL_PENDING`).

#### Order detail and the `actions` object

`GET /orders/{id}` answers with these fields. Cancel, status, discount-decision
and payment resolution return the same object, and payments, hand-over and
refunds return it as `order`:

- **Order:** `id, orderNumber, channel, status, fulfilment`.
- **Delivery:** `deliveryZoneName, deliveryFee, recipientName, recipientPhone,
  addressLine, deliveryDirections`.
- **Customer:** `customer {id, name, phone, email, hasAccount}`. `hasAccount` is
  `null` for customers.
- **Money and dates:** `subtotal, discountTotal, total, currency, paymentMethod,
  paymentStatus, discountApproval, reservedUntil, createdAt, paidAt,
  handedOverAt, completedAt, cancelledAt, cancelReason, isDemo`.
- **`items[]`:** `id, productId, slug, variantId, sku, name, variantLabel,
  condition, color, quantity, listPrice, unitPrice, discountPerUnit, lineTotal,
  warrantyDays, warrantySummaryEn, warrantySummarySo, image` and `units[]`.
- **`units[]`:** `id, status, serialNumber, imei, secondaryImei, unitPrice,
  discount, handedOverAt, warrantyId, warrantyExpiresOn, warrantyRevoked,
  returnUntil, return, canRequestReturn`.
  - `return` is `{id, status}` of the unit's latest return, or `null`.
  - `canRequestReturn` is true for a handed-over `sold` unit within the return
    window, when no return for it is still open (`requested`, `approved`,
    `received` or `inspected`). After a rejected return the customer may ask
    again within the window.
- **Lists:** `history[] {from, to, note, at, by, byRole}`, `payments[] {id,
  method, scenario, status, amount, reference, simulated, createdAt,
  resolvedAt}` and `refunds[] {id, amount, reason, reference, simulated,
  createdAt}`.
- **`actions`:** described below.

`actions` tells the client what the caller may do now. The endpoints check
everything again.

| Action | Type | True (or filled) when |
|---|---|---|
| `pay` | boolean | Demo payments are on, the order is open and `unpaid`, no payment is `pending`, and `discountApproval` is neither `pending` nor `rejected`. The caller must be the customer of an online order that is not Pay at Store, or staff or a manager |
| `payMethods` | list | Customer: `evc_plus`, `zaad`, `edahab`, or none when the order is Pay at Store. Staff and manager: all four methods. Administrator: none |
| `cancel` | boolean | No unit has been handed over, and either: the customer of an online order in `pending` or `confirmed`; or staff or a manager for an order in `pending`, `confirmed`, `preparing` or `ready_for_pickup`. For staff, `paymentStatus` must be `unpaid`; a manager has no such limit (the same rule as the endpoint's `403 MANAGER_REQUIRED`) |
| `nextStatuses` | list | Staff and manager only: the changes in the table above from the current status. `ready_for_pickup` is left out for delivery orders, `out_for_delivery` unless the order is a paid delivery order, and `confirmed` for an unpaid online order not paid at the store. `cancelled` is never listed |
| `handOver` | boolean | Staff or manager, the order is `paid`, and its status allows hand-over: an in-store sale in `confirmed`, `preparing` or `ready_for_pickup`; an online pickup order in `ready_for_pickup`; an online delivery order in `out_for_delivery` |
| `decideDiscount` | boolean | Manager, `discountApproval` is `pending`, and the order is open |
| `refund` | boolean | Manager, demo payments are on, the order is no longer open, no handed-over unit is still `sold`, and `paymentStatus` is `paid` or `partially_refunded` |
| `issueLinkCode` | boolean | Staff or manager, the order's customer record has no online account, and the status is `completed` or `delivered` |

#### Payments (`POST /orders/{id}/payments`, `POST /demo-payments/{id}/resolve`)

- **`method`.** Required. Customers may use only `evc_plus`, `zaad` or `edahab`.
  Pay at Store is recorded by staff (`403 FORBIDDEN`), and customers cannot pay
  an in-store sale. A customer who chose Pay at Store at checkout does not pay
  that order online (`409 PAY_AT_STORE`). Staff and managers may record any of
  the four methods.
- **`scenario`.** One of:
  - `success` (default): the payment `succeeded`;
  - `failure`: `failed`;
  - `cancelled`: `cancelled`;
  - `pending`: stays `pending` until it is resolved.
- **Amount.** The payment amount is always the order total.
- **Refusals:**
  - `409 ALREADY_PAID`;
  - `409 RESERVATION_EXPIRED` (the order was cancelled by expiry, or
    `reservedUntil` has passed);
  - `409 INVALID_STATE` (the order is not open);
  - `409 DISCOUNT_APPROVAL_PENDING`;
  - `409 PAYMENT_PENDING` (another payment is still pending).
- **Success.** The order becomes `paid`: `paidAt` and `paymentMethod` are set,
  `reservedUntil` is cleared, and `pending` moves to `confirmed`.
- **Resolving a pending payment.** `POST /demo-payments/{id}/resolve` settles
  it.
  - A payment that already has a result gives `409 PAYMENT_NOT_PENDING`.
  - If `success` arrives after the order stopped being payable, the payment is
    cancelled and the answer is `409 INVALID_STATE`.
  - An unknown payment, and another customer's payment, both give the same 404.

#### Hand-over (`POST /orders/{id}/handover`)

- **Confirmation.** `confirmHandover: true` is required. It confirms that the
  devices were physically handed over (`CONFIRMATION_REQUIRED` otherwise).
- **`unitIds`.** Optional: 1 to 50 `items[].units[].id` values, for a partial
  hand-over. A unit that is not waiting on this order gives `UNIT_NOT_PENDING`.
- **Requirements.** The order must be `paid` (`409 PAYMENT_REQUIRED`) and in
  the status set listed under `handOver` (`409 INVALID_STATE`).
- **Effect on each unit.** It becomes `sold`, and its warranty is created with
  a new QR code.
- **Answer.** `warranties[] {unitId, productItemId, id, qr {opaqueToken,
  verificationUrl}, expiresOn, coverageStart}`. The raw QR token is returned
  only here.
- **When nothing is left to hand over**, the order becomes `completed`, or
  `delivered` for online delivery. Otherwise the status stays and the history
  records a partial hand-over.

#### Cancelling, refunds and discount decisions

- **Cancel.**
  - Customers can cancel their own online order in `pending` or `confirmed`.
    Staff and managers can cancel an order in `pending`, `confirmed`,
    `preparing` or `ready_for_pickup`. Otherwise: `409 INVALID_STATE`.
  - Staff can cancel only unpaid orders (`403 MANAGER_REQUIRED`).
  - Once any unit has been handed over, the answer is
    `409 PARTIALLY_HANDED_OVER`: use a return.
  - Cancelling releases the reserved units, cancels pending payments and
    refunds what was paid, in full (simulated), in the same transaction.
- **Refund** (manager).
  - `amount` is optional. The default is what remains of the payment. The
    amount must be greater than zero and no more than what remains
    (`422 REFUND_TOO_LARGE`, detail `amount`).
  - An order without a successful payment gives `409 NOT_PAID`.
  - Once a device has been handed over, the answer is `409 USE_RETURNS`: such
    devices are refunded through Returns, so each one is inspected and its
    warranty closed.
  - An order that is still open (`pending` to `out_for_delivery`) gives
    `409 CANCEL_TO_REFUND`: cancelling it refunds the payment in full and
    releases its units, while a refund alone would leave it unable to be
    handed over.
  - So a direct refund applies to a closed order whose devices were all
    returned or never handed over, for example the delivery fee left after
    every device came back through Returns. It changes `paymentStatus` to
    `partially_refunded` or `refunded`.
- **Discount decision** (manager).
  - It applies to a counter sale whose discount is waiting (`409 INVALID_STATE`
    otherwise).
  - `approve` lets payment and status changes continue.
  - `reject` cancels the order and releases its units.
- **Link code** (staff, manager).
  - It is issued for a `completed` or `delivered` order whose customer has no
    online account (`409 INVALID_STATE`, `409 ALREADY_LINKED` otherwise).
  - `code` looks like `XXXX-XXXX-XXXX-XXXX`: 16 characters from a 31-symbol
    alphabet without look-alike characters.
  - It is shown once and stored only as a hash. It is valid for
    `PURCHASE_LINK_TTL_DAYS` (30) days.
  - Issuing a new code revokes older unused ones.

### Point of sale

| Method and path | Roles | Request | Success; notable errors |
|---|---|---|---|
| `GET /pos/units` | staff, manager | Query `q`: at least 4 characters, matched as a prefix of the IMEI, second IMEI or serial number | 200 up to 20 units, in-stock first: `[{productItemId, serialNumber, imei, secondaryImei, color, stockStatus, sellable, variantId, sku, name, variantLabel, listPrice, price, warrantyDays, staffDiscountLimit, image}]`, `meta.staffDiscountLimitPercent`; 422 |
| `POST /pos/sales` | staff, manager | `{customerId, items: [{productItemId, discount?}], idempotencyKey, note?}` (1–20 items; no price field) | 201 order detail, `meta.duplicate: false`; repeat 200 `meta.duplicate: true`; 404 (customer); 409 `UNIT_NOT_AVAILABLE`, `CUSTOMER_MERGED`, `TRY_AGAIN`; 422 `INVALID_FIELDS`, `DUPLICATE_UNIT`, `UNIT_NOT_FOUND`, `DISCOUNT_TOO_LARGE`, `CREDENTIALS_NOT_ACCEPTED` |

- **Customer.** `customerId` is an existing customer record, registered with
  `POST /customers` first.
- **Price.** Each unit is priced at its variant's current selling price.
- **`discount`.** Optional, per unit, in USD, and smaller than the unit's price
  (`DISCOUNT_TOO_LARGE`).
- **Units.** They must be tracked inventory units (`UNIT_NOT_FOUND`) that are
  `in_stock`. Their configuration must be active, not archived and have a
  warranty period. Otherwise: `409 UNIT_NOT_AVAILABLE`.
- **The sale.** It becomes an order with `channel: "in_store"`,
  `fulfilment: "pickup"` and status `confirmed`. Its units are reserved, and
  `reservedUntil` applies as for online orders. `note` (up to 200 characters)
  is added to the first history entry.
- **Discount approval.**
  - A discounted sale made by a manager is `approved`.
  - A staff sale is `pending` when any unit's discount is more than
    `STAFF_DISCOUNT_LIMIT_PERCENT` (5 %) of that unit's selling price. Managers
    are notified.
  - It is `not_required` when there is no discount or every discount is within
    the limit.
  - While a discount is pending, payment and status changes are refused
    (`409 DISCOUNT_APPROVAL_PENDING`).
- **Next steps.** Payment (`POST /orders/{id}/payments`) and hand-over
  (`POST /orders/{id}/handover`) use the order endpoints. The warranty starts
  only after both.

### Returns

The demonstration policy is `RETURN_WINDOW_DAYS` (7) calendar days after the
hand-over business date, inclusive.

| Step | Status change | Who |
|---|---|---|
| Request | new `requested` | customer (own handed-over unit), staff, manager |
| Decision | `requested` → `approved` or `rejected` | manager |
| Receive | `approved` → `received`: the unit's stock status becomes `returned`, its order unit becomes `returned`, and its warranty is revoked | staff, manager |
| Inspect | `received` → `inspected`: `resellable` keeps stock status `returned`; `damaged` or `faulty` moves the unit to `damaged` | staff, manager |
| Refund | `inspected` → `refunded`: simulated refund of the price paid for that unit | manager |
| Exchange | `inspected` → `exchanged`: another in-stock unit of the same variant is handed over at once, with a new warranty for the line's full warranty period from today | staff, manager |

A returned unit is never put back on sale automatically. Only a manager can
move a returned unit back to stock, with `POST /inventory/units/{id}/status`.

When every unit of a `completed` or `delivered` order has been received back,
the order becomes `returned`. A refund then makes it `refunded`, and an
exchange moves it back to `completed` or `delivered`.

| Method and path | Roles | Request | Success; notable errors |
|---|---|---|---|
| `POST /returns` | customer (own), staff, manager | `{orderItemUnitId, reason, preferredResolution?}`. `orderItemUnitId` is an `items[].units[].id` value. `reason` is up to 500 characters. `preferredResolution` is `refund` (default) or `exchange` | 201 return detail; 404; 409 `NOT_RETURNABLE` (not handed over or not `sold`), `RETURN_WINDOW_CLOSED`, `RETURN_ALREADY_OPEN`; 422 |
| `GET /returns` | customer (own), staff, manager, administrator | Query `status` (`requested`, `approved`, `rejected`, `received`, `inspected`, `refunded`, `exchanged`, `closed` or `open`; RC2: `closed` lists every finished return (`rejected`, `refunded`, `exchanged`, and the reserved schema status `closed`, which no workflow sets), the counterpart of `open`), `page`, `limit` | 200 `[{id, status, preferredResolution, inspectionResult, orderNumber, customerName, product, variantLabel, createdAt}]`, `meta {page, limit, total, pages}`; 422 |
| `GET /returns/{id}` | customer (own), staff, manager, administrator | none | 200 return detail; 404 |
| `POST /returns/{id}/decision` | manager | `{decision: "approve" \| "reject", note?}`; `note` (up to 255 characters) is required to reject | 200; 409 `INVALID_STATE`; 422 `REQUIRED`, `INVALID_VALUE` |
| `POST /returns/{id}/receive` | staff, manager | Empty body or `{}` | 200; 409 `INVALID_STATE`, `OPEN_CLAIM` (the device has an open warranty claim); 422 `INVALID_FIELDS` |
| `POST /returns/{id}/inspect` | staff, manager | `{result: "resellable" \| "damaged" \| "faulty", note?}` | 200; 409 `INVALID_STATE`; 422 |
| `POST /returns/{id}/refund` | manager | `{idempotencyKey}` and nothing else | 200 return detail, `meta.simulated: true`; 409 `INVALID_STATE`, `NOT_PAID`, `IDEMPOTENCY_CONFLICT`; 422 `REFUND_TOO_LARGE`, `CREDENTIALS_NOT_ACCEPTED`; 503 `PAYMENTS_UNAVAILABLE` |
| `POST /returns/{id}/exchange` | staff, manager | `{productItemId}` and nothing else: an in-stock inventory unit of the same variant | 200 `{warranty: {id, qr, expiresOn, coverageStart}, return}`; 409 `INVALID_STATE`, `EXCHANGE_UNIT_INVALID`, `WARRANTY_OVERLAP` |

A step taken in the wrong status gives `409 INVALID_STATE`.

The return detail has these fields: `id, orderId, orderNumber, customerName,
orderItemUnitId, product, variantLabel, serialNumber, imei, pricePaid,
handoverDate, returnUntil, reason, preferredResolution, status, decisionNote,
decidedBy, decidedAt, receivedAt, inspectionResult, inspectionNote, inspectedAt,
warrantyRevoked, exchangeUnitId`. It also has `refund {amount, reference,
simulated: true, createdAt}` or `null`, `createdAt`, and
`actions {decide, receive, inspect, refund, exchange}`:

- `decide`: a manager, while the return is `requested`;
- `receive`: staff or a manager, while it is `approved`;
- `inspect`: staff or a manager, while it is `received`;
- `refund`: a manager, while it is `inspected` and demo payments are on;
- `exchange`: staff or a manager, while it is `inspected`.

### Store administration and account-link reviews

| Method and path | Roles | Request | Success; notable errors |
|---|---|---|---|
| `GET /admin/store-settings` | administrator | none | 200 `[{key, value, isDefault, maxLength, updatedAt}]`, `meta {demoPayments, returnWindowDays, reservationHours}` |
| `PUT /admin/store-settings` | administrator | `{settings: {key: value \| null}}` and nothing else; a non-empty object | 200 same as GET; 422 `UNKNOWN_SETTING`, `INVALID_VALUE`, `INVALID_PHONE`, `INVALID_EMAIL` |
| `GET /admin/delivery-zones` | administrator, manager | none | 200 `[{id, nameEn, nameSo, fee, isActive, isDemo, sortOrder, orders, updatedAt}]` |
| `POST /admin/delivery-zones` | administrator | `{nameEn, nameSo, fee, isActive?, isDemo?, sortOrder?}`. The names are up to 80 characters. `fee` is 0–1000.00. `sortOrder` is 0–1000 | 201 zone; 409 `DUPLICATE_ZONE`; 422 `PRICE_TOO_HIGH`, `INVALID_FIELDS` |
| `PATCH /admin/delivery-zones/{id}` | administrator | Any of the same fields | 200 zone; 404; 409 `DUPLICATE_ZONE` (renamed to a name another zone uses); 422 |
| `GET /account-link-reviews` | manager, administrator | Query `status`: `pending` (default), `approved` or `rejected` | 200, up to 100, newest first: `[{id, reason, status, account {userId, name, email}, storeCustomer {id, name, email, phone, linkedToAnotherAccount}, orderNumber, decidedBy, decisionNote, createdAt}]` |
| `POST /account-link-reviews/{id}/decision` | manager | `{decision: "approve" \| "reject", note}`. `note` is required (up to 255 characters): how the identity was checked | 200 `{id, decision: "approved" \| "rejected"}`; 404; 409 `INVALID_STATE` (already decided), `CANNOT_APPROVE` (the store record belongs to another account or was merged) |

- **Setting keys** are snake_case: `store_name`, `store_city_en`,
  `store_city_so`, `store_phone`, `store_whatsapp`, `store_email`,
  `store_address_en`, `store_address_so`, `opening_hours_en`,
  `opening_hours_so`, `warranty_terms_en`, `warranty_terms_so`,
  `delivery_note_en` and `delivery_note_so`.
- **Setting values.** `null` or an empty string restores the default. Phone
  values need 7–15 digits.
- **Approving a link review** links the in-store record to the account, or
  merges it into the account's own customer record. When records are merged,
  the orders, warranties and returns move to the account's record. The account
  holder is notified either way.

### Sales reports

| Method and path | Roles | Request | Success; notable errors |
|---|---|---|---|
| `GET /reports/sales` | manager, administrator | Query `from`, `to` (`YYYY-MM-DD` business dates; default: the last 30 days up to today) | 200 report; 422 `INVALID_DATE`, `INVALID_RANGE` (`from` after `to`, or more than 366 days apart) |
| `GET /reports/sales/export` | manager, administrator | Same as above | 200 CSV; same errors |

The report has these parts:

- **Header fields:** `from`, `to`, `currency` and `demonstrationData`.
- **`summary`:** `ordersPlacedOnline`, `ordersPlacedInStore`, `ordersCancelled`,
  `openUnpaidOrdersExcluded`, `unitsSold`, `grossRevenue`, `deliveryFees`,
  `catalogDiscounts`, `staffDiscounts`, `refundCount`, `refunds`, `netRevenue`,
  `warrantiesRegistered`, `warrantiesExpiringWithin30Days`, `claimsOpened`,
  `repairsCompleted`, `replacementsCompleted`, `customers`,
  `customersWithOnlineAccount` and `newSelfRegistrations`.
- **Breakdowns:** `byChannel`, `byBrand` and `byCategory` (`units`, `revenue`),
  and `bestSellers`.
- **`daily`:** `{date, units, revenue, refunds}` for every date in the range.
- **`stock`:** `byStatus`, and `lowStock`, which lists up to 25 active variants
  at or below their low-stock level.

Revenue rules:

- **When a unit counts.** On the business date it was handed over, and only if
  its order was paid (`paid`, `partially_refunded` or `refunded`). Pending,
  unpaid and cancelled orders never count.
- **Exchanges.** Units given in an exchange are not counted again.
- **Delivery fees** count when the whole order was handed over.
- **Refunds** are subtracted on the date they were made:
  `netRevenue = grossRevenue + deliveryFees - refunds`.
- **`bestSellers`** holds the 10 products with the highest revenue, listed by
  units sold.

The CSV export:

- **Content.** It holds the same figures: a title row marked as demonstration
  data, the summary, then the sections Sales channel, Brand, Category, Best
  sellers, Daily and Low stock.
- **Format.** A UTF-8 byte-order mark, CRLF line endings, and the same quoting
  and formula protection as the warranty export (Phase 5D).
- **Headers.** `Content-Disposition: attachment;
  filename="dammaanad-sales_{from}_to_{to}_demo.csv"` and
  `Cache-Control: no-store`.
- **Built in memory.** Unlike the warranty export, it is not streamed and has
  no `X-Export-Row-Count` header.

### Changes to existing endpoints

- **`POST /auth/session` and `GET /me`.** With migration 011, a customer's
  profile adds `emailVerified`.
- **`PATCH /me`.** With migration 011, changing the sign-in email clears the
  confirmation. Open confirmation links stop working, and the new address must
  be confirmed before checkout or purchase linking.
- **`GET /inventory/units/{id}`** adds `returnedFaulty`. It is true when the
  unit's last customer return was inspected as `damaged` or `faulty` and the
  unit has not been sold since.
- **`POST /inventory/units/{id}/status`.** For such a unit, only a manager may
  set `in_stock` (`403 MANAGER_REQUIRED`), by any route. `allowedTransitions`
  leaves `in_stock` out for staff.
- **Notifications.** There is a new category, `order`, once migration 012 is
  applied. Customers get it in the app and by email; staff and managers in the
  app. `GET`/`PUT /me/notification-preferences` list it for those roles.
- **`GET /dashboard`.** `system.migrations` lists 011–014.
- **CORS.** `Access-Control-Allow-Headers` adds `Idempotency-Key`.
- **Configuration.** `DEMO_PAYMENTS` and `ACADEMIC_DEMO_SITE` must be `on` or
  `off`. Production with `DEMO_PAYMENTS=on` needs `ACADEMIC_DEMO_SITE=on`.
  Otherwise every request gets `500 CONFIGURATION_ERROR`.

### Error codes added in Phase 6C–6H

Top-level `error.code` values:

| Code | HTTP | Raised by |
|---|---|---|
| `PAYMENTS_UNAVAILABLE` | 503 | Checkout, payments, payment resolution, order and return refunds, when `DEMO_PAYMENTS` is off |
| `REGISTRATION_UNAVAILABLE` | 503 | `POST /auth/register` when outgoing mail is not configured |
| `EMAIL_UNAVAILABLE` | 503 | `POST /me/email-verification` when the email cannot be sent |
| `REGISTRATION_THROTTLED` | 429 | `POST /auth/register` |
| `RATE_LIMITED` | 429 | `POST /auth/verify-email`, `POST /me/email-verification`, `POST /me/purchase-links`, `POST /orders/{id}/link-code` (all send `Retry-After`) |
| `VERIFICATION_LINK_INVALID` | 410 | `POST /auth/verify-email` |
| `EMAIL_NOT_VERIFIED` | 403 | `POST /orders`, `POST /me/purchase-links` |
| `MANAGER_REQUIRED` | 403 | `POST /orders/{id}/cancel` (staff, paid order); `POST /inventory/units/{id}/status` (returned faulty unit) |
| `LINK_CODE_INVALID` | 422 | `POST /me/purchase-links` |
| `REFUND_TOO_LARGE` | 422 | Order and return refunds (detail `amount`) |
| `ALREADY_VERIFIED` | 409 | `POST /me/email-verification` |
| `CUSTOMER_PROFILE_REQUIRED` | 409 | Addresses, wishlist, cart, devices; `POST /orders` |
| `ADDRESS_LIMIT`, `WISHLIST_LIMIT`, `CART_FULL` | 409 | Address, wishlist and cart limits (10, 100, 20 lines) |
| `UNAVAILABLE` | 409 | `POST /me/cart/items`; `PATCH /me/cart/items/{id}` with `acceptPrice` |
| `TOO_MANY_OPEN_ORDERS` | 409 | `POST /orders` |
| `TOO_MANY_UNITS_HELD` | 409 | `POST /orders` (RC2: more than `MAX_OPEN_ONLINE_UNITS` devices in online orders not handed over yet) |
| `CART_NOT_ORDERABLE` | 409 | `POST /orders` (details carry the line issue codes) |
| `PRICE_CHANGED` | 409 | `POST /orders` |
| `INSUFFICIENT_STOCK` | 409 | `POST /orders` (units taken between the check and the reservation) |
| `CUSTOMER_MERGED` | 409 | `POST /orders`, `POST /pos/sales` |
| `WARRANTY_POLICY_MISSING` | 409 | `POST /orders`, hand-over, exchange |
| `PARTIALLY_HANDED_OVER` | 409 | `POST /orders/{id}/cancel`; discount rejection |
| `PAYMENT_REQUIRED` | 409 | `POST /orders/{id}/status`, `POST /orders/{id}/handover` |
| `DISCOUNT_APPROVAL_PENDING` | 409 | `POST /orders/{id}/status`, `POST /orders/{id}/payments` |
| `ALREADY_PAID`, `RESERVATION_EXPIRED`, `PAYMENT_PENDING` | 409 | `POST /orders/{id}/payments` |
| `PAYMENT_NOT_PENDING` | 409 | `POST /demo-payments/{id}/resolve` |
| `NOTHING_TO_HAND_OVER` | 409 | `POST /orders/{id}/handover` |
| `USE_RETURNS` | 409 | `POST /orders/{id}/refunds` |
| `CANCEL_TO_REFUND` | 409 | `POST /orders/{id}/refunds` |
| `PAY_AT_STORE` | 409 | `POST /orders/{id}/payments` |
| `NOT_PAID` | 409 | Order and return refunds |
| `IDEMPOTENCY_CONFLICT` | 409 | Order and return refunds |
| `ALREADY_LINKED` | 409 | `POST /orders/{id}/link-code` |
| `TRY_AGAIN` | 409 | `POST /pos/sales` (a unit changed during the sale) |
| `NOT_RETURNABLE`, `RETURN_WINDOW_CLOSED`, `RETURN_ALREADY_OPEN` | 409 | `POST /returns` |
| `OPEN_CLAIM` | 409 | `POST /returns/{id}/receive` |
| `EXCHANGE_UNIT_INVALID` | 409 | `POST /returns/{id}/exchange` |
| `DUPLICATE_ZONE` | 409 | `POST /admin/delivery-zones`, `PATCH /admin/delivery-zones/{id}` |
| `CANNOT_APPROVE` | 409 | `POST /account-link-reviews/{id}/decision` |

These endpoints also reuse earlier codes: `INVALID_JSON` (400), `NOT_FOUND`
(404), `FORBIDDEN` (403),
`INVALID_STATE`, `INVALID_TRANSITION`, `UNIT_NOT_AVAILABLE`, `WARRANTY_OVERLAP`
and `CONFLICT` (409), `UNSUPPORTED_MEDIA_TYPE` (415), and
`MIGRATION_REQUIRED` (503).

Detail codes inside `422 VALIDATION_FAILED`:

- **Body and fields:** `INVALID_FIELDS`, `REQUIRED`, `INVALID_VALUE`.
- **Payments:** `CREDENTIALS_NOT_ACCEPTED`, `PAYMENT_METHOD_NOT_ALLOWED`.
- **Cart and delivery:** `CART_EMPTY`, `TOO_MANY_LINES`,
  `DELIVERY_ZONE_REQUIRED`, `DELIVERY_ZONE_UNKNOWN`, `NOT_FOUND` (`addressId`).
- **Contact and password:** `INVALID_PHONE`, `INVALID_EMAIL`,
  `PASSWORD_MISMATCH`, and the password policy codes.
- **Orders:** `USE_CANCEL`, `CONFIRMATION_REQUIRED`, `UNIT_NOT_PENDING`.
- **Point of sale:** `UNIT_NOT_FOUND`, `DUPLICATE_UNIT`, `DISCOUNT_TOO_LARGE`.
- **Settings:** `UNKNOWN_SETTING`.
- **Money:** `INVALID_PRICE`, `PRICE_TOO_HIGH`, `PRICE_NOT_POSITIVE`.
- **Report dates:** `INVALID_DATE`, `INVALID_RANGE`.

## RC4 contract changes (28 December 2026)

Additive only: no field was removed or renamed, no status code or error code
changed, and no endpoint was added.

**Product photo on record responses.** These responses now carry the
product's primary thumbnail URL as `image` (a string, the same form the cart,
order, device and point-of-sale lines already used), or `null` when the
product has no photo. The value is never a generic picture: `null` tells the
screen to show the drawing for the product's type.

| Endpoint (list and detail) | Field |
|---|---|
| `GET /warranties`, `GET /warranties/{id}` | `image`; new `productId` |
| `GET /claims`, `GET /claims/{id}` | `image` |
| `GET /repairs`, `GET /repairs/{id}` | `product.image` |
| `GET /replacements`, `GET /replacements/{id}` | `product.image` |
| `GET /products`, `GET /products/{id}` | `image` |
| `GET /product-items`, `GET /product-items/{id}` | `image` |
| `GET /orders` (list) | `image` of the order's first product; new `firstProductId` |
| `GET /dashboard` (customer) | `expiringSoon.items[].image` and `productId` |

The URL is `PRODUCT_IMAGE_URL/<file>` with the file name URL-encoded, for
example `/web/uploads/products/0a1b…-thumb.webp` on the hosting. One query per
response fetches the thumbnails (`withProductImages()` in
`api/helpers/commerce.php`).

**Account and password.** Unchanged. The web pages moved the password form
from *My profile* to *Settings* > *Security*; it still calls
`POST /me/password` with `currentPassword` and `newPassword`, and the
mandatory change after a reset (`passwordChangeRequired`,
`403 PASSWORD_CHANGE_REQUIRED`) works as before.
