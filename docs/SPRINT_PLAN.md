# Sprint 0 and Proposed Development Roadmap

## Planning Status

This is a proposed academic roadmap for a hypothetical electronics retail
store. It aligns to the supplied `US-01`–`US-15` issue IDs. No team capacity,
velocity, dates, or client approval is known. Estimates are proposals and no
implementation or testing is represented as complete.

## Sprint 0 — Shared Foundation and Planning

**Proposed goal:** Establish the shared API/database foundation and resolve
the policy and test-baseline questions required before implementing
warranty workflows.

**Proposed workload:** 13 points.

| Work item | Deliverable | Estimate |
|---|---|---:|
| EN-02 | Scenario policy, API contract, and NFR verification baseline | 5 |
| EN-01 | Shared REST API and relational database foundation; depends on EN-02 | 8 |

EN-02 is a planning enabler, not a supplied GitHub issue or implementation
commitment. Scenario policy questions—especially initial receipt evidence,
warranty duration, identifier uniqueness, role permissions, and QR disclosure—
remain open until reviewed.

## Proposed Development Roadmap

| Sprint | Goal | Backlog items | Estimated workload |
|---|---|---|---:|
| Sprint 1 | Deliver authentication, role management, customer/product registration, and identifier verification. | US-01, US-02, US-03, US-04, US-05 | 24 points |
| Sprint 2 | Register warranties, calculate expiry, verify/search status without receipts, verify by QR, and submit claims. | US-06, US-07, US-08, US-09, US-10 | 25 points |
| Sprint 3 | Deliver claim approval/rejection, repair tracking, and manager-controlled replacement outcomes. | US-11, US-12, US-13 | 18 points |
| Sprint 4 | Deliver role-scoped reports and dashboard/statistics; complete integration and release-readiness review. | US-14, US-15 | 10 points |

Totals match the estimates in the
[product backlog](BACKLOG.md). They are relative estimates, not schedule
commitments. The optional `FC-01` CSV export is not assigned to a sprint.

## Proposed Deliverables

- **Sprint 0:** API/data foundation and documented policy/test questions.
- **Sprint 1:** Authenticated role-aware users, customers, products, and
  verified IMEI/serial capture.
- **Sprint 2:** Digital warranties, automatic expiry, status/search lookup
  without receipt, QR verification, and customer claim submission.
- **Sprint 3:** Claim decision history, repair records, and replacement
  requests with manager approval before finalization.
- **Sprint 4:** Active/expired/claim-related reports and a Should dashboard;
  integration and release-readiness evidence if actually completed.

## Definition of Ready

A story may be selected when:

- Its supplied issue ID/title, linked FR, and acceptance criteria are clear.
- Relevant date, identifier, role, claim, QR, or replacement policy is
  approved or explicitly marked as a blocker.
- Dependencies and affected records are identified.
- The team has estimated the work and considers it suitable for the sprint.
- Applicable security, privacy, invalid-input, and failure cases are
  understood.

## Definition of Done

A story is done only when:

- All three Given/When/Then criteria for its story pass.
- Relevant automated/manual test evidence is recorded.
- Authentication and role authorization are verified.
- Warranty calculation and status follow approved date rules.
- Receipt-free lookup, QR privacy, and identifier validation behave as
  specified.
- Claim decisions are traceable and replacement finalization is blocked
  until manager approval.
- Data integrity, error handling, and rollback are verified where applicable.
- Web/mobile behavior is consistent through the shared API.
- Documentation and traceability are updated and required review is recorded.

## Risks and Responses

| Risk | Proposed response |
|---|---|
| Receipt evidence at initial registration is unclear | Separate initial registration evidence from subsequent receipt-free lookup and record the policy decision |
| Warranty duration/date boundary is unknown | Confirm before accepting expiry and active/expired report behavior |
| IMEI/serial uniqueness varies by product | Establish per-product rules and test duplicate handling |
| Role changes leave stale privileges | Verify role enforcement at the API boundary |
| QR response exposes personal data | Approve a minimal verification response and test unauthenticated access |
| Replacement bypasses manager control | Enforce the approval prerequisite and test all alternate API paths |
| Scope expands to commercial features | Keep Could items deferred unless separately authorized |

## Review Cadence

For each sprint, plan against dependencies and capacity, review delivered work
against acceptance criteria, record actual test evidence, and hold a
retrospective. These activities are proposed; this plan does not claim they
have occurred.
