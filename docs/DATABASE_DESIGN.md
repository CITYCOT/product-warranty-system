# Dammaanad Database Design (Proposed)

## Status and conventions

This is a design proposal, not an implemented or executed database. The
script in [`../database/database.sql`](../database/database.sql) creates
`dammaanad_db` without dropping existing databases or tables. It targets
MariaDB/MySQL using InnoDB and utf8mb4; verify the exact XAMPP engine version
and check-constraint support before use. `BIGINT UNSIGNED` identifiers are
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
| `created_at` | DATETIME | NN, default current timestamp |
| `updated_at` | DATETIME | NN, automatic update timestamp |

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
| `created_at` | DATETIME | NN, default current timestamp |
| `updated_at` | DATETIME | NN, automatic update timestamp |

The customer, item, expiry, revocation, and registrar columns are indexed as
shown in the schema. Warranty status is computed, not stored: revoked if
revoked; otherwise active/expired according to the agreed date-boundary
policy. The API must calculate `expires_on` from approved policy inputs.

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
| `replacement_product_item_id` | BIGINT UNSIGNED | nullable, FK → `product_items.id`, update cascade/delete restrict |
| `finalized_at` | DATETIME | nullable |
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

The polymorphic entity reference avoids a misleading foreign key spanning
multiple entity tables. Indexes support actor/time and entity/time audit
queries. Do not log passwords, raw QR tokens, or unnecessary customer data.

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

## Proposed database verification scenarios

No SQL has been executed and none of these tests is reported as passed.
Before implementation/release, verify at least:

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