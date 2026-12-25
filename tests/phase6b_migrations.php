<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Phase 6B migration checks, the last section of tests/api_integration.php
 * (same scope: check(), section(), $pdo, $db, $root, $mysqlCli).
 *
 * 1. Loads the schema of the last Phase 5E commit (before 007-009) with the
 *    synthetic seed data, and records a hash of every existing row.
 * 2. Applies migrations 007, 008, 009 and 010 twice: no existing value changes,
 *    existing units stay untracked, nothing is published, and the schema
 *    equals a fresh database/database.sql.
 * 3. Runs the documented manual rollback (section C of 010, 009, 008, 007): the
 *    schema and data equal the state before the upgrade.
 * 4. Applies the migrations again after the rollback.
 * Everything runs in the disposable test database.
 */

if (!isset($pdo, $db, $root, $mysqlCli)) {
    fwrite(STDERR, "Run tests/api_integration.php; this file is part of it.\n");
    exit(1);
}

const PHASE5E_SCHEMA_COMMIT = 'c0815da';

section('Phase 6B-RC3 - upgrade of a Phase 5E database with data (migrations 007-015), and rollback');
$phase5eSchema = shell_exec('git -C ' . escapeshellarg($root) . ' show ' . PHASE5E_SCHEMA_COMMIT . ':database/database.sql');
if (!is_string($phase5eSchema) || !str_contains($phase5eSchema, 'CREATE TABLE')) {
    echo "  SKIP  the Phase 5E schema is not available from git; upgrade checks skipped\n";
    return;
}
$migrationFile = static fn (string $prefix): string => (string) (glob($root . '/database/migrations/' . $prefix . '_*.sql')[0] ?? '');
/** The commented statements of a migration's section C (manual rollback). */
$rollbackSql = static function (string $prefix) use ($migrationFile): string {
    $text = (string) file_get_contents($migrationFile($prefix));
    $start = strpos($text, '-- C. MANUAL ROLLBACK');
    if ($start === false) {
        throw new RuntimeException('Migration ' . $prefix . ' has no rollback section.');
    }
    $statements = [];
    foreach (preg_split('/\R/', substr($text, $start)) ?: [] as $line) {
        if (preg_match('/^-- ((?:ALTER|DROP|DELETE) .+;)\s*$/', $line, $match) === 1) {
            $statements[] = $match[1];
        }
    }
    return implode("\n", $statements) . "\n";
};
$originalColumns = [];
/** A hash of every row of the tables that existed before 007, using only their original columns. */
$dataHash = static function () use ($pdo, &$originalColumns): array {
    $hashes = [];
    foreach ($originalColumns as $table => $columns) {
        $rows = array_map('json_encode', $pdo->query('SELECT `' . implode('`, `', $columns) . '` FROM `' . $table . '`')->fetchAll(PDO::FETCH_NUM));
        sort($rows);
        $hashes[$table] = count($rows) . ':' . hash('sha256', implode("\n", $rows));
    }
    return $hashes;
};

