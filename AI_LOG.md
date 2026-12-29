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

## Lab 06 — Phase 3: frontend workflows and API integration (2026-12-23)

### Trigger

The user asked for Phase 3: complete the frontend workflows for all four
roles on the existing PHP/MariaDB/REST/vanilla-JS architecture, with tests,
documentation and a final report, without committing.

Before Phase 3, the user reported a Postman Desktop run of the 109-request
collection: 113 tests passed, 0 failed, 0 skipped, 0 errors (human-reported).

### Changes (AI-generated, applied at the user's request)

- New modules: `pickers.js` (customer, product, unit and warranty search
  pickers), `users.js` (account directory and administration), `profile.js`
  (profile, password strength, forced change, settings), `reports.js`
  (summary, charts, honest CSV export), `charts.js` (SVG charts),
  `qr-code.js` (local QR generation, PNG download, print).
- Rewritten: `warranties.js` (5-step registration wizard, warranty card with
  coverage meter, transfer history, QR reissue, print), `service.js` (claim,
  repair and replacement queues and detail pages, with explanations for
  unavailable actions), `records.js` (customer and product details, unit
  lookup, account links), `dashboard.js` (four role dashboards from
  `GET /dashboard`), `admin.js` (thin dispatcher).
- Updated: `app.js` (navigation, forced password change, forbidden page with
  a way back), `qr-scanner.js` (jsQR fallback, image upload), `i18n.js`
  (English and Somali for all new text and API validation details),
  `module-ui.js`, `modules.js`, `app.css` (Phase 3 block; light-mode muted
  text darkened to #586779 for 4.5:1 contrast).
- Vendored libraries with licences in `web/assets/vendor/`: qrcode-generator
  2.0.4 (MIT) and jsQR 1.4.0 (Apache-2.0). No CDN or remote QR service.
- Backend, additive only: `GET /claims` and `GET /claims/{id}` return
  customer and product display fields; the list accepts `q` and `customerId`.
  Customers stay limited to their own records. No schema change, no rule
  weakened.
- Tests: `tests/e2e_replay.php` and `tests/e2e_runner.html` (new browser
  end-to-end suite), Phase 3 cases in `tests/frontend.html`, four claim
  filter checks in `tests/api_integration.php`, E2E web serving in
  `tests/api_router.php`.

No file in `app/` or `stitch-reference/` was changed. No SQL was run against
`dammaanad_db` or `dammaanad_test`; only a read-only table count was taken to
confirm they were untouched.

### Problems found and fixed during testing

- Light-mode muted text was 4.34:1 on the page background; darkened.
- A user with a role who opened a forbidden screen was silently redirected;
  the screen now explains and offers a way back.
- The profile page did not show saved phone numbers because the cached
  session omits them; it now reads `GET /me`.
- Duplicate field IDs and a CSS class clash between profile and login pages.
- An early version of the last-administrator E2E test really removed the test
  administrator's role in the disposable database. It was rewritten to
  deactivate the other administrators, check the refusal, and restore them.

### Verification (run by the assistant, disposable `test` database)

- `tests/e2e_replay.php` (fresh database, all groups): 653 passed, 0 failed,
  0 PHP warnings.
- `tests/frontend.html` in headless Edge: 105 passed, 0 failed.
- `tests/api_integration.php`: 197 passed, 0 failed. `tests/run.php`: 88
  passed. `tests/postman_replay.php`: 109 requests, 113 tests, 112 passed,
  1 skipped, 0 failed. `php -l`: 36 files, 0 errors.

### Remaining human verification

- Phone camera scanning against a real printed code (headless tests cover
  generation, decoding and image upload, not a physical camera).
- Printing and "Save as PDF" output on paper.
- Screen reader and keyboard-only walkthrough.
- A Postman Desktop run after the claim list change (the automated replay
  passed).

## Lab 06 — Phase 4: UI/UX refinement, server-side account rules and QA (2026-12-23)

### Trigger

The user requested the Phase 4 refinement pass:
- professional UI/UX, keeping the existing design;
- a fix for the product catalog showing "[object HTMLSpanElement]";
- a WORKSPACE link to the dashboard;
- server-side enforcement of mandatory password change and of customer-role
  linking;
- a browser audit, a screenshot package and documentation.

No commit, push or merge was requested.

### Changes (AI-generated, applied at the user's request)

- **Backend** (`api/middleware/auth.php`, `api/index.php`,
  `api/controllers/UserController.php`):
  - a `403 PASSWORD_CHANGE_REQUIRED` gate after CSRF;
  - customer role and link validated together (`CUSTOMER_LINK_REQUIRED`,
    `CUSTOMER_LINK_CONFLICT`, `NOT_APPLICABLE`);
  - no schema change.
- **Root cause of the catalog bug:** `node()` in `module-ui.js` converted DOM
  nodes to text. The new `appendContent()` appends nodes and text and ignores
  other objects. The E2E raw-data check now catches any `[object …]`.
- **Shell:**
  - breadcrumb links and an account menu;
  - collapsible sidebar with saved preference and tooltips;
  - accessible phone drawer;
  - phone bottom bar with "More".
- **Screens:**
  - sign-in layout;
  - dashboard links and greeting;
  - charts (zero months, values, period switch, keyboard tooltips, text
    summary);
  - table filter reset, skeletons and copy buttons;
  - claim "Next step" box;
  - warranty card coverage strip and A4 print;
  - QR viewfinder and camera choice;
  - settings grouped into four sections.
- **Dates:** fixed English and Somali month names, with no reliance on browser
  locale data.

### Problems found and fixed during testing

1. Product catalog labels were stringified DOM nodes (the reported bug).
2. Customer linking was offered in the UI for roleless accounts, but the API
   refuses it. The UI now follows the role rules.
3. `modules.js` overwrote the new breadcrumb link with plain text.
4. The phone drawer returned focus to `<body>` when the menu button was not
   focused on click (as in Safari).
5. The customer phone bar crammed 9 overlapping labels into 360-412 px.
6. English dates showed "Sept" (newer en-GB locale data).
7. The coverage meter on the warranty card collapsed to its minimum width.
8. Test bugs:
   - the E2E customer group permanently changed the synthetic password, so it
     could not run twice; it now restores the password;
   - one check assumed a fresh database;
   - one integration check mishandled a null value.

### Verification (run by the assistant, disposable `test` database)

Fresh sequential run, with the development server stopped first:

| Suite | Result |
|---|---|
| `php -l` | 36 files, 0 errors |
| `tests/run.php` | 88 passed, 0 failed, 0 skipped |
| `tests/api_integration.php` | 226 passed, 0 failed (was 197) |
| `tests/postman_replay.php` | 113 tests: 112 passed, 1 skipped, 0 failed, 0 errors |
| `tests/frontend.html` (headless Edge) | 161 passed, 0 failed (was 105) |
| `tests/e2e_replay.php` (8 groups, new `shell` group) | 905 passed, 0 failed (was 653); 0 server PHP warnings |

- **Protected database:** a read-only SELECT on `dammaanad_db` (counts only)
  found 0 customer-link records needing review. Nothing was written to
  `dammaanad_db` or `dammaanad_test`.
- **Screenshots:** 40 images (20 screens, light and dark) in
  `%USERPROFILE%\Downloads\Dammaanad-Phase4-Review`, plus a ZIP. They
  are outside Git and contain synthetic data only.

### Remaining human verification

- Physical phone camera scanning over HTTPS. Not performed; headless browsers
  have no camera.
- A4 printing on a real printer, and VoiceOver/TalkBack checks.
- Safari and Firefox. Automated runs used Microsoft Edge (Chromium) only.

## Lab 06 — Phase 5A: design audit and UI refinement (2026-12-23)

### Trigger

The user requested Phase 5A:
- a professional UI/UX refinement and a design audit against the Stitch
  references;
- dedicated passes on charts, the registration wizard, repairs, replacements,
  users, products, reports and printing;
- localisation and accessibility checks;
- cross-browser testing where possible;
- regression tests and a screenshot package.

No commit, push or merge was requested.

### Changes (AI-generated, applied at the user's request)

Frontend only: `charts.js`, `module-ui.js`, `service.js`, `warranties.js`,
`reports.js`, `format.js`, `dashboard.js`, `app.css`, plus tests and docs. No
API or schema change.

### Problems found and fixed

1. **Chart scaling:** charts scaled their text with the card width (about 16 px
   labels at 1920 px) and sat left-aligned in wide cards. They are now drawn at
   pixel width.
2. **Axis ticks:** uneven values (0, 6, 13, 19, 25). Ticks are now whole
   numbers.
3. **Phone tables:** columns were squeezed so names and emails broke letter by
   letter. Rows are now stacked into labelled cards.
4. **Serial numbers:** on phones, long serial numbers and IMEIs ran outside the
   product box. They now wrap.
5. **Plurals:** English counts read "1 replacements", "1 more end" and
   "1 days".
6. **Print isolation:** printing one element (the warranty card) left blank
   pages, because hidden content kept its height.
7. **Print theme:** printing from dark mode had no light-colour override.
8. **Test-only changes:**
   - one manager check followed the old wording;
   - a name selector was wrong;
   - labelled radio buttons are now measured by their label.

### Reported, not changed (needs the owner's decision)

Finalizing a replacement resolves the claim without checking for open repairs
(see docs/API_TESTS.md, "Known workflow gap"). The UI now warns staff.

### Verification

| Suite | Result |
|---|---|
| `php -l` | 36 files, 0 errors |
| `tests/run.php` | 88 passed, 0 failed, 0 skipped |
| `tests/api_integration.php` | 226 passed, 0 failed |
| `tests/postman_replay.php` | 112 passed, 1 skipped, 0 failed |
| `tests/frontend.html` | 185 passed, 0 failed |
| `tests/e2e_replay.php` | 994 passed, 0 failed |

- **Browser:** headless Microsoft Edge only. Firefox is not installed and was
  not tested.
- **Screenshots:** 48 images and an A4 print-preview PDF in
  `%USERPROFILE%\Downloads\Dammaanad-Phase5A-Review`, plus a ZIP.

### Remaining human verification

- Firefox and Safari.
- Real printers and multi-page report printing.
- Screen readers.
- Somali wording by a native speaker.
- Physical phone camera scanning.

## Lab 06 — Phase 5B: business rules, data integrity and final QA (2026-12-24)

### Trigger

The user requested Phase 5B and explicitly authorised correcting the
open-repair rule found in Phase 5A. The other parts of the request:
- a data integrity audit;
- true A4 printing;
- a Somali language review;
- accessibility, cross-browser and test-independence work;
- a full regression run and a review package.

No commit, push or merge was requested.

### Changes (AI-generated, applied at the user's request)

- **API:**
  - `business_rules.php` (`assertNoOpenRepairBeforeFinalization`);
  - `ReplacementController::finalize`;
  - `config/database.php`: UTC session time zone.
- **Web:**
  - `service.js`, `module-ui.js`, `api.js`, `ui.js`, `format.js`, `app.js`,
    `reports.js`, `dashboard.js`, `warranties.js`, `records.js`, `i18n.js`,
    `app.css`;
  - `index.php`, `partials/login.php`.
- **Tests:**
  - new: `cdp.php`, `print_check.php`, `keyboard_check.php`, `data_audit.php`,
    `fixtures/seed_corrections.sql`;
  - extended: `api_integration.php`, `frontend.html`, `e2e_runner.html`,
    `e2e_replay.php`, `support.php`, `postman_replay.php`.
- **Database:** `database/integrity_audit.sql` (new, read-only).
- **Schema:** no change.
- **Docs:** `docs/DATA_INTEGRITY.md` (new), API and permission docs, READMEs.

### Problems found and fixed

1. **Open repairs (application logic, authorised):** finalizing a replacement
   resolved the claim while a repair was still open. The API now refuses with
   409 `OPEN_REPAIR_EXISTS` inside the locked transaction, and the UI shows a
   blocked state that links to the repair. Concurrency was tested with two
   real database sessions.
2. **Mixed clocks (application logic):** event times were written in UTC, but
   creation times used the database's local zone, which is UTC+3 here. Every
   record created through the API could show its own decision or repair
   3 hours before it existed. The full-suite integrity audit found this. The
   connection is now UTC, and the web app reads API date-times as UTC.
3. **Seed data:** 27 audit findings in `seed.sql`, including the reported
   RPL-000002 dates. Cause: no `created_at` values, missing status steps, a
   replacement on a rejected claim, a finalized replacement without its
   warranty, and leap-year durations. Corrected only in the disposable test
   copy; `seed.sql` is unchanged pending the owner's approval.
4. **Printing:**
   - the Phase 5A PDF was US Letter because it was printed from an iframe;
   - the report printed only the 25 rows on screen, split words mid-word and
     overflowed;
   - the card border was clipped by 1 px;
   - Firefox added an empty page after the card.
5. **Accessibility:**
   - no skip link;
   - server field errors were not tied to their fields;
   - dialogs did not return focus;
   - two badge colours were below AA contrast;
   - text links were 16–18 px tall on phones;
   - dark mode flashed light on load.
6. **Sign-in form:** had no `method`. A submit before the script loaded would
   have been a GET with the password in the URL. It is now POST.
7. **English plural:** "1 days of coverage left".
8. **Somali:** counted noun forms, *Ka noqo* for Cancel, and other wording.
9. **Tests:**
   - **Order dependence:** E2E groups depended on records that other groups
     created; each group now builds its own.
   - **Firefox timing:**
     - the runner could act before the sign-in form was ready;
     - checks could read a screen while its reload was still in flight.
   - **Harness fixes:**
     - `waitFor` treated DOM nodes as false in Chromium;
     - the PDF reader cut compressed streams that ended in a newline byte.
     - `postman_replay.php` left its temporary Edge profile in the temp folder
       after every run; it now removes it.
   - **Sign-in redirect checks:** these waited for the window `load` event,
     which the single-threaded PHP test server sometimes held back for many
     seconds. The page was already usable. They now wait for a working sign-in
     page instead. These were 2 intermittent Edge failures, reproduced and then
     clean in 8 of 8 repeat runs.
10. **Audit checks:** two checks compared UTC moments with local calendar days.
    A claim filed just after local midnight was reported as filed before its
    coverage began. They now allow one day either side, documented in
    `docs/DATA_INTEGRITY.md`.
11. **Replacement summary after completion (web):** after a successful
    completion, the summary card kept the old state ("Approved", next step
    "Issue the unit", no new warranty) while the badge said Finalized. It is
    now refreshed from the API without reloading the page, so the one-time QR
    code stays visible. The success message also said "is active" when the
    new coverage had already ended; that case now shows a warning. A new E2E
    check fails without the fix and passes with it.

### Reported, not changed (needs the owner's decision)

- **Seed data:** apply `tests/fixtures/seed_corrections.sql` to
  `database/seed.sql`.
- **Real databases:** creation times written before the UTC fix are in server
  local time. They can be checked with `database/integrity_audit.sql` on a
  copy.
- **Business time zone:** none is defined. Calendar dates come from the browser;
  the API decides "today" in `APP_TIMEZONE` (default UTC). They disagree by one
  day for up to 3 hours around local midnight (`docs/DATA_INTEGRITY.md`).
- **Late completion:** a replacement approved before the original warranty
  expired can be completed after it. This creates a one-day warranty dated on
  the original expiry, which has already ended (`transferredCoverage`). The
  audit reports it as `WARRANTY_REGISTERED_AFTER_EXPIRY`. The owner must choose
  to refuse, extend or keep it (`docs/DATA_INTEGRITY.md`).
- **IMEI:** the API accepts any 15 digits. A Luhn check-digit rule would be a
  new business rule.

### Verification

Final run on the final code, disposable `test` database only:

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

### Remaining human verification

- Screen readers (NVDA, JAWS, Narrator, VoiceOver): the structure was checked
  automatically, not by listening.
- Real printers. The PDFs were measured, and paper output may differ.
- Safari and Chrome: not installed. Edge and Firefox were tested.
- Somali wording by a native speaker (list in web/README.md).
- Physical phone camera scanning.

## Lab 06 — Phase 5C: account recovery, email, notifications and data integrity (2026-12-24)

### Trigger

The user requested Phase 5C:

- the Phase 5B data-integrity carry-overs (business time zone, replacement
  coverage, seed corrections, IMEI check digits, a historical audit);
- self-service password recovery;
- email infrastructure with local capture and SMTP;
- an in-app notification centre with role-based notices and preferences;
- expiry reminders with a safe command-line job;
- migrations, tests, documentation and a review package.

The brief settled the two Phase 5B owner decisions: the business time zone is
Africa/Mogadishu, and replacements keep the coverage left at approval. No
commit, push or merge was requested. No external email was to be sent.

### Changes (AI-generated, applied at the user's request)

- **Database:**
  - migrations `004_replacement_coverage_audit_details.sql`,
    `005_password_recovery.sql` and `006_notifications.sql`, folded into
    `database.sql`;
  - `seed.sql` rewritten with the reviewed corrections; the original is kept as
    `tests/fixtures/seed_phase5b_original.sql`;
  - `integrity_audit.sql` checks 26–28.
- **API:**
  - new helpers `clock.php`, `mailer.php`, `email_templates.php`,
    `notifications.php` and `workflow_notifications.php`;
  - new controllers `PasswordRecoveryController` and `NotificationController`;
  - notification hooks in the claim, repair, replacement, warranty, user and
    profile controllers;
  - the replacement coverage snapshot and its finalization rule;
  - IMEI Luhn validation;
  - business-date handling in validation, statistics and the dashboard;
  - new routes in `index.php` and new settings in `config.php`.
- **Command line:** `cli/bootstrap.php`, `cli/notifications.php`
  (reminders, outbox, run, status), `cli/maintenance.php`,
  `cli/mail_preview.php` and `cli/.htaccess` (web access denied).
- **Dependency:** PHPMailer 7 through Composer (`composer.json`,
  `composer.lock`; `vendor/` is git-ignored). It is needed only for SMTP.
- **Web:**
  - new `recovery.js`, `notifications.js`, `partials/recovery.php` and
    `partials/login-showcase.php`;
  - changes to `app.js`, `modules.js`, `profile.js`, `records.js`,
    `service.js`, `format.js`, `i18n.js` (40 new EN/SO keys), `index.php`,
    `partials/header.php`, `partials/login.php`, `icons.svg` and `app.css`.
- **Tests:**
  - new `phase5c_integration.php` (included by `api_integration.php`) and
    `tls_sink.php`;
  - extended `run.php`, `support.php`, `data_audit.php`, `frontend.html`,
    `e2e_runner.html` (recovery and notifications groups),
    `e2e_replay.php`, `keyboard_check.php`, `postman_replay.php`,
    `print_check.php`, `api_router.php` (a test-only mail endpoint) and
    `cdp.php`.
- **Postman:** the folder "PasswordRecoveryAndNotifications", with 18 requests
  and no secrets (a deliberately fake token only).
- **Docs:** README, web/README, API_DESIGN, API_TESTS, DATA_INTEGRITY,
  ROLE_PERMISSIONS, DATABASE_DESIGN, ARCHITECTURE and the migrations README.

### Problems found and fixed

1. **Replacement decision response (API):** `GET /replacements/{id}` did not
   return the new snapshot fields, so the page could not show the coverage left
   at approval. `find()` now selects them.
2. **Login keyboard order (web):** the first placement of "Forgot password?"
   (beside the password label) put it between the email and password fields in
   the tab order. The keyboard suite caught it. The link now sits under the
   password field: email, password, show password, link, Sign in.
3. **Notification dropdown (web):** ArrowDown from the bell focused "Mark all
   read" instead of the first notice. Arrow keys now move between the notices
   and "View all"; Tab reaches the button.
4. **IMEI field (web):** after a check-digit error, the field stayed marked
   invalid while it was being corrected. Editing now clears the mark.
5. **Bell polling under Edge's virtual time (test environment):** in headless
   Edge with a virtual-time budget, the 60-second refresh timer fired back to
   back and flooded the single-threaded test server, so pages and charts
   settled late. The interval is now a setting (`NOTIFICATION_POLL_SECONDS`,
   default 60, 0 = no timer), and the E2E server sets 0. The keyboard check
   confirms the default of 60 on a normal server.
6. **Late `load` events under virtual time (test harness):** after an in-frame
   navigation, the window `load` event could trail DOMContentLoaded by 15–45
   virtual seconds. No image, font or frame was pending, and the page was
   usable. In-frame navigation waits now accept a parsed app page; every caller
   already waits for the content it checks. The new failure diagnostics
   (`loadDiagnosis`) showed this. This was 1 intermittent failure per full
   Edge run, then clean in repeat runs.
7. **Chart width check (test harness):** "chart fills its card" failed now
   and then in Edge (640 px chart in a 985 px card), then every time with the
   group order `notifications,recovery,responsive`.
   - First change: the check waits for the resize redraw and then asserts the
     same condition. That was not enough on its own.
   - The frame under test is now pinned to the runner's top-left corner, so a
     growing log can never push it out of view. Still failing.
   - Added diagnostics. At the moment of failure the frame's
     `requestAnimationFrame` and a fresh `ResizeObserver` did not fire within
     2 s, although the frame was visible and had no errors. After 10 more
     virtual seconds the chart had redrawn at full width. So in headless Edge
     with a virtual-time budget the frame stops rendering for several virtual
     seconds after a navigation. The app's resize code was not at fault, and I
     reverted a speculative change I had tried in `charts.js`.
   - Fix: the wait for the redraw now allows up to 20 s, with the same
     condition, and the failure message records whether the frame was
     rendering. The reproducing order then passed 2 runs out of 2, and the
     full runs are in Verification.
8. **CDP key presses (test harness):** Home and End sent as `rawKeyDown` never
   reached the page in headless Edge; `keyDown` delivers them. A key recorder in
   the keyboard check proved it.
9. **Test hygiene:** the Postman replay, keyboard and print checks now give
   the API a private mail capture folder in the temp directory and remove it
   afterwards, so no captured email is left behind.
10. **Firefox start-up race (test harness):** in one full Firefox run the
    staff group never started ("no such frame Browsing Context with id ''").
    Right after `session.new`, Firefox can report no open tab yet. My first fix
    (wait 10 s, then open a tab) still failed once: no tab came, and Firefox
    refused the new tab because the context was discarded. The session now
    retries for up to 30 s. It asks for a new window after 5 s, and accepts a
    context only once the viewport can be set on it. If none works it stops
    Firefox and reports the last error. Ten start-ups in a row then succeeded
    (6–8 s each), and every Firefox suite was rerun on this code.
11. **Initial blank document (test harness):** the same run had one failure,
    "1366px light claims: theme applied — stored light, shown undefined". In
    Firefox a newly attached frame can fire `load` for its initial
    `about:blank`, so the check read that blank document, which has no theme.
    The runner now sets the frame's address before attaching it and accepts
    only the load of the requested page.
12. **Unbounded page load wait (test harness):** in one Edge run the
    replacement group reported no result: Edge's 600-second virtual-time budget
    ran out while the runner was still waiting. The only wait without a limit
    was the frame's `load` event in `open()`. `open()` now uses the arrival rule
    already used for in-frame navigation (the `load` event, or a parsed app
    page), waits at most 60 s, and records a frame error if the page has still
    not arrived, so a stall becomes a reported failure instead of a missing
    group. The affected groups then passed (replacement, manager, staff,
    responsive: 535 checks).
13. **My own process errors:**
    - Once I started a repeat run while the background Firefox E2E run was
      using the same disposable database. I stopped that run, discarded its
      result and reran everything sequentially.
    - Later I edited the runner page while the final browser set was still
      going, and then did it a second time. Each group loads that page fresh,
      so those runs could have mixed old and new harness code. Each time I
      stopped the run, discarded its logs and later reran the whole set. Only
      the last, untouched run is reported in Verification.
    - No protected database was involved in either case.

### Reported, not changed (needs the owner's decision or outside access)

- **Real databases:** not audited. The procedure and remediation plan are in
  `docs/DATA_INTEGRITY.md`. IMEIs that fail the check digit and replacements
  approved without a snapshot are reported by the audit, never changed
  automatically.
- **Production email:** needs an SMTP provider account, SPF, DKIM and DMARC,
  an https `APP_PUBLIC_URL` and `APP_ENV=production`. Nothing external was
  configured, and no real email was sent.
- **Scheduling:** `schtasks` examples are documented. No task was registered.
- **Staff assignment:** there is no assignment of claims to individual staff,
  so staff and manager notices go to everyone in the role.

### Verification

Final run on the final code, disposable `test` database only, one suite at a
time. Email went to private temp capture folders, removed afterwards.

| Check | Result | Phase 5B |
|---|---|---|
| `php -l` (55 PHP files outside `app/`, `stitch-reference/`, vendor) | 0 errors | 40 files |
| `tests/run.php` (business rules) | 115 passed, 0 failed | 88 |
| `tests/api_integration.php` | 414 passed, 0 failed (153 new Phase 5C checks) | 261 |
| `tests/postman_replay.php` | 127 requests, 131 tests: 130 passed, 1 skipped (HttpOnly), 0 failed | 113 tests |
| `tests/data_audit.php` | 11 passed, 0 failed | 7 |
| `tests/frontend.html` unit tests | 233 passed in Edge, 233 passed in Firefox | 199 each |
| `tests/print_check.php`, Edge | 28 passed | 28 |
| `tests/print_check.php`, Firefox | 21 passed. Card 1 page and Somali card 1 page, report 6 pages; all 596 × 842 pt | 21 |
| `tests/keyboard_check.php` (Edge) | 92 passed, 0 failed | 78 |
| `tests/e2e_replay.php`, Edge, all groups | 1114 passed, 0 failed, 0 integrity findings | 1023 |
| Same, Firefox 162 | 1114 passed, 0 failed, 0 integrity findings | 1023 |
| Same, Edge, reverse order | 1114 passed, 0 failed, 0 integrity findings | 1023 |
| Same, Firefox, shuffled | 1114 passed, 0 failed, 0 integrity findings | 1023 |

New E2E groups: recovery 44 and notifications 47. Every earlier group kept its
count. No assertion was removed or loosened. The chart wait was lengthened
(same condition, up to 20 s), and the reason is in item 7. The review
screenshots and email previews are in the review package, outside Git.

### Remaining human verification

- **Real email:** delivery through a real SMTP provider, with SPF, DKIM and
  DMARC, and how the emails look in real mail clients (Gmail, Outlook, phone
  apps). Here they were checked only as captured files and browser renders.
- **Production settings:** `APP_ENV=production` with an https
  `APP_PUBLIC_URL`. The configuration checks were tested; a deployment was not.
- **Scheduler:** registering and watching the daily reminder task (`schtasks`
  examples in the README).
- **Somali by a native speaker:** the new screen texts (list in
  web/README.md) and the 8 email templates.
- **Screen readers** (NVDA, JAWS, Narrator, VoiceOver): the bell's spoken
  unread count, the dropdown and the password checklist were checked
  automatically, not by listening.
- **Safari and Chrome:** not installed. Edge and Firefox were tested.
- **Physical phones:** touch use of the bell and the recovery screens. These
  were tested only as narrow browser windows.
- **Real databases:** run the read-only audit on a copy and decide on the
  remediation plan in `docs/DATA_INTEGRITY.md`.

## Lab 06 — Phase 5D: HTTPS readiness, QR verification, CSV export and final refinement (2026-12-24)

### Trigger

The user asked for Phase 5D:

- HTTPS and local-device readiness, without changing Apache, certificates,
  Windows trust or the firewall;
- a QR and camera audit;
- a server-side CSV export of every matching row, measured at 0 to 50,000
  rows;
- six confirmed Somali corrections;
- refinement of the notification centre and the email templates;
- removing the duplicate reset-success link;
- a global UI, responsive and accessibility review;
- evidence-based performance fixes, full regression, documentation and a
  review package.

Strict rules: only the disposable `test` database; no commits; no external
email; no scheduled tasks; no system changes.

### Changes (AI-generated, applied at the user's request)

- **HTTPS readiness.**
  - Settings: `SESSION_COOKIE_SECURE`, `TRUSTED_PROXIES` and `HSTS_MAX_AGE`.
  - `api/helpers/deployment.php`: proxy-aware https detection and client
    address, plus configuration validation on every request.
  - `cli/check_config.php`.
  - Security headers on the API and the web pages.
  - The production CORS default is empty.
  - `docs/HTTPS_SETUP.md` and `deploy/apache/dammaanad-ssl.conf.example`
    (not executed).
- **QR.** Status explanations; reissued-code wording; privacy note; preparing
  step; 30 s camera wait; an https link on insecure pages; the code removed
  from public links; result layout fixes.
- **CSV.** `GET /reports/warranties/export` (streamed, snapshot transaction,
  keyset chunks, formula protection, EN/SO headings). In the web app:
  `apiDownload()`, progress and Cancel.
- **Notifications.**
  - The centre groups notices by day, with times.
  - The UTC date off-by-one was fixed.
  - Replacement decisions go to the requesting staff member, falling back to
    all staff.
- **Emails.** All 8 templates: preheader, Outlook-safe table and button,
  mobile rules, aligned header, support line, Somali corrections.
- **Somali.** Six confirmed corrections; the open questions are in
  `docs/SOMALI_REVIEW.md`.
- **Tests.**
  - `tests/phase5d_integration.php` (63 checks) and
    `tests/export_performance.php`;
  - 24 unit checks; the `phase5d` E2E group (28 checks) plus 3 checks in
    existing groups;
  - 6 Postman requests.
- **Docs.**
  - New: HTTPS_SETUP, QR_PHYSICAL_TESTING, CSV_EXPORT, DEPLOYMENT,
    MANUAL_VERIFICATION, SOMALI_REVIEW.
  - Updated: README, web/README, API_DESIGN, API_TESTS, DATA_INTEGRITY,
    ROLE_PERMISSIONS, ARCHITECTURE.

### Problems found and fixed

1. **The CSV's purchase date and category were always empty.** The report
   API did not select them.
2. **Claim-related report pages were unstable.** They were ordered by
   warranty only, although there is one row per claim.
3. **`X-Forwarded-Proto` was trusted from any client.** It is now accepted
   only from `TRUSTED_PROXIES`.
4. **The audit log took `REMOTE_ADDR` directly.** The rate limits already used
   the client address; the audit log now uses it too.
5. **The export was quadratic.** The first streaming version needed 25 s for
   50,000 rows. EXPLAIN showed the optimiser choosing the `revoked_at` index,
   then a temporary table and a filesort for every chunk. Index hints were not
   reliable with stale statistics. The fix: ids from the primary key, then
   details for that id range. It now takes 1.4 s, with flat memory.
6. **The interrupted export was killed by PHP mid-write.** With
   `ignore_user_abort(true)`, it now stops at a chunk boundary. My
   measurement script also briefly read the previous run's log line; it now
   accepts only a new line.
7. **The production CORS default listed http origins.** On Windows an empty
   environment variable is dropped, so production could not start without
   setting it.
8. **The client's incomplete-marker check inspected too few bytes**, so it
   never matched the server's marker line. Found by a new unit test.
9. **`.sr-only` was overridden** by `.table-scroll { width: 100% }`: the
   charts' data tables made the reports page 2,440 px wide. Found by a new E2E
   check at 1536 px.
10. **The QR result title** was centred between the icon and the badge, and a
    transferred result repeated its badge in a grid of its own.
11. **The duplicate "Back to sign in"** on the reset success screen was
    removed.
12. **Notification dates older than a week** used the UTC date.
13. **Test harness:**
    - `startServer()` ignored overrides of `APP_ENV` and `APP_PUBLIC_URL`, so
      production cases could not be tested; a test may now override them.
    - My first expired-QR E2E fixture registered an already-expired warranty.
      The integrity audit correctly flagged it, so that one rendering check
      now uses a stubbed answer instead.
    - A probe script printed the disposable serve-mode accounts file (this
      run's generated passwords for test accounts) into my tool output. The
      file was deleted, and the database is dropped by every suite. Nothing
      was written to the repository or the review package.
    - In `tests/export_performance.php`, the measurement result overwrote the
      variable holding the PHP server process, so the cleanup step could not
      stop the server. Eight test servers were left running after the runs.
      They were stopped, the variable was renamed, and a short rerun (0, 1 and
      5,001 rows plus the interrupted case) passed with no server left behind.

### Reported, not changed

- **Claim notices stay role-wide.** Claims have no assigned employee, and no
  assignment was invented.
- **Text-only browser scaling is limited**, because many sizes are in pixels.
  Zoom-equivalent widths (360–1920 px) were tested.
- **Printing** still uses the on-screen report (up to 500 rows).

### Verification

All suites ran sequentially on the final code, against `test` only:

| Suite | Result | Phase 5C |
|---|---|---|
| `php -l` | 59 files, 0 errors | 55 |
| `tests/run.php` | 115 passed | 115 |
| `tests/api_integration.php` | 477 passed, 0 failed | 414 |
| `tests/postman_replay.php` | 136 passed, 1 skipped, 0 failed (133 requests) | 130 + 1 skipped |
| `tests/data_audit.php` | 11 passed | 11 |
| `tests/frontend.html`, Edge and Firefox | 257 passed each | 233 |
| `tests/print_check.php` | Edge 28, Firefox 21 | 28 / 21 |
| `tests/keyboard_check.php` | 92 passed | 92 |
| `tests/e2e_replay.php`: Edge, Firefox, Edge reversed, Firefox shuffled | 1145 passed each, 0 integrity findings | 1114 |
| `tests/export_performance.php` | all sizes pass; 50,000 rows in 1.40 s and 1.42 s; 4.0 MB peak | (new) |

No assertion was removed or loosened.

### Remaining human verification

- **Phones.** QR scanning on real Android and iPhone devices, over real
  HTTPS (`docs/QR_PHYSICAL_TESTING.md`).
- **HTTPS deployment.** The certificate, Apache virtual host and firewall
  steps are documented, not executed.
- **Real email.** SMTP delivery and rendering in Gmail and Outlook.
- **Assistive technology and browsers.** Screen readers (NVDA, Narrator,
  VoiceOver); Chrome and Safari.
- **Somali.** A native-speaker review of `docs/SOMALI_REVIEW.md`.
- **Spreadsheets.** Opening exports in Excel, LibreOffice and Google Sheets.

## Lab 06 — Phase 5E: human-verified Postman Desktop run (2026-12-24)

### Trigger

The user asked for an isolated server for a manual Postman Desktop run:

- address `http://127.0.0.1:8088/lab3/api/v1`;
- database `dammaanad_test` only, never `dammaanad_db`;
- no changes to existing records or passwords;
- no commits.

### What the assistant did

- **Checked before the run (read-only):**
  - port 8088 was free;
  - the collection has 133 requests and 137 `pm.test()` calls;
  - migrations 001–006 are installed in `dammaanad_test`;
  - the five accounts exist with the expected roles, and the role-test
    account has no role;
  - no account requires a password change;
  - there was no recent sign-in or recovery activity.
- **Started the server:** the PHP built-in server on `127.0.0.1:8088` only,
  running `tests/api_router.php` (API paths only).
  - A guard router, kept outside the repository, answers 503 unless the
    server is bound to `dammaanad_test`. It was tested with no database
    setting and with `dammaanad_db`, and refused both.
  - Email used capture into a private folder outside XAMPP and the
    repository.
- **Stopped the server** after the run, and checked the result (below).

### Problems found and fixed during setup

1. **The first guard did not work.** It used `auto_prepend_file`, which the
   PHP built-in server does not apply to router scripts.
   - It was found while testing the guard: a throwaway server on another
     port, started without `DB_NAME`, fell back to the default
     `dammaanad_db`.
   - **One health-check request (a read-only connection test) reached
     `dammaanad_db`.** Nothing was written.
   - The guard now runs inside the router itself.
2. **Every request failed with 500 at first.** Git Bash rewrote
   `APP_BASE_PATH=/lab3` into a Windows path before starting PHP.
   `APP_BASE_PATH` is now left at its default, and path rewriting is turned
   off. Nothing was written while it was failing.

### Human-verified results

Reported by the user from Postman Desktop:

- 133 requests;
- **137 tests passed, 0 failed, 0 skipped, 0 errors**;
- duration 32.377 s; average response time 148 ms.

### Verification after the run (assistant, read-only)

- **Accounts:** all five kept their roles. The role-test account has no role
  again. All are active, and none requires a password change.
- **Passwords:** no password change or reset is recorded for any account.
- **Preferences:** the customer's notification preferences are back to the
  defaults.
- **Records added:** as designed, the collection added its own records (1
  customer, 1 product, 2 product items, 2 warranties, 1 claim, 1 repair, 1
  replacement, and 47 audit entries) and revoked its own replacement
  warranty. No existing record was deleted.
- **Email:** none was captured.
- **Server:** stopped; port 8088 is free.

Recorded in `docs/API_TESTS.md` ("Phase 5E: human-verified Postman Desktop
run").

## Lab 06 — Phase 5E: final four-role review fixes and cross-browser regression (2026-12-24)

### Trigger

The user reviewed the final four-role audit (0 Critical, 0 High, 2 Medium, 6
Low) and asked for all eight defects to be fixed, with:

- regression tests for every fix;
- testing across four roles, both languages, both themes, desktop and
  360/390/412 px, in Edge and Firefox;
- the existing business-rule, API and end-to-end suites re-run;
- the disposable database and synthetic data only;
- a verification report with before-and-after screenshots.

After reviewing the report, the user asked for a better Somali
rejected-claim sentence, updated documentation and this commit.

### What changed

- **M1, QR link in the same tab (`warranties.js`):**
  - a `hashchange` listener re-verifies each new `#token=` link;
  - the code is removed from the address bar;
  - the previous request is aborted (`AbortController`);
  - a request counter makes late answers for an earlier code harmless;
  - the listener and any pending request are cleaned up.
- **M2, announcements:**
  - removed `aria-live` from the four screen-wide containers;
  - added a hidden `#screenAnnouncer` status region and `announce()` in
    `ui.js`;
  - the module and dashboard renderers announce "{screen} is ready." /
    "{screen} waa diyaar.", or a short load-error message.
- **L1, reset link in the same tab (`recovery.js`):**
  - one run per link: token, abort signal and generation number;
  - on `hashchange`, the previous token is cleared and its document
    listeners end through the signal;
  - the "checking" status shows before the new link is verified;
  - late answers are ignored.
- **L2, claim wording (`service.js`):**
  - staff, managers and administrators read "This claim…" / "Codsigan…";
  - the customer's wording is unchanged;
  - the Somali rejected-claim sentence is now "Sababta diidmada waxaad ka
    arki kartaa taariikhda codsiga." for both readers.
- **L3, L4, L5 (`app.css`, `service.js`):**
  - L3: the sidebar column is held to its width, and long labels wrap;
  - L4: link cards reserve space for the arrow;
  - L5: IMEI and serial number are in separate spans with the same text. On
    phone cards the product block takes the full width and each identifier
    wraps whole.
- **L6, bottom bar (`app.js`, `i18n.js`):** short Somali labels in the
  customer's phone bottom bar; the `aria-label` and tooltip keep the full
  names.
- **Tests:**
  - new E2E group `phase5e` (755 checks);
  - a synthetic `resetlink` account for it in `tests/e2e_replay.php`;
  - unit checks for `announce()` and the new translations in
    `tests/frontend.html`.

### Problems found during the work

1. **The first L5 fix still split the IMEI over two lines at 360 px.** It was
   noticed while reviewing the screenshots, not by the tests.
   - The check had used client rects, which report one rect for a flex item
     even when its text wraps.
   - The layout now gives the product block the full card width, with the
     separator kept on the IMEI's line.
   - The check now measures height against the line height.
2. **The L4 check found more than the audit reported.** Besides the Somali
   customer card at 360 px, notes overlapped arrows on the administrator,
   manager and staff dashboards at 360–412 px, and on the Somali customer
   dashboard at 1366 px. The same CSS rule fixes all of them.
3. **The first old-code proof stopped early.** The old code has no
   announcer, so every dashboard wait timed out. For that scratch-copy run
   only, the wait was relaxed, and the full proof then ran.
4. **Duplicate unit checks.** Reset-token checks I added to
   `tests/frontend.html` already existed from Phase 5C, which caused a
   redeclaration error. The duplicates were removed.

### Verification (assistant-run, disposable `test` database)

| Suite | Result |
|---|---|
| E2E, headless Edge | 1901 passed, 0 failed; 0 integrity findings; 0 PHP warnings |
| E2E, headless Firefox 162 | 1901 passed, 0 failed; 0 integrity findings; 0 PHP warnings (see the note on one earlier Firefox run below) |
| `phase5e` against the unchanged commit `2d01258` | 167 of 741 checks failed, covering all eight defects |
| Frontend unit page | 265 passed, 0 failed |
| Keyboard check / print check | 92 passed, 0 failed / 28 passed, 0 failed |
| Business rules / API integration / data audit | 124 / 477 / 11 passed, 0 failed |
| Postman replay | 137 tests: 136 passed, 1 skipped (HttpOnly), 0 failed |
| `php -l` | 59 files, 0 errors |

- **The Postman skip.** In the automated replay, "session cookie is
  HttpOnly" is skipped, because browsers hide `Set-Cookie` from scripts. It
  is not the human-verified Postman Desktop run recorded in the previous
  section: that run executed all 137 tests and passed them all.
- **One Firefox run failed in a pre-existing group.** One earlier full
  Firefox run had 4 failures in the unchanged `customer` group: the staff
  fixture registration did not return 201. The group passed 51/51 in two
  separate runs and in the next full Firefox run (1901/1901). The cause was
  not identified, because the check did not record the HTTP status. Its
  failure message now includes the status and error code; the assertion is
  unchanged. The Edge result was produced just before that message change.
- **No assertion was removed or loosened.**
- **Unchanged areas:** the API, the database scripts, `app/`,
  `stitch-reference/`, Apache, the firewall, HTTPS settings and scheduled
  tasks.
- The before-and-after screenshots and logs are in a review ZIP outside the
  repository.

### Remaining limitations

- **Browsers and devices:**
  - no Safari, iOS or real-device testing; phone widths are emulated;
  - CSS `:has()` is needed for the full-width phone product row (older
    browsers keep the side-by-side label).
- **Screen readers:** announcements are verified through their markup, not
  by listening.
- **Load-error announcement:** a module load failure's announcement has no
  automated check.
- **Reset during a save:** a password save already in flight for one reset
  link is not cancelled when another link opens. Its result is ignored on
  screen.
- **Somali:** the new sentences still need a native-speaker review.

## Lab 06 — Phase 6B: store catalog, inventory and product management (2026-12-24)

### Trigger

After the read-only Phase 6A architecture review, the user approved
implementation of Phase 6B only. They asked for:

- additive migrations (007 and later) for the catalog, variants, prices,
  photos, categories, brands, serialized inventory and its history;
- money as DECIMAL; existing warranty, claim, repair and replacement links
  protected; dependencies and rollback documented;
- serialized units with primary and secondary IMEI and no duplicate
  identifiers, eight stock statuses with safe transitions, stock derived
  from units; no sales, checkout or payment;
- product and inventory administration screens and REST API respecting the
  approved roles, archiving instead of deleting, with audit records;
- validated, re-encoded photos with no hotlinking or downloaded assets;
- a separate, repeatable seed for the 47 store models without fabricated
  specifications, plus small synthetic fixtures;
- the existing design, English and Somali, light and dark, no overflow from
  360 to 1920 px;
- the full regression in Edge and Firefox, an investigation of the
  intermittent Firefox failure, the documentation, and a review package; no
  commit or push.

### What changed

- **Database:** migrations `007_catalog_foundation.sql` (categories, brands,
  catalog columns on `products`), `008_product_variants_images.sql`
  (variants with DECIMAL prices and CHECK constraints, photos) and
  `009_inventory_units.sql` (tracked units, identifier index table, status
  history). Each has a documented rollback; `database/database.sql` matches
  a fresh install.
- **API:** `CatalogController`, `ProductImageController`,
  `InventoryController`, helpers `catalog.php`, `images.php` and
  `inventory.php`; warranty registration and replacement finalization update
  tracked units in the same transaction; the old product form refuses
  catalog-managed products.
- **Seed:** `cli/catalog_seed.php` with `database/catalog/catalog_plan.json`
  (47 models: 35 smartphones, 12 laptops; names, brands, categories, SKUs
  only) and `fixtures.json` (fictional "Sample" brands with demonstration
  prices and synthetic units). Dry run by default; protected databases
  refused.
- **Frontend:** "Store catalog" and "Inventory" screens (`catalog.js`,
  `inventory.js`, `catalog-format.js`), new icons, styles, translations;
  multipart uploads in `api.js`.
- **Tests:** `tests/phase6b_integration.php`, `tests/phase6b_migrations.php`,
  59 business-rule checks, 26 frontend unit checks, the E2E group `phase6b`
  (173 checks), navigation checks in `roles`, and safer account switching in
  the E2E runner.
- **Docs:** API design, database design, migrations README, requirements
  (FR-17 to FR-23), role permissions, deployment, API tests, both READMEs.

### Problems found during the work

1. **First full integration run: 721 passed, 9 failed.** All nine were
   mistakes in my new test expectations, not in the code: `??` on values
   that are legitimately `null`, a discount I had expected as 9% that is
   exactly 10%, stock counts that ignored a re-graded unit and the
   replacement unit, and the number of seed audit rows. Each expectation was
   corrected after checking the data.
2. **A cloned test client deleted the shared cookie file** when the clone was
   destroyed. The tests now send a request without the CSRF token instead
   of cloning.
3. **Firefox E2E: two failures in the photo upload check.** The gallery
   thumbnail is lazy-loaded and was below the fold, so it never loaded. The
   test now scrolls the gallery into view before checking the image.
4. **Documentation and form limits drifted from the migrations** (two column
   types; some `maxLength` values). Both now match the server.
5. **The intermittent Firefox failure from Phase 5E.** A scratch script
   reproduced a mechanism: a late request with the old session cookie gets an
   expiring `Set-Cookie` that removes the new session in the same browser.
   The E2E runner now waits for the test frame to go quiet and confirms the
   account with `GET /me`. The original flake did not recur, so this is the
   most likely cause, not a proven one. The application's authentication
   code was not changed; a possible change is listed for Phase 6C.
6. **Tooling:** `gd` is disabled in the local `php.ini`; tests load it with a
   command-line flag instead of changing XAMPP. There is no Node.js, so the
   JavaScript is checked through the browser test pages.

### Verification (assistant-run, disposable `test` database)

| Suite | Result |
|---|---|
| `php -l` | 68 files, 0 errors |
| Business rules / API integration / data audit | 183 / 731 / 11 passed, 0 failed |
| Frontend unit page | 291 passed in Edge, 291 in Firefox |
| Keyboard check / print check | 92 passed / Edge 28 and Firefox 21 passed, 0 failed |
| Postman replay | 137 tests: 136 passed, 1 skipped (HttpOnly), 0 failed |
| E2E, headless Edge | 2101 passed, 0 failed; 0 integrity findings; 0 PHP warnings |
| E2E, headless Firefox | 2101 passed, 0 failed; 0 integrity findings; 0 PHP warnings |
| Migrations | applied twice on the `c0815da` schema and data: data unchanged; rollback returns the exact earlier schema and data |

- **No assertion was removed or loosened.** The E2E runner's sign-in now
  checks more (the confirmed account), not less.
- **Unchanged:** `dammaanad_db`, `dammaanad_test`, `app/`,
  `stitch-reference/`, Apache, XAMPP and `php.ini`, the firewall, scheduled
  tasks, Git settings. Nothing was committed, pushed or deployed.
- Screenshots and logs are in a review ZIP outside the repository.

### Remaining limitations

- **Content:** catalog models have no specifications, variants or prices
  yet; the fixtures are fictional and their prices are demonstration prices.
- **Hosting:** photos need `gd` on LXI; storage use is estimated, not
  measured.
- **Browsers and devices:** headless Edge and Firefox on Windows only; phone
  widths are emulated.
- **Print:** no automated print check for the new screens.
- **Older units:** the 13 seeded units stay untracked; there is no action yet
  to attach them to variants.
- **Somali:** the new wording needs a native-speaker review.

## Lab 06 — Phase 6B final corrections and regression review (2026-12-24/25)

**Request:** the user accepted Phase 6B subject to eight corrections: stock
display for mixed availability, Somali wording, identifier integrity, a
controlled workflow for older units, test cleanup, print and responsive
checks, a review of the Firefox session race, and a final verification with
a review package. Restrictions: no change to `dammaanad_db` or
`dammaanad_test`, disposable databases only, no Apache, XAMPP, firewall or
hosting changes, no external email, no commit, push or deployment, and no
Phase 6C.

**Correction to my earlier report.** The first Phase 6B package said
migration 009 added an identifier table keeping every IMEI unique in both
slots. That was wrong: 009 has one unique key per column, and cross-column
uniqueness was enforced only by the API. Migration 010 now adds it in the
database.

### What changed

1. **Stock display.** "Low stock" is now based only on variants that have
   units, each against its own level. A separate `someVariantsUnavailable`
   flag and badge ("Some variants unavailable" / "Noocyada qaar waa
   dhammaadeen") report sold-out variants while units remain. A new
   `stock=partial` filter was added.
2. **Somali.**
   - The catalog and inventory screens now use "qalab" for a unit, and the
     suggested terms were applied.
   - Labels, statuses and error messages were reworded for natural,
     consistent language.
   - Phase 5 screens were not changed (38 lines still say "unug"); they are
     left for the native-speaker review.
3. **Identifier integrity.** I confirmed that the per-column unique keys
   cannot stop cross-column duplicates.
   - **Migration 010 (optional).** It adds the `product_item_imeis` registry
     (IMEI primary key) and three single-statement triggers (insert;
     release, then claim on update).
   - **Safety steps.** A preflight lists existing duplicates; a privilege
     probe runs first; the backfill is repeatable; a rollback is included.
   - **Kept as before.** The application check and its locking. Tests cover
     direct SQL, reversed identifiers, swaps, and two connections racing.
4. **Older units.** Managers link them one at a time, with a confirmation
   and a reason.
   - **Status from history, read under locks:** replaced if issued as a
     finalized replacement, sold if any warranty exists; otherwise the
     manager chooses an everyday status.
   - **Records:** a history event and an audit entry. Warranties, owners,
     claims, repairs and replacements are unchanged.
   - **Screens:** list (with search), detail and form. Administrators get a
     read-only view.
5. **Test cleanup.**
   - A registry in `tests/support.php` removes only the temp files and
     servers that the current process created.
   - The TLS sink no longer leaves its certificate.
   - The print check no longer recreates its cookie jar after removing it.
   - `--serve` stops cleanly on Ctrl+C or when its server stops.
   - Temp-folder listings before and after the final run are identical.
6. **Print and layout.**
   - Print checks were added for the product page and the unit record.
   - Printing hides the page tools and wraps identifiers.
   - A new E2E check flags buttons, badges and identifiers that extend past
     their card. It found a real defect: the Somali "some variants
     unavailable" badge was cut off at 360 and 768 px, first seen in the
     review screenshots and then reproduced by the check. In the full Edge
     run it also found long serial numbers running past the card in the
     inventory tables at 360 px. Both are fixed (scoped to the Phase 6B
     screens).
7. **Session race.** With the reproduced mechanism as evidence, the
   application now answers an unknown session cookie with 401 and no
   cookie. Seven checks cover it; known empty or expired sessions and
   sign-out are unchanged. The runner's synchronization is kept.
8. **Two older test date bugs.** `tests/run.php` and one integration check
   compared server results with the PHP or UTC date instead of the business
   date (Africa/Mogadishu), so they failed between 00:00 and 03:00 local
   time, when an earlier run in this round started. Both now use the
   business date, as the application does. No assertion was relaxed.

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

- **No assertion was removed or loosened.** Two test setups were made
  robust (searching for the test's own rows instead of relying on page 1);
  each now asserts more.
- **Unchanged:** `dammaanad_db`, `dammaanad_test`, `app/`,
  `stitch-reference/`, Apache, XAMPP, `php.ini`, the firewall, scheduled
  tasks, Git settings. Nothing was committed, pushed or deployed; no email
  was sent.

### Remaining limitations

- Migration 010 needs the `TRIGGER` privilege on LXI (not verified there).
  Without 010, cross-column IMEI uniqueness relies on the application check.
- The registry covers IMEIs, not serial numbers.
- The Somali wording still needs a native-speaker review.
- The link between the session fix and the original intermittent Firefox
  failure is the most likely explanation, not proven: the failure was never
  caught again.
- Print-media measurements run in Edge only.

## Lab 06 — Phase 6B finalization before commit (2026-12-25)

**Request:** part of a larger assignment. Verify that the working tree
matches the reviewed Phase 6B package, review migration 010 (preflight
failures, duplicates, missing trigger privileges, interrupted runs and
restores; check the registry against the units in both directions), keep a
tested application fallback, then commit and push Phase 6B only.

**Done:**
- The working tree diff was byte-identical to the reviewed package.
- **Review finding:** after a restore without triggers or an interrupted
  run, a rerun of 010 kept stale registry rows and could fail, or leave the
  registry wrong.
- **Fix:** section B now runs a conflict guard, then the privilege probe;
  creates the triggers before filling the registry; removes stale registry
  rows; and verifies exactly in both directions. The schema is unchanged.
- 17 new checks cover the restore-without-triggers scenario with the
  application fallback, the conflict stop, the rerun repair, the interrupted
  run and the statement order.
- API integration: 816 passed, 0 failed.
- A missing TRIGGER privilege was not exercised at runtime (that would need
  a second MariaDB account, a server-level change). It is covered by the
  statement-order check and the probe design.

## Lab 06 — Phases 6C–6L: store, sales, returns, deployment preparation and documentation (2026-12-25)

**Request:** one assignment covering Phase 6B finalization (committed
separately as `a3fca4b`) and Phases 6C to 6L: the public shop as landing
page, the verified 47-model catalog, customer accounts, cart and checkout,
orders with 24-hour reservations and simulated payments, point of sale with
the 5% staff discount, warranties started by payment plus hand-over, 7-day
returns, sales reports, the customer dashboard, Somali and responsive
review, a security review, email templates (capture only), full regression
in Edge and Firefox, deployment preparation for the LXI hosting (no
deployment), the documentation set and three review archives. All work
since `a3fca4b` stays uncommitted.

### What changed

- **Database:** migrations 011–014 (storefront customers and settings,
  orders and simulated payments, sale-to-warranty links, returns), each
  additive with a tested rollback; `database/database.sql` updated.
- **API:** storefront, account, orders and payments, point of sale, returns,
  store administration and sales report controllers, plus
  `api/helpers/commerce.php` (pricing, reservations, order actions).
- **Command line:** `cli/orders.php expire`, `cli/create_admin.php`,
  `cli/catalog_seed.php store` (47 models with verified specifications,
  demonstration prices, synthetic stock and labelled demonstration zones).
- **Web:** the shop, checkout, customer dashboard and staff order, point of
  sale, returns, store settings and sales report screens, in English and
  Somali, light and dark.
- **Photos:** 30 of 47 models have a Wikimedia Commons photo of that exact
  model, credited in `docs/IMAGE_CREDITS.md`; 17 show a neutral drawing.
- **Deployment:** `deploy/build_package.php`, `deploy/DEPLOY-LXI.md`,
  `deploy/reference_data.sql`, `deploy/settings.example.php` and an
  optional private settings file read by `api/config/config.php`.
- **Documentation:** API, role, database, diagram and Somali review updates;
  new user manual, administrator guide, installation guide, limitations and
  presentation script; Postman folder "StoreAndOrders (Phase 6C-6H)" (30
  requests) and a sanitized environment file.

### Review findings and fixes

A security and logic review of the new code found these problems; each fix
has a test.

1. `cli/orders.php` could run against a protected database. It now refuses
   `dammaanad_db` and `dammaanad_test` unless the exact name is confirmed.
2. A customer could hold any number of unpaid orders and so keep stock
   reserved. At most 3 unpaid online orders are allowed (configurable); the
   check is serialized per customer.
3. A customer could cancel, or resolve the payment of, a sale made in the
   store. Both are refused (403).
4. Confirming a pending payment after its order had been cancelled or paid
   was refused, but the refusal also rolled back the payment's
   cancellation, so it stayed pending. The cancellation is now kept and
   audited, and the request still gets 409.
5. Payment resolution did not lock the order and answered differently for
   orders that exist; it now locks the order and uses one "not found"
   message.
6. A direct refund of an order with handed-over devices left their
   warranties active. Such refunds now go through returns (409
   `USE_RETURNS`).
7. One refund key could be reused for a different return. That is now 409
   `IDEMPOTENCY_CONFLICT`.
8. Staff could put a returned faulty unit back on sale. Only a manager can
   (403 `MANAGER_REQUIRED`); the status menu follows the same rule.
9. Two return requests at the same moment could both open. A database
   conflict now answers 409 `RETURN_ALREADY_OPEN`.
10. The point of sale locked units before variants, the opposite order to
    checkout, which risks a deadlock. It now locks variants first.
11. A database error in the reservation sweep could break public pages. It
    is logged and the page still loads.
12. Staff notes in the order history were visible to the customer. They are
    now hidden from customers.
13. Production configuration accepted an empty database name or user. It is
    refused.
14. Second round: renaming a zone to a name already in use, a customer
    paying online for a Pay at the store order (409 `PAY_AT_STORE`), a
    direct refund of a paid order that is still open (409
    `CANCEL_TO_REFUND`: a manager cancels it instead, which refunds and
    releases the units), the cancel button offered to staff for paid orders
    (the server refused it), and a customer unable to ask again after a
    rejected return.
15. Layout: the Somali shop page was 387 px wide on a 360 px screen
    (sorting toolbar). Fixed in the stylesheet; the E2E check now names the
    elements that overflow.
16. Printing: the staff "Print summary" of an order printed its own
    buttons and left out the order number (shown only in the page heading).
    The summary now carries the order number and date, and buttons inside a
    printed area are hidden. Found by a new print check section (8 checks).
17. Shop cards: a tall photo stretched its card, so cards in a row had
    different picture heights. The picture area now keeps its square shape.

Test tool corrections:

- The store seed in the E2E run moved to just before the `phase6c` group
  (it was changing earlier groups' data), and a runner event constructor
  was fixed.
- The email template check now compares the exact list of 15 templates in
  both languages (it counted 8).
- The Postman store unit uses a serial number that cannot appear inside the
  SKU.
- Keyboard check: after the dashboard Tab loop moved focus past the end of
  the page (the new menu items changed where it stops), headless Edge kept
  arrow keys from reaching the page, so 5 bell checks failed. A probe showed
  the page handles the keys correctly in a fresh session and that the keys
  never reached the page. The test tool now sends arrow keys as it already
  sent Home and End.
- Firefox E2E: one run lost two groups when Firefox discarded its first
  window at start-up, while the total line still said "0 failed" (the exit
  code was 1). The total now lists groups without a result, and a browser
  that fails to start is started again once, with a note in the log.
- E2E chart check: "chart fills its card" (group `responsive`) failed
  intermittently in Edge. Its failure detail now also records whether the
  chart redraws afterwards. In the diagnosed failure the frame drew no
  rendering frames during the 20 s wait, and the chart redrew 0.1 s after
  the check, once headless Edge drew again. The check itself is unchanged.

No assertion was removed or loosened.


### Verification (assistant-run, disposable `test` database, synthetic data)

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
| `tests/e2e_replay.php`, headless Edge | 2627 passed, 1 failed (`1920px chart fills its card`: the intermittent headless-Edge timing failure explained in `docs/API_TESTS.md`); 0 integrity findings; 0 PHP warnings (2343 before; new group `phase6c`: 205) |
| `tests/e2e_replay.php`, headless Firefox | 2628 passed, 0 failed; 0 integrity findings; 0 PHP warnings |


- **Unchanged:** `dammaanad_db`, `dammaanad_test`, `app/`,
  `stitch-reference/`, Apache, XAMPP, `php.ini`, the firewall, scheduled
  tasks, Git settings, the LXI hosting. Nothing was committed, pushed or
  deployed; no external email was sent (capture transport only).

### Remaining limitations

- Not deployed. SMTP, cron and the `TRIGGER` privilege on the hosting are
  unverified; the hosting web PHP (8.4) and command-line PHP (8.3) differ.
- Payments and refunds are simulated; prices, stock and delivery zones are
  demonstration data.
- 17 of 47 models have no licensed photo.
- Edge and Firefox on Windows only: no Safari, iOS, Android or screen-reader
  testing.
- In headless Edge the "chart fills its card" check fails now and then
  (3 of 7 runs of its group on 25 December, including the final full run):
  the browser pauses rendering under virtual time, and the chart redraws as
  soon as it draws again. It passed in every Firefox run.
- The Somali wording needs a native-speaker review.
- The older Phase 5C scripts `cli/maintenance.php` and
  `cli/notifications.php` do not refuse the protected databases (the new
  `cli/orders.php`, `cli/create_admin.php` and `cli/catalog_seed.php` do).

## Lab 06 — RC2: final engineering audit, corrections and release preparation (2026-12-25)

Assistant: Claude (Claude Code). Requested by the project owner: an audit of
Phases 6B–6L with corrections, verification and release archives. No commit,
push, deployment, live email or real payment was allowed.

### What was reviewed

- the Edge chart failure;
- database and business logic (install, upgrade, keys, IMEI and serial rules, orders, payments, refunds, returns, POS, dates and times);
- every mutating command-line tool;
- email delivery and its limits, and the scheduled tasks for the LXI hosting;
- security: an independent read-only review by a sub-agent, with each finding verified before it was changed;
- Somali and English wording;
- product photos;
- the deployment package.

### Confirmed issues and corrections

Root causes are in `docs/API_TESTS.md` ("RC2 verification").

| Issue | Correction |
|---|---|
| Chart stayed 640 px in headless Edge (3 of 7 runs failed) | `<chart-frame>` measures itself on attach instead of waiting for a frame; disconnects its observer |
| Paid demo orders could hold unlimited stock | `MAX_OPEN_ONLINE_UNITS` (10) under the customer row lock; `409 TOO_MANY_UNITS_HELD`, translated |
| Login CSRF through a text/plain form | sign-in is JSON only (`415`) |
| Throttling revealed which addresses have accounts | failures also counted per address hash |
| Admin email change kept the old confirmation | clears `email_verified_at`, invalidates open links |
| Typed name in the confirmation email | generic greeting, no display name |
| `maintenance.php` and `notifications.php` did not refuse the protected databases | one guard for every mutating tool; explicit names still work for the existing Windows task |
| Unbounded SMTP waits and outbox runs | per-message deadline (`BoundedSmtp`), run budgets, resumable runs |
| A message limit as long as the run budget meant no email was ever sent (found by a new test) | limit kept 5 s below both budgets; configuration warning |
| Production accepted SMTP without authentication or with a sender other than the mailbox | configuration errors; LXI values in the settings template, password still a placeholder |
| Four overlapping cron entries on a host that allows one run per minute | `cli/cron.php`, one bounded dispatcher |
| `?status=closed` listed nothing | means every finished return |
| Five spellings of store pickup | the owner's "Dukaanka kasoo qaado — Free" / "Store pickup — Free" everywhere |
| Printed order summary without devices | print-only devices and warranties table |
| 17 placeholders | 2 photos added after review; 3 candidates rejected with reasons |

Kept after review: the quote's `availableQuantity` (only for a line that asks for more than is on sale; at most 10), now documented; "telefoon"/"taleefan" as decided in Phase 6J.

### Verification

Everything ran on the disposable `test` database, one suite at a time, on
the final code:
- `php -l`: 88 files, 0 errors;
- `run.php`: 183/0;
- integration: 1199/0;
- `frontend.html`: 313/0 in Edge and in Firefox;
- Postman replay: 169 passed, 1 skipped, 0 failed;
- keyboard: 92/0;
- print: Edge 51/0, Firefox 37/0;
- data audit: 11/0;
- E2E Edge: 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; data audit after the run: 0 findings);
- E2E Firefox: 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; data audit after the run: 0 findings);
- responsive group: 10 of 10 in Edge, 3 of 3 in Firefox;
- isolated package audit of the delivered RC2 deployment archive: 31/0;
- wording and screenshots: 36/0.

The last code change was the built-in delivery note (owner's pickup wording), with its
regression check. The full Firefox E2E run started after it; the full integration suite
(1199/0) and the Edge storefront group (213/0) were run again after it. The other suites
ran just before it; none of them reads that text.

During the work:
- the first integration run had 3 failures: one test's data was outdated, and two came from the real defect in the message limit above;
- two scratch tools had timing and pattern mistakes.

Each failure was investigated and fixed; none was rerun until it passed by luck.

- **Unchanged:** `dammaanad_db` and `dammaanad_test` (same last-change times before and after), `app/`, `stitch-reference/`, Apache, XAMPP, `php.ini`, the firewall, Windows scheduled tasks (`\Dammaanad\Notifications` was read, not changed), Git history and settings, the LXI hosting.
- **Earlier archives:** the archives from earlier phases in Downloads were kept. The RC2 archives are new files.

### Remaining limitations

- Not deployed. The LXI SMTP settings and scheduled tasks were confirmed by the provider (tickets #640 and #639) but not exercised from this application. The `TRIGGER` privilege and the visitor address behind the hosting's proxy are unchecked. The local PHP is 8.2.12; the hosting runs 8.4 for the web and 8.3 for the command line.
- Delivery is at least once: a customer can rarely receive an email twice.
- Payments and refunds are simulated; prices, stock and zones are demonstration data.
- 15 of 47 models have no licensed photo.
- No Safari, iOS, Android, screen-reader or real email client testing. The Somali wording, including the owner's "kasoo qaado", needs a native-speaker review.

## Lab 06 — RC3: final visual polish, MariaDB 10.11 compatibility and release finalization (2026-12-25)

Assistant: Claude (Claude Code). Requested by the project owner, as one
assignment:
- the footer from an owner-approved design picture, in real HTML and CSS;
- the logo everywhere, micro-animations, a WhatsApp button and Somali labels;
- the correction for MariaDB 10.11 that the owner reported;
- permission and scheduled-task procedures for the hosting;
- an incremental RC2 to RC3 update;
- four archives.

No commit, push, merge, deployment, live email, real payment or access to the
live hosting or its database was allowed.

### What was done

| Area | Change |
|---|---|
| Logo | SVG shield with a D and a check mark in the shop, sign-in page, workspace, browser tab (PNG icons rendered from it) and email header (text and colours, no image) |
| Footer | rebuilt in HTML/CSS/JS: logo with the device picture cut from the design picture (provenance in `docs/IMAGE_CREDITS.md`), shop, help and contact columns from *Store settings*, current year, warranty verification link, academic disclosures kept |
| Motion | transform and opacity only; off for reduced motion, off screen and in print; a remembered pause button; nothing hidden without JavaScript |
| WhatsApp button | shown only for a valid saved number (8 to 15 digits, no leading 0, also enforced by the API); `wa.me` with the owner's greeting in Somali or English, editable, never sent automatically; the product's public name and link on product pages |
| Labels | the owner's Somali labels (*Hubi dammaanadda*, *Isdiiwaangeli*, *Laabtoobyada*, *Qiimo-dhimis*, *Nala soo xiriir*) |
| MariaDB 10.11 | nine foreign keys from `ON UPDATE CASCADE` to `ON UPDATE RESTRICT` in `database.sql`, migrations 007/008/012/013/014 and the package; new migration 015; dashboard status; schema fingerprint extended to foreign key rules, CHECK clauses and generated expressions |
| Hosting | `deploy/set-permissions.sh` (dry run first, restore script, never 0777 or `chown`); `DEPLOY-LXI.md` runs database commands as one-off scheduled tasks because SSH cannot reach the database there; one dispatcher `*/5 * * * *` |
| Update | `Dammaanad-Electronics-RC2-to-RC3-Update.zip`: only the server files that differ from the delivered RC2 package, with manifest, checksums, backup list, update order, rollback, cache refresh and permissions; no SQL |
| Caching | `Cache-Control: no-cache` for CSS, JS, JSON and SVG, so after an update browsers load the new modules instead of mixing cached old ones with new ones |

### Verification

Everything ran on disposable databases, one suite at a time, on the final code.

On the local MariaDB 10.4.32:
- `php -l`: 89 files, 0 errors;
- `run.php`: 184 passed, 0 failed, 0 skipped;
- integration: 1220 passed, 0 failed;
- `frontend.html`: Edge 321 passed, 0 failed; Firefox 321 passed, 0 failed;
- Postman replay: 163 requests, 170 tests: 169 passed, 1 skipped, 0 failed;
- keyboard: 92 passed, 0 failed;
- print: Edge 51 passed, 0 failed; Firefox 37 passed, 0 failed;
- data audit: 11 passed, 0 failed;
- E2E Edge: 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data audit after the run: 0 findings);
- E2E Firefox: 2680 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data audit after the run: 0 findings);
- new storefront visual check: Edge 94 passed, 0 failed; Firefox 91 passed, 0 failed, 1 skipped (media emulation, Edge only);
- package audit: 35 passed, 0 failed.

On a separate MariaDB 10.11.14 server (the official Windows build, checksum
verified, started only for these tests and stopped at the end):
- the integration suite: 1206 passed, 0 failed; 1 section skipped by design: 10.11 refuses the RC2 keys, so the RC2 database that 015 converts cannot exist there (those checks run on 10.4);
- SQL checks: 14 passed, 0 failed;
- the RC2 to RC3 update on a copy of the RC2 hosting layout, with the rollback: 24 passed, 0 failed.

During the work:
- one real regression (the phone menu shrank and was centred after the menu became a grid) was found in the screenshot review, fixed, and covered by a new check proved to fail with the old rule;
- a review of the RC3 code found that the dashboard could report migration 015 as installed on a database without its nine keys. The status now needs all nine, with new checks; on the real schemas it had already been right;
- two full suite runs were stopped for these fixes, so that every suite ran again on the final code;
- the other failures were test, tool and migration-draft defects, listed with their causes in `docs/API_TESTS.md` ("RC3 verification").

None was rerun until it passed by luck.

- **Unchanged:**
  - `dammaanad_db` and `dammaanad_test` (same last-change times before and after);
  - `app/` and `stitch-reference/`;
  - Apache, XAMPP, `php.ini`, the firewall and Windows scheduled tasks;
  - Git history and settings;
  - the LXI hosting and the live database.
- **Archives:** the RC2 archives in Downloads were not changed (same SHA-256 before and after). The four RC3 archives are new files.

### Remaining limitations

- The site owner's reports about the live site were not verified by the developers:
  - PHP 8.4.28 and MariaDB 10.11.14;
  - working email, scheduled task and WhatsApp links;
  - the catalog counts.
- The update and `set-permissions.sh` were not run on the hosting. File modes could not be observed on NTFS.
- MariaDB 10.11 was tested on a separate server, not on the hosting's.
- PHP 8.3 and 8.4, Safari, iOS, Android, screen readers, real email clients and the WhatsApp app were not tested. "Reduce motion" was emulated in Edge only.
- The device picture is cut from a generated design illustration; the devices are generic, not catalog models.
- The new Somali texts need a native-speaker review.

## Lab 06 — RC4: product photos, account menu and light theme (2026-12-28)

Assistant: Claude (Claude Code). Requested by the project owner, as one
assignment:
- correct every product photo, everywhere it is shown;
- simplify the account menu and move the password change to *Settings › Security*;
- make light mode the default;
- verify it with before and after screenshots in Edge and Firefox;
- prepare an RC3 to RC4 hosting update and the RC4 archives.

Branch `feature/rc4-ui-product-fixes`, created from `main` (`47fd824`). No
commit, push, merge, deployment, live email, real payment or access to the
live hosting or its database was allowed.

### What was done

| Area | Change |
|---|---|
| Photo audit | all 47 catalogue products checked against brand, model, generation and variant on a contact sheet; the 32 RC3 photos kept byte for byte; Wikimedia Commons searched again for the 15 models without a photo, Openverse for six of the twelve that still have none (it refused every request for the other six laptops) |
| New photos | Galaxy S23, MacBook Air 13-inch M4 and MacBook Pro 14-inch (2021), CC BY-SA 4.0, local WebP; sources and edits in `docs/IMAGE_CREDITS.md` |
| Without a photo | 12 models keep the labelled drawing; no similar model's photo is used (`docs/IMAGE_AUDIT_RC4.md`, `docs/LIMITATIONS.md`) |
| Photo root causes | the product page cut off portrait photos (23 of 35, since RC3) at the bottom of its square frame; the workspace screens always drew the type drawing; the warranty, claim, repair, replacement, product, unit, customer dashboard and order-list APIs returned no photo (new `image` fields, `withProductImages()`); order, device and point-of-sale screens had no picture; `object-fit: cover` cropped photos; checkout had no pictures |
| Existing databases | `cli/catalog_images.php` `status`, `add` and `rollback`: adds only missing manifest photos, writes a journal before committing, and rolls back exactly; it refuses the protected databases |
| Account menu | avatar initials, full name and role, then *My profile*, *Settings* and *Sign out*, for every role, in English and Somali; no *Change password* entry and no email address |
| Settings | *Appearance* (Light, Dark), *Language* (English, Somali), *Security › Change password* (current, new, confirm, *Update password*); the profile holds personal details only; old `#change-password` links open Settings; the API, password rules, sessions and the mandatory change after a reset are unchanged |
| Theme | light on every first visit and for new accounts, whatever the system setting; dark applied before the first paint (no flash), saved and kept after signing out and in; the toggle and Settings stay in step; Light listed before Dark |
| Hosting update | `deploy/UPDATE-RC3-TO-RC4.md` and `Dammaanad-Electronics-RC3-to-RC4-Update.zip`: changed files only, no SQL, the photo step as one-off scheduled tasks, backup and rollback |

### Verification

Everything ran on disposable databases on a separate MariaDB 10.11.14
server (the hosting's version), one suite at a time, on the final code:
- `php -l`: 92 files, 0 errors;
- `run.php`: 184 passed, 0 failed, 0 skipped;
- integration: 1206 passed, 0 failed (one section skipped by design, as in RC3);
- `frontend.html`: Edge 337 passed, 0 failed; Firefox 337 passed, 0 failed;
- Postman replay: 163 requests, 170 tests: 169 passed, 1 skipped, 0 failed;
- keyboard: 92 passed, 0 failed;
- print: Edge 51 passed, 0 failed; Firefox 37 passed, 0 failed;
- data audit: 11 passed, 0 failed;
- E2E Edge: 2685 passed, 0 failed (15 groups; API server: 0 PHP errors or warnings; data audit after the run: 0 findings);
- E2E Firefox: 2685 passed, 0 failed, with the same notes. In the first full run, one group (`responsive`) gave no result because a browser call timed out. It passed alone and in two later full runs, the second on the final code. The cause was not found, and it is reported as an unexplained intermittent timeout;
- storefront visual check: Edge 94 passed, 0 failed; Firefox 91 passed, 0 failed, 1 skipped (media emulation, Edge only);
- new `rc4_ui_check.php`: Edge 98 passed, 0 failed; Firefox 98 passed, 0 failed;
- new `rc4_catalog_images.php`: 20 passed, 0 failed;
- package audit: 37 passed, 0 failed (the RC3 checks with 35 photos, plus the photo tool run from the package);
- the RC3 to RC4 update on a copy of the RC3 hosting layout, with the photo step and the rollback: 31 passed, 0 failed (no SQL; the photo step; permissions dry run; rollback of the photos, then the files);
- screenshots: before: Edge 25 passed, Firefox 25 passed (23 pictures each); after: Edge 26 passed, 0 failed, Firefox 26 passed, 0 failed (24 pictures each).

During the work:
- the screenshot review found a real defect from RC3: the product page cut off portrait photos, 23 of the 35. It was fixed, and the RC4 check now measures every picture against the frames that clip it. With the old rule that measurement failed in Edge; it passes in Edge and Firefox with the fix. Every browser suite, the packages, the audit, the update test and the screenshots ran again afterwards;
- the new check found a real gap (checkout showed no product pictures), which was fixed;
- a review of the new photo tool before its test was written led to the rollback refusing a journal for another image folder;
- the other failures were test and tool defects, listed with their causes in `docs/API_TESTS.md` ("RC4 verification").

None was rerun until it passed by luck.

- **Unchanged:**
  - `dammaanad_db` and `dammaanad_test` (no file in their folders changed after 24 December 2026);
  - `app/` and `stitch-reference/`;
  - Apache, XAMPP, `php.ini`, the firewall and Windows scheduled tasks;
  - Git history and settings;
  - the LXI hosting and the live database.
- **Archives:** the RC2 and RC3 archives in Downloads, and the other files there, were not changed (same SHA-256 before and after). The four RC4 archives are new files.

### Remaining limitations

- 12 of the 47 models have no photo (the reasons are listed per model in `docs/IMAGE_CREDITS.md`). The owner's own photos can be added through *Catalog › product › Photos*.
- Three near matches are disclosed: the ThinkPad T14 photo is the Gen 2 AMD model, the 14-inch MacBook Pro's chip is not visible, and the MacBook Air M4 photo shows a shop demo screen.
- The update and the photo step were not run on the hosting, and MariaDB 10.4 was not rerun for RC4 (no schema change).
- PHP 8.3 and 8.4, Safari, iOS, Android, real phones and screen readers were not tested.
- The new Somali texts need a native-speaker review.

## Lab 06 — RC4 photo review (2026-12-28)

### Request

A review of the first RC4 build asked to continue RC4 in the same working tree
(no reset, no commit, push or deployment, no live data). The SKUs,
configurations and links come from `database/catalog/store_catalog.json`; a
source link identifies a device but does not give the right to use a photo.

1. ThinkPad T14: the SKU is the Gen 2 Intel and the photo showed the Gen 2 AMD.
   Replace it with a verified Gen 2 Intel photo, or disclose the pictured
   variant in both languages; never change the hardware specifications.
2. Check the twelve models without a photo against the exact hardware, the
   offered colours and the usage terms (Wikimedia, Openverse, Flickr, supplier
   feeds with permission, the shop's own photos). The blue Spark 20 reference
   is not an offered colour: do not publish it, recolour it or invent stock.
   Check the MacBook Air M4 price masking. The M1 Pro needs chip evidence; do
   not infer the chip from the case.
3. Keep the manifest, WebP pairs, credits, audit and tests in step; make sure
   the database update handles the incorrect photos already loaded and
   protects the store's own photos; test preview, add and undo on a disposable
   database; show the result in Edge and Firefox, light and dark, with
   labelled before/after contact sheets; rebuild the four archives.

### What was done

- **ThinkPad T14:** replaced by the CC0 photo "ThinkPad T14.jpg" (Edvard10).
  It was identified as the Gen 2 Intel from what it shows, checked against
  Lenovo PSREF: the T14 label, the 11th-generation Intel Core i5 sticker and the
  fingerprint reader on the palm rest (Gen 1 and Gen 2 only; the Gen 1 has 10th
  generation processors). The screen content was blurred. The pictured unit's
  Nordic keyboard is named in the alt text, because the catalogue states no
  layout. The specifications were not changed.
- **MacBook Pro M1 Pro:** the first RC4 photo was withdrawn (it does not show
  the chip). The new photo is the underside of a 14-inch 2021 MacBook Pro, a
  still from its owner's unboxing video, which names the M1 Pro (CC BY 3.0; the
  licence was read on the video page). The serial number was blurred, and no
  colour is claimed.
- **MacBook Air M4:** the price masking was measured and is complete; the photo
  is unchanged.
- **Spark 20:** the blue picture is reference only. Nothing was added.
- **The twelve models:** still without a photo. Commons (lookups by name and
  category, because its search refused requests; the earlier search tool had
  counted those refusals as "no results"), Openverse, a Flickr web search, and
  supplier or shop photos (none with a permission) found nothing usable.
  Openverse kept refusing requests for five laptops (EliteBook x360 1040 G8,
  Latitude 5420, MacBook Air M3, MacBook Pro M2 Pro and M3 Pro), so they were
  not searched there. The reasons are in the manifest and
  `docs/IMAGE_CREDITS.md`.
- **`cli/catalog_images.php`:** retires the withdrawn photos (manifest
  `withdrawn`, exact stored names, own product only). It records every retired
  row in the journal, promotes the next photo where a retired main photo has no
  replacement, and restores everything on rollback, keeping a main photo the
  store chose since. A store photo is never touched.
- Documents, the update guide, the Somali review list and the test
  expectations were updated. The four archives were rebuilt.

### Verification

All runs used disposable databases and synthetic data, one suite at a time,
on the separate MariaDB 10.11.14 test server (final code and photos):
- `php -l`: 92 files, 0 errors;
- `run.php`: 184 passed, 0 failed, 0 skipped;
- integration: 1206 passed, 0 failed (one section skipped by design, as in RC3);
- `frontend.html`: Edge 337 passed, 0 failed; Firefox 337 passed, 0 failed;
- Postman replay: 163 requests, 170 tests: 169 passed, 1 skipped, 0 failed;
- keyboard: 92 passed, 0 failed;
- print: Edge 51 passed, 0 failed; Firefox 37 passed, 0 failed;
- data audit: 11 passed, 0 failed;
- E2E Edge and Firefox: 2685 passed, 0 failed each (15 groups; API server: 0 PHP errors or warnings; groups without a result: 0; data integrity after the run: 0 findings);
- storefront visual check: Edge 94 passed, 0 failed; Firefox 91 passed, 0 failed, 1 skipped (media emulation, Edge only);
- `rc4_ui_check.php`: Edge 99 passed, 0 failed; Firefox 99 passed, 0 failed (new check: no withdrawn photo is served, and the T14 and M1 Pro show their reviewed photos);
- `rc4_catalog_images.php`: 28 passed, 0 failed (preview, add with retirement, promotion, protection of the store's photos, exact undo, and a main photo chosen by the store after the update kept on undo);
- package audit: 37 passed, 0 failed (35 photos; the photo tool run from the package finds nothing to add or retire);
- the RC3 to RC4 update on a copy of the RC3 hosting layout: 32 passed, 0 failed (status: 4 to add, the RC3 T14 photo to retire; added 4, retired 1, only `product_images` changed; undo restored the RC3 T14 row and removed the four rows and eight files);
- photo review screenshots: before and after, Edge and Firefox, 17 views in light and dark plus the T14 page in Somali: 38 passed, 0 failed in each run. The labelled before/after contact sheets are in the review archive.

After the first full run only the manifest's text changed (the T14 alt texts and the reasons for the models without a photo). Every suite that reads the manifest was run again, with the same counts. The suites that do not read it kept their first-run results on the same code.

The entry above lists three "near matches". The ThinkPad T14 and MacBook Pro M1 Pro photos are now replaced, and the MacBook Air M4 masking was checked. The remaining disclosures are listed in `docs/LIMITATIONS.md`.

Unchanged: `dammaanad_db` and `dammaanad_test`, `app/` and `stitch-reference/`, Apache, XAMPP, `php.ini`, Git history and settings, the LXI hosting and the live database. Nothing was committed, pushed or deployed. The four RC4 archives were rebuilt, and the first-build archives were kept aside. The other files in Downloads were not changed (same SHA-256).

### Remaining limitations

- Twelve models still have no photo; the owner's own photos can be added through *Catalog › product › Photos*.
- The M1 Pro photo shows the underside, the only view whose source names the chip. Commons' own licence review of that file was still pending (the licence was checked on the video page).
- The update and the photo step were not run on the hosting.
- The new Somali alt texts need a native-speaker review.
