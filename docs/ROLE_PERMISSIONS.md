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
| Replacements: finalize an approved request (transfers coverage; refused while a repair on the claim is open) | No | Yes | No | No |
| Replacements: list, view | Own (no staff identities) | All | All | All (read-only) |
| Reports (`/reports/warranties`, `/reports/summary`, `/reports/warranties/export`) | No | No | Yes | Yes |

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
- Phase 4, enforced by the API (`PUT /users/{id}/role`, `PATCH /users/{id}`):
  - Giving an unlinked account the customer role needs `customerId` in the same
    request (`422 VALIDATION_FAILED`, field `customerId`, code
    `CUSTOMER_LINK_REQUIRED`). The link and the role are saved together.
  - An account already linked to a different customer record cannot be given
    the customer role with another `customerId` (`409 CUSTOMER_LINK_CONFLICT`).
  - A linked account cannot be moved to a non-customer role while the link
    exists (`409 CUSTOMER_LINK_CONFLICT`); `customerId` with a non-customer role
    is refused (`422`, code `NOT_APPLICABLE`).
  - A customer-role account cannot be unlinked (`customerId: null`) while it
    keeps the role (`422`, code `CUSTOMER_LINK_REQUIRED`).
  - Existing data is not rewritten. A read-only check of `dammaanad_db` on
    23 December 2026 found 0 customer-role accounts without a link and 0 linked
    accounts with another role or none. The SQL for repeating the check is in
    docs/API_TESTS.md ("Customer link review").
- Phase 4, mandatory password change: while `passwordChangeRequired` is true
  (after an administrator reset), the API refuses every request except
  `GET /me`, `POST /me/password` and `DELETE /auth/session` with
  `403 PASSWORD_CHANGE_REQUIRED`. CSRF is still checked first. The web app
  sends the person to the password form; the restriction no longer depends on
  the browser.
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

## Changes in Phase 4

| Area | Before | Phase 4 |
|---|---|---|
| Temporary passwords | The web app kept the person on the profile page | The API refuses other requests with `403 PASSWORD_CHANGE_REQUIRED` until the password is changed |
| Customer role | Role and link could be set separately, leaving a customer account with no record | Role and link are checked together on the server (`CUSTOMER_LINK_REQUIRED`, `CUSTOMER_LINK_CONFLICT`, `NOT_APPLICABLE`) |
| Permissions matrix | — | Unchanged |

## Changes in Phase 5C: password recovery and notifications

The permissions matrix is unchanged. Phase 5C adds no capability; it only
tells people about events they are already allowed to see.

### Password recovery

| Capability | Customer | Staff | Manager | Administrator |
|---|---|---|---|---|
| Request a reset link (`POST /auth/password-recovery`, public) | Yes | Yes | Yes | Yes |
| Reset with the emailed link (`POST /auth/password-reset`, public) | Yes | Yes | Yes | Yes |

- **Generic answer.** The request always returns the same answer, so it never
  reveals whether an account exists.
- **Accounts that cannot reset.** Inactive and roleless accounts receive no
  link. Their reset is refused as an invalid link.
- **After a reset:** every session of the account ends and the
  temporary-password flag is cleared. The person must sign in again.
- **Old links stop working.** An administrator's assisted reset, a sign-in
  email change, or a password change from the profile invalidates every
  outstanding link.

### Who receives which notice

Each notice goes only to people whose role can already open the record. Every
notice is linked to a screen the recipient can use.