dropSchemaTables($pdo);
runSqlScript(historicalSchemaForServer($phase5eSchema, $pdo), $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
foreach ($pdo->query("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = DATABASE() ORDER BY table_name, ordinal_position")->fetchAll(PDO::FETCH_NUM) as [$table, $column]) {
    $originalColumns[$table][] = $column;
}
$beforeSchema = schemaFingerprint($pdo);
$beforeData = $dataHash();
$units = (int) $pdo->query('SELECT COUNT(*) FROM product_items')->fetchColumn();
$warranties = (int) $pdo->query('SELECT COUNT(*) FROM warranties')->fetchColumn();
check('6B upgrade: Phase 5E schema with seed data loaded', $units > 0 && $warranties > 0 && !isset($originalColumns['product_variants']), $units . ' units, ' . $warranties . ' warranties');

$applyNew = static function () use ($migrationFile, $db, $mysqlCli): void {
    foreach (['007', '008', '009', '010', '011', '012', '013', '014', '015'] as $prefix) {
        runSqlScript((string) file_get_contents($migrationFile($prefix)), $db, $mysqlCli);
    }
};
$applyNew();
$applyNew();
check('Migrations 007-015 apply twice on a Phase 5E database with data', true);
$registered = (int) $pdo->query('SELECT COUNT(*) FROM product_item_imeis')->fetchColumn();
$inUse = (int) $pdo->query('SELECT COUNT(imei) + COUNT(secondary_imei) FROM product_items')->fetchColumn();
$mismatches = $pdo->query("SELECT CONCAT('missing ', pi.id, ' primary ', pi.imei) FROM product_items pi
        LEFT JOIN product_item_imeis r ON r.product_item_id = pi.id AND r.slot = 'primary' AND r.imei = pi.imei WHERE pi.imei IS NOT NULL AND r.imei IS NULL
        UNION ALL SELECT CONCAT('missing ', pi.id, ' secondary ', pi.secondary_imei) FROM product_items pi
        LEFT JOIN product_item_imeis r ON r.product_item_id = pi.id AND r.slot = 'secondary' AND r.imei = pi.secondary_imei WHERE pi.secondary_imei IS NOT NULL AND r.imei IS NULL
        UNION ALL SELECT CONCAT('extra ', r.product_item_id, ' ', r.slot, ' ', r.imei) FROM product_item_imeis r LEFT JOIN product_items pi ON pi.id = r.product_item_id
        WHERE pi.id IS NULL OR (r.slot = 'primary' AND NOT (pi.imei <=> r.imei)) OR (r.slot = 'secondary' AND NOT (pi.secondary_imei <=> r.imei))")->fetchAll(PDO::FETCH_COLUMN);
check('Migration 010 registers every existing IMEI exactly (unit, slot and value, both directions; also when applied twice)', $mismatches === [] && $registered === $inUse && $inUse > 0, $registered . ' / ' . $inUse . ' ' . implode('; ', array_slice($mismatches, 0, 3)));
// Section B must not change anything before its conflict guard and privilege probe have passed.
$sectionB = (string) preg_replace('/^--.*$/m', '', substr((string) file_get_contents($migrationFile('010')), (int) strpos((string) file_get_contents($migrationFile('010')), '-- B. MIGRATION')));
preg_match_all('/^\s*(SET|CREATE TRIGGER|DROP TRIGGER|CREATE TABLE|INSERT|DELETE|UPDATE|ALTER)\b/m', $sectionB, $statements);
check('010 section B order: conflict guard, privilege probe (create, drop), then the first change', array_slice($statements[1], 0, 4) === ['SET', 'CREATE TRIGGER', 'DROP TRIGGER', 'CREATE TABLE'], implode(', ', array_slice($statements[1], 0, 6)));
check('010 section B never writes to product_items itself', preg_match('/^\s*(INSERT INTO|UPDATE|DELETE FROM|ALTER TABLE)\s+product_items\b/mi', $sectionB) === 0);
$triggers = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE() AND event_object_table = 'product_items'")->fetchColumn();
check('Migration 010 creates its three triggers and leaves no privilege probe behind', $triggers === 3, (string) $triggers);
check('No existing value changes during the upgrade', $dataHash() === $beforeData, json_encode(array_keys(array_diff_assoc($dataHash(), $beforeData))));
$tracked = (int) $pdo->query('SELECT COUNT(*) FROM product_items WHERE variant_id IS NOT NULL OR stock_status IS NOT NULL')->fetchColumn();
check('Existing units stay untracked (no invented stock status)', $tracked === 0, (string) $tracked);
$published = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_published = 1 OR is_featured = 1 OR brand_id IS NOT NULL OR slug IS NOT NULL')->fetchColumn();
check('Existing products are not published, featured or linked by the upgrade', $published === 0, (string) $published);
$categories = (int) $pdo->query('SELECT COUNT(*) FROM catalog_categories')->fetchColumn();
$empty = (int) $pdo->query('SELECT (SELECT COUNT(*) FROM brands) + (SELECT COUNT(*) FROM product_variants) + (SELECT COUNT(*) FROM product_images) + (SELECT COUNT(*) FROM inventory_events)
    + (SELECT COUNT(*) FROM store_settings) + (SELECT COUNT(*) FROM delivery_zones) + (SELECT COUNT(*) FROM orders) + (SELECT COUNT(*) FROM demo_payments)
    + (SELECT COUNT(*) FROM purchase_link_codes) + (SELECT COUNT(*) FROM return_requests)')->fetchColumn();
check('The upgrade adds the six categories and no other rows (no zones, settings, orders or payments invented)', $categories === 6 && $empty === 0, $categories . ' / ' . $empty);
$unverified = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE email_verified_at IS NOT NULL OR self_registered_at IS NOT NULL')->fetchColumn();
check('Existing accounts are not marked as confirmed or self-registered by the upgrade', $unverified === 0, (string) $unverified);
$upgradedSchema = schemaFingerprint($pdo);
$broken = (int) $pdo->query('SELECT COUNT(*) FROM warranties w LEFT JOIN product_items i ON i.id = w.product_item_id WHERE i.id IS NULL')->fetchColumn();
check('Every warranty still points at its unit', $broken === 0, (string) $broken);

// 015's rollback restores ON UPDATE CASCADE, which a server such as MariaDB 10.11 refuses (documented
// in its section C); there the Phase 5E schema was loaded with RESTRICT, so 015 has nothing to undo.
$refusesCascade = serverRefusesCascadeOnCheckedColumns($pdo);
if ($refusesCascade) {
    echo "  NOTE  this server refuses ON UPDATE CASCADE on checked columns: 015's rollback is not applicable here and is skipped\n";
}
foreach ($refusesCascade ? ['014', '013', '012', '011', '010', '009', '008', '007'] : ['015', '014', '013', '012', '011', '010', '009', '008', '007'] as $prefix) {
    runSqlScript($rollbackSql($prefix), $db, $mysqlCli);
}
check('The documented rollback (015 down to 007) restores the Phase 5E schema (triggers and foreign key actions included)', schemaFingerprint($pdo) === $beforeSchema);
check('...and every row is as before the upgrade', $dataHash() === $beforeData);
$applyNew();
check('The migrations apply again after a rollback', schemaFingerprint($pdo) === $upgradedSchema && $dataHash() === $beforeData);

dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
check('The upgraded schema equals a fresh database/database.sql', schemaFingerprint($pdo) === $upgradedSchema);
$freshSchema = schemaFingerprint($pdo);
$freshConflicts = foreignKeyActionConflicts($pdo);
check('database/database.sql has no foreign key that MariaDB 10.11 refuses (ON UPDATE CASCADE or SET NULL on a column used by a CHECK constraint or a generated column)', $freshConflicts === [], json_encode($freshConflicts));

// RC3: a database installed from the RC2 schema (commit 03036c0) on MariaDB 10.4, with data,
// upgrades with migration 015 alone: nine foreign keys from ON UPDATE CASCADE to ON UPDATE RESTRICT.
const RC2_SCHEMA_COMMIT = '03036c0';
const RC3_RESTRICT_KEYS = ['account_link_reviews.fk_link_review_customer', 'demo_payments.fk_demo_payments_order', 'order_item_units.fk_order_item_units_unit',
    'product_images.fk_product_images_product', 'products.fk_products_brand', 'products.fk_products_category', 'replacements.fk_replacements_decider',
    'replacements.fk_replacements_item', 'return_requests.fk_returns_unit'];
$rc2Schema = shell_exec('git -C ' . escapeshellarg($root) . ' show ' . RC2_SCHEMA_COMMIT . ':database/database.sql');
if (!is_string($rc2Schema) || !str_contains($rc2Schema, 'CREATE TABLE')) {
    echo "  SKIP  the RC2 schema is not available from git; the migration 015 checks are skipped\n";
    return;
}
if ($refusesCascade) {
    echo "  SKIP  this server refuses the RC2 definitions (ERROR 1901), so no RC2 database with them can exist here; the 015 conversion checks need MariaDB 10.4\n";
    return;
}
section('RC3 - migration 015 on an RC2 database with data (MariaDB 10.11 compatibility)');
require_once $root . '/api/helpers/schema.php'; // foreignKeyUpdateRestrictApplied(): the dashboard's 015 status
/** Every row of every table, all columns. */
$allRows = static function () use ($pdo): array {
    $hashes = [];
    foreach ($pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY 1')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $rows = array_map('json_encode', $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(PDO::FETCH_NUM));
        sort($rows);
        $hashes[$table] = count($rows) . ':' . hash('sha256', implode("\n", $rows));
    }
    return $hashes;
};
/** Update rule and delete rule of the nine keys. */
$nineRules = static function () use ($pdo): array {
    $rules = $pdo->query("SELECT CONCAT(table_name, '.', constraint_name), CONCAT(update_rule, '/', delete_rule) FROM information_schema.referential_constraints
        WHERE constraint_schema = DATABASE() AND CONCAT(table_name, '.', constraint_name) IN ('" . implode("', '", RC3_RESTRICT_KEYS) . "')")->fetchAll(PDO::FETCH_KEY_PAIR);
    ksort($rules, SORT_STRING);
    return $rules;
};
dropSchemaTables($pdo);
runSqlScript($rc2Schema, $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
$rc2Conflicts = foreignKeyActionConflicts($pdo);
check('The compatibility check finds exactly the nine refused foreign keys in the RC2 schema', array_keys($rc2Conflicts) === RC3_RESTRICT_KEYS
    && array_values($nineRules()) === array_fill(0, 9, 'CASCADE/RESTRICT'), json_encode(array_keys($rc2Conflicts)));
// A linked product, and proof that RC2 cascades an identifier change (MariaDB 10.4).
$pdo->exec("INSERT INTO brands (name, slug) VALUES ('RC3 Check Brand', 'rc3-check-brand')");
$brandId = (int) $pdo->lastInsertId();
$productId = (int) $pdo->query('SELECT MIN(id) FROM products')->fetchColumn();
$pdo->prepare('UPDATE products SET brand_id = ?, category_id = (SELECT MIN(id) FROM catalog_categories) WHERE id = ?')->execute([$brandId, $productId]);
$pdo->prepare('UPDATE brands SET id = ? WHERE id = ?')->execute([$brandId + 1000, $brandId]);
$cascaded = (int) $pdo->query('SELECT brand_id FROM products WHERE id = ' . $productId)->fetchColumn();
check('RC2 (before 015): changing a referenced identifier is cascaded to the product', $productId > 0 && $cascaded === $brandId + 1000, $cascaded . ' / ' . ($brandId + 1000));
check('RC2 (before 015): the dashboard status reports 015 as not installed', foreignKeyUpdateRestrictApplied($pdo) === false);
$rc2Fingerprint = schemaFingerprint($pdo);
$rc2Rows = $allRows();
runSqlScript((string) file_get_contents($migrationFile('015')), $db, $mysqlCli);
runSqlScript((string) file_get_contents($migrationFile('015')), $db, $mysqlCli);
check('Migration 015 applies twice on an RC2 database with data', true);
$after015 = foreignKeyActionConflicts($pdo);
check('After 015 the nine keys use ON UPDATE RESTRICT, ON DELETE RESTRICT is unchanged, and no refused foreign key remains', $after015 === []
    && array_keys($nineRules()) === RC3_RESTRICT_KEYS && array_values($nineRules()) === array_fill(0, 9, 'RESTRICT/RESTRICT'), json_encode([$after015, $nineRules()]));
check('Migration 015 changes no row (every column of every table)', $allRows() === $rc2Rows, json_encode(array_keys(array_diff_assoc($allRows(), $rc2Rows))));
check('After 015 the dashboard status reports it as installed', foreignKeyUpdateRestrictApplied($pdo) === true);
check('After 015 the schema equals a fresh database/database.sql (columns, indexes, unique keys, CHECK clauses, generated columns, foreign key actions, triggers)', schemaFingerprint($pdo) === $freshSchema);
$refused = '';
try {
    $pdo->prepare('UPDATE brands SET id = ? WHERE id = ?')->execute([$brandId + 2000, $brandId + 1000]);
} catch (PDOException $exception) {
    $refused = (string) ($exception->errorInfo[1] ?? '');
}
check('After 015 changing a referenced identifier is refused (error 1451) and the product keeps its brand', $refused === '1451'
    && (int) $pdo->query('SELECT brand_id FROM products WHERE id = ' . $productId)->fetchColumn() === $brandId + 1000, $refused);
runSqlScript($rollbackSql('015'), $db, $mysqlCli);
check('The documented rollback of 015 restores the RC2 definitions on MariaDB 10.4', schemaFingerprint($pdo) === $rc2Fingerprint && $allRows() === $rc2Rows);
check('...and the dashboard status reports 015 as not installed again', foreignKeyUpdateRestrictApplied($pdo) === false);
runSqlScript((string) file_get_contents($migrationFile('015')), $db, $mysqlCli);
check('...and 015 applies again after the rollback', schemaFingerprint($pdo) === $freshSchema && $allRows() === $rc2Rows);
dropSchemaTables($pdo);
// The status needs all nine keys: a database without them (here: no tables at all) is not "installed".
check('The dashboard status reports 015 as not installed where the nine keys do not exist', foreignKeyUpdateRestrictApplied($pdo) === false);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
check('...and as installed on a fresh database/database.sql', foreignKeyUpdateRestrictApplied($pdo) === true);
