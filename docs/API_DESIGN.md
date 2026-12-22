# Dammaanad REST API Design

## Status and conventions

This document defines the proposed shared JSON REST API contract. The Lab 05
local PHP implementation covers the listed operations; web and Flutter
clients are not implemented and runtime behavior is not verified. Both
clients are designed to use the same API and database (FR-16). Routes use
`/api/v1`, HTTPS in production, UTF-8 JSON, UTC timestamps in RFC 3339
format, and opaque numeric resource IDs unless noted. The local API uses a
native PHP server-side session cookie and a CSRF token on mutations.
Production identity/session operations still require review.

All routes other than health, sign-in, and public QR verification require
authentication. Role names and permissions below are proposals that require
human review; the API is authoritative and clients must not rely on UI-only
checks. “Staff” includes proposed claims/repair duties until the role matrix
is approved.

After successful sign-in, the API sets an HttpOnly, SameSite=Strict session
cookie scoped to `/lab3/api/v1` and returns a CSRF token in the response.
Mutation requests include `X-CSRF-Token`; Postman manages the cookie jar and
stores the CSRF token as a collection variable. Sessions expire after an
idle timeout or an absolute lifetime. `DELETE /auth/session` destroys the
server-side session and expires the cookie.

## Proposed authorization summary

| Capability | Customer | Staff | Manager | Administrator |
|---|---|---|---|---|
| Sign in / sign out | Yes | Yes | Yes | Yes |
| Manage roles | No | No | No | Yes |
| Register customers/products/items/warranties | No | Yes | Yes, if staff duties granted | Optional; policy review |
| Search warranties | Own/approved fields only | Scoped | Scoped | Scoped |
| Public QR verification | Yes, minimal result | Yes, minimal result | Yes, minimal result | Yes, minimal result |
| Submit claim | Own warranty | Assist/record where permitted | If staff duties granted | No default |
| Decide claim / manage repair | No | Claims/repair duties | Optional oversight | No default |
| Request replacement | No | Yes | Yes | No default |
| Decide replacement | No | No | Yes | No default |
| Finalize approved replacement | No | Yes | Yes | No default |
| Reports / dashboard | No default | Approved scope | Approved scope | No default |

The role map must be reconciled with OQ-02. Every request additionally
applies record-level scope (especially customer ownership), not just role
checks.

## Endpoint catalog

| Method and route | Purpose | Authorization / principal responses |
|---|---|---|
| `GET /api/v1/health` | API/database availability | Public; 200, 503 |
| `POST /api/v1/auth/session` | Sign in | Public; 200, 400, 401 |
| `DELETE /api/v1/auth/session` | Sign out/revoke current session | Authenticated; 204, 401 |
| `GET /api/v1/me` | Current identity and effective role | Authenticated; 200, 401 |
| `GET /api/v1/roles` | List assignable roles | Administrator; 200, 401, 403 |
| `PUT /api/v1/users/{userId}/role` | Assign/change role | Administrator; 200, 404, 409, 422 |
| `DELETE /api/v1/users/{userId}/role` | Revoke current role; protected access is denied until reassigned | Administrator; 204, 404, 409 (e.g. last active administrator) |
| `GET /api/v1/customers` | Search customer profiles | Staff/manager within scope; 200, 401, 403, 422 |
| `POST /api/v1/customers` | Register customer | Staff/manager; 201, 401, 403, 422, 409 |
| `GET /api/v1/customers/{customerId}` | Retrieve permitted profile | Owner or authorized staff; 200, 403, 404 |
| `PUT /api/v1/customers/{customerId}` | Replace permitted profile fields | Owner/authorized staff; all profile fields required; 200, 403, 404, 422 |
| `PATCH /api/v1/customers/{customerId}` | Partially update permitted profile | Owner/authorized staff; 200, 403, 404, 422 |
| `GET /api/v1/products` | Search catalog | Authenticated authorized user; 200, 403 |
| `POST /api/v1/products` | Register catalog product | Staff/manager; 201, 403, 409, 422 |
| `GET /api/v1/products/{productId}` | Retrieve product | Authenticated authorized user; 200, 404 |
| `PUT /api/v1/products/{productId}` | Replace catalog fields | Staff/manager; all product fields required; 200, 403, 404, 422 |
| `PATCH /api/v1/products/{productId}` | Partially update product fields | Staff/manager; 200, 403, 404, 422 |
| `POST /api/v1/products/{productId}/items` | Register physical item/identifiers | Staff/manager; 201, 403, 409, 422 |
| `GET /api/v1/warranties` | Search existing warranties | Authorized user; 200, 401, 403, 404, 422 |
| `POST /api/v1/warranties` | Register warranty and QR | Staff/manager; 201, 403, 409, 422 |
| `GET /api/v1/warranties/{warrantyId}` | Retrieve permitted warranty | Authorized user; 200, 403, 404 |
| `POST /api/v1/warranties/{warrantyId}/revoke` | Revoke warranty and QR lookup | Manager/administrator; 200, 403, 404, 409 |
| `POST /api/v1/verification/qr` | Privacy-limited QR check | Public narrow exception; 200 or generic 404 |
| `POST /api/v1/warranties/{warrantyId}/claims` | Submit claim | Owner; permitted staff-assisted entry; 201, 403, 404, 422 |
| `GET /api/v1/claims` | List claims in access scope | Claims staff/manager; 200, 403, 422 |
| `GET /api/v1/claims/{claimId}` | View permitted claim and history | Owner/authorized staff; 200, 403, 404 |
| `POST /api/v1/claims/{claimId}/decision` | Approve/reject claim | Claims-authorized staff; 200, 403, 404, 409, 422 |
| `POST /api/v1/claims/{claimId}/repairs` | Create repair record | Repair-authorized staff; 201, 403, 404, 422 |
| `PATCH /api/v1/repairs/{repairId}` | Update repair status/dates | Repair-authorized staff; 200, 403, 404, 409, 422 |
| `POST /api/v1/claims/{claimId}/replacements` | Request replacement | Authorized staff; 201, 403, 404, 422 |
| `POST /api/v1/replacements/{replacementId}/decision` | Manager decision | Manager only; 200, 403, 404, 409, 422 |
| `POST /api/v1/replacements/{replacementId}/finalize` | Record approved replacement outcome | Authorized staff/manager; 200, 403, 404, 409, 422 |
| `GET /api/v1/reports/warranties` | Active/expired/claim-related report | Authorized reporting role; 200, 403, 422 |
| `GET /api/v1/dashboard` | Operational warranty/claim summary | Authorized role; 200, 403 |

## Request and response examples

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
valid registration. Rate limiting is not implemented and requires review.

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

Report categories are `active`, `expired`, and `claim-related`. Report and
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
| 429 | Reserved for rate limiting; not currently implemented by this local API |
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

The local API does not currently enforce login rate limits. A persistent
rate-limit design would require an additive `auth_login_attempts` table or
an approved shared limiter; no such migration is included or executed.