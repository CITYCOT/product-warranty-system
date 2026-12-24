# Data integrity (Lab 06 Phase 5B, updated in Phase 5C)

This document covers:

- the read-only integrity audit;
- what the audit found in the demonstration data, and where each finding came
  from;
- what was corrected, and where;
- the business rules added for the problems found: open repairs (5B),
  business time zone, replacement coverage and IMEI check digits (5C);
- how to audit a database that already holds real records, and the
  remediation plan for what such an audit finds.

The protected databases (`dammaanad_db`, `dammaanad_test`) were **not** read or
changed. Every result below comes from the disposable `test` database, loaded
from `database/database.sql` and `database/seed.sql`.

## The audit

`database/integrity_audit.sql` is a set of 28 `SELECT` statements; checks 26–28
were added in Phase 5C. It never writes. Each statement returns one row per
problem, as `check`, `record` and `detail`.

The test helper `runIntegrityAudit()` in `tests/support.php` runs the statements:

- only `SELECT` statements;
- inside `START TRANSACTION READ ONLY`;
- followed by a rollback.

It is wired into two test scripts:

- `tests/data_audit.php` audits the original Phase 5B seed, the original seed
  with the fixture corrections, and the corrected `seed.sql`.
- `tests/e2e_replay.php` audits the database after the whole browser suite.
  Any finding fails the run, so a workflow that leaves contradictory records
  behind is caught.

| Area | Checks |
|---|---|
| Chronology | `REPLACEMENT_DECIDED_BEFORE_REQUEST`, `REPLACEMENT_FINALIZED_BEFORE_DECISION`, `REPLACEMENT_BEFORE_CLAIM`, `CLAIM_HISTORY_BEFORE_CLAIM`, `REPAIR_BEFORE_CLAIM`, `WARRANTY_PURCHASE_AFTER_START`, `WARRANTY_REGISTERED_AFTER_EXPIRY` |
| Coverage and expiry | `CLAIM_OUTSIDE_COVERAGE`, `WARRANTY_EXPIRY_RULE`, `OVERLAPPING_WARRANTIES` |
| Claim and service status | `RESOLVED_CLAIM_WITH_OPEN_REPAIR`, `APPROVED_CLAIM_WITH_OPEN_REPAIR`, `IN_REPAIR_CLAIM_WITHOUT_REPAIR`, `SERVICE_ON_UNAPPROVED_CLAIM`, `REPAIR_COMPLETION_MISMATCH`, `CLAIM_HISTORY_INVALID_STEP`, `CLAIM_STATUS_NOT_IN_HISTORY` |
| Replacement warranty chain | `FINALIZED_WITHOUT_TRANSFER`, `FINALIZED_CLAIM_NOT_RESOLVED`, `TRANSFER_CHAIN_BROKEN` |
| Duplicates | `POSSIBLE_DUPLICATE_CUSTOMER`, `MULTIPLE_OPEN_CLAIMS`, `MULTIPLE_OPEN_REPAIRS`, `MULTIPLE_ACTIVE_REPLACEMENTS`, `CUSTOMER_LINK_MISMATCH` |
| Phase 5C | `IMEI_CHECK_DIGIT_INVALID` (Luhn computed in SQL), `APPROVED_REPLACEMENT_WITHOUT_SNAPSHOT` (approved before migration 004), `REPLACEMENT_COVERAGE_SHORTENED` (a continuing warranty that ends before the one it replaced) |

`CLAIM_OUTSIDE_COVERAGE` and `WARRANTY_REGISTERED_AFTER_EXPIRY` compare a UTC
moment with a business calendar day, so they allow one day either side. They
still report every seed finding exactly, because those are months out.

## Findings in the original seed (27, all corrected in Phase 5C)

The seed shipped in Phase 5B is kept unchanged as
`tests/fixtures/seed_phase5b_original.sql`. `tests/data_audit.php` asserts its
exact findings: the 27 below, plus 7 from the Phase 5C checks (six IMEIs whose
check digit fails, and approved RPL-2 without a coverage snapshot).

