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

- **Administrator:** dashboard, customer and product records, warranty
  registration/search/cards/revocation, QR verification, claims and decisions,
  repair updates, reports, role assignment/revocation, profile, and settings.
- **Manager:** administrator operational screens except user/role
  administration; also replacement decisions and finalization.
- **Staff:** customer and product records, warranty registration/search,
  claims and decisions, repairs, replacement requests/finalization, and reports.
- **Customer:** API-scoped warranty cards, claim submission and tracking,
  profile, and public QR verification.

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
| Operational dashboards | `GET /dashboard`, plus paginated `GET /customers`, `/products`, `/warranties`, and `/claims` where supported |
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

## API limitations shown in the UI

- There is no product-item list or lookup endpoint. Item registration returns
  an item ID, which must be retained for later warranty registration or
  replacement finalization. A selected product in the warranty form is
  informational; only the item ID is submitted and the API determines its
  actual product.
- Repairs cannot be listed or fetched independently. They can be created from
  a claim and updated by a known repair ID; the screen displays the API
  response from those actions.
- Replacements cannot be listed or fetched independently. The manager decision
  and staff/manager finalization screens require a known replacement ID.
- There is no user directory. An administrator must supply a user ID for role
  assignment or revocation; the backend validates it. Role revocation remains
  subject to the backend's last-administrator protection.
- The QR token is returned only during warranty registration. It is shown for
  copying in that response and is never persisted. Public verification reveals
  only recognition, warranty status, and expiry; it does not reveal customer
  identity or product identifiers. Camera scanning uses the native
  `BarcodeDetector` API when the browser supports it; otherwise token entry is
  available. This frontend does not fabricate a QR image or rely on a remote
  QR service.
- The API does not provide profile editing, password change/reset, Google
  sign-in, or notifications. Settings and profile pages are read-only and
  clearly identify these unsupported operations.
- Report CSV export contains the **currently loaded page only**. It does not
  imply that all filtered records were exported.

## Verification performed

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

Screens that depend on absent backend capabilities remain read-only or
unavailable rather than simulated: product-item browsing/lookup, repair and
replacement queues/details, user directory, profile editing, notifications,
password reset/change, Google sign-in, and QR image generation. Add these only
after corresponding API contracts are implemented and tested.
