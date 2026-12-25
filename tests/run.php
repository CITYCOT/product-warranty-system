<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Business-rule tests for api/helpers/business_rules.php.
 *
 * Usage:  C:\xampp\php\php.exe tests\run.php
 *
 * Part 1 tests pure functions and needs no database.
 * Part 2 tests the database assertions against an ISOLATED test database
 * using TEMPORARY tables only: nothing is created permanently and the
 * application database is never opened. The runner refuses any database
 * whose name is not "test" or does not end in "_test".
 *
 * Connection settings (optional environment variables):
 *   TEST_DB_HOST (127.0.0.1), TEST_DB_PORT (3306), TEST_DB_NAME (test),
 *   TEST_DB_USER (root), TEST_DB_PASS (empty)
 * Set SKIP_DB_TESTS=1 to run only part 1.
 */

if (!defined('WARRANTY_DATE_BOUNDARY')) {
    define('WARRANTY_DATE_BOUNDARY', 'inclusive');
}
if (!defined('APP_PUBLIC_URL')) {
    define('APP_PUBLIC_URL', 'http://localhost/lab3');
}
// The temporary tables below use the Lab 05 columns, so the migration-dependent
// SQL paths are switched off here. tests/api_integration.php covers both paths.
$GLOBALS['dammaanad_schema_override'] = [
    'warranties.transferred_at' => false,
    'warranties.transferred_from_warranty_id' => false,
    'replacements.replacement_warranty_id' => false,
    'users.password_change_required' => false,
];
require_once __DIR__ . '/../api/helpers/business_rules.php';

$passed = 0;
$failed = 0;
$skipped = 0;

