<?php
declare(strict_types=1);

/*
 * Licensed product photos for an existing database (RC4).
 *
 *   php cli/catalog_images.php status   [--json]
 *   php cli/catalog_images.php add      [--apply] [--sku=SKU,...] [--journal=FILE] [--confirm-database=NAME] [--json]
 *   php cli/catalog_images.php rollback --journal=FILE [--apply] [--confirm-database=NAME] [--json]
 *
 *   status    For every photo in database/catalog/images/manifest.json: whether
 *             its product exists and whether the photo is already stored; every
 *             withdrawn photo (manifest "withdrawn") that is still stored; and
 *             every catalogue product that still has no photo.
 *   add       Adds the manifest photos that are not stored yet, for products
 *             that exist, and retires the withdrawn photos: photos the project
 *             itself shipped earlier for a product and later found to be wrong
 *             (for example the RC3 ThinkPad T14 photo, which shows the Gen 2 AMD
 *             model). A withdrawn photo is recognised only by the exact stored
 *             file names it was shipped under (derived from its content) on the
 *             product of its own SKU, so a photo the store uploaded itself is
 *             never retired, replaced or changed. Nothing else changes: no
 *             product, variant, unit, price or order is touched. A new photo
 *             becomes the primary photo only when the product has none left
 *             after the retirement; a store photo that is primary stays primary.
 *             When a retired primary photo has no replacement, the next photo
 *             of the product becomes primary, as in the catalogue screen.
 *             Retired photo files stay in the image folder, so that rollback
 *             can restore them. Without --apply it only reports what it would
 *             do. With --apply it writes a journal (JSON) of exactly what it
 *             added (rows and copied files), retired (every column of the row)
 *             and promoted, before the change is committed.
 *   rollback  Undoes exactly what one journal recorded: removes the added rows
 *             after checking that each still is the one that was added (same id,
 *             product and file); deletes files only when the journal says this
 *             run copied them and no other row uses them; restores every retired
 *             row with its id and values when its files are still in the image
 *             folder and its id and names are free; and gives the primary flag
 *             back to a restored photo unless the store has chosen another
 *             primary photo since. Without --apply it only reports what it
 *             would do.
 *
 * Unlike "catalog_seed.php store --apply", this tool never creates brands,
 * products, variants, stock units or delivery zones, so it is safe on a live
 * database. Files go to PRODUCT_IMAGE_DIR under content-derived names (the
 * same names the seed uses), so running "add" twice changes nothing.
 *
 * Safety: the protected databases dammaanad_db and dammaanad_test are refused
 * unless --confirm-database repeats the exact name (checked before connecting);
 * a test run (APP_ENV=test) never uses them. Back up the database and the
 * upload folder first (see deploy/UPDATE-RC3-TO-RC4.md).
 */

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../api/helpers/catalog.php';
require_once __DIR__ . '/../api/helpers/images.php';

$options = cliOptions($argv);
$command = $options['_'][0] ?? '';
if (!in_array($command, ['status', 'add', 'rollback'], true)) {
    cliFail('Usage: php cli/catalog_images.php status|add|rollback [--apply] [--sku=SKU,...] [--journal=FILE] [--confirm-database=NAME] [--json]', 2);
}
cliGuardProtectedDatabase($options);
$json = isset($options['json']);
$apply = isset($options['apply']);
$pdo = cliDatabase();
if (!catalogEnabled($pdo)) {
    cliFail('The catalog migrations are not applied to ' . DB_NAME . '.');
}
$lock = cliSingleInstance('catalog-images');

$base = dirname(__DIR__) . '/database/catalog/images';
$manifest = json_decode((string) file_get_contents($base . '/manifest.json'), true, 64, JSON_THROW_ON_ERROR);
$imageDirectory = rtrim((string) PRODUCT_IMAGE_DIR, '/\\');

