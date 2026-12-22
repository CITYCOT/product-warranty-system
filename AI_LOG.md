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