function check(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  PASS  {$name}\n";
    } else {
        $failed++;
        echo "  FAIL  {$name}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

/** Runs $operation and returns the ApiException error code, or null when none was thrown. */
function errorCodeOf(callable $operation): ?string
{
    try {
        $operation();
        return null;
    } catch (ApiException $exception) {
        return $exception->errorCode;
    }
}

function expectCode(string $name, ?string $expected, callable $operation): void
{
    $actual = errorCodeOf($operation);
    check($name, $actual === $expected, 'expected ' . ($expected ?? 'no error') . ', got ' . ($actual ?? 'no error'));
}

// ---------------------------------------------------------------------------
echo "Part 1 - pure rules\n";

check('open claim statuses', openClaimStatuses() === ['submitted', 'approved', 'in_repair']);
check('approved claim allows service work', claimAllowsServiceWork('approved'));
check('in-repair claim allows service work', claimAllowsServiceWork('in_repair'));
foreach (['submitted', 'rejected', 'resolved', 'closed', ''] as $status) {
    check(($status === '' ? '(empty)' : $status) . ' claim blocks service work', !claimAllowsServiceWork($status));
}
check('requested -> in_progress allowed', repairTransitionAllowed('requested', 'in_progress'));
check('requested -> completed allowed', repairTransitionAllowed('requested', 'completed'));
check('in_progress -> completed allowed', repairTransitionAllowed('in_progress', 'completed'));
check('in_progress -> requested rejected', !repairTransitionAllowed('in_progress', 'requested'));
check('completed -> in_progress rejected', !repairTransitionAllowed('completed', 'in_progress'));
check('cancelled -> completed rejected', !repairTransitionAllowed('cancelled', 'completed'));
check('unknown status rejected', !repairTransitionAllowed('unknown', 'completed'));
check('ranges sharing one day overlap', coverageRangesOverlap('2026-01-01', '2026-12-31', '2026-12-31', '2027-12-30'));
check('adjacent ranges do not overlap', !coverageRangesOverlap('2026-01-01', '2026-12-31', '2027-01-01', '2027-12-31'));
check('contained range overlaps', coverageRangesOverlap('2026-01-01', '2026-12-31', '2026-03-01', '2026-04-01'));
[$placeholders, $params] = sqlPlaceholders('s_', ['a', 'b']);
check('placeholders generated', $placeholders === ':s_0, :s_1' && $params === ['s_0' => 'a', 's_1' => 'b']);

// Phase 5C: "today" is the business date (BUSINESS_TIMEZONE, default Africa/Mogadishu).
$today = new DateTimeImmutable(businessToday());
check('expiry today is active (inclusive)', warrantyStatus($today->format('Y-m-d'), null) === 'active');
check('expiry yesterday is expired', warrantyStatus($today->modify('-1 day')->format('Y-m-d'), null) === 'expired');
check('revoked wins over dates', warrantyStatus($today->modify('+30 days')->format('Y-m-d'), '2026-01-01 00:00:00') === 'revoked');

// Phase 2 rules ------------------------------------------------------------
check('transferred status wins over dates', warrantyStatus($today->modify('+30 days')->format('Y-m-d'), null, '2026-12-01 10:00:00') === 'transferred');
check('revoked wins over transferred', warrantyStatus($today->modify('+30 days')->format('Y-m-d'), '2026-12-02 10:00:00', '2026-12-01 10:00:00') === 'revoked');
check('transferred is always a valid warranty status', warrantyStatuses() === ['active', 'expired', 'revoked', 'transferred']);

$claimMatrix = [
    'submitted' => ['approved', 'rejected'],
    'approved' => ['in_repair', 'resolved'],
    'in_repair' => ['resolved'],
    'rejected' => ['closed'],
    'resolved' => ['closed'],
    'closed' => [],
];
$allClaimStatuses = array_keys($claimMatrix);
$matrixOk = true;
foreach ($claimMatrix as $from => $allowed) {
    foreach ($allClaimStatuses as $to) {
        if (claimTransitionAllowed($from, $to) !== in_array($to, $allowed, true)) {
            $matrixOk = false;
            echo "        unexpected claim transition result {$from} -> {$to}\n";
        }
    }
}
check('claim transition matrix (36 combinations)', $matrixOk);
check('unknown claim status has no transitions', !claimTransitionAllowed('unknown', 'closed'));
check('unfinished replacement statuses', unfinishedReplacementStatuses() === ['pending', 'approved']);

// Phase 5C: replacement coverage is the coverage left on the approval day,
// counted from the day the new unit is issued (inclusive dates).
check('coverage days remaining counts the expiry day (inclusive)', coverageDaysRemaining('2026-12-23', '2026-12-23') === 1 && coverageDaysRemaining('2026-12-23', '2027-06-30') === 190);
check('coverage days remaining is 0 after expiry', coverageDaysRemaining('2026-12-24', '2026-12-23') === 0);
check('coverage expiry: start + days - 1', coverageExpiry('2026-12-23', 190) === '2027-06-30' && coverageExpiry('2028-02-28', 2) === '2028-02-29');
$same = replacementCoverage('2026-12-23', 190, '2027-06-30', '2026-12-23');
check('completed on the approval day keeps the original expiry', $same['expiresOn'] === '2027-06-30' && $same['durationDays'] === 190 && $same['extensionDays'] === 0 && $same['basis'] === 'approval_snapshot');
$delayed = replacementCoverage('2026-12-23', 190, '2027-06-30', '2027-01-02');
check('completed 10 days later keeps the 190 days left (10-day extension)', $delayed['expiresOn'] === '2027-07-10' && $delayed['durationDays'] === 190 && $delayed['extensionDays'] === 10 && $delayed['coverageStart'] === '2027-01-02');
$lastDay = replacementCoverage('2026-12-23', 1, '2026-12-23', '2027-01-05');
check('approved on the last day, issued later: one day of coverage, never already expired', $lastDay['expiresOn'] === '2027-01-05' && $lastDay['durationDays'] === 1);
expectCode('no coverage left at approval needs review', 'COVERAGE_REVIEW_REQUIRED', fn () => replacementCoverage('2026-12-24', 0, '2026-12-23', '2026-12-24'));
$early = replacementCoverage('2026-12-23', 190, '2027-06-30', '2026-12-20');
check('issued before the approval day (clock change) never shortens coverage', $early['expiresOn'] === '2027-06-30');
$legacy = replacementCoverage(null, null, '2027-06-30', '2026-12-23');
check('approval without snapshot, original active: original expiry', $legacy['expiresOn'] === '2027-06-30' && $legacy['basis'] === 'issue_date' && $legacy['durationDays'] === 190);
expectCode('approval without snapshot, original expired: needs review', 'COVERAGE_REVIEW_REQUIRED', fn () => replacementCoverage(null, null, '2026-12-22', '2026-12-23'));
$leapConsistent = true;
foreach (['2026-12-24', '2027-02-28', '2028-02-29', '2029-12-31'] as $expiry) {
    $result = replacementCoverage('2026-12-23', coverageDaysRemaining('2026-12-23', $expiry), $expiry, '2026-12-23');
    $computed = (new DateTimeImmutable($result['coverageStart']))->modify('+' . ($result['durationDays'] - 1) . ' days')->format('Y-m-d');
    $leapConsistent = $leapConsistent && $computed === $expiry && $result['expiresOn'] === $expiry;
}
check('replacement start + duration - 1 equals expiry across leap years (inclusive rule)', $leapConsistent);

// Phase 5C: IMEI check digit (Luhn).
check('valid IMEI check digits accepted', imeiChecksumValid('490154203237518') && imeiChecksumValid('356789012340004') && imeiChecksumValid('012345678901237'));
check('wrong IMEI check digits refused', !imeiChecksumValid('490154203237517') && !imeiChecksumValid('356789012340001'));
check('IMEI must be exactly 15 digits', !imeiChecksumValid('49015420323751') && !imeiChecksumValid('4901542032375180') && !imeiChecksumValid('49015420323751X'));
expectCode('IMEI with a wrong check digit is a validation error', 'VALIDATION_FAILED', fn () => assertValidImei('490154203237517'));
expectCode('valid IMEI passes', null, fn () => assertValidImei('490154203237518'));

// Phase 5C: business clock (Africa/Mogadishu, UTC+3, no daylight saving).
$utc = new DateTimeZone('UTC');
check('20:59:59 UTC is still the same business day in Mogadishu', businessToday(new DateTimeImmutable('2026-06-15 20:59:59', $utc)) === '2026-06-15');
check('21:00:00 UTC is the next business day in Mogadishu', businessToday(new DateTimeImmutable('2026-06-15 21:00:00', $utc)) === '2026-06-16');
check('a business day starts at 21:00 UTC the evening before', businessDayStartUtc('2026-06-16') === '2026-06-15 21:00:00');
check('a stored UTC time maps to its business date', businessDateOfUtc('2026-12-31 22:30:00') === '2027-01-01');
check('calendar days between dates (leap year)', calendarDaysBetween('2028-02-28', '2028-03-01') === 2 && calendarDaysBetween('2027-01-01', '2026-12-31') === -1);
check('add calendar days', addCalendarDays('2028-02-28', 1) === '2028-02-29' && addCalendarDays('2027-01-01', -1) === '2026-12-31');
check('business date as an SQL literal', sqlBusinessToday() === "'" . businessToday() . "'");

// Phase 5C: reminders and email templates (separate process: they load config.php).
$probe = <<<'PHP'
require 'api/config/config.php';
require 'api/helpers/notifications.php';
$o = reminderOffsets();
$xss = renderEmail('claim_status_update', 'en', ['name' => '<b>Amina</b>', 'claimId' => 7, 'product' => '<script>alert(1)</script>', 'status' => 'approved', 'reason' => '"quoted" & <i>tag</i>']);
$so = renderEmail('warranty_expiry_reminder', 'so', ['name' => 'Amina', 'warrantyId' => 3, 'product' => 'Phone', 'expiresOn' => '2027-01-23', 'daysLeft' => 7]);
$rec = renderEmail('password_recovery', 'en', ['name' => 'Amina', 'link' => 'https://example.invalid/web/?page=reset-password#token=EXAMPLE', 'minutes' => 30]);
$all = [];
foreach (EMAIL_TEMPLATES as $t) { foreach (['en', 'so'] as $l) { $all[] = $t . '.' . $l . ':' . (renderEmail($t, $l, ['name' => 'A', 'link' => 'https://example.invalid/x', 'minutes' => 30, 'method' => 'profile', 'changedAt' => '2026-12-24 10:00:00', 'warrantyId' => 1, 'claimId' => 1, 'repairId' => 1, 'replacementId' => 1, 'product' => 'P', 'expiresOn' => '2027-01-01', 'coverageStart' => '2026-01-02', 'daysLeft' => 0, 'status' => 'resolved', 'decision' => 'rejected'])['subject'] !== '' ? 'ok' : 'empty'); } }
echo json_encode([
  'offsets' => $o,
  'f' => [reminderOffsetFor(31, $o), reminderOffsetFor(30, $o), reminderOffsetFor(20, $o), reminderOffsetFor(7, $o), reminderOffsetFor(2, $o), reminderOffsetFor(1, $o), reminderOffsetFor(0, $o), reminderOffsetFor(-1, $o)],
  'xssEscaped' => !str_contains($xss['html'], '<script>') && str_contains($xss['html'], '&lt;script&gt;') && !str_contains($xss['html'], '<b>Amina'),
  'textPlain' => str_contains($xss['text'], '<script>alert(1)</script>') === true,
  'somali' => $so['subject'],
  'recoveryLink' => str_contains($rec['html'], 'href="https://example.invalid/web/?page=reset-password#token=EXAMPLE"') && str_contains($rec['text'], 'https://example.invalid/web/?page=reset-password#token=EXAMPLE') && str_contains($rec['text'], '30'),
  'noExternal' => !preg_match('/<(img|link|script)\b|src="https?:|url\(/i', $xss['html'] . $so['html'] . $rec['html']),
  'brandHeader' => str_contains($rec['html'], 'background:#02182d;border-top:4px solid #2ff3c6') && str_contains($rec['html'], '>Dammaanad<') && str_contains($rec['html'], '>Electronics</div>')
      && str_starts_with($rec['text'], "DAMMAANAD ELECTRONICS\n" . str_repeat('=', 21) . "\n") && str_starts_with($so['text'], "DAMMAANAD ELECTRONICS\n"),
  'templates' => $all,
]);
PHP;
$env = getenv() + [];
$env['REMINDER_OFFSETS'] = '30, 7,1,0,abc,999';
$env['APP_ENV'] = 'test';
$process = proc_open([PHP_BINARY, '-r', $probe], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), $env);
$probeOut = json_decode((string) stream_get_contents($pipes[1]), true) ?? [];
$probeErr = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($process);
check('reminder offsets parsed from configuration (invalid values ignored, largest first)', ($probeOut['offsets'] ?? null) === [30, 7, 1, 0], json_encode($probeOut['offsets'] ?? $probeErr));
check('reminder due: smallest offset at or above the days left (31 none, 20 uses 30, -1 none)', ($probeOut['f'] ?? null) === [null, 30, 30, 7, 7, 1, 0, null], json_encode($probeOut['f'] ?? null));
check('email HTML escapes names, products and reasons', ($probeOut['xssEscaped'] ?? false) === true);
check('email text part keeps the plain text', ($probeOut['textPlain'] ?? false) === true);
check('Somali reminder subject uses the counted plural (7 maalmood)', str_contains((string) ($probeOut['somali'] ?? ''), '7 maalmood'), (string) ($probeOut['somali'] ?? ''));
check('recovery email carries the link in the button and the text part', ($probeOut['recoveryLink'] ?? false) === true);
check('emails load no external resources (images, styles, scripts)', ($probeOut['noExternal'] ?? false) === true);
check('RC3: emails carry the brand header (navy with the mint line, Dammaanad Electronics) in HTML and in the text part', ($probeOut['brandHeader'] ?? false) === true);
$templateResults = $probeOut['templates'] ?? [];
// The 8 Phase 5C templates plus the 7 store templates of Phases 6D-6G, each in both languages.
$expectedTemplates = ['password_recovery', 'password_changed', 'warranty_registered', 'warranty_expiry_reminder', 'claim_status_update', 'repair_completed',
    'replacement_decision', 'replacement_completed', 'account_verification', 'account_exists', 'order_confirmation', 'order_status_update',
    'order_ready_for_pickup', 'order_out_for_delivery', 'order_receipt'];
