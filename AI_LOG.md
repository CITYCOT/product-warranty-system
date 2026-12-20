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
