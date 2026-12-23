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
    ];
}
