<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Phase 6B final corrections, run by tests/api_integration.php right after
 * tests/phase6b_integration.php in the same scope (disposable `test`
 * database, synthetic data only):
 *   - product stock with mixed variant availability (separate
 *     "some variants unavailable" indicator, variant thresholds kept);
 *   - IMEI uniqueness across both SIM slots enforced by the database
 *     (migration 010), including concurrent and reversed registrations;
 *   - linking older untracked units to a variant (manager only, history
 *     decides the starting status, confirmation, audit);
 *   - a request with an unknown session id leaves the browser's cookie alone
 *     (the Firefox E2E race), while known sessions are still ended.
 */
if (!isset($pdo, $base, $db, $accounts, $pManager, $pStaff, $pAdmin, $pCustomer, $p6Imei, $run, $brandId, $phones, $auditCount, $detail)) {
    fwrite(STDERR, "Run through tests/api_integration.php.\n");
    exit(1);
}

$unitInDb = static fn (int $id): array => (array) $pdo->query('SELECT variant_id, stock_status FROM product_items WHERE id = ' . $id)->fetch();
$sqlError = static function (PDO $connection, string $sql, array $params = []): ?int {
    try {
        $connection->prepare($sql)->execute($params);
        return null;
    } catch (PDOException $exception) {
        return (int) ($exception->errorInfo[1] ?? 0);
    }
};

// ===========================================================================
section('Phase 6B corrections - product stock with mixed variant availability');
[$s, $b] = $pManager->request('POST', '/catalog-admin/products', ['sku' => 'PH-6BM-' . $run, 'brandId' => $brandId, 'categoryId' => $phones,
    'model' => 'Mix ' . $run, 'descriptionEn' => 'Synthetic phone for mixed availability tests.']);
$mixId = (int) (d($b)['id'] ?? 0);
[, $b] = $pManager->request('POST', '/catalog-admin/products/' . $mixId . '/variants', ['sku' => 'PH-6BM-' . $run . '-N-4-64', 'condition' => 'new', 'ramGb' => 4, 'storageGb' => 64, 'listPrice' => '199.00', 'lowStockThreshold' => 2]);
$mixV1 = (int) (d($b)['id'] ?? 0);
[, $b] = $pManager->request('POST', '/catalog-admin/products/' . $mixId . '/variants', ['sku' => 'PH-6BM-' . $run . '-N-8-128', 'condition' => 'new', 'ramGb' => 8, 'storageGb' => 128, 'listPrice' => '259.00', 'lowStockThreshold' => 2]);
$mixV2 = (int) (d($b)['id'] ?? 0);
check('Setup: product with two variants (low-stock level 2 each)', $mixId > 0 && $mixV1 > 0 && $mixV2 > 0, (string) $s);
$receive = function (int $variantId) use ($pStaff, $p6Imei): int {
    [, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $variantId, 'imei' => $p6Imei()]);
    return (int) (d($b)['id'] ?? 0);
};
$v1Units = [$receive($mixV1), $receive($mixV1), $receive($mixV1)];
$mixStock = function () use ($pManager, $mixId): array {
    [, $b] = $pManager->request('GET', '/catalog-admin/products/' . $mixId);
    $variants = [];
    foreach (d($b)['variants'] ?? [] as $variant) {
        $variants[$variant['id']] = $variant['stock'];
    }
    return [d($b)['stock'] ?? [], $variants];
};
$listed = function (string $stockFilter) use ($pManager, $mixId, $run): bool {
    [, $b] = $pManager->request('GET', '/catalog-admin/products?stock=' . $stockFilter . '&q=' . urlencode('PH-6BM-' . $run));
    return in_array($mixId, array_column(d($b), 'id'), true);
};
[$stock, $variants] = $mixStock();
check('3 units in one variant, the other sold out: product "in stock" with 3 available', ($stock['band'] ?? '') === 'in_stock' && ($stock['available'] ?? -1) === 3, json_encode($stock));
check('...and the separate "some variants unavailable" indicator is set', ($stock['someVariantsUnavailable'] ?? null) === true && ($stock['outOfStockVariants'] ?? -1) === 1 && ($stock['lowStockVariants'] ?? -1) === 0, json_encode($stock));
check('Variant bands keep their own thresholds (3 > 2 in stock; 0 out of stock)', ($variants[$mixV1]['band'] ?? '') === 'in_stock' && ($variants[$mixV2]['band'] ?? '') === 'out_of_stock', json_encode($variants));
check('Filter "some variants unavailable" lists it; "low stock" and "out of stock" do not; "available" does',
    $listed('partial') && !$listed('low') && !$listed('out') && $listed('available'));