| Event | Customer (own records) | Staff | Manager | Administrator |
|---|---|---|---|---|
| Warranty registered or revoked | Yes (in app; email by preference) | — | — | — |
| Expiry reminder (30, 7, 1 days before and on the last day) | Yes (in app; email by preference) | — | — | — |
| Claim submitted | When staff submit it for them | Yes | Yes | — |
| Claim status changed (approved, rejected, in repair, resolved, closed) | Yes | — | — | — |
| Claim approved (needs a repair or a replacement) | — | Yes | — | — |
| Repair completed or cancelled | Yes | — | — | — |
| Replacement requested (needs a decision) | — | — | Yes | — |
| Replacement approved or rejected | Yes | The staff member who requested it (Phase 5D); every active staff member only if that person is no longer active staff. Marked "needs review" when no coverage was left at approval | — | — |
| Replacement completed (new warranty) | Yes | — | — | — |
| Account created, deactivated, reactivated, role changed or revoked, sign-in email changed, password reset or recovered | — | — | — | Yes (other administrators; never the person who did it) |
| Email delivery failed permanently | — | — | — | Yes |
| Security alert (own password changed, sign-in email changed, role changed) | Yes | Yes | Yes | Yes |

Rules:

- **No self-notification.** The person who caused an event is never notified
  about it.
- **Role notices follow the role.** Staff, manager and administrator notices
  carry the role they were written for, and are listed only while the account
  still has that role. After a role change, the old role's notices disappear.
- **Privacy.** Staff and manager notices name the claim reference and the
  product, never the customer's phone number or email address. Customer
  notices concern only their own records.
- **Ownership.** `GET /notifications`, `POST /notifications/{id}/read` and
  `POST /notifications/read-all` act on the signed-in account's own notices
  only. Another person's notice returns `404 NOT_FOUND`.
- **Preferences.** People choose per category, under `GET` and
  `PUT /me/notification-preferences`. Customers choose in-app and email.
  Staff, managers and administrators choose in-app only; their notices are not
  emailed.
- **Security alerts** are mandatory in the app and by email. Turning them off
  is refused with `422 MANDATORY_NOTIFICATION`. Choosing a channel a role does
  not have is refused with `422 CHANNEL_NOT_AVAILABLE`.
- **No assignment model.** Dammaanad has no assignment of claims to individual
  staff members, so staff and manager notices go to everyone in that role. No
  assignment relationship was invented for notifications. One exception since
  Phase 5D: a replacement decision goes to the staff member who requested it
  (recorded in `replacements.requested_by`); see "Changes in Phase 5D".

## Changes in Phase 5D

### CSV export

`GET /reports/warranties/export` streams every row of a warranty report as
CSV. It has the same roles as the report itself (manager and administrator):
staff and customers get `403 FORBIDDEN`, and anyone without a session gets
`401 UNAUTHENTICATED`. Each row holds the columns the on-screen report already
shows (reference, customer name, product, serial number, IMEI, dates, status;
claim reference and status for the claim-related report). It has no phone
numbers, email addresses, QR codes or internal ids.

### Replacement decision notices go to the requester

Business decision, recorded here: a replacement request already records the
staff member who made it (`replacements.requested_by`). That person is
responsible for completing the replacement, so the "replacement approved or
rejected" notice now goes to them alone, instead of to every staff member.

- If the requester is no longer an active staff member (deactivated, or given
  another role), the notice goes to every active staff member, so it is never
  lost.
- The manager who decided is never notified (no self-notification, as before).
- Claim notices ("claim submitted", "claim approved") still go to every staff
  member or manager. Claims record who submitted them, not who handles them,
  and no assignment relationship was invented.

