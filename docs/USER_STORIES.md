# User Stories and Acceptance Criteria

The IDs and titles below match the 15 issue titles supplied for this
hypothetical academic project. Each story maps to the same-numbered
functional requirement in [Requirements](REQUIREMENTS.md). Every story has
exactly three Given/When/Then acceptance criteria.

## US-01 — User Authentication (FR-01)

**As a** system user, **I want** to sign in and out securely, **so that** only
authenticated users can access protected functions.

**Acceptance Criteria**

1. **Given** a user submits valid credentials, **when** they sign in,
   **then** the system grants an authenticated session for that user.
2. **Given** a user submits invalid credentials, **when** sign-in is
   attempted, **then** access is denied without revealing which credential
   was incorrect.
3. **Given** an authenticated user signs out, **when** the session ends,
   **then** subsequent protected requests require authentication again.

## US-02 — User Role Management (FR-02)

**As an** administrator, **I want** to assign and revoke user roles,
**so that** users receive only their authorized capabilities.

**Acceptance Criteria**

1. **Given** an authorized administrator selects a user and valid role,
   **when** the assignment is saved, **then** the role is applied to that
   user's protected operations.
2. **Given** a user lacks role-management permission, **when** they attempt
   to change a role, **then** the system denies the operation.
3. **Given** a user's role is revoked or changed, **when** authorization is
   next evaluated, **then** the prior role's permissions are no longer
   granted.

## US-03 — Customer Registration (FR-03)

**As a** store staff member, **I want** to register a customer, **so that**
warranty records can be associated with the correct person.

**Acceptance Criteria**

1. **Given** staff have permission and supply valid required fields,
   **when** they save a customer, **then** the system creates a retrievable
   customer record.
2. **Given** required information is missing or invalid, **when** staff
   submit the form, **then** field-level errors are shown and no invalid
   customer is saved.
3. **Given** a customer record exists, **when** authorized staff retrieve it,
   **then** the system displays only profile information permitted to that
   role.

## US-04 — Product Registration (FR-04)

**As a** store staff member, **I want** to register a product, **so that**
warranties can refer to an identifiable product.

**Acceptance Criteria**

1. **Given** staff provide the required approved product fields, **when**
   they save the product, **then** it is stored and available for warranty
   registration.
2. **Given** a required product field is missing or invalid, **when** staff
   submit the record, **then** validation is shown and the invalid record is
   not saved.
3. **Given** a user lacks product-registration permission, **when** they
   attempt to create or change a product, **then** the operation is denied.

## US-05 — Serial Number and IMEI Verification (FR-05)

**As a** store staff member, **I want** to verify a product's applicable
serial number and/or IMEI, **so that** warranty records are linked to the
correct device.

**Acceptance Criteria**

1. **Given** an identifier is required for the product type, **when** staff
   submit a valid IMEI or serial number, **then** it is validated and linked
   to the product.
2. **Given** an identifier is invalid or duplicates another identifier
   within the approved uniqueness scope, **when** it is submitted, **then**
   the system rejects it and reports the validation/conflict.
3. **Given** the identifier rules for a product type are unresolved, **when**
   the rule is needed, **then** the uncertainty is raised rather than
   silently guessed.

## US-06 — Warranty Registration (FR-06)

**As a** store staff member, **I want** to register a warranty against a
customer and product, **so that** coverage can be verified digitally.

**Acceptance Criteria**

1. **Given** valid customer, product, and identifier records exist, **when**
   staff save approved coverage and purchase details, **then** a linked
   warranty record is created.
2. **Given** the required registration data is missing or invalid, **when**
   staff submit it, **then** the system reports errors and creates no
   incomplete warranty.
3. **Given** a receipt is unavailable, **when** staff need to register a
   warranty, **then** the system follows the approved initial-registration
   evidence rule and does not invent an alternative policy.

## US-07 — Automatic Warranty Expiration (FR-07)

**As a** store staff member, **I want** the system to calculate warranty
expiry automatically, **so that** staff do not calculate it manually.

**Acceptance Criteria**

1. **Given** an approved coverage start date and duration rule, **when** the
   warranty is registered or evaluated, **then** the system calculates and
   displays its expiry date.
2. **Given** the current date crosses the approved expiry boundary, **when**
   warranty status is evaluated, **then** its status changes consistently to
   expired.
3. **Given** the duration or date-boundary rule is not approved, **when**
   implementation depends on that rule, **then** the issue is escalated
   rather than guessed.

## US-08 — Warranty Status Verification (FR-08)

**As a** store staff member, **I want** to search and verify warranty status
by customer, product, IMEI, or serial number, **so that** I can answer
coverage questions even when the receipt is lost.

