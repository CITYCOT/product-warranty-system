# Dammaanad Electronics: installing the academic demonstration on the LXI hosting

This package installs the shop and the warranty system on **dammaanad.lxi.be**
as a labelled **academic demonstration**. Payments are simulated, prices are
demonstration prices, and the site shows a demonstration banner. Nothing in
this package was uploaded or run on the hosting: these are the steps for the
person who installs it.

What the hosting is known to provide (checked during the project):

| Item | Value |
| --- | --- |
| Web PHP | 8.4 |
| Command-line PHP | `/usr/bin/php` (8.3) |
| Database | MariaDB, an empty database created in the control panel |
| SSH home | `/workspace` |
| Public web folder | `/workspace/public_html` |
| Composer | not available (not needed: `vendor/` is included) |
| Scheduled tasks (cron) | supported on the Free plan; times in **UTC**; at most one run per minute per account, runs must not overlap, at most 50 seconds and 15 CPU-seconds each (LXI support, ticket #639) |
| Outgoing email (SMTP) | `mail.lxi.be`, port 587, STARTTLS, sign-in with the full mailbox address and its password, sender = that mailbox; PHPMailer supported (LXI support, ticket #640) |

The scheduled-task and SMTP rows are **what the provider confirmed**, not results of
running this application there.

**Not verified yet.** Check these items during installation; the steps below say how:
- whether an email sent by the site arrives (step 7);
- whether the scheduled dispatcher runs (step 8);
- whether the database user has the `TRIGGER` privilege (step 3);
- whether the audit log records visitors' real addresses (step 9).

## 1. What is in the package

```
Dammaanad-Electronics-Deployment/
  DEPLOY-LXI.md            this file
  SHA256SUMS.txt           checksum of every file
  private/                 → upload to /workspace/dammaanad   (NOT inside public_html)
    api/ cli/ vendor/      application code, command-line tools, PHPMailer (LGPL-2.1)
    config/                settings template (your settings.php goes here)
    database/install.sql           tables and the four roles
    database/install-triggers.sql  optional IMEI triggers (needs TRIGGER)
    database/catalog/              47 demonstration models, licensed photos
  public_html/             → upload the CONTENTS into /workspace/public_html
    index.php .htaccess    the shop is the landing page; https policy
    api/                   entry point that loads the private API
    web/                   the shop and the staff workspace
```

The application code, the settings and the database scripts stay outside the
public folder, so the web server can never send them to a visitor.

Check the upload against the checksums (from `/workspace`, after unpacking):

```sh
cd /workspace/Dammaanad-Electronics-Deployment && sha256sum -c SHA256SUMS.txt --quiet
```

No output means every file arrived intact.

## 2. Upload the files

1. Unpack the ZIP on your computer.
2. Upload `private/` to **`/workspace/dammaanad`**, so that `/workspace/dammaanad/api/index.php` exists.
3. Upload the *contents* of `public_html/` into **`/workspace/public_html`**, so that `/workspace/public_html/web/index.php` exists. Include the hidden `.htaccess` files: some upload tools skip them.
4. Make the photo folder writable for the web server, for example `chmod 775 /workspace/public_html/web/uploads/products`.

`public_html/api/index.php` expects the private folder at `/workspace/dammaanad`.
If you use another folder name, change its `require` line to match.

## 3. Create the database tables

1. In the hosting control panel, create an empty MariaDB database and a user with access to it. Write down the database name, user and password.
2. Open phpMyAdmin, **select that database**, choose *Import* and import `private/database/install.sql`.
   - The script contains no `CREATE DATABASE` and no `USE`. It only works in the database you selected.
   - It creates the tables of migrations 001 to 014 and the four roles (administrator, manager, staff, customer). It creates no accounts and no sample data.
   - It can be imported again safely: it never drops anything.
   - Without phpMyAdmin: `mysql -h HOST -u USER -p DATABASE < /workspace/dammaanad/database/install.sql`.
3. **Optional: IMEI triggers.** In phpMyAdmin, run the first statements of `install-triggers.sql` (its section A, the privilege test).
   - If they succeed, import the whole file. It finishes with two checks that must return no rows.
   - If they fail with a privilege error, skip the file. The application then checks that IMEI numbers are unique by itself.

## 4. Private settings

```sh
cd /workspace/dammaanad/config
cp settings.example.php settings.php
chmod 600 settings.php
```

Edit `settings.php` and replace every `CHANGE-ME`: the database name, user and
password from step 3, and the mailbox password (`SMTP_PASSWORD`). The other
SMTP values confirmed by LXI are already filled in (see step 7). Leave the
other values as they are.
- Lock and state files of the scheduled task go to `CLI_STATE_DIR`
  (`/workspace/dammaanad/var`), which is created on first use.
- `APP_ENV` is set to production.
- The public address is `https://dammaanad.lxi.be`.
- Demonstration payments and the academic demonstration banner are switched on.

Never upload `settings.php` anywhere else, never put it in Git and never send it by email.

Check the configuration. It prints no passwords:

```sh
/usr/bin/php /workspace/dammaanad/cli/check_config.php --db
```

It must finish with no errors. Warnings explain optional improvements.

## 5. First administrator

```sh
/usr/bin/php /workspace/dammaanad/cli/create_admin.php --email=ADMIN@EXAMPLE --name="Full Name"
```

- The tool prints a temporary password **once**. It must be changed at the first sign-in.
- The tool refuses to run when an active administrator already exists. Create further accounts, such as managers and staff, in *Users and roles* in the web app.

## 6. Demonstration catalog

```sh
/usr/bin/php /workspace/dammaanad/cli/catalog_seed.php store            # preview, changes nothing
/usr/bin/php /workspace/dammaanad/cli/catalog_seed.php store --apply
```

This adds the 47 demonstration models with their verified specifications,
**demonstration prices**, and synthetic stock units (serial and IMEI numbers
reserved for testing). It also adds labelled demonstration delivery zones, and
32 licensed product photos with their credits. The other 15 models show a
labelled placeholder: see `database/catalog/images/manifest.json`.
- Running it again adds nothing twice. Existing products, units, zones and photos are recognised and kept.

Then sign in at `https://dammaanad.lxi.be/web/?page=login` as the administrator, change the
temporary password, and in *Store settings*:
- review the delivery zones and their fees. They are labelled as demonstration fees, and orders to an unknown zone are refused, never free;
- leave the store telephone, WhatsApp and address empty until the real details are confirmed.

## 7. Email (settings confirmed by the provider, sending not tested yet)

Customers must confirm their email address before they can place an order, so the
shop needs working email. LXI support confirmed these values (ticket #640). The
settings template already contains all of them except the password:

| Setting | Value |
| --- | --- |
| `SMTP_HOST` | `mail.lxi.be` |
| `SMTP_PORT` | `587` |
| `SMTP_ENCRYPTION` | `starttls` |
| `SMTP_USERNAME` | `noreply@dammaanad.lxi.be` (the full mailbox address) |
| `SMTP_PASSWORD` | the password of that mailbox; set it **only** in `settings.php` |
| `MAIL_FROM_ADDRESS` | `noreply@dammaanad.lxi.be` (must be the mailbox that signs in) |

No DNS record is needed for `mail.dammaanad.lxi.be`. Never put the mailbox password
in Git, in an email or in a chat.

What the site enforces:
- `check_config.php` reports an error for a missing password, a `CHANGE-ME` left in place, a sender that is not the sign-in mailbox, and SMTP without TLS.
- The certificate of the mail server is always verified. There is no fallback to unencrypted SMTP, and production never pretends to send. If the settings are wrong, emails wait in the queue and the error is recorded.
- Each message gets at most `MAIL_MESSAGE_TIME_LIMIT` seconds (20). A slow mail server cannot hold up a scheduled run.
- Passwords are never written to logs, to the queue or to command output.

Test it once:
1. `/usr/bin/php /workspace/dammaanad/cli/check_config.php --db` shows no `Email:` errors.
2. Register a customer account at the shop with an address you can read. A confirmation email in Somali should arrive within a few minutes.
3. If nothing arrives, run `/usr/bin/php /workspace/dammaanad/cli/notifications.php status`. It shows queued, retrying and failed emails. A failed confirmation email is not retried automatically: the customer asks for a new one on the sign-in page. The column `last_error` of table `email_outbox` holds the last error of each email, without passwords. Check the password, and check that `MAIL_FROM_ADDRESS` equals `SMTP_USERNAME`.

Delivery is *at least once*, not exactly once:
- A message that fails is retried with growing waits, at most `MAIL_MAX_ATTEMPTS` times (5).
- If the connection breaks after the mail server took a message but before it confirmed, the site cannot know the message arrived. It sends the message again later with the same Message-ID, so rarely a customer may receive the same email twice.

Until email works, staff can still use the point of sale and the warranty system.

## 8. Scheduled task: one dispatcher (provider-confirmed, not tested with this application)

LXI runs at most one scheduled execution per minute per account, and runs must not
overlap. Create **one** task, never one task per job.

In the control panel, create the task:

| Field | Value |
| --- | --- |
| Name | `Dammaanad dispatcher` |
| Type | Scheduled task |
| Schedule (UTC) | `*/5 * * * *` |
| Command | `php /workspace/dammaanad/cli/cron.php` |

`* * * * *` (every minute) is also allowed. Account emails (confirmation, password
reset) are sent at the moment they are requested. Order and warranty emails are
queued and sent by this task, so with `*/5` they arrive within about five minutes.

What one run does, in this order:
1. Cancels unpaid online orders whose 24-hour reservation ran out. Their units go back on sale.
2. Once a day, from 07:00 Somalia time (04:00 UTC), creates the warranty expiry reminders (30, 7, 1 and 0 days before expiry).
3. Once a day, from 03:00 Somalia time (00:00 UTC), cleans up old read notifications, finished queue rows and expired tokens.
4. Sends queued and retrying emails, at most `OUTBOX_BATCH_LIMIT` (20).

How it stays within the hosting's limits:
- It starts no new work after `CRON_TIME_BUDGET` seconds (40), and each email has its own time limit, so a run stays below the 50-second limit.
- Work it could not finish waits for the next run. A daily step that did not run (the hosting was down, for example) runs at the next run of that day.
- A lock file stops a second copy. A copy that finds the lock exits at once with code 3. The operating system releases the lock when a run ends, even when it is killed.
- Business dates use Africa/Mogadishu. Stored times are UTC.
- The output is one line, with no email addresses or passwords. `--json` gives details.
- Lock and state files are kept in `CLI_STATE_DIR` (`/workspace/dammaanad/var`), which is created on first use.

Check it by hand over SSH:

```sh
/usr/bin/php /workspace/dammaanad/cli/cron.php --dry-run      # shows what would run, changes nothing
/usr/bin/php /workspace/dammaanad/cli/cron.php                # one real run
cat /workspace/dammaanad/var/dammaanad-cron-state.json         # dates of the last daily steps
```

Exit codes: `0` finished; `1` a step failed or email is not configured; `2`
command or settings error; `3` another run is still in progress.

The separate commands (`cli/orders.php expire`, `cli/notifications.php
reminders|outbox|status`, `cli/maintenance.php`) still work by hand.

If scheduled tasks turn out not to work, the shop still expires reservations
whenever orders or stock are viewed. Queued emails and reminders then wait.

## 9. After installation

- Open `https://dammaanad.lxi.be/`. The shop opens in Somali, and the language switch is in the header.
- **HTTPS policy (HSTS).** `public_html/.htaccess` tells browsers to use https for 300 seconds. After a few days without problems, raise it to `31536000` there, and set the same value for `HSTS_MAX_AGE` in `settings.php`.
- If http visitors are not sent to https by the hosting itself, uncomment the redirect block in `public_html/.htaccess`.
- **Visitor addresses.** After your first sign-in, open *Audit log*. The address recorded for your sign-in must be your own public address, not an address of the hosting. Sign-in throttling and the audit log depend on it. If it shows a hosting address, the site is behind a proxy: set `TRUSTED_PROXIES` in `settings.php` to that proxy's address only, and check again.
- **Updating later.**
  - Upload the new files over the old ones, but never over `config/settings.php` or `web/uploads/products/`.
  - Apply new database migrations only after making a backup.

## 10. Known limits of this demonstration

- Payments are simulated (EVC Plus, ZAAD, eDahab and Pay at Store are labelled demo methods). No card, PIN or one-time code is ever requested or stored.
- Prices, stock units, delivery fees and reports are demonstration data. The shop shows a demonstration banner, and reports and exports are labelled.
- The SMTP settings and scheduled tasks were confirmed by the provider, but sending email and running the dispatcher were not tested on the hosting. The TRIGGER privilege was not checked (see steps 3, 7 and 8).
- 15 of the 47 models have no licensed photo yet.
