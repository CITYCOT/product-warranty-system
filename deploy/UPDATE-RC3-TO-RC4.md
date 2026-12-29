# Dammaanad Electronics: updating the live site from RC3 to RC4

This update corrects the product photos, simplifies the account menu, moves
the password change to *Settings* and makes the light theme the default. It
holds **only the files that differ** from the RC3 deployment package. It
contains no settings, no database export, no customer records and no uploaded
photos of the store.

**The database schema does not change, and no SQL file is imported.** One
optional data step adds the new licensed photos to the existing products and
replaces the incorrect ThinkPad T14 photo (section 6). It is reversible with
the journal it writes.

Nothing in this package was uploaded or run on the hosting. These are the
steps for the person who updates the site. File steps work in an SSH session;
the photo step needs the database, so it runs as a one-off scheduled task
(see *Commands that need the database* in `DEPLOY-LXI.md`).

## 1. What RC4 changes

- **Product photos everywhere.** The photo of each product now appears in the cart, checkout, orders, *My devices*, warranties, claims, repairs, replacements, the dashboards, the point of sale and the staff product and catalogue screens, not only in the shop. Photos are shown whole (never stretched or cut off), in light and dark mode. A product without a photo shows the drawing for its type, labelled as a placeholder.
- **Three more licensed photos:** Samsung Galaxy S23, MacBook Air 13-inch M4 and MacBook Pro 14-inch (2021) with M1 Pro (its underside, from the owner's unboxing video, which names the chip).
- **ThinkPad T14 photo replaced.** The RC3 photo shows the T14 Gen 2 AMD; the store sells the T14 Gen 2 (Intel). The new photo shows the Intel model (the photographed unit has a Nordic keyboard; the catalogue states no keyboard layout).
- 35 of the 47 models now have a photo; the other 12 are listed in `database/catalog/images/manifest.json` (no photo of exactly these models with suitable rights was found).
- **Account menu:** initials, full name and role, then *My profile*, *Settings* and *Sign out*. The separate *Change password* entry is gone.
- **Settings > Security > Change password:** current password, new password, confirmation and *Update password*. *My profile* keeps the personal details and links to it. The mandatory change after an administrator reset works as before.
- **Light theme by default** for every new visitor and new account, whatever the device's own setting. Dark mode is chosen with the moon button or in *Settings* and is remembered.
- The API answers carry the product photo (`image`) on warranty, claim, repair, replacement, product, unit and order list records. Nothing was removed or renamed, so the RC3 pages keep working with the RC4 server code (section 4).
- New tool `cli/catalog_images.php` (section 6).

The exact list, with checksums, is in `MANIFEST.txt` (`MANIFEST.json` for tools).

## 2. Database

- **Do not import** `database/install.sql`. It is only the stored copy for new installations, and it is the same as in RC3.
- No migration is needed: the dashboard still lists the same fifteen database updates.
- The only database change is optional: section 6 adds four rows to `product_images` (Galaxy S23, MacBook Air M4, MacBook Pro M1 Pro and the new ThinkPad T14 photo), copies their eight WebP files into `web/uploads/products/`, and removes the one row of the RC3 ThinkPad T14 photo. It changes no product, variant, unit, price, order, customer or setting. It removes only photos the project itself shipped and later withdrew (`withdrawn` in `manifest.json`, recognised by their exact stored file names), never a photo the store uploaded; their files stay in the folder. A new photo becomes the main photo only for a product that has none left.

## 3. Before you start

Choose a quiet moment. The file steps take a few minutes.

1. Upload this ZIP to `/workspace` (not inside `public_html`) and unpack it there, so that `/workspace/Dammaanad-Electronics-RC3-to-RC4-Update/MANIFEST.txt` exists. Without `unzip` on the server, unpack it on your computer and upload the folder.
2. Check that it arrived intact. No output means every file is correct:

   ```sh
   cd /workspace/Dammaanad-Electronics-RC3-to-RC4-Update && sha256sum -c SHA256SUMS.txt --quiet
   ```

3. **Back up the files this update replaces**, and the product photo folder. The backups stay outside `public_html`, readable only by you:

   ```sh
   cd /workspace
   (umask 077 && tar -czf /workspace/rc3-files-backup.tar.gz -T Dammaanad-Electronics-RC3-to-RC4-Update/backup-list.txt)
   tar -tzf /workspace/rc3-files-backup.tar.gz | wc -l
   (umask 077 && tar -czf /workspace/rc3-photos-backup.tar.gz public_html/web/uploads/products)
   ```

   The first count must equal the number of lines in `backup-list.txt`. Your settings (`config/settings.php`) are not replaced by this update, so they are not in this backup.
4. **Export the database** in phpMyAdmin (*Export*, *Quick*, *SQL*) and keep the file on your own computer, never in `public_html`.

## 4. Update order

Copy the private files first, then the public files. The RC4 server code also
works with the RC3 pages, so the site keeps working between the two steps.

```sh
cd /workspace/Dammaanad-Electronics-RC3-to-RC4-Update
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

From the update folder (it needs no database):

```sh
cd /workspace/Dammaanad-Electronics-RC3-to-RC4-Update
sh set-permissions.sh            # lists what would change, changes nothing
sh set-permissions.sh --apply    # files 0644, private folders 0750, public folders 0755,
                                 # config/settings.php 0600, var/ 0700
```

It only touches the files listed in this update's `SHA256SUMS.txt`, the folders
that hold them, `config/settings.php`, `var/` and the product photo folder. It
never uses 0777 and never changes the owner. It writes `restore-permissions.sh`,
which puts back the previous modes.

## 6. The photo step (one-off scheduled tasks)

Run each command below as a **one-off scheduled task** (see `DEPLOY-LXI.md`,
*Commands that need the database*: a minute when the dispatcher does not run,
such as `17 * * * *`; delete the task when the minute has passed; read
`var/one-off.txt` over SSH, then delete it).

1. **Status** (changes nothing):

   ```sh
   php /workspace/dammaanad/cli/catalog_images.php status > /workspace/dammaanad/var/one-off.txt 2>&1
   ```

   Expect `toAdd 4`, `toRetire ["LT-LEN-T14"]` and `productMissing []`. `productsWithoutPhoto` lists fifteen models: the twelve without a licensed photo and the three that are about to get one (Galaxy S23, MacBook Air M4, MacBook Pro M1 Pro), plus any product the store created itself without a photo. If `toRetire` is `[]`, the store has already removed or replaced the RC3 T14 photo itself; that is fine.

2. **Preview** (changes nothing):

   ```sh
   php /workspace/dammaanad/cli/catalog_images.php add > /workspace/dammaanad/var/one-off.txt 2>&1
   ```

   Expect `applied false`, the four SKUs `LT-LEN-T14`, `PH-SAM-S23`, `LT-APL-MBA-M4` and `LT-APL-MBP-M1PRO` under `add` (in any order), `LT-LEN-T14` under `retire`, and every other photo under `skipped` as "already stored".

3. **Add** (writes the journal first, then keeps the change):

   ```sh
   php /workspace/dammaanad/cli/catalog_images.php add --apply --journal=/workspace/dammaanad/var/rc4-photos-journal.json > /workspace/dammaanad/var/one-off.txt 2>&1
   ```

   Expect `applied true`, `added 4`, `retired 1`, `promoted 0` and the journal path. The new T14 photo takes the place of the old one as the main photo; a photo the store uploaded itself for one of these models is kept and stays the main photo if it is one. Keep `var/rc4-photos-journal.json` with your backups: the rollback needs it. A second *status* shows `toAdd 0`, `toRetire []` and the twelve models without a photo; running *add* again changes nothing.

If the shop's database is named `dammaanad_db` (see `DB_NAME` in `config/settings.php`), the tool refuses it unless the command repeats the name: add `--confirm-database=dammaanad_db`. It never needs any other option.

## 7. Cache refresh

- Reload the shop with **Ctrl+F5** (on a phone: close the tab and open the site again). CSS and JavaScript are sent with `Cache-Control: no-cache` since RC3, so browsers load the new files.
- If the hosting control panel offers a cache (for example LiteSpeed Cache), purge it.

## 8. Check the site

- In a private browser window: `https://dammaanad.lxi.be/` opens **light**, even on a device set to dark mode. The moon button turns it dark at once; the choice survives a refresh.
- The Galaxy S23, MacBook Air M4 and MacBook Pro M1 Pro pages show their photos; the ThinkPad T14 page shows the T14 with an Intel Core sticker and a blurred screen (not the old photo with a "Back To School" web page on the screen and books beside it). A model without a photo, such as the Redmi Note 13, shows the drawing with the "placeholder" text.
- Sign in: the account menu shows *My profile*, *Settings* and *Sign out* (Somali: *Xogtayda*, *Dejinta*, *Ka bax*). *Settings* > *Security* has the password form.
- As a customer with an order, or as staff: the order, warranty and claim screens show the product photos.
- After five minutes, `ls -l /workspace/dammaanad/var/dammaanad-cron-state.json` shows a recent time: the scheduled task still runs.

## 9. Rollback

Undo the photo step **first**, while the RC4 tool is still installed:

1. As a one-off scheduled task, preview and then apply:

   ```sh
   php /workspace/dammaanad/cli/catalog_images.php rollback --journal=/workspace/dammaanad/var/rc4-photos-journal.json > /workspace/dammaanad/var/one-off.txt 2>&1
   php /workspace/dammaanad/cli/catalog_images.php rollback --journal=/workspace/dammaanad/var/rc4-photos-journal.json --apply > /workspace/dammaanad/var/one-off.txt 2>&1
   ```

   It removes exactly the four rows the journal lists (after checking that each is still the row that was added) and the eight files it copied, and puts the RC3 ThinkPad T14 photo row back with its id and values (its files never left the folder). A photo the store uploaded afterwards for one of these models is kept; if the store has made another T14 photo the main photo since, that choice is kept too and `restoredNotPrimary` names the T14.

2. Then the files, from `/workspace`:

   ```sh
   cd /workspace
   tar -xzf rc3-files-backup.tar.gz                  # puts back every replaced file
   while IFS= read -r f; do rm -f -- "/workspace/$f"; done < Dammaanad-Electronics-RC3-to-RC4-Update/added-files.txt
   sh Dammaanad-Electronics-RC3-to-RC4-Update/restore-permissions.sh   # only if step 5 was applied
   ```

3. Reload the shop with Ctrl+F5.

Only if the photo rollback cannot run: restore the database export from step 3.4 in phpMyAdmin and the photo folder with `tar -xzf rc3-photos-backup.tar.gz` (from `/workspace`). This also undoes everything recorded since the export, so it is the last resort.

When everything works, delete the update folder and, after a few days, the
backups: `rm -r /workspace/Dammaanad-Electronics-RC3-to-RC4-Update /workspace/rc3-files-backup.tar.gz /workspace/rc3-photos-backup.tar.gz`.
Keep the journal for as long as you might want to undo the photo step.

## 10. Not included, on purpose

- `config/settings.php`, passwords, tokens and every other private setting.
- Database exports, customer records, orders and accounts.
- Photos uploaded by the store (`web/uploads/products/`); the new photos come from `database/catalog/images/` and are copied by the tool in section 6.
- Logs, sessions, lock and state files (`var/`), test accounts and temporary passwords.
- Any SQL that resets, drops or overwrites data.
