# Dammaanad Product Warranty System

## Project Overview

Dammaanad is an academic proposal for digitizing warranty operations at a
hypothetical electronics retail store. The scenario includes paper-based
registration, difficulty verifying coverage when receipts are lost, manual
expiry calculations, IMEI/serial identification, claims, repairs,
manager-approved replacements, QR verification, and warranty reports.

The project proposes web and mobile applications, a shared REST API, and a
relational database. This workspace contains Lab 03 planning documents and
proposed Lab 04 design artifacts; it does not claim that a real interview,
implementation, client approval, or testing has occurred.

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

## Lab 04 — Proposed Design and Architecture

The following artifacts are academic design proposals, not implemented
functionality. They preserve the Lab 03 requirement and story identifiers,
including the open policy decisions and proposed quality targets.

| Artifact | Description |
|---|---|
| [System architecture](docs/ARCHITECTURE.md) | Layered web/Flutter/API/database architecture, data flow, security, and traceability |
| [Database design](docs/DATABASE_DESIGN.md) | Proposed MariaDB schema, relationships, constraints, normalization, and test scenarios |
| [REST API design](docs/API_DESIGN.md) | Proposed shared API routes, authorization, payloads, validation, and errors |
| [Use-case diagram](docs/diagrams/use-case.puml) | Roles and warranty/claims/service/report workflows |
| [Class diagram](docs/diagrams/class.puml) | Domain entities, types, operations, associations, and multiplicities |
| [Sequence diagram](docs/diagrams/sequence.puml) | Warranty registration, QR creation, search, and QR verification flows |
| [ERD](docs/diagrams/erd.puml) | Crow's-foot relationships corresponding to the proposed SQL schema |
| [Database schema](database/database.sql) | Non-destructive `dammaanad_db` InnoDB schema for MariaDB/MySQL |
| [Sample seed data](database/seed.sql) | Fictional Somali sample data with deliberately unusable password placeholders |

### XAMPP database setup (manual; not executed)

1. Start the XAMPP MySQL/MariaDB service.
2. Open phpMyAdmin or the MySQL command-line client.
3. Import `database/database.sql` to create the database and tables. The
   script uses `CREATE DATABASE IF NOT EXISTS` and does not drop existing
   databases or tables.
4. Import `database/seed.sql` once after schema creation to load fictional
   sample records. Its password values are unusable placeholders and cannot
   be used to sign in.
5. Confirm the installed MariaDB/MySQL version enforces the declared CHECK
   constraints; do not treat seed data as policy approval or test evidence.

No SQL was executed as part of this lab. Warranty durations, expiry
boundaries, identifier uniqueness scope, registration evidence, and role
permissions require human review. See
[Database Design](docs/DATABASE_DESIGN.md) and
[Requirements](docs/REQUIREMENTS.md).

### Project structure

```text
README.md
AI_LOG.md
docs/
  REQUIREMENTS.md
  SRS.md
  USER_STORIES.md
  BACKLOG.md
  SPRINT_PLAN.md
  MEETING_NOTES.md
  ARCHITECTURE.md
  DATABASE_DESIGN.md
  API_DESIGN.md
  diagrams/
    use-case.puml
    class.puml
    sequence.puml
    erd.puml
database/
  database.sql
  seed.sql
```
