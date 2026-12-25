# Dammaanad Electronics: updating the live site from RC2 to RC3

This update changes the look of the shop and fixes small details. It holds
**only the files that differ** from the RC2 deployment package. It contains no
settings, no database data, no customer records and no uploaded photos, and
it needs **no change to the database**.

Nothing in this package was uploaded or run on the hosting. These are the
steps for the person who updates the site. Every step works in an SSH session:
none of them needs the database.

## 1. What RC3 changes

- New logo (shield with a D and a check mark) in the shop, the sign-in page, the staff workspace, the browser tab icon and the email header.
- New shop footer: logo with device artwork, columns for the shop, help and contact, the year, and a link to warranty verification. The contact details still come from *Store settings*.
- Small animations (footer, product cards, buttons, menus, dialogs). They stop for visitors who ask their device for less motion, and there is a pause button in the footer.
- A floating WhatsApp button. It appears only when a valid WhatsApp number is saved in *Store settings*, and it opens WhatsApp with a greeting the visitor can edit. Nothing is sent automatically.
- Somali labels: *Hubi dammaanadda*, *Isdiiwaangeli*, *Laabtoobyada*, *Qiimo-dhimis*, *Nala soo xiriir* and others.
- A WhatsApp number must now have 8 to 15 digits and must not start with 0 (a local number such as 061… needs the country code: 25261…).
- CSS and JavaScript files are sent with `Cache-Control: no-cache`, so browsers check for a newer version on every visit (see step 7).
- The stored copy of `database/install.sql` now has the MariaDB 10.11 correction (for new installations only).

The exact list, with checksums, is in `MANIFEST.txt` (`MANIFEST.json` for tools).

## 2. Database: no SQL to run

The live database was created with `install-RC2-MariaDB-10.11-v2.sql`. Its nine
corrected foreign keys already use `ON UPDATE RESTRICT`, exactly like the RC3
`install.sql`. The two scripts give the same schema; this was checked on a
separate MariaDB 10.11.14 test server, never on the live database.

- **Do not import** `database/install.sql`. It is only the stored copy for new installations.
- Migration `015_foreign_key_update_restrict.sql` (in the source code) exists for databases created on MariaDB 10.4 from the original RC2 script. On the live database it would change nothing, so it is not part of this update.
- After the update, the administrator dashboard lists *Database compatibility (MariaDB 10.11)* as *Installed*. That status is only read from the database.

To confirm it yourself without changing anything, run this read-only query in phpMyAdmin with the shop's database selected. All nine rows must show `RESTRICT` in both columns:

```sql
SELECT table_name, constraint_name, update_rule, delete_rule
FROM information_schema.referential_constraints
WHERE constraint_schema = DATABASE()
  AND constraint_name IN ('fk_products_brand', 'fk_products_category', 'fk_product_images_product',
    'fk_replacements_decider', 'fk_replacements_item', 'fk_order_item_units_unit',
    'fk_demo_payments_order', 'fk_link_review_customer', 'fk_returns_unit');
```

## 3. Before you start

Choose a quiet moment. The update takes a few minutes; visitors may see a mix
of old and new design while files are being replaced.

1. Upload this ZIP to `/workspace` (not inside `public_html`) and unpack it there, so that `/workspace/Dammaanad-Electronics-RC2-to-RC3-Update/MANIFEST.txt` exists. Without `unzip` on the server, unpack it on your computer and upload the folder.
2. Check that it arrived intact. No output means every file is correct:

   ```sh
   cd /workspace/Dammaanad-Electronics-RC2-to-RC3-Update && sha256sum -c SHA256SUMS.txt --quiet
   ```

3. **Back up the files this update replaces.** The backup stays outside `public_html`, readable only by you:

   ```sh
   cd /workspace
   (umask 077 && tar -czf /workspace/rc2-files-backup.tar.gz -T Dammaanad-Electronics-RC2-to-RC3-Update/backup-list.txt)
   tar -tzf /workspace/rc2-files-backup.tar.gz | wc -l
   ```

   The parentheses keep `umask 077` for the backup only: files copied in step 4 keep normal modes.

   The count must equal the number of lines in `backup-list.txt`. Your settings (`config/settings.php`) and uploaded photos are not replaced by this update, so they are not in this backup.
