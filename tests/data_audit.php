<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Data integrity audit (Lab 06 Phase 5B, extended in Phase 5C) against the
 * DISPOSABLE test database.
 *
 * Usage:  C:\xampp\php\php.exe tests\data_audit.php
 *
 *   1. Refuses any database not named "test"/"*_test" and the protected
 *      dammaanad_db / dammaanad_test (tests/support.php).
 *   2. Loads database/database.sql and the seed as it shipped in Phase 5B
 *      (tests/fixtures/seed_phase5b_original.sql), then runs the read-only
 *      database/integrity_audit.sql. That seed has known findings (dates left
 *      to the import time, two claim-status gaps, a replacement on a
 *      never-approved claim, a pre-transfer replacement, three leap-year
 *      expiry dates: 27 findings; plus, with the Phase 5C checks, six IMEI
 *      check digits and an approval without a coverage snapshot). The exact
 *      list is asserted below, which also proves each audit query works.
 *   3. Applies the Phase 5B test-only corrections
 *      (tests/fixtures/seed_corrections.sql) to that copy: only the seven
 *      Phase 5C findings remain.
 *   4. Loads the corrected database/seed.sql (Phase 5C) into a fresh schema:
 *      it must have no findings and keep every demonstration scenario.
 *   5. Drops the Dammaanad tables again.
 *
 * The audit never writes: it runs in a READ ONLY transaction and accepts
 * SELECT statements only.
 */

require __DIR__ . '/support.php';

$passed = 0;
$failed = 0;
function auditCheck(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($ok || $detail === '' ? '' : "\n        {$detail}") . "\n";
}

$pdo = pdoTest($db);
register_shutdown_function(static fn () => dropSchemaTables($pdo));
dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/tests/fixtures/seed_phase5b_original.sql'), $db, $mysqlCli);

echo "== Seed data as shipped in Phase 5B (tests/fixtures/seed_phase5b_original.sql)\n";
$seedFindings = runIntegrityAudit($pdo, $root);
foreach ($seedFindings as $finding) {
    echo "  finding  {$finding['check']}  {$finding['record']}  ({$finding['detail']})\n";
}
// Known findings of the shipped seed. Each one is explained in docs/DATA_INTEGRITY.md.
$expected = [
    'REPLACEMENT_DECIDED_BEFORE_REQUEST RPL-000002', 'REPLACEMENT_DECIDED_BEFORE_REQUEST RPL-000003', 'REPLACEMENT_DECIDED_BEFORE_REQUEST RPL-000004',
    'CLAIM_HISTORY_BEFORE_CLAIM CLM-000001', 'CLAIM_HISTORY_BEFORE_CLAIM CLM-000002', 'CLAIM_HISTORY_BEFORE_CLAIM CLM-000003',
    'CLAIM_HISTORY_BEFORE_CLAIM CLM-000004', 'CLAIM_HISTORY_BEFORE_CLAIM CLM-000005',
    'CLAIM_OUTSIDE_COVERAGE CLM-000002', 'CLAIM_OUTSIDE_COVERAGE CLM-000003', 'CLAIM_OUTSIDE_COVERAGE CLM-000004',
    'REPAIR_BEFORE_CLAIM RPR-000001', 'REPAIR_BEFORE_CLAIM RPR-000002',
    'APPROVED_CLAIM_WITH_OPEN_REPAIR CLM-000002',
    'SERVICE_ON_UNAPPROVED_CLAIM CLM-000003', 'SERVICE_ON_UNAPPROVED_CLAIM CLM-000004',
    'CLAIM_HISTORY_INVALID_STEP CLM-000003',
    'WARRANTY_REGISTERED_AFTER_EXPIRY W-000002', 'WARRANTY_REGISTERED_AFTER_EXPIRY W-000003', 'WARRANTY_REGISTERED_AFTER_EXPIRY W-000004',
    'WARRANTY_REGISTERED_AFTER_EXPIRY W-000005', 'WARRANTY_REGISTERED_AFTER_EXPIRY W-000007', 'WARRANTY_REGISTERED_AFTER_EXPIRY W-000009',
    'FINALIZED_WITHOUT_TRANSFER RPL-000004',
    'WARRANTY_EXPIRY_RULE W-000004', 'WARRANTY_EXPIRY_RULE W-000006', 'WARRANTY_EXPIRY_RULE W-000008',
];
// Phase 5C checks 26-28 (database/integrity_audit.sql).
$phase5c = [
    'IMEI_CHECK_DIGIT_INVALID unit 1', 'IMEI_CHECK_DIGIT_INVALID unit 2', 'IMEI_CHECK_DIGIT_INVALID unit 3',
    'IMEI_CHECK_DIGIT_INVALID unit 4', 'IMEI_CHECK_DIGIT_INVALID unit 10', 'IMEI_CHECK_DIGIT_INVALID unit 11',
    'APPROVED_REPLACEMENT_WITHOUT_SNAPSHOT RPL-000002',
];
auditCheck('The Phase 5B list still has its 27 findings', count($expected) === 27, (string) count($expected));
$expected = array_merge($expected, $phase5c);
$found = array_map(static fn (array $finding): string => $finding['check'] . ' ' . $finding['record'], $seedFindings);
sort($expected);
sort($found);
auditCheck('The audit finds exactly the known issues of the Phase 5B seed (' . count($expected) . ')', $found === $expected,
    'missing: ' . implode(', ', array_diff($expected, $found)) . ' | unexpected: ' . implode(', ', array_diff($found, $expected)));
