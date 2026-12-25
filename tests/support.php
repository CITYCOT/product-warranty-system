<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Shared helpers for tests that need a database: tests/api_integration.php and
 * tests/postman_replay.php. Including this file refuses to continue unless the
 * target database is named "test" or ends in "_test".
 */

const SCHEMA_TABLES = [
    // Phase 6C-6H storefront, order, sales and returns tables (they reference
    // orders, customers, products, product_items, warranties and users).
    'return_requests', 'account_link_reviews', 'purchase_link_codes',
    'demo_refunds', 'demo_payments', 'order_status_history', 'order_item_units', 'order_items', 'orders',
    'cart_items', 'carts', 'wishlist_items', 'customer_addresses', 'delivery_zones', 'store_settings',
    'email_verification_tokens',
    // Phase 6B catalog and inventory tables (they reference products, product_items and users).
    'product_item_imeis', 'inventory_events', 'product_images',
    // Phase 5C tables: they reference users and warranties.
    'notifications', 'notification_preferences', 'email_outbox', 'warranty_reminders', 'password_reset_tokens',
    'audit_logs', 'replacements', 'repairs', 'claim_status_history', 'claims', 'warranties',
    'product_items', 'product_variants', 'products', 'brands', 'catalog_categories', 'customers', 'users', 'roles',
];
const LAB05_SCHEMA_COMMIT = 'bc02331';

$root = dirname(__DIR__);
$php = PHP_BINARY;
$mysqlCli = getenv('MYSQL_CLI') ?: 'C:\\xampp\\mysql\\bin\\mysql.exe';
$db = [
    'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
    'port' => getenv('TEST_DB_PORT') ?: '3306',
    'name' => getenv('TEST_DB_NAME') ?: 'test',
    'user' => getenv('TEST_DB_USER') ?: 'root',
    'pass' => getenv('TEST_DB_PASS') ?: '',
];
if ($db['name'] !== 'test' && !str_ends_with($db['name'], '_test')) {
    fwrite(STDERR, "Refusing to run: database '{$db['name']}' is not a disposable test database.\n");
    exit(2);
}
// dammaanad_test is kept for manual Postman runs; these scripts drop and
// recreate tables, so they must never point at it.
if (in_array(strtolower($db['name']), ['dammaanad_db', 'dammaanad_test'], true)) {
    fwrite(STDERR, "Refusing to run: '{$db['name']}' is a protected database.\n");
    exit(2);
}

/*
 * Phase 6B final corrections: temporary resources of this test process.
 * Only files registered here are ever deleted, and only servers started here
 * are stopped. At exit (after every other shutdown function) the servers are
 * stopped first, so on Windows their log files are no longer open, and then
 * the registered files are removed. Nothing else in the temp folder is
 * touched. A process that is killed outright cannot run this; Ctrl+C in
 * e2e_replay.php --serve is handled.
 */
function testResources(): stdClass
{
    static $resources = null;
    return $resources ??= (object) ['files' => [], 'servers' => []];
}

/** Registers a file this process created, so it is removed at exit. */
function registerTestTempFile(string $path): string
{
    testResources()->files[$path] = true;
    return $path;
}

/** A new empty file in the temp folder, registered for removal. */
function createTestTempFile(string $prefix): string
{
    $path = tempnam(sys_get_temp_dir(), $prefix);
    if ($path === false) {
        throw new RuntimeException('Could not create a temporary file.');
    }
    return registerTestTempFile($path);
}

/** Removes a registered file (retrying briefly while Windows releases it); unregistered paths are ignored. */
function removeTestTempFile(string $path): void
{
    $resources = testResources();
    if (!isset($resources->files[$path])) {
        return;
    }
    for ($attempt = 0; $attempt < 20 && is_file($path) && !@unlink($path); $attempt++) {
        usleep(100000);
    }
    if (!is_file($path)) {
        unset($resources->files[$path]);
    }
}

