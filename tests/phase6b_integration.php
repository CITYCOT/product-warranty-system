<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Phase 6B sections of tests/api_integration.php (included after the Phase 5D
 * file, in the same scope: Client, check(), section(), code(), d(), $pdo,
 * $base, $accounts, $restartServer, $makeUser, $p5Logs, $php, $root, $db).
 *
 * Covers catalog management (brands, categories, products, publication,
 * archive), variants and prices (money parsing, discounts, database checks),
 * serialized inventory (identifiers, primary and secondary IMEI conflicts,
 * stock counts and bands, manual status changes, history), the links to
 * warranty registration and replacement finalization, product images
 * (content checks, re-encoding, ordering, replacement, removal, limits),
 * permissions of all four roles, audit rows, locking, and the catalog seed
 * tool. Every record is synthetic; image files go to a temporary folder.
 */

if (!isset($pdo, $base, $accounts, $restartServer, $makeUser)) {
    fwrite(STDERR, "Run tests/api_integration.php; this file is part of it.\n");
    exit(1);
}

$p6LogStart = count($p5Logs);
$p6ImageDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdimg-' . bin2hex(random_bytes(5));
mkdir($p6ImageDir, 0700, true);
$p6Fixtures = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdimgsrc-' . bin2hex(random_bytes(5));
mkdir($p6Fixtures, 0700, true);
register_shutdown_function(static function () use ($p6ImageDir, $p6Fixtures): void {
    foreach ([$p6ImageDir, $p6Fixtures] as $folder) {
        if (preg_match('/dmdimg(?:src)?-[a-f0-9]{10}$/', $folder) === 1 && is_dir($folder)) {
            array_map('unlink', glob($folder . DIRECTORY_SEPARATOR . '*') ?: []);
            @rmdir($folder);
        }
    }
});
$restartServer(['PRODUCT_IMAGE_DIR' => $p6ImageDir]);

$p6Login = function (string $key) use ($base, $accounts): Client {
    $client = new Client($base);
    [$s] = $client->login($accounts[$key]['email'], $accounts[$key]['password']);
    if ($s !== 200) {
        throw new RuntimeException('Phase 6B sign-in failed for ' . $key . ' (HTTP ' . $s . ').');
    }
    return $client;
};
$p6 = [];
foreach (['admin', 'manager', 'staff', 'customer'] as $key) {
    $p6[$key] = $p6Login($key);
}
[$pAdmin, $pManager, $pStaff, $pCustomer] = [$p6['admin'], $p6['manager'], $p6['staff'], $p6['customer']];
$p6Anon = new Client($base);
$run = strtoupper(bin2hex(random_bytes(3)));
$p6Imei = static fn (): string => luhnImei('35' . str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT));
$auditCount = static fn (string $action, ?int $entityId = null): int => (int) $pdo->query(
    'SELECT COUNT(*) FROM audit_logs WHERE action = ' . $pdo->quote($action) . ($entityId === null ? '' : ' AND entity_id = ' . $entityId)
)->fetchColumn();
$detail = static function (array $body, string $field): ?string {
    foreach ($body['error']['details'] ?? [] as $item) {
        if (($item['field'] ?? '') === $field) {
            return $item['code'] ?? null;
        }
    }
    return null;
};