$rpl2 = array_values(array_filter($seedFindings, static fn (array $f): bool => $f['record'] === 'RPL-000002'))[0]['detail'] ?? '';
auditCheck('RPL-000002 is reported as decided in January 2025 but recorded as requested at import time', str_contains($rpl2, 'decided 2025-01-16'), $rpl2);
$beforeCounts = $pdo->query('SELECT (SELECT COUNT(*) FROM claims), (SELECT COUNT(*) FROM repairs), (SELECT COUNT(*) FROM replacements), (SELECT COUNT(*) FROM warranties)')->fetch(PDO::FETCH_NUM);
runIntegrityAudit($pdo, $root);
$afterCounts = $pdo->query('SELECT (SELECT COUNT(*) FROM claims), (SELECT COUNT(*) FROM repairs), (SELECT COUNT(*) FROM replacements), (SELECT COUNT(*) FROM warranties)')->fetch(PDO::FETCH_NUM);
auditCheck('Running the audit changes nothing', $beforeCounts === $afterCounts);

echo "\n== Phase 5B seed + tests/fixtures/seed_corrections.sql (the Phase 5B test-only corrections)\n";
applySeedFixtureCorrections($db, $root, $mysqlCli);
$fixtureFound = array_map(static fn (array $finding): string => $finding['check'] . ' ' . $finding['record'], runIntegrityAudit($pdo, $root));
sort($fixtureFound);
$remaining = $phase5c;
sort($remaining);
auditCheck('The Phase 5B corrections leave only the seven Phase 5C findings', $fixtureFound === $remaining, implode(', ', $fixtureFound));

echo "\n== Corrected seed (database/seed.sql, Phase 5C)\n";
dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
$seedNow = runIntegrityAudit($pdo, $root);
foreach ($seedNow as $finding) {
    echo "  finding  {$finding['check']}  {$finding['record']}  ({$finding['detail']})\n";
}
auditCheck('database/seed.sql passes every integrity check', $seedNow === [], count($seedNow) . ' finding(s)');
$rpl2Dates = $pdo->query('SELECT created_at, decision_at, approved_on, approval_expires_on, approval_remaining_days FROM replacements WHERE id = 2')->fetch(PDO::FETCH_NUM);
auditCheck('RPL-000002 is requested before it is decided and records 53 days of coverage at approval',
    ($rpl2Dates[0] ?? '') < ($rpl2Dates[1] ?? '') && ($rpl2Dates[2] ?? '') === '2025-01-16' && ($rpl2Dates[3] ?? '') === '2025-03-09' && (int) ($rpl2Dates[4] ?? 0) === 53,
    implode(' / ', $rpl2Dates ?: []));
$transfer = $pdo->query('SELECT r.replacement_warranty_id, n.transferred_from_warranty_id, o.transferred_at, n.expires_on = o.expires_on FROM replacements r JOIN warranties n ON n.id = r.replacement_warranty_id JOIN warranties o ON o.id = n.transferred_from_warranty_id WHERE r.id = 4')->fetch(PDO::FETCH_NUM);
auditCheck('RPL-000004 links to W-000011, which continues W-000006 with the same end date',
    (int) ($transfer[0] ?? 0) === 11 && (int) ($transfer[1] ?? 0) === 6 && ($transfer[2] ?? null) !== null && (int) ($transfer[3] ?? 0) === 1, json_encode($transfer));
$statuses = $pdo->query("SELECT GROUP_CONCAT(CONCAT(id, ':', status) ORDER BY id) FROM claims")->fetchColumn();
auditCheck('Claim statuses keep the demonstration scenarios (submitted, in repair, rejected, resolved)', $statuses === '1:submitted,2:in_repair,3:in_repair,4:rejected,5:resolved,6:resolved', (string) $statuses);
$replacements = $pdo->query("SELECT GROUP_CONCAT(CONCAT(id, ':', status, ':', claim_id) ORDER BY id) FROM replacements")->fetchColumn();
auditCheck('Replacements keep one of each state: pending, approved, rejected (on an approved claim) and completed', $replacements === '1:pending:2,2:approved:3,3:rejected:6,4:finalized:5', (string) $replacements);
$imeis = $pdo->query('SELECT imei FROM product_items WHERE imei IS NOT NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
require_once $root . '/api/helpers/business_rules.php';
auditCheck('Every seed IMEI is 15 digits with a valid check digit', $imeis !== [] && array_filter($imeis, static fn (string $imei): bool => !imeiChecksumValid($imei)) === [], implode(', ', $imeis));

echo "\nData audit result: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
