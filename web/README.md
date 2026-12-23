# Dammaanad web frontend

Native PHP 8.2, HTML, CSS, and vanilla JavaScript frontend for the local
XAMPP application. It has no framework, build step, package manager, or direct
database connection.

## Run locally

1. Start Apache and MariaDB from XAMPP.
2. Open `http://localhost/lab3/web/`.
3. Sign in with an existing account. The frontend does not create accounts,
   seed records, or assume demo credentials.
4. Public QR verification is available without signing in at
   `http://localhost/lab3/web/?page=verify`.

The configured API URL is generated from the web entry point and targets
`http://localhost/lab3/api/v1` for the supplied XAMPP URL. Fetch requests
include the server-managed session cookie. The CSRF token is held in JavaScript
memory and sent for protected writes; passwords, session identifiers, and CSRF
tokens are not stored in browser storage. Only the language and theme
preferences are stored in `localStorage`.

## Screens and access

Navigation follows the Phase 2 policy in
[../docs/ROLE_PERMISSIONS.md](../docs/ROLE_PERMISSIONS.md). The API enforces
it; hiding a screen is only a convenience.

- **Administrator:** dashboard, customer and product records (read-only: no
  create or edit forms), warranty search/cards/revocation, claims (read-only:
  no submission or decision forms), reports, QR verification, role
  assignment/revocation, profile and settings.
- **Manager:** dashboard, customers, products, warranty registration and
  search, QR verification, claims and decisions, repairs, replacement
  decisions (no request or finalize forms), reports, profile and settings.
- **Staff:** dashboard, customers, products, warranty registration and
  search, QR verification, claims (submission and decisions), repairs,
  replacement requests and finalization, profile and settings. No reports.
- **Customer:** API-scoped warranty cards, claim submission and tracking,
  profile, settings and public QR verification.

The four dashboards use API results rather than placeholder business
statistics. Shared UI includes responsive navigation, English/Somali labels,
light/dark themes, loading and error states, pagination, accessible forms,
status history, print styling, and reduced-motion support. Product catalog
entries use a local fallback illustration; the app does not load the
gitignored Stitch references at runtime.

## Connected API capabilities

| Workflow | API requests |
|---|---|
| Current session, login, logout | `GET /me`, `POST /auth/session`, `DELETE /auth/session` |
| Dashboards | `GET /dashboard` (manager metrics), plus paginated `GET /customers`, `/products`, `/warranties`, `/claims` and `/roles` for the staff and administrator dashboards |
| Customers | `GET/POST /customers`, `GET/PATCH /customers/{id}`, `GET /warranties?customerId={id}` |
| Products and individual items | `GET/POST /products`, `GET/PATCH /products/{id}`, `POST /products/{id}/items` |
| Warranties | `GET/POST /warranties`, `GET /warranties/{id}`, `POST /warranties/{id}/revoke` |
| Public QR verification | `POST /verification/qr` |
| Claims | `GET /claims`, `GET /claims/{id}`, `POST /warranties/{id}/claims`, `POST /claims/{id}/decision` |
| Repairs | `POST /claims/{id}/repairs`, `PATCH /repairs/{id}` |
| Replacements | `POST /claims/{id}/replacements`, `POST /replacements/{id}/decision`, `POST /replacements/{id}/finalize` |
| Reports | `GET /reports/warranties` |
| Administrator roles | `GET /roles`, `PUT /users/{id}/role`, `DELETE /users/{id}/role` |

Authorization and customer ownership remain enforced by the API; navigation
visibility is not treated as a security boundary.

## Backend capabilities not yet used by the UI (Phase 3)

Lab 06 Phase 2 added the API endpoints below. The frontend only received
compatibility and navigation changes in Phase 2, so these screens still use
the earlier workflows:

- Product items: `GET /product-items` (serial/IMEI lookup, availability and
  eligibility filters), `GET /product-items/{id}`, `GET /products/{id}/items`.
  The warranty and finalization forms still ask for a known item ID; Phase 3
  should use these endpoints for item selectors.
- Repairs and replacements: `GET /repairs`, `GET /repairs/{id}`,
  `GET /replacements`, `GET /replacements/{id}`, and repairs/replacements in
  claim details. The repair and replacement screens still work from a known
  ID; Phase 3 should add queues and detail pages, including read-only views
  for administrators and customers.
- Claim resolution: `POST /claims/{id}/status` (resolved, closed) has no
  button yet.
- Warranty transfer: finalization now returns `transfer` with the new
  warranty's one-time QR token and printable `verificationUrl`; the result
  panel does not show these yet. Transferred warranties already show a
  "Transferred" status badge, and their revoke and claim buttons are hidden.
