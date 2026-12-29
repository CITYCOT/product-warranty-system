# Final manual verification

Phase 5D. The automated suites (see [API_TESTS.md](API_TESTS.md) and
[web/README.md](../web/README.md)) cover the API, the role rules, the
screens in headless Edge and Firefox, printing to PDF, keyboard paths and the
data audit. They **cannot** prove the items below, which need a person, a real
device or a real external service. None of these was performed during Phase 5D.

Record each item as Pass / Fail / Not tested, with the date, device, browser
and the tester's name.

## Devices and camera

- [ ] Android phone with Chrome: the QR checklist in [QR_PHYSICAL_TESTING.md](QR_PHYSICAL_TESTING.md).
- [ ] iPhone with Safari: the same checklist.
- [ ] A tablet in portrait and landscape: dashboard, claims and the QR screen.

## Assistive technology

- [ ] NVDA with Firefox (or Narrator with Edge) on Windows:
  - sign in;
  - navigate the sidebar;
  - open a warranty;
  - submit a claim as a customer;
  - open the notification bell and the notification centre (the day headings
    are announced and each notice says read or unread);
  - mark a notice read;
  - download a report (progress and the result are announced);
  - verify a QR code by typing it.
- [ ] VoiceOver on an iPhone: the public verification page, and the reset
  password page.
- [ ] Windows text size at 150% (Settings → Accessibility → Text size) and
  browser zoom at 200% and 400% on the sign-in page, the dashboard, a list and
  the reports page. Content must stay readable without sideways scrolling.
  - Automated runs check widths from 360 to 1920 px, which correspond to these
    zoom levels.
  - Text-only enlargement was not tested automatically. Many sizes in the
    stylesheet are in pixels, so text-only scaling (as opposed to zoom) may
    enlarge little.
- [ ] Windows "Show animations" turned off: no animation remains (the
  stylesheet honours reduced motion; check it on screen).
- [ ] High-contrast theme (Windows contrast themes): buttons, focus rings and
  status badges still visible.

## Email (needs a real SMTP account; not configured in Phase 5D)

- [ ] Send each of the 8 templates once in English and once in Somali, to
  Gmail (web and Android app) and Outlook (desktop and web). Check:
  - the header, the button and the plain-text part;
  - the support line;
  - dark mode in Gmail and Outlook;
  - that the reset link opens the https site.
- [ ] The sender passes SPF, DKIM and DMARC (show the original message
  headers).

The automated checks only render the templates locally (`cli/mail_preview.php`)
and look at them in a browser at 600 px and 360 px. No email client was tested.

## Spreadsheet and printing

- [ ] Open an exported CSV in Microsoft Excel (double-click), in LibreOffice
  Calc and in Google Sheets. Check:
  - Somali text, the en dash and other non-ASCII characters display correctly;
  - customer names containing commas, quotes or line breaks stay in one cell;
  - a value starting with `=` or `+` shows as text with an apostrophe, never as
    a formula result.
- [ ] Export the largest real report (claim-related and active), and compare
  the number of rows with the report's total.
- [ ] Print a report, a warranty card and a QR code on a real A4 printer.

## Deployment

- [ ] `cli\check_config.php --db` reports READY on the server.
- [ ] Production over http is refused: temporarily set an http
  `APP_PUBLIC_URL` and confirm 500 `CONFIGURATION_ERROR`, then restore it.
- [ ] Session cookie flags in the browser's developer tools: `Secure`,
  `HttpOnly`, `SameSite=Strict`.
- [ ] Reminder and outbox tasks ran on schedule (Task Scheduler history,
  `cli\notifications.php status`).
- [ ] A backup restored into a scratch database ([DEPLOYMENT.md](DEPLOYMENT.md), section 5).

## LXI hosting (RC2)

