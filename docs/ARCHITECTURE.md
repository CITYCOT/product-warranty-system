# Dammaanad System Architecture (Proposed)

## Status and scope

This is the Lab 04 proposed design baseline, with the local PHP API added as
a Lab 05 development artifact. It is not a production deployment; web and
Flutter clients are not implemented. Hosting, final business policies, and
production controls remain subject to human review. Lab 03 requirements
remain unchanged; this design traces FR-01–FR-16 and US-01–US-15.

## System architecture

```text
Web application (proposed) ─┐
                            ├── HTTPS / JSON ── Shared REST API
Flutter mobile application ┘                       │
                                                   ├── Authentication / authorization
                                                   ├── Validation and business rules
                                                   ├── Warranty, claim and service workflows
                                                   ├── QR token verification
                                                   └── Reports and dashboard queries
                                                            │
                                                     MariaDB / MySQL
```

The clients are presentation layers only. They share one REST API and one
relational source of truth (FR-16); they must not implement independent
authorization, expiry, or replacement-approval rules. No POS, payment,
notification, multi-tenant, or external provider integration is included.

## Layered architecture

1. **Presentation layer:** browser-based web application for staff,
   administrator, and manager workflows; Flutter mobile application for
   agreed staff/customer workflows and QR scanning. Responsive and accessible
   behavior is a proposed NFR-06 goal.
2. **API/controller layer:** versioned REST endpoints authenticate requests,
   validate payload shape, apply role and record-level scope, and map results
   to stable HTTP responses. The server is authoritative even when a client
   provides equivalent checks.
3. **Application/business layer:** customer/product registration, identifier
   verification, warranty registration and expiry evaluation, receipt-free
   search, privacy-limited QR verification, claim decisions/history, repairs,
   manager-controlled replacements, reports, and dashboard rules.
4. **Persistence layer:** repository/transaction boundary over normalized
   InnoDB tables in `dammaanad_db`. Foreign keys, unique keys, check
   constraints, and indexes protect supported data invariants.
5. **Cross-cutting controls:** authentication, authorization, input
   validation, audit events, privacy filtering, error mapping, and
   observability. Their concrete implementation is not part of this lab.

## Applications and shared API

The web client provides the proposed administrative/operational views. The
Flutter client provides the proposed mobile journeys, including scanning a
QR code. Both call the same `/api/v1` REST contract described in
[API Design](API_DESIGN.md). A scan sends an opaque random token over HTTPS;
the database stores only its SHA-256 hash. The raw token must not encode a
customer name, phone, email, or other personal data. Public QR responses
expose only a minimal validity/status/expiry result and must not expose
customer identity.

## Business logic and date/identifier policy

The API validates applicable IMEI and/or serial values and enforces the
configured uniqueness boundary. The schema proposes unique IMEI and serial
values globally as a conservative starting constraint; this policy must be
confirmed against OQ-04 before adoption. It does not impose a specific rule
that every product must have both values: each item must have at least one.

The schema stores `coverage_start`, `coverage_duration_days`, and
`expires_on`, but the sample values do not define warranty policy. The API
must calculate `expires_on` using a human-approved duration and date-boundary
rule. Warranty status is derived at query time from the expiry date,
revocation state, and that approved boundary, rather than a potentially stale
stored `active` flag. Receipt-free search applies to existing registrations;
initial-registration evidence remains undecided.

Claims are linked to registered warranties. Decisions are recorded in
`claim_status_history`. A replacement request remains pending until an
authorized manager decides; finalization requires an approved decision and
must occur transactionally. API authorization and state-transition checks
are required in addition to the database's status/field constraints.

## Data flow

### Registration

1. An authenticated staff client submits customer/product/item references
   and approved purchase/coverage details.
2. API authorization checks role and scope; validation checks required
   fields, references, identifier format/uniqueness, and approved policy.
3. In a transaction, the API writes the warranty and a hash of a generated
   high-entropy QR token, plus an audit event.
4. On successful commit, the client receives a `201` response and the QR
   payload. A validation, uniqueness, or persistence failure returns an
   explicit error and creates no success-shaped response.

### Search and QR verification

Authenticated search validates criteria, applies the caller's record scope,
queries indexed customer/item/warranty data, and derives status from the
approved date rule. QR verification hashes the presented opaque token and
performs a lookup; invalid, unknown, and revoked tokens never produce a
valid result. Public response filtering is applied before serialization.

### Claims and service

An authenticated customer may submit a claim only for a warranty belonging
to that customer's linked profile. Permitted staff may assist. The API
validates state transitions and writes both the current claim status and
history in one transaction. Repair records and replacement requests refer
to claims. Manager approval, rejection, and finalization are separately
authorized, audited operations.

## Authentication and authorization

