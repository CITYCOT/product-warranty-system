# AI-Assisted Requirements Activity Log

## Activity Information

- Project: Dammaanad Product Warranty System
- Course: AI-Assisted Software Engineering and Software Quality Assurance
- Lab: 03 — Requirements, Backlog and Sprint Planning
- Revision activity: Align existing documentation to the supplied `US-01`–
  `US-15` issue IDs and titles
- Status: Documentation revised; human review pending

## Scenario and Source Boundary

The project remains a hypothetical electronics retail store academic
scenario. The supplied scenario assumptions include paper-based registration,
receipt-free verification needs, manual expiry calculations, IMEI/serial
identification, claim/repair/replacement handling, manager approval for
replacements, QR verification, and active/expired/claim-related reports.

The 15 issue IDs and titles were supplied in the user request. They were used
as planning inputs; this activity does not claim to have retrieved or
verified their contents on GitHub. No real client interview or approval is
claimed.

## AI-Generated Revision Proposals

AI assistance was used to:

- Reorder the functional requirements to map `US-01`–`US-15` to `FR-01`–
  `FR-15` using the supplied issue order.
- Add `FR-16`, planning enabler `EN-02`, and backlog enabler `EN-01` for the
  shared REST API and relational database without inventing additional
  GitHub issues.
- Preserve receipt-free lookup, warranty search, and manager approval before
  replacement finalization.
- Recalculate dependencies, Fibonacci estimates, sprint assignments, and
  sprint totals.
- Apply Must/Should priorities to the initial backlog and identify CSV report
  export as an optional Could candidate outside initial scope.
- Update SRS, meeting notes, README, and this log for consistent traceability.

All role details, business rules, quantitative targets, priorities, and
estimates remain proposals unless explicitly confirmed by a human reviewer.

## Human-Verified Decisions

No client, stakeholder, or course reviewer approval was supplied for this
revision. The hypothetical store has no real identity or participants.
Warranty duration, initial-registration evidence, identifier uniqueness,
claim states, role permissions, and QR disclosure details remain open.

## Consistency Review Performed

- Confirmed the 15 supplied story IDs/titles appear in the user story
  document and are mapped in the same order to `FR-01`–`FR-15`.
- Confirmed each story has exactly three Given/When/Then acceptance criteria.
- Confirmed `FR-16`/`EN-01` preserve shared REST API and relational database
  scope, with `EN-02` as the planning prerequisite.
- Confirmed receipt-free lookup, warranty search, and manager approval are
  present in requirements, stories, backlog, and roadmap.
- Recalculated proposed totals: Sprint 0 = 13, Sprint 1 = 24, Sprint 2 = 25,
  Sprint 3 = 18, Sprint 4 = 10 points.
- Checked internal Markdown links in the revised documentation against the
  existing document paths.

## Validation Limits

- No application source code was created or changed.
- No tests were run; no completed testing is claimed.
- No GitHub issue content was retrieved or verified.
- No commit or push was made.
- The final consistency check is a documentation review, not external client
  validation or implementation verification.

## Human Review Checklist

- [ ] Confirm the issue titles and ordering against the project's GitHub issues.
- [ ] Review role permissions and the authentication approach.
- [ ] Confirm registration evidence, warranty duration, and expiry boundary.
- [ ] Confirm IMEI/serial format and uniqueness rules.
- [ ] Approve claim states, decision reasons, and replacement manager workflow.
- [ ] Approve QR privacy behavior, report definitions, and dashboard measures.
- [ ] Validate NFR targets, Fibonacci estimates, dependencies, and sprint capacity.

## Lab 04 — Software Design and Architecture

### Activity and status

- Project: Dammaanad Product Warranty System
- Course: AI-Assisted Software Engineering and Software Quality Assurance
- Lab: 04 — Software Design and Architecture
- Activity: Draft proposed UML/ERD diagrams, MariaDB schema and fictional seed,
  architecture, database, and REST API design; preserve Lab 03 baseline.
- Status: Design documentation prepared for human review; no implementation,
  SQL execution, diagram rendering, or testing is claimed.

### AI assistance and proposals

AI assistance was used to draft and cross-check:

- Use-case, domain class, sequence, and crow's-foot ERD diagrams.
- A non-destructive InnoDB/utf8mb4 schema for `dammaanad_db`, including
  role/user/customer/product/item/warranty/claim/repair/replacement/audit
  entities and claim status history.
- Fictional seed records with four roles, sample users, ten customers,
  ten catalog products, product identifiers, active/expired examples,
  claim history, repairs, replacement states, and audit events.
