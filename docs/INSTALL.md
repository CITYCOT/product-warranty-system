# Installing Dammaanad Electronics locally (XAMPP)

This guide is for course reviewers who want to run the shop and the warranty
system on their own Windows computer with XAMPP. For the hosted
demonstration, follow [deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md)
instead. After installation, see [USER_MANUAL.md](USER_MANUAL.md) and
[ADMIN_GUIDE.md](ADMIN_GUIDE.md).

> **Database safety.** Use a **new, empty database with a name you choose**,
> for example `dammaanad_review`. Do not use `dammaanad_db` or
> `dammaanad_test`: they are protected names in this project. Do not use
> `test` or any name ending in `_test` either: the automated tests empty and
> rebuild those (section 10).

The commands below are for the Windows Command Prompt (`cmd.exe`), run in the
project folder (`cd C:\xampp\htdocs\lab3`). `php` means
`C:\xampp\php\php.exe` and `mysql` means `C:\xampp\mysql\bin\mysql.exe`.

## 1. Requirements

| Item | Requirement |
| --- | --- |
| PHP | 8.2 or newer, with `pdo_mysql`, `json`, sessions and `openssl`; `mbstring` recommended |
| PHP `gd` | Needed to upload product photos on the Store catalog screen |
| Database | MariaDB 10.4+ (tested on 10.4.32 as in XAMPP and on 10.11.14) or MySQL 8, utf8mb4 |
| Web server | Apache 2.4 with `mod_rewrite` and `.htaccess` overrides allowed for the project (`AllowOverride All`) |
| Composer | Optional for using the site (captured emails need no extra package). Needed for real SMTP email, for building the deployment package and for the automated tests |
| Browser | A current Microsoft Edge or Mozilla Firefox |

Check the PHP modules with `php -m`. If `gd` is missing, enable
`extension=gd` in `C:\xampp\php\php.ini` and restart Apache.

## 2. Get the code

1. Clone the repository into the XAMPP web folder, as `lab3`:

   ```text
   cd C:\xampp\htdocs
   git clone <repository URL> lab3
   ```

   The default settings expect the folder name `lab3`
   (`APP_BASE_PATH=/lab3`, `APP_PUBLIC_URL=http://localhost/lab3`). With
   another folder name, set both settings to match (section 5).
2. Optional: in the project folder, run `composer install`. It creates the
   `vendor/` folder (not in Git) with PHPMailer.

Only `web/` and `api/` are served to browsers. The `.htaccess` file in the
project root refuses everything else (database scripts, tests, CLI tools,
documentation, configuration). This only works when Apache allows
`.htaccess` overrides for the folder.

## 3. Create an empty database

Start Apache and MySQL in the XAMPP Control Panel. Then either:

- phpMyAdmin (`http://localhost/phpmyadmin`): **New**, type your database
  name, choose the collation `utf8mb4_unicode_ci`, **Create**; or
- the command line:

  ```text
  mysql -u root -e "CREATE DATABASE dammaanad_review CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
  ```

The rest of this guide uses `dammaanad_review` as the example name.

## 4. Create the tables

> **Do not import `database/database.sql` or `database/seed.sql` as they
> are.** `database.sql` begins with `CREATE DATABASE IF NOT EXISTS
> dammaanad_db` and `USE dammaanad_db;`, and `seed.sql` also contains
> `USE dammaanad_db;`. Imported unchanged, they would work on `dammaanad_db`,
> not on your database. See the README sections "XAMPP database setup" and
> "Existing database safety". `database.sql` also creates no roles, and the
> application needs them.

Choose one of the two ways below. Both give the same tables (migrations
001 to 015) and the four roles.

### Option A: an edited copy of `database.sql`

1. Copy `database\database.sql` to a folder **outside the project**, for
   example `C:\dammaanad-setup\schema.sql`.
2. Open the copy in a text editor and delete, near the top:
   - the statement `CREATE DATABASE IF NOT EXISTS dammaanad_db` (three lines,
     ending with `;`);
   - the line `USE dammaanad_db;`.
3. Save the copy. Make sure the words `dammaanad_db` no longer appear in it.
4. Import the copy into **your** database, then the roles from
   `deploy\reference_data.sql` (four `INSERT IGNORE` rows, no `USE`
   statement):

   ```text
   mysql -u root dammaanad_review < C:\dammaanad-setup\schema.sql
   mysql -u root dammaanad_review < deploy\reference_data.sql
   ```

   In phpMyAdmin: click your database first, then **Import**, once for each
   file.