/* ------------------------------------------------------------- image helpers */
/** A PNG written in plain PHP (no GD needed in the test process). */
$pngBytes = static function (int $width, int $height, bool $alpha = false, bool $noise = false): string {
    $pixel = $alpha ? "\x1e\x50\x8c\x80" : "\x1e\x50\x8c";
    $row = "\0" . str_repeat($pixel, $width);
    if ($noise) {
        $raw = '';
        for ($y = 0; $y < $height; $y++) {
            $raw .= "\0" . random_bytes($width * strlen($pixel));
        }
    } else {
        $raw = str_repeat($row, $height);
    }
    $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, $alpha ? 6 : 2, 0, 0, 0))
        . $chunk('IDAT', (string) gzcompress($raw, $noise ? 0 : 6)) . $chunk('IEND', '');
};
$fixtureFile = static function (string $name, string $bytes) use ($p6Fixtures): string {
    $path = $p6Fixtures . DIRECTORY_SEPARATOR . $name;
    file_put_contents($path, $bytes);
    return $path;
};
/** JPEG, WebP or GIF converted from a PNG by a separate PHP process with GD. */
$convertImage = static function (string $png, string $target, string $format) use ($php): bool {
    $code = '$i = imagecreatefrompng($argv[1]); $f = $argv[3];'
        . ' $ok = $f === \'jpeg\' ? imagejpeg($i, $argv[2], 85) : ($f === \'webp\' ? imagewebp($i, $argv[2], 80) : imagegif($i, $argv[2]));'
        . ' exit($ok ? 0 : 1);';
    $process = proc_open(array_merge([$php], gdServerOptions($php), ['-r', $code, $png, $target, $format]), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    return proc_close($process) === 0 && is_file($target);
};
$pngPath = $fixtureFile('photo.png', $pngBytes(1600, 1200));
$alphaPath = $fixtureFile('alpha.png', $pngBytes(800, 600, true));
$jpegPath = $p6Fixtures . DIRECTORY_SEPARATOR . 'photo.jpg';
$webpPath = $p6Fixtures . DIRECTORY_SEPARATOR . 'photo.webp';
$gifPath = $p6Fixtures . DIRECTORY_SEPARATOR . 'photo.gif';
$imageToolsReady = $convertImage($pngPath, $jpegPath, 'jpeg') && $convertImage($alphaPath, $webpPath, 'webp') && $convertImage($alphaPath, $gifPath, 'gif');
check('6B setup: JPEG, WebP and GIF test images created', $imageToolsReady);

// ===========================================================================
section('Phase 6B - catalog permissions for all four roles');
[$s] = $p6Anon->request('GET', '/catalog-admin/products');
check('Catalog management needs a session (401)', $s === 401, (string) $s);
foreach (['/catalog-admin/products', '/catalog-admin/brands', '/catalog-admin/categories', '/inventory/units', '/inventory/summary'] as $path) {
    [$s, $b] = $pCustomer->request('GET', $path);
    check("Customer cannot read {$path} (403)", $s === 403 && code($b) === 'FORBIDDEN', $s . ' ' . code($b));
}
foreach (['staff' => $pStaff, 'manager' => $pManager, 'admin' => $pAdmin] as $role => $client) {
    [$s, $b] = $client->request('GET', '/catalog-admin/products?limit=5');
    check("{$role} reads the catalog list", $s === 200 && is_array(d($b)), (string) $s);
    [$s] = $client->request('GET', '/inventory/summary');
    check("{$role} reads the inventory summary", $s === 200, (string) $s);
}
[$s, $b] = $pStaff->request('GET', '/catalog-admin/products?limit=1');
check('Catalog list tells staff they cannot edit', $s === 200 && ($b['meta']['canEdit'] ?? null) === false);
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?limit=1');
check('Catalog list tells managers they can edit', $s === 200 && ($b['meta']['canEdit'] ?? null) === true);
[$s, $b] = $pAdmin->request('GET', '/catalog-admin/categories');
$categoryIds = array_column(d($b), 'id', 'slug');
check('Six store categories with English and Somali names', $s === 200 && count(d($b)) === 6 && isset($categoryIds['smartphones'], $categoryIds['laptops']) && (d($b)[0]['nameSo'] ?? '') !== '', json_encode(array_keys($categoryIds)));

// ===========================================================================
section('Phase 6B - brands');
[$s, $b] = $pStaff->request('POST', '/catalog-admin/brands', ['name' => 'Staff Brand ' . $run]);
check('Staff cannot create a brand (403)', $s === 403, (string) $s);
[$s, $b] = $pCustomer->request('POST', '/catalog-admin/brands', ['name' => 'Customer Brand ' . $run]);
check('Customer cannot create a brand (403)', $s === 403, (string) $s);
[$s, $b] = $pManager->request('POST', '/catalog-admin/brands', ['name' => 'Testline ' . $run]);
$brandId = (int) (d($b)['id'] ?? 0);
check('Manager creates a brand with a generated web address', $s === 201 && (d($b)['slug'] ?? '') === 'testline-' . strtolower($run), $s . ' ' . json_encode(d($b)));
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/brands', ['name' => 'TESTLINE ' . strtolower($run)]);
check('Brand names are unique regardless of letter case (409 BRAND_EXISTS)', $s === 409 && code($b) === 'BRAND_EXISTS', $s . ' ' . code($b));
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/brands', ['name' => 'Odd ' . $run, 'slug' => 'Not A Slug']);
check('An invalid brand web address is refused (422 INVALID_SLUG)', $s === 422 && $detail($b ?? [], 'slug') === 'INVALID_SLUG', $s . ' ' . json_encode($b));
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/brands', ['name' => 'Second ' . $run]);
$secondBrandId = (int) (d($b)['id'] ?? 0);
check('Administrator creates a brand (catalog management)', $s === 201 && $secondBrandId > 0, (string) $s);
check('Brand creation is audited', $auditCount('catalog.brand_created', $brandId) === 1 && $auditCount('catalog.brand_created', $secondBrandId) === 1);
[$s2, $b2] = (new Client($base))->request('POST', '/catalog-admin/brands', ['name' => 'Anonymous ' . $run]);
check('An anonymous request cannot create a brand (401)', $s2 === 401, (string) $s2);
[$s, $b] = $pManager->request('POST', '/catalog-admin/brands', ['name' => 'No Token ' . $run], false);
check('Catalog changes need the CSRF token (403 CSRF_TOKEN_REQUIRED)', $s === 403 && code($b) === 'CSRF_TOKEN_REQUIRED', $s . ' ' . code($b));

// ===========================================================================
section('Phase 6B - products: creation, validation, editing');
$phones = $categoryIds['smartphones'];
$productBody = ['sku' => 'PH-6B-' . $run, 'brandId' => $brandId, 'categoryId' => $phones, 'model' => 'Alpha ' . $run,
    'descriptionEn' => 'Synthetic phone for catalog tests.', 'specifications' => ['display' => '6.1-inch (test)', 'battery' => '4000 mAh (test)'], 'releaseYear' => 2024, 'warrantyDays' => 365];
[$s, $b] = $pStaff->request('POST', '/catalog-admin/products', $productBody);
check('Staff cannot create catalog products (403)', $s === 403, (string) $s);
[$s, $b] = $pManager->request('POST', '/catalog-admin/products', $productBody);
$productId6 = (int) (d($b)['id'] ?? 0);
$created = d($b);
check('Manager creates a catalog product (201)', $s === 201 && $productId6 > 0, $s . ' ' . json_encode($b));
check('New product is an unpublished draft', ($created['status'] ?? '') === 'draft' && ($created['isPublished'] ?? true) === false);
check('Display name and web address are generated from brand and model', ($created['name'] ?? '') === 'Testline ' . $run . ' Alpha ' . $run && ($created['slug'] ?? '') === 'testline-' . strtolower($run) . '-alpha-' . strtolower($run), json_encode([$created['name'] ?? null, $created['slug'] ?? null]));
check('Brand and category text follow the linked records', ($created['brand'] ?? '') === 'Testline ' . $run && ($created['category'] ?? '') === 'Smartphones');
check('Specifications are stored as named values', ($created['specifications']['display'] ?? '') === '6.1-inch (test)' && ($created['specifications']['battery'] ?? '') === '4000 mAh (test)');
check('Product creation is audited', $auditCount('catalog.product_created', $productId6) === 1);
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/products', ['sku' => 'PH-6B-' . $run] + $productBody);
check('A duplicate SKU is refused (409 SKU_IN_USE)', $s === 409 && code($b) === 'SKU_IN_USE', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('POST', '/products', ['sku' => 'PH-LEG-' . $run, 'brand' => 'Legacy', 'model' => 'Old ' . $run, 'category' => 'Smartphone']);
$legacyProductId = (int) (d($b)['id'] ?? 0);
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/products', ['sku' => 'PH-LEG-' . $run] + $productBody);
check('A SKU used by a product created on the old screen is refused too', $s === 409 && code($b) === 'SKU_IN_USE', $s . ' ' . code($b));
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/products', array_merge($productBody, ['sku' => 'PH-6B2-' . $run]));
$productId6b = (int) (d($b)['id'] ?? 0);
check('Same brand and model again gets a numbered web address', $s === 201 && str_ends_with((string) (d($b)['slug'] ?? ''), '-2'), (string) (d($b)['slug'] ?? $s));
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/products', array_merge($productBody, ['sku' => 'PH-6B3-' . $run, 'slug' => $created['slug']]));
check('A web address chosen by hand must be free (409 SLUG_IN_USE)', $s === 409 && code($b) === 'SLUG_IN_USE', $s . ' ' . code($b));
foreach ([
    ['slug' => 'Bad Slug!', 'field' => 'slug', 'code' => 'INVALID_SLUG', 'label' => 'an invalid web address'],
    ['specifications' => ['colourDepth' => 'x'], 'field' => 'specifications.colourDepth', 'code' => 'UNKNOWN_SPECIFICATION', 'label' => 'an unknown specification'],
    ['specifications' => ['display' => str_repeat('x', 201)], 'field' => 'specifications.display', 'code' => 'INVALID_VALUE', 'label' => 'a specification over 200 characters'],
    ['specifications' => ['a', 'b'], 'field' => 'specifications', 'code' => 'INVALID_VALUE', 'label' => 'specifications as a list'],
    ['releaseYear' => 1999, 'field' => 'releaseYear', 'code' => 'INVALID_VALUE', 'label' => 'a release year before 2000'],
    ['warrantyDays' => 4000, 'field' => 'warrantyDays', 'code' => 'INVALID_VALUE', 'label' => 'a warranty over 3650 days'],
    ['brandId' => 999999, 'field' => 'brandId', 'code' => 'NOT_FOUND', 'label' => 'a brand that does not exist'],
    ['unexpected' => 1, 'field' => 'unexpected', 'code' => 'INVALID_FIELDS', 'label' => 'an unsupported field'],
] as $case) {
    $body = array_merge($productBody, ['sku' => 'PH-6BV-' . $run . '-' . substr(md5($case['label']), 0, 4)]);
    foreach ($case as $key => $value) {
        if (!in_array($key, ['field', 'code', 'label'], true)) {
            $body[$key] = $value;
        }
    }
    [$s, $b] = $pManager->request('POST', '/catalog-admin/products', $body);
    check('Product with ' . $case['label'] . ' is refused (422 ' . $case['code'] . ')', $s === 422 && $detail($b ?? [], $case['field']) === $case['code'], $s . ' ' . json_encode($b['error']['details'] ?? null));
}
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/products/' . $productId6, ['descriptionSo' => 'Taleefan tijaabo ah.', 'warrantySummaryEn' => 'Covers manufacturing faults (test).', 'isFeatured' => true]);
check('Manager edits descriptions, coverage summary and the featured flag', $s === 200 && (d($b)['descriptionSo'] ?? '') === 'Taleefan tijaabo ah.' && (d($b)['isFeatured'] ?? false) === true, (string) $s);
check('Product edits are audited with the changed fields', $auditCount('catalog.product_updated', $productId6) >= 1);
[$s, $b] = $pStaff->request('PATCH', '/catalog-admin/products/' . $productId6, ['descriptionEn' => 'Staff edit']);
check('Staff cannot edit catalog details (403)', $s === 403, (string) $s);
[$s, $b] = $pStaff->request('PATCH', '/products/' . $productId6, ['brand' => 'Renamed']);
check('The old product screen cannot change a catalog product\'s brand (409 CATALOG_MANAGED)', $s === 409 && code($b) === 'CATALOG_MANAGED', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('PATCH', '/products/' . $productId6, ['model' => 'Alpha ' . $run, 'description' => 'Short legacy description']);
check('The old product screen still edits model and description', $s === 200, (string) $s);
[$s, $b] = $pStaff->request('PATCH', '/products/' . $legacyProductId, ['brand' => 'Legacy Renamed']);
check('Products not linked to the catalog keep the old editing rules', $s === 200 && (d($b)['brand'] ?? '') === 'Legacy Renamed', (string) $s);
[$s, $b] = $pCustomer->request('GET', '/products/' . $productId6);
check('The existing product endpoint still serves catalog products', $s === 200 && (d($b)['sku'] ?? '') === 'PH-6B-' . $run, (string) $s);
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/brands/' . $brandId, ['name' => 'Testline Pro ' . $run]);
$brandText = $pdo->query('SELECT brand FROM products WHERE id = ' . $productId6)->fetchColumn();
check('Renaming a brand updates the brand text on its products', $s === 200 && $brandText === 'Testline Pro ' . $run, (string) $brandText);
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?q=' . urlencode('PH-6B-' . $run));
check('Catalog search finds a product by SKU', $s === 200 && in_array($productId6, array_column(d($b), 'id'), true));
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?brandId=' . $brandId . '&categoryId=' . $phones);
check('Catalog filters by brand and category', $s === 200 && count(d($b)) >= 2 && count(array_filter(d($b), static fn (array $p): bool => $p['brandId'] !== $brandId)) === 0);
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?status=oops');
check('An unknown status filter is refused (422)', $s === 422, (string) $s);

// ===========================================================================
section('Phase 6B - variants, prices and discounts');
$variantBody = ['sku' => 'PH-6B-' . $run . '-N-8-256', 'condition' => 'new', 'ramGb' => 8, 'storageGb' => 256, 'listPrice' => '499.99', 'salePrice' => '449.99', 'lowStockThreshold' => 2];
[$s, $b] = $pStaff->request('POST', '/catalog-admin/products/' . $productId6 . '/variants', $variantBody);
check('Staff cannot add variants or prices (403)', $s === 403, (string) $s);
[$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $productId6 . '/variants', $variantBody);
$variantA = d($b);
$variantAId = (int) ($variantA['id'] ?? 0);
check('Manager adds a variant (201)', $s === 201 && $variantAId > 0, $s . ' ' . json_encode($b));
check('Selling price is the sale price; discount amount and percent are computed', ($variantA['price'] ?? '') === '449.99' && ($variantA['discountAmount'] ?? '') === '50.00' && ($variantA['discountPercent'] ?? -1) === 10, json_encode($variantA));
check('Prices are exact two-decimal strings, flagged as demonstration prices', ($variantA['listPrice'] ?? '') === '499.99' && ($variantA['priceIsDemo'] ?? false) === true);
check('Variant label describes the configuration', ($variantA['label'] ?? '') === '8 GB RAM · 256 GB · New', (string) ($variantA['label'] ?? ''));
check('Variant warranty falls back to the product duration', ($variantA['effectiveWarrantyDays'] ?? null) === 365);
foreach ([
    ['listPrice' => 0, 'field' => 'listPrice', 'code' => 'PRICE_NOT_POSITIVE', 'label' => 'a zero price'],
    ['listPrice' => '-5', 'field' => 'listPrice', 'code' => 'INVALID_PRICE', 'label' => 'a negative price'],
    ['listPrice' => '1.999', 'field' => 'listPrice', 'code' => 'INVALID_PRICE', 'label' => 'three decimals'],
    ['listPrice' => 'abc', 'field' => 'listPrice', 'code' => 'INVALID_PRICE', 'label' => 'text instead of a price'],
    ['listPrice' => '100000.01', 'field' => 'listPrice', 'code' => 'PRICE_TOO_HIGH', 'label' => 'a price over 100000'],
    ['listPrice' => '100', 'salePrice' => '100', 'field' => 'salePrice', 'code' => 'SALE_PRICE_NOT_LOWER', 'label' => 'a sale price equal to the price'],
    ['listPrice' => '100', 'salePrice' => '120', 'field' => 'salePrice', 'code' => 'SALE_PRICE_NOT_LOWER', 'label' => 'a sale price above the price'],
    ['condition' => 'mint', 'field' => 'condition', 'code' => 'INVALID_VALUE', 'label' => 'an unknown condition'],
    ['lowStockThreshold' => -1, 'field' => 'lowStockThreshold', 'code' => 'INVALID_VALUE', 'label' => 'a negative low-stock level'],
] as $index => $case) {
    $body = array_merge($variantBody, ['sku' => 'PH-6BV-' . $run . '-' . $index, 'storageGb' => 512 + $index, 'salePrice' => null]);
    foreach ($case as $key => $value) {
        if (!in_array($key, ['field', 'code', 'label'], true)) {
            $body[$key] = $value;
        }
    }
    [$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $productId6 . '/variants', $body);
    check('Variant with ' . $case['label'] . ' is refused (422 ' . $case['code'] . ')', $s === 422 && $detail($b ?? [], $case['field']) === $case['code'], $s . ' ' . json_encode($b['error']['details'] ?? null));
}
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/products/' . $productId6 . '/variants', array_merge($variantBody, ['storageGb' => 128]));
check('A duplicate variant SKU is refused (409 SKU_IN_USE)', $s === 409 && code($b) === 'SKU_IN_USE', $s . ' ' . code($b));
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/products/' . $productId6 . '/variants', array_merge($variantBody, ['sku' => 'PH-6B-' . $run . '-DUP']));
check('The same configuration twice is refused (409)', $s === 409, $s . ' ' . code($b));
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/products/' . $productId6 . '/variants', ['sku' => 'PH-6B-' . $run . '-R-8-256', 'condition' => 'refurbished', 'ramGb' => 8, 'storageGb' => 256, 'listPrice' => 379.5, 'lowStockThreshold' => 1]);
$variantBId = (int) (d($b)['id'] ?? 0);
check('Administrator adds a refurbished variant; a JSON number price is accepted exactly', $s === 201 && (d($b)['listPrice'] ?? '') === '379.50' && array_key_exists('salePrice', d($b)) && d($b)['salePrice'] === null && (d($b)['discountPercent'] ?? -1) === 0, $s . ' ' . json_encode(d($b)));
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/variants/' . $variantAId, ['listPrice' => '440.00']);
check('Lowering the price below the current sale price is refused (422 SALE_PRICE_NOT_LOWER)', $s === 422 && $detail($b ?? [], 'salePrice') === 'SALE_PRICE_NOT_LOWER', $s . ' ' . json_encode($b));
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/variants/' . $variantAId, ['listPrice' => '529.00', 'salePrice' => '476.10']);
check('Manager changes the price and sale price', $s === 200 && (d($b)['price'] ?? '') === '476.10' && (d($b)['discountAmount'] ?? '') === '52.90' && (d($b)['discountPercent'] ?? 0) === 10, $s . ' ' . json_encode(d($b)));
$priceAudit = $pdo->query("SELECT details FROM audit_logs WHERE action = 'catalog.variant_price_changed' AND entity_id = " . $variantAId . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
$priceDetails = is_string($priceAudit) ? json_decode($priceAudit, true) : [];
check('Price changes are audited with the old and new prices', ($priceDetails['price']['listPrice']['from'] ?? '') === '499.99' && ($priceDetails['price']['listPrice']['to'] ?? '') === '529.00' && ($priceDetails['price']['salePrice']['to'] ?? '') === '476.10', (string) $priceAudit);
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/variants/' . $variantAId, ['salePrice' => null]);
check('Clearing the sale price sells at the original price', $s === 200 && (d($b)['price'] ?? '') === '529.00' && (d($b)['discountAmount'] ?? '') === '0.00');
$pManager->request('PATCH', '/catalog-admin/variants/' . $variantAId, ['salePrice' => '499.00']);
$dbRefused = static function (string $sql) use ($pdo): bool {
    try {
        $pdo->exec($sql);
        return false;
    } catch (PDOException) {
        return true;
    }
};
check('The database itself refuses a sale price that is not lower than the price', $dbRefused('UPDATE product_variants SET sale_price = list_price WHERE id = ' . $variantAId));
check('The database itself refuses a zero price', $dbRefused('UPDATE product_variants SET list_price = 0, sale_price = NULL WHERE id = ' . $variantAId));

// ===========================================================================
section('Phase 6B - publication rules');
[$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $productId6b . '/variants', ['sku' => 'PH-6B2-' . $run . '-N', 'listPrice' => '10.00']);
$soloVariant = (int) (d($b)['id'] ?? 0);
$pdo->exec('UPDATE products SET description_en = NULL WHERE id = ' . $productId6b);
[$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $productId6b . '/publish');
check('Publishing an incomplete product is refused with what is missing (409 PRODUCT_INCOMPLETE)', $s === 409 && code($b) === 'PRODUCT_INCOMPLETE' && $detail($b ?? [], 'descriptionEn') === 'REQUIRED', $s . ' ' . json_encode($b));
[$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $legacyProductId . '/publish');
check('A product without brand and category links cannot be published', $s === 409 && $detail($b ?? [], 'brandId') === 'REQUIRED' && $detail($b ?? [], 'categoryId') === 'REQUIRED' && $detail($b ?? [], 'variants') === 'REQUIRED', $s . ' ' . json_encode($b['error']['details'] ?? null));
check('The database itself refuses to publish an unlinked product', $dbRefused('UPDATE products SET is_published = 1 WHERE id = ' . $legacyProductId));
[$s, $b] = $pStaff->request('POST', '/catalog-admin/products/' . $productId6 . '/publish');
check('Staff cannot publish (403)', $s === 403, (string) $s);
[$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $productId6 . '/publish');
check('Manager publishes a complete product', $s === 200 && (d($b)['status'] ?? '') === 'published' && (d($b)['publishedAt'] ?? null) !== null, $s . ' ' . json_encode($b));
check('Publication is audited', $auditCount('catalog.product_published', $productId6) === 1);
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/products/' . $productId6, ['descriptionEn' => null]);
check('A published product keeps its English description (409)', $s === 409 && code($b) === 'PUBLISHED_PRODUCT_INCOMPLETE', $s . ' ' . code($b));
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/products/' . $productId6b, ['descriptionEn' => 'Second synthetic phone.']);
[$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $productId6b . '/publish');
check('Once complete, the second product publishes', $s === 200 && (d($b)['status'] ?? '') === 'published', (string) $s);
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/variants/' . $soloVariant, ['isActive' => false]);
check('The only active variant of a published product cannot be deactivated (409 LAST_ACTIVE_VARIANT)', $s === 409 && code($b) === 'LAST_ACTIVE_VARIANT', $s . ' ' . code($b));
[$s, $b] = $pAdmin->request('POST', '/catalog-admin/products/' . $productId6b . '/unpublish');
check('Administrator unpublishes a product', $s === 200 && (d($b)['status'] ?? '') === 'draft', (string) $s);
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/variants/' . $soloVariant, ['isActive' => false]);
check('After unpublishing, the variant can be deactivated', $s === 200 && (d($b)['isActive'] ?? true) === false, (string) $s);
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?status=published&featured=true');
check('Filters: published and featured', $s === 200 && in_array($productId6, array_column(d($b), 'id'), true) && !in_array($productId6b, array_column(d($b), 'id'), true));

// ===========================================================================
section('Phase 6B - inventory units and identifiers');
$imeiA = $p6Imei();
$imeiA2 = $p6Imei();
$unitBody = ['variantId' => $variantAId, 'serialNumber' => 'SN6B-' . $run . '-1', 'imei' => $imeiA, 'secondaryImei' => $imeiA2, 'color' => 'Ocean blue', 'acquiredOn' => addCalendarDaysTest(gmdate('Y-m-d'), -3), 'acquisitionSource' => 'supplier', 'supplierReference' => 'PO-' . $run];
[$s, $b] = $pAdmin->request('POST', '/inventory/units', $unitBody);
check('Administrator cannot receive stock (403, read-only operations)', $s === 403, (string) $s);
[$s, $b] = $pCustomer->request('POST', '/inventory/units', $unitBody);
check('Customer cannot receive stock (403)', $s === 403, (string) $s);
[$s, $b] = $pStaff->request('POST', '/inventory/units', $unitBody + ['acquisitionCost' => '300.00']);
check('Staff cannot record acquisition costs (403 MANAGER_REQUIRED)', $s === 403 && code($b) === 'MANAGER_REQUIRED', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('POST', '/inventory/units', $unitBody);
$unitA = d($b);
$unitAId = (int) ($unitA['id'] ?? 0);
check('Staff receive a dual-SIM unit into stock (201, in_stock)', $s === 201 && ($unitA['stockStatus'] ?? '') === 'in_stock' && ($unitA['secondaryImei'] ?? '') === $imeiA2 && ($unitA['color'] ?? '') === 'Ocean blue', $s . ' ' . json_encode($b));
check('Receiving is recorded in the unit history', ($unitA['history'][0]['type'] ?? '') === 'received' && ($unitA['history'][0]['toStatus'] ?? '') === 'in_stock');
check('Receiving is audited', $auditCount('inventory.unit_received', $unitAId) === 1);
$conflicts = [
    ['serialNumber' => 'SN6B-' . $run . '-1', 'imei' => $p6Imei(), 'field' => 'serialNumber', 'label' => 'a used serial number'],
    ['imei' => $imeiA, 'field' => 'imei', 'label' => 'a used first IMEI'],
    ['imei' => $imeiA2, 'field' => 'imei', 'label' => 'a first IMEI equal to another unit\'s second IMEI'],
    ['imei' => $p6Imei(), 'secondaryImei' => $imeiA, 'field' => 'secondaryImei', 'label' => 'a second IMEI equal to another unit\'s first IMEI'],
    ['imei' => $p6Imei(), 'secondaryImei' => $imeiA2, 'field' => 'secondaryImei', 'label' => 'a used second IMEI'],
];
foreach ($conflicts as $case) {
    $body = ['variantId' => $variantAId, 'serialNumber' => $case['serialNumber'] ?? null, 'imei' => $case['imei'], 'secondaryImei' => $case['secondaryImei'] ?? null];
    [$s, $b] = $pStaff->request('POST', '/inventory/units', $body);
    check('Unit with ' . $case['label'] . ' is refused (409 DUPLICATE_IDENTIFIER)', $s === 409 && code($b) === 'DUPLICATE_IDENTIFIER' && $detail($b ?? [], $case['field']) === 'DUPLICATE_IDENTIFIER', $s . ' ' . json_encode($b));
}
[$s, $b] = $pStaff->request('POST', '/products/' . $productId6 . '/items', ['imei' => $imeiA2]);
check('The old unit form also refuses an IMEI used as a second IMEI', $s === 409 && code($b) === 'DUPLICATE_IDENTIFIER', $s . ' ' . code($b));
$sameImei = $p6Imei();
foreach ([
    [['imei' => $sameImei, 'secondaryImei' => $sameImei], 'secondaryImei', 'SAME_AS_PRIMARY', 'a second IMEI equal to the first'],
    [['serialNumber' => 'SN6B-' . $run . '-X', 'secondaryImei' => $p6Imei()], 'secondaryImei', 'PRIMARY_IMEI_REQUIRED', 'a second IMEI without a first one'],
    [['imei' => (static function (string $valid): string {
        return substr($valid, 0, 14) . (((int) $valid[14] + 1) % 10);
    })($p6Imei())], 'imei', 'INVALID_CHECK_DIGIT', 'a wrong IMEI check digit'],
    [['imei' => '12345'], 'imei', 'INVALID_FORMAT', 'a short IMEI'],
    [[], 'identifier', 'REQUIRED', 'no identifier'],
] as [$extra, $field, $codeExpected, $label]) {
    [$s, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $variantAId] + $extra);
    check('Unit with ' . $label . ' is refused (422 ' . $codeExpected . ')', $s === 422 && $detail($b ?? [], $field) === $codeExpected, $s . ' ' . json_encode($b['error']['details'] ?? null));
}
check('The database refuses a duplicate second IMEI', $dbRefused('UPDATE product_items SET secondary_imei = ' . $pdo->quote($imeiA2) . ' WHERE id <> ' . $unitAId . ' AND imei IS NOT NULL ORDER BY id DESC LIMIT 1'));
check('The database refuses a second IMEI without a first IMEI', $dbRefused("INSERT INTO product_items (product_id, serial_number, secondary_imei) VALUES ({$productId6}, 'SN6B-DB-{$run}', '" . $p6Imei() . "')"));
check('The database refuses a unit with a variant of another product', $dbRefused("INSERT INTO product_items (product_id, variant_id, serial_number, stock_status) VALUES ({$legacyProductId}, {$variantAId}, 'SN6B-DB2-{$run}', 'in_stock')"));
check('The database refuses a variant without a stock status', $dbRefused("INSERT INTO product_items (product_id, variant_id, serial_number) VALUES ({$productId6}, {$variantAId}, 'SN6B-DB3-{$run}')"));
[$s, $b] = $pStaff->request('GET', '/product-items?imei=' . $imeiA2);
check('Unit lookup finds a dual-SIM phone by its second IMEI', $s === 200 && (d($b)[0]['id'] ?? 0) === $unitAId && (d($b)[0]['stockStatus'] ?? '') === 'in_stock', $s . ' ' . json_encode(d($b)));
[$s, $b] = $pManager->request('POST', '/inventory/units', ['variantId' => $variantAId, 'imei' => $p6Imei(), 'color' => 'Ocean blue', 'acquisitionCost' => '310.00']);
$unitBId = (int) (d($b)['id'] ?? 0);
check('Manager receives a unit with its acquisition cost', $s === 201 && (d($b)['acquisitionCost'] ?? '') === '310.00', $s . ' ' . json_encode(d($b)));
[$s, $b] = $pStaff->request('GET', '/inventory/units/' . $unitBId);
check('Staff do not see acquisition costs', $s === 200 && !isset(d($b)['acquisitionCost']));
[$s, $b] = $pAdmin->request('GET', '/inventory/units/' . $unitBId);
check('Administrators see acquisition costs (read-only)', $s === 200 && (d($b)['acquisitionCost'] ?? '') === '310.00' && (d($b)['allowedTransitions'] ?? ['x']) === []);
[$s, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $soloVariant, 'imei' => $p6Imei()]);
check('An inactive variant cannot receive stock (409 VARIANT_INACTIVE)', $s === 409 && code($b) === 'VARIANT_INACTIVE', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $variantAId, 'imei' => $p6Imei(), 'acquiredOn' => addCalendarDaysTest(gmdate('Y-m-d'), 5)]);
check('An acquisition date in the future is refused (422)', $s === 422 && $detail($b ?? [], 'acquiredOn') === 'DATE_IN_FUTURE', $s . ' ' . json_encode($b));
$unitC = d($pStaff->request('POST', '/inventory/units', ['variantId' => $variantAId, 'imei' => $p6Imei(), 'color' => 'Graphite'])[1]);
$unitCId = (int) ($unitC['id'] ?? 0);

// ===========================================================================
section('Phase 6B - stock counts, bands and low-stock indicators');
$variantStock = function (int $variantId) use ($pManager, $productId6): array {
    [, $b] = $pManager->request('GET', '/catalog-admin/products/' . $productId6);
    foreach (d($b)['variants'] ?? [] as $variant) {
        if ($variant['id'] === $variantId) {
            return $variant['stock'];
        }
    }
    return [];
};
$stock = $variantStock($variantAId);
check('Available stock is counted from units in stock (3 units, above the low level of 2)', ($stock['available'] ?? -1) === 3 && ($stock['band'] ?? '') === 'in_stock', json_encode($stock));
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'damaged', 'reason' => 'Cracked screen on arrival.']);
check('Staff mark a unit damaged with a reason', $s === 200 && (d($b)['stockStatus'] ?? '') === 'damaged', $s . ' ' . json_encode($b));
$stock = $variantStock($variantAId);
check('A damaged unit is no longer available; 2 units is low stock', ($stock['available'] ?? -1) === 2 && ($stock['band'] ?? '') === 'low_stock' && ($stock['byStatus']['damaged'] ?? 0) === 1, json_encode($stock));
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?stock=low&q=' . urlencode('PH-6B-' . $run));
check('Catalog filter "low stock" lists the product', $s === 200 && in_array($productId6, array_column(d($b), 'id'), true));
[$s, $b] = $pStaff->request('GET', '/inventory/summary');
$lowIds = array_column(d($b)['lowStock'] ?? [], 'variantId');
check('Inventory summary lists the low-stock variant and counts by status', $s === 200 && in_array($variantAId, $lowIds, true) && (d($b)['byStatus']['damaged'] ?? 0) >= 1 && (d($b)['untrackedUnits'] ?? 0) >= 1, json_encode(array_slice(d($b)['lowStock'] ?? [], 0, 3)));
[$s, $b] = $pManager->request('GET', '/catalog-admin/products/' . $productId6);
check('Product stock summary: units available and low variants', ($s === 200) && (d($b)['stock']['available'] ?? -1) === 2 && in_array(d($b)['stock']['band'] ?? '', ['low_stock'], true), json_encode(d($b)['stock'] ?? null));
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?stock=out&q=' . urlencode('PH-6B2-' . $run));
check('Catalog filter "out of stock" lists a product with no units', $s === 200 && in_array($productId6b, array_column(d($b), 'id'), true));