Passwords are stored as adaptive password hashes only, never plaintext. The
Lab 05 local API uses native PHP server-side sessions, an HttpOnly,
SameSite=Strict cookie, session ID rotation after login, a CSRF token for
mutations, and idle/absolute expiry. Logout destroys the server-side session.
PHP session storage is outside MariaDB, so no session-token table migration
is required. Production authentication/session operations remain subject to
review (OQ-01). Every protected endpoint requires a valid authenticated
identity and server-side role/scope enforcement. The four database roles are administrator,
manager, staff, and customer. “Claims staff” and “repair staff” are proposed
staff duties, not extra seeded roles; their exact permission mapping must be
human-approved. Customers may access only their own linked records.

The initial permission proposal appears in [API Design](API_DESIGN.md); it
is a design aid, not an approved policy. Role changes and revocation must take effect on
subsequent authorization checks. The proposed nullable user role represents a
revoked assignment; the API denies protected operations until reassignment.
Replacement decisions are manager-only.
Unauthenticated QR verification is a narrow public exception and returns no
customer PII.

## Security and privacy considerations

- Require HTTPS between clients and API and encrypted database connections
  for production (NFR-04).
- The local API uses adaptive password hashing, generic sign-in failures,
  expiring revocable PHP sessions, and server-side role/scope checks.
  Production identity/session configuration, HTTPS, and operational controls
  still require review.
- Validate and normalize all client input; use parameterized database
  operations and enforce constraints in the database.
- Store only a one-way hash of an unpredictable QR token; make verification
  results privacy-limited, avoid logging raw tokens, and consider rate
  limiting and revocation policy before implementation.
- Restrict customer fields and reports by role/scope; collect only approved
  personal data. Define retention, export, backup protection, and access
  auditing before production (OQ-13).
- Audit role changes, warranty registration/revocation, claim decisions,
  repairs, and replacement approvals/finalization without placing passwords,
  raw QR tokens, or unnecessary personal data in audit records.
- Backups and restore controls must be designed and tested against NFR-08;
  no restore test is claimed.

## Architecture decisions and open decisions

| Decision / proposal | Rationale | Status / trace |
|---|---|---|
| Web and Flutter clients share one REST API and database | Consistent validation, authorization and business rules | Required design (FR-16); not implemented |
| MariaDB/MySQL with InnoDB and utf8mb4 | XAMPP-compatible relational integrity and transactions | Proposed; verify selected XAMPP version |
| Store QR token hash, not raw token | Prevents a database read from directly yielding scannable tokens | Proposed; QR disclosure/revocation needs OQ-11 review |
| Derive warranty status using expiry/revocation at request time | Avoids stale active/expired status | Boundary and duration remain OQ-06 |
| Global identifier uniqueness in schema | Conservative duplicate prevention | Provisional; approve scope per OQ-04 |
| Add claim status history | FR-11 requires retained decision/status history | Proposed additional table, justified by FR-11 |
| Keep customer profile separate from login user | Supports staff-entered records for customers without accounts | Proposed; customer account linking policy requires review |
| Four seeded roles, staff duties in permissions | Matches lab request while keeping claims/repair responsibilities as duties | Proposed permission matrix needs OQ-02 approval |

## Quality attributes and requirement traceability

| Requirement | Architectural support |
|---|---|
| FR-01 / US-01 | API authentication and sign-out/session revocation |
| FR-02 / US-02 | Administrator-only role management and API authorization |
| FR-03–FR-05 / US-03–US-05 | Staff registration and item identifier validation |
| FR-06–FR-07 / US-06–US-07 | Warranty transaction, expiry inputs, server-side date calculation |
| FR-08–FR-09 / US-08–US-09 | Scoped receipt-free search; opaque-token privacy-limited QR check |
| FR-10–FR-11 / US-10–US-11 | Ownership check, claim workflow, status history |
| FR-12–FR-13 / US-12–US-13 | Claim-linked repair and manager-gated replacement finalization |
| FR-14–FR-15 / US-14–US-15 | Role-scoped reports (Must) and dashboard (Should) |
| FR-16 | Shared API, relational data source, consistent rules |
| NFR-01–NFR-02 | Indexed lookups/reports; target performance requires representative load testing |
| NFR-03 | Availability monitoring/operations design required |
| NFR-04 | Encrypted transport and negative authorization testing |
| NFR-05 | InnoDB constraints plus API transactional/state-transition checks |
| NFR-06 | Client accessibility/responsive verification required |
| NFR-07 | Browser and Android/iOS matrix testing required |
| NFR-08 | Backup/restore procedure and timed exercise required |

All quality claims above are proposed design support, not test results.
See [Database Design](DATABASE_DESIGN.md), [API Design](API_DESIGN.md), and
the [diagrams](diagrams/). Lab 05 installation and NOT RUN verification
procedures are recorded in [API Tests](API_TESTS.md).