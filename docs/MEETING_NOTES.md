# Simulated Client Requirements Exercise

> **Hypothetical academic scenario only.** This is a simulated requirements
> exercise based on the assumed needs supplied for coursework. No real client
> interview or meeting occurred; no client feedback, decision, or approval is
> claimed. The notes paraphrase the supplied assumptions and are not quotes.

## Exercise Information

- Project: Dammaanad Product Warranty System
- Client scenario: Hypothetical electronics retail store (name not supplied)
- Exercise type: Academic simulation
- Participants: None; no interview was conducted
- Source: User-provided scenario assumptions and issue titles
- Status: Scenario inputs captured; detailed policies remain open

## Assumed Scenario Inputs

| Topic | Assumption supplied for this exercise | Initial project implication |
|---|---|---|
| Registration | Warranty registration is currently paper-based. | Authorized staff need digital customer, product, identifier, and warranty registration. |
| Receipt loss | Verifying warranties is difficult when receipts are lost. | Existing registrations must be searchable and verifiable without requiring the receipt for every lookup. Initial registration evidence is a separate open policy. |
| Expiration | Warranty expiry is calculated manually. | The system should calculate expiry from approved coverage inputs. Duration and date-boundary rules remain open. |
| Identification | IMEI and serial numbers identify products. | Capture and verify the applicable identifier(s); formats and uniqueness boundaries remain open. |
| Service | Claims, repairs, and replacements need management. | Support claim submission/decisions and track repair/replacement outcomes. |
| Replacement control | A manager must approve replacements. | A replacement cannot be finalized before an authorized manager decision. |
| Verification | QR-code warranty verification is required. | Support a QR verification flow with approved, privacy-safe results. |
| Reporting | Active, expired, and claim-related warranty reports are needed. | Provide role-authorized reports for the three categories. |

## Issue Alignment Supplied for Planning

The following identifiers and titles are planning inputs supplied by the
project owner. They are not represented as GitHub content retrieved or
verified by this exercise.

| ID | Supplied issue title |
|---|---|
| US-01 | User Authentication |
| US-02 | User Role Management |
| US-03 | Customer Registration |
| US-04 | Product Registration |
| US-05 | Serial Number and IMEI Verification |
| US-06 | Warranty Registration |
| US-07 | Automatic Warranty Expiration |
| US-08 | Warranty Status Verification |
| US-09 | QR Code Verification |
| US-10 | Warranty Claim Submission |
| US-11 | Claim Approval and Rejection |
| US-12 | Repair Management |
| US-13 | Product Replacement Management |
| US-14 | Warranty Reports |
| US-15 | Dashboard and Statistics |

The cross-cutting REST API/shared database requirement is retained separately
as FR-16 and the implementation foundation as EN-01. See
[Requirements](REQUIREMENTS.md) and [Backlog](BACKLOG.md).

## Initial Academic Scope and Future Work

The initial academic scope retains web and mobile applications, a shared REST
API, and a shared relational database, in addition to the scenario needs and
the supplied `US-01` through `US-15` issue list.

Potential future commercial work—such as point-of-sale integration,
automated notifications, payments, multi-retailer tenancy, external repair
providers, bulk migration, advanced analytics, and report exports—is
separate from this initial scope. These are not assumed client decisions or
current sprint commitments.

## Open Questions

These details were not supplied in the hypothetical scenario and must not be
treated as client-approved answers.

| ID | Open question |
|---|---|
| OQ-01 | What account fields, authentication method, and recovery process are appropriate for the academic demonstration? |
| OQ-02 | Which roles can be assigned, and which actions are restricted to each role? |
| OQ-03 | Which customer, product, and registration fields are mandatory? |
| OQ-04 | When is IMEI required, when is serial number required, and what are their validation and uniqueness rules? |
| OQ-05 | Is proof of purchase required for first registration, and what alternatives are accepted if a receipt is lost? |
| OQ-06 | What starts coverage, what duration applies, and is expiry inclusive? |
| OQ-07 | What claim fields, states, transitions, and evidence are required? |
| OQ-08 | What information should be included in an approval/rejection decision? |
| OQ-09 | What repair fields and statuses are required? |
| OQ-10 | What must a manager review, and how should a rejected replacement request be handled? |
| OQ-11 | What warranty details may a QR verifier see, and how should invalid or revoked codes behave? |
| OQ-12 | What report filters, dashboard measures, user permissions, and date ranges are needed? |
| OQ-13 | Which web/mobile workflows, browser/device versions, privacy rules, and service targets are expected? |

## Non-Decisions

- The assumed requirements and issue titles do not constitute a real
  interview, client response, or stakeholder approval.
- No warranty duration, receipt policy for first registration, identifier
  uniqueness rule, claim status model, or QR disclosure policy is invented.
- The technology stack, deployment model, and production readiness are not
  decided.
- No development or testing activity is recorded as completed.
