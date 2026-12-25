<?php
declare(strict_types=1);

require_once __DIR__ . '/response.php';

/*
 * Detects columns added by the additive migrations in database/migrations.
 *
 * The API keeps working on a database where a migration has not been applied
 * yet: features that need the new columns either fall back to the previous
 * behaviour (when that is safe) or refuse with 503 MIGRATION_REQUIRED (when a
 * fallback would weaken a business rule). Nothing here changes the schema.
 */

/** Registers the request's connection so pure SQL helpers can consult the schema. */
function schemaRegisterConnection(PDO $pdo): void
{
    $GLOBALS['dammaanad_schema_pdo'] = $pdo;
}

function schemaConnection(): ?PDO
{
    $pdo = $GLOBALS['dammaanad_schema_pdo'] ?? null;
    return $pdo instanceof PDO ? $pdo : null;
}

function schemaColumnExists(?PDO $pdo, string $table, string $column): bool
{
    $key = $table . '.' . $column;
    // Tests can force a result without touching information_schema.
    $override = $GLOBALS['dammaanad_schema_override'] ?? [];
    if (is_array($override) && array_key_exists($key, $override)) {
        return (bool) $override[$key];
    }
    if ($pdo === null) {
        return false;
    }
    static $cache = [];
    $cacheKey = spl_object_id($pdo) . ':' . $key;
    if (!array_key_exists($cacheKey, $cache)) {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name'
        );
        $statement->execute(['table_name' => $table, 'column_name' => $column]);
        $cache[$cacheKey] = (int) $statement->fetchColumn() > 0;
    }
    return $cache[$cacheKey];
}

/** Migration 001: warranty transfer links. */
function warrantyTransferEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaColumnExists($pdo, 'warranties', 'transferred_at')
        && schemaColumnExists($pdo, 'warranties', 'transferred_from_warranty_id')
        && schemaColumnExists($pdo, 'replacements', 'replacement_warranty_id');
}

/** Migration 002: forced password change after an administrator reset. */
function passwordChangeFlagEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaColumnExists($pdo, 'users', 'password_change_required');
}

/** Tables added by the Phase 5C migrations. */
function schemaTableExists(?PDO $pdo, string $table): bool
{
    $override = $GLOBALS['dammaanad_schema_override'] ?? [];
    if (is_array($override) && array_key_exists('table:' . $table, $override)) {
        return (bool) $override['table:' . $table];
    }
    if ($pdo === null) {
        return false;
    }
    static $cache = [];
    $cacheKey = spl_object_id($pdo) . ':' . $table;
    if (!array_key_exists($cacheKey, $cache)) {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table_name'
        );
        $statement->execute(['table_name' => $table]);
        $cache[$cacheKey] = (int) $statement->fetchColumn() > 0;
    }
    return $cache[$cacheKey];
}

/** Migration 004: coverage snapshot at replacement approval. */
function replacementCoverageEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaColumnExists($pdo, 'replacements', 'approved_on')
        && schemaColumnExists($pdo, 'replacements', 'approval_expires_on')
        && schemaColumnExists($pdo, 'replacements', 'approval_remaining_days');
}

/** Migration 004: JSON details on audit rows. */
function auditDetailsEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaColumnExists($pdo, 'audit_logs', 'details');
}

/** Migration 005: password recovery tokens. */
function passwordRecoveryEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaTableExists($pdo, 'password_reset_tokens');
}

/** Migration 006: notifications, preferences, outbox and reminders. */
function notificationsEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaTableExists($pdo, 'notifications')
        && schemaTableExists($pdo, 'notification_preferences')
        && schemaTableExists($pdo, 'email_outbox')
        && schemaTableExists($pdo, 'warranty_reminders')
        && schemaColumnExists($pdo, 'users', 'preferred_language');
}

/** Migration 007: categories, brands and catalog columns on products (Phase 6B). */
function catalogEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaTableExists($pdo, 'catalog_categories')
        && schemaTableExists($pdo, 'brands')
        && schemaColumnExists($pdo, 'products', 'slug')
        && schemaColumnExists($pdo, 'products', 'archived_at');
}

/** Migration 008: product variants with prices, and product images (Phase 6B). */
function variantsEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaTableExists($pdo, 'product_variants') && schemaTableExists($pdo, 'product_images');
}

/** Migration 009: serialized inventory units and their history (Phase 6B). */
function inventoryEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaColumnExists($pdo, 'product_items', 'stock_status')
        && schemaColumnExists($pdo, 'product_items', 'secondary_imei')
        && schemaTableExists($pdo, 'inventory_events');
}

/**
 * Migration 010 (optional): the database itself keeps every IMEI unique
 * across both SIM slots (registry table kept in step by three triggers).
 * Nothing depends on it; the API checks identifiers either way.
 */
function imeiRegistryEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    if (!schemaTableExists($pdo, 'product_item_imeis')) {
        return false;
    }
    $statement = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.triggers
         WHERE trigger_schema = DATABASE() AND event_object_table = 'product_items'
           AND trigger_name IN ('trg_product_items_imeis_insert', 'trg_product_items_imeis_update_release', 'trg_product_items_imeis_update_claim')"
    );
    return (int) $statement->fetchColumn() === 3;
}

/** Migration 011: storefront settings, delivery zones and customer accounts (Phase 6C/6D). */
function storefrontEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaColumnExists($pdo, 'users', 'email_verified_at')
        && schemaTableExists($pdo, 'email_verification_tokens')
        && schemaTableExists($pdo, 'store_settings')
        && schemaTableExists($pdo, 'delivery_zones')
        && schemaTableExists($pdo, 'customer_addresses')
        && schemaTableExists($pdo, 'wishlist_items');
}

