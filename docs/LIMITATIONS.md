# Dammaanad Electronics: known limitations

This page lists, honestly, what the project does **not** do or has **not**
verified. Each item names the document or code where it is recorded. Nothing
here is a defect report; most items are deliberate limits of an academic
demonstration.

## 1. Demonstration by design

| Limitation | Details | Source |
| --- | --- | --- |
| Payments are simulated | EVC Plus, ZAAD, eDahab and Pay at Store are demonstration methods. No payment provider is connected and no money moves. The outcome (succeeds, fails, cancelled, pending) is chosen on screen. No card number, PIN or one-time code is ever requested or stored; such fields are refused by the API | `api/config/config.php` (`DEMO_PAYMENTS`), [USER_MANUAL.md](USER_MANUAL.md) A10 |
| Refunds are simulated | A refund is a record with a reference starting with `DEMO-REF-`; nothing is paid back | `api/helpers/commerce.php`, [ADMIN_GUIDE.md](ADMIN_GUIDE.md) section 7 |
| Demonstration prices | Prices in the demonstration catalog are demonstration prices in USD, not market prices | `database/catalog/store_catalog.json` (description) |
| Synthetic stock | Stock units, serial numbers and IMEIs are synthetic (IMEIs in the reserved test range) | `database/catalog/store_catalog.json`, `cli/catalog_seed.php` |
| Demonstration delivery zones | The seeded zones are named "Demo zone A/B/C" with demonstration fees ($1.00, $2.00, $3.50) and are labelled as demo fees in the shop. They are placeholders, not real neighbourhood names | `cli/catalog_seed.php`, `database/catalog/store_catalog.json` |
| Demonstration reports | Sales reports and their CSV export come from simulated payments and are labelled "DEMONSTRATION DATA" | `api/controllers/SalesReportController.php` |
| Store policies are configurable demo values | Reservation 24 hours, return window 7 days, staff discount limit 5%, warranty periods (new 365, refurbished 180, used 90 days in the demo catalog). The README states that the business policies remain proposed pending academic review | `api/config/config.php`, `cli/catalog_seed.php`, [README.md](../README.md) |
| Business details left empty | Phone, WhatsApp, email, address and opening hours have no built-in values; the shop hides them until an administrator fills them in | `api/helpers/commerce.php` (`STORE_SETTING_DEFAULTS`) |

## 2. Not verified on the hosting

