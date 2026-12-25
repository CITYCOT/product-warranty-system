# Dammaanad Electronics: administrator and manager guide

This guide is for the people who run the system: **administrators** (accounts,
shop settings, configuration) and **managers** (approvals, refunds, returns,
catalog, reports). Everyday screens for customers and staff are described in
[USER_MANUAL.md](USER_MANUAL.md). Installing a local copy is described in
[INSTALL.md](INSTALL.md); installing the hosted demonstration is described in
[deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md).

> **Academic demonstration.** Payments are simulated, and prices, stock,
> delivery fees and sales figures are demonstration data. Never enter real
> card details, PINs or one-time codes, and never ask a customer for them.

## Roles at a glance

The server checks the role on every request; the screens only hide what a
role cannot do. The full policy is in [ROLE_PERMISSIONS.md](ROLE_PERMISSIONS.md).

| Role | Main work | Not allowed |
| --- | --- | --- |
| Administrator | Users and roles, Shop settings and delivery zones, store catalog, sales and warranty reports, read access to orders, returns, claims and inventory, system status | Operational changes: sales, payments, hand-overs, refunds, returns, claim decisions, inventory changes |
| Manager | The staff work (except requesting and completing warranty replacements, which only staff do), plus discount approvals, refunds, return decisions, replacement decisions, purchase-link reviews, catalog editing, acquisition costs, returned units, sales reports | Users and roles, Shop settings |
| Staff | Point of sale, orders, payments (simulated), hand-overs, receiving and inspecting returns, exchanges, claims and repairs, receiving inventory | Approvals, refunds, catalog editing, reports |
| Customer | The shop and their own account area (registered through the shop) | Any other customer's records |

Administrators are deliberately read-only for operations (separation of
duties). For example, an administrator can open an order or a return but has
no buttons to change it.

---

## 1. First administrator

A new database has no accounts. Create the first administrator from the
command line on the server, in the project folder:

```text
php cli/create_admin.php --email=admin@example.test --name="Store Administrator"
```

On XAMPP, use `C:\xampp\php\php.exe` instead of `php`.

- The tool works only while the database has **no active administrator**;
  afterwards it refuses. Further accounts are created in **Users & roles**.
- It generates a 16-character temporary password, prints it **once** and
  stores only its hash. The administrator must choose a new password at the
  first sign-in.
- The roles must already exist in the database. If they do not, the tool asks
  you to import the installation SQL first (see [INSTALL.md](INSTALL.md)).
- It uses the same database settings as the API (`DB_NAME` and the other
  `DB_*` values, see section 12). It refuses the protected databases
  `dammaanad_db` and `dammaanad_test` unless `--confirm-database` repeats the
  exact name. `--json` gives machine-readable output.

## 2. Users and roles

Menu: **Users & roles** (Isticmaalayaasha iyo doorarka). Administrators only.

| Task | How |
| --- | --- |
| Find an account | **Search** by name or email, filter by **Role** and **Status**, then **Manage** |
| Create a staff, manager or administrator account | **Create an account** (Abuur akoon): **Full name**, **Sign-in email**, **Role**, then **Create account** |
| Create a customer account | Same form; choose the **Customer record to link**. Records already linked to an account cannot be chosen |
| Change details | **Account details**: **Save details**. Changing the sign-in email notifies the account holder and cancels any open password-reset link |
| Change or remove a role | **Role and access**: **Save role** or **Remove role** |
| Block or unblock sign-in | **Sign-in and security**: **Deactivate account** / **Activate account** |
| Forgotten password (staff) | **Reset password**: a new temporary password is shown once; **Copy password** and hand it over privately |
| Customer record link | **Customer record link**: **Change linked record** or **Remove link** (the customer record itself is kept) |

Rules the server enforces:

- New accounts and reset passwords get a temporary password that is shown
  only once and must be changed at the next sign-in.
- You cannot deactivate your own account or reset your own password (use
  **My profile**). The system always keeps at least one active administrator.
- A customer account must stay linked to exactly one customer record; a
  staff role cannot be given while the account is linked to a customer
  record.