$expectedResults = [];
foreach ($expectedTemplates as $template) {
    $expectedResults[] = $template . '.en:ok';
    $expectedResults[] = $template . '.so:ok';
}
check('all 15 templates render in English and Somali', $templateResults === $expectedResults, json_encode($templateResults));

// Phase 5E: local mail capture folder. Checked before anything is created, and
// command-line runs (the notification worker) protect the web server's document
// root too, derived from APP_BASE_PATH. Separate processes: the folder is fixed
// when config.php loads.
$capTag = bin2hex(random_bytes(4));
$capProject = realpath(dirname(__DIR__));
$capDocRoot = dirname($capProject);
$capValid = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmd-cap-' . $capTag . DIRECTORY_SEPARATOR . 'inbox';
$capFakeRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmd-cap-' . $capTag . '-webroot';
$capLink = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmd-cap-' . $capTag . '-link';
@mkdir($capFakeRoot);
$capJunction = DIRECTORY_SEPARATOR === '\\';
if ($capJunction) {
    exec('cmd /c mklink /J ' . escapeshellarg($capLink) . ' ' . escapeshellarg($capProject . DIRECTORY_SEPARATOR . 'tests') . ' >NUL 2>&1', $ignored, $linkCode);
    $capJunction = $linkCode === 0 && is_dir($capLink);
}
$capTestsBefore = count(scandir(__DIR__));
$capProbe = <<<'PHP'
require 'api/config/config.php';
require 'api/helpers/mailer.php';
$project = realpath('.');
$docRoot = dirname($project);
$tag = getenv('CAP_TAG');
$r = [
    'roots' => mailCaptureForbiddenRoots() === [$project, $docRoot],
    'project' => mailCaptureDirectoryProblem($project . DIRECTORY_SEPARATOR . 'cap-probe-' . $tag),
    'docroot' => mailCaptureDirectoryProblem($docRoot . DIRECTORY_SEPARATOR . 'cap-probe-' . $tag . DIRECTORY_SEPARATOR . 'mail'),
    'docrootCase' => mailCaptureDirectoryProblem(strtoupper($docRoot) . DIRECTORY_SEPARATOR . 'cap-probe-' . $tag),
    'relative' => mailCaptureDirectoryProblem('captured-mail'),
    'dotdot' => mailCaptureDirectoryProblem(sys_get_temp_dir() . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'cap-probe-' . $tag),
    'valid' => mailCaptureDirectoryProblem(MAIL_CAPTURE_DIR),
    'config' => mailConfigurationError(),
];
$_SERVER['DOCUMENT_ROOT'] = getenv('CAP_FAKE_ROOT');
$r['serverRoot'] = mailCaptureDirectoryProblem(getenv('CAP_FAKE_ROOT') . DIRECTORY_SEPARATOR . 'mail');
$_SERVER['DOCUMENT_ROOT'] = '';
$link = getenv('CAP_LINK');
$r['junction'] = $link !== '' ? [mailCaptureDirectoryProblem($link), mailCaptureDirectoryProblem($link . DIRECTORY_SEPARATOR . 'new-sub')] : null;
try {
    deliverMail(new MailMessage('probe@example.test', 'Probe', 'Capture probe', '<p>probe</p>', 'probe', mailMessageId('cap-probe-' . $tag), 'en'));
    $r['delivered'] = count(glob(MAIL_CAPTURE_DIR . DIRECTORY_SEPARATOR . '*.eml') ?: []);
} catch (Throwable $e) {
    $r['delivered'] = 'error: ' . $e->getMessage();
}
$r['created'] = is_dir($project . DIRECTORY_SEPARATOR . 'cap-probe-' . $tag) || is_dir($docRoot . DIRECTORY_SEPARATOR . 'cap-probe-' . $tag);
echo json_encode($r);
PHP;
$capRefusedProbe = <<<'PHP'
require 'api/config/config.php';
require 'api/helpers/mailer.php';
$r = ['config' => mailConfigurationError()];
try {
    deliverMail(new MailMessage('probe@example.test', 'Probe', 'Capture probe', '<p>probe</p>', 'probe', mailMessageId('cap-refused'), 'en'));
    $r['deliver'] = 'delivered';
} catch (MailDeliveryException $e) {
    $r['deliver'] = 'refused: ' . $e->getMessage();
}
$r['created'] = is_dir(MAIL_CAPTURE_DIR);
echo json_encode($r);
PHP;
$capRun = static function (string $code, array $extra): array {
    $env = array_merge(getenv(), ['APP_ENV' => 'test', 'MAIL_TRANSPORT' => 'capture', 'APP_BASE_PATH' => '/' . basename(dirname(__DIR__))], $extra);
    $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), $env);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    return json_decode($out, true) ?? ['error' => trim($out . ' ' . $err)];
};
$cap = $capRun($capProbe, ['MAIL_CAPTURE_DIR' => $capValid, 'CAP_TAG' => $capTag, 'CAP_FAKE_ROOT' => $capFakeRoot, 'CAP_LINK' => $capJunction ? $capLink : '']);
$capOutside = 'MAIL_CAPTURE_DIR must be outside the project and the web server document root.';
check('capture: the document root is derived from APP_BASE_PATH for command-line runs', ($cap['roots'] ?? false) === true, json_encode($cap['error'] ?? null));
check('capture: a folder inside the project is refused', ($cap['project'] ?? null) === $capOutside);
check('capture: a folder elsewhere in the document root is refused from the command line (worker)', ($cap['docroot'] ?? null) === $capOutside && ($cap['docrootCase'] ?? null) === $capOutside);
check('capture: relative paths and ".." parts are refused', str_contains((string) ($cap['relative'] ?? ''), 'absolute') && str_contains((string) ($cap['dotdot'] ?? ''), 'absolute'));
check('capture: a document root reported by the web server is protected', ($cap['serverRoot'] ?? null) === $capOutside);
if ($capJunction) {
    check('capture: a junction pointing into the project is refused', ($cap['junction'][0] ?? null) === $capOutside && ($cap['junction'][1] ?? null) === $capOutside);
} else {
    echo "  SKIP  capture junction check (needs Windows mklink /J)\n";
    $skipped++;
}
check('capture: a private folder outside both is accepted, created and receives the message', array_key_exists('valid', $cap) && $cap['valid'] === null && array_key_exists('config', $cap) && $cap['config'] === null && ($cap['delivered'] ?? 0) === 1, json_encode($cap['delivered'] ?? null));
check('capture: refused paths leave no folder behind', ($cap['created'] ?? true) === false && count(scandir(__DIR__)) === $capTestsBefore);
$capBad = $capDocRoot . DIRECTORY_SEPARATOR . 'cap-probe-' . $capTag . '-refused';
$capRefused = $capRun($capRefusedProbe, ['MAIL_CAPTURE_DIR' => $capBad]);
check('capture: the configuration check reports the unusable folder, delivery is refused, nothing is created',
    ($capRefused['config'] ?? null) === $capOutside && str_starts_with((string) ($capRefused['deliver'] ?? ''), 'refused:') && ($capRefused['created'] ?? true) === false && !is_dir($capBad),
    json_encode($capRefused));