Nothing was uploaded to or run on the LXI hosting during the project. The
package and the steps exist, but the following are unverified. RC2: LXI
support confirmed the SMTP settings (ticket #640) and that scheduled tasks work
on the Free plan (ticket #639). These are the provider's statements, not
results of running this application there.

RC3: the site owner reports that the RC2 package now runs at dammaanad.lxi.be
on PHP 8.4.28 and MariaDB 10.11.14, and that the scheduled task, email sending
and the WhatsApp links work. The developers had no access to the hosting and
did not verify these reports; the table below keeps the project's own status.

| Item | Status | Source |
| --- | --- | --- |
| Outgoing email (SMTP) | Settings confirmed by the provider (`mail.lxi.be`, 587, STARTTLS, mailbox sign-in) and filled into the settings template, except the password. Sending from the hosting was not tested, and no real email was sent during the project. Locally, emails are captured to files. A local SMTP test server checked authentication, refused unencrypted and untrusted connections, time limits, retries and interruption (`tests/rc2_operations.php`). Delivery is at least once: in rare cases a customer can receive an email twice | [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md), [README.md](../README.md) |
| Scheduled tasks (cron) | Supported on the Free plan, according to the provider. The one dispatcher task (`cli/cron.php`) was tested locally only, including time limits, overlap, missed days and dry runs. Without it, queued emails and warranty reminders wait; expired orders are still cancelled when orders or stock are viewed | [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md), section 8 |
| `TRIGGER` privilege | Not verified. Without it the optional database triggers for IMEI uniqueness (migration 010) are skipped; the application check remains | [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md), [database/migrations/README.md](../database/migrations/README.md) |
| PHP `gd` on the hosting | Not tested. Without it, photo uploads answer 503; the seeded photos do not need it | [API_TESTS.md](API_TESTS.md) (Phase 6B) |
| PHP versions | The hosting reports PHP 8.4 for the web (8.4.28 according to the site owner) and 8.3 for the command line. The automated tests ran on the local XAMPP installation (PHP 8.2.12); PHP 8.4 was not tested locally | [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md) |
| MariaDB 10.11 | Tested on a separate, portable MariaDB 10.11.14 server on the development computer (schema, migrations, the whole integration suite and the RC2 to RC3 update; for RC4 every suite and the RC3 to RC4 update), never on the hosting's server or the live database | [DATABASE_DESIGN.md](DATABASE_DESIGN.md#mariadb-1011-compatibility-rc3-migration-015) |
| SSH and the database | According to the site owner, SSH sessions cannot reach the database or the internet; scheduled tasks can. The guide runs database commands as one-off scheduled tasks; this procedure was not tried on the hosting | [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md) ("Commands that need the database") |
| File permissions | `set-permissions.sh` was tested with a POSIX shell on a copy of the package, but on a Windows (NTFS) disk, where `chmod` has no visible effect. The modes it sets were therefore not observed; check them with `ls -l` on the hosting. It assumes PHP runs as the account owner | [deploy/set-permissions.sh](../deploy/set-permissions.sh) |
| RC2 to RC3 update | Tested on a copy of the RC2 hosting layout with a MariaDB 10.11.14 test database (update, permissions dry run, rollback), never on the hosting | [deploy/UPDATE-RC2-TO-RC3.md](../deploy/UPDATE-RC2-TO-RC3.md) |
| RC3 to RC4 update | Tested on a copy of the RC3 hosting layout with a MariaDB 10.11.14 test database (changed files, the photo step with `cli/catalog_images.php`, permissions dry run, and the rollback of the photos and the files), never on the hosting | [deploy/UPDATE-RC3-TO-RC4.md](../deploy/UPDATE-RC3-TO-RC4.md) |
| Visitor addresses behind a proxy | Not verified. If the hosting puts a proxy in front of PHP, the audit log and sign-in throttling see the proxy's address until `TRUSTED_PROXIES` is set. The installation guide says how to check | [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md), section 9 |
| HTTPS in production | HTTPS readiness is documented, but no production certificate or firewall change was made by the project | [DEPLOYMENT.md](DEPLOYMENT.md), [README.md](../README.md) (Phase 5D) |

## 3. Catalog content

- **12 of the 47 models have no licensed photo** (RC4: 35 photos; RC3 had
  32). Redmi Note 13 and Note 13 Pro, Tecno Spark 20, Camon 30 and Pova 6 Pro,
  HP EliteBook 820 G3, 840 G7 and 1040 G8, Dell Latitude 5420, MacBook Air M3,
  and MacBook Pro M2 Pro and M3 Pro. No photo of exactly these models with a
  licence that allows commercial use and changes was found; a photo of a
  similar model is never used instead. Openverse kept refusing requests
  ("too many requests") for five of the laptops (EliteBook x360 1040 G8,
  Latitude 5420, MacBook Air M3, MacBook Pro M2 Pro and M3 Pro), so they were
  searched on Wikimedia Commons and through a Flickr web search, but not on
  Openverse. They show a drawing with the text
  "Photo not yet available. This drawing is a placeholder, not the product."
  The 35 photos are from Wikimedia Commons under free licences (CC BY,
  CC BY-SA, CC0), with credits shown in the shop. Source:
  [IMAGE_CREDITS.md](IMAGE_CREDITS.md) ("Models without a photo (12)").
- **What some photos show, disclosed:** the MacBook Pro M1 Pro photo shows
  the underside of the laptop. It is the only free photo whose source names
  the chip: a still from the owner's unboxing video. The chip is taken from
  that statement, because the M1 Pro and M1 Max look the same. The ThinkPad
  T14 photo was identified as the Gen 2 (Intel) model from its processor
  sticker and fingerprint reader, checked against Lenovo's specifications; its
  uploader names only "ThinkPad T14". The pictured unit has a Nordic keyboard;
  the catalogue states no keyboard layout, and the alt text names the layout. The MacBook Air M4 photo shows the
  demonstration desktop of a shop display; its price lines were blurred. The
  photo review of RC4 replaced the RC3 T14 photo (Gen 2 AMD) and the first
  M1 Pro photo (chip not shown). See IMAGE_CREDITS.md ("RC4 photo review").
- **Demonstration records:** the sample data in `database/seed.sql` also has
  three products that are not in the shop catalogue (Galaxy Tab A9, TCL P635
  television, JBL Flip 6). They have no photo and show the drawing for their
  device type in the staff screens. The deployment package does not include
  the seed.
- Specifications come from manufacturer sources recorded per field. Two
  values are missing (the weight of two Tecno models), because the source
  used did not publish them. Source: `database/catalog/store_catalog.json`
  (`missingSpecifications`).
- The shop shows no customer reviews, ratings or sales counts. Source:
  `web/assets/js/store.js` (header comment).
- The device artwork in the RC3 footer is cut from the owner-approved
  reference picture, a generated illustration. It shows generic devices, not
  products of the catalog, and it is decorative. Source:
  [IMAGE_CREDITS.md](IMAGE_CREDITS.md) ("Footer artwork and logo (RC3)").

## 4. Testing coverage

Automated suites cover the API, role rules, screens in headless Edge and
Firefox, printing, keyboard paths and data integrity (see
[README.md](../README.md) and [API_TESTS.md](API_TESTS.md)). Not tested:

| Not tested | Source |
| --- | --- |
| Safari, iOS and real Android devices | [API_TESTS.md](API_TESTS.md) (Phase 6B "Not tested here") |
| Google Chrome (Edge and Firefox were used) | [README.md](../README.md) (Phase 5D), [web/README.md](../web/README.md) |
| QR scanning with a physical phone camera | [QR_PHYSICAL_TESTING.md](QR_PHYSICAL_TESTING.md) |
| Real screen readers (only structure checks were automated) | `tests/keyboard_check.php` header, [MANUAL_VERIFICATION.md](MANUAL_VERIFICATION.md) |
| Real email delivery and real email clients | [README.md](../README.md), [web/README.md](../web/README.md) |
| The manual verification checklist | [MANUAL_VERIFICATION.md](MANUAL_VERIFICATION.md) (not performed) |
| RC3 emails in real email clients (Gmail, Outlook, phone apps); the header was checked as HTML in a headless browser at 320 and 600 px only | `tests/storefront_visual_check.php` |
| The WhatsApp button with the real WhatsApp app; tests check the `wa.me` link and its text, and no message was sent | `tests/storefront_visual_check.php`, `tests/frontend.html` |
| "Reduce motion" in Firefox (its automation cannot emulate the setting; it was emulated in Edge). The pause button was tested in both | `tests/storefront_visual_check.php` |
| Native-speaker review of the Somali wording | [SOMALI_REVIEW.md](SOMALI_REVIEW.md) ("No native speaker has reviewed the wording yet") |
| MariaDB 10.4 for RC4: the RC4 suites ran on the separate MariaDB 10.11.14 test server only (RC3 ran on both). RC4 changes no table, column or key | [API_TESTS.md](API_TESTS.md) ("RC4 verification") |
| An intermittent Firefox timeout: in the first full Firefox end-to-end run of RC4 the `responsive` group gave no result (a browser call did not answer within 60 seconds). It passed alone and in a full rerun; the cause was not found | [API_TESTS.md](API_TESTS.md) ("RC4 verification", failure 4) |
| Reloading a later shop page: the address of page 2 or later (`?page=shop&…&page=2`) opens page 1 when it is reloaded or shared, because the page number has the same name as the shop's own `page=shop`. The pager itself works. Known since before RC4, not changed | `web/assets/js/store.js` (`load`) |

One intermittent failure in a Firefox test group was traced to a likely
cause, but the cause is not proven ([API_TESTS.md](API_TESTS.md),
"Intermittent Firefox failure").

## 5. Simplified business scope

| Limitation | Details |
| --- | --- |
| One store | One set of shop details and one stock. No branches and no multiple sellers ("multi-retailer tenancy" is listed as a future possibility in [BACKLOG.md](BACKLOG.md)) |
| USD only, no VAT | The product page states "Demo price in USD. No VAT is added." No tax calculation exists |
| No courier integration | Delivery is a fixed fee per zone chosen from a list. Staff record "Out for delivery" and the hand-over by hand; there is no parcel tracking and no map |
| Online orders hold at most 10 devices | A customer's online orders that are not handed over yet may hold at most 10 devices together (`MAX_OPEN_ONLINE_UNITS`), paid or not. Larger purchases are made at the store |
| No cash on delivery | A delivery order must be paid (simulated) before it can go out for delivery. Pay at Store is offered for store pickup only |
| Returns | Only within the return window, one open return per device; an exchange is only for the same configuration. A device already handed over is refunded only through Returns |
| Staff accounts do not shop online | Staff and managers sell through the point of sale; online checkout is for customer accounts with a confirmed email |
| Products and zones are not deleted | There is no delete action: products are archived (their units, warranties and history are kept) and zones are deactivated |

## 6. Not implemented (out of scope)

- Google sign-in, an installable web app (PWA), the Flutter mobile app,
  push or SMS notifications, and production HTTPS/SMTP configuration
  ([ARCHITECTURE.md](ARCHITECTURE.md)).
- External repair-provider integrations, bulk migration of existing data,
  and advanced analytics ([README.md](../README.md) "Separate Future
  Commercial Possibilities", [BACKLOG.md](BACKLOG.md)). Point of sale,
  inventory, payments, email notifications and CSV exports were listed there
  as future possibilities too; they now exist in demonstration form only, as
  described above.
- Real payment-provider integration for EVC Plus, ZAAD or eDahab.
