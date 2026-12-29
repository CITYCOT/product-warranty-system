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
| SSH home | `/workspace` (an SSH session cannot reach the database or the internet; see "Commands that need the database" below) |
| Public web folder | `/workspace/public_html` |
| Composer | not available (not needed: `vendor/` is included) |
| Scheduled tasks (cron) | supported on the Free plan; times in **UTC**; at most one run per minute per account, runs must not overlap, at most 50 seconds and 15 CPU-seconds each (LXI support, ticket #639) |
| Outgoing email (SMTP) | `mail.lxi.be`, port 587, STARTTLS, sign-in with the full mailbox address and its password, sender = that mailbox; PHPMailer supported (LXI support, ticket #640) |

The scheduled-task and SMTP rows are **what the provider confirmed**, not results of
running this application there.

**Reported by the site owner after the RC2 installation** (not checked by the
developers, who have no access to the hosting): the site runs at
dammaanad.lxi.be on PHP 8.4.28 with MariaDB 10.11.14; the scheduled task, email
sending and WhatsApp links work; the catalog holds 47 products, 171 variants,
482 units, 8 brands, 32 photos and 3 delivery zones; the database has 38 tables
plus the IMEI registry and the 3 IMEI triggers.

**Check during a new installation** (the steps below say how):
- whether an email sent by the site arrives (step 7);
- whether the scheduled dispatcher runs (step 8);
- whether the database user has the `TRIGGER` privilege (step 3);
- whether the audit log records visitors' real addresses (step 9).

### Commands that need the database

On this hosting an **SSH session cannot reach the database or the internet**,
but **scheduled tasks can** (reported by the site owner). So:

- Work in SSH only for files: unpacking, `sha256sum -c`, copying, `cp`, `tar`, `chmod`, `set-permissions.sh`, reading output files.
- Run a command that needs the database (`check_config.php --db`, `create_admin.php`, `catalog_seed.php`, `catalog_images.php`, `cron.php --dry-run`, `notifications.php status`) as a **one-off scheduled task** in the control panel:
  1. Create a task for a minute when the dispatcher does not run, for example `17 * * * *` (the dispatcher runs at minutes 0, 5, 10 and so on), with the command followed by `> /workspace/dammaanad/var/one-off.txt 2>&1`. If the control panel does not accept `>`, it usually shows or emails the output of a task instead.
  2. When the minute has passed, **delete the task**, so that it never runs again.
  3. Read the result over SSH: `cat /workspace/dammaanad/var/one-off.txt`, then delete it: `rm /workspace/dammaanad/var/one-off.txt`.
- `var/` is created with mode 0700 by the first run of a command-line tool. If it does not exist yet, create it over SSH first: `mkdir -m 700 /workspace/dammaanad/var`.
- Never write such output inside `public_html`.

## 1. What is in the package

```
Dammaanad-Electronics-Deployment/
  DEPLOY-LXI.md            this file
  SHA256SUMS.txt           checksum of every file
  set-permissions.sh       sets least-privilege file modes after the upload (step 4)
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
4. Do not make any file or folder writable for everybody (never `chmod 777` or `666`). Step 4 sets the right modes with `set-permissions.sh`.

`public_html/api/index.php` expects the private folder at `/workspace/dammaanad`.
If you use another folder name, change its `require` line to match.

## 3. Create the database tables

1. In the hosting control panel, create an empty MariaDB database and a user with access to it. Write down the database name, user and password.
2. Open phpMyAdmin, **select that database**, choose *Import* and import `private/database/install.sql`.
   - The script contains no `CREATE DATABASE` and no `USE`. It only works in the database you selected.
   - It creates the tables of migrations 001 to 015 and the four roles (administrator, manager, staff, customer). It creates no accounts and no sample data.
   - It can be imported again safely: it never drops anything.
   - It works on MariaDB 10.4 to 10.11. The RC2 copy of this script stopped on MariaDB 10.11 with error 1901, because nine foreign keys used `ON UPDATE CASCADE` on columns that a CHECK constraint or a generated column also uses. They now use `ON UPDATE RESTRICT` (migration 015). The corrected script the site owner used for the live site (`install-RC2-MariaDB-10.11-v2.sql`) gives the same schema; this was compared on a separate MariaDB 10.11.14 test server.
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

Then set least-privilege modes on the uploaded files (from the unpacked package
folder, over SSH; it needs no database). If you unpacked the ZIP on your
computer, upload `set-permissions.sh` and `SHA256SUMS.txt` into
`/workspace/Dammaanad-Electronics-Deployment` first:

```sh
cd /workspace/Dammaanad-Electronics-Deployment
sh set-permissions.sh            # lists what would change, changes nothing
sh set-permissions.sh --apply    # files 0644, private folders 0750, public folders 0755,
                                 # config/settings.php 0600, var/ 0700, photo folder 0755
```

- It works only on the files listed in `SHA256SUMS.txt`, the folders that hold them, `config/settings.php`, `var/` and the photo folder `web/uploads/products`. It never follows symbolic links, never uses 0777, never changes the owner (no `chown`) and never changes other folders.
- `--apply` first writes `restore-permissions.sh`, which puts back the previous modes.
- These modes assume that PHP runs as your own account, as usual on shared hosting. If the shop then shows an error, or photo uploads fail with a permission error, run `sh restore-permissions.sh` and ask the provider which user PHP runs as. Never fall back to 0777.

Check the configuration. It prints no passwords, and it needs the database, so
run it as a one-off scheduled task (see "Commands that need the database"):

```sh
php /workspace/dammaanad/cli/check_config.php --db > /workspace/dammaanad/var/one-off.txt 2>&1
```

It must finish with no errors. Warnings explain optional improvements.

## 5. First administrator

As a one-off scheduled task (it needs the database):

```sh
php /workspace/dammaanad/cli/create_admin.php --email=ADMIN@EXAMPLE --name="Full Name" > /workspace/dammaanad/var/one-off.txt 2>&1
```

- The tool prints a temporary password **once**. Here it goes into that output file, so treat the file as a password: delete the task at once, read the file over SSH (`cat`), delete it (`rm /workspace/dammaanad/var/one-off.txt`), and change the password at the first sign-in. Never copy the file into `public_html`, an email or a chat.
- The tool refuses to run when an active administrator already exists. Create further accounts, such as managers and staff, in *Users and roles* in the web app.

## 6. Demonstration catalog

As one-off scheduled tasks (they need the database), first the preview, then the real run:

```sh
php /workspace/dammaanad/cli/catalog_seed.php store > /workspace/dammaanad/var/one-off.txt 2>&1           # preview, changes nothing
php /workspace/dammaanad/cli/catalog_seed.php store --apply > /workspace/dammaanad/var/one-off.txt 2>&1
```

This adds the 47 demonstration models with their verified specifications,
**demonstration prices**, and synthetic stock units (serial and IMEI numbers
reserved for testing). It also adds labelled demonstration delivery zones, and
35 licensed product photos with their credits (RC4; 32 until RC3). The other
12 models show a labelled placeholder: see `database/catalog/images/manifest.json`.
An installation that already has the catalogue gets the RC4 photos with
`cli/catalog_images.php` instead (see `UPDATE-RC3-TO-RC4.md`); it adds the
missing photos, retires the RC3 ThinkPad T14 photo (it shows another version
of the model), never touches a photo the store uploaded, and changes nothing
else.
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
1. `check_config.php --db` (step 4, as a one-off scheduled task) shows no `Email:` errors.
2. Register a customer account at the shop with an address you can read. A confirmation email in Somali should arrive within a few minutes.
3. If nothing arrives, run `php /workspace/dammaanad/cli/notifications.php status` as a one-off scheduled task. It shows queued, retrying and failed emails. A failed confirmation email is not retried automatically: the customer asks for a new one on the sign-in page. The column `last_error` of table `email_outbox` holds the last error of each email, without passwords. Check the password, and check that `MAIL_FROM_ADDRESS` equals `SMTP_USERNAME`.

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

Check it:

- Over SSH (reads a file, needs no database): `ls -l /workspace/dammaanad/var/dammaanad-cron-state.json` shows a time within the last few minutes, and `cat` on it shows the dates of the last daily steps.
- `cron.php` itself needs the database, so it cannot be run by hand in SSH here. To see what a run would do without changing anything, run `php /workspace/dammaanad/cli/cron.php --dry-run --json > /workspace/dammaanad/var/one-off.txt 2>&1` as a one-off scheduled task.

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
  - An update package (such as `Dammaanad-Electronics-RC2-to-RC3-Update.zip`) holds only the changed files and its own guide (`UPDATE-RC2-TO-RC3.md`): backup list, update order, permissions, cache refresh and rollback.
  - Upload the new files over the old ones, but never over `config/settings.php` or `web/uploads/products/`.
  - Apply new database migrations only after making a backup.

## 10. Known limits of this demonstration

- Payments are simulated (EVC Plus, ZAAD, eDahab and Pay at Store are labelled demo methods). No card, PIN or one-time code is ever requested or stored.
- Prices, stock units, delivery fees and reports are demonstration data. The shop shows a demonstration banner, and reports and exports are labelled.
- The SMTP settings and scheduled tasks were confirmed by the provider, and the site owner reports that email and the dispatcher work on the live site. The developers did not test them on the hosting, and did not check the TRIGGER privilege there (see steps 3, 7 and 8).
- `set-permissions.sh` was tested on a copy of the package with a POSIX shell, but on a Windows disk, where the modes themselves cannot be observed. Check the result with `ls -l` after `--apply`.
- 15 of the 47 models have no licensed photo yet.
