<?php
declare(strict_types=1);

/*
 * Repeatable catalog seed (Lab 06 Phase 6B).
 *
 *   php cli/catalog_seed.php plan      [--apply] [--confirm-database=NAME] [--json]
 *   php cli/catalog_seed.php fixtures  [--apply] [--confirm-database=NAME] [--json]
 *   php cli/catalog_seed.php store     [--apply] [--confirm-database=NAME] [--json]
 *
 *   plan      database/catalog/catalog_plan.json: the 47 store models (names,
 *             brands, categories, SKUs) as unpublished drafts without
 *             specifications, variants or prices (those come from manufacturer
 *             sources in Phase 6C).
 *   fixtures  database/catalog/fixtures.json: a small, entirely fictional set
 *             (brand "Sample ...") with variants, demonstration prices and
 *             synthetic units, for functional tests and screenshots.
 *   store     database/catalog/store_catalog.json (Phase 6C): the same 47
 *             models with specifications from manufacturer sources, variants
 *             with DEMONSTRATION prices and store warranty periods, synthetic
 *             stock units (test-range IMEIs), published; plus the labelled demo
 *             delivery zones (migration 011) and the licensed product photos
 *             listed in database/catalog/images/manifest.json, if present.
 *
 * Without --apply nothing is written: the tool lists what it would create or
 * reuse. Running it again changes nothing that already exists: brands are
 * matched by name, products by SKU and then by brand and model (existing
 * products are reused, never duplicated, and only their empty catalog fields
 * are filled), variants by SKU and units by serial number or IMEI.
 *
 * Safety: the protected databases dammaanad_db and dammaanad_test are refused
 * unless --confirm-database repeats the exact name (the check happens before
 * connecting); a test run (APP_ENV=test) never uses them. Needs migrations 007-009. Configuration: the API's environment
 * variables (DB_NAME and the other DB_* settings).
 */

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../api/helpers/catalog.php';
require_once __DIR__ . '/../api/helpers/inventory.php';
require_once __DIR__ . '/../api/helpers/images.php';

$options = cliOptions($argv);
$set = $options['_'][0] ?? '';
if (!in_array($set, ['plan', 'fixtures', 'store'], true)) {
    cliFail('Usage: php cli/catalog_seed.php plan|fixtures|store [--apply] [--confirm-database=NAME] [--json]', 2);
}
cliGuardProtectedDatabase($options);
$apply = isset($options['apply']);
$file = dirname(__DIR__) . '/database/catalog/' . match ($set) {
    'plan' => 'catalog_plan.json',
    'store' => 'store_catalog.json',
    default => 'fixtures.json',
};
try {
    $data = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    cliFail('The seed file ' . basename($file) . ' is not valid JSON.');
}
$pdo = cliDatabase();
if (!catalogEnabled($pdo) || !variantsEnabled($pdo) || !inventoryEnabled($pdo)) {
    cliFail('Apply database migrations 007, 008 and 009 first.');
}

$report = runCatalogSeed($pdo, $set, $data, $apply);
cliOutput(['database' => DB_NAME, 'set' => $set, 'applied' => $apply] + $report, isset($options['json']));
exit(0);

/**
 * @return array{brands:array, products:array, variants:array, units:array}
 */