- Customers normally create their own accounts in the shop. Public
  registration only ever creates customer accounts.

## 3. Shop settings and delivery zones

Menu: **Shop settings** (Dejinta dukaanka). Only administrators can change
these settings. The page says whether simulated payments are switched on.

### Shop details

Fields: **Shop name**, **City (English)**, **City (Somali)**, **Phone**,
**WhatsApp number**, **Email**, **Address (English)**, **Address (Somali)**,
**Opening hours (English)**, **Opening hours (Somali)**, **Warranty terms
(English)**, **Warranty terms (Somali)**, **Delivery note (English)**,
**Delivery note (Somali)**. Press **Save shop details**.

- An empty field is either hidden in the shop ("Not set: hidden in the
  shop") or falls back to the built-in text ("Built-in default text, shown in
  the shop"). The shop name, city, warranty terms and delivery note have
  built-in texts; phone, WhatsApp, email, address and opening hours do not.
- Phone numbers need 7 to 15 digits including the country code. The
  **Ask on WhatsApp** button appears in the shop only when a WhatsApp number
  is set.
- The screen itself advises: use real business details only when the shop
  is ready to publish them; leave them empty in the demonstration.

### Delivery zones

Store pickup is always free. Delivery is offered only to **active** zones.

| Field | Meaning |
| --- | --- |
| Name (English), Name (Somali) | Shown at checkout. Duplicate names are refused |
| Fee (USD) | Fixed fee for the zone (0 to 1000.00) |
| Order in the list | Position at checkout (0 to 1000) |
| Active (offered at checkout) | Untick to stop offering the zone. Zones are never deleted |
| Demonstration fee (labelled in the shop) | The shop marks the fee "(demo fee)" |

Buttons: **Add zone** for a new zone, **Edit** then **Save zone** for an
existing one. Managers can read the zone list through the API but cannot
change it.

- A checkout with an unknown or inactive zone is refused with "We do not
  deliver to this neighbourhood. Choose another one or store pickup."
- The fee is copied onto each order when it is placed. If a fee changes while
  a customer is on the checkout page, the order is not placed and the
  customer sees the new total first.
- With no zone at all, only store pickup is offered.
- The demonstration catalog seed (section 4) creates three labelled demo
  zones: "Demo zone A (near the store)" $1.00, "Demo zone B" $2.00 and "Demo
  zone C (outer areas)" $3.50. Rename or deactivate them as needed.

## 4. Catalog and product photos

Menu: **Store catalog** (Alaabta dukaanka). Managers and administrators edit;
staff see it read-only.

- **Products**: create a draft (**Create draft**), fill the details and
  **Save details**. Brands are added with **Add brand**.
- **Variants and prices**: **Add variant** / **Save variant**: SKU,
  condition, memory, storage, **Original price (USD)** and an optional
  **Sale price (USD, optional)** that must be lower than the original price.
  The warranty period is the product's, or the variant's own **Warranty days
  (if different)**. It is copied onto each order line when the order is
  placed, and the customer receives that period from the hand-over date.
- **Publish** (Daabac) makes a product visible in the shop. It is refused
  until the product has a brand, a category, a name and web address, an
  English description and at least one active variant with a price.
  **Unpublish** hides it again.
- **Archive** (Meel dhig) unpublishes a product and hides it from the
  catalog list; it must be restored before it can be edited again.
  **Restore as draft** brings it back. Products are never deleted: units,
  warranties and history are kept.
- The only active variant of a published product cannot be deactivated;
  unpublish the product first.

### Photos

| Rule | Value |
| --- | --- |
| Formats | JPEG, PNG or WebP, up to 5 MB, at most 12 photos per product |
| Processing | Every upload is checked and re-encoded by the server |
| Descriptions | Alternative text in English (required) and in Somali |
| Credit | **Photo credit (shown in the shop)**: printed under the photo as "Photo: …" |
| Main photo | **Use as the main photo**; the first photo becomes the main photo automatically |
| Server requirement | The PHP `gd` extension. Without it, uploads answer 503 (IMAGE_PROCESSING_UNAVAILABLE) |

Buttons: **Add a photo**, **Upload photo**, **Edit photo**, **Save photo**.
A product without photos shows a category drawing with the text "Photo not
yet available. This drawing is a placeholder, not the product." Upload only
photos you have the right to use and fill in the credit; the sources of the
demonstration photos are listed in [IMAGE_CREDITS.md](IMAGE_CREDITS.md).

### Demonstration catalog

`cli/catalog_seed.php store` loads the 47 demonstration models with
demonstration prices, synthetic stock units (test-range IMEIs), the demo
delivery zones and the licensed photos. Run it without `--apply` first to see
what it would do; see [INSTALL.md](INSTALL.md) for the exact commands.

## 5. Inventory statuses

Menu: **Inventory** (Kaydka bakhaarka). Each physical device is one unit with
its own serial number or IMEI. Available stock is the number of units "In
stock"; it is never typed in.

| Status | Somali | Set by |
| --- | --- | --- |
| In stock | Bakhaarka ku jira | Receiving a unit, or a manual change |
| Reserved | La xijisay | Orders only (while the order is open) |
| Sold | La iibiyey | Hand-over (or warranty registration) only |
| Returned | La soo celiyey | Returns only (device received back) |
| Under repair | Dayactir ku jira | Manual change |
| Issued as replacement | Beddel ahaan loo bixiyey | Warranty replacements only |
| Damaged | Waxyeelloobay | Manual change, or a return inspected as damaged or faulty |
| Unavailable | Lama heli karo | Manual change |

Manual changes (**Change status**, with a reason of at least a few words):

| From | Allowed to | Who |
| --- | --- | --- |
| In stock | Unavailable, Damaged, Under repair | Staff or manager |
| Unavailable | In stock, Damaged | Staff or manager |
| Damaged | Under repair, Unavailable | Staff or manager |
| Under repair | In stock, Damaged, Unavailable | Staff or manager |
| Returned | In stock, Damaged, Under repair, Unavailable | **Manager only** |

Further rules:

- A unit that came back from a customer as damaged or faulty goes back on
  sale only through a manager.
- A unit with an active warranty can never be set to In stock.
- Serial number and IMEI cannot be changed after receiving. The same IMEI
  cannot be used twice, also not across the two IMEI fields of different
  units.

| Role | Inventory rights |
| --- | --- |
| Staff | Receive units, edit their details, the everyday status changes above |
| Manager | Everything staff can do, plus acquisition costs, moving a unit to another variant of the same product (re-grading), deciding about returned units, linking older units registered before inventory tracking |
| Administrator | Read only (including costs) |
| Customer | No access |

## 6. Discount approvals

In-store sales are made on **Point of sale** (Goobta iibka). The price always
comes from the catalog.

- A staff discount of up to **5% of the device's current selling price** per
  device needs no approval. A larger discount is allowed, but the sale waits
  for a manager and all managers receive a notification. Payment cannot be
  recorded while the discount is waiting.
- A manager's own discounts are approved with the sale.
- To decide: **Orders** (Dalabyada), tick **Discounts waiting for me**, open
  the order. The box "A discount of … needs your approval." has an optional
  **Note (optional)** and two buttons:
  - **Approve discount** (Oggolow qiimo-dhimista): the sale can now be paid.
  - **Reject and cancel the sale** (Diid oo jooji iibka): the sale is
    cancelled and its devices go back in stock.
- The 5% limit is the setting `STAFF_DISCOUNT_LIMIT_PERCENT` (section 12).

## 7. Refunds

All refunds are simulated: no money moves. Only managers record refunds.

| Situation | How it is refunded |
| --- | --- |
| Paid order that is still open (Confirmed, Being prepared, Ready for pickup) and nothing handed over | A manager **cancels** the order: the simulated payment is refunded in full automatically and the devices go back on sale. A direct refund of an open order is refused (CANCEL_TO_REFUND) |
| Paid online order cancelled by the customer (allowed while Waiting for payment or Confirmed) | Refunded in full automatically |
| Paid order **Out for delivery** | First **Mark as: Being prepared**, then cancel as above |
| **A device was already handed over** | Through **Returns** (section 8). The order screen refuses with USE_RETURNS, so that each device is inspected and its warranty is closed |
| A paid order that is no longer open, with nothing handed over and money still to refund (uncommon) | Order page, **Refund** box, shown to managers only in this case: **Amount in USD (empty: everything still paid)**, **Reason** (required), **Refund (simulated)** |

Refunds need simulated payments to be switched on (`DEMO_PAYMENTS`). Every
refund carries a reference and appears on the order page and in the sales
report.

## 8. Return decisions

Menu: **Returns** (Celinta). Customers request a return from their order
within **7 days of hand-over**; staff and managers can also create one for a
customer. Only one return per device can be open.

| Step | Who | What happens |
| --- | --- | --- |
| Decide | Manager | **Approve: ask for the device** or **Reject**. A rejection needs a **Note to the customer**, which the customer sees |
| Receive | Staff or manager | **Device received at the store**: the device's warranty ends now. Refused while the device has an open warranty claim |
| Inspect | Staff or manager | **Inspection result** and **Record inspection**. A resellable device stays "Returned"; damaged or faulty becomes "Damaged" |
| Refund | Manager | **Refund … (simulated)**: the price paid for the device (unit price minus its discount) |
| Exchange | Staff or manager | An in-stock unit of the **same configuration**; it is handed over at once and gets a new warranty starting today |

A returned device never goes back on sale by itself: a manager moves it on
the Inventory screen (section 5). The window length is the setting
`RETURN_WINDOW_DAYS`.

## 9. Purchase-link reviews

Customers who bought in the store before they had an online account can
attach that purchase with a single-use code (staff create it on the order
page; see [USER_MANUAL.md](USER_MANUAL.md), B7 and A17). Most codes link at
once. The request waits for a manager instead when:

- the store record is already linked to another online account;
- the email address recorded in the store is not the account's email
  address; or
- the online account already has purchases of its own (approving merges the
  two customer records).

Menu: **Purchase links** (Isku-xidhka iibka). Filter **Status**: Waiting,
Approved or Rejected.

- Managers decide. Each request shows the **Online account**, the **Store
  customer** record and the order. Type **Note (what you checked)**
  (required), then **Approve the link** or **Reject**.
- If the store record already belongs to another online account, the
  request is marked "Store record already linked to another account" and
  cannot be approved.
- Approving moves the store purchases and their warranties into the online
  account. The customer is notified either way.
- Administrators can see the list but not decide.
- Limits: codes are valid for 30 days (`PURCHASE_LINK_TTL_DAYS`), at most 5
  codes per order per day; 5 wrong codes per hour per account and 20 per
  network address are allowed.

## 10. Sales reports and CSV export

Menu: **Sales reports**. Managers and administrators.

- Choose a date range (default: the last 30 days; at most one year), then
  **Show**, **Download CSV** or **Print**.
- The page is labelled "Demonstration data: simulated payments". The first
  row of the CSV file reads "DEMONSTRATION DATA - simulated payments, USD".
- Figures include net revenue, device revenue, delivery fees, refunds, units
  sold, orders placed online and in store, staff and catalog discounts,
  cancelled orders, unpaid open orders (shown but not counted), warranties
  registered, claims, repairs and replacements, warranties expiring within 30
  days, a day-by-day table and a stock and low-stock overview.

How revenue is counted:

- A device counts on the business date it was **handed over**, and only when
  its order was **paid**. Pending, unpaid and cancelled orders never count.
- Refunds are subtracted on the date they were made.
- Devices given in an exchange are not counted again.
- Delivery fees count when the whole order was handed over.

The warranty reports (**Warranty reports**) and their CSV export are
described in [CSV_EXPORT.md](CSV_EXPORT.md).

## 11. Scheduled tasks

These commands run from the command line only (the web server refuses them).
Nothing schedules them automatically: set them up in Windows Task Scheduler
(local copy) or cron (hosting). Each one refuses to run twice at the same
time and accepts `--dry-run` to show what it would do.

**Hosting with one scheduled task (LXI, RC2):** schedule only the dispatcher,
`php cli/cron.php`, every 5 minutes (UTC). In one run of at most 40 seconds it
does order expiry, the daily reminders (from 07:00 Somalia time), the daily
clean-up and the email queue. It never overlaps itself, and it catches up a
day it missed. `--dry-run` shows the plan. Exit codes: 0 finished, 1 a step
failed or email is not configured, 2 command or settings error, 3 another run
in progress. See [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md), step 8.

The separate commands below do the same steps one by one. They are still
useful by hand, or with Windows Task Scheduler on a local copy:

| Command | Purpose | Suggested frequency |
| --- | --- | --- |
| `php cli/orders.php expire --limit=200` | Cancel unpaid orders whose 24-hour reservation has ended; their devices go back on sale | Every 15 minutes |
| `php cli/notifications.php outbox --limit=50` | Send queued emails | Every 10 minutes |
| `php cli/notifications.php reminders` | Create warranty expiry reminders (30, 7, 1 and 0 days before expiry) | Once a day |
| `php cli/notifications.php run` | Reminders, then the email queue, in one command | Alternative to the two above |
| `php cli/maintenance.php` | Delete old read notifications, finished email queue rows and old password-reset tokens (never business records or the audit log) | Daily or weekly |

- `cli/notifications.php status` shows the email configuration and queue.
- RC2: these tools refuse the protected databases `dammaanad_db` and
  `dammaanad_test` unless `DB_NAME` names them explicitly or
  `--confirm-database=NAME` repeats the name (`orders`, `catalog_seed` and
  `create_admin` need `--confirm-database`).
  Exit codes: 0 success, 1 error, 2 usage, 3 another run in progress.
  `--test-date=YYYY-MM-DD` is accepted only when `APP_ENV` is `local` or
  `test`.
- If order expiry is not scheduled, the shop still cancels expired orders
  whenever orders or stock are viewed. Queued emails and reminders, however,
  wait until the commands run.
- The commands read the same settings as the API. A scheduled task does not
  inherit Apache's environment, so either set the variables for the task or
  use the private settings file (section 12). `cli/notifications.php` and
  `cli/maintenance.php` do not have the protected-database check that the
  other tools have: make sure `DB_NAME` names the database you mean.
- Windows Task Scheduler examples: the main [README.md](../README.md)
  ("Reminders and email processing"). Cron lines for the hosting (times in
  UTC): [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md), section 8.

## 12. Configuration

Settings are read, in this order of priority:

1. **Environment variables** of the web server (and of each scheduled task).
2. A **private settings file**: a PHP file that returns an array of
   `'SETTING_NAME' => 'value'`. By default it is `config/settings.php` in the
   project root (the folder that holds `api/` and `cli/`). The variable
   `DAMMAANAD_SETTINGS_FILE` can point to another path, and
   `DAMMAANAD_SETTINGS_FILE=none` turns the file off (the automated tests do
   this). Only upper-case names with text or number values are used.
3. The built-in defaults, which suit a local XAMPP copy.

`config/settings.php` is excluded from Git, and the project-root `.htaccess`
refuses web access to everything except `web/` and `api/`. Keep passwords
only in this file or in the environment, never in the code. A commented
production template is [deploy/settings.example.php](../deploy/settings.example.php).

| Setting | Default | Notes |
| --- | --- | --- |
| `APP_ENV` | `local` | `production` turns on the strict checks |
| `APP_BASE_PATH` | `/lab3` | URL path of the project folder |
| `APP_PUBLIC_URL` | `http://localhost/lab3` | Base of links in emails; must be `https://` in production |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | `127.0.0.1`, `3306`, `dammaanad_db`, `root`, empty | Set `DB_NAME` to your own database (see [INSTALL.md](INSTALL.md)) |
| `BUSINESS_TIMEZONE` | `Africa/Mogadishu` | Business dates: hand-over, coverage, reminders |
| `MAIL_TRANSPORT` | `capture` (outside production) | `smtp` is required in production; `capture` writes emails to files |
| `MAIL_CAPTURE_DIR` | a `dammaanad-mail` folder in the system temporary folder | Must be outside the project and the web root |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_ENCRYPTION` | none, `587`, none, none, `starttls` | Needs `composer install` (PHPMailer) |
| `DEMO_PAYMENTS` | `on` locally, `off` in production | In production it may be `on` only with `ACADEMIC_DEMO_SITE=on`; otherwise the API refuses to start |
| `ACADEMIC_DEMO_SITE` | `off` | Declares a labelled academic demonstration |
| `ORDER_RESERVATION_HOURS` | `24` | How long an unpaid order holds its devices |
| `MAX_OPEN_UNPAID_ORDERS` | `3` | Unpaid online orders per customer |
| `RETURN_WINDOW_DAYS` | `7` | Days after hand-over |
| `STAFF_DISCOUNT_LIMIT_PERCENT` | `5` | Larger staff discounts need a manager |
| `EMAIL_VERIFICATION_TTL_HOURS` | `24` | Life of an email confirmation link |
| `PURCHASE_LINK_TTL_DAYS` | `30` | Life of a purchase-link code |
| `REGISTRATION_MAX_PER_IP` | `5` | Self-registrations per network address and hour |
| `PASSWORD_RESET_TTL_MINUTES` | `30` | Life of a password-reset link |
| `REMINDER_OFFSETS` | `30,7,1,0` | Days before expiry for reminders |
| `NOTIFICATION_RETENTION_DAYS`, `OUTBOX_RETENTION_DAYS`, `PASSWORD_RESET_RETENTION_DAYS` | `180`, `90`, `30` | Used by `cli/maintenance.php` |
| `PRODUCT_IMAGE_DIR`, `PRODUCT_IMAGE_URL` | `web/uploads/products` | Where re-encoded product photos are stored |
| `SESSION_COOKIE_SECURE`, `TRUSTED_PROXIES`, `HSTS_MAX_AGE`, `CORS_ALLOWED_ORIGINS` | see [DEPLOYMENT.md](DEPLOYMENT.md) | HTTPS and proxy settings |

More detail: [README.md](../README.md) ("Local configuration", "Email
configuration") and [DEPLOYMENT.md](DEPLOYMENT.md).

## 13. Checking the configuration

```text
php cli/check_config.php          checks the configuration
php cli/check_config.php --db     also connects to DB_NAME and checks the database updates
php cli/check_config.php --json   machine-readable output
```

It prints setting names and safe facts only (never passwords or tokens) and
changes nothing. Exit code 0 means ready (warnings allowed), 1 means errors
were found. Run it after every configuration change.

On the administrator's **Dashboard**, the **System status** panel lists each
database update as "Installed" or "Not installed". A feature whose update is
missing answers 503 MIGRATION_REQUIRED; the rest keeps working.

## 14. Database updates and safety rules

- **Back up first.** Apply new database updates (migrations) only after a
  backup, in numeric order, as described in
  [database/migrations/README.md](../database/migrations/README.md). A fresh
  installation does not need them.
- The trigger-based IMEI check (migration 010 / `install-triggers.sql`) needs
  the database `TRIGGER` privilege. Without it the application still refuses
  duplicate IMEIs for everything entered through the system.
- **Protected databases.** `dammaanad_db` and `dammaanad_test` are protected.
  `create_admin.php`, `orders.php` and `catalog_seed.php` refuse them unless
  the exact name is repeated with `--confirm-database`.
- **Automated tests** use only a disposable database named `test` and refuse
  any other name except names ending in `_test`; they refuse the protected
  names outright. Never point the tests at a database that holds data you want
  to keep (see [INSTALL.md](INSTALL.md)).
- Keep the captured email folder outside the web root: it can contain
  password-reset and confirmation links.
