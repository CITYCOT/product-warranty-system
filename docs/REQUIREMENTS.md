# Dammaanad Requirements

## 1. Purpose and Status

This is a proposed requirements baseline for an academic project using a
hypothetical electronics retail store scenario. The scenario assumptions and
the 15 issue titles are inputs supplied for coursework; they do not represent
a real client interview or verified GitHub content.

The proposed solution consists of web and mobile applications, a shared REST
API, and a shared relational database. Priorities, policies, and measurable
targets require human review.

MoSCoW priorities are provisional: **Must** is essential to the proposed
initial release; **Should** is valuable but deferrable; **Could** identifies
optional future work outside the initial academic scope.

## 2. Scope

### Initial Academic Scope

- Authentication, role management, customer/product registration, and
  identifier verification.
- Warranty registration, automatic expiry calculation, status/search
  verification without a receipt for existing records, and QR verification.
- Claim submission and approval/rejection, repair management, and
  manager-approved product replacement.
- Active, expired, and claim-related warranty reports and a dashboard with
  operational statistics.
- Web/mobile clients using one shared REST API and relational database.

### Future Commercial Possibilities (Could; Not Initial Scope)

Point-of-sale/inventory integrations, automated email/SMS notifications,
payment processing, multi-retailer tenancy, external repair-provider
integrations, bulk migration, advanced analytics, and CSV/report exports
require separate approval and are not initial release requirements.

## 3. Functional Requirements

`US-01` through `US-15` match the supplied issue IDs. `FR-16` is a
cross-cutting architecture requirement traced to `EN-01`, not an additional
GitHub issue.

| ID | Priority | Requirement | Issue / trace |
|---|---|---|---|
| FR-01 | Must | The system shall authenticate users before granting access to non-public functions and shall provide a sign-out mechanism. | US-01 |
| FR-02 | Must | An authorized administrator shall be able to assign, change, and revoke user roles; each protected operation shall enforce the assigned role. | US-02 |
| FR-03 | Must | Authorized staff shall be able to register and update customer records using the fields approved for the academic project. | US-03 |
| FR-04 | Must | Authorized staff shall be able to register and maintain product records needed to identify the product covered by a warranty. | US-04 |
| FR-05 | Must | During registration and lookup, the system shall validate applicable IMEI and/or serial-number values and reject duplicates within the approved uniqueness scope. | US-05 |
| FR-06 | Must | Authorized staff shall be able to register a warranty linked to a customer and product, recording approved coverage and purchase details and an optional receipt reference where available. | US-06 |
| FR-07 | Must | The system shall calculate and store/display warranty expiry from the approved coverage start and duration rule, and shall update the warranty status according to the approved date-boundary rule. | US-07 |
| FR-08 | Must | Authorized users shall be able to search and verify existing warranties by customer, product, IMEI, or serial number and see the applicable status without presenting the original receipt for that lookup. | US-08 |
| FR-09 | Must | The system shall associate a QR code with a warranty and return a privacy-limited verification result when a valid code is scanned; invalid or unknown codes shall not be represented as valid. | US-09 |
| FR-10 | Must | An authenticated customer shall be able to submit a claim for a product registered to that customer, and authorized staff shall be able to assist with or record a submission where permitted. | US-10 |
| FR-11 | Must | Authorized claims staff shall be able to approve or reject a submitted claim, record the decision and reason, and retain the claim's status history. | US-11 |
| FR-12 | Must | Authorized staff shall be able to create and update repair records linked to a claim, including the approved repair status and relevant dates. | US-12 |
| FR-13 | Must | Authorized staff shall be able to request and record a product replacement linked to a claim; an authorized manager shall approve or reject the request, and the system shall prevent finalization before approval. | US-13 |
| FR-14 | Must | Authorized users shall be able to view reports that distinguish active warranties, expired warranties, and warranties associated with claims, within their access scope. | US-14 |
| FR-15 | Should | The system should provide an authenticated dashboard showing approved operational statistics for warranties and claims, limited to the viewer's access scope. | US-15 |
| FR-16 | Must | The web and mobile applications shall use the same REST API and shared relational database for warranty operations; the API shall apply consistent validation, authorization, and business rules. | EN-01; cross-cutting US-01–US-15 |