- Proposed layered architecture for web and Flutter clients on a shared REST
  API and relational database; authentication, authorization, data flow,
  security, and FR/NFR/US traceability.
- API route catalog, example payloads, role proposal, validation, error
  contract, and workflow preconditions.
- Documentation links and a static consistency pass across Lab 03 inputs and
  Lab 04 artifacts.

### Consistency decisions and limits

- FR-01–FR-16 and US-01–US-15 were retained. FR-14 reports remain Must;
  FR-15 dashboard remains Should; FR-16 remains the shared API/database
  foundation. Commercial integrations and report export remain out of scope.
- Claim status history was added as a supporting table because FR-11 requires
  decisions and status history to be retained.
- Warranty status is derived at query time from expiry/revocation rather than
  stored as a potentially stale status. The approved warranty duration and
  inclusive/exclusive date boundary remain open.
- Global IMEI/serial uniqueness is represented as a provisional schema
  constraint, not a confirmed business rule; OQ-04 must be resolved.
- QR verification uses an opaque token whose hash is stored; the public
  response is privacy-limited. QR disclosure, revocation, and rate-limiting
  policy require review.
- Four user roles are included as requested. Claims/repair duties are mapped
  provisionally to staff, and the final permission matrix remains open.
- Sample durations and dates are fictional examples only. Seed users contain
  unusable placeholder strings, not real credentials or valid password
  hashes.

### Static review performed

- Compared the Lab 04 scope with Lab 03 functional requirements, NFRs,
  stories, assumptions, and open questions.
- Compared ERD entities, columns, key relations, and cardinalities with the
  proposed SQL definitions; verified that claim status history appears in
  both.
- Reviewed seed foreign-key references and state fields against the schema.
- Compared API routes and flows against requested registration, search,
  QR, claim, repair, replacement, report, and dashboard capabilities.
- Corrected documentation cross-references and explicitly identified policy
  assumptions as provisional.

This was a static document review only. No terminal commands, SQL, database
engine, PlantUML renderer, automated tests, backend, or frontend were run or
implemented. Human verification remains required before these proposals are
accepted or used.

### Required human verification

- [ ] Confirm the role/permission matrix and customer account-linking policy.
- [ ] Approve mandatory customer/product/warranty fields and initial
  registration evidence.
- [ ] Confirm which products require IMEI/serial and the intended uniqueness
  scope/format.
- [ ] Approve warranty start, duration calculation, expiry boundary, and
  status semantics.
- [ ] Confirm claim states/transitions, decision reasons, and repair statuses.
- [ ] Confirm replacement decision/finalization rules and role separation.
- [ ] Approve QR privacy, revocation, token lifecycle, and rate limits.
- [ ] Confirm report/dashboard definitions, retention, privacy, and service
  targets.
- [ ] Import schema/seed into the selected XAMPP version; verify CHECK
  behavior, foreign keys, indexes, seed loading, and query semantics.
- [ ] Render all PlantUML diagrams and execute focused database/API tests
  only after implementation and policy approval.

## Lab 05 — Backend Development and REST API

### Activity and status

- Activity: Implement native PHP 8.2/PDO API configuration, central routing,
  JSON/validation helpers, PHP session authentication and authorization,
  domain controllers, Postman v2.1 collection, and setup/test documentation.
- Status at original implementation handoff: Code and test procedures were
  drafted without local database/Apache/Postman execution. Later
  human-reported test outcomes are recorded at the end of this log.

### Implemented proposals

- PDO uses utf8mb4, exception mode, associative fetches, and native prepared
  statements. Configuration is environment-driven with local XAMPP defaults.
- The central router supports 34 HTTP method/route operations under
  `/lab3/api/v1`, a public health check, JSON errors, CORS allow-listing, and
  Apache rewrite plus query-string fallback.
- Authentication uses PHP server-side sessions, session ID rotation, an
  HttpOnly/SameSite cookie, CSRF tokens on mutations, current DB role/active
  lookup, idle/absolute expiry, logout destruction, and `password_hash` /
  `password_verify`.
- Controllers cover users/roles, customers, catalog products/items,
  warranties/QR/revocation, claims/history, repairs, replacements, reports,
  and dashboard aggregates. Audited multi-record mutations use transactions.
- The Postman collection has local-only blank password variables, cookie-jar
  authentication, CSRF extraction, controller folders, sample requests,
  status assertions, positive/negative authorization and validation cases,
  and dedicated test IDs.
- Documentation now explains installation, local test account initialization,
  manual test order/results, static review, and all unexecuted tests.