function runCatalogSeed(PDO $pdo, string $set, array $data, bool $apply): array
{
    $report = ['brands' => ['created' => 0, 'existing' => 0], 'products' => ['created' => 0, 'reused' => 0, 'linked' => 0],
        'variants' => ['created' => 0, 'existing' => 0], 'units' => ['created' => 0, 'existing' => 0]];
    if ($set === 'store') {
        $report['deliveryZones'] = ['created' => 0, 'existing' => 0, 'skipped' => 0];
        $report['images'] = ['created' => 0, 'existing' => 0, 'missing' => 0];
    }
    $categories = array_column($pdo->query('SELECT id, slug, name_en FROM catalog_categories')->fetchAll(), null, 'slug');
    $work = function () use ($pdo, $set, $data, $apply, $categories, &$report): void {
        $brandIds = [];
        // The product each catalog SKU resolved to (an existing product may be
        // reused by brand and model under another SKU); the photos follow it.
        $productIds = [];
        foreach ($data['products'] ?? [] as $entry) {
            $brandName = (string) $entry['brand'];
            if (!isset($brandIds[$brandName])) {
                $brandIds[$brandName] = seedBrand($pdo, $brandName, $apply, $report);
            }
            $category = $categories[$entry['category']] ?? null;
            if ($category === null) {
                throw new RuntimeException('Unknown category ' . $entry['category'] . ' for ' . $entry['sku'] . '.');
            }
            $productId = seedProduct($pdo, $entry, $brandIds[$brandName], $brandName, $category, $apply, $report);
            $productIds[(string) $entry['sku']] = $productId;
            if ($set === 'plan') {
                continue;
            }
            foreach ($entry['variants'] ?? [] as $variant) {
                $variantId = seedVariant($pdo, $productId, $variant, $apply, $report);
                foreach ($variant['units'] ?? [] as $unit) {
                    seedUnit($pdo, $productId, $variantId, $unit, $apply, $report);
                }
            }
            if ($apply && $productId !== null) {
                // Publication follows the completeness rule of the catalog screen.
                $pdo->prepare('UPDATE products SET is_featured = :featured WHERE id = :id')->execute(['featured' => !empty($entry['featured']) ? 1 : 0, 'id' => $productId]);
                if (!empty($entry['publish'])) {
                    $pdo->prepare('UPDATE products SET is_published = 1, published_at = COALESCE(published_at, UTC_TIMESTAMP())
                                   WHERE id = :id AND archived_at IS NULL AND description_en IS NOT NULL
                                     AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = products.id AND v.is_active = 1)')
                        ->execute(['id' => $productId]);
                }
            }
        }
        if ($set === 'store') {
            seedDeliveryZones($pdo, $data['deliveryZones'] ?? [], $apply, $report);
            seedProductImages($pdo, $apply, $report, $productIds);
        }
        if ($apply) {
            writeAudit($pdo, null, 'catalog.seed_applied', 'catalog', null, ['set' => $set] + $report);
        }
    };
    if ($apply) {
        runTransaction($pdo, $work);
    } else {
        $work();
    }
    return $report;
}

function seedBrand(PDO $pdo, string $name, bool $apply, array &$report): ?int
{
    $find = $pdo->prepare('SELECT id FROM brands WHERE name = :name');
    $find->execute(['name' => $name]);
    $id = $find->fetchColumn();
    if ($id !== false) {
        $report['brands']['existing']++;
        return (int) $id;
    }
    $report['brands']['created']++;
    if (!$apply) {
        return null;
    }
    $pdo->prepare('INSERT INTO brands (name, slug) VALUES (:name, :slug)')->execute(['name' => $name, 'slug' => catalogSlug($name, 100)]);
    return (int) $pdo->lastInsertId();
}