foreach (glob($capValid . DIRECTORY_SEPARATOR . '*') ?: [] as $capFile) {
    @unlink($capFile);
}
@rmdir($capValid);
@rmdir(dirname($capValid));
@rmdir($capFakeRoot);
if ($capJunction) {
    @rmdir($capLink); // removes the junction only, never its target
}

require_once __DIR__ . '/../api/helpers/security.php';
$policyCode = static fn (mixed $password, string $email = ''): ?string => passwordPolicyErrors($password, $email)[0]['code'] ?? null;
check('password required', $policyCode(null) === 'REQUIRED');
check('password too short', $policyCode('Abc-12345') === 'PASSWORD_TOO_SHORT');
check('password longer than 72 bytes refused', $policyCode(str_repeat('Ab3-', 19)) === 'PASSWORD_TOO_LONG');
check('password with surrounding spaces refused', $policyCode(' Abcdef-123 ') === 'PASSWORD_WHITESPACE');
check('password equal to email refused', $policyCode('Amina.Warsame@example.com', 'amina.warsame@example.com') === 'PASSWORD_MATCHES_EMAIL');
check('password equal to email name refused', $policyCode('amina.warsame', 'amina.warsame@example.com') === 'PASSWORD_MATCHES_EMAIL');
check('repetitive password refused', $policyCode('abababababab') === 'PASSWORD_TOO_SIMPLE');
check('reasonable password accepted', $policyCode('Hargeisa-Market-2026', 'amina@example.com') === null);
$temporary = generateTemporaryPassword();
check('temporary password is 16 unambiguous characters and passes policy', strlen($temporary) === 16
    && preg_match('/[01OIlo]/', $temporary) === 0 && $policyCode($temporary) === null);