The copy includes the optional IMEI triggers of migration 010. Locally the
`root` account normally has the `TRIGGER` privilege they need.

### Option B: the deployment package's `install.sql`

This is the SQL the hosting installation uses: `database.sql` without the
`CREATE DATABASE`/`USE` lines and the triggers, plus the roles. It needs
`composer install` (section 2).

1. Create a folder outside the project, for example `C:\dammaanad-setup`.
2. Build the package (the output must be outside the project folder):

   ```text
   php -d extension=zip deploy\build_package.php C:\dammaanad-setup\Dammaanad-Deployment.zip
   ```

3. Extract the ZIP. Import
   `Dammaanad-Electronics-Deployment\private\database\install.sql` into your
   database, as in Option A step 4.
4. Optional: `install-triggers.sql` from the same folder adds the IMEI
   triggers. Read its header first and run its section A before the rest.

Without the triggers, the application still refuses duplicate IMEIs for
everything entered through it.

## 5. Point the application at your database

Create the private settings file `config\settings.php` in the project root
(the folder that also holds `api\` and `cli\`):

```php
<?php
return [
    'DB_NAME' => 'dammaanad_review',
    'MAIL_CAPTURE_DIR' => 'C:\\dammaanad-mail',
];
```

- The file is not in Git (`.gitignore`) and the web server refuses it.
- Real environment variables win over the file. If a `DB_NAME` variable is
  set on your system, it is used instead.
- `MAIL_CAPTURE_DIR`: locally, emails are not sent but written to this folder
  as `.eml` files (with an `.html` preview). It must be outside the project
  and outside `C:\xampp\htdocs`; it is created when the first email is
  written. Without the setting, a `dammaanad-mail` folder in the system
  temporary folder is used.
- Other settings (database user and password, reservation hours, return
  window and more) are listed in [ADMIN_GUIDE.md](ADMIN_GUIDE.md), section 12.

Then check the configuration and the database:

```text
php cli\check_config.php --db
```

It prints `READY` or `NOT READY` with the reasons, never passwords. The API
health check is `http://localhost/lab3/api/v1/health`; it should report the
API and the database as available.

## 6. Create the first administrator

```text
php cli\create_admin.php --email=admin@example.test --name="Review Administrator"
```

The temporary password is printed **once**: note it. At the first sign-in
the system asks for a new password. The tool refuses once an active
administrator exists.

## 7. Load the demonstration catalog (optional)

```text
php cli\catalog_seed.php store
php cli\catalog_seed.php store --apply
```

The first command only lists what would be created; the second writes it:
the 47 published demonstration models with demonstration prices, synthetic
stock units (test-range IMEIs), three labelled demo delivery zones, and the
licensed product photos from `database\catalog\images\` when that folder is
present. Running it again creates nothing twice. Without it the shop is
empty until a manager or administrator adds products.

`create_admin.php` and `catalog_seed.php` read the same settings as the
website. They refuse `dammaanad_db` and `dammaanad_test` unless
`--confirm-database` repeats the exact name; with your own database this
option is not needed.

## 8. Open the application

| What | Address |
| --- | --- |
| Shop (opens in Somali; **EN** switches to English) | `http://localhost/lab3/web/` |
| Staff and administrator sign-in | `http://localhost/lab3/web/?page=login` |
| Public warranty check | `http://localhost/lab3/web/?page=verify` |

Suggested first steps:

1. Sign in as the administrator and choose a new password.
2. **Users & roles** → **Create an account**: create a Manager and a Staff
   account. Each gets a temporary password, shown once.
3. In another browser (or a private window), open the shop and **Create an
   account** as a customer. Open the confirmation email from the
   `MAIL_CAPTURE_DIR` folder (the `.html` file opens in a browser) and follow
   its link.
4. Order as the customer, pay with a simulated method, and hand the order
   over as staff. The warranty then appears under **My devices**. The full
   flow is in [USER_MANUAL.md](USER_MANUAL.md).

Payments are simulated: locally `DEMO_PAYMENTS` is on by default.

## 9. Scheduled tasks (optional)

Locally nothing needs to be scheduled to try the system: unpaid orders are
also expired whenever orders or stock are viewed. Order status emails and
warranty reminders, however, are only produced when the commands run, for
example by hand:

```text
php cli\notifications.php run --dry-run
php cli\notifications.php run
php cli\orders.php expire --dry-run
```

Scheduling: [ADMIN_GUIDE.md](ADMIN_GUIDE.md), section 11. Note that
`cli\notifications.php` and `cli\maintenance.php` have no protected-database
check: run them only when `DB_NAME` names your own database.

## 10. Running the automated tests

The tests never use your review database. They work only on a disposable
database named **`test`** (or one ending in `_test`, set with
`TEST_DB_NAME`). They refuse `dammaanad_db` and `dammaanad_test` outright,
ignore `config\settings.php`, and **drop and recreate the Dammaanad tables**
in the test database. Keep nothing in it.

Before the first run:

1. Make sure an empty database named `test` exists. The scripts connect to it
   but do not create it:

   ```text
   mysql -u root -e "CREATE DATABASE IF NOT EXISTS test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```

2. Run `composer install`: the API suite also builds and checks the
   deployment package, which needs `vendor/`.
3. The scripts use `C:\xampp\mysql\bin\mysql.exe` (another path: set
   `MYSQL_CLI`) and connect as `root` without a password (otherwise set
   `TEST_DB_USER` and `TEST_DB_PASS`).
4. With Git installed and the full history cloned, the migration test also
   loads the original Lab 05 schema from Git; otherwise that part is skipped.

| Command | What it tests |
| --- | --- |
| `php tests\run.php` | Business rules (part 1 needs no database; `SKIP_DB_TESTS=1` runs only part 1) |
| `php tests\api_integration.php` | The whole REST API over HTTP, including recovery and notifications, catalog and inventory, the shop and orders, deployment tools and the migrations |
| `php tests\e2e_replay.php` | The screens in headless Microsoft Edge, for every role, both languages and both themes |
| `php tests\e2e_replay.php phase6c` | Only some groups (comma-separated), for example the shop and order journey |
| `php tests\postman_replay.php` | The Postman collection in `postman\` |
| `php tests\data_audit.php` | The data-integrity audit |
| `php tests\keyboard_check.php` | Keyboard and screen-reader structure checks in Edge |
| `php tests\print_check.php` | Printed pages and PDF output in Edge |

Browser tests in Firefox instead of Edge:

```text
set E2E_BROWSER=firefox
php tests\e2e_replay.php
```

In PowerShell, write `$env:E2E_BROWSER = "firefox"` instead of the `set`
line. If a browser is installed elsewhere, set `EDGE_PATH` or
`FIREFOX_PATH`. `php tests\e2e_replay.php --serve` keeps a test server
running for manual checks (Ctrl+C stops it and removes the test tables).

The test results recorded for each phase are in [README.md](../README.md)
and [API_TESTS.md](API_TESTS.md).

## 11. Troubleshooting

| Symptom | Likely cause and fix |
| --- | --- |
| "Refusing to use the protected database dammaanad_db" | `DB_NAME` is not set to your database. Check `config\settings.php` and any `DB_NAME` environment variable |
| "The database has no administrator role" | The roles were not imported: import `deploy\reference_data.sql` (Option A) or use `install.sql` (Option B) |
| "An active administrator already exists" | Sign in with that account and create further accounts in **Users & roles** |
| Health check answers 503, database unavailable | MySQL is not running, or the `DB_*` settings are wrong |
| A screen answers 503 `MIGRATION_REQUIRED` | Some tables are missing; run `php cli\check_config.php --db` and repeat section 4 on an empty database |
| Registration answers "Registration is not available right now" | Email is misconfigured, usually `MAIL_CAPTURE_DIR` inside the project or the web folder; `check_config` shows an "Email:" message |
| Photo upload answers 503 `IMAGE_PROCESSING_UNAVAILABLE` | Enable the `gd` extension (section 1) |
| Every page answers 403 or 404 | Apache does not allow `.htaccess` overrides or `mod_rewrite` is off. The API fallback address is `http://localhost/lab3/api/index.php?route=health` |
| No confirmation email | Look in the `MAIL_CAPTURE_DIR` folder; nothing is sent to a real mailbox locally |
