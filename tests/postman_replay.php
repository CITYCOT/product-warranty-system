<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Runs postman/Dammaanad.postman_collection.json end to end without Newman.
 *
 * Usage:  C:\xampp\php\php.exe tests\postman_replay.php
 *
 *   1. Refuses any database not named "test" or "*_test" (tests/support.php).
 *   2. Recreates the Dammaanad tables in that database from database/database.sql
 *      and database/seed.sql, then adds the five accounts the collection expects
 *      (same emails as its variables) with passwords generated for this run.
 *   3. Serves the API, the collection and tests/postman_runner.html from the
 *      PHP built-in server and opens the runner in headless Microsoft Edge,
 *      which executes each request and its Postman test script in order.
 *   4. Prints every request and pm.test() result, then drops the tables again.
 *
 * The runner implements the subset of the Postman sandbox the collection uses
 * (pm.test, pm.expect, pm.response, pm.variables, pm.collectionVariables).
 * It counts like the Postman Runner: one test per pm.test() call. Script
 * errors outside pm.test() and requests without any pm.test() are reported
 * separately and fail the run. Passwords are never printed or written to the
 * repository; CSRF and QR tokens are masked in failure output.
 *
 * Environment (optional): EDGE_PATH, plus the TEST_DB_* variables of support.php.
 */

require __DIR__ . '/support.php';

$edge = getenv('EDGE_PATH') ?: 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
if (!is_file($edge)) {
    fwrite(STDERR, "Microsoft Edge was not found; set EDGE_PATH.\n");
    exit(2);
}

$pdo = pdoTest($db);
dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);

$collection = json_decode((string) file_get_contents($root . '/postman/Dammaanad.postman_collection.json'), true, 512, JSON_THROW_ON_ERROR);
$variables = [];
foreach ($collection['variable'] as $variable) {
    $variables[$variable['key']] = (string) $variable['value'];
}
$roles = array_column($pdo->query('SELECT id, name FROM roles')->fetchAll(), 'id', 'name');
$accounts = [
    'admin' => [$roles['administrator'], 'Replay Administrator'],
    'manager' => [$roles['manager'], 'Replay Manager'],
    'staff' => [$roles['staff'], 'Replay Staff'],
    'customer' => [$roles['customer'], 'Replay Customer'],
    'testUser' => [null, 'Role Test'],
];
$env = [];
$insert = $pdo->prepare('INSERT INTO users (role_id, full_name, email, password_hash) VALUES (:role, :name, :email, :hash)');
foreach ($accounts as $prefix => [$roleId, $name]) {
    $password = newPassword();
    $email = $variables[$prefix . 'Email'];
    $insert->execute(['role' => $roleId, 'name' => $name, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
    $env[$prefix . 'Password'] = $password;
    if ($prefix === 'customer') {
        $customerUserId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO customers (user_id, full_name, email) VALUES (:user, :name, :email)')
            ->execute(['user' => $customerUserId, 'name' => $name, 'email' => 'replay.customer@contact.example.test']);
        // Phase 6D: checkout needs a confirmed email address (the store folder places an order).
        $pdo->prepare('UPDATE users SET email_verified_at = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => $customerUserId]);
    }
}

$port = (int) (getenv('TEST_API_PORT') ?: random_int(19000, 19999));
$env['baseUrl'] = 'http://127.0.0.1:' . $port . '/lab3/api/v1';
$envFile = tempnam(sys_get_temp_dir(), 'dmdenv');
file_put_contents($envFile, json_encode($env));
$profileDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmd-edge-' . bin2hex(random_bytes(4));

// Phase 5C: any email goes to a private capture folder in the temp directory, removed afterwards.
$mailDir = testMailDirectory();
[$server, $serverLog] = startServer($php, $root, $db, $port, ['POSTMAN_ENV_FILE' => $envFile, 'MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $mailDir]);
$cleanup = static function () use (&$server, $pdo, $envFile, $serverLog, $profileDir, $mailDir): void {
    removeTestMailDirectory($mailDir);
    stopServer($server);
    $server = null;
    @unlink($envFile);
    dropSchemaTables($pdo);
    // The temporary Edge profile (only this run's dmd-edge-* folder in the temp dir).
    if (str_starts_with(basename($profileDir), 'dmd-edge-') && dirname($profileDir) === sys_get_temp_dir() && is_dir($profileDir)) {
        usleep(500000); // let Edge release its files
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($profileDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($profileDir);
    }
};
register_shutdown_function($cleanup);

$command = '"' . $edge . '" --headless=new --disable-gpu --no-first-run --no-default-browser-check'
    . ' --user-data-dir="' . $profileDir . '" --virtual-time-budget=300000 --dump-dom '
    . escapeshellarg('http://127.0.0.1:' . $port . '/lab3/tests/postman_runner.html') . ' 2>NUL';
$dom = (string) shell_exec($command);

$log = '';
if (preg_match('#<pre id="log">(.*?)</pre>#s', $dom, $match)) {
    $log = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5);
}
preg_match('#<p id="summary">(.*?)</p>#s', $dom, $summaryMatch);
$summary = html_entity_decode($summaryMatch[1] ?? 'no result', ENT_QUOTES | ENT_HTML5);
echo $log, "\n", $summary, "\n";

$serverText = (string) @file_get_contents($serverLog);
$phpErrors = preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $serverText);
echo 'API server PHP errors/warnings: ', $phpErrors, "\n";
@unlink($serverLog);

// Pass only when no pm.test() failed, no script threw outside a test, and
// every request registered at least one pm.test().
$ok = preg_match('/^RESULT requests=\d+ tests=\d+ passed=\d+ skipped=\d+ failed=0 errors=0 without_tests=0$/', trim($summary)) === 1
    && $phpErrors === 0;
$cleanup();
exit($ok ? 0 : 1);
