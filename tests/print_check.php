<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Print verification (Lab 06 Phase 5B) in real headless Microsoft Edge.
 *
 * Usage:  C:\xampp\php\php.exe tests\print_check.php [output-folder]
 *
 *   1. Recreates the Dammaanad tables in the DISPOSABLE test database (refuses
 *      dammaanad_db / dammaanad_test), loads the seed plus the disposable
 *      fixture corrections and creates synthetic accounts and 130 synthetic
 *      warranties through the API, so a report needs several pages.
 *   2. Opens the app as the top-level page (not inside a test iframe, whose
 *      @page rules the browser would ignore), signs in, presses the app's own
 *      Print button and prints with the browser's print engine honouring the
 *      CSS page size, as the Print / Save as PDF dialog does.
 *   3. Reads the PDF files back and checks the real page size (A4 is about
 *      595 x 842 points), the page count, light colours in dark mode, repeated
 *      table headings and that no report row is split across pages.
 *
 * Firefox: set PRINT_BROWSER=firefox to print the same pages with Mozilla
 * Firefox's own print engine (WebDriver BiDi browsingContext.print on A4
 * paper, margins from the page's @page rule). WebDriver BiDi cannot emulate
 * print media, so the on-screen print-media measurements (light colours,
 * width overflow, hidden navigation) run in Edge only; the Firefox PDFs are
 * checked for page size, page count, content, headings and split rows.
 *
 * The PDFs are kept in the output folder (default: the system temp folder)
 * for review. They contain synthetic data only and no QR code that verifies:
 * the tables are dropped at the end, so every printed code is dead.
 */

require __DIR__ . '/support.php';
require __DIR__ . '/cdp.php';

const A4_WIDTH_PT = 595.28;
const A4_HEIGHT_PT = 841.89;