// ===========================================================================
section('Phase 6B - inventory status changes and history');
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'in_stock', 'reason' => 'Looks fine now.']);
check('A damaged unit cannot go straight back to stock (409 INVALID_TRANSITION)', $s === 409 && code($b) === 'INVALID_TRANSITION', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'under_repair', 'reason' => 'Screen replacement booked.']);
check('Damaged -> under repair', $s === 200 && (d($b)['stockStatus'] ?? '') === 'under_repair');
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'in_stock', 'reason' => 'Repaired and tested.']);
check('Under repair -> in stock', $s === 200 && (d($b)['stockStatus'] ?? '') === 'in_stock');
check('History lists every change with old and new status, newest first', array_map(static fn (array $e): string => $e['type'] . ':' . ($e['fromStatus'] ?? '-') . '>' . ($e['toStatus'] ?? '-'), array_slice(d($b)['history'] ?? [], 0, 4)) === ['status_changed:under_repair>in_stock', 'status_changed:damaged>under_repair', 'status_changed:in_stock>damaged', 'received:->in_stock'], json_encode(array_column(d($b)['history'] ?? [], 'type')));
check('History records who made the change and why', (d($b)['history'][0]['actorName'] ?? '') === 'Integration Staff' && (d($b)['history'][0]['reason'] ?? '') === 'Repaired and tested.');
check('Status changes are audited', $auditCount('inventory.unit_status_changed', $unitCId) === 3);
foreach (['sold', 'reserved', 'replaced', 'returned'] as $workflowStatus) {
    [$s, $b] = $pManager->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => $workflowStatus, 'reason' => 'Trying a workflow status.']);
    check("'{$workflowStatus}' cannot be set by hand (409 INVALID_TRANSITION)", $s === 409 && code($b) === 'INVALID_TRANSITION', $s . ' ' . code($b));
}
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'in_stock', 'reason' => 'Again.']);
check('Setting the same status again is refused (409 STATUS_UNCHANGED)', $s === 409 && code($b) === 'STATUS_UNCHANGED', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'unavailable']);
check('A status change needs a reason (422)', $s === 422 && $detail($b ?? [], 'reason') === 'INVALID_VALUE', $s . ' ' . json_encode($b));
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'lost', 'reason' => 'Unknown status.']);
check('An unknown status is refused (422)', $s === 422, (string) $s);
[$s, $b] = $pAdmin->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'unavailable', 'reason' => 'Administrator attempt.']);
check('Administrators cannot change stock status (403)', $s === 403, (string) $s);
[$s, $b] = $pCustomer->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'unavailable', 'reason' => 'Customer attempt.']);
check('Customers cannot change stock status (403)', $s === 403, (string) $s);
// A returned unit (set directly: returns are a later sales phase) is decided by a manager.
$pdo->exec("UPDATE product_items SET stock_status = 'returned' WHERE id = " . $unitCId);
[$s, $b] = $pStaff->request('GET', '/inventory/units/' . $unitCId);
check('Staff are offered no status change for a returned unit', $s === 200 && (d($b)['allowedTransitions'] ?? ['x']) === []);
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'in_stock', 'reason' => 'Inspected.']);
check('Only a manager decides about a returned unit (403 MANAGER_REQUIRED)', $s === 403 && code($b) === 'MANAGER_REQUIRED', $s . ' ' . code($b));
[$s, $b] = $pManager->request('POST', '/inventory/units/' . $unitCId . '/status', ['status' => 'in_stock', 'reason' => 'Inspected; as new.']);
check('Manager returns an inspected unit to stock', $s === 200 && (d($b)['stockStatus'] ?? '') === 'in_stock');
[$s, $b] = $pStaff->request('PATCH', '/inventory/units/' . $unitCId, ['color' => 'Graphite black', 'notes' => 'Box opened.']);
check('Staff edit colour and notes; the change is recorded', $s === 200 && (d($b)['color'] ?? '') === 'Graphite black' && (d($b)['history'][0]['type'] ?? '') === 'details_updated' && (d($b)['history'][0]['fields'] ?? []) === ['color', 'notes'], $s . ' ' . json_encode(d($b)['history'][0] ?? null));
[$s, $b] = $pStaff->request('PATCH', '/inventory/units/' . $unitCId, ['imei' => $p6Imei()]);
check('Identifiers cannot be edited after receiving (422 INVALID_FIELDS)', $s === 422 && $detail($b ?? [], 'imei') === 'INVALID_FIELDS', $s . ' ' . json_encode($b));
[$s, $b] = $pStaff->request('PATCH', '/inventory/units/' . $unitCId, ['variantId' => $variantBId]);
check('Staff cannot move a unit to another variant (403 MANAGER_REQUIRED)', $s === 403 && code($b) === 'MANAGER_REQUIRED', $s . ' ' . code($b));
[$s, $b] = $pManager->request('PATCH', '/inventory/units/' . $unitCId, ['variantId' => $soloVariant]);
check('A unit can only move to a variant of the same product (422 VARIANT_MISMATCH)', $s === 422 && $detail($b ?? [], 'variantId') === 'VARIANT_MISMATCH', $s . ' ' . json_encode($b));
[$s, $b] = $pManager->request('PATCH', '/inventory/units/' . $unitCId, ['variantId' => $variantBId]);
check('Manager re-grades a unit to the refurbished variant', $s === 200 && (d($b)['variantId'] ?? 0) === $variantBId && (d($b)['condition'] ?? '') === 'refurbished', $s . ' ' . json_encode(d($b)));
$legacyItem = (int) $pdo->query('SELECT id FROM product_items WHERE stock_status IS NULL ORDER BY id LIMIT 1')->fetchColumn();
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $legacyItem . '/status', ['status' => 'unavailable', 'reason' => 'Legacy unit.']);
check('Units registered before inventory tracking have no stock status to change (409 UNIT_NOT_TRACKED)', $s === 409 && code($b) === 'UNIT_NOT_TRACKED', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('GET', '/inventory/units?status=in_stock&productId=' . $productId6);
check('Inventory list filters by product and status (two units of one variant, one re-graded)', $s === 200 && count(d($b)) === 3 && count(array_filter(d($b), static fn (array $u): bool => $u['stockStatus'] !== 'in_stock')) === 0, (string) count(d($b)));
[$s, $b] = $pStaff->request('GET', '/inventory/units?q=' . urlencode($imeiA2));
check('Inventory search finds a unit by its second IMEI', $s === 200 && (d($b)[0]['id'] ?? 0) === $unitAId);

// ===========================================================================
section('Phase 6B - warranty registration and replacement keep stock correct');
$customerId = $accounts['customer']['customerId'];
$today = gmdate('Y-m-d');
[$s, $b] = $pStaff->request('POST', '/warranties', ['customerId' => $customerId, 'productItemId' => $unitAId, 'purchaseDate' => $today, 'coverageStart' => $today, 'coverageDurationDays' => 365]);
$warrantyA = (int) (d($b)['id'] ?? 0);
check('A warranty is registered for an in-stock unit (201)', $s === 201 && $warrantyA > 0, $s . ' ' . json_encode($b));
[$s, $b] = $pStaff->request('GET', '/inventory/units/' . $unitAId);
check('Registering the warranty marks the unit sold, linked in its history', (d($b)['stockStatus'] ?? '') === 'sold' && (d($b)['history'][0]['type'] ?? '') === 'warranty_registered' && (d($b)['history'][0]['warrantyId'] ?? 0) === $warrantyA, json_encode(d($b)['history'][0] ?? null));
check('A sold unit with an active warranty is offered no return to stock', !in_array('in_stock', d($b)['allowedTransitions'] ?? [], true));
$stock = $variantStock($variantAId);
check('The sold unit leaves available stock', ($stock['available'] ?? -1) === 1 && ($stock['byStatus']['sold'] ?? 0) === 1, json_encode($stock));
[$s, $b] = $pStaff->request('POST', '/inventory/units/' . $unitBId . '/status', ['status' => 'damaged', 'reason' => 'Dropped in the store.']);
[$s, $b] = $pStaff->request('GET', '/product-items/' . $unitBId);
check('A damaged unit is not offered for warranty registration or replacement', $s === 200 && (d($b)['eligibility']['warrantyRegistration'] ?? true) === false && (d($b)['eligibility']['replacement'] ?? true) === false && (d($b)['stockStatus'] ?? '') === 'damaged');
[$s, $b] = $pStaff->request('POST', '/warranties', ['customerId' => $customerId, 'productItemId' => $unitBId, 'purchaseDate' => $today, 'coverageStart' => $today, 'coverageDurationDays' => 365]);
check('A warranty cannot be registered for a damaged unit (409 UNIT_NOT_AVAILABLE)', $s === 409 && code($b) === 'UNIT_NOT_AVAILABLE', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('GET', '/product-items?productId=' . $productId6 . '&availability=eligible_for_warranty');
check('The warranty unit picker leaves out units that are not available', $s === 200 && !in_array($unitBId, array_column(d($b), 'id'), true) && !in_array($unitAId, array_column(d($b), 'id'), true));
$legacyUnit = d($pStaff->request('POST', '/products/' . $legacyProductId . '/items', ['serialNumber' => 'SN6B-LEG-' . $run])[1]);
[$s, $b] = $pStaff->request('POST', '/warranties', ['customerId' => $customerId, 'productItemId' => (int) ($legacyUnit['id'] ?? 0), 'purchaseDate' => $today, 'coverageStart' => $today, 'coverageDurationDays' => 90]);
$legacyStatus = $pdo->query('SELECT stock_status FROM product_items WHERE id = ' . (int) ($legacyUnit['id'] ?? 0))->fetchColumn();
check('Units registered on the old form work as before and stay untracked', $s === 201 && $legacyStatus === null, $s . ' ' . var_export($legacyStatus, true));
// Replacement: claim on the sold unit, approved by the manager, finalized with stock.
[$s, $b] = $pCustomer->request('POST', '/warranties/' . $warrantyA . '/claims', ['description' => 'Phase 6B: the screen flickers.']);
$claimId6 = (int) (d($b)['id'] ?? 0);
$pManager->request('POST', '/claims/' . $claimId6 . '/decision', ['decision' => 'approved', 'reason' => 'Covered fault.']);
[$s, $b] = $pStaff->request('POST', '/claims/' . $claimId6 . '/replacements', []);
$replacementId6 = (int) (d($b)['id'] ?? 0);
[$s, $b] = $pManager->request('POST', '/replacements/' . $replacementId6 . '/decision', ['decision' => 'approved', 'reason' => 'Replace from stock.']);
check('6B setup: replacement approved', $s === 200 && $replacementId6 > 0, $s . ' ' . json_encode($b));
[$s, $b] = $pStaff->request('POST', '/replacements/' . $replacementId6 . '/finalize', ['replacementProductItemId' => $unitBId]);
check('A damaged unit cannot be issued as a replacement (409 REPLACEMENT_ITEM_UNAVAILABLE)', $s === 409 && code($b) === 'REPLACEMENT_ITEM_UNAVAILABLE', $s . ' ' . code($b));
$stockUnit = (int) $pdo->query("SELECT id FROM product_items WHERE variant_id = {$variantBId} AND stock_status = 'in_stock' ORDER BY id LIMIT 1")->fetchColumn();
check('6B setup: the re-graded unit is the only one left in stock', $stockUnit === $unitCId, (string) $stockUnit);
[$s, $b] = $pStaff->request('POST', '/replacements/' . $replacementId6 . '/finalize', ['replacementProductItemId' => $stockUnit]);
check('An in-stock unit is issued as the replacement (200)', $s === 200, $s . ' ' . json_encode($b));
[$s, $b] = $pStaff->request('GET', '/inventory/units/' . $stockUnit);
check('The issued unit is marked replaced, linked to its new warranty', (d($b)['stockStatus'] ?? '') === 'replaced' && (d($b)['history'][0]['type'] ?? '') === 'replacement_issued' && (d($b)['history'][0]['warrantyId'] ?? 0) > 0, json_encode(d($b)['history'][0] ?? null));
$stock = $variantStock($variantAId);
$stockB = $variantStock($variantBId);
check('Stock after the sale and the replacement: nothing available, one sold, one damaged, one replaced', ($stock['available'] ?? -1) === 0 && ($stock['band'] ?? '') === 'out_of_stock' && ($stock['byStatus']['sold'] ?? 0) === 1 && ($stock['byStatus']['damaged'] ?? 0) === 1
    && ($stockB['available'] ?? -1) === 0 && ($stockB['byStatus']['replaced'] ?? 0) === 1, json_encode([$stock, $stockB]));
$warrantyRows = (int) $pdo->query('SELECT COUNT(*) FROM warranties WHERE product_item_id IN (' . $unitAId . ',' . $stockUnit . ')')->fetchColumn();
check('Warranty, claim and replacement records stay linked to the units', $warrantyRows === 2);

// ===========================================================================
section('Phase 6B - product images');
$upload = static fn (Client $client, int $productId, ?string $path, string $name, string $mime, array $fields = ['altEn' => 'Front and back of the test phone']): array => $client->upload('/catalog-admin/products/' . $productId . '/images', $fields, $path === null ? null : [$path, $name, $mime]);
[$s, $b] = $upload($pStaff, $productId6, $jpegPath, 'photo.jpg', 'image/jpeg');
check('Staff cannot upload images (403)', $s === 403, (string) $s);
[$s, $b] = $upload($pCustomer, $productId6, $jpegPath, 'photo.jpg', 'image/jpeg');
check('Customers cannot upload images (403)', $s === 403, (string) $s);
[$s, $b] = $pManager->upload('/catalog-admin/products/' . $productId6 . '/images', ['altEn' => 'No token'], [$jpegPath, 'photo.jpg', 'image/jpeg'], false);
check('Uploads need the CSRF token (403)', $s === 403 && code($b) === 'CSRF_TOKEN_REQUIRED', $s . ' ' . code($b));
[$s, $b] = $upload($pManager, $productId6, $jpegPath, '../../evil.php', 'image/jpeg', ['altEn' => 'Front and back of the test phone', 'altSo' => 'Hore iyo gadaal']);
$imageA = d($b);
check('Manager uploads a JPEG; it is stored re-encoded (201)', $s === 201 && in_array($imageA['mimeType'] ?? '', ['image/webp', 'image/jpeg'], true), $s . ' ' . json_encode($b));
check('The first image becomes the primary image', ($imageA['isPrimary'] ?? false) === true);
check('Large image at most 1200 px; the 1600 px photo was reduced', ($imageA['width'] ?? 0) === 1200 && ($imageA['height'] ?? 0) === 900, ($imageA['width'] ?? '?') . 'x' . ($imageA['height'] ?? '?'));
$fileA = basename((string) ($imageA['url'] ?? ''));
$thumbA = basename((string) ($imageA['thumbUrl'] ?? ''));
check('A generated file name is used, never the uploaded name', preg_match('/^[a-f0-9]{32}\.(webp|jpg)$/', $fileA) === 1 && !str_contains((string) json_encode($imageA), 'evil'), $fileA);
check('Large image and thumbnail are written to the image folder', is_file($p6ImageDir . DIRECTORY_SEPARATOR . $fileA) && is_file($p6ImageDir . DIRECTORY_SEPARATOR . $thumbA));
$thumbInfo = @getimagesize($p6ImageDir . DIRECTORY_SEPARATOR . $thumbA);
check('Thumbnail is 400 px on its longest side', is_array($thumbInfo) && max($thumbInfo[0], $thumbInfo[1]) === 400, json_encode($thumbInfo));
$stored = (string) @file_get_contents($p6ImageDir . DIRECTORY_SEPARATOR . $fileA);
check('Stored file is WebP (GD with WebP support)', ($imageA['mimeType'] ?? '') === 'image/webp' && str_starts_with($stored, 'RIFF') && substr($stored, 8, 4) === 'WEBP');
check('Image URL points at the configured image address', str_starts_with((string) ($imageA['url'] ?? ''), '/lab3/web/uploads/products/'));
check('Image upload is audited', $auditCount('catalog.image_uploaded', (int) ($imageA['id'] ?? 0)) === 1);
[$s, $b] = $upload($pAdmin, $productId6, $alphaPath, 'alpha.png', 'image/png', ['altEn' => 'Side view with transparent background']);
$imageB = d($b);
check('Administrator uploads a PNG with transparency (not primary)', $s === 201 && ($imageB['isPrimary'] ?? true) === false, $s . ' ' . json_encode($b));
[$s, $b] = $upload($pManager, $productId6, $webpPath, 'photo.webp', 'image/webp', ['altEn' => 'Back view', 'makePrimary' => '1']);
$imageC = d($b);
check('A WebP upload with makePrimary becomes the primary image', $s === 201 && ($imageC['isPrimary'] ?? false) === true, $s . ' ' . json_encode($b));
$primaries = (int) $pdo->query('SELECT COUNT(*) FROM product_images WHERE is_primary = 1 AND product_id = ' . $productId6)->fetchColumn();
check('Exactly one primary image per product', $primaries === 1, (string) $primaries);
check('The database refuses a second primary image', $dbRefused('UPDATE product_images SET is_primary = 1 WHERE product_id = ' . $productId6));
$polyglot = $fixtureFile('polyglot.png', $pngBytes(300, 300) . '<?php echo "owned"; ?>');
[$s, $b] = $upload($pManager, $productId6, $polyglot, 'shell.php.png', 'image/png', ['altEn' => 'Image with trailing script text']);
$polyFile = $p6ImageDir . DIRECTORY_SEPARATOR . basename((string) (d($b)['url'] ?? 'missing'));
check('An image with script text appended is re-encoded without it', $s === 201 && is_file($polyFile) && !str_contains((string) file_get_contents($polyFile), '<?php'), (string) $s);
$polyId = (int) (d($b)['id'] ?? 0);
foreach ([
    [$fixtureFile('script.jpg', "<?php echo 'x'; ?>\n"), 'script.jpg', 'image/jpeg', 415, 'UNSUPPORTED_IMAGE_TYPE', 'a script named .jpg'],
    [$fixtureFile('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><script>alert(1)</script></svg>'), 'vector.svg', 'image/svg+xml', 415, 'UNSUPPORTED_IMAGE_TYPE', 'an SVG file'],
    [$gifPath, 'photo.gif', 'image/gif', 415, 'UNSUPPORTED_IMAGE_TYPE', 'a GIF image'],
    [$fixtureFile('tiny.png', $pngBytes(120, 120)), 'tiny.png', 'image/png', 422, 'IMAGE_TOO_SMALL', 'an image under 200 px'],
    [$fixtureFile('wide.png', $pngBytes(9000, 210)), 'wide.png', 'image/png', 422, 'IMAGE_DIMENSIONS_TOO_LARGE', 'a side over 8000 px'],
    [$fixtureFile('area.png', $pngBytes(5000, 4000)), 'area.png', 'image/png', 422, 'IMAGE_DIMENSIONS_TOO_LARGE', 'more than 16 megapixels'],
    [$fixtureFile('noise.png', $pngBytes(1400, 1400, false, true)), 'noise.png', 'image/png', 413, 'IMAGE_TOO_LARGE', 'a file over 5 MB'],
    [$fixtureFile('truncated.png', substr($pngBytes(600, 600, false, true), 0, 5000)), 'truncated.png', 'image/png', 422, 'IMAGE_UNREADABLE', 'a truncated image'],
] as [$path, $name, $mime, $statusExpected, $codeExpected, $label]) {
    [$s, $b] = $upload($pManager, $productId6, $path, $name, $mime);
    $actual = $detail($b ?? [], 'image') ?? code($b);
    check('Upload of ' . $label . ' is refused (' . $statusExpected . ' ' . $codeExpected . ')', $s === $statusExpected && $actual === $codeExpected, $s . ' ' . $actual);
}
[$s, $b] = $upload($pManager, $productId6, null, '', '');
check('An upload without a file is refused (422)', $s === 422 && $detail($b ?? [], 'image') === 'REQUIRED', $s . ' ' . json_encode($b));
[$s, $b] = $upload($pManager, $productId6, $jpegPath, 'photo.jpg', 'image/jpeg', []);
check('An upload without a description is refused (422)', $s === 422 && $detail($b ?? [], 'altEn') === 'INVALID_VALUE', $s . ' ' . json_encode($b));
[$s, $b] = $upload($pManager, $productId6, $jpegPath, 'photo.jpg', 'image/jpeg', ['altEn' => 'Fine', 'path' => '../x']);
check('Unsupported upload fields are refused (422)', $s === 422, (string) $s);
$filesBefore = count(glob($p6ImageDir . DIRECTORY_SEPARATOR . '*') ?: []);
check('Refused uploads leave no files behind', $filesBefore === 8, (string) $filesBefore);
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/images/' . ($imageB['id'] ?? 0), ['altEn' => 'Side view on white', 'altSo' => 'Dhinac ahaan', 'sourceNote' => 'Synthetic test image']);
check('Manager edits image descriptions and the source note', $s === 200 && (d($b)['altSo'] ?? '') === 'Dhinac ahaan' && (d($b)['sourceNote'] ?? '') === 'Synthetic test image');
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/images/' . ($imageB['id'] ?? 0), ['altEn' => 'ab']);
check('An image description must say what the image shows (422)', $s === 422, (string) $s);
[$s, $b] = $pManager->request('PATCH', '/catalog-admin/images/' . ($imageB['id'] ?? 0), ['isPrimary' => false]);
check('An image cannot simply be un-made primary (422)', $s === 422, (string) $s);
$order = [(int) ($imageB['id'] ?? 0), $polyId, (int) ($imageC['id'] ?? 0), (int) ($imageA['id'] ?? 0)];
[$s, $b] = $pManager->request('PUT', '/catalog-admin/products/' . $productId6 . '/images/order', ['imageIds' => $order]);
check('Manager sets the gallery order', $s === 200 && array_column(d($b), 'id') === $order, $s . ' ' . json_encode(array_column(d($b) ?? [], 'id')));
[$s, $b] = $pManager->request('PUT', '/catalog-admin/products/' . $productId6 . '/images/order', ['imageIds' => array_slice($order, 0, 3)]);
check('The order must list every image once (422 IMAGE_SET_MISMATCH)', $s === 422 && $detail($b ?? [], 'imageIds') === 'IMAGE_SET_MISMATCH', $s . ' ' . json_encode($b));
[$s, $b] = $pStaff->request('PUT', '/catalog-admin/products/' . $productId6 . '/images/order', ['imageIds' => $order]);
check('Staff cannot reorder images (403)', $s === 403, (string) $s);
[$s, $b] = $pManager->upload('/catalog-admin/images/' . ($imageB['id'] ?? 0) . '/file', [], [$jpegPath, 'replacement.jpg', 'image/jpeg']);
$replacedName = basename((string) (d($b)['url'] ?? ''));
check('Replacing a picture keeps its description and position but writes new files', $s === 200 && (d($b)['altSo'] ?? '') === 'Dhinac ahaan' && (d($b)['sortOrder'] ?? -1) === 0 && $replacedName !== basename((string) ($imageB['url'] ?? '')), $s . ' ' . json_encode(d($b)));
check('The replaced picture\'s old files are deleted', !is_file($p6ImageDir . DIRECTORY_SEPARATOR . basename((string) ($imageB['url'] ?? 'x'))) && is_file($p6ImageDir . DIRECTORY_SEPARATOR . $replacedName));
[$s] = $pManager->request('DELETE', '/catalog-admin/images/' . ($imageC['id'] ?? 0));
$newPrimary = (int) $pdo->query('SELECT id FROM product_images WHERE is_primary = 1 AND product_id = ' . $productId6)->fetchColumn();
check('Removing the primary image promotes the first image in the order', $s === 204 && $newPrimary === (int) ($imageB['id'] ?? 0), $s . ' primary ' . $newPrimary);
check('A removed image\'s files are deleted', !is_file($p6ImageDir . DIRECTORY_SEPARATOR . basename((string) ($imageC['url'] ?? 'x'))));
check('Image changes are audited', $auditCount('catalog.image_removed', (int) ($imageC['id'] ?? 0)) === 1 && $auditCount('catalog.image_replaced', (int) ($imageB['id'] ?? 0)) === 1 && $auditCount('catalog.images_reordered', $productId6) === 1);
[$s, $b] = $pStaff->request('GET', '/catalog-admin/products/' . $productId6);
check('Staff see the gallery read-only, primary image first', $s === 200 && count(d($b)['images'] ?? []) === 3 && (d($b)['images'][0]['isPrimary'] ?? false) === true && (d($b)['permissions']['edit'] ?? true) === false);
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?q=' . urlencode('PH-6B-' . $run));
check('The catalog list carries each product\'s primary image', $s === 200 && ((d($b)[0]['primaryImage']['id'] ?? 0) === (int) ($imageB['id'] ?? -1)));
for ($i = 0; $i < 9; $i++) {
    $upload($pManager, $productId6, $pngPath, 'photo.png', 'image/png', ['altEn' => 'Gallery picture ' . ($i + 1)]);
}
[$s, $b] = $upload($pManager, $productId6, $pngPath, 'photo.png', 'image/png', ['altEn' => 'One too many']);
check('A product holds at most 12 images (409 IMAGE_LIMIT_REACHED)', $s === 409 && code($b) === 'IMAGE_LIMIT_REACHED', $s . ' ' . code($b));
check('The refused thirteenth upload left no files', count(glob($p6ImageDir . DIRECTORY_SEPARATOR . '*') ?: []) === 24, (string) count(glob($p6ImageDir . DIRECTORY_SEPARATOR . '*') ?: []));
if (!extension_loaded('gd')) {
    // A second server started without the GD flag stands for hosting where
    // GD is missing: uploads are refused clearly, nothing is stored.
    $noGdPort = $port === 18999 ? 18998 : $port + 1;
    [$noGdServer, $noGdLog] = startServer($php, $root, $db, $noGdPort, ['PRODUCT_IMAGE_DIR' => $p6ImageDir] + $serverEnv, []);
    $noGdClient = new Client('http://127.0.0.1:' . $noGdPort . '/lab3/api/v1');
    $noGdClient->login($accounts['manager']['email'], $accounts['manager']['password']);
    [$s, $b] = $upload($noGdClient, $productId6b, $jpegPath, 'photo.jpg', 'image/jpeg');
    check('Without the GD extension uploads are refused (503 IMAGE_PROCESSING_UNAVAILABLE)', $s === 503 && code($b) === 'IMAGE_PROCESSING_UNAVAILABLE', $s . ' ' . code($b));
    unset($noGdClient);
    stopServer($noGdServer);
    $p5Logs[] = $noGdLog;
} else {
    echo "  SKIP  the test process has GD loaded; the no-GD server check needs a PHP without GD\n";
}

// ===========================================================================
section('Phase 6B - archive and restore');
[$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $productId6 . '/archive');
check('Archiving a published product unpublishes and unfeatures it', $s === 200 && (d($b)['status'] ?? '') === 'archived' && (d($b)['isFeatured'] ?? true) === false, (string) $s);
check('Archiving is audited', $auditCount('catalog.product_archived', $productId6) === 1);
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?q=' . urlencode('PH-6B-' . $run));
check('Archived products are hidden from the default list', $s === 200 && !in_array($productId6, array_column(d($b), 'id'), true));
[$s, $b] = $pManager->request('GET', '/catalog-admin/products?status=archived&q=' . urlencode('PH-6B-' . $run));
check('...and shown under the archived filter', $s === 200 && in_array($productId6, array_column(d($b), 'id'), true));
[$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $productId6 . '/publish');
check('An archived product cannot be published (409 PRODUCT_ARCHIVED)', $s === 409 && code($b) === 'PRODUCT_ARCHIVED', $s . ' ' . code($b));
[$s, $b] = $upload($pManager, $productId6, $jpegPath, 'photo.jpg', 'image/jpeg');
check('An archived product\'s images cannot change (409 PRODUCT_ARCHIVED)', $s === 409 && code($b) === 'PRODUCT_ARCHIVED', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('POST', '/inventory/units', ['variantId' => $variantBId, 'imei' => $p6Imei()]);
check('An archived product cannot receive stock (409 PRODUCT_ARCHIVED)', $s === 409 && code($b) === 'PRODUCT_ARCHIVED', $s . ' ' . code($b));
[$s, $b] = $pStaff->request('GET', '/warranties/' . $warrantyA);
check('Warranties of an archived product remain available', $s === 200, (string) $s);
[$s, $b] = $pManager->request('POST', '/catalog-admin/products/' . $productId6 . '/restore');
check('Restoring returns the product as an unpublished draft', $s === 200 && (d($b)['status'] ?? '') === 'draft', (string) $s);
check('Products are never deleted (no DELETE route)', ($pManager->request('DELETE', '/catalog-admin/products/' . $productId6)[0]) === 405);

// ===========================================================================
section('Phase 6B - concurrent identifier registration is serialized');
$lockA = pdoTest($db);
$lockB = pdoTest($db);
$raceImei = $p6Imei();
$lockA->beginTransaction();
$lockA->prepare('SELECT id FROM product_items WHERE imei = :a OR secondary_imei = :b FOR UPDATE')->execute(['a' => $raceImei, 'b' => $raceImei]);
$lockB->exec('SET SESSION innodb_lock_wait_timeout = 1');
$lockB->beginTransaction();
$blocked = false;
try {
    $lockB->prepare("INSERT INTO product_items (product_id, serial_number, secondary_imei, imei) VALUES (:p, :s, :x, :y)")
        ->execute(['p' => $productId6, 's' => 'SN6B-RACE-' . $run, 'x' => $raceImei, 'y' => $p6Imei()]);
} catch (PDOException $exception) {
    $blocked = (int) ($exception->errorInfo[1] ?? 0) === 1205;
}
$lockB->rollBack();
$lockA->rollBack();
check('While one registration checks an IMEI, another cannot insert it as a second IMEI (lock wait)', $blocked);
unset($lockA, $lockB);

// ===========================================================================
section('Phase 6B - catalog seed tool (disposable test database)');
[$code, $out] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'plan', '--json']);
$dry = json_decode($out, true);
check('Seed dry run lists 47 models and writes nothing', $code === 0 && ($dry['applied'] ?? true) === false && (($dry['products']['created'] ?? 0) + ($dry['products']['reused'] ?? 0)) === 47 && (int) $pdo->query("SELECT COUNT(*) FROM products WHERE sku = 'PH-SAM-S25U'")->fetchColumn() === 0, $code . ' ' . substr($out, 0, 200));
[$s, $b] = $pStaff->request('POST', '/products', ['sku' => 'PH-IPH-13', 'brand' => 'Apple', 'model' => 'iPhone 13', 'category' => 'Smartphone']);
$reusedId = (int) (d($b)['id'] ?? 0);
$reusedUnit = d($pStaff->request('POST', '/products/' . $reusedId . '/items', ['serialNumber' => 'SN6B-IPH-' . $run])[1]);
$reusedWarranty = d($pStaff->request('POST', '/warranties', ['customerId' => $customerId, 'productItemId' => (int) ($reusedUnit['id'] ?? 0), 'purchaseDate' => $today, 'coverageStart' => $today, 'coverageDurationDays' => 365])[1]);
[$s, $b] = $pStaff->request('POST', '/products', ['sku' => 'PH-SAM-LEGACY-' . $run, 'brand' => 'Samsung', 'model' => 'Galaxy A55', 'category' => 'Smartphone']);
$byModelId = (int) (d($b)['id'] ?? 0);
[$code, $out] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'plan', '--apply', '--json']);
$first = json_decode($out, true);
check('Seed plan applies (exit 0)', $code === 0 && ($first['applied'] ?? false) === true, $code . ' ' . substr($out, 0, 300));
check('Existing products are reused by SKU and by brand and model', ($first['products']['reused'] ?? 0) === 2 && ($first['products']['created'] ?? 0) === 45, json_encode($first['products'] ?? null));
$planSkus = array_column(json_decode((string) file_get_contents($root . '/database/catalog/catalog_plan.json'), true)['products'], 'sku');
[$planPlaceholders, $planParams] = sqlPlaceholdersTest($planSkus);
$present = $pdo->prepare('SELECT COUNT(*) FROM products WHERE sku IN (' . $planPlaceholders . ')');
$present->execute($planParams);
check('45 new plan products plus the product reused by SKU are present', (int) $present->fetchColumn() === 46);
$reused = $pdo->query('SELECT brand_id, category_id, name, slug, sku, brand, model, category, is_published FROM products WHERE id = ' . $reusedId)->fetch();
check('The reused product keeps its SKU, text and warranty; it gains catalog links', $reused['sku'] === 'PH-IPH-13' && $reused['category'] === 'Smartphone' && $reused['brand_id'] !== null && $reused['category_id'] !== null && $reused['slug'] === 'apple-iphone-13' && (int) $reused['is_published'] === 0, json_encode($reused));
check('The reused product\'s warranty is unchanged', (int) $pdo->query('SELECT product_item_id FROM warranties WHERE id = ' . (int) ($reusedWarranty['id'] ?? 0))->fetchColumn() === (int) ($reusedUnit['id'] ?? -1));
check('A product matched by brand and model is reused, not duplicated', (int) $pdo->query("SELECT COUNT(*) FROM products WHERE brand = 'Samsung' AND model = 'Galaxy A55'")->fetchColumn() === 1 && $pdo->query('SELECT brand_id FROM products WHERE id = ' . $byModelId)->fetchColumn() !== null);
check('Plan products have no specifications, variants or prices', (int) $pdo->query("SELECT COUNT(*) FROM products p WHERE p.sku IN ('PH-SAM-S25U', 'LT-APL-MBA-M4') AND p.specifications IS NULL AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id)")->fetchColumn() === 2);
$planCategories = array_count_values(array_column(json_decode((string) file_get_contents($root . '/database/catalog/catalog_plan.json'), true)['products'], 'category'));
check('The plan holds 35 smartphones and 12 laptops (more phones than laptops)', ($planCategories['smartphones'] ?? 0) === 35 && ($planCategories['laptops'] ?? 0) === 12, json_encode($planCategories));
$linkedLaptops = (int) $pdo->query("SELECT COUNT(*) FROM products p JOIN catalog_categories c ON c.id = p.category_id WHERE c.slug = 'laptops' AND p.sku LIKE 'LT-%'")->fetchColumn();
check('Plan laptops are linked to the laptops category', $linkedLaptops === 12, (string) $linkedLaptops);
[$code, $out] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'plan', '--apply', '--json']);
$second = json_decode($out, true);
check('Running the plan again creates nothing', $code === 0 && ($second['products']['created'] ?? -1) === 0 && ($second['brands']['created'] ?? -1) === 0, json_encode($second));
[$code, $out] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'fixtures', '--apply', '--json']);
$fixtures = json_decode($out, true);
check('Fixture seed applies: 4 fictional products, 5 variants, 10 units', $code === 0 && ($fixtures['products']['created'] ?? 0) === 4 && ($fixtures['variants']['created'] ?? 0) === 5 && ($fixtures['units']['created'] ?? 0) === 10, $code . ' ' . json_encode($fixtures));
$published = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE sku LIKE 'FX-%' AND is_published = 1")->fetchColumn();
check('Three fixture products are published; the incomplete one stays a draft', $published === 3, (string) $published);
[$code, $out] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'fixtures', '--apply', '--json']);
$again = json_decode($out, true);
check('Running the fixtures again creates nothing', $code === 0 && ($again['units']['created'] ?? -1) === 0 && ($again['variants']['created'] ?? -1) === 0, json_encode($again));
check('Fixture units pass the identifier rules (valid check digits, no duplicates)', (int) $pdo->query("SELECT COUNT(*) FROM product_items WHERE serial_number LIKE 'FX-%' OR imei LIKE '0016060%'")->fetchColumn() === 10);
check('Every applied seed run is audited (two plan runs, two fixture runs)', $auditCount('catalog.seed_applied') === 4, (string) $auditCount('catalog.seed_applied'));
$protected = $db;
$protected['name'] = 'dammaanad_db';
[$code, , $err] = runCliTool($php, $root, $protected, ['cli/catalog_seed.php', 'plan']);
check('The seed tool refuses the protected database before connecting (exit 2)', $code === 2 && str_contains($err, 'Refusing to use the protected database'), $code . ' ' . trim($err));
$protected['name'] = 'dammaanad_test';
[$code, , $err] = runCliTool($php, $root, $protected, ['cli/catalog_seed.php', 'fixtures']);
check('...and the protected dammaanad_test as well', $code === 2 && str_contains($err, 'Refusing'), $code . ' ' . trim($err));

$restartServer();
foreach (array_slice($p5Logs, $p6LogStart) as $log) {
    $text = (string) @file_get_contents($log);
    $errors = preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $text);
    check('No PHP errors in a Phase 6B server log', $errors === 0, $errors . ' found: ' . substr((string) preg_replace('/\s+/', ' ', $text), 0, 300));
    @unlink($log);
}

/** Named placeholders for an IN list (test-side copy of sqlPlaceholders). */
function sqlPlaceholdersTest(array $values): array
{
    $names = [];
    $params = [];
    foreach (array_values($values) as $index => $value) {
        $names[] = ':v' . $index;
        $params['v' . $index] = $value;
    }
    return [implode(', ', $names), $params];
}