function seedProduct(PDO $pdo, array $entry, ?int $brandId, string $brandName, array $category, bool $apply, array &$report): ?int
{
    $find = $pdo->prepare('SELECT id, brand_id, category_id, name, slug FROM products WHERE sku = :sku');
    $find->execute(['sku' => $entry['sku']]);
    $existing = $find->fetch();
    if (!$existing) {
        $find = $pdo->prepare('SELECT id, brand_id, category_id, name, slug FROM products WHERE brand = :brand AND model = :model ORDER BY id LIMIT 1');
        $find->execute(['brand' => $brandName, 'model' => $entry['model']]);
        $existing = $find->fetch();
    }
    // Display name: "Samsung Galaxy A55", "Apple iPhone 13"; a model that
    // already starts with the brand ("Xiaomi 14") is not repeated.
    $name = str_starts_with(strtolower((string) $entry['model']), strtolower($brandName)) ? (string) $entry['model'] : $brandName . ' ' . $entry['model'];
    $catalogFields = [
        'description_en' => $entry['descriptionEn'] ?? null,
        'description_so' => $entry['descriptionSo'] ?? null,
        'warranty_summary_en' => $entry['warrantySummaryEn'] ?? null,
        'warranty_summary_so' => $entry['warrantySummarySo'] ?? null,
        'release_year' => $entry['releaseYear'] ?? null,
        'warranty_days' => $entry['warrantyDays'] ?? null,
        'specifications' => isset($entry['specifications']) ? normalizeSpecifications($entry['specifications']) : null,
    ];
    if ($existing) {
        $report['products']['reused']++;
        if (!$apply) {
            return (int) $existing['id'];
        }
        // A plan draft created under a short model name gets the official one
        // (only while it still carries exactly the former plan name).
        if (isset($entry['formerModel'])) {
            $formerName = $brandName . ' ' . $entry['formerModel'];
            $pdo->prepare('UPDATE products SET model = :model, name = :name WHERE id = :id AND model = :former AND (name IS NULL OR name = :former_name)')
                ->execute(['model' => $entry['model'], 'name' => $name, 'id' => $existing['id'], 'former' => $entry['formerModel'], 'former_name' => $formerName]);
        }
        // Reused product: only empty catalog fields are filled; sku, brand,
        // model, category text and description are never changed.
        $fill = [];
        if ($existing['brand_id'] === null && $brandId !== null) {
            $fill['brand_id'] = $brandId;
        }
        if ($existing['category_id'] === null) {
            $fill['category_id'] = (int) $category['id'];
        }
        if ($existing['name'] === null) {
            $fill['name'] = $name;
        }
        if ($existing['slug'] === null) {
            $fill['slug'] = freeProductSlug($pdo, $name);
        }
        foreach ($catalogFields as $column => $value) {
            if ($value !== null) {
                $fill[$column] = $value;
            }
        }
        if ($fill !== []) {
            $sets = [];
            foreach (array_keys($fill) as $column) {
                $sets[] = $column . ' = COALESCE(' . $column . ', :' . $column . ')';
            }
            $pdo->prepare('UPDATE products SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($fill + ['id' => $existing['id']]);
            $report['products']['linked']++;
        }
        return (int) $existing['id'];
    }
    $report['products']['created']++;
    if (!$apply) {
        return null;
    }
    $row = [
        'sku' => $entry['sku'], 'brand' => $brandName, 'brand_id' => $brandId, 'model' => $entry['model'], 'name' => $name,
        'slug' => freeProductSlug($pdo, $name), 'category' => $category['name_en'], 'category_id' => (int) $category['id'],
    ] + $catalogFields;
    $columns = array_keys($row);
    $pdo->prepare('INSERT INTO products (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($row);
    return (int) $pdo->lastInsertId();
}

function freeProductSlug(PDO $pdo, string $name): string
{
    $base = catalogSlug($name, 150);
    $check = $pdo->prepare('SELECT COUNT(*) FROM products WHERE slug = :slug');
    for ($suffix = 1; ; $suffix++) {
        $candidate = $suffix === 1 ? $base : $base . '-' . $suffix;
        $check->execute(['slug' => $candidate]);
        if ((int) $check->fetchColumn() === 0) {
            return $candidate;
        }
    }
}

function seedVariant(PDO $pdo, ?int $productId, array $variant, bool $apply, array &$report): ?int
{
    $find = $pdo->prepare('SELECT id FROM product_variants WHERE sku = :sku');
    $find->execute(['sku' => $variant['sku']]);
    $id = $find->fetchColumn();
    if ($id !== false) {
        $report['variants']['existing']++;
        return (int) $id;
    }
    $report['variants']['created']++;
    if (!$apply || $productId === null) {
        return null;
    }
    $list = (int) parseMoneyCents($variant['listPrice'], 'listPrice');
    $sale = parseMoneyCents($variant['salePrice'] ?? null, 'salePrice', false);
    assertValidSalePrice($list, $sale);
    $pdo->prepare(
        'INSERT INTO product_variants (product_id, sku, item_condition, ram_gb, storage_gb, processor, list_price, sale_price, price_is_demo, warranty_days, low_stock_threshold)
         VALUES (:product, :sku, :condition, :ram, :storage, :processor, :list, :sale, 1, :warranty, :threshold)'
    )->execute([
        'product' => $productId, 'sku' => $variant['sku'], 'condition' => $variant['condition'] ?? 'new',
        'ram' => $variant['ramGb'] ?? null, 'storage' => $variant['storageGb'] ?? null, 'processor' => $variant['processor'] ?? null,
        'list' => centsToDecimal($list), 'sale' => centsToDecimal($sale), 'warranty' => isset($variant['warrantyDays']) ? (int) $variant['warrantyDays'] : null,
        'threshold' => (int) ($variant['lowStockThreshold'] ?? 2),
    ]);
    return (int) $pdo->lastInsertId();
}

function seedUnit(PDO $pdo, ?int $productId, ?int $variantId, array $unit, bool $apply, array &$report): void
{
    $serial = $unit['serialNumber'] ?? null;
    $imei = $unit['imei'] ?? null;
    $secondary = $unit['secondaryImei'] ?? null;
    $find = $pdo->prepare('SELECT id FROM product_items WHERE serial_number = :serial OR imei IN (:imei_a, :imei_b) OR secondary_imei IN (:imei_c, :imei_d) LIMIT 1');
    $find->execute(['serial' => $serial ?? '', 'imei_a' => $imei ?? '', 'imei_b' => $secondary ?? '', 'imei_c' => $imei ?? '', 'imei_d' => $secondary ?? '']);
    if ($find->fetchColumn() !== false) {
        $report['units']['existing']++;
        return;
    }
    $report['units']['created']++;
    if (!$apply || $productId === null || $variantId === null) {
        return;
    }
    foreach (['imei' => $imei, 'secondaryImei' => $secondary] as $field => $value) {
        if ($value !== null) {
            assertValidImei((string) $value, $field);
        }
    }
    $pdo->prepare(
        'INSERT INTO product_items (product_id, variant_id, serial_number, imei, secondary_imei, color, stock_status, acquisition_source, status_changed_at)
         VALUES (:product, :variant, :serial, :imei, :secondary, :color, \'in_stock\', \'supplier\', UTC_TIMESTAMP())'
    )->execute(['product' => $productId, 'variant' => $variantId, 'serial' => $serial, 'imei' => $imei, 'secondary' => $secondary, 'color' => $unit['color'] ?? null]);
    recordInventoryEvent($pdo, (int) $pdo->lastInsertId(), 'received', null, 'in_stock', 'Synthetic fixture unit (catalog seed).', null);
}

/** Labelled demonstration delivery zones (matched by English name; needs migration 011). */
function seedDeliveryZones(PDO $pdo, array $zones, bool $apply, array &$report): void
{
    if (!storefrontEnabled($pdo)) {
        $report['deliveryZones']['skipped'] = count($zones);
        return;
    }
    $find = $pdo->prepare('SELECT id FROM delivery_zones WHERE name_en = :name');
    foreach ($zones as $zone) {
        $find->execute(['name' => $zone['nameEn']]);
        if ($find->fetchColumn() !== false) {
            $report['deliveryZones']['existing']++;
            continue;
        }
        $report['deliveryZones']['created']++;
        if ($apply) {
            $pdo->prepare('INSERT INTO delivery_zones (name_en, name_so, fee, is_active, is_demo, sort_order) VALUES (:en, :so, :fee, 1, 1, :sort)')
                ->execute(['en' => $zone['nameEn'], 'so' => $zone['nameSo'], 'fee' => centsToDecimal((int) parseMoneyCents($zone['fee'], 'fee', true, true)), 'sort' => (int) ($zone['sortOrder'] ?? 0)]);
        }
    }
}

/**
 * Licensed product photos (database/catalog/images/manifest.json): each entry
 * names a product SKU, the prepared WebP files and the licence credit. Files
 * are copied into the product image directory under content-derived names, so
 * a second run finds them and changes nothing. The names have the same form as
 * the upload API's (<32 hex>.webp and <32 hex>-thumb.webp), which the upload
 * folder's .htaccess serves and the catalog screen's image removal deletes.
 */
function seedProductImages(PDO $pdo, bool $apply, array &$report, array $productIds = []): void
{
    $base = dirname(__DIR__) . '/database/catalog/images';
    $manifestFile = $base . '/manifest.json';
    if (!is_file($manifestFile)) {
        return;
    }
    $manifest = json_decode((string) file_get_contents($manifestFile), true, 64, JSON_THROW_ON_ERROR);
    $product = $pdo->prepare('SELECT id FROM products WHERE sku = :sku');
    $exists = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE file_name = :file');
    $hasPrimary = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :id AND is_primary = 1');
    $nextOrder = $pdo->prepare('SELECT COALESCE(MAX(sort_order) + 1, 0) FROM product_images WHERE product_id = :id');
    foreach ($manifest['images'] ?? [] as $image) {
        $source = $base . '/' . basename((string) $image['file']);
        $thumb = $base . '/' . basename((string) $image['thumb']);
        if (!is_file($source) || !is_file($thumb)) {
            $report['images']['missing']++;
            continue;
        }
        $imageId = substr(hash_file('sha256', $source), 0, 32);
        $fileName = $imageId . '.webp';
        $thumbName = $imageId . '-thumb.webp';
        $exists->execute(['file' => $fileName]);
        if ((int) $exists->fetchColumn() > 0) {
            $report['images']['existing']++;
            continue;
        }
        $report['images']['created']++;
        if (!$apply) {
            continue;
        }
        $productId = $productIds[(string) $image['sku']] ?? null;
        if ($productId === null) {
            $product->execute(['sku' => $image['sku']]);
            $productId = $product->fetchColumn();
        }
        if ($productId === false || $productId === null) {
            throw new RuntimeException('Image manifest names an unknown product ' . $image['sku'] . '.');
        }
        $directory = productImageDirectory();
        foreach ([[$source, $fileName], [$thumb, $thumbName]] as [$from, $to]) {
            if (!is_file($directory . DIRECTORY_SEPARATOR . $to) && !copy($from, $directory . DIRECTORY_SEPARATOR . $to)) {
                throw new RuntimeException('Could not copy ' . basename($from) . ' into the product image directory.');
            }
        }
        $hasPrimary->execute(['id' => (int) $productId]);
        $nextOrder->execute(['id' => (int) $productId]);
        $size = getimagesize($source);
        $pdo->prepare(
            'INSERT INTO product_images (product_id, file_name, thumb_file_name, mime_type, width, height, byte_size, alt_en, alt_so, sort_order, is_primary, source_note)
             VALUES (:product, :file, :thumb, \'image/webp\', :width, :height, :bytes, :alt_en, :alt_so, :sort, :primary, :credit)'
        )->execute([
            'product' => (int) $productId, 'file' => $fileName, 'thumb' => $thumbName,
            'width' => (int) ($size[0] ?? 0), 'height' => (int) ($size[1] ?? 0), 'bytes' => (int) filesize($source),
            'alt_en' => mb_substr((string) $image['altEn'], 0, 200), 'alt_so' => mb_substr((string) $image['altSo'], 0, 200),
            'sort' => (int) $nextOrder->fetchColumn(), 'primary' => (int) $hasPrimary->fetchColumn() === 0 ? 1 : 0,
            'credit' => mb_substr((string) $image['credit'], 0, 255),
        ]);
    }
}
