# Software Requirements Specification (SRS-lite)

## 1. Introduction

This SRS-lite describes Dammaanad for a hypothetical electronics retail store
as an academic requirements exercise. It is not a real-client interview
record, approved specification, or evidence of completed implementation.

## 2. Purpose

The system is intended to replace paper-based warranty registration and
manual expiry calculations with digital customer, product, and warranty
records; identifier- and QR-based verification; claim/repair/replacement
management; and warranty reports.

## 3. Scope

### Initial Academic Scope

- The 15 issue-aligned capabilities `US-01` through `US-15`.
- Shared REST API and relational database foundation (`FR-16`, `EN-01`).
- Receipt-free lookup of existing warranty registrations.
- Manager approval before a replacement is finalized.
- Web and mobile applications using consistent API behavior.

### Deferred Commercial Possibilities

Point-of-sale/inventory integration, automated notifications, payment
processing, multi-retailer tenancy, external repair-provider integrations,
bulk migration, advanced analytics, and report exports are outside the
initial academic scope. Report export is a possible **Could** candidate in
the backlog, not a current release commitment.

## 4. Stakeholders

| Stakeholder | Proposed interest |
|---|---|
| Hypothetical store owner | Sets business policy and reviews project outcomes |
| Store staff | Register customers/products/warranties and verify records |
| Customer | Register or view own warranty and submit a claim |
| Claims staff | Assess claims and record decisions |
| Repair staff | Track repairs and service outcomes |
| Manager | Approve or reject product replacement requests |
| Administrator | Manage accounts and role assignments |
| Development and QA team | Implement, review, and verify approved requirements |
| Course reviewer | Assess academic requirements and traceability |

These roles are proposed for the hypothetical scenario, not confirmed by an
actual client.

## 5. User Roles

| Role | Proposed access |
|---|---|
| Customer | View permitted own records and submit claims for own registered products |
| Store staff | Register customers, products, identifiers, and warranties; perform scoped searches; assist with claims |
| Claims staff | Review claims and record approval/rejection and reasons |
| Repair staff | Update repair records linked to claims |
| Manager | Review and approve/reject replacement requests; view authorized reports/dashboard |
| Administrator | Manage user roles and access configuration |

The final role matrix and separation of duties remain open for review. The
REST API enforces the approved permissions for both clients.

## 6. System Overview

The proposed web application supports staff administration, warranty
registration/search, claim operations, reports, and dashboard views. The
mobile application supports agreed customer/staff workflows and QR scanning.
Both clients use the shared REST API. The API applies authentication,
authorization, validation, expiry calculations, status verification, and
service workflows against the shared relational database.

The API and database requirement is `FR-16`; its proposed technical foundation
is backlog enabler `EN-01`. The exact stack, hosting, identity integration,
and QR design are undecided.

## 7. Functional Requirements

The detailed requirements are in [Requirements](REQUIREMENTS.md). `US-01`–
`US-15` follow the supplied issue titles and map one-to-one to `FR-01`–
`FR-15`. `FR-16` is cross-cutting.

| ID | Capability |
|---|---|
| FR-01 | Authenticate users |
| FR-02 | Manage user roles |
| FR-03 | Register customers |
| FR-04 | Register products |
| FR-05 | Verify serial number and IMEI |
| FR-06 | Register warranties |
| FR-07 | Calculate warranty expiry automatically |
| FR-08 | Verify warranty status, search records, and support lookup without a receipt |
| FR-09 | Verify warranty using a QR code |
| FR-10 | Submit warranty claims |
| FR-11 | Approve or reject claims |
| FR-12 | Manage repairs |
| FR-13 | Manage product replacements with manager approval |
| FR-14 | Report active, expired, and claim-related warranties |
| FR-15 | Show dashboard and statistics (Should) |
| FR-16 | Use a shared REST API and relational database (cross-cutting Must) |

## 8. Non-Functional Requirements

The measurable proposed baseline is in
[Requirements](REQUIREMENTS.md): search/report/API latency targets,
availability, encrypted transport and authorization, data integrity,
responsive and accessible core journeys, supported browser/mobile versions,
and backup recovery objectives. These targets require review and are not
claimed as tested.

## 9. Business Rules

1. Users must authenticate before non-public functions; access is controlled
   by assigned roles.
2. A warranty links a customer and product to applicable IMEI/serial
   identifier(s).
3. An existing warranty can be searched and verified without the customer
   presenting the original receipt for that lookup. Initial-registration
   evidence remains undecided.
4. Expiry is calculated from approved coverage start and duration rules; no
   duration or date-boundary policy is assumed.
5. Claims are linked to registered products and warranties.
6. Claim approval/rejection and reason are retained in claim history.
7. Repairs and replacements are linked to the relevant claim.
8. A replacement cannot be finalized before an authorized manager approves
   it.
9. Warranty search, QR results, reports, and dashboard data obey role scope;
   unauthenticated QR results do not expose customer personal information.
10. Future commercial candidates are excluded unless separately approved.

## 10. Constraints

- The client scenario is hypothetical and academic.
- The proposed clients are web and mobile applications.
- The REST API and shared relational database are required project elements.
- Initial scope aligns to the supplied `US-01`–`US-15` issue list.
- Exact technology choices and unresolved business policies are not specified.
- No real-client approval or completed test result is asserted.

## 11. Assumptions

- Authorized staff digitize the paper-based warranty registration process.
- IMEI, serial number, or both identify products as applicable.
- Existing registrations are retrievable without the original receipt.
- Warranty expiry uses approved start-date and duration rules.
- Managers approve replacement requests before finalization.
- The dashboard is Should; commercial report export is a separate Could
  candidate.

See the assumptions and open questions in
[Requirements](REQUIREMENTS.md) and
[Simulated Meeting Notes](MEETING_NOTES.md).

## 12. Acceptance Criteria

Release acceptance remains proposed and requires review. The following
criteria summarize the issue-linked story criteria in
[User Stories](USER_STORIES.md):

1. The 15 issue-aligned stories satisfy their three Given/When/Then criteria.
2. Only authenticated users can access protected functions, with role
   permissions enforced through the shared API.
3. Staff can register customers, products, applicable identifiers, and
   warranties; duplicate identifiers are handled under the approved rule.
4. Warranty expiry and active/expired status match approved date policies.
5. Staff can search and verify an existing warranty without the original
   receipt; QR verification returns only approved information.
6. A customer can submit a claim for their registered product; authorized
   claims staff can approve/reject it and retain the reason/history.
7. Repair records remain linked to claims; replacement finalization is blocked
   until manager approval.
8. Reports distinguish active, expired, and claim-related warranties; the
   Should dashboard summarizes approved measures.
9. Web and mobile clients use consistent API validation and authorization.
10. Agreed NFR tests pass with recorded evidence before release acceptance.
    No such testing is claimed completed here.
