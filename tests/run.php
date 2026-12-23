<?php
declare(strict_types=1);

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

$today = new DateTimeImmutable('today');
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

check('transfer keeps original expiry; coverage starts on transfer date', transferredCoverage('2027-06-30', '2026-12-23') === ['2026-12-23', 190]);
check('transfer on the expiry date keeps one day', transferredCoverage('2026-12-23', '2026-12-23') === ['2026-12-23', 1]);
check('transfer after expiry starts on the expiry date', transferredCoverage('2026-01-01', '2026-12-23') === ['2026-01-01', 1]);
$coverageConsistent = true;
foreach (['2026-12-24', '2027-02-28', '2028-02-29', '2029-12-31'] as $expiry) {
    [$start, $duration] = transferredCoverage($expiry, '2026-12-23');
    $computed = (new DateTimeImmutable($start))->modify('+' . ($duration - 1) . ' days')->format('Y-m-d');
    $coverageConsistent = $coverageConsistent && $computed === $expiry;
}
check('transferred start + duration - 1 equals expiry (inclusive rule)', $coverageConsistent);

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
    $d = static fn (string $modifier): string => (new DateTimeImmutable('today'))->modify($modifier)->format('Y-m-d');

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