| Finding | Records | Origin |
|---|---|---|
| Replacement decided before it was requested (e.g. RPL-000002 shows *requested 23 Dec 2026* but *decided 16 Jan 2025*) | RPL 2, 3, 4 | **Seed data.** The seed did not set `created_at` (which is also the "requested" date), so it took the import time, while the decision dates were fixed 2025–2026 values. |
| Claim history older than the claim | CLM 1–5 | Seed data (same cause). |
| Repair opened before its claim | RPR 1, 2 | Seed data (same cause). |
| Claim filed outside the warranty's coverage | CLM 2, 3, 4 | Seed data (same cause: the claim date was the import date, after the warranties expired). |
| Warranty registered after it expired | W 2, 3, 4, 5, 7, 9 | Seed data (same cause). |
| Approved claim with an open repair | CLM 2 | Seed data. When a repair opens, the API moves the claim to `in_repair`; the seed inserted the repair without that move. |
| Repair or replacement on a claim that was never approved | CLM 3, 4 | Seed data. CLM-3's history went from submitted straight to in_repair. RPL-3 belonged to rejected claim CLM-4. |
| Invalid status step in the claim history | CLM 3 | Seed data (same record). |
| Finalized replacement without a transferred warranty | RPL 4 | Seed data. Finalizing creates the continuing warranty; the seed set the status only. |
| Stored warranty duration does not match the end date | W 4, 6, 8 | Seed data. Two-year warranties whose period includes 29 February end one day later than *start + 730 − 1*. |

### Found in application logic: resolved claim with an open repair

In Phase 5A the browser suite finalized seed replacement RPL-1 while that
claim's repair RPR-1 was still open. The API resolved the claim and left the
repair open. This came from **application logic**, not data:
`POST /replacements/{id}/finalize` did not check for open repairs. Phase 5B
fixed it (next section), and the audit at the end of `tests/e2e_replay.php`
ensures no run can produce such a record again.

## Business rule added in Phase 5B: no finalization while a repair is open

Rule: `POST /replacements/{id}/finalize` returns **409 `OPEN_REPAIR_EXISTS`**
while any repair on the same claim is `requested` or `in_progress`. The
response details list each open repair:

```json
{ "field": "repairId", "code": "REPAIR_OPEN", "message": "Repair RPR-000005 is still requested.", "repairId": 5, "repairStatus": "requested" }
```

- **No side effects.** Repairs are never completed or cancelled automatically.
  Staff close the repair from its own page; finalization then succeeds.
- **No new state on refusal.** A refused request changes nothing and writes no
  audit entry.
- **Concurrency.** The check runs inside the finalize transaction, after the
  claim row is locked (`SELECT … FOR UPDATE`), and reads the claim's open
  repairs with `FOR UPDATE`. Repair creation locks the same claim row first.
  Lock order: claim → replacement / warranty → repairs → product item.
- **Creating a replacement while a repair is open is still allowed;** only
  issuing the unit is blocked.
- **Interface.** Staff see the blocked state with a link to the repair and a
  *Check again* action. Managers see a waiting message. Customers are not
  shown internal repair details. Messages exist in English and Somali.

## Seed corrections (Phase 5C)

`database/seed.sql` now contains the reviewed corrections, keeping every demo
scenario:

- explicit `created_at` on every record, consistent with its own history;
- complete claim histories, with no skipped steps;
- the replacement on a rejected claim is now on a resolved claim instead (RPL-3
  is rejected on claim 6, so a rejected replacement can still be shown);
- RPL-4 is finalized with its coverage snapshot, and its continuing warranty
  W-11 (unit 13, 595 days from 19 Oct 2026) transfers from W-6;
- RPL-2 is approved with a snapshot (approved 16 Jan 2025, original expiry
  9 Mar 2025, 53 days left);
- W 4, 6 and 8 store their real duration (731 days);
- IMEIs are synthetic, with valid check digits, stored as text.

`tests/data_audit.php` checks the result:

- the corrected `seed.sql` has **0 findings**;
- the claim statuses, replacement states, RPL-2 snapshot, RPL-4/W-11 transfer
  and IMEIs are exactly as intended;
- the original seed with `tests/fixtures/seed_corrections.sql` leaves exactly
  the 7 Phase 5C findings.

The seed was run only against the disposable `test` database.

## One clock for stored times (Phase 5B)