No notice type was removed. Tests: `tests/phase5d_integration.php` ("Replacement
decisions go to the staff member who asked").

## Changes in Phase 6B: store catalog and inventory

Phase 6B adds catalog management and serialized inventory. The existing rows
of the matrix above are unchanged: the legacy product screen (`/products`) and
unit registration keep their Phase 2 rules. The new capabilities follow the
approved defaults: the administrator manages the catalog and prices; the
manager oversees inventory, discounts and returns; staff handle stock in the
store. Customers have no access to either area (`403 FORBIDDEN`), and the
public storefront (`/catalog/*`) is reserved for Phase 6C.

| Capability | Customer | Staff | Manager | Administrator |
|---|---|---|---|---|
| Catalog: list, view, categories, brands (`GET /catalog-admin/*`) | No | Yes (read-only) | Yes | Yes |
| Catalog: create and edit products, brands, specifications, descriptions | No | No | Yes | Yes |
| Catalog: variants and prices (original price, sale price) | No | No | Yes | Yes |
| Catalog: publish, unpublish, feature, archive, restore | No | No | Yes | Yes |
| Catalog: photos (upload, replace, describe, order, main photo, remove) | No | No | Yes | Yes |
| Inventory: summary, units, unit history (`GET /inventory/*`) | No | Yes | Yes | Yes (read-only) |
| Inventory: receive units, edit unit details | No | Yes | Yes | No |
| Inventory: manual status changes (in stock, unavailable, damaged, under repair) | No | Yes | Yes | No |
| Inventory: decide on a returned unit | No | No | Yes | No |
| Inventory: acquisition cost (enter) | No | No | Yes | No |
| Inventory: acquisition cost (see) | No | No | Yes | Yes |
| Inventory: move a unit to another variant of the same product (re-grade) | No | No | Yes | No |
| Inventory: see and search units registered before stock tracking (`GET /inventory/legacy-units`) | No | No | Yes | Yes (read-only) |
| Inventory: link such a unit to a variant (`POST /inventory/legacy-units/{id}/link`) | No | No | Yes | No |

Notes:

- The administrator does not receive stock or change unit status, in line with
  the Phase 2 rule that administrators oversee operations without performing
  them. The administrator sees the inventory and its costs.
- Sold, reserved, replaced and returned are never set by hand. Warranty
  registration marks an in-stock unit as sold; replacement finalization marks
  the issued unit as replaced. Orders, reservations and returns belong to the
  later sales phases.
- A unit with an active warranty cannot be put back in stock
  (`409 UNIT_UNDER_WARRANTY`).
- Linking an older unit (final corrections) is a manager decision because it
  decides whether a device counts as stock. The manager must confirm the
  check (`confirm: true`) and give a reason. A unit with any warranty, or
  issued as a replacement, is linked as sold or replaced; the manager cannot
  make it stock. Warranties, owners, claims, repairs and replacements are not
  changed. Each link is recorded in the unit's history (`legacy_linked`) and
  in `audit_logs` (`inventory.legacy_unit_linked`). The list shows warranty
  counts only, never customer names. Staff do not see the list, because its
  only purpose is the linking decision.
- Products are archived, never deleted (no `DELETE` route). Archiving keeps
  units, warranties and history.
- Every change is audited (`catalog.*` and `inventory.*` actions in
  `audit_logs`); price changes record the old and new prices.
- The 5% staff discount limit (`STAFF_DISCOUNT_LIMIT_PERCENT`) is stored as
  configuration and tested as a rule (`discountRequiresManagerApproval`). It
  takes effect with sales in a later phase; Phase 6B has no sale, checkout or
  payment workflow.

Tests: `tests/phase6b_integration.php` (role sections for every endpoint),
`tests/e2e_runner.html` group `phase6b` (screens per role) and the `roles`
group (navigation entries and refused screens for each role).

## Changes in Phase 6C–6H: online store, point of sale and returns

Phases 6C–6H add the public storefront, customer accounts, online orders with
simulated payments, the in-store point of sale (POS), purchase linking,
returns, store settings and sales reports. The rows of the earlier matrices
are unchanged. As before, every rule below is enforced on the server by
`requireRole()` in `StorefrontController`, `AccountController`,
`OrderController`, `PosController`, `ReturnController`, `StoreAdminController`
and `SalesReportController`, plus record-level checks. Customers get
`404 NOT_FOUND` for another customer's orders, payments and returns. A role
that is not allowed gets `403 FORBIDDEN`, and a request without a session gets
`401 UNAUTHENTICATED`. The 5% staff discount limit and the manager's decision
on returned units, prepared in Phase 6B, now take effect.

### Public endpoints (no sign-in)

| Endpoint | What it allows |
|---|---|
| `GET /store/settings` | Store details, active delivery zones, payment options (none when demo payments are off), return window and reservation hours |
| `GET /catalog/home`, `GET /catalog/products`, `GET /catalog/products/{slug}` | Published, non-archived products with an active variant. Answers never contain serial numbers, IMEIs, acquisition costs, supplier references or exact stock counts (availability is a band) |
| `POST /catalog/quote` | Prices, availability and totals for a guest cart; nothing is stored. Only for a line that asks for more units than are on sale does the answer give the number available (`availableQuantity`, for the cart message "Only N available"). Lines are capped at 10, so this reveals an exact count only when fewer than 10 are on sale. This is a deliberate trade-off, reviewed in RC2 |
| `POST /auth/register` | Creates a **customer** account only; a role or any other extra field is refused (`422`). Every accepted request gets the same `202` answer, so it does not reveal whether the email already has an account. At most `REGISTRATION_MAX_PER_IP` (default 5) per network address per hour (`429 REGISTRATION_THROTTLED`) |
| `POST /auth/verify-email` | Confirms the email address with the emailed single-use link (`EMAIL_VERIFICATION_TTL_HOURS`, default 24); an invalid, used or expired link gets `410 VERIFICATION_LINK_INVALID` |

### Matrix for signed-in roles

| Capability | Customer | Staff | Manager | Administrator |
|---|---|---|---|---|
| New confirmation link (`POST /me/email-verification`) | Yes (unconfirmed account; 3 per hour) | No | No | No |
| Saved cart, wishlist and addresses (`/me/cart`, `/me/wishlist`, `/me/addresses`) | Own | No | No | No |
| My devices with warranty progress (`GET /me/devices`) | Own | No | No | No |
| Checkout (`POST /orders`) | Yes (confirmed email) | No | No | No |
| Orders: list, view (`GET /orders`, `GET /orders/{id}`) | Own | All | All | All (read-only) |
| Orders: cancel (`POST /orders/{id}/cancel`) | Own **online** orders while `pending` or `confirmed` | Unpaid orders while `pending`, `confirmed`, `preparing` or `ready_for_pickup` | Same statuses, paid or unpaid | No |
| Orders: change status (`POST /orders/{id}/status`) | No | Yes | Yes | No |
| Simulated payment (`POST /orders/{id}/payments`, `POST /demo-payments/{id}/resolve`) | Own **online** orders; EVC Plus, ZAAD or eDahab only | Yes (also Pay at Store) | Yes (also Pay at Store) | No |
| Hand-over, which activates the warranties (`POST /orders/{id}/handover`) | No | Yes | Yes | No |
| Simulated order refund (`POST /orders/{id}/refunds`) | No | No | Yes (only while no device of the order was handed over) | No |
| Discount decision (`POST /orders/{id}/discount-decision`) | No | No | Yes | No |
| Purchase linking code for a handed-over order (`POST /orders/{id}/link-code`) | No | Yes | Yes | No |
| Point of sale: find units, record a sale (`GET /pos/units`, `POST /pos/sales`) | No | Yes (discount up to 5% without approval) | Yes (their discounts are approved by them) | No |
| Link an in-store purchase (`POST /me/purchase-links`) | Yes (confirmed email) | No | No | No |
| Account link reviews: list (`GET /account-link-reviews`) | No | No | Yes | Yes (read-only) |
| Account link reviews: decide (`POST /account-link-reviews/{id}/decision`) | No | No | Yes (note required) | No |
| Returns: request (`POST /returns`) | Own handed-over devices | Yes (for a customer) | Yes (for a customer) | No |
| Returns: list, view (`GET /returns`, `GET /returns/{id}`) | Own (without the inspection note or the deciding manager's name) | All | All | All (read-only) |
| Returns: approve or reject (`POST /returns/{id}/decision`) | No | No | Yes (a rejection needs a reason) | No |
| Returns: receive, inspect (`POST /returns/{id}/receive`, `POST /returns/{id}/inspect`) | No | Yes | Yes | No |
| Returns: simulated refund (`POST /returns/{id}/refund`) | No | No | Yes | No |
| Returns: exchange for another unit of the same configuration (`POST /returns/{id}/exchange`) | No | Yes | Yes | No |
| Inventory: move a unit out of stock status `returned`, or put a unit returned as damaged or faulty back in stock | No | No | Yes | No |
| Store settings (`GET`, `PUT /admin/store-settings`) | No | No | No | Yes |
| Delivery zones: list (`GET /admin/delivery-zones`) | No | No | Yes (read-only) | Yes |
| Delivery zones: create, edit (`POST /admin/delivery-zones`, `PATCH /admin/delivery-zones/{id}`) | No | No | No | Yes |
| Sales reports and CSV (`GET /reports/sales`, `GET /reports/sales/export`) | No | No | Yes | Yes |

The catalog itself (products, variants, prices, photos) keeps its Phase 6B
rules: managers and administrators edit it, staff read it.

### Rules

- **Staff discount limit.** At the point of sale the price always comes from
  the catalog (the current selling price); the store cannot type a price. A
  discount of up to `STAFF_DISCOUNT_LIMIT_PERCENT` (5%) of a unit's selling
  price needs no approval. A larger one leaves the sale with
  `discount_approval = 'pending'` and notifies the managers. Until a manager
  approves, payment and status changes are refused
  (`409 DISCOUNT_APPROVAL_PENDING`); a rejection cancels the sale and puts its
  units back in stock. A discount given by a manager is approved by that
  manager. Online checkout has no discounts.
- **Refunds and paid cancellations are manager decisions.** Only a manager
  refunds (`POST /orders/{id}/refunds`, `POST /returns/{id}/refund`) or
  cancels a paid order. Staff who try to cancel a paid order get
  `403 MANAGER_REQUIRED`. Cancelling a paid order refunds what remains of the
  payment in full (simulated).
- **Refunds after hand-over go through Returns.** Once a device of an order has
  been handed over, the order refund is refused (`409 USE_RETURNS`) and so is
  cancellation (`409 PARTIALLY_HANDED_OVER`). The device must come back as a
  return, so it is inspected and its warranty is closed. An order that is
  still open is refunded by cancelling it (`409 CANCEL_TO_REFUND` for a direct
  refund), so its devices go back on sale.
- **Administrators are read-only for orders and returns.** In line with
  Decision 1, administrators see orders, returns, purchase link reviews and
  sales reports, and manage store settings, delivery zones, the catalog and
  accounts. They do not sell, take payments, change order status, hand over,
  cancel, refund, or decide returns, discounts or link reviews
  (`403 FORBIDDEN`). The web app gives them no point of sale.
- **Customer cancellation.** Customers cancel only their own **online**
  orders, and only while the order is `pending` or `confirmed`; after that
  they get `409 INVALID_STATE` and must contact the store. A paid online order
  cancelled this way is refunded in full (simulated).
- **In-store sales stay in the store.** Customers cannot cancel an in-store
  (POS) sale, pay for it or settle its payment (`403 FORBIDDEN`). Pay at Store
  is recorded by staff or a manager at the counter; customers pay online with
  EVC Plus, ZAAD or eDahab only, and not for an online order where they chose
  Pay at Store (`409 PAY_AT_STORE`).
- **Open unpaid orders.** A customer may hold at most
  `MAX_OPEN_UNPAID_ORDERS` (default 3) unpaid online orders
  (`409 TOO_MANY_OPEN_ORDERS`). An unpaid order holds its units for
  `ORDER_RESERVATION_HOURS` (default 24) and is then cancelled automatically.
- **Devices held online (RC2).** A customer's online orders that are not
  handed over yet, paid or not, may hold at most `MAX_OPEN_ONLINE_UNITS`
  (default 10) devices together (`409 TOO_MANY_UNITS_HELD`). Paid orders count
  too, because a simulated payment costs nothing and a paid order keeps its
  units until hand-over. Larger purchases are made at the store (POS).
- **Email changes (RC2).** When an administrator changes a user's sign-in
  email, the address counts as unconfirmed again, and open confirmation links
  stop working.
- **Order statuses.** Staff and managers move orders only along the allowed
  steps. An online order becomes `confirmed` through its payment, except
  Pay at Store (`409 PAYMENT_REQUIRED`). `ready_for_pickup` → `completed` and
  `out_for_delivery` → `delivered` happen only through hand-over, which needs
  a paid order and activates the warranties; `returned` and `refunded` are set
  only by the returns workflow.
- **Confirmed email.** Checkout and purchase linking need a confirmed email
  address (`403 EMAIL_NOT_VERIFIED`). Accounts that existed before migration
  011 start unconfirmed and can ask for a new link.
- **Returns.** A handed-over device can be returned within
  `RETURN_WINDOW_DAYS` (default 7) calendar days after hand-over
  (`409 RETURN_WINDOW_CLOSED`), with one open return per device
  (`409 RETURN_ALREADY_OPEN`). Customers can return devices from their own
  orders of either channel. Receiving the device revokes its warranty, and is
  refused while a warranty claim on it is open (`409 OPEN_CLAIM`).
- **Returned units are a manager decision.** A returned unit stays in stock
  status `returned` (or becomes `damaged` when the inspection finds it damaged
  or faulty) and is never put back on sale automatically. Only a manager can
  change a `returned` unit's status, and only a manager can put a unit that
  came back damaged or faulty back in stock, by any route
  (`403 MANAGER_REQUIRED`).
- **Purchase linking.** Staff or a manager issue a code after hand-over, for a
  customer record without an online account (at most 5 codes per order per
  day; each code is valid `PURCHASE_LINK_TTL_DAYS`, default 30). The customer
  enters it with a confirmed email. The purchase is linked at once only when
  the in-store record's email equals the account's confirmed email, the record
  is not linked to another account, and the account has no purchases of its
  own. Otherwise a manager review is opened (`202`). Five failed codes per
  account, or 20 per network address, within an hour give `429 RATE_LIMITED`.
- **What customers see.** A unit's serial number and IMEI are shown to the
  customer only after hand-over. Notes typed by the store in the order history
  are hidden from the customer.
- **Demo payments off.** With `DEMO_PAYMENTS=off` (the production default),
  checkout, payments and refunds answer `503 PAYMENTS_UNAVAILABLE`.

### Store screens in the web app

The web navigation (`web/assets/js/app.js`) shows these store entries. It
only hides screens a role cannot use; the API rules above are the security
boundary.

| Role | Store screens |
|---|---|
| Visitor (not signed in) | Shop pages (`storePages`): home, shop, product, compare, wishlist, cart, checkout, order, register, verify-email. The guest cart and wishlist stay in the browser and are merged into the account once after sign-in. Placing and viewing an order call customer-only endpoints, so they need a signed-in customer |
| Customer | My orders, My devices, My addresses, Link a store purchase. A return opens from its order (My orders): `returns` is in `hiddenModules` for customers, so it has no menu entry |
| Staff | Point of sale, Orders, Returns (besides Catalog and Inventory from Phase 6B) |
| Manager | Point of sale, Orders, Returns, Sales reports, Purchase links (link reviews) |
| Administrator | Orders, Returns, Sales reports, Shop settings (store settings and delivery zones), Purchase links; no point of sale |
| Every signed-in role | Notifications (`sharedModules`), opened from the header bell |

Tests: `tests/phase6c_commerce.php` (part of `tests/api_integration.php`),
including the section "Phase 6C-6H - authentication and role boundaries on
every new endpoint".
