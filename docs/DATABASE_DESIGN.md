# Dammaanad Database Design

## Status and conventions

The script [`../database/database.sql`](../database/database.sql) creates
`dammaanad_db` for a fresh install without dropping existing databases or
tables; it includes migrations 001–015 (with the optional IMEI registry of
migration 010). Existing databases are upgraded with
the additive scripts in [`../database/migrations/`](../database/migrations/)
(see [Migrations](#migrations)). Lab 06 Phase 2 tests run against a
disposable `test` database only. It targets
MariaDB/MySQL using InnoDB and utf8mb4. It was tested on MariaDB 10.4.32
(XAMPP) and, separately, on MariaDB 10.11.14 (see
[MariaDB 10.11 compatibility](#mariadb-1011-compatibility-rc3-migration-015));
other engine versions remain to be verified. `BIGINT UNSIGNED` identifiers are
auto-incrementing unless noted. Timestamps use server-local `DATETIME`;
production timezone policy remains to be agreed.

The schema stores expiry inputs/result but deliberately does not store a
mutable warranty status. Status must be derived by the API using an approved
date-boundary rule. The globally unique IMEI/serial constraints are
provisional and require confirmation of OQ-04. Illustrative seed durations
do not establish coverage policy.

## Tables and columns

`PK` means primary key, `FK` foreign key, `UQ` unique constraint, and `NN`
not null. Defaults are stated where not otherwise implied by the SQL.

### `roles`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `name` | VARCHAR(32) | NN, UQ; proposed role key |
| `description` | VARCHAR(255) | nullable |
| `created_at` | DATETIME | NN, default current timestamp |

Seeded proposal roles: administrator, manager, staff, customer.

### `users`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `role_id` | BIGINT UNSIGNED | nullable, FK → `roles.id`, update cascade/delete restrict; null means no assigned role |
| `full_name` | VARCHAR(160) | NN |
| `email` | VARCHAR(254) | NN, UQ |
| `password_hash` | VARCHAR(255) | NN; adaptive password hash only |
| `is_active` | TINYINT(1) | NN, default 1, CHECK 0 or 1 |
| `password_change_required` | TINYINT(1) | NN, default 0, CHECK 0 or 1; set after an administrator creates the account or resets its password, cleared when the user changes it (migration 002) |
| `created_at` | DATETIME | NN, default current timestamp |
| `updated_at` | DATETIME | NN, automatic update timestamp |

`users.email` is the **sign-in email**. `customers.email` is the customer's
**contact email**; the two may differ. A null `role_id` means the account
cannot sign in (`403 ACCOUNT_ROLE_REQUIRED`).

`role_id` is indexed with `is_active`; user email is indexed by its unique
constraint.

### `customers`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `user_id` | BIGINT UNSIGNED | nullable, UQ, FK → `users.id`, update cascade/delete set null |
| `full_name` | VARCHAR(160) | NN |
| `phone` | VARCHAR(32) | nullable; non-unique lookup index |
| `email` | VARCHAR(254) | nullable; lookup index |
| `created_at` | DATETIME | NN, default current timestamp |
| `updated_at` | DATETIME | NN, automatic update timestamp |

The optional unique `user_id` permits one login account per customer profile
while allowing staff-entered profiles without a login. Phone is intentionally
not unique because no customer-phone uniqueness rule was supplied.

### `products`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `sku` | VARCHAR(64) | NN, UQ |
| `brand` | VARCHAR(100) | NN |
| `model` | VARCHAR(120) | NN |
| `category` | VARCHAR(80) | NN |
| `description` | VARCHAR(500) | nullable |
| `created_at` | DATETIME | NN, default current timestamp |
| `updated_at` | DATETIME | NN, automatic update timestamp |

Indexes support brand/model and category queries.

### `product_items`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `product_id` | BIGINT UNSIGNED | NN, FK → `products.id`, update cascade/delete restrict |
| `serial_number` | VARCHAR(100) | nullable, globally UQ in this proposal |
| `imei` | CHAR(15) | nullable, globally UQ; CHECK digits only when present |
| `created_at` | DATETIME | NN, default current timestamp |

CHECK requires at least one of serial number or IMEI. Either or both can be
stored. The global uniqueness scope is a provisional resolution of OQ-04,
not a confirmed requirement; confirm product applicability and whether the
scope should be retailer-wide or otherwise before release.

### `warranties`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `customer_id` | BIGINT UNSIGNED | NN, FK → `customers.id`, update cascade/delete restrict |
| `product_item_id` | BIGINT UNSIGNED | NN, FK → `product_items.id`, update cascade/delete restrict |
| `registered_by` | BIGINT UNSIGNED | NN, FK → `users.id`, update cascade/delete restrict |
| `purchase_date` | DATE | nullable |
| `coverage_start` | DATE | NN |
| `coverage_duration_days` | SMALLINT UNSIGNED | NN, CHECK > 0 |
| `expires_on` | DATE | NN, CHECK >= `coverage_start` |
| `receipt_reference` | VARCHAR(120) | nullable; reference only, not a stored receipt |
| `qr_token_hash` | CHAR(64) | NN, UQ; hash of opaque random token |
| `revoked_at` | DATETIME | nullable; non-null means revoked |
| `transferred_from_warranty_id` | BIGINT UNSIGNED | nullable, UQ, FK → `warranties.id` (restrict); set on a warranty created by replacement finalization (migration 001) |
| `transferred_at` | DATETIME | nullable, indexed; set on the original warranty when its coverage moved to a replacement unit (migration 001) |
| `created_at` | DATETIME | NN, default current timestamp |
| `updated_at` | DATETIME | NN, automatic update timestamp |

The customer, item, expiry, revocation, and registrar columns are indexed as
shown in the schema. Warranty status is computed, not stored, in this order:
`revoked` if `revoked_at` is set; `transferred` if `transferred_at` is set;
otherwise `active` or `expired` by the inclusive date boundary
(`expires_on` is the last covered day). The API must calculate `expires_on` from approved policy inputs.

### `claims`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `warranty_id` | BIGINT UNSIGNED | NN, FK → `warranties.id`, update cascade/delete restrict |
| `submitted_by` | BIGINT UNSIGNED | nullable, FK → `users.id`, update cascade/delete set null |
| `description` | TEXT | NN |
| `status` | ENUM | NN; submitted, approved, rejected, in_repair, resolved, closed; default submitted |
| `created_at` | DATETIME | NN, default current timestamp |
| `updated_at` | DATETIME | NN, automatic update timestamp |

The API verifies that a customer submits only against their own linked
customer profile. Indexes support warranty history and status/date queries.

### `claim_status_history` (additional table)

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `claim_id` | BIGINT UNSIGNED | NN, FK → `claims.id`, update cascade/delete restrict |
| `changed_by` | BIGINT UNSIGNED | nullable, FK → `users.id`, update cascade/delete set null |
| `previous_status` | ENUM | nullable for initial state; same states as `claims.status` |
| `new_status` | ENUM | NN; same states as `claims.status` |
| `reason` | TEXT | nullable |
| `changed_at` | DATETIME | NN, default current timestamp |

This table is justified by FR-11's requirement to retain claim status/decision
history. Its composite index supports chronological history retrieval.

### `repairs`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `claim_id` | BIGINT UNSIGNED | NN, FK → `claims.id`, update cascade/delete restrict |
| `created_by` | BIGINT UNSIGNED | NN, FK → `users.id`, update cascade/delete restrict |
| `status` | ENUM | NN; requested, in_progress, completed, cancelled; default requested |
| `opened_at` | DATETIME | NN, default current timestamp |
| `completed_at` | DATETIME | nullable; CHECK null or >= opened_at |
| `notes` | TEXT | nullable |
| `created_at` | DATETIME | NN, default current timestamp |
| `updated_at` | DATETIME | NN, automatic update timestamp |

### `replacements`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `claim_id` | BIGINT UNSIGNED | NN, FK → `claims.id`, update cascade/delete restrict |
| `requested_by` | BIGINT UNSIGNED | NN, FK → `users.id`, update cascade/delete restrict |
| `status` | ENUM | NN; pending, approved, rejected, finalized; default pending |
| `decision_by` | BIGINT UNSIGNED | nullable, FK → `users.id`, update cascade/delete restrict |
| `decision_at` | DATETIME | nullable |
| `decision_reason` | TEXT | nullable |
| `replacement_product_item_id` | BIGINT UNSIGNED | nullable, UQ (migration 001), FK → `product_items.id`, update cascade/delete restrict |
| `replacement_warranty_id` | BIGINT UNSIGNED | nullable, UQ, FK → `warranties.id`; the warranty created for the replacement unit (migration 001) |
| `finalized_at` | DATETIME | nullable |
| `approved_on` | DATE | nullable (migration 004); business date of the approval |
| `approval_expires_on` | DATE | nullable (migration 004); the original warranty's expiry on the approval day |
| `approval_remaining_days` | SMALLINT UNSIGNED | nullable (migration 004); coverage days left at approval, inclusive. The new unit receives exactly this many days from its issue day |
| `created_at` | DATETIME | NN, default current timestamp |
| `updated_at` | DATETIME | NN, automatic update timestamp |

CHECK constraints require a decision user/time for approved, rejected, and
finalized requests; pending requests must have neither. Finalized requests
must have a replacement item/time and all other states must have no
`finalized_at`. API authorization must verify the decision maker is a
manager and that finalization follows approval; cross-table role/state logic
is not enforceable with these simple CHECK constraints.

### `audit_logs`

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, auto increment |
| `actor_user_id` | BIGINT UNSIGNED | nullable, FK → `users.id`, update cascade/delete set null |
| `action` | VARCHAR(80) | NN |
| `entity_type` | VARCHAR(40) | NN |
| `entity_id` | BIGINT UNSIGNED | nullable; polymorphic reference, intentionally no FK |
| `occurred_at` | DATETIME | NN, default current timestamp |
| `ip_address` | VARCHAR(45) | nullable; IPv4/IPv6 text |
| `details` | TEXT | nullable (migration 004); small JSON object with the facts of the event, for example a replacement's coverage calculation. Never passwords, tokens or other secrets |

The polymorphic entity reference avoids a misleading foreign key spanning
multiple entity tables. Indexes support actor/time and entity/time audit
queries. Do not log passwords, raw QR tokens, or unnecessary customer data.
Migration 003 adds `idx_audit_action_ip_time (action, ip_address,
occurred_at)` for the rate-limit counts.

Audit actions added in Phase 2: `auth.login_failed`,
`auth.login_rejected_no_role`, `auth.reauth_failed`, `auth.password_changed`,
`profile.updated`, `profile.sign_in_email_changed`, `user.created`,
`user.updated`, `user.activated`, `user.deactivated`, `user.password_reset`,
`customer.account_linked`, `customer.account_unlinked`, `claim.resolved`,
`claim.closed`, `warranty.qr_reissued`, `warranty.transferred`,
`warranty.registered_by_transfer` and `qr.verification_failed` (no warranty
id, no token). The rate limits count these rows; no separate throttle table
exists.

Audit actions added in Phase 5C: `auth.recovery_requested` (entity id empty
when the address has no eligible account), `auth.password_recovered` (details
`{method: "recovery_link"}`), `auth.recovery_delivery_failed`,
`auth.reset_failed` (counted by the per-IP throttle), and the coverage facts
in `details` on `replacement.approved`, `replacement.finalized` and
`warranty.registered_by_transfer`.

### Phase 5C tables (migrations 005 and 006)

`users.preferred_language` CHAR(2) NOT NULL DEFAULT `en` sets the language of
emails (`en` or `so`). The screen language is still chosen per device.

**`password_reset_tokens`**: one row per recovery email.

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `user_id` | BIGINT UNSIGNED | NN, FK → `users.id`, delete cascade |
| `token_hash` | CHAR(64) | NN, UQ; SHA-256 of the token (the token itself is only in the email) |
| `created_at`, `expires_at` | DATETIME | NN; CHECK `expires_at > created_at` |
| `used_at`, `invalidated_at` | DATETIME | nullable; single use, and superseded or cancelled links |
| `requested_ip` | VARCHAR(45) | nullable |

**`notifications`**: one row per recipient and event.

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `user_id` | BIGINT UNSIGNED | NN, FK → `users.id`, delete cascade |
| `audience_role` | VARCHAR(32) | nullable; the role the notice was written for (NULL for personal notices). Listed only while the account still has that role |
| `category` | ENUM | security, account, system, warranty, reminder, claim, repair, replacement |
| `type` | VARCHAR(60) | e.g. `claim.submitted`, `warranty.expiry_reminder` |
| `event_key` | VARCHAR(160) | NN; UQ with `user_id`, so a retry or a repeated reminder run cannot duplicate a notice |
| `entity_type`, `entity_id` | VARCHAR(40), BIGINT UNSIGNED | nullable; the record the notice links to |
| `params` | TEXT | JSON (CHECK `JSON_VALID`); values for the text, which the web app writes in English or Somali |
| `created_at`, `read_at` | DATETIME | read state per notice |

**`notification_preferences`**: PK (`user_id`, `category`, `channel`).
`channel` is `in_app` or `email`, and `enabled` is 0 or 1. A missing row means
the default: in-app on, and email on for a customer's own records. Security
notices are mandatory, so they have no row.

**`email_outbox`**: emails waiting for `cli/notifications.php outbox`.

- `event_key` is unique, so a retry never queues a message twice.
- `status` is pending, sending, sent, failed or cancelled.
- Retries use `attempts`, `next_attempt_at` (back-off) and `locked_until` (no
  concurrent sending).
- `last_error` is sanitised and holds no credentials. `message_id` stays the
  same across attempts.
- Password recovery links are sent at once and never stored here.

**`warranty_reminders`**: PK (`warranty_id`, `offset_days`, `expires_on`), plus
the `business_date` it was created for. Each reminder is sent once per expiry
date. If a warranty's expiry changes, the new date is reminded afresh.

Retention (`cli/maintenance.php`):

- read notifications older than `NOTIFICATION_RETENTION_DAYS` (180);
- sent or cancelled outbox rows older than `OUTBOX_RETENTION_DAYS` (90);
- reset tokens older than `PASSWORD_RESET_RETENTION_DAYS` (30).

## Relationships and cardinalities

| Relationship | Cardinality |
|---|---|
| role → users | One role to zero or many users; each user has zero or one assigned role |
| user ↔ customer | A user has zero or one customer profile; a customer has zero or one linked user |
| product → product items | One product to zero or many physical items |
| customer → warranties | One customer to zero or many warranties |
| product item → warranties | One item to zero or many warranty records; no renewal rule is assumed |
| user → warranties | One user registers zero or many warranties |
| warranty → claims | One warranty to zero or many claims |
| user → claims | One user may submit many claims; submitter may be null for staff-recorded legacy/demo claims |
| claim → status history | One claim to zero or many history entries |
| claim → repairs | One claim to zero or many repair records |
| claim → replacements | One claim to zero or many replacement requests |
| user → repairs/replacement requests | One user may record/request many |
| user → replacement decisions | One manager may decide many; a request has zero or one decision user |
| product item → replacements | One item may fulfill many historical replacement records; a request has zero or one fulfillment item |
| user → audit logs | One user may have many audit records; actor may be null after account deletion |

All relationship delete rules are RESTRICT except optional login/submitter/
history-actor/audit-actor references that use SET NULL. Business records are
not cascade-deleted, preserving warranty and service traceability.

## Normalization and integrity decisions

- Role descriptions, user credentials, customer profiles, product catalog
  data, and physical product identifiers are separated to avoid repeated
  values and support customer records without accounts.
- Warranty data references a single customer and physical product item;
  claims reference warranties, and repairs/replacements reference claims.
- Claim decision history is normalized into a separate append-oriented
  relation rather than duplicating history fields on the current claim.
- `expires_on` is retained alongside duration/start as an operationally
  searchable result. The API must calculate and validate it consistently;
  no approved formula is asserted here.
- QR tokens are stored as fixed-size hashes, not plaintext.
- Primary/foreign keys prevent orphan relations; unique keys constrain user
  email, role name, product SKU, optional user link, product identifiers,
  and QR hash. Identifier uniqueness is provisional.
- Supporting indexes cover joins, identifier lookups, expiry/report filters,
  claim status, audit retrieval, and common catalog searches.
- Database constraints protect row-level invariants; role authorization,
  customer ownership, claim transitions, manager identity, and transaction
  atomicity must also be enforced in application logic.

## Warranty transfer

Finalizing an approved replacement (staff, one transaction) does the following:

1. Locks the claim, then the replacement and original warranty, then the
   replacement unit. Two concurrent finalizations of one claim serialize on
   the claim lock, and the second one sees `finalized` (409).
2. Requires an approved replacement, an original warranty that is neither
   revoked nor already transferred, and a unit of the same product that has
   never been registered or issued.
3. Inserts a new warranty: same customer, purchase date and receipt
   reference; `coverage_start` = transfer date (or the original expiry if it
   has passed); `expires_on` = the original expiry date;
   `transferred_from_warranty_id` = original id; new QR hash.
4. Sets `transferred_at` on the original (only if it is still not revoked
   and not transferred), records `replacement_warranty_id` and the unit on
   the replacement, and moves the claim to `resolved` with a history row.
5. Writes `replacement.finalized`, `warranty.transferred` and
   `warranty.registered_by_transfer` audit rows.

The original warranty row, its claims and its QR history are never deleted or
changed except for `transferred_at`. Unique keys prevent a second transfer of
the same warranty (`uq_warranties_transferred_from`) and reuse of a
replacement unit (`uq_replacements_item`). The overlap rule ignores
transferred warranties, so the replacement unit carries the only active
coverage.

**Existing records.** Replacements finalized before migration 001 keep
`replacement_warranty_id = NULL`, and their original warranties are not marked
transferred. The remaining coverage of those units was never recorded, so a
manager must decide it; the migration's preflight lists them. Until migration
001 is applied, the API refuses finalization with `503 MIGRATION_REQUIRED`
instead of finalizing without a transfer.

## Migrations

The scripts in `database/migrations/` are additive. They use `IF NOT EXISTS`, can
be run twice safely, and contain no DROP DATABASE, TRUNCATE or DELETE. They have
not been run against `dammaanad_db`. Run them in this order, after a backup,
with the application database selected (the scripts have no `USE`
statement):

| Order | File | Change | API without it |
|---|---|---|---|
| 1 | `001_warranty_transfer_links.sql` | `warranties.transferred_from_warranty_id`, `warranties.transferred_at`, `replacements.replacement_warranty_id`, unique keys, foreign keys, `uq_replacements_item` | Finalization returns 503; everything else works |
| 2 | `002_user_password_change_flag.sql` | `users.password_change_required` | `passwordChangeRequired` is always false |
| 3 | `003_audit_throttle_index.sql` | `audit_logs` index for rate limits | Same behaviour, slower counts on large logs |
| 4 | `004_replacement_coverage_audit_details.sql` | `replacements.approved_on`, `approval_expires_on`, `approval_remaining_days`; `audit_logs.details` | Finalization returns 503 `MIGRATION_REQUIRED` (it never falls back to the old calculation); approvals record no snapshot |
| 5 | `005_password_recovery.sql` | `password_reset_tokens` | Recovery endpoints return 503; sign-in unaffected |
| 6 | `006_notifications.sql` | `users.preferred_language`, `notifications`, `notification_preferences`, `email_outbox`, `warranty_reminders` | Notification endpoints return 503 and the bell stays hidden; workflows unaffected |
| 7 | `007_catalog_foundation.sql` | `catalog_categories`, `brands`, catalog columns on `products` | Catalog and inventory endpoints return 503; everything else works |
| 8 | `008_product_variants_images.sql` | `product_variants`, `product_images` | Same as 7 |
| 9 | `009_inventory_units.sql` | Inventory columns on `product_items`, `inventory_events` | Same as 7; warranty and replacement work as before (units untracked) |
| 10 | `010_imei_registry.sql` (optional) | `product_item_imeis` and three triggers on `product_items` | Everything works; a duplicate IMEI across the two IMEI columns is then refused only by the application, not by the database |
| 11 | `011_storefront_customers.sql` | `users.email_verified_at`, `users.self_registered_at`, `email_verification_tokens`, `store_settings`, `delivery_zones`, `customer_addresses`, `wishlist_items` | Registration, email confirmation, store settings and delivery zones return 503 `MIGRATION_REQUIRED`; the public catalog still opens with the default store settings |
| 12 | `012_orders_demo_payments.sql` | `carts`, `cart_items`, `orders`, `order_items`, `order_item_units`, `order_status_history`, `demo_payments`, `demo_refunds`; new values in `inventory_events.event_type` and the notification categories | The customer's cart, wishlist, addresses and devices return 503 `MIGRATION_REQUIRED` (they need 011 and 012), and so does everything listed for 13 |
| 13 | `013_sales_warranty_links.sql` | Sale columns on `warranties`, `customers.merged_into_customer_id`, `purchase_link_codes`, `account_link_reviews` | Checkout, orders, simulated payments, the point of sale, purchase linking and sales reports return 503 `MIGRATION_REQUIRED` (they need 011, 012 and 013) |
| 14 | `014_returns.sql` | `return_requests`, `demo_refunds.return_request_id` | The returns endpoints answer 503 `MIGRATION_REQUIRED`; orders and sales work |
| 15 | `015_foreign_key_update_restrict.sql` | Nine foreign keys from `ON UPDATE CASCADE` to `ON UPDATE RESTRICT` (no column, index, constraint or row changes) | Everything works the same; only the dashboard lists it as not installed. Needed so the schema can be re-created on MariaDB 10.11 |

Each file starts with read-only preflight queries (selected database, current
columns, duplicate checks) and ends with commented rollback statements.
ALTER TABLE commits immediately, so a transaction cannot undo it: restore
the backup, or run the rollback section before any transfer is recorded. The
administrator dashboard reports which migrations are applied
(`system.migrations`). The demonstration data cleanup
(`database/demo_data_cleanup.sql`) is separate and independent of the
migrations.

Phase 6B (007–010) depend on each other in that order; their rollback
sections drop the catalog and inventory additions and must run in reverse
order (010, 009, 008, 007). See "Phase 6B catalog and inventory tables" below.

The store migrations (011–014) also run in order: 011 needs 007–009, 012 needs
009 and 011, 013 needs 012, and 014 needs 012 and 013. Each preflight has a
read-only query that confirms a required earlier migration is present (for
014, that 013 is applied). Their rollback sections run in reverse
order (014, 013, 012, 011) and delete the store data. Before the 012 rollback
narrows the `inventory_events` and notification ENUMs again, it deletes the
rows that use the new values. See "Phase 6C–6H store tables" below.

Migration 015 needs 014. It changes only the update rule of nine foreign
keys; see the next section.

## MariaDB 10.11 compatibility (RC3, migration 015)

MariaDB 10.11 refuses a foreign key with `ON UPDATE CASCADE` on a column that
a CHECK constraint or a generated column also uses (MDEV-30606), with
ERROR 1901, for example: *Function or expression 'brand_id' cannot be used in
the CHECK clause of `chk_products_publishable`*. MariaDB 10.4.32 (XAMPP)
accepts the same definition, so the RC2 `install.sql` worked locally but
stopped at the hosting's MariaDB 10.11.14. Nine keys were affected:

| Table | Foreign key | Column | Also used by |
|---|---|---|---|
| `products` | `fk_products_brand` | `brand_id` | CHECK `chk_products_publishable` |
| `products` | `fk_products_category` | `category_id` | CHECK `chk_products_publishable` |
| `product_images` | `fk_product_images_product` | `product_id` | generated `primary_product_id` |
| `replacements` | `fk_replacements_decider` | `decision_by` | CHECK `chk_replacements_decision` |
| `replacements` | `fk_replacements_item` | `replacement_product_item_id` | CHECK `chk_replacements_finalize` |
| `order_item_units` | `fk_order_item_units_unit` | `product_item_id` | generated `active_item_id` |
| `demo_payments` | `fk_demo_payments_order` | `order_id` | generated `succeeded_order_id` |
| `account_link_reviews` | `fk_link_review_customer` | `customer_id` | generated `pending_key` |
| `return_requests` | `fk_returns_unit` | `order_item_unit_id` | generated `open_unit_id` |

All nine now use `ON UPDATE RESTRICT ON DELETE RESTRICT` in `database.sql`,
in migrations 007, 008, 012, 013 and 014, and in the package's `install.sql`.
`ON DELETE`, unique keys, CHECK constraints, generated columns and the IMEI
registry are unchanged. Identifiers are `AUTO_INCREMENT` keys that the
application never changes, so no behaviour changes: changing a referenced
identifier by hand is now refused (error 1451) instead of copied to the rows
that use it. Migration 015 converts a database created before RC3 on
MariaDB 10.4; on a database that already has `RESTRICT` (such as one created
from the corrected script on MariaDB 10.11) each of its statements changes
nothing. Its rollback (section C) restores `CASCADE` and therefore works only
on a server that accepts it, such as 10.4.32.

Evidence (disposable databases only, never the live database,
`dammaanad_db` or `dammaanad_test`):

- On MariaDB 10.4.32: `tests/phase6b_migrations.php` loads the RC2 schema
  (commit `03036c0`) with data, finds exactly these nine conflicts, applies
  015 twice, proves no row changed and that the result equals a fresh
  `database.sql`, proves the rollback restores the RC2 rules, and applies 015
  again. `tests/api_integration.php` applies 001–015 twice to the Lab 05 schema
  with data and checks that neither `database.sql` nor `install.sql` holds a
  key MariaDB 10.11 refuses.
- On a separate, portable MariaDB 10.11.14 server (official Windows build,
  started only for this test, on its own port and data folder): the RC2
  `install.sql` fails with ERROR 1901; the RC3 `install.sql` imports twice and
  gives the same schema (38 tables, 80 foreign keys, 58 CHECK constraints,
  6 generated columns) as the site owner's corrected script
  `install-RC2-MariaDB-10.11-v2.sql`; migrations 001–015 apply twice and equal
  a fresh install; 015's rollback is refused as expected; and the whole
  `tests/api_integration.php` suite passes on it.
- The live database was not inspected. The site owner reports that it was
  created with the corrected script, so it already has `RESTRICT`; the
  read-only query in `deploy/UPDATE-RC2-TO-RC3.md` confirms it.

## Database verification scenarios

The automated suite `tests/api_integration.php` covers scenarios 1–4, 6–12 and
14. It runs only against a disposable `test` database: it loads the Lab 05
schema, applies the migrations twice, checks that the result matches a fresh
`database.sql` install, and loads `seed.sql`. Scenarios 5 and 13 (identifier
scope policy, performance) remain manual. The scenarios:

1. Create the database/schema on the selected XAMPP MariaDB/MySQL version;
   confirm all CHECK constraints are enforced.
2. Reject a user with a nonexistent role, a duplicate email, or an invalid
   `is_active` value; allow a null role only as a revoked/unassigned state
   and confirm the API denies that account all protected operations.
3. Allow customer records with no login and reject a second profile linked
   to the same user; allow shared phone values.
4. Reject product items with neither identifier, malformed IMEI, duplicate
   serial, or duplicate IMEI; accept serial-only and IMEI-bearing items.
5. Confirm the global identifier scope matches the approved OQ-04 policy.
6. Reject invalid warranty references, nonpositive duration, expiry before
   coverage start, and duplicate QR-token hashes.
7. Verify warranty expiry/status results on the exact approved boundary,
   before and after expiry, and after revocation.
8. Reject claim/repair/replacement rows with missing parent records; verify
   customer ownership checks at the API boundary.
9. Verify claim decision writes current status and history atomically and
   preserves chronological auditability.
10. Reject replacement decision field inconsistencies, finalization while
    pending/rejected, and finalization without a replacement item.
11. Confirm only an authorized manager can approve/reject, and that every
    attempted API bypass is denied; row-level CHECK constraints alone do
    not prove authorization.
12. Confirm RESTRICT/SET NULL behaviors preserve history and maintain
    referential integrity.
13. Verify search/report query plans use appropriate indexes with the
    proposed NFR-01 dataset and record real percentile results.
14. Exercise transaction rollback when warranty/QR persistence or claim
    status/history persistence fails.
15. Verify backups and an actual restore against NFR-08's proposed RPO/RTO.

## Phase 6B catalog and inventory tables (migrations 007–009)

Added for the future store (Lab 06 Phase 6B). Warranty management stays the
core: no foreign key into `warranties`, `claims`, `repairs` or `replacements`
changed, and every existing row keeps its values.

### `catalog_categories` (007)

`id`, `slug` (unique, lower-case letters, digits and dashes: CHECK),
`name_en`, `name_so`, `sort_order`, `is_active`. Reference rows inserted with
`INSERT IGNORE`: smartphones, laptops, tablets, televisions, audio,
accessories, each with its Somali name.

### `brands` (007)

`id`, `name` (unique), `slug` (unique, CHECK), `is_active`, timestamps.

### `products` (007 adds)

| Column | Type | Rule |
|---|---|---|
| `brand_id`, `category_id` | INT NULL | FK `RESTRICT` to `brands` and `catalog_categories` |
| `name` | VARCHAR(160) NULL | Display name (defaults to brand and model in the API) |
| `slug` | VARCHAR(160) NULL | Unique web address (`uq_products_slug`, CHECK on format) |
| `description_en`, `description_so` | TEXT NULL | |
| `specifications` | TEXT NULL | `JSON_VALID` CHECK; named text values only (API) |
| `release_year` | SMALLINT NULL | CHECK 2000–2100 |
| `warranty_days` | SMALLINT NULL | CHECK 1–3650 (variants may override) |
| `warranty_summary_en`, `warranty_summary_so` | VARCHAR(500) NULL | |
| `is_published`, `is_featured` | TINYINT(1) default 0 | CHECK 0/1 |
| `published_at`, `archived_at` | DATETIME NULL | |

`chk_products_publishable`: a published product must not be archived and must
have a slug, name, brand and category. The existing `sku` (unique), `brand`,
`model`, `category` and `description` columns are kept; the API keeps `brand`
and `category` text in step with the linked records, so warranty screens,
reports and exports show the same names as before. Indexes:
`idx_products_catalog (is_published, archived_at)`, `idx_products_featured`,
`idx_products_brand_id`, `idx_products_category_id`.

### `product_variants` (008)

One sellable configuration of a product: `product_id` (FK `RESTRICT`), `sku`
(unique, and the API also keeps it distinct from product SKUs),
`item_condition` (`new`, `used`, `refurbished`), `ram_gb`, `storage_gb`,
`processor`, `config_key` (generated, STORED) with
`UNIQUE (product_id, config_key)` so the same configuration cannot be entered
twice, `list_price DECIMAL(10,2)` (> 0), `sale_price DECIMAL(10,2) NULL`
(> 0 and < list price: CHECK), `price_is_demo` (default 1), `warranty_days`
(override), `low_stock_threshold` (0–1000, default 2), `is_active`.
`UNIQUE (id, product_id)` supports the composite key from `product_items`.

### `product_images` (008)

Metadata only; files live in `PRODUCT_IMAGE_DIR` (default
`web/uploads/products/`, ignored by Git). `file_name` and `thumb_file_name`
(unique, random), `mime_type` (`image/webp` or `image/jpeg`: CHECK), `width`,
`height`, `byte_size`, `alt_en` (required), `alt_so`, `sort_order`,
`is_primary`, `primary_product_id` (generated: the product id when primary,
otherwise NULL) with a UNIQUE index, so a product can never have two primary
images, `source_note`, `uploaded_by` (FK `SET NULL`).

### `product_items` (009 adds)

`variant_id` (composite FK `(variant_id, product_id)` →
`product_variants (id, product_id)`, so a unit's variant always belongs to its
own product), `secondary_imei CHAR(15)` (unique; CHECK: 15 digits, needs a
first IMEI, differs from it), `color`, `stock_status` (`in_stock`,
`reserved`, `sold`, `returned`, `under_repair`, `replaced`, `damaged`,
`unavailable`), `acquired_on`, `acquisition_source` (`supplier`,
`trade_in`, `customer_return`, `other`), `acquisition_cost DECIMAL(10,2)`
(≥ 0), `supplier_reference`, `notes`, `status_changed_at`.

`chk_product_items_tracking`: `variant_id` and `stock_status` are both set
(tracked unit) or both NULL (untracked: units that existed before 009 or are
registered on the old product screen). Stock is never a stored number: the
available quantity of a variant is the count of its units with
`stock_status = 'in_stock'`. Indexes: `idx_product_items_variant_status`,
`idx_product_items_status`, `idx_product_items_variant_product`.

The API also checks that an IMEI is not used as either IMEI of another unit
(a unique key cannot compare two columns); the check locks the matching rows
in the same transaction as the insert.

### `product_item_imeis` (010, optional; final corrections)

The unique keys `uq_product_items_imei` and `uq_product_items_secondary_imei`
each cover one column, so on their own they allow IMEI X as the first IMEI of
unit A and the second IMEI of unit B. The application check prevents that for
everything written through the API, but not for a script, a manual SQL
statement or a future program. Migration 010 closes the gap in the database:

- `product_item_imeis`: `imei CHAR(15)` primary key, `product_item_id` (FK
  `CASCADE`), `slot` (`primary`, `secondary`), unique
  `(product_item_id, slot)`. One row per IMEI in use, whichever column holds it.
- Triggers on `product_items`: `trg_product_items_imeis_insert` (AFTER
  INSERT) registers the new unit's IMEIs; `..._update_release` (AFTER UPDATE)
  removes the slots whose value changed; `..._update_claim` (AFTER UPDATE,
  `FOLLOWS` the release trigger) registers the new values. Because the
  release runs first, swapping a unit's own two IMEIs works.
- A second unit trying to use a registered IMEI, in either column, fails the
  primary key (error 1062). The trigger error undoes the whole statement, so
  nothing is half-written. Two simultaneous registrations of the same IMEI in
  different columns are serialized by the primary key: one waits, the other
  fails.
- Section B runs in this order:
  1. a conflict guard that stops before any change if an IMEI is used in
     both columns (error 1242, "Subquery returns more than 1 row"; section
     A.2 lists the rows);
  2. the privilege probe;
  3. the table;
  4. the triggers, created before the registry is filled so that no write
     can be missed;
  5. removal of registry rows that no longer match their unit (registry rows
     only);
  6. registration of the IMEIs in use.
- The verification at the end compares the registry with `product_items` in
  both directions (unit, slot and value), not only by count.
- Section B is repeatable. After an interruption, or after restoring a
  backup without triggers, it is run again and repairs the registry.

Hosting: creating triggers needs the `TRIGGER` privilege; with binary logging
on and without `SUPER`, MariaDB also needs `log_bin_trust_function_creators`.
A missing privilege stops the script at the probe, before anything is
changed. 010 is optional:
- the application never depends on the registry;
- its own locked check refuses cross-column duplicates with or without 010
  (tested with the triggers removed);
- `system.migrations` reports 010 as applied only when the table and all
  three triggers exist.

Remaining limitations: the registry covers IMEIs only (serial numbers have
only their own unique key, like before). Without the triggers (010 not
applied, or a restore without triggers), the database does not protect
against cross-column duplicates until 010 is run again. Writes through the
API stay protected by the application check, but manual SQL is not.

### `inventory_events` (009)

History of a unit: `product_item_id` (FK `RESTRICT`), `event_type`
(`received`, `status_changed`, `details_updated`, `warranty_registered`,
`replacement_issued`, `legacy_linked`: an older unit linked by a manager,
added in the final corrections), `from_status`, `to_status`, `reason`, `details`
(JSON: changed field names, related warranty id), `actor_user_id` (FK
`SET NULL`), `created_at`. Rows are only ever added.

### Relationships added

- `brands` 1 — N `products`; `catalog_categories` 1 — N `products`
- `products` 1 — N `product_variants`; `products` 1 — N `product_images`
- `product_variants` 1 — N `product_items` (tracked units only)
- `product_items` 1 — N `inventory_events`; `users` 1 — N `inventory_events`
  and `product_images` (actor / uploader)

## Phase 6C–6H store tables (migrations 011–014)

Added for the online store, the point of sale and returns (Lab 06 Phases
6C–6H). Warranty management stays the core: no existing row changes, the
columns added to `users`, `customers`, `warranties` and `demo_refunds` are
nullable, and a warranty registered on the existing screen keeps NULL in every
sale column. Payments are **simulated**: the payment and refund tables hold
demonstration records only, and no payment PIN, OTP, card or bank detail is
stored anywhere (the API refuses request fields with such names).

### `users` (011 adds)

| Column | Type | Rule |
|---|---|---|
| `email_verified_at` | DATETIME NULL | When the sign-in email was confirmed. Existing accounts stay NULL (nothing is assumed). The API requires it for checkout and for linking a store purchase |
| `self_registered_at` | DATETIME NULL | Set only for customers who created their own account on the storefront |

### `email_verification_tokens` (011)

One row per confirmation email, built like `password_reset_tokens`.

| Column | Type | Constraints / purpose |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `user_id` | BIGINT UNSIGNED | NN, FK → `users.id`, delete cascade |
| `token_hash` | CHAR(64) | NN, UQ (`uq_email_verification_hash`); SHA-256 of the token, which exists only in the email link |
| `created_at`, `expires_at` | DATETIME | NN; the link lives `EMAIL_VERIFICATION_TTL_HOURS` (default 24) |
| `used_at`, `invalidated_at` | DATETIME | nullable; single use. Confirming one link invalidates the account's other open links |
| `requested_ip` | VARCHAR(45) | nullable |

### `store_settings` (011)

`setting_key` VARCHAR(64) PK, `setting_value` VARCHAR(500) NULL, `updated_by`
(FK `SET NULL`), `updated_at`. Rows are optional: a missing key falls back to
the application default (`STORE_SETTING_DEFAULTS` in `api/helpers/commerce.php`).
Business facts that are not known (telephone, WhatsApp, street address,
opening hours) default to NULL, and the storefront hides them instead of
inventing them. Only the keys listed in `STORE_SETTING_RULES` can be written.

### `delivery_zones` (011)

`id`, `name_en` (UQ `uq_delivery_zones_name`), `name_so`, `fee DECIMAL(10,2)`
(CHECK 0–1000), `is_active`, `is_demo` (default 1; CHECK 0/1 on both flags),
`sort_order`, timestamps; index `(is_active, sort_order)`. Store pickup is not
a zone and is always free. The migration inserts no zone: an administrator
creates them, or the demonstration seed `cli/catalog_seed.php` does (its zones
have `is_demo = 1`).

### `customer_addresses` (011)

A customer's saved delivery addresses: `customer_id` (FK `CASCADE`), `label`,
`recipient_name` and `phone` (NN), `delivery_zone_id` (FK `SET NULL`),
`address_line` (NN), `directions`, `is_default` (CHECK 0/1), timestamps. The
API allows at most 10 addresses per customer.

### `wishlist_items` (011)

PK (`customer_id`, `product_id`), both FK `CASCADE`, so a product appears once
in a wishlist. The API allows at most 100 products. A guest's wishlist and
cart stay in the browser (product and variant ids only) and are merged into
`wishlist_items` and `cart_items` when the customer signs in.

### `carts` and `cart_items` (012)

A signed-in customer's saved cart. `carts.customer_id` is unique (one cart per
customer, FK `CASCADE`). `cart_items` has `UNIQUE (cart_id, variant_id, color)`
(one line per configuration and colour), `quantity` CHECK 1–10, FK `CASCADE` to
the cart and to `product_variants`, and an optional `price_seen`. The cart
never sets a price: checkout recalculates every price from the catalog. The API
caps a cart at 20 lines (`CART_MAX_LINES`).

### `orders` (012)

One row per online order (`channel = 'online'`) or in-store sale
(`channel = 'in_store'`).

| Column | Type | Rule |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `order_number` | VARCHAR(24) NULL | UQ (`uq_orders_number`); set right after the insert from the business date and id (`DE-YYMMDD-NNNNN`) |
| `customer_id` | BIGINT UNSIGNED | NN, FK → `customers.id` (restrict) |
| `customer_name`, `customer_phone`, `customer_email` | VARCHAR | Copy of the customer's details when the order was placed (the customer record may change later) |
| `channel` | ENUM | `online`, `in_store` |
| `status` | ENUM | `pending`, `confirmed`, `preparing`, `ready_for_pickup`, `out_for_delivery`, `delivered`, `completed`, `cancelled`, `returned`, `refunded`; default `pending` |
| `fulfilment` | ENUM | `pickup`, `delivery` |
| `delivery_zone_id` | BIGINT UNSIGNED NULL | FK → `delivery_zones.id` (`SET NULL`) |
| `delivery_zone_name`, `delivery_fee` | VARCHAR(80) NULL, DECIMAL(10,2) | Zone name and fee copied at checkout, so a later zone change does not rewrite the order |
| `recipient_name`, `recipient_phone`, `address_line`, `delivery_directions` | VARCHAR NULL | Delivery address copied at checkout |
| `subtotal`, `discount_total`, `total` | DECIMAL(10,2) | See the CHECK constraints below |
| `currency` | CHAR(3) | default `USD` |
| `payment_method` | ENUM NULL | `evc_plus`, `zaad`, `edahab`, `pay_at_store` |
| `payment_status` | ENUM | `unpaid`, `paid`, `partially_refunded`, `refunded`; default `unpaid` |
| `reserved_until` | DATETIME NULL | End of the reservation of an unpaid order (`ORDER_RESERVATION_HOURS`, default 24); cleared when the order is paid or cancelled |
| `idempotency_key` | VARCHAR(64) NULL | UQ with `customer_id` (`uq_orders_idempotency`): a repeated checkout or sale with the same key returns the first order |
| `created_by` | BIGINT UNSIGNED | NN, FK → `users.id` (restrict); the customer (online) or the staff member or manager (in store) |
| `discount_approval` | ENUM | `not_required`, `pending`, `approved`, `rejected`; default `not_required`. `discount_approved_by` (FK `SET NULL`) and `discount_approved_at` record the manager's decision |
| `paid_at`, `handed_over_at`, `completed_at`, `cancelled_at` | DATETIME NULL | Life-cycle times |
| `cancel_reason` | VARCHAR(255) NULL | `reservation_expired` marks an automatic expiry |
| `is_demo` | TINYINT(1) | default 1, CHECK 0/1 |
| `created_at`, `updated_at` | DATETIME | NN |

CHECK constraints:

- `chk_orders_amounts`: subtotal, discount, delivery fee and total are not
  negative, and the discount is not larger than the subtotal;
- `chk_orders_total`: `total = subtotal - discount_total + delivery_fee`;
- `chk_orders_pickup_free`: a pickup order has `delivery_fee = 0`;
- `chk_orders_delivery_zone`: a delivery order has a `delivery_zone_name`.

Indexes: `idx_orders_status (status, created_at)`, `idx_orders_customer
(customer_id, created_at)`, `idx_orders_reservation (status, payment_status,
reserved_until)` for the reservation expiry, `idx_orders_channel (channel,
created_at)`.

### `order_items` (012)

One row per ordered configuration and colour. The product name, SKU, variant
label, condition, colour, list price, unit price, discount per unit, warranty
days and warranty summaries are copied at order time, so later catalog changes
never rewrite history. FK `RESTRICT` to `orders`, `products` and
`product_variants`. CHECK constraints:

- `quantity` 1–10;
- `list_price > 0`, `unit_price > 0`, `unit_price <= list_price`,
  `0 <= discount_per_unit < unit_price`;
- `line_total = (unit_price - discount_per_unit) * quantity`;
- `warranty_days > 0`: a product without a warranty period cannot be sold.

### `order_item_units` (012)

The physical units (`product_items`) allocated to an order line.

| Column | Type | Rule |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `order_item_id` | BIGINT UNSIGNED | NN, FK → `order_items.id` (restrict) |
| `product_item_id` | BIGINT UNSIGNED | NN, FK → `product_items.id` (restrict) |
| `status` | ENUM | `reserved`, `sold`, `released`, `returned`; default `reserved` |
| `active_item_id` | BIGINT UNSIGNED, generated (PERSISTENT) | `product_item_id` while `status` is `reserved` or `sold`, otherwise NULL. UQ `uq_order_item_units_active` |
| `serial_number`, `imei`, `secondary_imei` | | Identifiers copied at allocation |
| `unit_price`, `discount` | DECIMAL(10,2) | CHECK `unit_price > 0` and `0 <= discount < unit_price` |
| `handed_over_at`, `handed_over_by` | DATETIME, BIGINT UNSIGNED | Set at hand-over; `handed_over_by` FK → `users.id` (`SET NULL`) |
| `released_at` | DATETIME NULL | Set when a reservation is released |
| `created_at` | DATETIME | NN |

A unique index ignores NULL values, so a unit may have any number of released
or returned allocations but **at most one active (reserved or sold)
allocation**. The same device can never be reserved or sold twice, even by two
concurrent requests. Released and returned rows stay as history.

### `order_status_history` (012)

Every order status change: `order_id` (FK `RESTRICT`), `from_status` (NULL
for the first entry), `to_status`, `actor_user_id` (FK `SET NULL`; NULL for an
automatic reservation expiry), `note`, `created_at`; index
`(order_id, created_at)`. The application only adds rows.

### `demo_payments` (012)

| Column | Type | Rule |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `order_id` | BIGINT UNSIGNED | NN, FK → `orders.id` (restrict) |
| `method` | ENUM | `evc_plus`, `zaad`, `edahab`, `pay_at_store` |
| `scenario` | ENUM | The simulated outcome chosen: `success`, `failure`, `cancelled`, `pending` |
| `status` | ENUM | `pending`, `succeeded`, `failed`, `cancelled` |
| `succeeded_order_id` | BIGINT UNSIGNED, generated (PERSISTENT) | `order_id` when `status = 'succeeded'`, otherwise NULL. UQ `uq_demo_payments_one_success` |
| `amount` | DECIMAL(10,2) | CHECK > 0 |
| `reference` | VARCHAR(40) | NN, UQ (`DEMO-PAY-...`) |
| `idempotency_key` | VARCHAR(64) | NN; UQ with `order_id` (`uq_demo_payments_idempotency`) |
| `is_simulated` | TINYINT(1) | default 1, CHECK `= 1` |
| `created_by` | BIGINT UNSIGNED | NN, FK → `users.id` (restrict) |
| `resolved_by`, `resolved_at` | BIGINT UNSIGNED, DATETIME | nullable; `resolved_by` FK `SET NULL` |
| `created_at` | DATETIME | NN |

At most one payment per order can succeed (unique generated column). A repeated
submission with the same key returns the first result (unique key). A row that
is not marked simulated cannot be stored (CHECK).

### `demo_refunds` (012; 014 adds `return_request_id`)

Simulated refunds against an order's successful payment: `order_id` and
`payment_id` (FK `RESTRICT` to `orders` and `demo_payments`), `amount`
(CHECK > 0), `reason` (NN), `reference` (UQ, `DEMO-REF-...`),
`idempotency_key` (UQ with `order_id`), `is_simulated` (CHECK `= 1`),
`created_by` (FK restrict), `created_at`. Migration 014 adds
`return_request_id` (nullable, UQ `uq_demo_refunds_return`, FK →
`return_requests.id`, restrict): the return a refund settled, at most one
refund per return. The API refuses a refund larger than what remains of the
payment (`422 REFUND_TOO_LARGE`) and then sets `orders.payment_status` to
`partially_refunded` or `refunded`.

### ENUM extensions (012)

`inventory_events.event_type` gains `order_reserved`, `order_released`,
`order_sold` and `order_returned`. `notifications.category` and
`notification_preferences.category` gain `order` (order and return updates).
Existing values are kept.

### `warranties` (013 adds)

| Column | Type | Rule |
|---|---|---|
| `order_item_unit_id` | BIGINT UNSIGNED NULL | UQ `uq_warranties_order_unit`, FK → `order_item_units.id` (restrict): one warranty per sold device allocation |
| `sale_price`, `sale_discount` | DECIMAL(10,2) NULL | Price actually paid for the device and the discount from the list price, copied at hand-over |
| `handover_date` | DATE NULL | Business date of the hand-over; the API also uses it as `coverage_start` |
| `terms_en`, `terms_so` | VARCHAR(500) NULL | Store warranty terms copied at sale time, so a later policy change never rewrites a past purchase |

Warranties registered without a sale keep NULL in all six columns and work as
before.

### `customers` (013 adds)

`merged_into_customer_id` (nullable, FK → `customers.id`, restrict). It is set
when an in-store customer record is merged into an online account's customer
record, either after a valid linking code with a matching confirmed email or
after a manager's approval. The merged record's orders, warranties and returns
move to the target record; the merged row stays for history. The API refuses a
new order for a merged record (`409 CUSTOMER_MERGED`).

### `purchase_link_codes` (013)

Single-use receipt codes that let a customer attach an in-store purchase to an
online account.

| Column | Type | Rule |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `order_id`, `customer_id` | BIGINT UNSIGNED | NN, FK `RESTRICT` to `orders` and `customers` |
| `code_hash` | CHAR(64) | NN, UQ; SHA-256 of the normalised code. The code itself is shown once, on issue |
| `code_hint` | CHAR(4) | NN; last four characters of the code |
| `expires_at` | DATETIME | NN; `PURCHASE_LINK_TTL_DAYS` (default 30) after issue |
| `used_at`, `used_by_user_id` | DATETIME, BIGINT UNSIGNED | nullable; single use. `used_by_user_id` FK `SET NULL` |
| `revoked_at` | DATETIME NULL | Set when a newer code is issued for the order, or the record is merged |
| `failed_attempts` | SMALLINT UNSIGNED | default 0; the API treats a code with 5 failed attempts as invalid |
| `created_by` | BIGINT UNSIGNED | NN, FK → `users.id` (restrict) |
| `created_at` | DATETIME | NN |

A code has 16 characters from a 31-symbol alphabet (about 79 bits). A phone
number, receipt number, email or IMEI alone never links records.

### `account_link_reviews` (013)

Link requests that a manager must decide.

| Column | Type | Rule |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `user_id` | BIGINT UNSIGNED | NN, FK → `users.id` (cascade); the online account |
| `customer_id` | BIGINT UNSIGNED | NN, FK → `customers.id` (restrict); the in-store record |
| `order_id`, `link_code_id` | BIGINT UNSIGNED NULL | FK `SET NULL` to `orders` and `purchase_link_codes` |
| `reason` | ENUM | `contact_mismatch`, `customer_already_linked`, `account_has_purchases` |
| `status` | ENUM | `pending`, `approved`, `rejected`; default `pending` |
| `pending_key` | BIGINT UNSIGNED, generated (PERSISTENT) | `customer_id` while `status = 'pending'`, otherwise NULL. UQ (`pending_key`, `user_id`) |
| `decided_by`, `decided_at`, `decision_note` | | `decided_by` FK `SET NULL`; the API requires a note |
| `created_at` | DATETIME | NN |

The unique key allows only one pending review for the same account and
in-store record; decided reviews stay as history.

### `return_requests` (014)

One request per returned device (sold unit allocation).

| Column | Type | Rule |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `order_id`, `order_item_unit_id`, `customer_id` | BIGINT UNSIGNED | NN, FK `RESTRICT` to `orders`, `order_item_units` and `customers` |
| `reason` | VARCHAR(500) | NN |
| `preferred_resolution` | ENUM | `refund` (default), `exchange` |
| `status` | ENUM | `requested`, `approved`, `rejected`, `received`, `inspected`, `refunded`, `exchanged`, `closed`; default `requested` |
| `open_unit_id` | BIGINT UNSIGNED, generated (PERSISTENT) | `order_item_unit_id` while `status` is `requested`, `approved`, `received` or `inspected`, otherwise NULL. UQ `uq_return_requests_open` |
| `requested_by` | BIGINT UNSIGNED | NN, FK → `users.id` (restrict) |
| `decided_by`, `decided_at`, `decision_note` | | Manager decision; `decided_by` FK `SET NULL` |
| `received_by`, `received_at` | | `received_by` FK `SET NULL` |
| `inspection_result` | ENUM NULL | `resellable`, `damaged`, `faulty` |
| `inspection_note`, `inspected_by`, `inspected_at` | | `inspected_by` FK `SET NULL` |
| `exchange_unit_id` | BIGINT UNSIGNED NULL | FK → `order_item_units.id` (`SET NULL`); the allocation of the exchange unit on the same order line |
| `warranty_revoked` | TINYINT(1) | default 0, CHECK 0/1; set when receiving the device revoked its warranty |
| `created_at`, `updated_at` | DATETIME | NN |

**One open return per sold device**: the unique generated column allows only
one request in an open state for an allocation; finished requests stay as
history. Indexes: `idx_returns_status (status, created_at)`,
`idx_returns_customer (customer_id, created_at)`.

RC2: no workflow sets the status `closed`; a finished return ends as
`rejected`, `refunded` or `exchanged`. The list filter `GET /returns?status=closed`
therefore means "finished" (those three, plus `closed` should it ever be used),
the counterpart of `open`. The schema is unchanged.

### Store business rules

Enforced by the database:

- A unit is in at most one active (reserved or sold) allocation
  (`order_item_units.active_item_id`).
- At most one succeeded payment per order (`demo_payments.succeeded_order_id`).
  Every payment and refund row is marked simulated (CHECK).
- Order totals and line totals add up, pickup is free, and a delivery order
  names its zone (CHECK).
- One warranty per sold allocation (`uq_warranties_order_unit`).
- One open return per sold allocation (`return_requests.open_unit_id`) and at
  most one refund per return (`uq_demo_refunds_return`).
- One pending link review per account and in-store record
  (`account_link_reviews.pending_key`).
- Idempotency: one order per customer and key, one payment and one refund per
  order and key.

Enforced by the API, inside the same transaction:

- **Reservation.** Checkout and the point of sale first lock the variant rows
  (`SELECT ... FOR UPDATE`, in ascending id order in both), then lock the
  units and move them from `in_stock` to `reserved`, adding the allocation
  rows. If fewer units are free than requested, the order is
  refused (`409 INSUFFICIENT_STOCK`).
- **Expiry.** An unpaid order holds its units for `ORDER_RESERVATION_HOURS`
  (default 24). `cli/orders.php expire` (to be scheduled), and the API lazily
  on store and order requests, cancel overdue unpaid orders
  (`cancel_reason = 'reservation_expired'`) and put their units back in stock.
- **Open orders.** A customer may hold at most `MAX_OPEN_UNPAID_ORDERS`
  (default 3) unpaid online orders (`409 TOO_MANY_OPEN_ORDERS`). The customer
  row is locked while counting, so parallel checkouts take turns.
- **Prices.** Prices, discounts and delivery fees come from the database. The
  total the browser expects must match (`409 PRICE_CHANGED`).
- **Warranty start.** A warranty starts only when the unit is paid for and
  handed over. Hand-over moves the unit from `reserved` to `sold`, marks the
  allocation `sold` and inserts the warranty with
  `coverage_start = handover_date`.
- **Returns.** Receiving a returned device moves the unit to stock status
  `returned` and the allocation to `returned`, and revokes the warranty. A
  device with an open claim cannot be received (`409 OPEN_CLAIM`). An
  inspection result of damaged or faulty moves the unit to `damaged`. A
  returned device is never put back on sale automatically (see
  ROLE_PERMISSIONS.md).

### Store relationships added

- `customers` 1 — 0..1 `carts`; `carts` 1 — N `cart_items`;
  `product_variants` 1 — N `cart_items`
- `customers` 1 — N `customer_addresses`; `delivery_zones` 1 — N
  `customer_addresses` and `orders`
- `customers` N — N `products` through `wishlist_items`
- `users` 1 — N `email_verification_tokens`; `users` 1 — N `store_settings`
  (last editor)
- `customers` 1 — N `orders`; `users` 1 — N `orders` (creator, discount
  approver)
- `orders` 1 — N `order_items`; `order_items` 1 — N `order_item_units`;
  `product_items` 1 — N `order_item_units` (at most one active)
- `orders` 1 — N `order_status_history`, `demo_payments` and `demo_refunds`;
  `demo_payments` 1 — N `demo_refunds`
- `order_item_units` 1 — 0..1 `warranties`
- `customers` 1 — N `customers` (records merged into it)
- `orders` 1 — N `purchase_link_codes`; `purchase_link_codes` 1 — N
  `account_link_reviews` (optional link)
- `orders` 1 — N `return_requests`; `order_item_units` 1 — N
  `return_requests` (at most one open); `return_requests` 1 — 0..1
  `demo_refunds`

## RC2 review (no schema change)

RC2 changed no table, column, index or migration. The review checked, with the
automated suites on the disposable `test` database:
- a fresh install from `database/database.sql` and an upgrade through every migration give the same schema ("The upgraded schema equals a fresh database/database.sql");
- foreign keys, the IMEI/serial registry with and without the optional triggers of migration 010, and one open return per device;
- money columns are all `DECIMAL`, never `FLOAT` or `DOUBLE`. Every connection runs with `time_zone = '+00:00'`: stored times are UTC, and business dates are worked out in Africa/Mogadishu.

New business rules are enforced in code, under the existing row locks:
- at most `MAX_OPEN_ONLINE_UNITS` (10) devices in a customer's online orders that are not handed over yet, paid or not. It is checked under the customer row lock that also guards `MAX_OPEN_UNPAID_ORDERS`;
- an administrator's change of a sign-in email clears `users.email_verified_at` and invalidates open rows in `email_verification_tokens`.