[, $b] = $pManager->request('GET', '/catalog-admin/products?q=' . urlencode('PH-6BM-' . $run));
$row = array_values(array_filter(d($b), static fn (array $item): bool => $item['id'] === $mixId))[0] ?? [];
check('The catalog list reports the same product stock as the product page', ($row['stock'] ?? null) === $stock, json_encode($row['stock'] ?? null));

$pStaff->request('POST', '/inventory/units/' . $v1Units[0] . '/status', ['status' => 'damaged', 'reason' => 'Dropped in the store (test).']);
[$stock, $variants] = $mixStock();
check('One damaged unit leaves 2 (= the level): variant low, product "low stock" with 2 available and still the indicator',
    ($variants[$mixV1]['band'] ?? '') === 'low_stock' && ($stock['band'] ?? '') === 'low_stock' && ($stock['available'] ?? -1) === 2 && ($stock['someVariantsUnavailable'] ?? null) === true, json_encode($stock));
check('Filter "low stock" now lists it', $listed('low'));

$receive($mixV2);
$receive($mixV2);
$receive($mixV2);
[$stock, $variants] = $mixStock();
check('Every variant has units again: indicator cleared; product low because one variant is at its level',
    ($stock['someVariantsUnavailable'] ?? null) === false && ($stock['band'] ?? '') === 'low_stock' && ($stock['available'] ?? -1) === 5 && ($variants[$mixV2]['band'] ?? '') === 'in_stock', json_encode($stock));
check('Filter "some variants unavailable" no longer lists it', !$listed('partial'));

foreach ([$v1Units[1], $v1Units[2]] as $unitId) {
    $pStaff->request('POST', '/inventory/units/' . $unitId . '/status', ['status' => 'unavailable', 'reason' => 'Kept for display (test).']);
}
[$stock, $variants] = $mixStock();
check('First variant sold out, second has 3 (above its level): product "in stock" with the indicator',
    ($stock['band'] ?? '') === 'in_stock' && ($stock['available'] ?? -1) === 3 && ($stock['someVariantsUnavailable'] ?? null) === true && ($variants[$mixV1]['band'] ?? '') === 'out_of_stock', json_encode($stock));
[, $b] = $pManager->request('POST', '/catalog-admin/products', ['sku' => 'PH-6BE-' . $run, 'brandId' => $brandId, 'categoryId' => $phones, 'model' => 'Empty ' . $run, 'descriptionEn' => 'Synthetic phone without units.']);
$emptyId = (int) (d($b)['id'] ?? 0);
$pManager->request('POST', '/catalog-admin/products/' . $emptyId . '/variants', ['sku' => 'PH-6BE-' . $run . '-N-4-64', 'condition' => 'new', 'ramGb' => 4, 'storageGb' => 64, 'listPrice' => '99.00']);
$pManager->request('POST', '/catalog-admin/products/' . $emptyId . '/variants', ['sku' => 'PH-6BE-' . $run . '-N-8-128', 'condition' => 'new', 'ramGb' => 8, 'storageGb' => 128, 'listPrice' => '129.00']);
[, $b] = $pManager->request('GET', '/catalog-admin/products/' . $emptyId);
check('Two active variants and no units: "out of stock" without the indicator', (d($b)['stock']['band'] ?? '') === 'out_of_stock' && (d($b)['stock']['activeVariants'] ?? 0) === 2
    && (d($b)['stock']['someVariantsUnavailable'] ?? null) === false, json_encode(d($b)['stock'] ?? null));
[, $b] = $pManager->request('GET', '/catalog-admin/products/' . $productId6b);
check('A product without active variants stays "no active variant" without the indicator', (d($b)['stock']['band'] ?? '') === 'not_for_sale' && (d($b)['stock']['someVariantsUnavailable'] ?? null) === false, json_encode(d($b)['stock'] ?? null));

