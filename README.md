# Dammaanad Product Warranty System

## Project Overview

Dammaanad is an academic proposal for digitizing warranty operations at a
hypothetical electronics retail store. The scenario includes paper-based
registration, difficulty verifying coverage when receipts are lost, manual
expiry calculations, IMEI/serial identification, claims, repairs,
manager-approved replacements, QR verification, and warranty reports.

The project proposes web and mobile applications, a shared REST API, and a
relational database. This workspace contains Lab 03 planning documents only;
it does not claim that a real interview, implementation, client approval, or
testing has occurred.

## Initial Academic Scope

- User authentication and role management.
- Customer and product registration.
- IMEI and serial-number validation and warranty registration.
- Automatic expiry calculation and warranty status/search, including
  receipt-free lookup of an existing registration.
- QR-code verification.
- Claim submission and approve/reject workflow.
- Repair and replacement management, with manager approval before a
  replacement is finalized.
- Active, expired, and claim-related warranty reports.
- A dashboard with operational warranty and claim statistics.
- Shared REST API and relational database for web and mobile clients.

The exact business policies, permissions, data fields, and quality targets
remain proposed pending academic review.

## Separate Future Commercial Possibilities

The following are outside the initial academic scope unless separately
approved: point-of-sale or inventory integrations, automated email/SMS,
payments, multi-retailer commercial tenancy, external repair-provider
integrations, bulk migration, advanced analytics, and report exports.

## Proposed Architecture

The web and mobile applications use a shared REST API. The API applies
authentication, authorization, validation, warranty calculations, claim and
service workflows, verification, reports, and dashboard rules. A shared
relational database is the source of truth for users, customers, products,
identifiers, warranties, claims, repairs, and replacements. The clients do
not maintain separate warranty databases.

Technology, deployment, identity-provider, and QR implementation choices are
not specified.

## Issue-Aligned Documentation

The `US-01` through `US-15` identifiers and titles in
[User Stories](docs/USER_STORIES.md) follow the supplied issue list. The
same IDs are used in [Requirements](docs/REQUIREMENTS.md),
[Backlog](docs/BACKLOG.md), and [Sprint Plan](docs/SPRINT_PLAN.md).
The shared API foundation is tracked separately as technical enabler
`EN-01`, preceded by planning enabler `EN-02`; the additional cross-cutting
API requirement is `FR-16`.

| Document | Purpose |
|---|---|
| [Meeting notes](docs/MEETING_NOTES.md) | Simulated exercise for the hypothetical academic scenario |
| [Requirements](docs/REQUIREMENTS.md) | Functional and measurable non-functional requirements, assumptions, and traceability |
| [SRS-lite](docs/SRS.md) | Scope, roles, system overview, business rules, and acceptance criteria |
| [User stories](docs/USER_STORIES.md) | The 15 issue-aligned stories with Given/When/Then criteria |
| [Product backlog](docs/BACKLOG.md) | MoSCoW priorities, Fibonacci estimates, dependencies, and proposed sprints |
| [Sprint plan](docs/SPRINT_PLAN.md) | Sprint 0 and a recalculated development roadmap |
| [AI activity log](AI_LOG.md) | AI-assisted drafting, revision activity, and verification limits |

## Status

The hypothetical scenario and supplied issue titles are planning inputs, not
verified client statements or evidence that GitHub issues were retrieved.
Priorities, estimates, and policy decisions are proposals. No application
code, commit, or push is part of this documentation revision.