Every stored time is UTC. `api/config/database.php` sets the connection zone to
UTC; the web app reads API date-times as UTC and shows them in the browser's
local time. Before Phase 5B, creation times followed the server's local zone
(UTC+3 on the test machine), so a record could show its own decision up to
3 hours before it existed.

Records already stored in a real database before that change keep their
local-time `created_at` values. They are not rewritten; reviewing them needs
the offset that applied when each was written.

## Business time zone (implemented in Phase 5C)

Calendar decisions use one configurable business time zone,
`BUSINESS_TIMEZONE`, default `Africa/Mogadishu` (UTC+3, no daylight saving).
Stored times stay UTC.

It decides:

- "today" for warranty status, coverage checks and claim eligibility;
- the dashboard's "registered today" counts;
- the start of the business day in reports;
- the date a replacement is approved and issued;
- which expiry reminders are due.

It replaces `APP_TIMEZONE`, which is no longer read.

The helpers are in `api/helpers/clock.php`: `businessToday()`,
`businessDayStartUtc()`, `sqlBusinessToday()`, `calendarDaysBetween()` and
`addCalendarDays()`. An invalid zone stops the API with 500
`CONFIGURATION_ERROR` instead of silently using UTC.

Tests in `tests/run.php` and `tests/api_integration.php` use a fixed clock
(`APP_TEST_NOW`, honoured only when `APP_ENV=test`):

- 20:59:59 UTC is still the previous business day, and 21:00:00 UTC is the next
  one;
- a warranty that expires on day D is active all of D in Mogadishu and expired
  from 21:00 UTC;
- running the server in UTC or UTC+3 gives the same answers;
- stored values do not change.

## Replacement coverage (implemented in Phase 5C)

Before Phase 5C, a replacement approved while the warranty was active, but
completed after it expired, created a new warranty that had already ended
(Phase 5B review: W-000012). The owner's rule, now implemented:

1. **At approval** the API records the business date (`approved_on`), the
   original warranty's expiry on that day (`approval_expires_on`) and the
   coverage days left, counted inclusively (`approval_remaining_days`).
   Migration 004 adds the columns.
2. **At finalization** the new warranty starts on the issue day and lasts
   exactly the remaining days. Its expiry is *issue date + remaining − 1*, and
   never earlier than the original expiry. A delay between approval and issue
   therefore never costs the customer coverage.
3. **Extensions** are the days the new warranty runs past the original expiry
   because of that delay. They are reported in the response, the audit details
   and the replacement page ("coverage extended by N days").
4. **No coverage at approval** (approved on or after the expiry date, so 0
   days left): finalization is refused with 409 `COVERAGE_REVIEW_REQUIRED`
   (`NO_COVERAGE_AT_APPROVAL`), and staff are notified to review it. An
   already-expired warranty is never created.
5. **Approved before migration 004** (no snapshot): such a replacement is
   finalized with the original expiry while that warranty is still active.
   Once it has expired, the API returns 409 `COVERAGE_REVIEW_REQUIRED`
   (`NO_APPROVAL_SNAPSHOT`). Old decision times are never reinterpreted to
   invent a snapshot.
6. **Audit and concurrency.** Approval and finalization write audit details
   with the calculation. The finalize transaction locks the claim and the
   replacement, so two simultaneous finalizations give one success and one
   409, and never a second transfer.

Tests cover:

- approval and issue on the same day;
- delayed issue (+10 days, extended);
- approval on the last day (1 day left);
- approval after expiry (0 days, 409);
- an early issue;
- legacy active and legacy expired replacements;
- leap years;
- simultaneous finalization.

These are in `tests/run.php` and `tests/phase5c_integration.php`.

## IMEI check digits (Phase 5C)

- **New and changed units:** an IMEI must be exactly 15 digits, with a valid
  Luhn check digit. It is stored as text, so leading zeros are kept.
- **Same rule on both sides:** the API returns 422 `INVALID_CHECK_DIGIT`, and
  the unit form says the same before sending.
- **No IMEI is fine:** a unit can still be registered with a serial number
  only.
- **Existing records are not changed.** They may have been mistyped, and only
  the device or its box can confirm the right number. Audit check 26 reports
  them.

