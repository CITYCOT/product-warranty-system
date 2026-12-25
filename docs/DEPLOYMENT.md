# Deployment prerequisites, configuration, backup and rollback

Phase 5D. This document lists what a real deployment needs and in which order.
**None of it was carried out during Phase 5D.** No production server, HTTPS
certificate, SMTP account, scheduled task or real database was configured or
changed. All tests ran against the disposable `test` database.

## 1. Prerequisites

| Item | Requirement | How to check |
|---|---|---|
| PHP | 8.2 with `pdo_mysql`, `json`, sessions, `openssl`; `mbstring` recommended | `php -m` |
| Database | MariaDB 10.4+ or MySQL 8, utf8mb4 | `SELECT VERSION();` |
| Web server | Apache 2.4 with `mod_rewrite` and `.htaccess` overrides for the project; `mod_ssl` for HTTPS; `mod_headers` recommended | `httpd.exe -M` |
| HTTPS | A certificate for the public host name (a public CA such as Let's Encrypt for production; a private CA only for LAN testing, [HTTPS_SETUP.md](HTTPS_SETUP.md)) | Browser shows no warning |
| Email | An SMTP provider account; SPF, DKIM and DMARC records for the sender domain | Provider's domain check |
| Composer | `composer install` in the project folder (creates the git-ignored `vendor/` with PHPMailer). Only SMTP needs it | `vendor/autoload.php` exists |
| Scheduler | Windows Task Scheduler (or cron) for reminders, the email outbox and clean-up | Task history |
| Database account | A dedicated MySQL user with only `SELECT, INSERT, UPDATE, DELETE` on the Dammaanad database (plus `CREATE`/`ALTER` only while migrating), not `root`, with a password | `SHOW GRANTS` |
| Backups | A tested way to back up and restore the database | Section 5 |

## 2. Configuration

Set these as environment variables of the Apache process and of the scheduled
tasks: system variables, or `SetEnv` in the virtual host (example:
[deploy/apache/dammaanad-ssl.conf.example](../deploy/apache/dammaanad-ssl.conf.example)).
Never put them in a file inside the web root or in Git.

Phase 6K adds a second way for hosting where neither is possible: a private
settings file, `config/settings.php` beside `api/` (outside the web root,
ignored by Git), that returns an array of the same names. The template is
[deploy/settings.example.php](../deploy/settings.example.php). Environment
variables win over the file; `DAMMAANAD_SETTINGS_FILE` names another file, or
`none` turns it off (the tests always do). In production, `DB_NAME` and
`DB_USER` must be set explicitly: the development defaults are refused.

| Variable | Production value |
|---|---|
| `APP_ENV` | `production` |
| `APP_PUBLIC_URL` | `https://<host>/lab3` (or wherever the project is served). Required to be https |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | The dedicated database account |
| `SESSION_COOKIE_SECURE` | `auto` (production always sets `Secure`) or `always` |
| `TRUSTED_PROXIES` | Only when a reverse proxy or load balancer is in front: its IP addresses |
| `CORS_ALLOWED_ORIGINS` | Leave unset (same-origin web app). If set, https origins only |
| `HSTS_MAX_AGE` | Start at `300`; raise to `31536000` once every page works over https |
| `BUSINESS_TIMEZONE` | `Africa/Mogadishu` unless the business is elsewhere |
| `MAIL_TRANSPORT` | `smtp` (the only transport production accepts) |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `SMTP_*` | See [README.md, "Email configuration"](../README.md#email-configuration) |
| `NOTIFICATION_POLL_SECONDS` | `60` (default) |

Then check, without serving any request:

```text
C:\xampp\php\php.exe cli\check_config.php --db
C:\xampp\php\php.exe cli\notifications.php status
```

`check_config.php` exits with 1 and names each blocking problem (for example
"Production requires an https APP_PUBLIC_URL"). Its warnings flag a `root`
database user, an empty database password, a localhost public address and a
missing HSTS setting. The API itself refuses to run with a blocking problem
(500 `CONFIGURATION_ERROR`, details in the PHP error log).

## 3. Email

- Development uses `MAIL_TRANSPORT=capture`, which writes `.eml` files to a
  private folder and sends nothing.
- Production requires `smtp` with TLS (`starttls` or `smtps`). The
  certificate and host name are always verified.
- Preview every template, in English and Somali, without sending:
  `php cli\mail_preview.php C:\Temp\dammaanad-previews`.
- Before go-live, send one real test message to a mailbox you control. Check
  that the sender passes SPF, DKIM and DMARC, and that the reset link opens
  the https site.

All variables: [README.md, "Email configuration"](../README.md#email-configuration).

## 4. Reminders and email processing (scheduled tasks)

`cli/notifications.php run` creates the expiry reminders (30, 7 and 1 day
before, and on the last day) and delivers queued emails. `cli/maintenance.php`
removes expired data. They run only from the command line. Nothing registers a
task automatically: create the tasks by hand, as shown in
[README.md, "Reminders and email processing"](../README.md#reminders-and-email-processing).
The tasks need the same environment variables as Apache. First run
`notifications.php reminders --dry-run` to see what would be sent.

## 5. Database: backup, migrations and rollback

Back up **before** any migration or deployment, and keep the backup outside the
web root:

```text
C:\xampp\mysql\bin\mysqldump.exe --single-transaction --routines --triggers -u <user> -p dammaanad_db > D:\backups\dammaanad_db_YYYYMMDD.sql
```

Prove that the backup restores **into a scratch database**, never over the
live one:

```text
C:\xampp\mysql\bin\mysql.exe -u <user> -p -e "CREATE DATABASE dammaanad_restore_check CHARACTER SET utf8mb4"
C:\xampp\mysql\bin\mysql.exe -u <user> -p dammaanad_restore_check < D:\backups\dammaanad_db_YYYYMMDD.sql
```

Then compare the row counts of the main tables, and drop the scratch database.

Migrations (`database/migrations/001`–`015`) run in order; 001–014 are additive, and 015 only changes the update rule of nine foreign keys.
Each file starts with a read-only preflight section: read its results before
running the rest. Full procedure:
[database/migrations/README.md](../database/migrations/README.md). Phase 5D
adds **no** migration: the export, HTTPS settings and notice changes need no
schema change.

The read-only integrity audit (`database/integrity_audit.sql`) can be run
before and after a migration. It reports problems and changes nothing.

Rollback options, from least to most drastic:

1. **Configuration.** Restore the previous environment variables or virtual
   host, then restart Apache.
2. **Code.** Redeploy the previous release. Phase 5D's code works with the
   Phase 5C schema, so no database step is needed.
3. **Migration.** Use the commented rollback section at the end of the
   migration file.
4. **Data.** Restore the backup taken just before the change. Restoring loses
   anything written since then.

## 6. Recommended deployment sequence

1. Back up the database and the current code; test the restore (section 5).
2. Install the prerequisites (section 1), including `composer install`.
3. Apply any outstanding migrations, after their preflight checks.
4. Configure HTTPS in Apache with a public certificate. Keep
   `HSTS_MAX_AGE=0` for now.
5. Set the environment variables (section 2) and run
   `cli\check_config.php --db` until it reports READY.
6. Restart Apache. Check `https://<host>/lab3/api/v1/health` and sign in.
7. Send one real test email (section 3).
8. Create the scheduled tasks (section 4) after a `--dry-run`.
9. Follow [MANUAL_VERIFICATION.md](MANUAL_VERIFICATION.md), including the
   phone checks in [QR_PHYSICAL_TESTING.md](QR_PHYSICAL_TESTING.md).
10. Raise `HSTS_MAX_AGE` in steps once everything works over https.
11. Keep the backup and the previous release until the system has run
    correctly for an agreed period.

## 7. Phase 6B: catalog photos and inventory

- **PHP extensions:** `gd` with WebP support for product photos (JPEG
  output is used where WebP is missing), `fileinfo` for content checks, and
  optionally `exif` (photos taken sideways are turned upright). Without `gd`
  every upload answers `503 IMAGE_PROCESSING_UNAVAILABLE` and the rest of the
  system keeps working. The local XAMPP `php.ini` leaves `gd` disabled; the
  automated tests load it with a command-line flag only. Enable it on the
  hosting control panel (PHP 8.4 extensions) before using photos.
- **Upload limits:** `upload_max_filesize` and `post_max_size` of at least
  6 MB (photos are limited to 5 MB by `PRODUCT_IMAGE_MAX_BYTES`), and a
  `memory_limit` of at least 128 MB (a 16-megapixel picture is decoded in
  memory once; `PRODUCT_IMAGE_MAX_PIXELS` is checked before decoding).
- **Photo folder:** `web/uploads/products/` (or `PRODUCT_IMAGE_DIR`) must be
  writable by PHP and is not in Git. `web/uploads/.htaccess` serves only the
  generated `*.webp` and `*.jpg` names, never lists the folder and never runs
  scripts there. Set `PRODUCT_IMAGE_URL` when the folder is served from
  another address. Include the folder in file backups: the database holds
  only the photo records.
- **Storage (5 GB hosting limit):** each photo is stored once as a large
  image (longest side 1200 px) and a 400 px thumbnail; originals are not
  kept. Estimate (not measured with real product photos): a few hundred KB
  per photo pair as WebP, so 47 products with 6 photos each would need well
  under 200 MB. Check the folder size after the first real uploads.
- **Configuration:** `STAFF_DISCOUNT_LIMIT_PERCENT` (default 5, used from the
  sales phase), `PRODUCT_IMAGE_DIR`, `PRODUCT_IMAGE_URL`,
  `PRODUCT_IMAGE_MAX_BYTES`, `PRODUCT_IMAGE_MAX_PIXELS` (see
  `api/config/config.php`).
- **Migrations:** apply 007, 008 and 009 in order after a backup (see
  [database/migrations/README.md](../database/migrations/README.md)).
  Then 010 (optional, final corrections): it creates triggers, so first run
  its section A and confirm that the hosting database user may create
  triggers (`TRIGGER` privilege; with binary logging on and no `SUPER`, the
  provider must set `log_bin_trust_function_creators`). Section B stops
  before any change if an IMEI is used in both columns (error 1242) or if
  the privilege is missing; in the second case skip 010 and keep relying on
  the application check. Restore backups with their triggers (the default
  for mysqldump and phpMyAdmin exports). After a restore without triggers,
  or an interrupted run, run 010 section B again: it repairs the registry,
  and its last two queries must return no rows.
  Optionally run `php cli/catalog_seed.php plan` (dry run) and then with
  `--apply`. The seed refuses `dammaanad_db` unless
  `--confirm-database=dammaanad_db` is given on purpose.
- No scheduled task or background service is needed for Phase 6B.

## 8. Phase 6K: academic demonstration on the LXI hosting

The online store is prepared for a labelled academic demonstration on
`dammaanad.lxi.be`. **Nothing was uploaded to or run on the hosting.** The
deployment package is built locally and contains its own step-by-step guide:

```sh
php -d extension=zip deploy/build_package.php <folder outside the project>/Dammaanad-Electronics-Deployment.zip
```

(`-d extension=zip` loads PHP's bundled ZIP extension for that command only.)

| Package part | Goes to | Contents |
|---|---|---|
| `private/` | `/workspace/dammaanad` (not public) | `api/`, `cli/`, `vendor/` (PHPMailer), `config/settings.example.php`, `database/install.sql`, `database/install-triggers.sql`, the store catalog and licensed photos |
| `public_html/` | `/workspace/public_html` | `web/`, a small `api/index.php` that loads the private API, `.htaccess` files, a landing redirect to the shop |
| `DEPLOY-LXI.md` | read first | the installation steps ([deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md)) |
| `set-permissions.sh` | run from the unpacked folder | least-privilege file modes after an upload ([deploy/set-permissions.sh](../deploy/set-permissions.sh)) |

- `install.sql` is `database/database.sql` without `CREATE DATABASE`, `USE` and
  the three optional IMEI triggers, plus the four roles
  ([deploy/reference_data.sql](../deploy/reference_data.sql)). It works only in
  the database selected when it is imported and can be imported again safely.
- `install-triggers.sql` is migration 010 unchanged, for when the database
  user has the `TRIGGER` privilege (not verified on the hosting). Without it
  the application checks IMEI uniqueness itself.
- The first administrator is created with `cli/create_admin.php` (generated
  password, shown once, change required at first sign-in); the demonstration
  catalog with `cli/catalog_seed.php store --apply`.
- The builder refuses to finish if an SQL file creates, selects or names a
  database, if any file holds a private key, a personal path or the local
  account name, if the settings template holds a value other than a
  placeholder, or if a PHP file does not parse. It writes `SHA256SUMS.txt`.
- Scheduled tasks on the hosting run in UTC with a 50-second limit; the
  commands and times are in the guide. SMTP, scheduled tasks and the `TRIGGER`
  privilege are listed there as **not verified**.

The integration suite builds the package in a temporary folder, checks its
layout and checksums, imports its `install.sql` into the disposable `test`
database, creates the first administrator, loads the store catalog and then
compares the schema (with the optional triggers) to the migrated one.

## 9. RC3: MariaDB 10.11, permissions and the update from RC2

- **MariaDB 10.11.** The RC2 `install.sql` stopped on the hosting's MariaDB
  10.11 with error 1901: nine foreign keys used `ON UPDATE CASCADE` on columns
  that a CHECK constraint or a generated column also uses. They now use
  `ON UPDATE RESTRICT` in `database.sql`, the migrations and `install.sql`;
  migration 015 converts older databases. Details and the test evidence:
  [DATABASE_DESIGN.md](DATABASE_DESIGN.md#mariadb-1011-compatibility-rc3-migration-015).
- **SSH and the database.** On the hosting an SSH session cannot reach the
  database or the internet, but scheduled tasks can (reported by the site
  owner). The guide therefore does file work over SSH and runs commands that
  need the database as one-off scheduled tasks whose output goes to a private
  file in `var/`, deleted after reading.
- **Permissions.** `set-permissions.sh` (POSIX sh, no database) shows what it
  would change, and with `--apply` sets files 0644, private folders 0750,
  public folders 0755, `config/settings.php` 0600 and `var/` 0700, for the
  package's own files only. It never uses 0777, never runs `chown`, never
  follows a link and first writes `restore-permissions.sh`. It was tested with
  Git for Windows' sh on an NTFS disk, where file modes cannot be observed, so
  check the result with `ls -l` on the hosting.
- **Scheduled task.** One dispatcher, `*/5 * * * *`,
  `php /workspace/dammaanad/cli/cron.php`. The tests run it with `--dry-run`;
  no task was created or activated anywhere.
- **Update from RC2.** `Dammaanad-Electronics-RC2-to-RC3-Update.zip` holds only
  the server files that differ from the RC2 deployment package, with a
  manifest, checksums, the backup list, the update order, rollback and cache
  refresh: [deploy/UPDATE-RC2-TO-RC3.md](../deploy/UPDATE-RC2-TO-RC3.md). It needs
  no SQL. Its procedure was tested on a copy of the RC2 hosting layout with a
  database created by the site owner's script on a separate MariaDB 10.11.14
  server, including the rollback; never on the hosting.
- **Caching.** CSS, JavaScript, JSON and SVG files are sent with
  `Cache-Control: no-cache` (`web/.htaccess`), because the modules import each
  other without version numbers: browsers revalidate them on every visit, so
  after an update they load the new modules instead of mixing cached old ones
  with new ones (unchanged files are answered with a short 304).
