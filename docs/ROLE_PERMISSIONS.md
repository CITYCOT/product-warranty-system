# Role permissions (final, Lab 06 Phase 2)

This document records the permission policy the API enforces from Lab 06
Phase 2. It replaces the Phase 1 interim matrix and resolves the six open
questions listed there (see [Decisions](#decisions)).

Every rule is enforced on the server: `requireRole()` in each controller,
plus record-level ownership checks for customers. The web navigation only
hides screens a role cannot use. It is not a security boundary.

## Matrix

"Own" means records linked to the customer record of the signed-in account
(`customers.user_id`). Customers get `404 NOT_FOUND`, not `403`, for other
customers' records, so the response does not reveal that the record exists.

| Capability | Customer | Staff | Manager | Administrator |
|---|---|---|---|---|
| Sign in, sign out, current session (`/auth/session`, `GET /me`) | Yes | Yes | Yes | Yes |
| Own profile (`PATCH /me`) | Yes (name, phone, contact email, sign-in email*) | Yes (name, sign-in email*) | Yes (name, sign-in email*) | Yes (name, sign-in email*) |
| Own password (`POST /me/password`) | Yes* | Yes* | Yes* | Yes* |
| Dashboard (`GET /dashboard`) | Personal summary | Operational workload | Management summary | Full system summary |
| User directory, create accounts, activate/deactivate (`/users`) | No | No | No | Yes |
| Roles: list, assign, change, revoke | No | No | No | Yes |
| Assisted password reset (`POST /users/{id}/password-reset`) | No | No | No | Yes (not own account) |
| Customers: list, view | Own record (view) | Yes | Yes | Yes (read-only) |
| Customers: register, update | Own record (update through `PATCH /me`) | Yes | Yes | No |
| Product catalog: list, view | Yes | Yes | Yes | Yes |
| Product catalog: create, update | No | Yes | Yes | No |
| Product items: register | No | Yes | Yes | No |
| Product items: list, view, serial/IMEI lookup | No | Yes | Yes | Yes (read-only) |
| Warranties: register | No | Yes | Yes | No |
| Warranties: search, view, digital card | Own | All | All | All |
| Warranties: revoke | No | No | Yes | Yes |
| QR code reissue (`POST /warranties/{id}/qr-token`) | Own | Yes | Yes | No |
| Public QR verification | Yes (no sign-in needed) | Yes | Yes | Yes |
| Claims: submit | Own active warranty | Yes (for a customer) | No | No |
| Claims: list, view (with repairs and replacements) | Own | All | All | All (read-only) |
| Claims: approve / reject | No | Yes | Yes | No |
| Claims: resolve / close (`POST /claims/{id}/status`) | No | Yes | Yes | No |
| Repairs: open, update | No | Yes | Yes | No |
| Repairs: list, view | Own (no internal notes) | All | All | All (read-only) |
| Replacements: request | No | Yes | No | No |
| Replacements: approve / reject | No | No | Yes | No |
| Replacements: finalize an approved request (transfers coverage) | No | Yes | No | No |
| Replacements: list, view | Own (no staff identities) | All | All | All (read-only) |
| Reports (`/reports/warranties`, `/reports/summary`) | No | No | Yes | Yes |

\* Changing the sign-in email or the password requires the current password
(`currentPassword`). After five wrong current passwords in 15 minutes the
account gets `429 LOGIN_THROTTLED` until the window passes.

Accounts without a role cannot sign in at all (`403 ACCOUNT_ROLE_REQUIRED`).

## Decisions

1. **Administrators are read-only for operations.** Administrators manage
   accounts and roles, see every customer, product, warranty, claim, repair
   and replacement, open reports, verify QR codes and revoke warranties. They
   do not register records, decide claims, or approve or finalize
   replacements. This keeps a separation of duties between account
   administration and day-to-day operations.
2. **Reports and dashboards.** Managers and administrators open the
   management reports. Every role has a dashboard; `GET /dashboard` returns
   only the figures that role may see (see API_DESIGN.md).
3. **Staff have no management reports.** Staff get an operational dashboard
   (workload, pending tasks, their own registrations) but not
   `/reports/*`.
4. **Managers approve and staff carry out.** Managers keep registration,
   claim decisions and repair management. Replacement *requests* and
   *finalization* belong to staff, and the replacement *decision* belongs to
   the manager. No single role can request, approve and complete a
   replacement alone. Managers do not submit claims; claims come from the
   customer or from staff on the customer's behalf.
5. **Self-service profile.** `PATCH /me` and `POST /me/password` are available
   to every role. Role, ownership and account status can never be changed
   through the profile. For customers the profile name is copied to the
   linked customer record, and the contact phone and contact email update that
   record. The *sign-in email* (`users.email`) is the address used to sign in.
   The *contact email* (`customers.email`) is where the business contacts the
   customer. They may differ.
6. **Accounts without a role cannot sign in.** After the correct password,
   the API answers `403 ACCOUNT_ROLE_REQUIRED` and creates no session. The
   dedicated role-test account (`api.role-test.local@example.test`) is kept;
   Postman now expects this 403 (see API_TESTS.md).

## Account and session rules

- The last active administrator cannot be demoted, lose the role, or be
  deactivated (`409 LAST_ADMINISTRATOR`). Administrators cannot deactivate
  themselves (`409 CANNOT_DEACTIVATE_SELF`) or use assisted reset on their own
  account (`409 SELF_RESET_NOT_ALLOWED`).
- A session is bound to a fingerprint of the account's password hash, role and
  active flag. A password change or reset, a role change or revocation, or a
  deactivation ends the other sessions on their next request
  (`401 SESSION_REVOKED`). A password change keeps the session that made it.
- Sign-in is throttled: 5 failures for one account (since its last successful
  sign-in) or 20 failures from one network address within 15 minutes give
  `429 LOGIN_THROTTLED`, with a `Retry-After` header. Failed attempts are
  recorded in `audit_logs` without the password.
- Assisted recovery: an administrator issues a one-time temporary password,
  which the API shows once. After migration 002 the account is flagged
  `passwordChangeRequired`. No email or SMS is sent; the administrator hands
  the password over in person.
- Customer accounts must be linked to one customer record. A record already
  linked to another account is refused (`409 CUSTOMER_ALREADY_LINKED`).
- Password hashes are never returned by any endpoint.

## Business rules enforced with these permissions

- One non-revoked, non-transferred warranty per product item for any
  overlapping coverage period (`409 WARRANTY_OVERLAP`).
- Claims only on active warranties (`409 WARRANTY_NOT_ACTIVE`), at most one open
  claim per warranty (`409 OPEN_CLAIM_EXISTS`).
- Claim life cycle: submitted → approved | rejected; approved → in repair
  (when a repair opens) | resolved; in repair → resolved; rejected | resolved
  → closed. Other moves return `409 INVALID_STATE`. A claim cannot be resolved
  while a repair is open or a replacement is pending or approved
  (`409 CLAIM_HAS_OPEN_WORK`).
- Repairs and replacements need an approved or in-repair claim
  (`409 CLAIM_NOT_ELIGIBLE`); one open repair and one active replacement per
  claim.
- A replacement unit must be the same model, a different unit, never
  registered under a warranty and never issued before
  (`409 REPLACEMENT_ITEM_UNAVAILABLE`). The API checks this, and after
  migration 001 a unique index enforces it in the database too.
- Finalization transfers the remaining coverage (see DATABASE_DESIGN.md,
  "Warranty transfer").
- QR codes: reissue replaces the stored hash, so the previous code stops
  working at once. Revoked and transferred warranties cannot be reissued. At
  most 3 reissues per warranty per day and 10 per person per hour
  (`429 RATE_LIMITED`). Public verification is limited to 30 unrecognised codes
  per network address per 15 minutes.

## Changes from Phase 1

| Area | Phase 1 | Phase 2 |
|---|---|---|
| Administrator | Roles, warranty search/view/revoke, catalog | Adds: user directory and accounts, read-only customers, items, claims, repairs, replacements, reports, full dashboard |
| Manager | All staff permissions, replacement decision, dashboard | Loses: claim submission, replacement request and finalization |
| Staff | Reports | Loses: reports. Gains: operational dashboard |
| Customer | Own warranties and claims | Adds: profile, password change, own repairs and replacements, personal dashboard, QR reissue |
| Roleless account | Could sign in and was denied every endpoint | Sign-in refused |