// ===========================================================================
section('Phase 6B corrections - IMEI uniqueness across both slots enforced by the database (migration 010)');
[$s, $b] = $pAdmin->request('GET', '/dashboard');
check('Dashboard reports migration 010 (IMEI registry) as applied', $s === 200 && (d($b)['system']['migrations']['010_imei_registry'] ?? null) === true, json_encode(d($b)['system']['migrations'] ?? null));
// Exact comparison in both directions (unit, slot and value), not only counts:
// IMEIs in use that are not registered as such, and registry rows that do not
// match their unit.
$registryMismatches = static fn (): array => $pdo->query("SELECT CONCAT('missing ', pi.id, ' primary ', pi.imei) FROM product_items pi
        LEFT JOIN product_item_imeis r ON r.product_item_id = pi.id AND r.slot = 'primary' AND r.imei = pi.imei WHERE pi.imei IS NOT NULL AND r.imei IS NULL
        UNION ALL SELECT CONCAT('missing ', pi.id, ' secondary ', pi.secondary_imei) FROM product_items pi
        LEFT JOIN product_item_imeis r ON r.product_item_id = pi.id AND r.slot = 'secondary' AND r.imei = pi.secondary_imei WHERE pi.secondary_imei IS NOT NULL AND r.imei IS NULL
        UNION ALL SELECT CONCAT('extra ', r.product_item_id, ' ', r.slot, ' ', r.imei) FROM product_item_imeis r LEFT JOIN product_items pi ON pi.id = r.product_item_id
        WHERE pi.id IS NULL OR (r.slot = 'primary' AND NOT (pi.imei <=> r.imei)) OR (r.slot = 'secondary' AND NOT (pi.secondary_imei <=> r.imei))")->fetchAll(PDO::FETCH_COLUMN);
$registryMatches = static fn (): bool => $registryMismatches() === [];
check('Every IMEI in use is registered exactly (unit, slot and value), and the registry holds nothing else', $registryMatches(), implode('; ', array_slice($registryMismatches(), 0, 5)));
$dualPrimary = $p6Imei();
$dualSecondary = $p6Imei();
[$s, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $mixV2, 'imei' => $dualPrimary, 'secondaryImei' => $dualSecondary]);
$dualId = (int) (d($b)['id'] ?? 0);
check('Setup: dual-SIM unit received through the API', $s === 201 && $dualId > 0, $s . ' ' . code($b));
$insert = 'INSERT INTO product_items (product_id, serial_number, imei, secondary_imei) VALUES (:p, :s, :i, :x)';
check('Direct SQL: a new unit whose first IMEI is another unit\'s second IMEI is refused (1062)',
    $sqlError($pdo, $insert, ['p' => $mixId, 's' => 'SN6BC-A-' . $run, 'i' => $dualSecondary, 'x' => null]) === 1062);
check('Direct SQL: a new unit whose second IMEI is another unit\'s first IMEI is refused (1062)',
    $sqlError($pdo, $insert, ['p' => $mixId, 's' => 'SN6BC-B-' . $run, 'i' => $p6Imei(), 'x' => $dualPrimary]) === 1062);
$otherId = $receive($mixV2);
$otherImei = (string) $pdo->query('SELECT imei FROM product_items WHERE id = ' . $otherId)->fetchColumn();
check('Direct SQL: changing a second IMEI to another unit\'s first IMEI is refused (1062) and nothing changes',
    $sqlError($pdo, 'UPDATE product_items SET secondary_imei = :x WHERE id = :id', ['x' => $otherImei, 'id' => $dualId]) === 1062
    && $pdo->query('SELECT secondary_imei FROM product_items WHERE id = ' . $dualId)->fetchColumn() === $dualSecondary);
check('Direct SQL: swapping a unit\'s own two IMEIs is allowed and the registry follows',
    $sqlError($pdo, 'UPDATE product_items SET imei = :a, secondary_imei = :b WHERE id = :id', ['a' => $dualSecondary, 'b' => $dualPrimary, 'id' => $dualId]) === null
    && $pdo->query("SELECT slot FROM product_item_imeis WHERE imei = " . $pdo->quote($dualSecondary))->fetchColumn() === 'primary');
$pdo->prepare('UPDATE product_items SET imei = :a, secondary_imei = :b WHERE id = :id')->execute(['a' => $dualPrimary, 'b' => $dualSecondary, 'id' => $dualId]);
check('Direct SQL: a released IMEI can be used again (second IMEI removed, then registered elsewhere)',
    $sqlError($pdo, 'UPDATE product_items SET secondary_imei = NULL WHERE id = :id', ['id' => $dualId]) === null
    && $sqlError($pdo, $insert, ['p' => $mixId, 's' => 'SN6BC-C-' . $run, 'i' => $dualSecondary, 'x' => null]) === null);
check('The registry still matches the units after these changes', $registryMatches());

// Two connections: the second registration waits for the first and then fails.
$race = function (string $firstSql, array $firstParams, string $secondSql, array $secondParams, bool $commitFirst) use ($db): array {
    $first = pdoTest($db);
    $second = pdoTest($db);
    $second->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $first->beginTransaction();
    $first->prepare($firstSql)->execute($firstParams);
    $second->beginTransaction();
    $whileOpen = null;
    try {
        $second->prepare($secondSql)->execute($secondParams);
    } catch (PDOException $exception) {
        $whileOpen = (int) ($exception->errorInfo[1] ?? 0);
    }
    $second->rollBack();
    $commitFirst ? $first->commit() : $first->rollBack();
    $afterwards = null;
    $second->beginTransaction();
    try {
        $second->prepare($secondSql)->execute($secondParams);
    } catch (PDOException $exception) {
        $afterwards = (int) ($exception->errorInfo[1] ?? 0);
    }
    $second->rollBack();
    return [$whileOpen, $afterwards];
};
$raceX = $p6Imei();
[$whileOpen, $afterwards] = $race($insert, ['p' => $mixId, 's' => 'SN6BC-R1-' . $run, 'i' => $raceX, 'x' => null],
    $insert, ['p' => $mixId, 's' => 'SN6BC-R2-' . $run, 'i' => $p6Imei(), 'x' => $raceX], true);