4. Recommended, even though the database does not change: export the database in phpMyAdmin (*Export*, *Quick*, *SQL*) and keep the file on your own computer, never in `public_html`.

## 4. Update order

Copy the private files first, then the public files. The RC3 server code also
works with the RC2 pages, so the site keeps working between the two steps.

```sh
cd /workspace/Dammaanad-Electronics-RC2-to-RC3-Update
cp -R private/. /workspace/dammaanad/
cp -R public_html/. /workspace/public_html/
```

`cp` only adds or replaces the files of this update. It never deletes a file,
so `config/settings.php`, `var/` and `web/uploads/products/` stay as they are.

With a file manager or SFTP instead: upload the *contents* of `private/` into
`/workspace/dammaanad` and the *contents* of `public_html/` into
`/workspace/public_html`, and allow replacing existing files.

Files to remove: `remove-files.txt` lists them. It is empty for this update.

## 5. Permissions

Some upload tools leave files at mode 0666. Check and correct the modes of the
updated files (from the update folder; it needs no database):

```sh
cd /workspace/Dammaanad-Electronics-RC2-to-RC3-Update
sh set-permissions.sh            # lists what would change, changes nothing
sh set-permissions.sh --apply    # sets: files 0644, private folders 0750, public folders 0755,
                                 # config/settings.php 0600, var/ 0700
```

It only touches the files listed in this update's `SHA256SUMS.txt`, the folders
that hold them, `config/settings.php`, `var/` and the product photo folder.
It never uses 0777, never changes the owner and never works on other folders.
It writes `restore-permissions.sh`, which puts back the previous modes.
After `--apply`, open the shop once (step 8). If it cannot read its settings,
run `sh restore-permissions.sh` and ask the provider which user PHP runs as.

## 6. Scheduled task

No change. Keep the one existing task (`*/5 * * * *`, `php /workspace/dammaanad/cli/cron.php`).
Do not create a second one.

## 7. Cache refresh

- Reload the shop with **Ctrl+F5** (on a phone: close the tab and open the site again).
- Browsers that visited the site in the last few hours may still use the RC2 CSS and JavaScript once. If the shop then looks unstyled, or shows only the plain links without the product list, reload once more. From now on, browsers check for new versions on every visit.
- If the hosting control panel offers a cache (for example LiteSpeed Cache), purge it.

## 8. Check the site

- `https://dammaanad.lxi.be/` opens in Somali with the new logo and footer. Switch to English, and between light and dark mode.
- The footer shows the contact details from *Store settings* and the current year. *Hubi dammaanadda* opens warranty verification.
- With a WhatsApp number in *Store settings*, the green WhatsApp button appears at the bottom right. It opens WhatsApp with the greeting, and on a product page with the product name and link. Without a valid number it does not appear.
- Sign in as administrator: the staff workspace shows the new logo, and the dashboard lists all fifteen database updates as *Installed*.
- Register or reset a password with an address you can read: the email arrives with the new header.
- After five minutes, `ls -l /workspace/dammaanad/var/dammaanad-cron-state.json` shows a recent time: the scheduled task still runs.

## 9. Rollback

From `/workspace`:

```sh
cd /workspace
tar -xzf rc2-files-backup.tar.gz                  # puts back every replaced file
while IFS= read -r f; do rm -f -- "/workspace/$f"; done < Dammaanad-Electronics-RC2-to-RC3-Update/added-files.txt
sh Dammaanad-Electronics-RC2-to-RC3-Update/restore-permissions.sh   # only if step 5 was applied
```

Then reload the shop with Ctrl+F5. The database needs nothing, because the update did not change it.

When everything works, delete the update folder and, after a few days, the
backup: `rm -r /workspace/Dammaanad-Electronics-RC2-to-RC3-Update /workspace/rc2-files-backup.tar.gz`.

## 10. Not included, on purpose

- `config/settings.php`, passwords, tokens and every other private setting.
- Database exports, customer records, orders and accounts.
- Uploaded product photos (`web/uploads/products/`).
- Logs, sessions, lock and state files (`var/`), test accounts and temporary passwords.
- Any SQL that resets, drops or overwrites data.