## 4. Non-Functional Requirements

Targets are proposed for academic planning. Workload, supported versions, and
measurement windows must be agreed before acceptance.

| ID | Category | Measurable requirement | Proposed verification |
|---|---|---|---|
| NFR-01 | Performance | With 10,000 warranty records and an agreed representative query mix, at least 95% of warranty search and report requests shall complete within 2 seconds, excluding client network latency. | Repeatable load test with documented dataset, queries, and percentile results. |
| NFR-02 | Performance | Under 50 concurrent authenticated users at the agreed workload, at least 95% of API read requests shall complete within 2 seconds and at least 95% of state-changing requests shall complete within 3 seconds, excluding client network latency. | API load test with documented concurrency and response percentiles. |
| NFR-03 | Availability | During the agreed operating measurement period, service availability shall be at least 99.0%, excluding scheduled maintenance announced in advance. | Availability monitoring report for the agreed period. |
| NFR-04 | Security | All production client-to-API and API-to-database connections shall use approved encrypted transport; the release authorization test set shall contain zero unauthorized successful operations. | Configuration review and positive/negative role-based tests. |
| NFR-05 | Data integrity | The database shall enforce approved identifier uniqueness and valid customer/product/warranty/claim/repair/replacement relationships; all duplicate, orphan-record, and manager-approval-bypass tests shall pass. | Database constraint review and integrity/authorization tests. |
| NFR-06 | Usability / accessibility | All core registration, lookup, QR, claim, service, report, and dashboard journeys shall work at the agreed desktop and mobile viewport sizes; all form controls shall have programmatic labels and keyboard-operable actions. | Responsive checks and automated/manual accessibility checks against the selected standard. |
| NFR-07 | Compatibility | The agreed web core-journey test set shall pass on the latest two stable versions of each selected browser; the mobile application's core workflows shall pass on the agreed Android/iOS version matrix. | Versioned browser/device matrix and recorded test results. |
| NFR-08 | Recoverability | The proposed backup design shall support an RPO of no more than 24 hours and RTO of no more than 8 hours; a restore exercise shall meet both targets before release. | Timed restore exercise using a production-equivalent backup. |

## 5. Assumptions

- The store is hypothetical and the exercise is academic; no real client
  interview or approval is claimed.
- The paper-based process is replaced by authorized staff entering digital
  records.
- Existing warranties can be found by stored customer/product/IMEI/serial
  data without requiring the original receipt for each later verification.
- Whether a receipt or alternative evidence is required for initial
  registration remains undecided.
- IMEI, serial number, or both may apply depending on product type; exact
  formats and uniqueness scope require review.
- Warranty expiry uses an approved start-date and duration rule; no duration
  or inclusive/exclusive date boundary is assumed.
- Manager approval is required before a replacement is finalized.
- QR verification exposes only an approved, privacy-limited result.
- Web and mobile clients use one API and shared relational database.
- The Should dashboard and all Could commercial features may be deferred
  without removing Must functions.

## 6. Open Questions

| ID | Question requiring decision |
|---|---|
| OQ-01 | What authentication method, user fields, and account-recovery behavior are appropriate? |
| OQ-02 | What roles exist and which user can manage role assignments? |
| OQ-03 | Which customer, product, and warranty registration fields are mandatory? |
| OQ-04 | Which product types require IMEI, serial number, or both; what are the validation and uniqueness rules? |
| OQ-05 | What evidence is required for initial registration if the receipt is missing? |
| OQ-06 | What starts warranty coverage, what duration applies, and is the expiry date inclusive? |
| OQ-07 | What customer claim fields, eligibility rules, states, and transitions are required? |
| OQ-08 | What claim decision reasons and approval permissions are required? |
| OQ-09 | What repair statuses, dates, and notes are required? |
| OQ-10 | What information must a manager review before approving/rejecting a replacement? |
| OQ-11 | What data can an unauthenticated QR verifier see, and how should revoked or copied codes behave? |
| OQ-12 | What report filters and dashboard statistics are required for the academic demonstration? |
| OQ-13 | What service targets, privacy rules, supported browsers/devices, and retention policies apply? |

