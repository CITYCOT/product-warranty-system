<?php
declare(strict_types=1);

/*
 * Shared helpers for tests that need a database: tests/api_integration.php and
 * tests/postman_replay.php. Including this file refuses to continue unless the
 * target database is named "test" or ends in "_test".
 */

const SCHEMA_TABLES = [
    'audit_logs', 'replacements', 'repairs', 'claim_status_history', 'claims', 'warranties',
    'product_items', 'products', 'customers', 'users', 'roles',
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
    ] as $sql) {
        foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_NUM) as $row) {
            $parts[] = implode('|', $row);
        }
    }
    return implode("\n", $parts);
}


function newPassword(): string
{
    return 'T' . bin2hex(random_bytes(8)) . '!x9';
}


function startServer(string $php, string $root, array $db, int $port, array $extraEnv = []): array
{
    $env = $extraEnv + getenv();
    $env['DB_NAME'] = $db['name'];
    $env['DB_HOST'] = $db['host'];
    $env['DB_PORT'] = $db['port'];
    $env['DB_USER'] = $db['user'];
    $env['DB_PASSWORD'] = $db['pass'];
    $env['APP_BASE_PATH'] = '/lab3';
    $env['APP_ENV'] = 'test';
    $env['APP_PUBLIC_URL'] = 'http://127.0.0.1:' . $port . '/lab3';
    $env['QR_VERIFY_MAX_IP_FAILURES'] = '5';
    $logFile = tempnam(sys_get_temp_dir(), 'dmdsrv');
    $process = proc_open(
        [$php, '-S', '127.0.0.1:' . $port, $root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'api_router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
        $pipes,
        $root,
        $env
    );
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

function stopServer($process): void
{
    if (is_resource($process)) {
        $status = proc_get_status($process);
        if (PHP_OS_FAMILY === 'Windows' && !empty($status['pid'])) {
            exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' >NUL 2>&1');
        }
        proc_terminate($process);
        proc_close($process);
    }
}