check('temporary passwords differ', generateTemporaryPassword() !== generateTemporaryPassword());

$account = ['password_hash' => '$2y$10$abc', 'role_id' => 3, 'is_active' => 1];
$fingerprint = sessionFingerprint($account);
check('fingerprint is stable', $fingerprint === sessionFingerprint($account));
check('password change alters fingerprint', $fingerprint !== sessionFingerprint(['password_hash' => '$2y$10$abd'] + $account));
check('role change alters fingerprint', $fingerprint !== sessionFingerprint(['role_id' => 2] + $account));
check('deactivation alters fingerprint', $fingerprint !== sessionFingerprint(['is_active' => 0] + $account));
check('fingerprint does not reveal the hash', !str_contains($fingerprint, 'abc') && strlen($fingerprint) === 64);

[$qrToken, $qrHash] = newQrToken();
check('QR token is 64 hex characters and stored as its SHA-256 hash', preg_match('/^[a-f0-9]{64}$/D', $qrToken) === 1 && $qrHash === hash('sha256', $qrToken));
$qr = qrPayload($qrToken);
check('verification URL keeps the token in the fragment', str_ends_with($qr['verificationUrl'], '/web/?page=verify#token=' . $qrToken)
    && !str_contains((string) parse_url($qr['verificationUrl'], PHP_URL_QUERY), $qrToken));
check('LIKE patterns escape wildcards', likePattern('50%_off\\') === '%50\\%\\_off\\\\%');