**Acceptance Criteria**

1. **Given** a registered warranty matches the search, **when** an
   authorized user searches by an applicable identifier or approved
   customer/product field, **then** the system returns its status and
   permitted details without requiring the receipt for that lookup.
2. **Given** no matching registered warranty exists, **when** the user
   searches, **then** the system reports no match and does not imply
   coverage.
3. **Given** matching records fall outside the user's role scope, **when**
   results are returned, **then** those records are not disclosed.

## US-09 — QR Code Verification (FR-09)

**As a** customer or warranty verifier, **I want** to scan a warranty QR
code, **so that** I can confirm the registered warranty status.

**Acceptance Criteria**

1. **Given** a valid QR code refers to a warranty, **when** it is scanned,
   **then** the system returns the approved verification result.
2. **Given** a QR code is invalid, unknown, or revoked, **when** it is
   scanned, **then** the system does not report the warranty as valid.
3. **Given** the verifier is unauthenticated, **when** a result is returned,
   **then** customer personal data is not disclosed.

## US-10 — Warranty Claim Submission (FR-10)

**As an** authenticated customer, **I want** to submit a claim for my
registered product, **so that** the store can review a warranty issue.

**Acceptance Criteria**

1. **Given** the product is registered to the authenticated customer,
   **when** they submit the approved claim details, **then** a claim linked
   to that product and warranty is recorded.
2. **Given** the product belongs to another customer or is not registered,
   **when** a claim is submitted, **then** the system rejects it without
   creating a claim.
3. **Given** required claim fields are missing or invalid, **when** the
   customer submits the claim, **then** the system identifies the errors and
   does not save an incomplete claim.

## US-11 — Claim Approval and Rejection (FR-11)

**As a** claims staff member, **I want** to approve or reject a submitted
claim, **so that** the customer receives a traceable decision.

**Acceptance Criteria**

1. **Given** a claim is reviewable and the user is authorized, **when** they
   approve it with any required decision details, **then** the decision and
   status are saved in claim history.
2. **Given** a claim is reviewable and the user is authorized, **when** they
   reject it and record the required reason, **then** the rejection is saved
   and visible to permitted users.
3. **Given** the user lacks permission or the claim is not in a decision
   state, **when** they attempt approval/rejection, **then** the operation is
   denied and the prior status is retained.

## US-12 — Repair Management (FR-12)

**As a** repair staff member, **I want** to record repair progress against a
claim, **so that** work and outcome are traceable.

**Acceptance Criteria**

1. **Given** a valid claim exists and the user is authorized, **when** they
   create a repair record, **then** it is linked to the claim.
2. **Given** a repair update uses approved status/date fields, **when** staff
   save it, **then** the repair record reflects the update.
3. **Given** the claim is missing or the user lacks permission, **when** a
   repair is submitted, **then** no invalid repair record is created.

## US-13 — Product Replacement Management (FR-13)

**As a** store manager, **I want** to approve or reject replacement requests
and allow staff to record approved replacements, **so that** replacements
receive required management control.

**Acceptance Criteria**

1. **Given** a valid claim has a pending replacement request, **when** an
   authorized manager approves or rejects it, **then** the decision and any
   required reason are recorded.
2. **Given** a replacement request has not been approved, **when** staff
   attempt to finalize the replacement, **then** the system blocks
   finalization.
3. **Given** the request is approved, **when** authorized staff record the
   replacement outcome and available IMEI/serial number, **then** it is
   linked to the original claim/product and can be verified.

## US-14 — Warranty Reports (FR-14)

**As a** store manager, **I want** reports for active, expired, and
claim-related warranties, **so that** I can monitor warranty operations.

**Acceptance Criteria**

1. **Given** the approved expiry rule and reporting permission, **when** an
   active-warranty report is run, **then** only active warranties in scope
   are included.
2. **Given** the approved expiry rule and reporting permission, **when** an
   expired-warranty report is run, **then** only expired warranties in scope
   are included.
3. **Given** warranties are linked to claims, **when** the claim-related
   report is run, **then** permitted warranty/claim relationships are shown.

## US-15 — Dashboard and Statistics (FR-15)

**As a** store manager, **I want** a dashboard of warranty and claim
statistics, **so that** I can review current operational activity.

**Acceptance Criteria**

1. **Given** the manager is authorized, **when** they open the dashboard,
   **then** it shows the approved summary measures for warranty and claim
   records.
2. **Given** a dashboard measure is selected, **when** it is compared with
   its source report, **then** the value follows the same status, date, and
   access-scope rules.
3. **Given** a user lacks permission for underlying records, **when** the
   dashboard is displayed, **then** the user sees no statistics derived from
   records outside their scope.
