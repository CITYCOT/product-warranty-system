<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Browser end-to-end tests for the web frontend (Lab 06 Phase 3).
 *
 * Usage:
 *   C:\xampp\php\php.exe tests\e2e_replay.php            run every scenario in headless Edge
 *   C:\xampp\php\php.exe tests\e2e_replay.php --serve    keep a local server running for manual
 *                                                        checks (Ctrl+C to stop; tables dropped then)
 *
 *   1. Refuses any database not named "test" or "*_test", and the protected
 *      dammaanad_db / dammaanad_test (tests/support.php).
 *   2. Recreates the Dammaanad tables from database/database.sql and seed.sql,
 *      (Phase 5C: the seed includes the reviewed data corrections),
 *      then adds one account per role plus a roleless account, with passwords
 *      generated for this run only.
 *   3. Serves the API and web/ from the PHP built-in server (tests/api_router.php
 *      with E2E_WEB=1) and opens tests/e2e_runner.html in headless Microsoft
 *      Edge once per scenario group. The runner signs in through the real
 *      login form inside an iframe and checks each screen.
 *   4. Prints every check, runs the read-only database/integrity_audit.sql on
 *      everything the groups created (it must find nothing), then drops the
 *      tables again.
 *
 * Firefox (Phase 5B): set E2E_BROWSER=firefox to run the same groups in
 * headless Mozilla Firefox over WebDriver BiDi (tests/cdp.php), with a
 * throw-away profile and -no-remote. FIREFOX_PATH overrides the default
 * (the Microsoft Store alias in %LOCALAPPDATA%\Microsoft\WindowsApps).
 *
 * Phase 5C adds the recovery group (forgot-password and reset pages, with the
 * link read from the local mail capture) and the notifications group (bell,
 * notification centre, preferences, IMEI check digit).
 *
 * Phase 5D adds the phase5d group: QR verification states and the public
 * link (code removed from the address bar), the streamed "Download all
 * matching rows" export with Cancel (the file is captured in memory, never
 * saved), and 412/1536 px layouts.
 *
 * Phase 5E adds the phase5e group: the fixes from the final four-role review
 * (QR and reset links opened in the same tab, targeted screen announcements,
 * claim wording per role, sidebar, dashboard cards, phone identifiers and the
 * phone bottom bar), across four roles, both languages and both themes.
 *
 * Phase 6B adds the phase6b group: store catalog and inventory screens for
 * the four roles (create, variants and prices, photo upload, publication,
 * receiving units, status changes, read-only views, refused access), in both
 * languages and themes at 360-1920 px. The catalog plan and the fictional
 * fixture set (cli/catalog_seed.php) are loaded into the test database, and
 * uploaded photos go to a temporary folder removed afterwards.
 *
 * Phase 6C adds the phase6c group: the public storefront and the online
 * order journey (new-visitor Somali default, shop filters, product page with
 * a licensed photo, guest cart, registration and the emailed confirmation
 * link, checkout, simulated payment, staff hand-over starting the warranty,
 * "My devices"), role limits, and the storefront at 360-1920 px in both
 * languages and themes. When it is requested, the store catalog (47 models,
 * demo prices, synthetic units, demo delivery zones and the licensed photos)
 * is seeded too, with the photos copied into the run's temporary folder.
 * Since Phase 6C, Somali is the default for a new visitor; the runner picks
 * English before the other groups, as a visitor who chose it would.
 *
 * Groups are independent (Phase 5B): each creates its own records, so any
 * subset runs in any order, e.g.  tests\e2e_replay.php manager,staff
 *
 * Passwords are never printed. In --serve mode they are written to the file
 * named by E2E_SERVE_FILE (default: a file in the system temp directory).
 */

require __DIR__ . '/support.php';
require __DIR__ . '/cdp.php';