// Phase 6B: catalog prices, discounts, stock bands and inventory transitions.
require_once __DIR__ . '/../api/helpers/catalog.php';
check('price "499.99" is 49999 cents', parseMoneyCents('499.99', 'listPrice') === 49999);
check('price "12.5" is 1250 cents', parseMoneyCents('12.5', 'listPrice') === 1250);
check('whole-dollar integer price', parseMoneyCents(300, 'listPrice') === 30000);
check('JSON float 279.5 is exactly 27950 cents', parseMoneyCents(279.5, 'listPrice') === 27950);
check('JSON float 0.29 is exactly 29 cents (no binary rounding)', parseMoneyCents(0.29, 'listPrice') === 29);
check('JSON float 19.99 is exactly 1999 cents', parseMoneyCents(19.99, 'listPrice') === 1999);
check('price with surrounding spaces accepted', parseMoneyCents(' 10.00 ', 'listPrice') === 1000);
expectCode('price with three decimals refused', 'VALIDATION_FAILED', static fn () => parseMoneyCents('1.999', 'listPrice'));
expectCode('negative price refused', 'VALIDATION_FAILED', static fn () => parseMoneyCents('-1.00', 'listPrice'));
expectCode('price in exponent form refused', 'VALIDATION_FAILED', static fn () => parseMoneyCents('1e3', 'listPrice'));
expectCode('price with thousands separator refused', 'VALIDATION_FAILED', static fn () => parseMoneyCents('1,000.00', 'listPrice'));
expectCode('boolean price refused', 'VALIDATION_FAILED', static fn () => parseMoneyCents(true, 'listPrice'));
expectCode('zero price refused', 'VALIDATION_FAILED', static fn () => parseMoneyCents('0.00', 'listPrice'));
check('zero accepted where allowed (acquisition cost)', parseMoneyCents('0', 'acquisitionCost', true, true) === 0);
expectCode('price above 100000.00 refused', 'VALIDATION_FAILED', static fn () => parseMoneyCents('100000.01', 'listPrice'));
check('price of exactly 100000.00 accepted', parseMoneyCents('100000.00', 'listPrice') === CATALOG_MAX_PRICE_CENTS);
expectCode('missing required price refused', 'VALIDATION_FAILED', static fn () => parseMoneyCents(null, 'listPrice'));
check('missing optional price is null', parseMoneyCents(null, 'salePrice', false) === null && parseMoneyCents('', 'salePrice', false) === null);
check('cents to decimal string', centsToDecimal(49999) === '499.99' && centsToDecimal(5) === '0.05' && centsToDecimal(0) === '0.00' && centsToDecimal(null) === null);
check('decimal string to cents', decimalToCents('499.00') === 49900 && decimalToCents('0.5') === 50 && decimalToCents(null) === null);
check('10% discount on 499.99 -> 449.99', catalogDiscount(49999, 44999) === ['priceCents' => 44999, 'discountCents' => 5000, 'discountPercent' => 10]);
check('discount percent is rounded down (9.99% shows 9%)', catalogDiscount(100000, 90010)['discountPercent'] === 9);
check('no sale price: no discount', catalogDiscount(50000, null) === ['priceCents' => 50000, 'discountCents' => 0, 'discountPercent' => 0]);
check('sale price not lower than price gives no discount', catalogDiscount(50000, 50000)['discountCents'] === 0);
expectCode('sale price equal to the price refused', 'VALIDATION_FAILED', static fn () => assertValidSalePrice(1000, 1000));
expectCode('sale price above the price refused', 'VALIDATION_FAILED', static fn () => assertValidSalePrice(1000, 1200));
expectCode('lower sale price accepted', null, static fn () => assertValidSalePrice(1000, 999));
check('staff discount of exactly 5% needs no manager', !discountRequiresManagerApproval(10000, 9500));
check('staff discount of 5.01% needs a manager', discountRequiresManagerApproval(10000, 9499));
check('staff discount limit is 5%', STAFF_DISCOUNT_LIMIT_PERCENT === 5);
check('no discount needs no manager', !discountRequiresManagerApproval(10000, 10000) && !discountRequiresManagerApproval(10000, 12000));
check('stock band: 0 units is out of stock', stockBand(0, 2) === 'out_of_stock');
check('stock band: units up to the threshold are low stock', stockBand(1, 2) === 'low_stock' && stockBand(2, 2) === 'low_stock');
check('stock band: above the threshold is in stock', stockBand(3, 2) === 'in_stock');
check('stock band: threshold 0 never shows low stock', stockBand(1, 0) === 'in_stock');
check('manual: in stock -> damaged allowed', inventoryManualTransitionAllowed('in_stock', 'damaged'));
check('manual: damaged -> in stock goes through repair', !inventoryManualTransitionAllowed('damaged', 'in_stock') && inventoryManualTransitionAllowed('damaged', 'under_repair') && inventoryManualTransitionAllowed('under_repair', 'in_stock'));
foreach (['reserved', 'sold', 'replaced', 'returned'] as $workflowStatus) {
    $reachable = false;
    foreach (INVENTORY_STATUSES as $from) {
        $reachable = $reachable || inventoryManualTransitionAllowed($from, $workflowStatus);
    }
    check("manual changes never set {$workflowStatus}", !$reachable);
}
check('manual: sold, reserved and replaced units cannot be changed by hand', (INVENTORY_MANUAL_TRANSITIONS['sold'] ?? null) === null && (INVENTORY_MANUAL_TRANSITIONS['reserved'] ?? null) === null && (INVENTORY_MANUAL_TRANSITIONS['replaced'] ?? null) === null);
check('system: in stock -> sold and -> replaced allowed', inventorySystemTransitionAllowed('in_stock', 'sold') && inventorySystemTransitionAllowed('in_stock', 'replaced'));
check('system: sold -> in stock not allowed (returns go through "returned")', !inventorySystemTransitionAllowed('sold', 'in_stock') && inventorySystemTransitionAllowed('sold', 'returned'));
check('returned units need a manager', inventoryTransitionRequiresManager('returned', 'in_stock') && !inventoryTransitionRequiresManager('damaged', 'under_repair'));
check('every transition uses a known status', (static function (): bool {
    foreach ([INVENTORY_MANUAL_TRANSITIONS, INVENTORY_SYSTEM_TRANSITIONS] as $map) {
        foreach ($map as $from => $targets) {
            if (!in_array($from, INVENTORY_STATUSES, true) || array_diff($targets, INVENTORY_STATUSES) !== []) {
                return false;
            }
        }
    }
    return true;
})());
check('warranty registration statuses', INVENTORY_WARRANTY_STATUSES === ['in_stock', 'sold', 'replaced']);
check('slug from a product name', catalogSlug('Samsung Galaxy S24 Ultra') === 'samsung-galaxy-s24-ultra');
check('slug drops punctuation and repeated separators', catalogSlug('  Redmi Note 13 Pro+ (5G)!! ') === 'redmi-note-13-pro-5g');
check('slug is cut at the length limit without a trailing dash', catalogSlug('abc def ghi', 7) === 'abc-def');
check('valid slugs', validSlug('apple-iphone-13') && !validSlug('Apple-iPhone') && !validSlug('a--b') && !validSlug('-a') && !validSlug(''));
check('specifications stored in a fixed order without empty values', normalizeSpecifications(['battery' => ' 5000 mAh ', 'display' => '6.7-inch', 'weight' => '']) === '{"display":"6.7-inch","battery":"5000 mAh"}');
check('empty specifications are stored as nothing', normalizeSpecifications([]) === null && normalizeSpecifications(null) === null);
expectCode('unknown specification refused', 'VALIDATION_FAILED', static fn () => normalizeSpecifications(['ram' => '8 GB']));
expectCode('specifications as a list refused', 'VALIDATION_FAILED', static fn () => normalizeSpecifications(['a']));
expectCode('non-text specification refused', 'VALIDATION_FAILED', static fn () => normalizeSpecifications(['battery' => 5000]));
check('variant label: phone', variantLabel(8, 256, 'new') === '8 GB RAM · 256 GB · New');
check('variant label: laptop with processor and 1 TB', variantLabel(16, 1024, 'refurbished', 'Intel Core i7') === 'Intel Core i7 · 16 GB RAM · 1 TB · Refurbished');
check('variant label: condition only', variantLabel(null, null, 'used') === 'Used');