## Auditing a real database, and the remediation plan

This phase did not touch any real database. To review one (for example
`dammaanad_db`), the owner should:

1. **Make a copy.** Use `mysqldump` and import it into a new, separate
   database, never the live one. The audit is read-only, but run it on the copy
   anyway.
2. **Run the audit.** Run migrations 001–006 on the copy first (checks 26–28
   need the 004 columns), then `database/integrity_audit.sql` in a MySQL client
   or phpMyAdmin. Each row returned is one finding.
3. **Classify each finding by origin:**
   - *Imported or demo data*, such as the seed patterns above: correct it, or
     remove the demo data with `database/demo_data_cleanup.sql`.
   - *Written by older application logic*, such as a resolved claim with an
     open repair (before 5B), a replacement warranty that had already ended
     (before 5C, `WARRANTY_REGISTERED_AFTER_EXPIRY` or
     `REPLACEMENT_COVERAGE_SHORTENED`), or local-time `created_at` values
     (before 5B): see the remediation for that check below.
   - *Genuine*, such as two customers sharing a family phone
     (`POSSIBLE_DUPLICATE_CUSTOMER`): accept it and record why.
4. **Remediate by hand, one record at a time.** Use the application where it
   offers the action (close the repair, revoke and re-register a warranty).
   For anything else, write a reviewed SQL statement inside a transaction on
   the copy, re-run the audit, then repeat the same reviewed statement on the
   live database during a maintenance window, after a fresh backup. Write an
   audit note for every change.

   | Check | Suggested remediation |
   |---|---|
   | `RESOLVED_CLAIM_WITH_OPEN_REPAIR` | Find out what happened to the device. Complete or cancel the repair from its page; do not reopen the claim. |
   | `WARRANTY_REGISTERED_AFTER_EXPIRY` or `REPLACEMENT_COVERAGE_SHORTENED` on a replacement warranty | Work out the coverage that was left on the approval day from the decision record. Revoke the dead warranty and register the correct one, with a note. |
   | `APPROVED_REPLACEMENT_WITHOUT_SNAPSHOT` | Complete it while the original warranty is active (the API does this safely). After expiry, a manager decides; the API refuses until then. |
   | `IMEI_CHECK_DIGIT_INVALID` | Check the number on the device (dial `*#06#`) or its box, then correct the unit. Never "fix" the digit by calculation. |
   | Local-time `created_at` (before 5B) | Leave as is. Note the offset (UTC+3 on the original server) when reading those rows. |
   | Chronology or history gaps | Correct only with evidence from paper records; otherwise accept and record why. |

5. **Re-run the audit.** It should return no findings, or only findings that
   were accepted and recorded. The CLI and the API never "repair" data
   automatically.

## Phase 5D: export integrity and report fields

- **Report fields.** The warranty report (list and CSV) now carries
  `purchaseDate` and the product `category`. Both were missing from the API, so
  every exported "Purchase date" and "Category" cell was empty. No stored data
  was wrong; only the report query was.
- **Stable order.** The claim-related report has one row per claim, so
  ordering by warranty alone let two claims of one warranty swap places
  between pages. It is now ordered by warranty, then claim (both newest
  first). `tests/phase5d_integration.php` pages through it one row at a time
  and finds every warranty-claim pair exactly once.
- **Complete or clearly incomplete.** The export counts the matching rows
  first (sent as `X-Export-Row-Count`), then streams them from the same
  read-only snapshot. If the written count differs, or anything fails after
  streaming started, the file ends with `# EXPORT INCOMPLETE` and the web app
  refuses to save it.
- **Measured:** 0, 1, 5,000, 5,001, 10,000 and 50,000 synthetic rows. For each
  size: every row present exactly once, newest first, count equal to the
  header ([CSV_EXPORT.md](CSV_EXPORT.md)).
- **Audit log addresses.** `audit_logs.ip_address` now uses the same client
  address as the rate limits. Behind a configured trusted proxy this is the
  forwarded client address rather than the proxy's. Existing rows are not
  changed.
- The read-only integrity audit (`database/integrity_audit.sql`, 28 checks)
  is unchanged. The E2E runs still finish with 0 findings.