## 7. Ambiguity and Consistency Review

- **Issue mapping:** `US-01`–`US-15` retain the supplied titles and map in
  order to `FR-01`–`FR-15`; `FR-16` and `EN-01` cover the required shared API
  and database foundation.
- **Authentication and authorization:** `FR-01` and `FR-02` separate
  authentication from role management; downstream operations remain
  permission-controlled.
- **Receipt-free search:** `FR-08` requires lookup of an existing
  registration without a receipt. It does not decide evidence requirements
  for creating the initial registration (OQ-05).
- **Expiry:** `FR-07` requires automatic calculation while leaving coverage
  start, duration, and date-boundary policy open (OQ-06).
- **Identifier consistency:** `FR-05` validates IMEI/serial identifiers and
  `FR-08` uses them for search; uniqueness and product applicability remain
  open (OQ-04).
- **Claims and replacements:** `FR-11` concerns claim decisions; `FR-13`
  concerns product replacement and manager approval. They are distinct
  workflows.
- **Verification:** `FR-08` is authenticated/scoped warranty search;
  `FR-09` is QR verification with privacy limits.
- **Reports and dashboard:** `FR-14` is a Must report capability; `FR-15` is
  a Should summary dashboard. CSV/report export remains a separate Could
  candidate and is not in the initial scope.
- **Measurability:** NFR-01–NFR-03 and NFR-08 have numeric targets;
  NFR-04–NFR-07 define observable pass criteria. All targets require
  agreement before testing.
- **Evidence:** No requirement is represented as client-approved or tested.

## 8. Approved scope change: store foundation (Lab 06 Phase 6B, 24 December 2026)

The product owner approved extending the system toward a store for
Dammaanad Electronics (online and in-store sales, USD, new, used and
refurbished devices, English and Somali, light and dark). Warranty
management remains the core purpose. The work is split into phases; Phase 6B
delivers only the database, inventory and product-management foundation.
This changes section 2 for the items below; the rest of "Future Commercial
Possibilities" still needs separate approval.

| ID | Priority | Requirement | Status in Phase 6B |
|---|---|---|---|
| FR-17 | Must | Managers and administrators shall maintain a store catalog: brands, six categories, products with display name, unique SKU and web address, English and Somali descriptions, structured specifications, release year, standard warranty and coverage summary, featured flag and publication. Products are archived, never deleted. | Implemented |
| FR-18 | Must | Each product shall have variants (condition new, used or refurbished; RAM; storage; processor option) with a unique SKU, original and optional sale price in USD (exact decimals), the computed discount and a low-stock level. | Implemented; prices marked as demonstration prices |
| FR-19 | Must | Staff and managers shall receive serialized units (serial number, IMEI, optional second IMEI, colour, condition through the variant, acquisition details) with no duplicate identifier, including between first and second IMEIs. | Implemented |
| FR-20 | Must | Each unit shall have one of eight stock statuses (in stock, reserved, sold, returned, under repair, replaced, damaged, unavailable) with safe transitions, a reason for manual changes and a full history. Stock shall be counted from the units, not stored as a number. | Implemented; reserved, sold, returned set only by workflows |
| FR-21 | Should | Products shall have a gallery of up to 12 photos (JPEG, PNG or WebP, checked by content, re-encoded, thumbnails, main photo, order, descriptions in both languages). | Implemented; needs GD on the server |
| FR-22 | Must | Warranty registration and replacement finalization shall keep tracked stock correct (a registered unit becomes sold; an issued replacement becomes replaced) without changing the warranty, claim, repair and replacement rules. | Implemented |
| FR-23 | Should | A repeatable seed shall load the 47 approved store models (more phones than laptops) without inventing manufacturer specifications or prices, plus a small fictional fixture set. | Implemented (names and SKUs only); verified specifications are Phase 6C |
| FR-24 | Must | Stock shall be shown as in stock, low stock, out of stock and, separately, "some variants unavailable" when units are available but some active variants have none; low stock uses each variant's own low-stock level. | Implemented (final corrections) |
| FR-25 | Should | A manager shall be able to link a unit registered before stock tracking to a variant, after an explicit confirmation and with a reason. A unit with warranty or replacement history is never made available stock, and no warranty, owner, claim, repair or replacement changes. Each link is recorded in the unit history and the audit log. | Implemented (final corrections) |

