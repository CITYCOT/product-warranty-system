<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * RC4: the safe, reversible photo update for an existing database
 * (cli/catalog_images.php), on the DISPOSABLE test database only.
 *
 * Usage:  C:\xampp\php\php.exe tests\rc4_catalog_images.php
 *
 * Builds an RC3-like database: the store catalogue without the photos added in
 * RC4 (Galaxy S23, MacBook Air M4, the new ThinkPad T14 photo), with the RC3
 * ThinkPad T14 photo (Gen 2 AMD, withdrawn) as primary and a store photo of
 * its own beside it, a store photo as the MacBook Air M4 primary, and the
 * MacBook Pro M1 Pro photo of an earlier RC4 build (withdrawn) as primary with
 * a store photo beside it and its replacement already stored, not as the
 * primary photo (an edge case: "add" skips a stored photo, so the retired
 * primary has no replacement in this run). Then checks: status; a dry run (also with --sku)
 * changes nothing; an existing journal name is refused; "add --apply" adds
 * exactly the missing manifest photos, retires exactly the two withdrawn rows
 * (by their stored names, on their own products), makes the replacement the
 * primary photo where the retired one was, promotes the next photo (the store
 * photo) where this run adds no replacement, leaves every store photo and every other row and
 * table untouched and keeps the retired files; a second "add" changes nothing;
 * "rollback" (dry run, then --apply) removes the added rows and files,
 * restores the retired rows with their ids and primary flags and gives the
 * promoted photo its old place, so the database is exactly as before; a second
 * rollback changes nothing. A second update cycle checks that rollback keeps a
 * primary photo the store chose after the update and skips a retired photo
 * whose files are gone. Journals for another database or another image folder
 * are refused; the protected databases are refused before connecting.
 */

require __DIR__ . '/support.php';

$passed = 0;
$failed = 0;
function imgCheck(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($detail !== '' && !$ok ? '  [' . substr($detail, 0, 900) . ']' : '') . "\n";
}

