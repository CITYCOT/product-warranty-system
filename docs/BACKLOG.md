# Dammaanad Product Backlog

## Product Goal

Deliver the 15 supplied issue-aligned capabilities for the hypothetical
electronics store, while retaining the shared REST API, receipt-free
warranty lookup, and manager approval before replacement finalization.

## Estimation and Status

Story points use the Fibonacci scale (1, 2, 3, 5, 8, 13) as relative effort
estimates, not time commitments. Priorities, estimates, dependencies, and
sprint assignments are proposals. Every active work item is **Proposed**;
no development or test completion is claimed.

`US-01`–`US-15` exactly match the supplied issue IDs/titles and map to
`FR-01`–`FR-15`. `EN-01` is the cross-cutting API/database foundation for
`FR-16`, preceded by planning enabler `EN-02`; neither is an additional
GitHub issue. `FC-01` is an optional future commercial candidate, not an
issue or initial-scope commitment.

## Prioritized Initial Backlog

| Rank | ID | Backlog item | MoSCoW | Points | Dependencies | Proposed sprint | Status |
|---:|---|---|---|---:|---|---|---|
| 1 | EN-02 | Scenario policy, API contract, and NFR verification baseline | Must | 5 | — | Sprint 0 | Proposed |
| 2 | EN-01 | Shared REST API and relational database foundation (FR-16) | Must | 8 | EN-02 | Sprint 0 | Proposed |
| 3 | US-01 | User Authentication (FR-01) | Must | 8 | EN-01 | Sprint 1 | Proposed |
| 4 | US-02 | User Role Management (FR-02) | Must | 5 | US-01 | Sprint 1 | Proposed |
| 5 | US-03 | Customer Registration (FR-03) | Must | 3 | US-01, US-02 | Sprint 1 | Proposed |
| 6 | US-04 | Product Registration (FR-04) | Must | 3 | US-01, US-02 | Sprint 1 | Proposed |
| 7 | US-05 | Serial Number and IMEI Verification (FR-05) | Must | 5 | US-04 | Sprint 1 | Proposed |
| 8 | US-06 | Warranty Registration (FR-06) | Must | 5 | US-03, US-04, US-05 | Sprint 2 | Proposed |
| 9 | US-07 | Automatic Warranty Expiration (FR-07) | Must | 5 | US-06 | Sprint 2 | Proposed |
| 10 | US-08 | Warranty Status Verification (FR-08) | Must | 5 | US-05, US-06, US-07 | Sprint 2 | Proposed |
| 11 | US-09 | QR Code Verification (FR-09) | Must | 5 | US-06, US-08 | Sprint 2 | Proposed |
| 12 | US-10 | Warranty Claim Submission (FR-10) | Must | 5 | US-01, US-06 | Sprint 2 | Proposed |
| 13 | US-11 | Claim Approval and Rejection (FR-11) | Must | 5 | US-02, US-10 | Sprint 3 | Proposed |
| 14 | US-12 | Repair Management (FR-12) | Must | 5 | US-02, US-10 | Sprint 3 | Proposed |
| 15 | US-13 | Product Replacement Management (FR-13) | Must | 8 | US-02, US-11, US-12 | Sprint 3 | Proposed |
| 16 | US-14 | Warranty Reports (FR-14) | Must | 5 | US-02, US-07, US-10, US-11 | Sprint 4 | Proposed |
| 17 | US-15 | Dashboard and Statistics (FR-15) | Should | 5 | US-02, US-14 | Sprint 4 | Proposed |

## Future Commercial Candidate (Not Initial Scope)

| ID | Candidate | MoSCoW | Points | Dependencies | Proposed sprint | Status |
|---|---|---|---:|---|---|---|
| FC-01 | Export warranty reports to CSV; optional extension of US-14 | Could | 3 | US-14 | Not scheduled | Deferred / outside academic scope |

Other separate future possibilities include POS/inventory integration,
automated notifications, payments, multi-retailer tenancy, external repair
providers, bulk migration, and advanced analytics. They are not current
backlog commitments.

## Recalculated Sprint Totals

| Sprint | Included work | Total |
|---|---|---:|
| Sprint 0 | EN-02 (5), EN-01 (8) | 13 |
| Sprint 1 | US-01 through US-05 | 24 |
| Sprint 2 | US-06 through US-10 | 25 |
| Sprint 3 | US-11 through US-13 | 18 |
| Sprint 4 | US-14 and US-15 | 10 |

The totals are indicative estimates, not capacity or duration promises.
EN-02 is a planning enabler, not an implementation story or completed work.

## Traceability

- `US-01` → `FR-01` through `US-15` → `FR-15`, one-to-one, using the supplied
  issue order.
- `FR-16` → `EN-01`, the shared REST API/database foundation, which supports
  all API-backed user stories.
- `EN-02` is the prerequisite planning enabler for `EN-01`.
- `FC-01` is a future optional extension of the `US-14` reporting capability;
  it is not part of the current issue list or initial scope.
- Acceptance criteria are in [User Stories](USER_STORIES.md); requirements,
  assumptions, and open questions are in [Requirements](REQUIREMENTS.md).