Not in Phase 6B (later phases, already approved as direction): public
storefront and landing page, cart, checkout, orders, 24-hour reservations,
pickup and neighbourhood delivery fees, demonstration payment, printable
receipts, 7-day returns, staff discount enforcement at sale time (the 5%
limit is stored and tested as a rule), sales reports and revenue after
confirmed payment and handover, account linking for buyers. No payment
gateway or financial credential is in scope.

Constraints recorded for this scope: PHP 8.4 and MariaDB shared hosting (LXI)
with a 5 GB storage limit, no background services or frameworks; photos are
stored as compressed WebP (about 1200 px and 400 px thumbnails); no
hotlinked or downloaded third-party images.

## 9. Store sales and service (Lab 06 Phases 6C–6L, 25 December 2026)

These requirements cover the later phases approved as direction in section 8.
Warranty management stays central: a warranty starts only when a device is
both paid and handed over. All payments and refunds are simulated
(demonstration only); no payment gateway or financial credential is used.
Prices are demonstration prices in USD; there is no VAT.

| ID | Priority | Requirement | Status |
|---|---|---|---|
| FR-26 | Must | The public shop shall be the landing page: search, category, brand, condition and price filters, sorting, product pages with variants and photos (with credit), stock shown as a level only, in English and Somali (Somali by default for a new visitor; a saved choice is kept), light and dark, 360–1920 px. | Implemented |
| FR-27 | Must | Customers shall register with email confirmation, keep a cart and wishlist (server-side once signed in), compare products, and see their orders, devices, warranties, claims and returns in their own dashboard. | Implemented |
| FR-28 | Must | Checkout shall offer free store pickup or delivery to an administrator-configured neighbourhood zone with its fee (demonstration fees; unknown zones refused). The server recalculates every price and fee and refuses a changed total; a repeated request does not create a second order. | Implemented |
| FR-29 | Must | An order shall reserve its units for 24 hours (configurable); unpaid orders are cancelled when the reservation ends and the units go back in stock. A customer holds at most 3 unpaid online orders (configurable). | Implemented (`cli/orders.php expire`, plus a check on every order request) |
| FR-30 | Must | Simulated payments: EVC Plus, ZAAD and eDahab with success, failure, cancellation and pending outcomes, and Pay at the store (recorded by the store at collection). Refunds are simulated and recorded by managers. | Implemented; switched off in production unless `DEMO_PAYMENTS=on` |
| FR-31 | Must | Staff shall sell in the store (point of sale). A discount of up to 5% of the current price per device needs no approval; a larger one waits for a manager. | Implemented |
| FR-32 | Must | A hand-over step shall record which paid devices the customer received; each gets its warranty from that day, a QR code and an entry in "My devices". | Implemented |
| FR-33 | Must | Returns within 7 days of hand-over (configurable): request, manager decision, receipt, inspection, then a simulated refund or an exchange for the same configuration. One open return per device; a faulty returned unit goes back on sale only by a manager. | Implemented |
| FR-34 | Should | A customer who bought in the store without an online account shall be able to link that purchase with a one-time code (30 days). | Implemented |
| FR-35 | Should | Sales reports for a date range (revenue from paid orders only; refunds, net revenue; by channel, brand, category, best sellers and day; low stock; warranty, claim and repair counts) with CSV export, marked as demonstration data. | Implemented |
| FR-36 | Should | Order, payment, hand-over and return emails in English and Somali, through the existing outbox. | Implemented; only the capture transport was used (no external email sent) |
| FR-37 | Should | A deployment package for the LXI hosting with a database install script that cannot select a protected database. | Prepared and tested locally; not deployed |

Photos: 32 of the 47 models show a freely licensed Wikimedia Commons photo
of that exact model, downloaded once, resized and credited in
[IMAGE_CREDITS.md](IMAGE_CREDITS.md); nothing is hot-linked. The other 15
show a neutral drawing. Limits that remain are listed in
[LIMITATIONS.md](LIMITATIONS.md).