$outDir = rtrim($argv[1] ?? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dammaanad-print-check'), '\\/');
if (!is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}
$browser = strtolower((string) (getenv('PRINT_BROWSER') ?: 'edge'));
$edgePath = getenv('EDGE_PATH') ?: 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
$firefoxPath = getenv('FIREFOX_PATH') ?: getenv('LOCALAPPDATA') . '\\Microsoft\\WindowsApps\\firefox.exe';
if ($browser === 'firefox' ? (!is_file($firefoxPath) && @lstat($firefoxPath) === false) : !is_file($edgePath)) {
    fwrite(STDERR, ($browser === 'firefox' ? 'Mozilla Firefox was not found; set FIREFOX_PATH.' : 'Microsoft Edge was not found; set EDGE_PATH.') . "\n");
    exit(2);
}
$suffix = $browser === 'firefox' ? '-firefox' : '';

$passed = 0;
$failed = 0;
function printCheck(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($detail !== '' ? "  [{$detail}]" : '') . "\n";
}
function isA4(array $page): bool
{
    return abs($page['width'] - A4_WIDTH_PT) <= 1.5 && abs($page['height'] - A4_HEIGHT_PT) <= 1.5;
}
function compactText(string $text): string
{
    return (string) preg_replace('/\s+/u', '', $text);
}

// --------------------------------------------------------------- database
$pdo = pdoTest($db);
dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
$roles = array_column($pdo->query('SELECT id, name FROM roles')->fetchAll(), 'id', 'name');
$accounts = [];
foreach (['staff' => 'Print Staff', 'manager' => 'Print Manager'] as $key => $name) {
    $password = newPassword();
    $email = 'print.' . $key . '.' . bin2hex(random_bytes(3)) . '@example.test';
    $pdo->prepare('INSERT INTO users (role_id, full_name, email, password_hash) VALUES (:role, :name, :email, :hash)')
        ->execute(['role' => $roles[$key], 'name' => $name, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
    $accounts[$key] = ['email' => $email, 'password' => $password];
}

$port = (int) (getenv('TEST_API_PORT') ?: random_int(19000, 19999));
$base = 'http://127.0.0.1:' . $port . '/lab3';
// Phase 5C: any email goes to a private capture folder in the temp directory, removed afterwards.
$mailDir = testMailDirectory();
[$server, $serverLog] = startServer($php, $root, $db, $port, ['E2E_WEB' => '1', 'MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $mailDir]);
$edge = null;
register_shutdown_function(static function () use (&$server, &$edge, $pdo, $serverLog, $mailDir): void {
    removeTestMailDirectory($mailDir);
    $edge?->close();
    if ($server !== null) {
        stopServer($server);
        $server = null;
    }
    @unlink($serverLog);
    dropSchemaTables($pdo);
});

// ---------------------------------------------------- synthetic report data
$cookie = tempnam(sys_get_temp_dir(), 'dmdprn');
$csrf = '';
$call = static function (string $method, string $path, ?array $body = null) use ($base, $cookie, &$csrf): array {
    $curl = curl_init($base . '/api/v1' . $path);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($csrf !== '' && $method !== 'GET') {
        $headers[] = 'X-CSRF-Token: ' . $csrf;
    }
    curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_COOKIEJAR => $cookie, CURLOPT_COOKIEFILE => $cookie, CURLOPT_TIMEOUT => 30]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    return [$status, json_decode((string) $raw, true)];
};
[$status, $body] = $call('POST', '/auth/session', ['email' => $accounts['staff']['email'], 'password' => $accounts['staff']['password']]);
$csrf = (string) ($body['data']['csrfToken'] ?? '');
[$status, $body] = $call('POST', '/products', ['sku' => 'PH-PRINT-A4', 'brand' => 'Samsung', 'model' => 'Galaxy A35 Print', 'category' => 'Smartphone']);
$productId = (int) ($body['data']['id'] ?? 0);
$rows = [];
$today = new DateTimeImmutable('today');
for ($i = 1; $i <= 130; $i++) {
    $serial = sprintf('SN-PRT-%04d', $i);
    [, $item] = $call('POST', '/products/' . $productId . '/items', ['serialNumber' => $serial]);
    $start = $today->modify('-' . (($i * 7) % 330) . ' days')->format('Y-m-d');
    [$status, $warranty] = $call('POST', '/warranties', [
        'customerId' => 1 + ($i % 10), 'productItemId' => (int) ($item['data']['id'] ?? 0), 'purchaseDate' => $start,
        'coverageStart' => $start, 'coverageDurationDays' => 365, 'receiptReference' => sprintf('RCPT-PRT-%04d', $i),
    ]);
    if ($status === 201) {
        $rows[] = ['reference' => sprintf('W-%06d', $warranty['data']['id']), 'serial' => $serial];
    }
}
@unlink($cookie);
printCheck('130 synthetic warranties registered through the API for the report', count($rows) === 130, (string) count($rows));
$cardWarrantyId = (int) substr($rows[0]['reference'], 2);

// ----------------------------------------------------------------- browser
$edge = $browser === 'firefox' ? new FirefoxSession($firefoxPath) : new EdgeSession($edgePath);
echo 'Browser: ', $edge->evaluate('navigator.userAgent'), "\n";
$signIn = static function (EdgeSession|FirefoxSession $edge, array $account, string $theme, string $language) use ($base): void {
    $edge->navigate($base . '/web/?page=login');
    // Let the sign-in page finish its own start-up (it ends any previous session) first.
    $edge->waitFor('document.querySelector("#loginForm")?.dataset.ready === "true"', 20);
    usleep(1200000);
    $edge->evaluate('localStorage.setItem("dammaanad-theme", ' . json_encode($theme) . '); localStorage.setItem("dammaanad-language", ' . json_encode($language) . '); true');
    // Credentials go from this process to the local browser only; never printed.
    $ok = $edge->evaluate('fetch("' . $base . '/api/v1/auth/session", { method: "POST", credentials: "include", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify(' . json_encode(['email' => $account['email'], 'password' => $account['password']]) . ') }).then((r) => r.status === 200)');
    if ($ok !== true) {
        throw new RuntimeException('Browser sign-in failed.');
    }
};
/** Replaces window.print (headless has no dialog), presses the app's button and waits for its print call. */
$pressPrint = static function (EdgeSession|FirefoxSession $edge, string $label): bool {
    $edge->evaluate('window.__printCalls = 0; window.print = () => { window.__printCalls += 1; }; true');
    $clicked = $edge->evaluate('(() => { const b = [...document.querySelectorAll("button")].find((x) => x.textContent.trim() === ' . json_encode($label) . '); if (!b) return false; b.click(); return true; })()');
    return $clicked === true && (bool) $edge->waitFor('window.__printCalls === 1 && document.body.classList.contains("print-isolated")', 30);
};
$printMediaState = static function (EdgeSession|FirefoxSession $edge, string $selector): ?array {
    if ($edge instanceof FirefoxSession) {
        echo "  NOTE  print-media measurements run in Edge only (WebDriver BiDi has no print-media emulation)\n";
        return null;
    }
    $edge->send('Emulation.setEmulatedMedia', ['media' => 'print']);
    // A4 portrait minus the 12 mm side margins = 186 mm = about 703 CSS pixels.
    $edge->send('Emulation.setDeviceMetricsOverride', ['width' => 703, 'height' => 1000, 'deviceScaleFactor' => 1, 'mobile' => false]);
    usleep(400000);
    $state = $edge->evaluate('(() => { const el = document.querySelector(' . json_encode($selector) . '); const rect = el.getBoundingClientRect(); return {
        theme: document.documentElement.dataset.theme,
        page: getComputedStyle(document.body).backgroundColor,
        surface: getComputedStyle(el).backgroundColor,
        ink: getComputedStyle(el.querySelector("h2, h3, strong") ?? el).color,
        overflow: Math.max(document.documentElement.scrollWidth - 703, rect.right - 703),
        visibleOutside: [...document.querySelectorAll(".sidebar, .topbar, .module-toolbar, .no-print")].filter((n) => n.offsetParent !== null && !el.contains(n)).length
    }; })()');
    $edge->send('Emulation.clearDeviceMetricsOverride');
    $edge->send('Emulation.setEmulatedMedia', ['media' => '']);
    return is_array($state) ? $state : [];
};
$isLight = static fn (string $rgb): bool => preg_match_all('/\d+/', $rgb, $m) >= 3 && min(array_map('intval', array_slice($m[0], 0, 3))) >= 245;
$isDark = static fn (string $rgb): bool => preg_match_all('/\d+/', $rgb, $m) >= 3 && max(array_map('intval', array_slice($m[0], 0, 3))) <= 90;

$files = [];
try {
    // 1. Warranty card, app in dark mode, English.
    echo "== Warranty card (staff, dark theme, English)\n";
    $signIn($edge, $accounts['staff'], 'dark', 'en');
    $edge->navigate($base . '/web/?page=module&module=warranty-lookup&id=' . $cardWarrantyId);
    $edge->waitFor('document.querySelector(".warranty-certificate") && [...document.querySelectorAll("button")].some((b) => b.textContent.trim() === "Print or save as PDF")', 30);
    usleep(800000);
    printCheck('The app\'s "Print or save as PDF" button isolates the warranty card', $pressPrint($edge, 'Print or save as PDF'));
    $state = $printMediaState($edge, '.print-target');
    if ($state !== null) {
        printCheck('The app is in dark mode on screen', ($state['theme'] ?? '') === 'dark', (string) ($state['theme'] ?? ''));
        printCheck('Printed page and card are light even in dark mode', $isLight((string) ($state['page'] ?? '')) && $isLight((string) ($state['surface'] ?? '')), ($state['page'] ?? '') . ' / ' . ($state['surface'] ?? ''));
        printCheck('Printed text is dark on light', $isDark((string) ($state['ink'] ?? '')), (string) ($state['ink'] ?? ''));
        printCheck('Nothing is clipped at the A4 content width (186 mm)', ($state['overflow'] ?? 99) <= 1, 'overflow ' . ($state['overflow'] ?? '?') . 'px');
        printCheck('Navigation and screen controls are not printed', ($state['visibleOutside'] ?? 1) === 0, (string) ($state['visibleOutside'] ?? '?'));
    }
    $pdf = $edge->printToPdf();
    file_put_contents($files['card'] = $outDir . DIRECTORY_SEPARATOR . 'warranty-card-A4-dark-theme' . $suffix . '.pdf', $pdf);
    $card = pdfInspect($pdf);
    $page = $card['pages'][0] ?? ['width' => 0, 'height' => 0, 'text' => ''];
    printCheck('Warranty card PDF has exactly one page', count($card['pages']) === 1, count($card['pages']) . ' page(s)');
    printCheck(sprintf('Warranty card page is A4 portrait (%.2f x %.2f pt; A4 = 595.28 x 841.89)', $page['width'], $page['height']), isA4($page));
    printCheck('Warranty card PDF shows the reference and product', str_contains(compactText($page['text']), $rows[0]['reference']) && str_contains(compactText($page['text']), 'GalaxyA35Print'), mb_substr(trim($page['text']), 0, 80));
    printCheck('Warranty card PDF has no on-screen buttons', !str_contains($page['text'], 'Print or save as PDF') && !str_contains($page['text'], 'Create a new QR code'));

    // 2. Warranty card in Somali.
    echo "== Warranty card (staff, light theme, Somali)\n";
    $signIn($edge, $accounts['staff'], 'light', 'so');
    $edge->navigate($base . '/web/?page=module&module=warranty-lookup&id=' . $cardWarrantyId);
    printCheck('Somali warranty card opens', (bool) $edge->waitFor('document.querySelector(".warranty-certificate") && document.documentElement.lang === "so"', 30));
    usleep(800000);
    printCheck('Somali print button isolates the card', $pressPrint($edge, 'Daabac ama u kaydi PDF ahaan'), (string) $edge->evaluate('[...document.querySelectorAll("button")].map((b) => b.textContent.trim()).filter(Boolean).join(" | ").slice(0, 300)'));
    $pdf = $edge->printToPdf();
    file_put_contents($files['somali'] = $outDir . DIRECTORY_SEPARATOR . 'warranty-card-A4-somali' . $suffix . '.pdf', $pdf);
    $somali = pdfInspect($pdf);
    printCheck('Somali warranty card is one A4 page', count($somali['pages']) === 1 && isA4($somali['pages'][0]), count($somali['pages']) . ' page(s)');
    printCheck('Somali warranty card text is Somali', str_contains(mb_strtoupper(compactText($somali['pages'][0]['text'] ?? '')), 'KAARKADAMMAANADDA') && !str_contains(compactText($somali['pages'][0]['text'] ?? ''), 'Coverageends'));

    // 3. Multi-page report, manager, dark theme.
    echo "== Warranty report, all active warranties (manager, dark theme)\n";
    $signIn($edge, $accounts['manager'], 'dark', 'en');
    $edge->navigate($base . '/web/?page=module&module=reports&category=active');
    $edge->waitFor('document.querySelectorAll("#warrantyReport tbody tr").length >= 25', 40);
    usleep(800000);
    $total = (int) $edge->evaluate('Number((document.querySelector("#warrantyReport .report-count")?.textContent ?? "").replace(/[^0-9]/g, ""))');
    printCheck('The report has more rows than one screen page', $total > 25, $total . ' matching');
    printCheck('The app\'s "Print report" button prepares and isolates the report', $pressPrint($edge, 'Print report'));
    $printedRows = (int) $edge->evaluate('document.querySelectorAll("#warrantyReport .report-print-all tbody tr").length');
    printCheck('The printed copy holds every matching row, not only the 25 on screen', $printedRows === $total, $printedRows . ' of ' . $total);
    $state = $printMediaState($edge, '.print-target');
    if ($state !== null) {
        printCheck('Printed report is light in dark mode', $isLight((string) ($state['page'] ?? '')) && $isLight((string) ($state['surface'] ?? '')), ($state['page'] ?? '') . ' / ' . ($state['surface'] ?? ''));
        printCheck('Report table fits the A4 content width (no clipped columns)', ($state['overflow'] ?? 99) <= 1, 'overflow ' . ($state['overflow'] ?? '?') . 'px');
    }
    $pdf = $edge->printToPdf();
    file_put_contents($files['report'] = $outDir . DIRECTORY_SEPARATOR . 'report-active-warranties-A4-multipage' . $suffix . '.pdf', $pdf);
    $report = pdfInspect($pdf);
    $pageCount = count($report['pages']);
    printCheck('Report PDF has several pages', $pageCount >= 3, $pageCount . ' pages');
    printCheck('Every report page is A4 portrait', $pageCount > 0 && array_reduce($report['pages'], static fn (bool $ok, array $p): bool => $ok && isA4($p), true),
        implode(', ', array_map(static fn (array $p): string => sprintf('%.2fx%.2f', $p['width'], $p['height']), $report['pages'])));
    $texts = array_map(static fn (array $p): string => compactText($p['text']), $report['pages']);
    $headingPages = count(array_filter($texts, static fn (string $t): bool => str_contains($t, 'Serial/IMEI') && str_contains($t, 'Coveragestart')));
    printCheck('Table headings repeat on every page', $headingPages === $pageCount, $headingPages . ' of ' . $pageCount);
    $split = [];
    $missing = [];
    foreach ($rows as $row) {
        $refPages = array_keys(array_filter($texts, static fn (string $t): bool => str_contains($t, $row['reference'])));
        $serialPages = array_keys(array_filter($texts, static fn (string $t): bool => str_contains($t, $row['serial'])));
        if ($refPages === [] || $serialPages === []) {
            $missing[] = $row['reference'];
        } elseif ($refPages !== $serialPages || count($refPages) !== 1) {
            $split[] = $row['reference'];
        }
    }
    printCheck('All 130 synthetic rows are printed', $missing === [], count($missing) . ' missing ' . implode(',', array_slice($missing, 0, 5)));
    printCheck('No row is split across two pages (reference and serial on the same page)', $split === [], implode(',', array_slice($split, 0, 5)));
    printCheck('No blank pages', array_reduce($texts, static fn (bool $ok, string $t): bool => $ok && strlen($t) > 40, true));
    printCheck('The printout says how many rows it holds', str_contains($texts[0] ?? '', 'All' . $total . 'matchingwarranties'));
} catch (Throwable $error) {
    printCheck('Print check stopped: ' . $error->getMessage(), false);
}

echo "\nPDF files (synthetic data, kept for review):\n";
foreach ($files as $file) {
    $info = pdfInspect((string) file_get_contents($file));
    echo sprintf("  %s  %d page(s)  %.2f x %.2f pt\n", $file, count($info['pages']), $info['pages'][0]['width'] ?? 0, $info['pages'][0]['height'] ?? 0);
}
$serverText = (string) @file_get_contents($serverLog);
$phpErrors = preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $serverText);
printCheck('No PHP errors or warnings in the server log', $phpErrors === 0, (string) $phpErrors);
echo "\nPrint check result: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