$pdo = pdoTest($db);
$work = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdrc4img-' . bin2hex(random_bytes(5));
$imageDir = $work . DIRECTORY_SEPARATOR . 'products';
$otherDir = $work . DIRECTORY_SEPARATOR . 'other';
$stateDir = $work . DIRECTORY_SEPARATOR . 'state';
foreach ([$imageDir, $otherDir, $stateDir] as $dir) {
    mkdir($dir, 0700, true);
}
$env = ['PRODUCT_IMAGE_DIR' => $imageDir, 'CLI_STATE_DIR' => $stateDir];
$tool = static function (array $arguments, array $extra = []) use ($php, $root, $db, $env): array {
    [$code, $out, $err] = runCliTool($php, $root, $db, array_merge(['cli/catalog_images.php'], $arguments), $extra + $env);
    return [$code, json_decode($out, true) ?: [], trim($err), $out];
};
$manifest = json_decode((string) file_get_contents($root . '/database/catalog/images/manifest.json'), true);
$withdrawn = array_column($manifest['withdrawn'] ?? [], null, 'sku');
$newSkus = ['PH-SAM-S23', 'LT-APL-MBA-M4', 'LT-LEN-T14'];   // manifest photos this database does not have yet
$involved = ['PH-SAM-S23', 'LT-APL-MBA-M4', 'LT-LEN-T14', 'LT-APL-MBP-M1PRO'];
$storePhoto = static function (int $product, string $hex, int $sort, int $primary, string $alt) use ($pdo): int {
    $pdo->prepare("INSERT INTO product_images (product_id, file_name, thumb_file_name, mime_type, width, height, byte_size, alt_en, sort_order, is_primary)
        VALUES (:p, :f, :t, 'image/webp', 1200, 1200, 1000, :a, :s, :pr)")
        ->execute(['p' => $product, 'f' => str_repeat($hex, 16) . '.webp', 't' => str_repeat($hex, 16) . '-thumb.webp', 'a' => $alt, 's' => $sort, 'pr' => $primary]);
    return (int) $pdo->lastInsertId();
};
$newName = static function (string $sku) use ($manifest, $root): string {
    foreach ($manifest['images'] as $entry) {
        if ($entry['sku'] === $sku) {
            return substr((string) hash_file('sha256', $root . '/database/catalog/images/' . $entry['file']), 0, 32) . '.webp';
        }
    }
    return '?';
};

try {
    echo "\n== RC3-like database\n";
    imgCheck('The manifest withdraws the RC3 ThinkPad T14 photo and the earlier MacBook Pro M1 Pro photo and has a new photo for both',
        isset($withdrawn['LT-LEN-T14'], $withdrawn['LT-APL-MBP-M1PRO']) && !in_array($newName('LT-LEN-T14'), [$withdrawn['LT-LEN-T14']['fileName'], '?'], true)
        && !in_array($newName('LT-APL-MBP-M1PRO'), [$withdrawn['LT-APL-MBP-M1PRO']['fileName'], '?'], true)
        && !in_array('LT-APL-MBP-M1PRO', array_column($manifest['missing'], 'sku'), true), json_encode(array_keys($withdrawn)));
    dropSchemaTables($pdo);
    runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
    runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
    [$code, , $err] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'store', '--apply', '--json'], $env);
    imgCheck('Store catalogue loaded', $code === 0, $err);
    $ids = [];
    foreach ($involved as $sku) {
        $ids[$sku] = (int) $pdo->query('SELECT id FROM products WHERE sku = ' . $pdo->quote($sku))->fetchColumn();
    }
    // Remove what RC4 added (rows and files), as on an RC3 installation, except the new M1 Pro photo.
    $m1New = $pdo->quote($newName('LT-APL-MBP-M1PRO'));
    $rows = $pdo->query('SELECT file_name, thumb_file_name FROM product_images WHERE product_id IN (' . implode(',', $ids) . ') AND file_name <> ' . $m1New)->fetchAll();
    foreach ($rows as $row) {
        @unlink($imageDir . DIRECTORY_SEPARATOR . $row['file_name']);
        @unlink($imageDir . DIRECTORY_SEPARATOR . $row['thumb_file_name']);
    }
    $pdo->exec('DELETE FROM product_images WHERE product_id IN (' . implode(',', $ids) . ') AND file_name <> ' . $m1New);
    // Edge case: the M1 Pro replacement is already stored, but not as the primary photo, so "add" skips it.
    $m1NewId = (int) $pdo->query('SELECT id FROM product_images WHERE file_name = ' . $m1New . ' AND product_id = ' . $ids['LT-APL-MBP-M1PRO'])->fetchColumn();
    $pdo->exec('UPDATE product_images SET is_primary = 0, sort_order = 2 WHERE id = ' . $m1NewId);
    // The withdrawn photos as an earlier package stored them (the tool recognises them by name only).
    $insertWithdrawn = $pdo->prepare("INSERT INTO product_images (product_id, file_name, thumb_file_name, mime_type, width, height, byte_size, alt_en, alt_so, sort_order, is_primary, source_note)
        VALUES (:p, :f, :t, 'image/webp', 1200, 800, 2000, :a, 'Sawir', 0, 1, 'earlier package')");
    $oldIds = [];
    foreach (['LT-LEN-T14' => 'Photo of the Lenovo ThinkPad T14 (Gen 2 AMD model)', 'LT-APL-MBP-M1PRO' => 'Photo of the Apple MacBook Pro 14-inch (2021)'] as $sku => $alt) {
        $insertWithdrawn->execute(['p' => $ids[$sku], 'f' => $withdrawn[$sku]['fileName'], 't' => $withdrawn[$sku]['thumbFileName'], 'a' => $alt]);
        $oldIds[$sku] = (int) $pdo->lastInsertId();
        file_put_contents($imageDir . DIRECTORY_SEPARATOR . $withdrawn[$sku]['fileName'], 'old photo ' . $sku);
        file_put_contents($imageDir . DIRECTORY_SEPARATOR . $withdrawn[$sku]['thumbFileName'], 'old thumbnail ' . $sku);
    }
    // Photos the store uploaded itself: never retired or changed by the tool.
    $ownM4 = $storePhoto($ids['LT-APL-MBA-M4'], 'f0', 0, 1, 'Store photo, primary');
    $ownT14 = $storePhoto($ids['LT-LEN-T14'], 'f1', 1, 0, 'Store photo beside the old T14 photo');
    $ownM1 = $storePhoto($ids['LT-APL-MBP-M1PRO'], 'f2', 1, 0, 'Store photo beside the old M1 Pro photo');
    $snapshot = static function () use ($pdo): array {
        $images = $pdo->query('SELECT GROUP_CONCAT(CONCAT_WS(":", id, product_id, file_name, thumb_file_name, is_primary, sort_order, alt_en, IFNULL(alt_so, "-"), IFNULL(source_note, "-"), created_at) ORDER BY id SEPARATOR "|") FROM product_images')->fetchColumn();
        $tables = [];
        foreach ($pdo->query('CHECKSUM TABLE products, product_variants, product_items, brands, catalog_categories, orders, warranties, users')->fetchAll() as $row) {
            $tables[$row['Table']] = $row['Checksum'];
        }
        return ['images' => (string) $images, 'tables' => $tables];
    };
    $files = static fn (): array => array_map('basename', glob($imageDir . DIRECTORY_SEPARATOR . '*') ?: []);
    // One photo row by id (is_primary as an integer), or false when it does not exist.
    $row = static function (int $id) use ($pdo): array|false {
        $found = $pdo->query('SELECT id, product_id, file_name, is_primary FROM product_images WHERE id = ' . $id)->fetch();
        return $found === false ? false : ['is_primary' => (int) $found['is_primary']] + $found;
    };
    $primaryFile = static fn (string $sku): string => (string) $pdo->query('SELECT file_name FROM product_images WHERE is_primary = 1 AND product_id = ' . $ids[$sku])->fetchColumn();
    $before = $snapshot();
    $filesBefore = $files();
    imgCheck('RC3 state: old T14 and M1 Pro photos are primary (the new M1 Pro photo stored beside it), the M4 has only its store photo, the S23 none',
        $primaryFile('LT-LEN-T14') === $withdrawn['LT-LEN-T14']['fileName'] && $primaryFile('LT-APL-MBP-M1PRO') === $withdrawn['LT-APL-MBP-M1PRO']['fileName']
        && $m1NewId > 0 && ($row($m1NewId)['is_primary'] ?? 1) === 0 && $primaryFile('LT-APL-MBA-M4') === str_repeat('f0', 16) . '.webp' && $primaryFile('PH-SAM-S23') === '');

    echo "\n== status and dry run\n";
    [$code, $status] = $tool(['status', '--json']);
    imgCheck('status: three photos to add, the two withdrawn photos to retire', $code === 0 && ($status['toAdd'] ?? -1) === 3
        && ($status['toRetire'] ?? []) === ['LT-LEN-T14', 'LT-APL-MBP-M1PRO'] && in_array('PH-SAM-S23', $status['productsWithoutPhoto'] ?? [], true)
        && in_array('LT-HP-EB840G7', $status['productsWithoutPhoto'] ?? [], true) && ($status['productMissing'] ?? ['?']) === [], json_encode($status));
    [$code, $dry] = $tool(['add', '--json']);
    $expectAdd = array_values(array_intersect(array_column($manifest['images'], 'sku'), $newSkus));
    imgCheck('add without --apply only reports (3 to add, 2 to retire) and changes nothing', $code === 0 && ($dry['applied'] ?? true) === false && ($dry['add'] ?? []) === $expectAdd
        && ($dry['retire'] ?? []) === ['LT-LEN-T14', 'LT-APL-MBP-M1PRO'] && $snapshot() === $before && $files() === $filesBefore, json_encode($dry));
    [$code, $one] = $tool(['add', '--sku=LT-LEN-T14', '--json']);
    imgCheck('--sku limits the plan to that product (its new photo and its withdrawn photo)', $code === 0 && ($one['add'] ?? []) === ['LT-LEN-T14'] && ($one['retire'] ?? []) === ['LT-LEN-T14'] && $snapshot() === $before, json_encode($one));
    $taken = $stateDir . DIRECTORY_SEPARATOR . 'taken.json';
    file_put_contents($taken, '{}');
    [$code, , $err] = $tool(['add', '--apply', '--journal=' . $taken]);
    imgCheck('An existing journal file is refused and nothing changes', $code === 2 && str_contains($err, 'already exists') && $snapshot() === $before && $files() === $filesBefore, $code . ' ' . $err);

    echo "\n== add --apply\n";
    $journal = $stateDir . DIRECTORY_SEPARATOR . 'rc4-images.json';
    [$code, $added, $err] = $tool(['add', '--apply', '--journal=' . $journal, '--json']);
    $log = is_file($journal) ? json_decode((string) file_get_contents($journal), true) : [];
    imgCheck('add --apply adds three photos, retires two and promotes one, and writes the journal', $code === 0 && ($added['added'] ?? 0) === 3 && ($added['retired'] ?? 0) === 2
        && ($added['promoted'] ?? 0) === 1 && count($log['rows'] ?? []) === 3 && count($log['retired'] ?? []) === 2 && ($log['database'] ?? '') === $db['name'], $code . ' ' . $err . ' ' . json_encode($added));
    imgCheck('The two withdrawn rows are gone; the journal keeps every column of them', $row($oldIds['LT-LEN-T14']) === false && $row($oldIds['LT-APL-MBP-M1PRO']) === false
        && ($log['retired'][0]['row']['file_name'] ?? '') === $withdrawn['LT-LEN-T14']['fileName'] && ($log['retired'][0]['row']['alt_so'] ?? '') === 'Sawir'
        && isset($log['retired'][1]['row']['created_at'], $log['retired'][1]['row']['source_note']), json_encode($log['retired'] ?? null));
    imgCheck('ThinkPad T14: the Gen 2 Intel photo replaces the old primary photo; the store photo beside it is unchanged', $primaryFile('LT-LEN-T14') === $newName('LT-LEN-T14')
        && ($row($ownT14)['is_primary'] ?? -1) === 0, $primaryFile('LT-LEN-T14'));
    imgCheck('MacBook Pro M1 Pro: no replacement added in this run, so the next photo (the store photo) becomes primary (recorded as promoted)',
        $primaryFile('LT-APL-MBP-M1PRO') === str_repeat('f2', 16) . '.webp' && ($log['promoted'][0]['imageId'] ?? 0) === $ownM1
        && ($row($m1NewId)['is_primary'] ?? 1) === 0 && !in_array('LT-APL-MBP-M1PRO', array_column($log['rows'] ?? [], 'sku'), true), json_encode($log['promoted'] ?? null));
    imgCheck('MacBook Air M4: the store photo stays primary, the new photo is added beside it; the S23 photo is primary', $primaryFile('LT-APL-MBA-M4') === str_repeat('f0', 16) . '.webp'
        && (int) $pdo->query('SELECT COUNT(*) FROM product_images WHERE product_id = ' . $ids['LT-APL-MBA-M4'])->fetchColumn() === 2 && $primaryFile('PH-SAM-S23') === $newName('PH-SAM-S23'));
    $sameBytes = true;
    foreach ($manifest['images'] as $entry) {
        if (!in_array($entry['sku'], $newSkus, true)) {
            continue;
        }
        $id = substr((string) hash_file('sha256', $root . '/database/catalog/images/' . $entry['file']), 0, 32);
        $sameBytes = $sameBytes && is_file("$imageDir/$id.webp") && hash_file('sha256', "$imageDir/$id.webp") === hash_file('sha256', $root . '/database/catalog/images/' . $entry['file'])
            && is_file("$imageDir/$id-thumb.webp") && hash_file('sha256', "$imageDir/$id-thumb.webp") === hash_file('sha256', $root . '/database/catalog/images/' . $entry['thumb']);
    }
    imgCheck('The new files are copied under their content-derived names (same bytes); the retired files stay in the folder', $sameBytes && count($files()) === count($filesBefore) + 6
        && array_diff($filesBefore, $files()) === [], count($files()) . ' vs ' . count($filesBefore));
    $now = $snapshot();
    $otherImages = static fn (string $images): string => implode('|', array_filter(explode('|', $images), static fn (string $r): bool => !in_array((int) explode(':', $r)[1], array_values($ids), true)));
    $storeRows = static fn (): string => (string) $pdo->query('SELECT GROUP_CONCAT(CONCAT_WS(":", id, product_id, file_name, sort_order, alt_en) ORDER BY id) FROM product_images WHERE id IN (' . $ownM4 . ',' . $ownT14 . ',' . $ownM1 . ')')->fetchColumn();
    imgCheck('Nothing else changed: other photos, products, variants, units, brands, categories, orders, warranties, users', $now['tables'] === $before['tables'] && $otherImages($now['images']) === $otherImages($before['images']), json_encode([$now['tables'], $before['tables']]));
    [$code, $again] = $tool(['add', '--apply', '--json']);
    imgCheck('A second add changes nothing (all stored, nothing to retire, no journal written)', $code === 0 && ($again['add'] ?? ['?']) === [] && ($again['retire'] ?? ['?']) === []
        && $snapshot() === $now && count(glob($stateDir . '/dammaanad-catalog-images-*.json') ?: []) === 0, json_encode($again));
    [$code, $status] = $tool(['status', '--json']);
    imgCheck('status now reports nothing to add or retire; the M1 Pro is not "without a photo" (it has the store photo)', $code === 0 && ($status['toAdd'] ?? -1) === 0
        && ($status['toRetire'] ?? ['?']) === [] && !in_array('PH-SAM-S23', $status['productsWithoutPhoto'] ?? [], true), json_encode($status));

    echo "\n== rollback\n";
    // After the update the store adds a second photo to the Galaxy S23: it must become primary on rollback.
    $laterId = $storePhoto($ids['PH-SAM-S23'], 'e1', 5, 0, 'Later store photo');
    $foreign = $stateDir . DIRECTORY_SEPARATOR . 'foreign.json';
    file_put_contents($foreign, json_encode(['database' => 'otherdb'] + $log));
    [$code, , $err] = $tool(['rollback', '--journal=' . $foreign, '--apply']);
    imgCheck('A journal of another database is refused', $code === 2 && str_contains($err, 'otherdb'), $code . ' ' . $err);
    [$code, , $err] = $tool(['rollback', '--journal=' . $journal, '--apply'], ['PRODUCT_IMAGE_DIR' => $otherDir]);
    imgCheck('A rollback with another image folder is refused (files are only handled where they were copied)', $code === 2 && str_contains($err, 'image folder'), $code . ' ' . $err);
    $preRollback = $snapshot();
    [$code, $dry] = $tool(['rollback', '--journal=' . $journal, '--json']);
    imgCheck('rollback without --apply only reports (3 to remove, 2 to restore)', $code === 0 && ($dry['applied'] ?? true) === false && count($dry['remove'] ?? []) === 3
        && ($dry['restore'] ?? []) === ['LT-LEN-T14', 'LT-APL-MBP-M1PRO'] && $snapshot() === $preRollback, json_encode($dry));
    [$code, $done, $err] = $tool(['rollback', '--journal=' . $journal, '--apply', '--json']);
    imgCheck('rollback --apply removes the three rows and the six copied files and restores the two retired rows', $code === 0 && ($done['removed'] ?? 0) === 3 && ($done['restored'] ?? 0) === 2
        && ($done['filesDeleted'] ?? 0) === 6 && ($done['restoredNotPrimary'] ?? ['?']) === [] && $files() === $filesBefore, $code . ' ' . $err . ' ' . json_encode($done));
    $s23 = $pdo->query('SELECT id, is_primary FROM product_images WHERE product_id = ' . $ids['PH-SAM-S23'])->fetchAll();
    imgCheck('The later store photo becomes the Galaxy S23 primary', count($s23) === 1 && (int) $s23[0]['id'] === $laterId && (int) $s23[0]['is_primary'] === 1, json_encode($s23));
    imgCheck('The old T14 and M1 Pro rows are back with their ids and primary flags; the promoted store photo is not primary again', ($row($oldIds['LT-LEN-T14'])['is_primary'] ?? 0) === 1
        && ($row($oldIds['LT-APL-MBP-M1PRO'])['is_primary'] ?? 0) === 1 && ($row($ownM1)['is_primary'] ?? 1) === 0, json_encode([$row($oldIds['LT-LEN-T14']), $row($ownM1)]));
    $pdo->exec('DELETE FROM product_images WHERE id = ' . $laterId);
    imgCheck('Back to the state before the update: every row (values and creation dates) and table as before', $snapshot() === $before, json_encode([$snapshot()['tables'], $before['tables']]));
    [$code, $twice] = $tool(['rollback', '--journal=' . $journal, '--apply', '--json']);
    imgCheck('A second rollback changes nothing (already removed, already restored)', $code === 0 && ($twice['remove'] ?? ['?']) === [] && ($twice['restore'] ?? ['?']) === []
        && count($twice['skipped'] ?? []) === 5 && $snapshot() === $before, json_encode($twice));

    echo "\n== a second cycle: the store's later choices are kept\n";
    $journal2 = $stateDir . DIRECTORY_SEPARATOR . 'rc4-images-2.json';
    [$code, $added2] = $tool(['add', '--apply', '--journal=' . $journal2, '--json']);
    // The store then makes its own T14 photo primary and deletes the retired M1 Pro files by hand.
    $pdo->exec('UPDATE product_images SET is_primary = 0 WHERE product_id = ' . $ids['LT-LEN-T14']);
    $pdo->exec('UPDATE product_images SET is_primary = 1 WHERE id = ' . $ownT14);
    @unlink($imageDir . DIRECTORY_SEPARATOR . $withdrawn['LT-APL-MBP-M1PRO']['fileName']);
    @unlink($imageDir . DIRECTORY_SEPARATOR . $withdrawn['LT-APL-MBP-M1PRO']['thumbFileName']);
    [$code, $done2, $err] = $tool(['rollback', '--journal=' . $journal2, '--apply', '--json']);
    imgCheck('Rollback restores the old T14 row but keeps the store photo the store made primary since (reported)', $code === 0 && ($added2['added'] ?? 0) === 3
        && ($done2['restoredNotPrimary'] ?? []) === ['LT-LEN-T14'] && ($row($oldIds['LT-LEN-T14'])['is_primary'] ?? 1) === 0 && ($row($ownT14)['is_primary'] ?? 0) === 1, $err . ' ' . json_encode($done2));
    $m1Skip = array_values(array_filter($done2['skipped'] ?? [], static fn (array $s): bool => $s['sku'] === 'LT-APL-MBP-M1PRO'));
    imgCheck('A retired photo whose files are gone is not restored (reported); the store photo stays the M1 Pro primary', $row($oldIds['LT-APL-MBP-M1PRO']) === false
        && str_contains($m1Skip[0]['reason'] ?? '', 'no longer in the image folder') && ($row($ownM1)['is_primary'] ?? 0) === 1 && $storeRows() !== '', json_encode($done2['skipped'] ?? null));

    echo "\n== protected databases\n";
    $closed = $db;
    $closed['host'] = '127.0.0.1';
    $closed['port'] = '9';
    $refusals = [];
    foreach (['dammaanad_db', 'dammaanad_test'] as $name) {
        $closed['name'] = $name;
        foreach ([['status'], ['add', '--apply'], ['rollback', '--journal=' . $journal, '--apply'], ['add', '--apply', '--confirm-database=' . $name]] as $arguments) {
            [$code, , $err] = runCliTool($php, $root, $closed, array_merge(['cli/catalog_images.php'], $arguments), $env);
            if ($code !== 2 || !str_contains($err, 'Refusing to use the protected database')) {
                $refusals[] = $name . ' ' . implode(' ', $arguments) . ": $code $err";
            }
        }
    }
    imgCheck('dammaanad_db and dammaanad_test are refused before connecting, also with --confirm-database in a test run', $refusals === [], implode(' | ', $refusals));
} catch (Throwable $error) {
    imgCheck('Run stopped: ' . $error->getMessage(), false, $error->getFile() . ':' . $error->getLine());
} finally {
    dropSchemaTables($pdo);
    imgCheck('Cleanup: the test database is empty again', (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() === 0);
    // Only the folder this run created (dmdrc4img-<10 hex>).
    if (preg_match('/dmdrc4img-[a-f0-9]{10}$/', $work) === 1 && is_dir($work)) {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($work);
    }
    cleanupTestResources();
}
echo "\nResult: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