### Database and business-policy limits

- No SQL or migration was executed. No database change is required for the
  session mechanism. The API expects the existing 11-table schema and
  preserves all existing records; do not reimport schema or seed scripts.
- Role revocation requires nullable `users.role_id`, which the current
  proposed schema defines. If the actual local DB column is non-null, an
  additive nullable-column migration requires human approval before use.
- Warranty duration/date boundary, identifier uniqueness/application,
  staff role permissions, claim transitions, QR policies, and report
  measures remain provisional or open as recorded in Lab 03.
- Exact duplicate submission idempotency is not implemented because no
  request-key storage exists. If required, propose and review an additive
  idempotency table before implementation.
- Replacement requests currently store the request state and claim link;
  no request explanation is persisted because the existing schema has no
  such column. Review an additive field only if approved requirements call
  for request evidence.
- The seed password placeholders remain unusable. Local test users must be
  added separately with locally generated PHP password hashes; do not edit
  seed records or commit credentials.

### Static quality review and verification limits

- Compared API SQL references to the existing table/column definitions and
  checked endpoint-to-controller mappings, role gates, ownership checks,
  claim history, replacement approval/finalization and audit writes.
- Reviewed the Postman structure and corrected request body parsing,
  collection sequencing, dynamic identifiers, and mutation targeting to
  avoid seeded-data modification.
- The VS Code Problems tool reported no diagnostics for the changed PHP and
  Postman files at review time. This is editor static feedback only, not a
  PHP runtime or Postman import test.
- No SQL, terminal command, server, HTTP request, Postman runner, or
  integration test was run; no success or preservation result is claimed.

### Remaining human verification

- [ ] Confirm the actual database schema (especially nullable `users.role_id`)
  without altering the existing 80 sample records.
- [ ] Configure local Apache environment variables and verify PDO connection.
- [ ] Create separate local test accounts with generated password hashes.
- [ ] Import and run the Postman collection against dedicated test records.
- [ ] Verify runtime PHP syntax/behavior, Apache rewrite/fallback, CORS,
  CSRF, role/ownership denial, session expiry and logout.
- [ ] Validate expiry boundaries, identifier rules, transaction rollback,
  QR privacy/revocation, claim history, replacement controls, reports and
  dashboard.
- [ ] Review rate limiting, idempotency, privacy/retention, HTTPS and
  production hardening before deployment.

### ReplacementController failure follow-up — 2026-12-22

- The user reported a replacement creation response of 409 instead of 201,
  followed by 404 responses for premature finalization, manager approval,
  and finalization. These are user-reported results; no runtime retest was
  run in this session.
- Static review found ambiguous `created_at`/`updated_at` selections in
  `ReplacementController::show()`'s join. The shared database error mapper
  also classified every SQLSTATE `23000` as a conflict, potentially turning
  the SQL error into 409. The exact driver error from the reported run is
  unavailable.
- A replacement and audit row could commit before the response query failed.
  Replacement creation, decisions, and finalization now fetch their response
  inside the transaction before commit, so response-query failures roll back.
  All fields in the joined response query are qualified.
- Database conflict classification now maps only the MySQL/MariaDB
  duplicate-entry driver code to 409. Unexpected DB errors log SQLSTATE and
  driver code without exposing raw details.
- Postman now clears `testReplacementId` before creation and extracts it only
  from a valid 201 response. The subsequent 404s are consistent with a
  missing/default or stale ID after extraction was skipped; the user-facing
  response body was not provided to independently verify this.
- Manager-only decision authorization and the 409 pending-finalization
  guard were preserved. The DDL permits multiple replacement rows per claim.
  At that point, a committed row was only suspected, so the log advised a
  read-only check before retesting. The later user report below confirms that
  a pending row existed and was subsequently finalized; preserve it and do
  not delete or reset it.
- At the time of this investigation, corrected replacement tests were
  **PENDING RETEST**. The later human-reported retest is recorded below.
  Diagnostics to capture if the issue recurs: API response body/request ID,
  PHP log SQLSTATE and driver code, and confirmation that live table
  constraints match the checked-in schema. No SQL, terminal command, or
  database operation was run.

### Human-reported Lab 05 manual test update — 2026-12-22

- The user reports all 56 Postman requests returned the expected HTTP status
  codes after the replacement fix and retest. API health and database
  connectivity also reportedly passed. Test IDs, request names, expected
  codes, and reported actual codes are recorded in `docs/API_TESTS.md`.