- QR reissue: `POST /warranties/{id}/qr-token` has no button yet.
- Accounts: `GET/POST /users`, `GET/PATCH /users/{id}`,
  `POST /users/{id}/password-reset`. Role assignment still asks for a user ID.
- Profile: `PATCH /me` and `POST /me/password`. Settings and profile pages
  are still read-only. The session object now carries `customerId` and
  `passwordChangeRequired`; Phase 3 must require a password change when the
  flag is set.
- Dashboards: `GET /dashboard` now answers every role with role-specific
  figures and chart series (`charts.monthlyRegistrations`,
  `charts.warrantyStatus`, `charts.claimStatus`), and `GET /reports/summary`
  exists. The dashboards still show the Lab 05/Phase 1 metrics.
- Error messages for the new error codes (`ACCOUNT_ROLE_REQUIRED`,
  `LOGIN_THROTTLED`, `RATE_LIMITED`, `SESSION_REVOKED`, `MIGRATION_REQUIRED`,
  `WARRANTY_TRANSFERRED`, `CLAIM_HAS_OPEN_WORK`, `REAUTHENTICATION_FAILED`,
  `EMAIL_IN_USE`, `CUSTOMER_ALREADY_LINKED`, `CANNOT_DEACTIVATE_SELF`,
  `SELF_RESET_NOT_ALLOWED`) and the password policy codes are already
  translated in English and Somali.

Other notes:

- The QR token is shown once (at registration, transfer or reissue) and is
  never persisted by the frontend. Public verification shows only
  recognition, status and expiry. Camera scanning uses the native
  `BarcodeDetector` API when available; otherwise the token can be typed. No
  QR image is generated and no remote QR service is used.
- Google sign-in, notifications, and email or SMS delivery are not provided.
- Report CSV export contains the **currently loaded page only**.

## Verification performed

- Lab 06 Phase 2: `tests/frontend.html` in headless Microsoft Edge, 81 passed
  and 0 failed (adds the `transferred` badge, Phase 2 error translations,
  password policy messages and Somali strings). The API suites
  `tests/api_integration.php` (193 passed) and `tests/postman_replay.php`
  (109 requests, 113 tests: 112 passed, 1 skipped, 0 failed, 0 script errors)
  cover the backend behind these screens. An earlier version of this line
  said "210 assertions passed"; that number counted script wrappers as tests
  and has been corrected. See [../docs/API_TESTS.md](../docs/API_TESTS.md).

Earlier (Phase 1):


- PHP 8.2 syntax check (`C:\xampp\php\php.exe -l`) passed for all seven PHP
  files under `web/`.
- The browser loaded the public verification route and all imported frontend
  JavaScript modules without a module syntax/runtime initialization failure.
- Browser check confirmed invalid QR input is rejected client-side, the public
  screen switches language without losing the entered value, the theme
  switches, the narrow viewport had no horizontal overflow, and no external
  runtime resources or JavaScript page errors were observed.
- A protected reports URL redirected to the sign-in page when no authenticated
  session was available; the API returned the expected HTTP 401 during session
  restoration.
- HTTP checks returned 200 for the public verification route, application
  stylesheet, new JavaScript modules, and local product fallback SVG.
- Node.js was not installed, so `node --check` was unavailable. No login with
  test credentials or data-changing API requests were performed; role-specific
  authenticated workflows require manual verification with authorized local
  accounts.

## Manual verification

1. Start the XAMPP services and sign in with an authorized local account.
2. Confirm the role's dashboard metrics and navigation load. Try a module
   outside that role's permissions and confirm it returns to an authorized
   area; backend requests must still enforce access independently.
3. Use existing customer/product records to test list search, pagination,
   details, and updates. Only test create/update/revoke/decision actions in an
   isolated local QA database with records you are authorized to change.
4. For warranty registration, use a known product-item ID. Confirm the
   response's expiry and status, copy the one-time token, open its warranty
   card, and test printing. A token can be verified at the public route; no
   customer details should be displayed there.
5. Test claim submission and status history using a warranty scoped to the
   signed-in customer (or an authorized staff account). Test claim decisions,
   repair updates, and replacement workflows only with valid IDs and allowed
   role/state combinations.
6. As an administrator, load roles and test assignment using a known user ID.
   Do not revoke the last administrator role.
7. Test date-filtered reports, pagination, current-page CSV export, language
   switching, dark mode, keyboard navigation, and mobile layouts.

## Follow-up capabilities

Phase 3 work for the web client is listed under "Backend capabilities not yet
used by the UI". Google sign-in, notifications and QR image generation remain
out of scope until their contracts exist.