$serve = in_array('--serve', $argv, true);
$browser = strtolower((string) (getenv('E2E_BROWSER') ?: 'edge'));
$edge = getenv('EDGE_PATH') ?: 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
$firefox = getenv('FIREFOX_PATH') ?: getenv('LOCALAPPDATA') . '\\Microsoft\\WindowsApps\\firefox.exe';
// The Store install is an app execution alias: lstat() sees it, is_file() does not.
if (!$serve && $browser === 'firefox' && !is_file($firefox) && @lstat($firefox) === false) {
    fwrite(STDERR, "Mozilla Firefox was not found; set FIREFOX_PATH.\n");
    exit(2);
}
if (!$serve && $browser !== 'firefox' && !is_file($edge)) {
    fwrite(STDERR, "Microsoft Edge was not found; set EDGE_PATH.\n");
    exit(2);
}

$groups = $argv[1] ?? '';
$groups = $groups !== '' && $groups[0] !== '-' ? explode(',', $groups) : ['public', 'roles', 'shell', 'staff', 'manager', 'replacement', 'admin', 'customer', 'responsive', 'recovery', 'notifications', 'phase5d', 'phase5e', 'phase6b', 'phase6c'];

$pdo = pdoTest($db);
dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
// Phase 5C: database/seed.sql now contains the reviewed corrections itself
// (tests/data_audit.php proves it has no integrity findings).
// Phase 6B: the 47-model catalog plan (drafts) and the fictional fixtures.
foreach (['plan', 'fixtures'] as $seedSet) {
    [$seedCode, , $seedError] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', $seedSet, '--apply', '--json']);
    if ($seedCode !== 0) {
        fwrite(STDERR, "Catalog seed ({$seedSet}) failed: " . trim($seedError) . "\n");
        exit(1);
    }
}

$roles = array_column($pdo->query('SELECT id, name FROM roles')->fetchAll(), 'id', 'name');
$accounts = [
    'admin' => [$roles['administrator'], 'Hodan Administrator', 'e2e.admin@example.test'],
    'manager' => [$roles['manager'], 'Ayaan Manager', 'e2e.manager@example.test'],
    'staff' => [$roles['staff'], 'Farah Staff', 'e2e.staff@example.test'],
    'customer' => [$roles['customer'], 'Sahra Customer', 'e2e.customer@example.test'],
    'roleless' => [null, 'Roleless Person', 'e2e.roleless@example.test'],
    // Phase 5C: own accounts for the recovery group (its password is reset) and
    // the notifications group (it receives many notices), so no other group sees them.
    'recovery' => [$roles['staff'], 'Recovery Staff', 'e2e.recovery@example.test'],
    'notified' => [$roles['customer'], 'Nimco Notified', 'e2e.notified@example.test'],
    // Phase 5E: own account for the same-tab reset-link checks (its password is reset).
    'resetlink' => [$roles['staff'], 'Resetlink Staff', 'e2e.resetlink@example.test'],
];
$env = [];
$insert = $pdo->prepare('INSERT INTO users (role_id, full_name, email, password_hash) VALUES (:role, :name, :email, :hash)');
foreach ($accounts as $key => [$roleId, $name, $email]) {
    $password = newPassword();
    $insert->execute(['role' => $roleId, 'name' => $name, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    $env[$key] = ['email' => $email, 'password' => $password, 'name' => $name, 'id' => $userId];
    if ($key === 'customer' || $key === 'notified') {
        $pdo->prepare('INSERT INTO customers (user_id, full_name, phone, email) VALUES (:user, :name, :phone, :email)')
            ->execute(['user' => $userId, 'name' => $name, 'phone' => $key === 'customer' ? '+252610000111' : '+252610000333', 'email' => $key === 'customer' ? 'sahra.contact@example.test' : 'nimco.contact@example.test']);
        $env[$key]['customerId'] = (int) $pdo->lastInsertId();
    }
}

$port = (int) (getenv('TEST_API_PORT') ?: random_int(19000, 19999));
$base = 'http://127.0.0.1:' . $port . '/lab3';
$envFile = createTestTempFile('dmde2e');
file_put_contents($envFile, json_encode(['accounts' => $env, 'base' => $base]));

// Phase 5C: emails go to a private capture folder in the temp directory
// (removed afterwards); the recovery group reads its reset link from there.
$mailDir = testMailDirectory();
// Phase 6B: uploaded product photos go to a private temporary folder.
$imageDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdimg-' . bin2hex(random_bytes(5));
mkdir($imageDir, 0700, true);
[$server, $serverLog] = startServer($php, $root, $db, $port, ['E2E_WEB' => '1', 'E2E_ENV_FILE' => $envFile, 'MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $mailDir, 'PRODUCT_IMAGE_DIR' => $imageDir,
    // Virtual time in headless Edge would fire the bell's 60-second timer back to back.
    'NOTIFICATION_POLL_SECONDS' => '0']);
$cleanup = static function () use (&$server, $pdo, $envFile, $mailDir, $imageDir): void {
    if ($server !== null) {
        stopServer($server);
        $server = null;
    }
    removeTestTempFile($envFile);
    removeTestMailDirectory($mailDir);
    if (preg_match('/dmdimg-[a-f0-9]{10}$/', $imageDir) === 1 && is_dir($imageDir)) {
        array_map('unlink', glob($imageDir . DIRECTORY_SEPARATOR . '*') ?: []);
        @rmdir($imageDir);
    }
    dropSchemaTables($pdo);
};
register_shutdown_function($cleanup);
// Phase 6C: the storefront group needs the published store catalog (and its
// photos, copied into the temporary folder). Loaded just before that group, so
// the earlier groups see only their own fixtures; after the cleanup is
// registered, so a failed seed still leaves nothing behind.
$seedStore = static function () use ($php, $root, $db, $imageDir): void {
    [$seedCode, , $seedError] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'store', '--apply', '--json'], ['PRODUCT_IMAGE_DIR' => $imageDir]);
    if ($seedCode !== 0) {
        fwrite(STDERR, 'Catalog seed (store) failed: ' . trim($seedError) . "\n");
        exit(1);
    }
};
if ($serve) {
    $seedStore();
}