- This is a transcription of human-provided results, not independent
  verification. Individual Postman response logs and the runner's assertion
  summary were not supplied. Only HTTP status validation is marked PASS;
  no claim is made that every response-body or automated assertion passed.
- PHP syntax validation reportedly passed for all 18 PHP files before the
  final ReplacementController revision. Validation after that revision
  remains pending.
- Replacement test history reported by the user: initial create returned
  409, followed by three dependent 404 responses; a pending replacement row
  existed in the database. After the controller revision, manager approval
  and finalization succeeded, the database status was confirmed as
  `finalized`, and a fresh replacement creation returned 201.
- No application source files, SQL, database records, or Postman collection
  were modified for this documentation update. No commands were executed.
- Remaining limitations include missing individual HTTP response evidence,
  no independent verification of Postman assertions or PHP syntax after the
  revision, no independent schema/foreign-key review, and no verification
  that all pre-existing sample records remained unchanged.

## Lab 06 — Phase 2 QA and Postman improvement pass (2026-12-23)

### Trigger

- The user ran the 108-request collection in Postman Desktop against an
  isolated `dammaanad_test` database and reported 101 tests passed, 0
  failed, 0 skipped, 0 errors. Several requests showed 0 passed / 0 failed
  in the Grid view. This is a human-reported result.
- A read-only review found 108 requests and 101 `pm.test()` calls. Eight
  sign-in requests had their checks outside any `pm.test()`, so Postman
  registered no test for them.
- The earlier AI report of "210 assertions passed, 1 skipped" was wrong. The
  headless runner counted an extra test for every script it ran: 101 real
  tests + 110 script wrappers − 1 skipped = 210. It was not an assertion
  count. This AI error was repeated in `docs/API_TESTS.md` and
  `web/README.md`, and both are now corrected.

### Changes (AI-generated, applied at the user's request)

- `postman/Dammaanad.postman_collection.json`: rewrote the test scripts of
  all 108 requests so every request registers at least one `pm.test()`.
  - Sign-ins check status, role, user ID, email and CSRF token.
  - Role denials check `FORBIDDEN`, so a `CSRF_TOKEN_REQUIRED` 403 no longer
    passes.
  - 401, 404, 409 and 422 responses check their error code, and 422s also
    check the field in `error.details`.
  - Creates check the ID before saving it, updates check the changed value,
    and detail, list and report requests check that they return the run's
    own records.
  - Added one request, "Manager session ended after logout" (`GET /me` →
    401).
  - Added the `testRoleName` variable.
  - Set the account emails to match `database/demo_data_cleanup.sql`.
  - The method, URL, body and pre-request script of the 108 existing
    requests are unchanged, which was checked by comparing the files.
    Password variables and `csrfToken` stay empty.
- `tests/postman_runner.html`: counts one test per `pm.test()`, reports
  script errors and requests without tests separately, and implements
  `pm.variables`, `{{$guid}}`, `.property(key, value)`, `.match` and
  `.below`. Unsupported `expect()` calls now fail instead of passing
  silently. CSRF and QR tokens are masked in failure output.
- `tests/postman_replay.php`: a run passes only with 0 failed, 0 script
  errors and 0 requests without tests.
- `tests/support.php`: additionally refuses `dammaanad_db` and
  `dammaanad_test` by name.
- Documentation: `docs/API_TESTS.md`, `web/README.md`, `README.md`.

No API, business rule, authorization rule, database script, `app/` or
`stitch-reference/` file was changed. No SQL was run against `dammaanad_db`
or `dammaanad_test`.

### Verification (run by the assistant, disposable `test` database)

- `tests/postman_replay.php`: 109 requests, 113 tests: 112 passed, 1
  skipped, 0 failed, 0 script errors, 0 requests without tests, 0 PHP
  errors. The skipped test is the `Set-Cookie` HttpOnly check, which a
  browser cannot read but Postman Desktop can.
- The first replay after the rewrite had 1 failure: the "Assign role"
  response is `{userId, roleId}`, not a user object. The assertion was
  corrected to match the documented response. The API was not changed.
- `tests/run.php`: 88 passed, 0 failed. `tests/api_integration.php`: 193
  passed, 0 failed. `php -l` on the changed PHP files: no errors.

### Remaining human verification

- Re-import the collection and run it in Postman Desktop against an
  isolated test database. Expect 109 requests, 113 tests, 0 failed and no
  request with 0 tests. This run has not been done.
- The new refusal of `dammaanad_test` in `tests/support.php` was reviewed in
  code but not executed, because pointing the scripts at that database was
  deliberately avoided.