/** Migration 012: carts, orders and demo payments (Phase 6E/6F). */
function ordersEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaTableExists($pdo, 'carts')
        && schemaTableExists($pdo, 'orders')
        && schemaTableExists($pdo, 'order_items')
        && schemaTableExists($pdo, 'order_item_units')
        && schemaTableExists($pdo, 'order_status_history')
        && schemaTableExists($pdo, 'demo_payments')
        && schemaTableExists($pdo, 'demo_refunds');
}

/** Migration 013: sale details on warranties and purchase linking (Phase 6D/6G). */
function salesWarrantyEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaColumnExists($pdo, 'warranties', 'order_item_unit_id')
        && schemaColumnExists($pdo, 'warranties', 'terms_so')
        && schemaColumnExists($pdo, 'customers', 'merged_into_customer_id')
        && schemaTableExists($pdo, 'purchase_link_codes')
        && schemaTableExists($pdo, 'account_link_reviews');
}

/** Migration 014: returns (Phase 6H). */
function returnsEnabled(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    return schemaTableExists($pdo, 'return_requests')
        && schemaColumnExists($pdo, 'demo_refunds', 'return_request_id');
}

/**
 * Migration 015 (RC3): the nine foreign keys whose column is also used by a CHECK
 * constraint or a generated column use ON UPDATE RESTRICT (MariaDB 10.11 refuses
 * ON UPDATE CASCADE there). Applied when all nine exist and none still cascades;
 * nothing in the application depends on it (identifiers never change).
 */
function foreignKeyUpdateRestrictApplied(?PDO $pdo = null): bool
{
    $pdo ??= schemaConnection();
    // All nine keys must exist (migrations 007-014) and all must use RESTRICT: on a database
    // without those migrations none of them exists, and 015 is not installed there either.
    $statement = $pdo->query(
        "SELECT COUNT(*) AS total, COALESCE(SUM(update_rule = 'RESTRICT'), 0) AS restricted
         FROM information_schema.referential_constraints
         WHERE constraint_schema = DATABASE()
           AND constraint_name IN ('fk_products_brand', 'fk_products_category', 'fk_product_images_product',
             'fk_replacements_decider', 'fk_replacements_item', 'fk_order_item_units_unit',
             'fk_demo_payments_order', 'fk_link_review_customer', 'fk_returns_unit')"
    );
    $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    return (int) ($row['total'] ?? 0) === 9 && (int) ($row['restricted'] ?? 0) === 9;
}

/** Online orders, the point of sale and returns need migrations 007-014 (010 stays optional). */
function requireCommerceSchema(PDO $pdo, bool $returns = false): void
{
    requireCatalogSchema($pdo);
    if (!storefrontEnabled($pdo) || !ordersEnabled($pdo) || !salesWarrantyEnabled($pdo) || ($returns && !returnsEnabled($pdo))) {
        apiError(503, 'MIGRATION_REQUIRED', 'Orders and store sales need database migrations 011, 012, 013' . ($returns ? ' and 014.' : '.'));
    }
}

/** Catalog management needs all three Phase 6B migrations. */
function requireCatalogSchema(PDO $pdo): void
{
    if (!catalogEnabled($pdo) || !variantsEnabled($pdo) || !inventoryEnabled($pdo)) {
        apiError(503, 'MIGRATION_REQUIRED', 'Catalog and inventory management needs database migrations 007, 008 and 009.');
    }
}

function requireSchemaFeature(bool $enabled, string $migration, string $feature): void
{
    if (!$enabled) {
        apiError(503, 'MIGRATION_REQUIRED', $feature . ' needs database migration ' . $migration . '.');
    }
}

function requireWarrantyTransferSchema(PDO $pdo): void
{
    if (!warrantyTransferEnabled($pdo)) {
        apiError(
            503,
            'MIGRATION_REQUIRED',
            'Replacement finalization needs database migration 001_warranty_transfer_links.sql.'
        );
    }
}

/** Index check for performance-only migrations (no behaviour depends on it). */
function schemaIndexExists(PDO $pdo, string $table, string $index): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.statistics
         WHERE table_schema = DATABASE() AND table_name = :table_name AND index_name = :index_name'
    );
    $statement->execute(['table_name' => $table, 'index_name' => $index]);
    return (int) $statement->fetchColumn() > 0;
}

/** Migration state for administrators (never exposed publicly). */
function schemaStatus(PDO $pdo): array
{
    return [
        '001_warranty_transfer_links' => warrantyTransferEnabled($pdo),
        '002_user_password_change_flag' => passwordChangeFlagEnabled($pdo),
        '003_audit_throttle_index' => schemaIndexExists($pdo, 'audit_logs', 'idx_audit_action_ip_time'),
        '004_replacement_coverage_audit_details' => replacementCoverageEnabled($pdo) && auditDetailsEnabled($pdo),
        '005_password_recovery' => passwordRecoveryEnabled($pdo),
        '006_notifications' => notificationsEnabled($pdo),
        '007_catalog_foundation' => catalogEnabled($pdo),
        '008_product_variants_images' => variantsEnabled($pdo),
        '009_inventory_units' => inventoryEnabled($pdo),
        '010_imei_registry' => imeiRegistryEnabled($pdo),
        '011_storefront_customers' => storefrontEnabled($pdo),
        '012_orders_demo_payments' => ordersEnabled($pdo),
        '013_sales_warranty_links' => salesWarrantyEnabled($pdo),
        '014_returns' => returnsEnabled($pdo),
        '015_foreign_key_update_restrict' => foreignKeyUpdateRestrictApplied($pdo),
    ];
}