if ($serve) {
    $serveFile = getenv('E2E_SERVE_FILE') ?: sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dammaanad-e2e-accounts.json';
    $serveFileIsNew = !file_exists($serveFile);
    file_put_contents($serveFile, json_encode(['base' => $base, 'accounts' => $env], JSON_PRETTY_PRINT));
    if ($serveFileIsNew) {
        // Created by this run (it holds the disposable accounts' passwords): removed at exit.
        registerTestTempFile($serveFile);
    }
    echo "Serving {$base}/web/ (accounts in {$serveFile}). Press Ctrl+C to stop.\n";
    // Ctrl+C (or Ctrl+Break) ends the loop, so the cleanup runs: server,
    // database tables, mail folder, photo folder and the files above.
    $stopRequested = false;
    if (function_exists('sapi_windows_set_ctrl_handler')) {
        sapi_windows_set_ctrl_handler(static function () use (&$stopRequested): void {
            $stopRequested = true;
        });
    } elseif (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM] as $signal) {
            pcntl_signal($signal, static function () use (&$stopRequested): void {
                $stopRequested = true;
            });
        }
    }
    while (!$stopRequested) {
        sleep(1);
        if (!is_resource($server) || !(proc_get_status($server)['running'] ?? false)) {
            break;
        }
    }
    echo "Stopping and cleaning up.\n";
    exit(0);
}