function cleanupTestResources(): void
{
    $resources = testResources();
    foreach ($resources->servers as $process) {
        stopServer($process);
    }
    foreach (array_keys($resources->files) as $path) {
        removeTestTempFile($path);
    }
}
// Registered from a shutdown function, so it runs after the suites' own ones.
register_shutdown_function(static function (): void {
    register_shutdown_function('cleanupTestResources');
});


function pdoTest(array $db): PDO
{
    $pdo = new PDO(
        "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $name = $pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($name !== $db['name']) {
        throw new RuntimeException('Connected to an unexpected database.');
    }
    return $pdo;
}

function dropSchemaTables(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (SCHEMA_TABLES as $table) {
        $pdo->exec('DROP TABLE IF EXISTS `' . $table . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/** Runs an SQL script with the mysql client; CREATE DATABASE / USE lines are removed. */
function runSqlScript(string $sql, array $db, string $mysqlCli): void
{
    $sql = preg_replace('/^CREATE DATABASE[^;]*;/ms', '', $sql);
    $sql = preg_replace('/^USE\s+[^;]+;/mi', '', (string) $sql);
    if (preg_match('/dammaanad_db\b(?!_)/', preg_replace('/^--.*$/m', '', (string) $sql)) === 1) {
        throw new RuntimeException('Refusing to run SQL that references dammaanad_db.');
    }
    $command = [$mysqlCli, '-h', $db['host'], '-P', $db['port'], '-u', $db['user'], $db['name']];
    $env = getenv();
    if ($db['pass'] !== '') {
        $env['MYSQL_PWD'] = $db['pass'];
    }
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the mysql client.');
    }
    fwrite($pipes[0], (string) $sql);
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    $code = proc_close($process);
    if ($code !== 0) {
        throw new RuntimeException('SQL script failed: ' . trim((string) $error));
    }
}

function schemaFingerprint(PDO $pdo): string
{
    $parts = [];
    foreach ([
        "SELECT table_name, column_name, column_type, is_nullable, IFNULL(column_default, '-') FROM information_schema.columns WHERE table_schema = DATABASE() ORDER BY 1, 2",
        'SELECT DISTINCT table_name, index_name, non_unique FROM information_schema.statistics WHERE table_schema = DATABASE() ORDER BY 1, 2',
        'SELECT table_name, constraint_name, constraint_type FROM information_schema.table_constraints WHERE constraint_schema = DATABASE() ORDER BY 1, 2',
        // RC3: foreign key actions and columns, CHECK clauses and generated-column expressions
        // (an ON UPDATE CASCADE that MariaDB 10.11 refuses must not hide behind an equal constraint name).
        'SELECT table_name, constraint_name, referenced_table_name, update_rule, delete_rule FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() ORDER BY 1, 2',
        'SELECT table_name, constraint_name, column_name, ordinal_position, referenced_table_name, referenced_column_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL ORDER BY 1, 2, 4',
        'SELECT table_name, constraint_name, check_clause FROM information_schema.check_constraints WHERE constraint_schema = DATABASE() ORDER BY 1, 2',
        "SELECT table_name, column_name, extra, IFNULL(generation_expression, '-') FROM information_schema.columns WHERE table_schema = DATABASE() AND is_generated = 'ALWAYS' ORDER BY 1, 2",
        // Migration 010: triggers count as schema too (body compared with whitespace normalized).
        'SELECT event_object_table, trigger_name, action_timing, event_manipulation, action_order, action_statement FROM information_schema.triggers WHERE trigger_schema = DATABASE() ORDER BY 1, 2',
    ] as $sql) {
        foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_NUM) as $row) {
            $parts[] = (string) preg_replace('/\s+/', ' ', implode('|', $row));
        }
    }
    return implode("\n", $parts);
}