/** Content-derived stored names, the same as cli/catalog_seed.php uses. */
$storedNames = static function (array $entry) use ($base): ?array {
    $source = $base . '/' . basename((string) $entry['file']);
    $thumb = $base . '/' . basename((string) $entry['thumb']);
    if (!is_file($source) || !is_file($thumb)) {
        return null;
    }
    $id = substr(hash_file('sha256', $source), 0, 32);
    return ['source' => $source, 'thumb' => $thumb, 'file' => $id . '.webp', 'thumbFile' => $id . '-thumb.webp'];
};
/** Withdrawn photos: SKU and the exact stored names they were shipped under. */
$withdrawn = [];
foreach ($manifest['withdrawn'] ?? [] as $entry) {
    $file = basename((string) ($entry['fileName'] ?? ''));
    $thumb = basename((string) ($entry['thumbFileName'] ?? ''));
    if (preg_match('/^[a-f0-9]{32}\.webp$/', $file) !== 1 || $thumb !== substr($file, 0, 32) . '-thumb.webp') {
        cliFail('The manifest lists a withdrawn photo without a valid stored name (' . ($entry['sku'] ?? '?') . ').');
    }
    $withdrawn[] = ['sku' => (string) $entry['sku'], 'fileName' => $file, 'thumbFileName' => $thumb];
}
/** Every column of a product_images row except the generated one. */
$rowColumns = ['id', 'product_id', 'file_name', 'thumb_file_name', 'mime_type', 'width', 'height', 'byte_size', 'alt_en', 'alt_so',
    'sort_order', 'is_primary', 'source_note', 'uploaded_by', 'created_at', 'updated_at'];
$productBySku = $pdo->prepare('SELECT id FROM products WHERE sku = :sku');
$stored = $pdo->prepare('SELECT id, product_id FROM product_images WHERE file_name = :file');
$withdrawnRow = $pdo->prepare('SELECT ' . implode(', ', $rowColumns) . ' FROM product_images WHERE product_id = :product AND file_name = :file AND thumb_file_name = :thumb');
$productImages = $pdo->prepare('SELECT id, is_primary, sort_order FROM product_images WHERE product_id = :id ORDER BY sort_order, id');
$productId = static function (string $sku) use ($productBySku): ?int {
    $productBySku->execute(['sku' => $sku]);
    $id = $productBySku->fetchColumn();
    return $id === false ? null : (int) $id;
};
/** The withdrawn photos still stored on the product of their own SKU. */
$findWithdrawn = static function (array $only) use ($withdrawn, $productId, $withdrawnRow): array {
    $found = [];
    foreach ($withdrawn as $entry) {
        if ($only !== [] && !in_array($entry['sku'], $only, true)) {
            continue;
        }
        $product = $productId($entry['sku']);
        if ($product === null) {
            continue;
        }
        $withdrawnRow->execute(['product' => $product, 'file' => $entry['fileName'], 'thumb' => $entry['thumbFileName']]);
        foreach ($withdrawnRow->fetchAll() as $row) {
            $found[] = ['sku' => $entry['sku'], 'productId' => $product, 'row' => $row];
        }
    }
    return $found;
};

if ($command === 'status') {
    $rows = [];
    foreach ($manifest['images'] ?? [] as $entry) {
        $names = $storedNames($entry);
        $product = $productId((string) $entry['sku']);
        $row = ['sku' => $entry['sku'], 'productExists' => $product !== null, 'filesPresent' => $names !== null, 'stored' => false];
        if ($names !== null) {
            $stored->execute(['file' => $names['file']]);
            $row['stored'] = $stored->fetch() !== false;
        }
        $rows[] = $row;
    }
    $retire = $findWithdrawn([]);
    $withoutPhoto = $pdo->query(
        "SELECT p.sku FROM products p WHERE p.sku IS NOT NULL AND NOT EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id) ORDER BY p.sku"
    )->fetchAll(PDO::FETCH_COLUMN);
    $summary = [
        'database' => DB_NAME,
        'manifestPhotos' => count($rows),
        'stored' => count(array_filter($rows, static fn (array $r): bool => $r['stored'])),
        'toAdd' => count(array_filter($rows, static fn (array $r): bool => !$r['stored'] && $r['productExists'] && $r['filesPresent'])),
        'toRetire' => array_values(array_map(static fn (array $w): string => $w['sku'], $retire)),
        'productMissing' => array_values(array_map(static fn (array $r): string => $r['sku'], array_filter($rows, static fn (array $r): bool => !$r['productExists']))),
        'productsWithoutPhoto' => $withoutPhoto,
    ];
    cliOutput($json ? $summary + ['photos' => $rows] : $summary, $json);
    exit(0);
}