check('Concurrent: first IMEI registered in one transaction, the same IMEI as a second IMEI in another waits (lock wait)', $whileOpen === 1205, (string) $whileOpen);
check('...and after the first commits, the second registration is refused (1062)', $afterwards === 1062, (string) $afterwards);
$raceY = $p6Imei();
[$whileOpen, $afterwards] = $race($insert, ['p' => $mixId, 's' => 'SN6BC-R3-' . $run, 'i' => $p6Imei(), 'x' => $raceY],
    $insert, ['p' => $mixId, 's' => 'SN6BC-R4-' . $run, 'i' => $raceY, 'x' => null], true);
check('Concurrent, reversed: second IMEI first, then the same IMEI as a first IMEI waits and is refused', $whileOpen === 1205 && $afterwards === 1062, $whileOpen . ' / ' . $afterwards);
$raceZ = $p6Imei();
[$whileOpen, $afterwards] = $race($insert, ['p' => $mixId, 's' => 'SN6BC-R5-' . $run, 'i' => $raceZ, 'x' => null],
    $insert, ['p' => $mixId, 's' => 'SN6BC-R6-' . $run, 'i' => $p6Imei(), 'x' => $raceZ], false);
check('Concurrent: when the first registration is rolled back, the waiting one succeeds (no false refusal)', $whileOpen === 1205 && $afterwards === null, $whileOpen . ' / ' . var_export($afterwards, true));
[$s, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $mixV2, 'imei' => $p6Imei(), 'secondaryImei' => $otherImei]);
check('The API still answers 409 DUPLICATE_IDENTIFIER first (its own check runs before the database refuses)', $s === 409 && code($b) === 'DUPLICATE_IDENTIFIER', $s . ' ' . code($b));
check('The registry matches the units after the concurrent attempts', $registryMatches());

// ===========================================================================
section('Phase 6B finalization - migration 010: application fallback, restore without triggers, conflicts and reruns');
$migration010 = (string) file_get_contents($root . '/database/migrations/010_imei_registry.sql');
$registryTriggers = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()
    AND trigger_name IN ('trg_product_items_imeis_insert', 'trg_product_items_imeis_update_release', 'trg_product_items_imeis_update_claim')")->fetchColumn();
$registrySnapshot = static fn (): array => $pdo->query('SELECT CONCAT(imei, \' \', product_item_id, \' \', slot) FROM product_item_imeis ORDER BY imei')->fetchAll(PDO::FETCH_COLUMN);
$apply010 = static function () use ($migration010, $db, $mysqlCli): ?string {
    try {
        runSqlScript($migration010, $db, $mysqlCli);
        return null;
    } catch (RuntimeException $exception) {
        return $exception->getMessage();
    }
};
$migration010Applied = static function () use ($pAdmin): ?bool {
    [, $b] = $pAdmin->request('GET', '/dashboard');
    return d($b)['system']['migrations']['010_imei_registry'] ?? null;
};
$fbPrimary = $p6Imei();
$fbSecondary = $p6Imei();
[$s, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $mixV2, 'imei' => $fbPrimary, 'secondaryImei' => $fbSecondary]);
$fbId = (int) (d($b)['id'] ?? 0);
check('Setup: a dual-SIM unit received while 010 is applied', $s === 201 && $fbId > 0 && $registryMatches(), $s . ' ' . code($b));