/**
 * RC3: foreign keys that rewrite a column (ON UPDATE CASCADE or SET NULL, ON DELETE SET NULL)
 * that a CHECK constraint or a generated column of the same table also uses. MariaDB 10.11
 * (the hosting server) refuses them with error 1901 (MDEV-30606); the local 10.4.32 accepts
 * them, so only this static check catches them here. Keyed by "table.constraint".
 */
function foreignKeyActionConflicts(PDO $pdo): array
{
    $columns = [];
    foreach ($pdo->query('SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_NUM) as [$table, $column]) {
        $columns[$table][] = $column;
    }
    $expressions = $pdo->query('SELECT table_name, CONCAT(\'CHECK \', constraint_name), check_clause FROM information_schema.check_constraints WHERE constraint_schema = DATABASE()
        UNION ALL SELECT table_name, CONCAT(\'generated \', column_name), generation_expression FROM information_schema.columns WHERE table_schema = DATABASE() AND is_generated = \'ALWAYS\'')->fetchAll(PDO::FETCH_NUM);
    $usedBy = [];
    foreach ($expressions as [$table, $what, $expression]) {
        foreach ($columns[$table] ?? [] as $column) {
            if (preg_match('/(?<![\w$])`?' . preg_quote($column, '/') . '`?(?![\w$])/i', (string) $expression) === 1) {
                $usedBy[$table][$column][] = $what;
            }
        }
    }
    $conflicts = [];
    foreach ($pdo->query('SELECT k.table_name, k.constraint_name, k.column_name, r.update_rule, r.delete_rule FROM information_schema.key_column_usage k
        JOIN information_schema.referential_constraints r ON r.constraint_schema = k.constraint_schema AND r.table_name = k.table_name AND r.constraint_name = k.constraint_name
        WHERE k.table_schema = DATABASE() AND k.referenced_table_name IS NOT NULL')->fetchAll(PDO::FETCH_NUM) as [$table, $name, $column, $update, $delete]) {
        if (isset($usedBy[$table][$column]) && (in_array($update, ['CASCADE', 'SET NULL'], true) || $delete === 'SET NULL')) {
            $conflicts[$table . '.' . $name] = $column . ': ON UPDATE ' . $update . ', ON DELETE ' . $delete . '; used by ' . implode(', ', array_unique($usedBy[$table][$column]));
        }
    }
    ksort($conflicts);
    return $conflicts;
}


/**
 * RC3: true when this server refuses ON UPDATE CASCADE on a column that a CHECK constraint
 * uses (MDEV-30606: MariaDB 10.11 refuses it, the local 10.4.32 accepts it). Probed with two
 * scratch tables in the test database, removed at once; the answer is kept per connection.
 */
function serverRefusesCascadeOnCheckedColumns(PDO $pdo): bool
{
    static $answers = [];
    $key = spl_object_id($pdo);
    if (isset($answers[$key])) {
        return $answers[$key];
    }
    $pdo->exec('DROP TABLE IF EXISTS rc3_probe_child, rc3_probe_parent');
    $pdo->exec('CREATE TABLE rc3_probe_parent (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
    try {
        $pdo->exec('CREATE TABLE rc3_probe_child (id INT NOT NULL PRIMARY KEY, parent_id INT NULL, CONSTRAINT rc3_probe_check CHECK (parent_id IS NULL OR parent_id > 0),
            CONSTRAINT rc3_probe_fk FOREIGN KEY (parent_id) REFERENCES rc3_probe_parent (id) ON UPDATE CASCADE ON DELETE RESTRICT) ENGINE=InnoDB');
        $refuses = false;
    } catch (PDOException $exception) {
        // 1901 on MariaDB; 3823 is MySQL's error for the same rule.
        if (!in_array((int) ($exception->errorInfo[1] ?? 0), [1901, 3823], true)) {
            throw $exception;
        }
        $refuses = true;
    } finally {
        $pdo->exec('DROP TABLE IF EXISTS rc3_probe_child, rc3_probe_parent');
    }
    return $answers[$key] = $refuses;
}

/**
 * RC3: the historical schemas these suites start from (Lab 05, Phase 5E, RC2) were written for
 * MariaDB 10.4 and cannot be created on a server that refuses their nine ON UPDATE CASCADE keys.
 * Only on such a server are those nine keys loaded with ON UPDATE RESTRICT, exactly the state
 * migration 015 leaves; on MariaDB 10.4 the SQL is returned unchanged.
 */
function historicalSchemaForServer(string $sql, PDO $pdo): string
{
    if (!serverRefusesCascadeOnCheckedColumns($pdo)) {
        return $sql;
    }
    foreach (['fk_products_brand', 'fk_products_category', 'fk_product_images_product', 'fk_replacements_decider', 'fk_replacements_item',
        'fk_order_item_units_unit', 'fk_demo_payments_order', 'fk_link_review_customer', 'fk_returns_unit'] as $key) {
        $sql = (string) preg_replace('/(\bCONSTRAINT ' . $key . '\b[^,;]*?ON UPDATE )CASCADE\b/s', '$1RESTRICT', $sql);
    }
    return $sql;
}


function newPassword(): string
{
    return 'T' . bin2hex(random_bytes(8)) . '!x9';
}


/**
 * PHP options for the test server that load the GD image extension when the
 * local php.ini leaves it disabled (Phase 6B image uploads). Only a
 * command-line flag for the test process; php.ini is not changed.
 */
function gdServerOptions(string $php): array
{
    if (extension_loaded('gd')) {
        return [];
    }
    $extensionFile = dirname($php) . DIRECTORY_SEPARATOR . 'ext' . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php_gd.dll' : 'gd.so');
    return is_file($extensionFile) ? ['-d', 'extension=gd'] : [];
}

/**
 * Starts the PHP built-in server for the API (and, with E2E_WEB=1, the web
 * app). $phpOptions defaults to gdServerOptions(): image uploads work as on
 * the hosting server; pass [] to test a server without GD.
 */
function startServer(string $php, string $root, array $db, int $port, array $extraEnv = [], ?array $phpOptions = null): array
{
    $phpOptions ??= gdServerOptions($php);
    $env = $extraEnv + getenv();
    $env['DB_NAME'] = $db['name'];
    $env['DB_HOST'] = $db['host'];
    $env['DB_PORT'] = $db['port'];
    $env['DB_USER'] = $db['user'];
    $env['DB_PASSWORD'] = $db['pass'];
    $env['APP_BASE_PATH'] = '/lab3';
    // Phase 6K: never read a developer's private settings file (config/settings.php) in tests.
    $env['DAMMAANAD_SETTINGS_FILE'] = $extraEnv['DAMMAANAD_SETTINGS_FILE'] ?? 'none';
    // Tests may override these three explicitly (production and HTTPS checks).
    $env['APP_ENV'] = $extraEnv['APP_ENV'] ?? 'test';
    $env['APP_PUBLIC_URL'] = $extraEnv['APP_PUBLIC_URL'] ?? 'http://127.0.0.1:' . $port . '/lab3';
    $env['QR_VERIFY_MAX_IP_FAILURES'] = $extraEnv['QR_VERIFY_MAX_IP_FAILURES'] ?? '5';
    $logFile = createTestTempFile('dmdsrv');
    $process = proc_open(
        array_merge([$php], $phpOptions, ['-S', '127.0.0.1:' . $port, $root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'api_router.php']),
        [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
        $pipes,
        $root,
        $env
    );
    if (is_resource($process)) {
        testResources()->servers[(int) $process] = $process;
    }
    for ($i = 0; $i < 50; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if ($socket) {
            fclose($socket);
            return [$process, $logFile];
        }
        usleep(100000);
    }
    throw new RuntimeException('The PHP built-in server did not start.');
}

/** YYYY-MM-DD plus whole calendar days (test data dates). */
function addCalendarDaysTest(string $date, int $days): string
{
    return (new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone('UTC')))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
}

/** A synthetic 15-digit IMEI with a valid Luhn check digit (Phase 5C). */
function luhnImei(string $first14): string
{
    if (preg_match('/^\d{14}$/', $first14) !== 1) {
        throw new InvalidArgumentException('luhnImei needs 14 digits.');
    }
    $sum = 0;
    for ($i = 0; $i < 14; $i++) {
        $digit = (int) $first14[$i];
        if ($i % 2 === 1) {
            $digit *= 2;
            $digit = intdiv($digit, 10) + $digit % 10;
        }
        $sum += $digit;
    }
    return $first14 . ((10 - $sum % 10) % 10);
}

/** A private, empty folder for captured test emails (outside the project). */
function testMailDirectory(): string
{
    $folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdmail-' . bin2hex(random_bytes(6));
    mkdir($folder, 0700, true);
    return $folder;
}

function removeTestMailDirectory(string $folder): void
{
    if ($folder === '' || !is_dir($folder) || !str_contains(basename($folder), 'dmdmail-')) {
        return;
    }
    foreach (glob($folder . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($folder);
}

/**
 * Runs a command-line tool of the project (cli/...) against the disposable
 * test database. Returns [exit code, stdout, stderr].
 */
function runCliTool(string $php, string $root, array $db, array $arguments, array $extraEnv = []): array
{
    $env = $extraEnv + getenv();
    $env['DB_NAME'] = $db['name'];
    $env['DB_HOST'] = $db['host'];
    $env['DB_PORT'] = $db['port'];
    $env['DB_USER'] = $db['user'];
    $env['DB_PASSWORD'] = $db['pass'];
    $env['APP_ENV'] = $extraEnv['APP_ENV'] ?? 'test';
    $env['DAMMAANAD_SETTINGS_FILE'] = $extraEnv['DAMMAANAD_SETTINGS_FILE'] ?? 'none';
    $process = proc_open(array_merge([$php], $arguments), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), (string) $out, (string) $err];
}

function stopServer($process): void
{
    if (is_resource($process)) {
        unset(testResources()->servers[(int) $process]);
        $status = proc_get_status($process);
        if (PHP_OS_FAMILY === 'Windows' && !empty($status['pid'])) {
            exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' >NUL 2>&1');
        }
        proc_terminate($process);
        proc_close($process);
    }
}

/**
 * Runs database/integrity_audit.sql (Phase 5B) inside a READ ONLY transaction
 * and returns its findings: [['check' => ..., 'record' => ..., 'detail' => ...]].
 * Only SELECT statements are accepted, so the audit can never change data.
 */
function runIntegrityAudit(PDO $pdo, string $root): array
{
    $sql = (string) file_get_contents($root . '/database/integrity_audit.sql');
    $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
    $statements = array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', $sql)), static fn (string $part): bool => $part !== ''));
    $findings = [];
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        foreach ($statements as $statement) {
            if (preg_match('/^SELECT\b/i', $statement) !== 1) {
                throw new RuntimeException('integrity_audit.sql may contain SELECT statements only.');
            }
            foreach ($pdo->query($statement)->fetchAll(PDO::FETCH_NUM) as [$check, $record, $detail]) {
                $findings[] = ['check' => (string) $check, 'record' => (string) $record, 'detail' => (string) $detail];
            }
        }
    } finally {
        $pdo->exec('ROLLBACK');
    }
    return $findings;
}

/** Corrections for the disposable copy of seed.sql only (see tests/fixtures/README.md). */
/** Phase 5B test-only corrections; Phase 5C uses them only to compare the old seed (tests/data_audit.php). */
function applySeedFixtureCorrections(array $db, string $root, string $mysqlCli): void
{
    runSqlScript((string) file_get_contents($root . '/tests/fixtures/seed_corrections.sql'), $db, $mysqlCli);
}