$allOk = true;
$total = ['passed' => 0, 'failed' => 0];
$noResult = [];
if ($browser === 'firefox') {
    echo "Browser: Mozilla Firefox (WebDriver BiDi, headless)\n";
}
foreach ($groups as $group) {
    if ($group === 'phase6c') {
        $seedStore();
    }
    if ($browser === 'firefox') {
        [$log, $summary] = runGroupInFirefox($firefox, $base . '/tests/e2e_runner.html?group=' . rawurlencode($group));
        echo "=== group: {$group}\n", $log, $summary, "\n";
        if (preg_match('/^RESULT passed=(\d+) failed=(\d+)$/', trim($summary), $r) === 1) {
            $total['passed'] += (int) $r[1];
            $total['failed'] += (int) $r[2];
            $allOk = $allOk && (int) $r[2] === 0;
        } else {
            $allOk = false;
            $noResult[] = $group;
        }
        continue;
    }
    $profileDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmd-e2e-' . bin2hex(random_bytes(4));
    $command = '"' . $edge . '" --headless=new --disable-gpu --no-first-run --no-default-browser-check'
        . ' --user-data-dir="' . $profileDir . '" --window-size=1366,900 --virtual-time-budget=600000 --dump-dom '
        . escapeshellarg($base . '/tests/e2e_runner.html?group=' . rawurlencode($group)) . ' 2>NUL';
    $dom = (string) shell_exec($command);
    $log = preg_match('#<pre id="log">(.*?)</pre>#s', $dom, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : '';
    $summary = preg_match('#<p id="summary">(.*?)</p>#s', $dom, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : 'no result';
    echo "=== group: {$group}\n", $log, $summary, "\n";
    if (preg_match('/^RESULT passed=(\d+) failed=(\d+)$/', trim($summary), $r) === 1) {
        $total['passed'] += (int) $r[1];
        $total['failed'] += (int) $r[2];
        $allOk = $allOk && (int) $r[2] === 0;
    } else {
        $allOk = false;
        $noResult[] = $group;
    }
    removeProfileDir($profileDir);
}

/** Runs one runner group in a fresh headless Firefox and returns [log, summary]. */
function runGroupInFirefox(string $firefox, string $url): array
{
    $session = null;
    try {
        try {
            $session = new FirefoxSession($firefox);
        } catch (RuntimeException $startError) {
            // Start-up only (no check has run yet): Firefox sometimes discards its first
            // browsing context. Start one fresh browser and say so; later errors are not retried.
            echo "(Firefox did not start: {$startError->getMessage()}; starting a fresh browser once)\n";
            $session = new FirefoxSession($firefox);
        }
        if (!isset($GLOBALS['firefoxVersionShown'])) {
            echo 'User agent: ', $session->version(), "\n";
            $GLOBALS['firefoxVersionShown'] = true;
        }
        $session->navigate($url);
        $summary = (string) $session->waitFor('(() => { const s = document.getElementById("summary")?.textContent ?? ""; return s.startsWith("RESULT") ? s : ""; })()', 1200);
        $log = (string) $session->evaluate('document.getElementById("log")?.textContent ?? ""');
        return [$log, $summary !== '' ? $summary : 'no result (timed out)'];
    } catch (Throwable $error) {
        return ['', 'no result (' . $error->getMessage() . ')'];
    } finally {
        $session?->close();
    }
}

/** Best-effort removal of the temporary Edge profile created for one group (only paths under the temp dir named dmd-e2e-*). */
function removeProfileDir(string $dir): void
{
    if (!str_starts_with(basename($dir), 'dmd-e2e-') || dirname($dir) !== sys_get_temp_dir() || !is_dir($dir)) {
        return;
    }
    usleep(500000); // let Edge release its files
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

// Phase 5B: every record the groups created must pass the integrity audit.
$findings = runIntegrityAudit($pdo, $root);
foreach ($findings as $finding) {
    echo "  integrity finding  {$finding['check']}  {$finding['record']}  ({$finding['detail']})\n";
}
echo 'Data integrity after the run: ' . count($findings) . " finding(s)\n";
$allOk = $allOk && $findings === [];

$serverText = (string) @file_get_contents($serverLog);
$phpErrors = preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $serverText);
// Stop the server before removing its log: Windows cannot delete an open file.
stopServer($server);
$server = null;
removeTestTempFile($serverLog);
echo "\nE2E total: {$total['passed']} passed, {$total['failed']} failed; API server PHP errors/warnings: {$phpErrors}\n";
// A group that produced no result counts as a failure (the exit code already said so).
echo 'Groups without a result: ' . ($noResult === [] ? '0' : count($noResult) . ' (' . implode(', ', $noResult) . ')') . "\n";
$cleanup();
exit($allOk && $phpErrors === 0 ? 0 : 1);