// ---------------------------------------------------------------------------
echo "\nPart 2 - database rules (temporary tables)\n";

$pdo = null;
if (getenv('SKIP_DB_TESTS') === '1') {
    echo "  SKIP  database tests disabled by SKIP_DB_TESTS=1\n";
    $skipped++;
} else {
    $dbName = getenv('TEST_DB_NAME') ?: 'test';
    if ($dbName !== 'test' && !str_ends_with($dbName, '_test')) {
        fwrite(STDERR, "Refusing to use database '{$dbName}': only 'test' or '*_test' databases are allowed.\n");
        exit(2);
    }
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                getenv('TEST_DB_HOST') ?: '127.0.0.1', getenv('TEST_DB_PORT') ?: '3306', $dbName),
            getenv('TEST_DB_USER') ?: 'root',
            getenv('TEST_DB_PASS') ?: '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        echo "  (connected to isolated database '{$dbName}')\n";
    } catch (PDOException $exception) {
        echo "  SKIP  database unavailable: {$exception->getCode()}\n";
        $skipped++;
    }
}

if ($pdo instanceof PDO) {
    $schema = [
        'roles' => 'id INT PRIMARY KEY, name VARCHAR(40) NOT NULL',
        'users' => 'id INT PRIMARY KEY, role_id INT NULL, is_active TINYINT NOT NULL DEFAULT 1',
        'warranties' => 'id INT PRIMARY KEY, product_item_id INT NOT NULL, coverage_start DATE NOT NULL, expires_on DATE NOT NULL, revoked_at DATETIME NULL',
        'claims' => 'id INT PRIMARY KEY, warranty_id INT NOT NULL, status VARCHAR(20) NOT NULL',
        'claim_status_history' => 'id INT AUTO_INCREMENT PRIMARY KEY, claim_id INT NOT NULL, changed_by INT NULL, previous_status VARCHAR(20) NULL, new_status VARCHAR(20) NOT NULL, reason TEXT NULL',
        'repairs' => 'id INT PRIMARY KEY, claim_id INT NOT NULL, status VARCHAR(20) NOT NULL',
        'replacements' => 'id INT PRIMARY KEY, claim_id INT NOT NULL, status VARCHAR(20) NOT NULL, replacement_product_item_id INT NULL',
    ];
    foreach ($schema as $table => $columns) {
        $pdo->exec("CREATE TEMPORARY TABLE `{$table}` ({$columns}) ENGINE=InnoDB");
    }
    $reset = static function () use ($pdo, $schema): void {
        foreach (array_keys($schema) as $table) {
            $pdo->exec("DELETE FROM `{$table}`");
        }
    };
    // Relative to the business date (BUSINESS_TIMEZONE), the "today" the rules compare against,
    // so the boundary checks also hold between midnight in Mogadishu and midnight UTC.
    $d = static fn (string $modifier): string => (new DateTimeImmutable(businessToday()))->modify($modifier)->format('Y-m-d');

    // Warranty overlap
    $reset();
    $pdo->exec("INSERT INTO warranties VALUES (1, 10, '{$d('-100 days')}', '{$d('+264 days')}', NULL)");
    expectCode('overlapping warranty rejected', 'WARRANTY_OVERLAP',
        fn () => assertNoOverlappingWarranty($pdo, 10, $d('today'), $d('+364 days')));
    expectCode('warranty starting after existing coverage allowed', null,
        fn () => assertNoOverlappingWarranty($pdo, 10, $d('+265 days'), $d('+629 days')));
    expectCode('different item allowed', null,
        fn () => assertNoOverlappingWarranty($pdo, 11, $d('today'), $d('+364 days')));
    $pdo->exec("UPDATE warranties SET revoked_at = NOW() WHERE id = 1");
    expectCode('revoked warranty does not block new coverage', null,
        fn () => assertNoOverlappingWarranty($pdo, 10, $d('today'), $d('+364 days')));

    // Claimable warranty
    $reset();
    $pdo->exec("INSERT INTO warranties VALUES
        (1, 1, '{$d('-10 days')}', '{$d('+355 days')}', NULL),
        (2, 2, '{$d('-400 days')}', '{$d('-35 days')}', NULL),
        (3, 3, '{$d('-10 days')}', '{$d('+355 days')}', NOW()),
        (4, 4, '{$d('-364 days')}', '{$d('today')}', NULL)");
    expectCode('active warranty accepts a claim', null, fn () => lockClaimableWarranty($pdo, 1));
    expectCode('expired warranty rejects a claim', 'WARRANTY_NOT_ACTIVE', fn () => lockClaimableWarranty($pdo, 2));
    expectCode('revoked warranty rejects a claim', 'WARRANTY_NOT_ACTIVE', fn () => lockClaimableWarranty($pdo, 3));
    expectCode('warranty ending today accepts a claim', null, fn () => lockClaimableWarranty($pdo, 4));
    expectCode('missing warranty is not found', 'NOT_FOUND', fn () => lockClaimableWarranty($pdo, 99));
    try {
        lockClaimableWarranty($pdo, 2);
    } catch (ApiException $exception) {
        check('expired reason reported in details', ($exception->details[0]['code'] ?? '') === 'EXPIRED');
    }

    // Duplicate open claims
    foreach (['submitted', 'approved', 'in_repair'] as $status) {
        $reset();
        $pdo->exec("INSERT INTO claims VALUES (1, 1, '{$status}')");
        expectCode("{$status} claim blocks another claim", 'OPEN_CLAIM_EXISTS', fn () => assertNoOpenClaim($pdo, 1));
    }
    foreach (['rejected', 'resolved', 'closed'] as $status) {
        $reset();
        $pdo->exec("INSERT INTO claims VALUES (1, 1, '{$status}')");
        expectCode("{$status} claim allows a new claim", null, fn () => assertNoOpenClaim($pdo, 1));
    }

    // Serviceable claims
    $reset();
    $pdo->exec("INSERT INTO claims VALUES (1, 1, 'approved'), (2, 1, 'submitted'), (3, 1, 'in_repair'), (4, 1, 'rejected')");
    expectCode('approved claim serviceable', null, fn () => lockServiceableClaim($pdo, 1));
    expectCode('submitted claim not serviceable', 'CLAIM_NOT_ELIGIBLE', fn () => lockServiceableClaim($pdo, 2));
    expectCode('in-repair claim serviceable', null, fn () => lockServiceableClaim($pdo, 3));
    expectCode('rejected claim not serviceable', 'CLAIM_NOT_ELIGIBLE', fn () => lockServiceableClaim($pdo, 4));
    expectCode('missing claim not found', 'NOT_FOUND', fn () => lockServiceableClaim($pdo, 99));

    // Repairs
    $reset();
    $pdo->exec("INSERT INTO repairs VALUES (1, 1, 'in_progress'), (2, 2, 'completed'), (3, 3, 'cancelled')");
    expectCode('open repair blocks a second repair', 'REPAIR_ALREADY_OPEN', fn () => assertNoOpenRepair($pdo, 1));
    expectCode('completed repair allows a new repair', null, fn () => assertNoOpenRepair($pdo, 2));
    expectCode('cancelled repair allows a new repair', null, fn () => assertNoOpenRepair($pdo, 3));

    // Replacements
    $reset();
    $pdo->exec("INSERT INTO replacements VALUES (1, 1, 'pending', NULL), (2, 2, 'finalized', 50), (3, 3, 'rejected', NULL)");
    expectCode('pending replacement blocks another request', 'REPLACEMENT_EXISTS', fn () => assertNoActiveReplacement($pdo, 1));
    expectCode('finalized replacement blocks another request', 'REPLACEMENT_EXISTS', fn () => assertNoActiveReplacement($pdo, 2));
    expectCode('rejected replacement allows a new request', null, fn () => assertNoActiveReplacement($pdo, 3));

    // Replacement item availability
    $reset();
    $pdo->exec("INSERT INTO warranties VALUES (1, 20, '{$d('-10 days')}', '{$d('+355 days')}', NOW())");
    $pdo->exec("INSERT INTO replacements VALUES (1, 1, 'finalized', 30), (2, 2, 'approved', NULL)");
    expectCode('item under any warranty unavailable', 'REPLACEMENT_ITEM_UNAVAILABLE', fn () => assertReplacementItemAvailable($pdo, 20, 2));
    expectCode('item issued by another replacement unavailable', 'REPLACEMENT_ITEM_UNAVAILABLE', fn () => assertReplacementItemAvailable($pdo, 30, 2));
    expectCode('unused stock item available', null, fn () => assertReplacementItemAvailable($pdo, 40, 2));

    // Last administrator
    $reset();
    $pdo->exec("INSERT INTO roles VALUES (1, 'administrator'), (2, 'manager')");
    $pdo->exec("INSERT INTO users VALUES (1, 1, 1), (2, 2, 1), (3, 1, 0)");
    expectCode('only active administrator protected', 'LAST_ADMINISTRATOR', fn () => assertAdministratorRemains($pdo, 1));
    expectCode('non-administrator target allowed', null, fn () => assertAdministratorRemains($pdo, 2));
    $pdo->exec("INSERT INTO users VALUES (4, 1, 1)");
    expectCode('administrator may be demoted when another remains', null, fn () => assertAdministratorRemains($pdo, 1));

    // Claim status change with history
    $reset();
    $pdo->exec("INSERT INTO claims VALUES (1, 1, 'approved')");
    expectCode('approved -> in_repair recorded', null, fn () => changeClaimStatus($pdo, 1, 'approved', 'in_repair', 7, 'Repair opened.'));
    $claimStatus = $pdo->query('SELECT status FROM claims WHERE id = 1')->fetchColumn();
    $history = $pdo->query('SELECT previous_status, new_status, changed_by FROM claim_status_history')->fetchAll();
    check('claim status updated', $claimStatus === 'in_repair');
    check('history row written', count($history) === 1 && $history[0]['previous_status'] === 'approved'
        && $history[0]['new_status'] === 'in_repair' && (int) $history[0]['changed_by'] === 7);
    expectCode('stale status change rejected', 'INVALID_STATE', fn () => changeClaimStatus($pdo, 1, 'approved', 'in_repair', 7, null));
    $historyCount = (int) $pdo->query('SELECT COUNT(*) FROM claim_status_history')->fetchColumn();
    check('rejected change writes no history', $historyCount === 1);
}

echo "\nResult: {$passed} passed, {$failed} failed, {$skipped} skipped\n";
exit($failed > 0 ? 1 : 0);
