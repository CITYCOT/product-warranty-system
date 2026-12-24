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
## Phase 5C additions: recovery, email, notifications, background jobs

This section describes what was implemented and tested locally in Lab 06
Phase 5C. It is not a production deployment.

```text
Browser (web/)                     API (api/, PHP + PDO)                        MariaDB
  forgot / reset pages  --JSON-->  PasswordRecoveryController --hash only-->  password_reset_tokens
  bell, centre, prefs   --JSON-->  NotificationController     ------------->  notifications, notification_preferences
                                   workflow controllers --notify()--------->  notifications + email_outbox (one transaction)
                                   mailer.php (capture | SMTP via PHPMailer, verified TLS)
CLI (cli/, command line only)
  notifications.php reminders  ->  warranty_reminders + notifications + email_outbox
  notifications.php outbox     ->  mailer.php -> SMTP server (or local capture folder)
  maintenance.php              ->  retention clean-up
Windows Task Scheduler (set up by hand) runs the CLI; page visits never do.
```

Design points:

- **Events.** Notices are written in the same transaction as the business
  change they describe, so a rolled-back change leaves no notice. A unique
  event key per recipient prevents duplicates on retry.
- **Email.** Ordinary emails are queued in `email_outbox` and delivered by the
  CLI, with retries and back-off. The recovery email is the one exception: it
  is sent immediately after the API has answered, and never stored, because it
  carries a secret.
- **Mail transports.** `capture` writes `.eml` files to a private folder
  outside the project, for development. `smtp` uses PHPMailer 7 (Composer,
  `vendor/` not committed), always verifying the certificate and host name.
  Production accepts only `smtp` with TLS and an https `APP_PUBLIC_URL`; it
  never falls back silently.
- **Time.** Stored times are UTC. Business dates (today, reminders, coverage)
  use `BUSINESS_TIMEZONE`, default `Africa/Mogadishu`, through one helper,
  `api/helpers/clock.php`.
- **Privacy.** Notification `params` hold record references and product
  names, never contact details. The client writes the text in English or
  Somali.
- **Not implemented** (out of scope for Phase 5C): Google sign-in, HTTPS
  deployment, push or SMS notifications, PWA, the Flutter app.

## Phase 5D additions: HTTPS readiness, streamed export, QR verification

```text
Browser ── https (Apache mod_ssl, optional; docs/HTTPS_SETUP.md) ──► web/index.php, api/index.php
                                                                       │
api/helpers/deployment.php: trusted proxies, https detection, ─────────┤ checked on every request
cookie Secure flag, client IP, configuration validation                │ (500 CONFIGURATION_ERROR)
                                                                       │
GET /reports/warranties/export ──► one read-only snapshot transaction ─┤
   chunk = ids from the primary key (1,000) → details for that id range│──► streamed CSV (flush per chunk)
cli/check_config.php: the same checks from the command line
```

Design points:

- **One trusted address.** `APP_PUBLIC_URL` is the only source of absolute
  links (QR verification, password reset). Request headers never shape a link.
- **Proxy headers are opt-in.** `X-Forwarded-Proto` and `X-Forwarded-For` count
  only from the addresses in `TRUSTED_PROXIES`. The same client address is used
  for rate limits and the audit log.
- **Fail closed in production.** An unsafe production configuration (an http
  public address, http CORS origins, invalid settings) stops the API before
  any route runs, instead of issuing insecure cookies or links.
- **No redirects in the application.** An http→https redirect, if wanted, is
  configured in Apache (example in `deploy/apache/`), so the application cannot
  cause redirect loops. On an insecure page, the QR screen only offers a link
  to the https address.
- **Streamed export.** Memory stays flat (4 MB peak, measured from 0 to
  50,000 rows): rows are formatted and flushed one chunk at a time. Keyset
  paging inside a consistent snapshot gives a stable order with no duplicates
  or gaps, even while records are added.
- **Camera.** The scanner reports each step (preparing the decoder, asking
  for the camera, scanning), asks for the rear camera without audio, and
  releases every track when it is stopped, when the page is hidden or after a
  30-second wait. Decoding stays on the device.
- **Not implemented** (out of scope): Google sign-in, PWA, the Flutter app, and
  any production HTTPS or SMTP configuration.