// A restore made without triggers (for example mysqldump --skip-triggers):
// the registry table is back, its triggers are not.
foreach (['trg_product_items_imeis_update_claim', 'trg_product_items_imeis_update_release', 'trg_product_items_imeis_insert'] as $trigger) {
    $pdo->exec('DROP TRIGGER IF EXISTS ' . $trigger);
}
check('Without its triggers, 010 is reported as not applied (no database-level protection is claimed)', $registryTriggers() === 0 && $migration010Applied() === false);
[$s, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $mixV2, 'imei' => $p6Imei(), 'secondaryImei' => $fbPrimary]);
check('Application fallback without 010: another unit\'s first IMEI is refused as a second IMEI (409)', $s === 409 && code($b) === 'DUPLICATE_IDENTIFIER', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $mixV2, 'imei' => $fbSecondary]);
check('Application fallback without 010: another unit\'s second IMEI is refused as a first IMEI (409)', $s === 409 && code($b) === 'DUPLICATE_IDENTIFIER', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('POST', '/products/' . $mixId . '/items', ['serialNumber' => 'SN6BF-OLD-' . $run, 'imei' => $fbSecondary]);
check('Application fallback without 010: the older unit screen also refuses another unit\'s second IMEI (409)', $s === 409, $s . ' ' . code($b));

// Writes made while the triggers are missing leave the registry out of date.
$fbNew = $p6Imei();
$pdo->prepare('UPDATE product_items SET secondary_imei = :x WHERE id = :id')->execute(['x' => $fbNew, 'id' => $fbId]);
$pdo->prepare($insert)->execute(['p' => $mixId, 's' => 'SN6BF-REUSE-' . $run, 'i' => $fbSecondary, 'x' => null]);
$reuseId = (int) $pdo->lastInsertId();
$pdo->prepare("DELETE FROM product_item_imeis WHERE product_item_id = :id AND slot = 'primary'")->execute(['id' => $dualId]);
$found = $registryMismatches();
$expected = ['missing ' . $fbId . ' secondary ' . $fbNew, 'missing ' . $reuseId . ' primary ' . $fbSecondary, 'missing ' . $dualId . ' primary ' . $dualPrimary, 'extra ' . $fbId . ' secondary ' . $fbSecondary];
sort($found);
sort($expected);
check('The two-way comparison finds every out-of-date registry row (3 unregistered IMEIs, 1 stale row)', $found === $expected, json_encode($found));

// Preflight conflict: an IMEI in both slots stops section B before any change.
$pdo->prepare($insert)->execute(['p' => $mixId, 's' => 'SN6BF-CONFLICT-' . $run, 'i' => $p6Imei(), 'x' => $fbPrimary]);
$conflictId = (int) $pdo->lastInsertId();
$before = $registrySnapshot();
$error = $apply010();
check('With an IMEI used in both slots, rerunning 010 stops at its conflict guard (error 1242)', $error !== null && str_contains($error, '1242'), (string) $error);
check('...before any change: no trigger created and the registry untouched', $registryTriggers() === 0 && $registrySnapshot() === $before && $migration010Applied() === false);
$pdo->prepare('DELETE FROM product_items WHERE id = :id')->execute(['id' => $conflictId]);

// After the conflict is resolved, a rerun repairs the registry.
$error = $apply010();
check('After the conflict is resolved, rerunning 010 succeeds', $error === null, (string) $error);
check('...recreates the three triggers and reports 010 as applied', $registryTriggers() === 3 && $migration010Applied() === true);
check('...removes the stale row and registers the missing IMEIs (exact match in both directions)', $registryMatches(), implode('; ', array_slice($registryMismatches(), 0, 5)));
check('...and the database refuses cross-slot duplicates again (1062)',
    $sqlError($pdo, $insert, ['p' => $mixId, 's' => 'SN6BF-AGAIN-' . $run, 'i' => $p6Imei(), 'x' => $fbSecondary]) === 1062);

// An interrupted run (one trigger missing) and a repeated run.
$pdo->exec('DROP TRIGGER IF EXISTS trg_product_items_imeis_update_claim');
check('With one trigger missing (interrupted run), 010 is reported as not applied', $registryTriggers() === 2 && $migration010Applied() === false);
$error = $apply010();
$rowsAfterRepair = $registrySnapshot();
check('Rerunning 010 completes the interrupted run', $error === null && $registryTriggers() === 3 && $registryMatches() && $migration010Applied() === true, (string) $error);
$error = $apply010();
check('Running 010 once more changes nothing', $error === null && $registryTriggers() === 3 && $registrySnapshot() === $rowsAfterRepair, (string) $error);

// ===========================================================================
section('Phase 6B corrections - linking older untracked units to a variant');
$warrantiesBefore = (int) $pdo->query('SELECT COUNT(*) FROM warranties')->fetchColumn();
$legacyUnit = function (string $serial) use ($pStaff, $mixId): int {
    [, $b] = $pStaff->request('POST', '/products/' . $mixId . '/items', ['serialNumber' => $serial]);
    return (int) (d($b)['id'] ?? 0);
};
$plainId = $legacyUnit('SN6BL-PLAIN-' . $run);
$soldId = $legacyUnit('SN6BL-SOLD-' . $run);
[$s, $b] = $pStaff->request('POST', '/warranties', ['customerId' => $customerId, 'productItemId' => $soldId, 'purchaseDate' => $today, 'coverageStart' => $today, 'coverageDurationDays' => 365]);
$soldWarranty = (int) (d($b)['id'] ?? 0);
check('Setup: two older (untracked) units, one with a registered warranty', $plainId > 0 && $soldId > 0 && $soldWarranty > 0 && $unitInDb($plainId) === ['variant_id' => null, 'stock_status' => null], $s . ' ' . code($b));
$replaced = $pdo->query("SELECT r.id, r.replacement_product_item_id, pi.product_id FROM replacements r JOIN product_items pi ON pi.id = r.replacement_product_item_id
    WHERE r.status = 'finalized' AND pi.stock_status IS NULL ORDER BY r.id LIMIT 1")->fetch();
check('Setup: an earlier finalized replacement issued an older (untracked) unit', $replaced !== false, 'none found');
$replacedId = (int) ($replaced['replacement_product_item_id'] ?? 0);
$replacedVariant = 0;
if ($replaced !== false) {
    // Synthetic variant for that older product (disposable database), so the unit can be linked.
    $pdo->prepare("INSERT INTO product_variants (product_id, sku, item_condition, list_price, low_stock_threshold, is_active) VALUES (:p, :sku, 'new', '99.00', 2, 1)")
        ->execute(['p' => (int) $replaced['product_id'], 'sku' => 'LEG-6BC-' . $run]);
    $replacedVariant = (int) $pdo->lastInsertId();
}

foreach (['staff' => $pStaff, 'customer' => $pCustomer] as $role => $client) {
    check("The older-unit list is refused to {$role} (403)", $client->request('GET', '/inventory/legacy-units')[0] === 403);
}
[$s, $b] = $pAdmin->request('GET', '/inventory/legacy-units?q=' . urlencode('SN6BL-PLAIN-' . $run));
check('Administrators can read the older-unit list (search by serial number)', $s === 200 && array_column(d($b), 'id') === [$plainId], $s . ' ' . json_encode(array_column(d($b), 'id')));
[$s, $b] = $pManager->request('GET', '/inventory/legacy-units?q=' . urlencode('SN6BL-SOLD-' . $run));
check('The older-unit search returns only the matching unit', $s === 200 && count(d($b)) === 1, (string) count(d($b) ?? []));
$soldRow = d($b)[0] ?? [];
check('A unit with a warranty is proposed as "sold" only (history counts, no customer details)',
    $s === 200 && ($soldRow['linkStatus'] ?? '') === 'sold' && ($soldRow['linkBasis'] ?? '') === 'warranty_history' && ($soldRow['allowedStatuses'] ?? []) === ['sold']
    && ($soldRow['warrantyCount'] ?? 0) === 1 && ($soldRow['activeWarrantyCount'] ?? 0) === 1 && !str_contains(json_encode($soldRow), '@') && !array_key_exists('customerId', $soldRow), json_encode($soldRow));
[$s, $b] = $pManager->request('GET', '/inventory/legacy-units/' . $plainId);
check('A unit without history: the manager chooses among the everyday statuses; the product\'s active variants are offered',
    $s === 200 && array_key_exists('linkStatus', d($b)) && d($b)['linkStatus'] === null && (d($b)['allowedStatuses'] ?? []) === ['in_stock', 'unavailable', 'damaged', 'under_repair']
    && in_array($mixV1, array_column(d($b)['variants'] ?? [], 'id'), true), json_encode(d($b)));

$linkBody = ['variantId' => $mixV1, 'status' => 'in_stock', 'reason' => 'Checked in the store: sealed box (test).', 'confirm' => true];
check('Administrators cannot link units (403)', $pAdmin->request('POST', '/inventory/legacy-units/' . $plainId . '/link', $linkBody)[0] === 403);
check('Staff cannot link units (403)', $pStaff->request('POST', '/inventory/legacy-units/' . $plainId . '/link', $linkBody)[0] === 403);
check('Linking needs the CSRF token (403)', $pManager->request('POST', '/inventory/legacy-units/' . $plainId . '/link', $linkBody, false)[0] === 403);
[$s, $b] = $pManager->request('POST', '/inventory/legacy-units/' . $plainId . '/link', array_merge($linkBody, ['confirm' => false]));
check('Without explicit confirmation nothing is linked (422 CONFIRMATION_REQUIRED)', $s === 422 && $detail($b, 'confirm') === 'CONFIRMATION_REQUIRED' && $unitInDb($plainId)['stock_status'] === null, $s . ' ' . json_encode($b));
[$s, $b] = $pManager->request('POST', '/inventory/legacy-units/' . $plainId . '/link', array_diff_key($linkBody, ['status' => 1]));
check('A unit without history needs a chosen status (422)', $s === 422 && $detail($b, 'status') === 'REQUIRED', $s . ' ' . json_encode($b));
[$s, $b] = $pManager->request('POST', '/inventory/legacy-units/' . $plainId . '/link', array_merge($linkBody, ['status' => 'sold']));
check('Workflow statuses cannot be chosen by hand (422)', $s === 422 && $detail($b, 'status') === 'INVALID_VALUE', $s . ' ' . json_encode($b));
[$s, $b] = $pManager->request('POST', '/inventory/legacy-units/' . $plainId . '/link', array_merge($linkBody, ['variantId' => $variantAId]));
check('A variant of another product is refused (422 VARIANT_MISMATCH)', $s === 422 && $detail($b, 'variantId') === 'VARIANT_MISMATCH', $s . ' ' . json_encode($b));
[, $b] = $pManager->request('GET', '/catalog-admin/products/' . $mixId);
$availableBefore = (int) (d($b)['stock']['available'] ?? -1);
[$s, $b] = $pManager->request('POST', '/inventory/legacy-units/' . $plainId . '/link', $linkBody);
check('Manager links the unit without history as in stock', $s === 200 && (d($b)['stockStatus'] ?? '') === 'in_stock' && (d($b)['variantId'] ?? 0) === $mixV1, $s . ' ' . json_encode($b));
$event = d($b)['history'][0] ?? [];
check('The link is in the unit history (reason, basis) and in the audit log',
    ($event['type'] ?? '') === 'legacy_linked' && ($event['toStatus'] ?? '') === 'in_stock' && ($event['basis'] ?? '') === 'no_history' && ($event['reason'] ?? '') === $linkBody['reason']
    && $auditCount('inventory.legacy_unit_linked', $plainId) === 1, json_encode($event));
[, $b] = $pManager->request('GET', '/catalog-admin/products/' . $mixId);
check('The linked unit now counts as available stock', (int) (d($b)['stock']['available'] ?? -1) === $availableBefore + 1);
check('A linked unit cannot be linked again (409 UNIT_ALREADY_TRACKED) and leaves the older-unit list',
    code($pManager->request('POST', '/inventory/legacy-units/' . $plainId . '/link', $linkBody)[1]) === 'UNIT_ALREADY_TRACKED'
    && $pManager->request('GET', '/inventory/legacy-units/' . $plainId)[0] === 404);

[$s, $b] = $pManager->request('POST', '/inventory/legacy-units/' . $soldId . '/link', $linkBody);
check('A unit with warranty history is never linked as available stock (409 LEGACY_STATUS_FIXED)', $s === 409 && code($b) === 'LEGACY_STATUS_FIXED' && $unitInDb($soldId)['stock_status'] === null, $s . ' ' . code($b));
[$s, $b] = $pManager->request('POST', '/inventory/legacy-units/' . $soldId . '/link', array_diff_key($linkBody, ['status' => 1]));
check('It is linked as sold, from its history', $s === 200 && (d($b)['stockStatus'] ?? '') === 'sold' && (d($b)['history'][0]['basis'] ?? '') === 'warranty_history', $s . ' ' . json_encode($b));
[$s, $b] = $pStaff->request('GET', '/warranties/' . $soldWarranty);
$soldRow = $pdo->query('SELECT customer_id, product_item_id, revoked_at FROM warranties WHERE id = ' . $soldWarranty)->fetch();
check('Its warranty, customer and status are unchanged', $s === 200 && (d($b)['status'] ?? '') === 'active'
    && (int) $soldRow['customer_id'] === (int) $customerId && (int) $soldRow['product_item_id'] === $soldId && $soldRow['revoked_at'] === null, $s . ' ' . json_encode($soldRow));
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $soldId . '/status', ['status' => 'in_stock', 'reason' => 'Trying to resell (test).']);
check('A sold unit cannot be put back in stock by hand afterwards', $s === 409, $s . ' ' . code($b));
[, $b] = $pManager->request('GET', '/catalog-admin/products/' . $mixId);
check('Linking a sold unit does not change available stock', (int) (d($b)['stock']['available'] ?? -1) === $availableBefore + 1);

if ($replaced !== false) {
    [$s, $b] = $pManager->request('POST', '/inventory/legacy-units/' . $replacedId . '/link', ['variantId' => $replacedVariant, 'status' => 'in_stock', 'reason' => 'Test.', 'confirm' => true]);
    check('A unit issued as a warranty replacement cannot be linked as stock (409)', $s === 409 && code($b) === 'LEGACY_STATUS_FIXED', $s . ' ' . code($b));
    [$s, $b] = $pManager->request('POST', '/inventory/legacy-units/' . $replacedId . '/link', ['variantId' => $replacedVariant, 'reason' => 'Older replacement unit, linked for records (test).', 'confirm' => true]);
    check('It is linked as "issued as replacement", from its history', $s === 200 && (d($b)['stockStatus'] ?? '') === 'replaced' && (d($b)['history'][0]['basis'] ?? '') === 'issued_as_replacement', $s . ' ' . json_encode($b));
    $replacementRow = $pdo->query('SELECT status, replacement_product_item_id FROM replacements WHERE id = ' . (int) $replaced['id'])->fetch();
    check('The replacement record is unchanged', $replacementRow['status'] === 'finalized' && (int) $replacementRow['replacement_product_item_id'] === $replacedId);
}
check('No warranty was added or removed by linking (only the one registered for this test)', (int) $pdo->query('SELECT COUNT(*) FROM warranties')->fetchColumn() === $warrantiesBefore + 1);
check('Data integrity after linking: every tracked unit has a variant of its own product', (int) $pdo->query(
    'SELECT COUNT(*) FROM product_items pi LEFT JOIN product_variants v ON v.id = pi.variant_id AND v.product_id = pi.product_id WHERE pi.stock_status IS NOT NULL AND v.id IS NULL'
)->fetchColumn() === 0);

// ===========================================================================
section('Phase 6B corrections - an unknown session id leaves the browser cookie alone');
/** Raw request with a chosen session cookie; returns [status, session Set-Cookie values, body]. */
$rawSession = function (string $method, string $path, ?string $sessionId, ?array $body = null, ?string $csrf = null) use ($base): array {
    $headers = ['Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    if ($csrf !== null) {
        $headers[] = 'X-CSRF-Token: ' . $csrf;
    }
    if ($sessionId !== null) {
        $headers[] = 'Cookie: DAMMAANADSESSID=' . $sessionId;
    }
    $cookies = [];
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$cookies): int {
            if (preg_match('/^Set-Cookie:\s*(DAMMAANADSESSID=.*)$/i', trim($line), $match) === 1) {
                $cookies[] = $match[1];
            }
            return strlen($line);
        },
    ]);
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    return [$status, $cookies, json_decode((string) $raw, true)];
};
$idFrom = static function (array $cookies): ?string {
    $last = end($cookies);
    return is_string($last) && preg_match('/^DAMMAANADSESSID=([^;]+)/', $last, $match) === 1 && $match[1] !== 'deleted' ? $match[1] : null;
};
$expiring = static fn (array $cookies): bool => $cookies !== [] && (bool) preg_match('/=deleted;|expires=Thu, 01[- ]Jan[- ]1970|Max-Age=0/i', (string) end($cookies));
[$s, $cookies] = $rawSession('POST', '/auth/session', null, ['email' => $accounts['customer']['email'], 'password' => $accounts['customer']['password']]);
$customerSession = $idFrom($cookies);
[$s2, $cookies, $body] = $rawSession('POST', '/auth/session', $customerSession, ['email' => $accounts['staff']['email'], 'password' => $accounts['staff']['password']]);
$staffSession = $idFrom($cookies);
$staffCsrf = $body['data']['csrfToken'] ?? null;
check('Setup: customer signs in, then staff in the same browser (sign-in replaces the session id)', $s === 200 && $s2 === 200 && $customerSession !== null && $staffSession !== null && $staffSession !== $customerSession);
[$s, $cookies] = $rawSession('GET', '/me', $customerSession);
check('A late request with the replaced (unknown) session id: 401 and no session cookie at all (the browser keeps the new one)', $s === 401 && $cookies === [], $s . ' ' . json_encode($cookies));
[$s, , $body] = $rawSession('GET', '/me', $staffSession);
check('The newer staff session still works after that late request', $s === 200 && ($body['data']['email'] ?? '') === $accounts['staff']['email'], (string) $s);
[$s, $cookies] = $rawSession('GET', '/me', null);
check('No session cookie at all: 401 without creating a session cookie', $s === 401 && $cookies === [], json_encode($cookies));
[$s, $cookies] = $rawSession('GET', '/me', 'abcdefghijklmnopqrstuvwxyz012345');
check('A made-up session id: 401, no cookie, and the id is never adopted', $s === 401 && $cookies === [], json_encode($cookies));
[$s, $cookies] = $rawSession('POST', '/auth/session', null, ['email' => $accounts['staff']['email'], 'password' => 'wrong-password-6bc']);
$anonymousSession = $idFrom($cookies);
[$s, $cookies] = $rawSession('GET', '/me', $anonymousSession);
check('A known session without a signed-in user is still ended and its cookie cleared', $anonymousSession !== null && $s === 401 && $expiring($cookies), var_export($anonymousSession, true) . ' ' . json_encode($cookies));
[$s, $cookies] = $rawSession('DELETE', '/auth/session', $staffSession, [], $staffCsrf);
check('Signing out still ends the session and clears its cookie', $s === 204 && $expiring($cookies), $s . ' ' . json_encode($cookies));
[$s, $cookies] = $rawSession('GET', '/me', $staffSession);
check('The signed-out session id no longer works', $s === 401 && $cookies === [], $s . ' ' . json_encode($cookies));