These depend on the live hosting and were **not** performed. The provider
confirmed the SMTP settings (ticket #640) and scheduled tasks (ticket #639);
these checks confirm that this application works with them.

- [ ] `check_config.php --db`, run as a one-off scheduled task (an SSH session cannot reach the database; see [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md), "Commands that need the database"), shows no errors, and no `Email:` errors.
- [ ] Register a customer with a real address. The Somali confirmation email arrives within a few minutes, from `noreply@dammaanad.lxi.be`, and its link opens the https site.
- [ ] Request a password reset. The email arrives, the link works once, and a second use is refused.
- [ ] `cron.php --dry-run`, run as a one-off scheduled task, lists the steps and changes nothing.
- [ ] The scheduled task "Dammaanad dispatcher" (`*/5 * * * *`, UTC, `php /workspace/dammaanad/cli/cron.php`) runs. `/workspace/dammaanad/var/dammaanad-cron-state.json` shows today's business date after 07:00 Somalia time.
- [ ] An order email (for example "ready for pickup") arrives within one dispatcher interval.
- [ ] *Audit log*: the address recorded for your own sign-in is your public address, not one of the hosting (otherwise set `TRUSTED_PROXIES`).
- [ ] The database user's `TRIGGER` privilege: `install-triggers.sql` runs, or its absence is recorded.

## RC3 update and design (on the live site and real devices)

Not performed by the developers (no access to the hosting). The automated
checks ran in headless Edge and Firefox on the development computer.

- [ ] Before the update: the read-only query in [deploy/UPDATE-RC2-TO-RC3.md](../deploy/UPDATE-RC2-TO-RC3.md) (step 2) shows `RESTRICT` / `RESTRICT` for all nine keys.
- [ ] The update follows that guide: checksums, backup count equal to `backup-list.txt`, private files first, then public files.
- [ ] `sh set-permissions.sh` lists the changes; after `--apply`, `ls -l /workspace/dammaanad/config/settings.php` shows `-rw-------`, and the shop and photo uploads still work.
- [ ] After Ctrl+F5 (and purging the hosting cache, if any): the new logo in the shop header, footer, sign-in page, staff workspace and browser tab; the footer shows the saved contact details and the current year; *Hubi dammaanadda* opens warranty verification.
- [ ] Somali (default) and English, light and dark mode, on a real Android phone and an iPhone (Safari), and on a desktop browser: nothing overlaps, the menu opens and closes, the WhatsApp button does not cover the footer links.
- [ ] With a WhatsApp number saved in *Store settings*: the button opens the WhatsApp app with the greeting ready to edit, and nothing is sent until you press send. On a product page the message names the product and its link. With the number removed, the button disappears.
- [ ] With "Reduce motion" switched on (Android: *Remove animations*; iPhone: *Reduce Motion*), the footer glow and the floating artwork stand still; the pause button in the footer stops them too, and the choice is kept on the next visit.
- [ ] A confirmation or password reset email shows the new navy header with the mint line in Gmail, Outlook and a phone mail app, and the text-only version starts with "DAMMAANAD ELECTRONICS".
- [ ] The administrator dashboard lists all fifteen database updates as installed, *Database compatibility (MariaDB 10.11)* included.
- [ ] The scheduled task still runs: `ls -l /workspace/dammaanad/var/dammaanad-cron-state.json` shows a time within the last five minutes.

## After the RC3 to RC4 update (LXI hosting)

Not performed by the developers (no access to the hosting). The automated
checks ran in headless Edge and Firefox on the development computer, against
a disposable database.

- [ ] Before the update: back up the database and `public_html/web/uploads/products/` as [deploy/UPDATE-RC3-TO-RC4.md](../deploy/UPDATE-RC3-TO-RC4.md) describes.
- [ ] The photo step: `cli/catalog_images.php status` lists 4 photos to add (Galaxy S23, MacBook Air M4, MacBook Pro M1 Pro and the new ThinkPad T14 photo) and `toRetire ["LT-LEN-T14"]` (the RC3 T14 photo); after `add --apply`, `status` lists `toAdd 0` and `toRetire []`, and the journal file is kept with the backup.
- [ ] The ThinkPad T14 page shows the T14 with the Intel Core sticker and a blurred screen, not the RC3 photo ("Back To School" web page on the screen, books beside it). The MacBook Pro M1 Pro page shows the underside photo with its credit (Gyasi Linje, CC BY 3.0).
- [ ] Ctrl+F5: in a private window with no saved choice, the shop opens **light**, also on a phone whose system setting is dark. The moon button turns it dark at once; the choice survives a refresh and signing out and in again.
- [ ] Shop, product page, comparison, cart and checkout: each product shows its own photo, whole (not cut off or stretched), in light and dark mode; the 12 models without a photo show the drawing with the "placeholder" text.
- [ ] On a phone and on a computer, open the product page of a phone with a tall photo (for example the Galaxy S23 or an iPhone): the whole phone is visible in the square frame, from the top edge to the bottom edge.
- [ ] Signed in (one account of each role): the account menu shows the initials, the full name and the role, then only *My profile*, *Settings* and *Sign out* (Somali: *Xogtayda*, *Dejinta*, *Ka bax*).
- [ ] *Settings* > *Security* > *Change password*: a wrong current password, two different new passwords and a weak password are refused; a valid change works and the new password signs in. *My profile* has no password form.
- [ ] My warranties, My devices, My orders, claims and repairs, and the staff warranty lookup, claims, repairs, orders, products, catalogue and point of sale show the product photos.
- [ ] An account whose password the administrator reset still has to choose a new password before anything else.

## Printing (RC2)

- [ ] Print an order summary from the staff order page on a real A4 printer. It lists each device with its IMEI or serial number, the warranty reference and end date, and the return limit.

## Language

- [ ] A native Somali speaker reviews the phrases listed in
  [SOMALI_REVIEW.md](SOMALI_REVIEW.md), on screen and in the emails.
- [ ] The owner confirms the pickup wording on screen: "Store pickup — Free" /
  "Dukaanka kasoo qaado — Free" (RC2).