if ($command === 'add') {
    $only = isset($options['sku']) && is_string($options['sku'])
        ? array_values(array_filter(array_map('trim', explode(',', $options['sku'])))) : [];
    $plan = [];
    $skipped = [];
    foreach ($manifest['images'] ?? [] as $entry) {
        if ($only !== [] && !in_array($entry['sku'], $only, true)) {
            continue;
        }
        $names = $storedNames($entry);
        if ($names === null) {
            $skipped[] = ['sku' => $entry['sku'], 'reason' => 'manifest files missing'];
            continue;
        }
        $stored->execute(['file' => $names['file']]);
        if ($stored->fetch() !== false) {
            $skipped[] = ['sku' => $entry['sku'], 'reason' => 'already stored'];
            continue;
        }
        $product = $productId((string) $entry['sku']);
        if ($product === null) {
            $skipped[] = ['sku' => $entry['sku'], 'reason' => 'no product with this SKU'];
            continue;
        }
        $plan[] = ['entry' => $entry, 'names' => $names, 'productId' => $product];
    }
    $retire = $findWithdrawn($only);
    $report = ['database' => DB_NAME, 'applied' => $apply,
        'add' => array_map(static fn (array $p): string => $p['entry']['sku'], $plan),
        'retire' => array_map(static fn (array $w): string => $w['sku'], $retire), 'skipped' => $skipped];
    if (!$apply || ($plan === [] && $retire === [])) {
        cliOutput($report, $json);
        exit(0);
    }
    $journalFile = isset($options['journal']) && is_string($options['journal']) && $options['journal'] !== ''
        ? $options['journal']
        : cliStateDirectory() . DIRECTORY_SEPARATOR . 'dammaanad-catalog-images-' . gmdate('Ymd-His') . '.json';
    if (is_file($journalFile)) {
        cliFail('The journal file already exists; choose a new --journal name.', 2);
    }
    if (!is_dir($imageDirectory) && !@mkdir($imageDirectory, 0755, true) && !is_dir($imageDirectory)) {
        cliFail('PRODUCT_IMAGE_DIR does not exist and cannot be created.', 2);
    }
    if (!is_writable($imageDirectory)) {
        cliFail('PRODUCT_IMAGE_DIR is not writable.', 2);
    }
    $journal = ['tool' => 'cli/catalog_images.php', 'version' => 2, 'database' => DB_NAME, 'createdAt' => gmdate('c'), 'imageDirectory' => $imageDirectory,
        'rows' => [], 'retired' => [], 'promoted' => []];
    $copied = [];
    $journalWritten = false;
    $pdo->beginTransaction();
    try {
        // 1. Retire the withdrawn photos: only rows with their exact shipped names on their own product.
        $delete = $pdo->prepare('DELETE FROM product_images WHERE id = :id AND product_id = :product AND file_name = :file');
        $retiredPrimary = [];
        foreach ($retire as $item) {
            $delete->execute(['id' => (int) $item['row']['id'], 'product' => $item['productId'], 'file' => $item['row']['file_name']]);
            if ($delete->rowCount() !== 1) {
                throw new RuntimeException('A withdrawn photo row changed during the update (' . $item['sku'] . ').');
            }
            if ((int) $item['row']['is_primary'] === 1) {
                $retiredPrimary[$item['productId']] = true;
            }
            $journal['retired'][] = ['imageId' => (int) $item['row']['id'], 'productId' => $item['productId'], 'sku' => $item['sku'], 'row' => $item['row']];
        }
        // 2. Add the missing manifest photos (primary only where the product has no primary photo left).
        $insert = $pdo->prepare(
            'INSERT INTO product_images (product_id, file_name, thumb_file_name, mime_type, width, height, byte_size, alt_en, alt_so, sort_order, is_primary, source_note)
             VALUES (:product, :file, :thumb, \'image/webp\', :width, :height, :bytes, :alt_en, :alt_so, :sort, :primary, :credit)'
        );
        $countPrimary = $pdo->prepare('SELECT COALESCE(SUM(is_primary), 0) FROM product_images WHERE product_id = :id');
        $nextOrder = $pdo->prepare('SELECT COALESCE(MAX(sort_order) + 1, 0) FROM product_images WHERE product_id = :id');
        foreach ($plan as $item) {
            ['entry' => $entry, 'names' => $names, 'productId' => $product] = $item;
            $filesCopied = [];
            foreach ([[$names['source'], $names['file']], [$names['thumb'], $names['thumbFile']]] as [$from, $to]) {
                $target = $imageDirectory . DIRECTORY_SEPARATOR . $to;
                if (!is_file($target)) {
                    if (!copy($from, $target)) {
                        throw new RuntimeException('Could not copy ' . basename($from) . ' into PRODUCT_IMAGE_DIR.');
                    }
                    $filesCopied[] = $to;
                    $copied[] = $target;
                }
            }
            $countPrimary->execute(['id' => $product]);
            $primary = (int) $countPrimary->fetchColumn() === 0;
            $nextOrder->execute(['id' => $product]);
            $sort = (int) $nextOrder->fetchColumn();
            $size = getimagesize($names['source']);
            $insert->execute([
                'product' => $product, 'file' => $names['file'], 'thumb' => $names['thumbFile'],
                'width' => (int) ($size[0] ?? 0), 'height' => (int) ($size[1] ?? 0), 'bytes' => (int) filesize($names['source']),
                'alt_en' => mb_substr((string) $entry['altEn'], 0, 200), 'alt_so' => mb_substr((string) $entry['altSo'], 0, 200),
                'sort' => $sort, 'primary' => $primary ? 1 : 0,
                'credit' => mb_substr((string) $entry['credit'], 0, 255),
            ]);
            $journal['rows'][] = [
                'imageId' => (int) $pdo->lastInsertId(), 'productId' => $product, 'sku' => $entry['sku'],
                'fileName' => $names['file'], 'thumbFileName' => $names['thumbFile'], 'isPrimary' => $primary, 'filesCopied' => $filesCopied,
            ];
        }
        // 3. A retired primary photo without a replacement: the next photo of the product becomes primary.
        $promote = $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE id = :id');
        foreach (array_keys($retiredPrimary) as $product) {
            $countPrimary->execute(['id' => $product]);
            if ((int) $countPrimary->fetchColumn() > 0) {
                continue;
            }
            $productImages->execute(['id' => $product]);
            $next = $productImages->fetch();
            $productImages->closeCursor();
            if ($next !== false) {
                $promote->execute(['id' => (int) $next['id']]);
                $journal['promoted'][] = ['imageId' => (int) $next['id'], 'productId' => $product];
            }
        }
        // The journal is written before the commit: if writing it fails, nothing is kept.
        if (@file_put_contents($journalFile, json_encode($journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Could not write the journal file.');
        }
        $journalWritten = true;
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($copied as $file) {
            @unlink($file);
        }
        if ($journalWritten) {
            @unlink($journalFile);
        }
        cliFail('Nothing was changed: ' . $error->getMessage());
    }
    cliOutput($report + ['journal' => $journalFile, 'added' => count($journal['rows']), 'retired' => count($journal['retired']),
        'promoted' => count($journal['promoted'])], $json);
    exit(0);
}

// rollback
$journalFile = $options['journal'] ?? '';
if (!is_string($journalFile) || $journalFile === '' || !is_file($journalFile)) {
    cliFail('Name the journal written by "add --apply" with --journal=FILE.', 2);
}
$journal = json_decode((string) file_get_contents($journalFile), true, 16, JSON_THROW_ON_ERROR);
if (($journal['tool'] ?? '') !== 'cli/catalog_images.php' || !is_array($journal['rows'] ?? null)) {
    cliFail('This is not a journal of cli/catalog_images.php.', 2);
}
if (strtolower((string) ($journal['database'] ?? '')) !== strtolower(DB_NAME)) {
    cliFail('The journal belongs to database "' . ($journal['database'] ?? '?') . '", not "' . DB_NAME . '".', 2);
}
// The files are removed from the folder the journal recorded, never from another one.
$normalise = static fn (string $path): string => strtolower(str_replace('\\', '/', rtrim($path, '/\\')));
if ($normalise((string) ($journal['imageDirectory'] ?? '')) !== $normalise($imageDirectory)) {
    cliFail('The journal was written for the image folder "' . ($journal['imageDirectory'] ?? '?') . '", but PRODUCT_IMAGE_DIR is "' . $imageDirectory . '". Use the same settings as for "add".', 2);
}
$retiredRows = is_array($journal['retired'] ?? null) ? $journal['retired'] : [];
$promotedIds = array_map(static fn ($p): int => (int) ($p['imageId'] ?? 0), is_array($journal['promoted'] ?? null) ? $journal['promoted'] : []);
$find = $pdo->prepare('SELECT id, product_id, file_name, thumb_file_name, is_primary FROM product_images WHERE id = :id');
$users = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE file_name = :file OR thumb_file_name = :thumb');
$inUse = static function (string $file, string $thumb) use ($users): bool {
    $users->execute(['file' => $file, 'thumb' => $thumb]);
    return (int) $users->fetchColumn() > 0;
};
$current = static function (int $id) use ($find): array|false {
    $find->execute(['id' => $id]);
    $row = $find->fetch();
    $find->closeCursor();
    return $row;
};
$remove = [];
$skipped = [];
foreach ($journal['rows'] as $row) {
    $now = $current((int) $row['imageId']);
    if ($now === false) {
        $skipped[] = ['sku' => $row['sku'], 'reason' => 'already removed'];
        continue;
    }
    if ((int) $now['product_id'] !== (int) $row['productId'] || $now['file_name'] !== $row['fileName']) {
        $skipped[] = ['sku' => $row['sku'], 'reason' => 'the row changed since it was added; left unchanged'];
        continue;
    }
    $remove[] = $row + ['primaryNow' => (int) $now['is_primary'] === 1];
}
$restore = [];
foreach ($retiredRows as $item) {
    $row = is_array($item['row'] ?? null) ? $item['row'] : [];
    $sku = (string) ($item['sku'] ?? '?');
    $name = basename((string) ($row['file_name'] ?? ''));
    $thumb = basename((string) ($row['thumb_file_name'] ?? ''));
    if ($current((int) ($row['id'] ?? 0)) !== false || $inUse($name, $thumb)) {
        $skipped[] = ['sku' => $sku, 'reason' => 'the retired photo (or its id) is in use again; not restored'];
        continue;
    }
    if ($name === '' || !is_file($imageDirectory . DIRECTORY_SEPARATOR . $name) || !is_file($imageDirectory . DIRECTORY_SEPARATOR . $thumb)) {
        $skipped[] = ['sku' => $sku, 'reason' => 'the retired photo files are no longer in the image folder; not restored'];
        continue;
    }
    if ($productId($sku) !== (int) ($row['product_id'] ?? 0)) {
        $skipped[] = ['sku' => $sku, 'reason' => 'the product is no longer the one the photo was retired from; not restored'];
        continue;
    }
    $restore[] = ['sku' => $sku, 'row' => $row];
}
$report = ['database' => DB_NAME, 'applied' => $apply, 'remove' => array_map(static fn (array $r): string => $r['sku'], $remove),
    'restore' => array_map(static fn (array $r): string => $r['sku'], $restore), 'skipped' => $skipped];
if (!$apply || ($remove === [] && $restore === [])) {
    cliOutput($report, $json);
    exit(0);
}
$filesToDelete = [];
$notPrimaryAgain = [];
$pdo->beginTransaction();
try {
    $delete = $pdo->prepare('DELETE FROM product_images WHERE id = :id');
    $removedPrimary = [];
    foreach ($remove as $row) {
        $delete->execute(['id' => (int) $row['imageId']]);
        if ($row['primaryNow']) {
            $removedPrimary[(int) $row['productId']] = true;
        }
        foreach ($row['filesCopied'] as $name) {
            $name = basename((string) $name);
            if (!$inUse($name, $name)) {
                $filesToDelete[] = $imageDirectory . DIRECTORY_SEPARATOR . $name;
            }
        }
    }
    $primaryOf = $pdo->prepare('SELECT id FROM product_images WHERE product_id = :product AND is_primary = 1');
    $demote = $pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE id = :id');
    $insert = $pdo->prepare('INSERT INTO product_images (' . implode(', ', $rowColumns) . ') VALUES (:' . implode(', :', $rowColumns) . ')');
    foreach ($restore as $item) {
        $values = [];
        foreach ($rowColumns as $column) {
            $values[$column] = $item['row'][$column] ?? null;
        }
        $values['is_primary'] = 0;
        if ((int) ($item['row']['is_primary'] ?? 0) === 1) {
            // The primary flag goes back to the restored photo only if the current primary photo
            // is one this update put there (added rows are already removed above; a photo the
            // update promoted is demoted here). A primary photo the store chose since is kept.
            $primaryOf->execute(['product' => (int) $values['product_id']]);
            $currentPrimary = $primaryOf->fetchColumn();
            $primaryOf->closeCursor();
            if ($currentPrimary === false) {
                $values['is_primary'] = 1;
            } elseif (in_array((int) $currentPrimary, $promotedIds, true)) {
                $demote->execute(['id' => (int) $currentPrimary]);
                $values['is_primary'] = 1;
            } else {
                $notPrimaryAgain[] = $item['sku'];
            }
        }
        $insert->execute($values);
        unset($removedPrimary[(int) $values['product_id']]);
    }
    // As when an image is removed in the catalog screen: the next image becomes primary.
    $promote = $pdo->prepare(
        'UPDATE product_images SET is_primary = 1 WHERE id = (SELECT id FROM (SELECT id FROM product_images WHERE product_id = :product ORDER BY sort_order, id LIMIT 1) first_image)'
    );
    $countPrimary = $pdo->prepare('SELECT COALESCE(SUM(is_primary), 0) FROM product_images WHERE product_id = :id');
    foreach (array_keys($removedPrimary) as $product) {
        $countPrimary->execute(['id' => $product]);
        if ((int) $countPrimary->fetchColumn() === 0) {
            $promote->execute(['product' => $product]);
        }
    }
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    cliFail('Nothing was changed: ' . $error->getMessage());
}
$deleted = 0;
foreach ($filesToDelete as $file) {
    if (is_file($file) && @unlink($file)) {
        $deleted++;
    }
}
cliOutput($report + ['removed' => count($remove), 'restored' => count($restore), 'filesDeleted' => $deleted,
    'restoredNotPrimary' => $notPrimaryAgain], $json);
exit(0);
