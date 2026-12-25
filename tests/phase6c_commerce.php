<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Phase 6C-6H sections of tests/api_integration.php (included after the
 * Phase 6B files, in the same scope: Client, check(), section(), code(), d(),
 * $pdo, $base, $accounts, $restartServer, $rawPost, $capturedFor, $tokenIn,
 * $php, $root, $db).
 *
 * Public storefront and data minimisation, customer registration and email
 * confirmation, cart, wishlist and addresses, checkout with server-side
 * prices and delivery fees, reservations and their expiry, duplicate and
 * oversold orders, simulated payments, order statuses and hand-over with
 * warranty activation, the point of sale with discount approval, purchase
 * linking, returns and refunds, sales reports, store settings and delivery
 * zones, and the permissions of all four roles. Every record is synthetic.
 */

if (!isset($pdo, $base, $accounts, $restartServer, $rawPost, $capturedFor, $tokenIn)) {
    fwrite(STDERR, "Run tests/api_integration.php; this file is part of it.\n");
    exit(1);
}

$c6Env = ['REGISTRATION_MAX_PER_IP' => '14'] + (isset($p6ImageDir) ? ['PRODUCT_IMAGE_DIR' => $p6ImageDir] : []);
$restartServer($c6Env);
$c6 = strtolower(bin2hex(random_bytes(3)));
$c6Imei = static fn (): string => luhnImei('35' . str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT));
$c6Login = function (string $email, string $password) use ($base): Client {
    $client = new Client($base);
    [$s] = $client->login($email, $password);
    if ($s !== 200) {
        throw new RuntimeException('Phase 6C sign-in failed (HTTP ' . $s . ').');
    }
    return $client;
};
$c6Admin = $c6Login($accounts['admin']['email'], $accounts['admin']['password']);
$c6Manager = $c6Login($accounts['manager']['email'], $accounts['manager']['password']);
$c6Staff = $c6Login($accounts['staff']['email'], $accounts['staff']['password']);
$c6OldCustomer = $c6Login($accounts['customer']['email'], $accounts['customer']['password']);
$c6Anon = new Client($base);
$c6Detail = static function (?array $body, string $field): ?string {
    foreach ($body['error']['details'] ?? [] as $item) {
        if (($item['field'] ?? '') === $field) {
            return $item['code'] ?? null;
        }
    }
    return null;
};
$c6Key = static fn (): string => 'k' . bin2hex(random_bytes(10));
$c6Stock = static fn (int $itemId): ?string => $pdo->query('SELECT stock_status FROM product_items WHERE id = ' . $itemId)->fetchColumn() ?: null;
/** Keys that must never appear in public catalog answers. */
$c6Forbidden = ['imei', 'secondaryImei', 'serialNumber', 'serial_number', 'acquisitionCost', 'acquisition_cost', 'supplierReference', 'supplier_reference', 'notes', 'cost'];
$c6HasKey = function (mixed $data, array $keys) use (&$c6HasKey): ?string {
    if (!is_array($data)) {
        return null;
    }
    foreach ($data as $key => $value) {
        if (is_string($key) && in_array($key, $keys, true)) {
            return $key;
        }
        $found = $c6HasKey($value, $keys);
        if ($found !== null) {
            return $found;
        }
    }
    return null;
};

/* ----------------------------------------------------------- synthetic catalog */
$c6Category = static fn (string $slug): int => (int) $pdo->query('SELECT id FROM catalog_categories WHERE slug = ' . $pdo->quote($slug))->fetchColumn();
$c6BrandId = function (string $name) use ($pdo): int {
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    $pdo->prepare('INSERT IGNORE INTO brands (name, slug) VALUES (:n, :s)')->execute(['n' => $name, 's' => $slug]);
    return (int) $pdo->query('SELECT id FROM brands WHERE name = ' . $pdo->quote($name))->fetchColumn();
};
/**
 * Inserts a published product with variants and in-stock units (synthetic
 * costs and supplier references are set so the tests can prove they never leak).
 */
$c6Product = function (string $category, string $brand, string $model, array $variants, array $options = []) use ($pdo, $c6, $c6Category, $c6BrandId, $c6Imei): array {
    $brandId = $c6BrandId($brand);
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($brand . ' ' . $model . ' ' . $c6)), '-');
    $sku = 'C6-' . strtoupper(substr(md5($slug), 0, 10));
    $pdo->prepare(
        'INSERT INTO products (sku, brand, brand_id, model, name, slug, category, category_id, warranty_days, is_published, published_at, is_featured, specifications, description_en, description_so)
         VALUES (:sku, :brand, :brand_id, :model, :name, :slug, :category, :category_id, :warranty, :published, UTC_TIMESTAMP(), :featured, :specs, :den, :dso)'
    )->execute(['sku' => $sku, 'brand' => $brand, 'brand_id' => $brandId, 'model' => $model, 'name' => $brand . ' ' . $model, 'slug' => $slug, 'category' => $category,
        'category_id' => $c6Category($category), 'warranty' => array_key_exists('warrantyDays', $options) ? $options['warrantyDays'] : 365, 'published' => ($options['published'] ?? true) ? 1 : 0,
        'featured' => ($options['featured'] ?? false) ? 1 : 0, 'specs' => json_encode(['processor' => 'Synthetic test chip', 'display' => '6.1-inch test panel']),
        'den' => 'Synthetic test product.', 'dso' => 'Alaab tijaabo ah.']);
    $productId = (int) $pdo->lastInsertId();
    $result = ['id' => $productId, 'slug' => $slug, 'variants' => [], 'units' => []];
    foreach ($variants as $index => $v) {
        $pdo->prepare(
            'INSERT INTO product_variants (product_id, sku, item_condition, ram_gb, storage_gb, list_price, sale_price, warranty_days, low_stock_threshold)
             VALUES (:p, :sku, :c, :ram, :storage, :list, :sale, :w, :t)'
        )->execute(['p' => $productId, 'sku' => $sku . '-' . $index, 'c' => $v['condition'] ?? 'new', 'ram' => $v['ram'] ?? null, 'storage' => $v['storage'] ?? null,
            'list' => $v['list'], 'sale' => $v['sale'] ?? null, 'w' => $v['warranty'] ?? null, 't' => $v['threshold'] ?? 2]);
        $variantId = (int) $pdo->lastInsertId();
        $result['variants'][] = $variantId;
        $result['units'][$index] = [];
        foreach ($v['colors'] ?? [] as $color) {
            $pdo->prepare(
                "INSERT INTO product_items (product_id, variant_id, serial_number, imei, color, stock_status, acquired_on, acquisition_source, acquisition_cost, supplier_reference, notes, status_changed_at)
                 VALUES (:p, :v, :serial, :imei, :color, 'in_stock', '2026-01-10', 'supplier', '111.11', 'SUPPLIER-SECRET', 'internal note', UTC_TIMESTAMP())"
            )->execute(['p' => $productId, 'v' => $variantId, 'serial' => 'C6S-' . strtoupper(bin2hex(random_bytes(5))), 'imei' => $category === 'smartphones' ? $c6Imei() : null, 'color' => $color]);
            $result['units'][$index][] = (int) $pdo->lastInsertId();
        }
    }
    return $result;
};

$phoneA = $c6Product('smartphones', 'C6 Phones', 'Alpha', [
    ['condition' => 'new', 'ram' => 8, 'storage' => 128, 'list' => '400.00', 'sale' => '360.00', 'colors' => ['Black', 'Black', 'Blue', 'Blue', 'Blue', 'Blue']],
    ['condition' => 'used', 'ram' => 8, 'storage' => 128, 'list' => '250.00', 'colors' => ['Black']],
], ['featured' => true]);
$phoneB = $c6Product('smartphones', 'C6 Phones', 'Beta', [
    ['condition' => 'refurbished', 'ram' => 6, 'storage' => 64, 'list' => '180.00', 'warranty' => 180, 'colors' => ['Green', 'Green']],
]);
$laptopA = $c6Product('laptops', 'C6 Computers', 'Book 14', [
    ['condition' => 'new', 'ram' => 16, 'storage' => 512, 'list' => '1000.00', 'colors' => ['Silver', 'Silver', 'Silver']],
], ['featured' => true]);
$hidden = $c6Product('smartphones', 'C6 Phones', 'Unreleased', [['list' => '999.00', 'colors' => ['Grey']]], ['published' => false]);
$noWarranty = $c6Product('smartphones', 'C6 Phones', 'NoPolicy', [['list' => '99.00', 'colors' => ['Grey']]], ['warrantyDays' => null]);
[$aNew, $aUsed] = $phoneA['variants'];
$bRefurb = $phoneB['variants'][0];
$lNew = $laptopA['variants'][0];

/* ------------------------------------------------------------- delivery zones */
section('Phase 6C - store settings and delivery zones (administrator)');
[$s, $b] = $c6Anon->request('GET', '/store/settings');
check('Public store settings need no sign-in', $s === 200 && d($b)['storeName'] === 'Dammaanad Electronics', (string) $s);
check('Unknown business facts are not invented (phone, WhatsApp, address unset)', d($b)['phone'] === null && d($b)['whatsapp'] === null && d($b)['addressEn'] === null);
check('Store pickup is free; demo payments are labelled as such', d($b)['pickupFee'] === '0.00' && d($b)['demoPayments'] === true && d($b)['paymentMethods'] === ['evc_plus', 'zaad', 'edahab', 'pay_at_store']);
check('The built-in delivery note uses the owner\'s pickup wording in both languages', str_starts_with((string) d($b)['deliveryNoteEn'], 'Store pickup — Free.') && str_starts_with((string) d($b)['deliveryNoteSo'], 'Dukaanka kasoo qaado — Free.'));
[$s, $b] = $c6Staff->request('POST', '/admin/delivery-zones', ['nameEn' => 'C6 Zone', 'nameSo' => 'Aag C6', 'fee' => '3.00']);
check('Staff cannot create delivery zones', $s === 403, (string) $s);
[$s, $b] = $c6Manager->request('POST', '/admin/delivery-zones', ['nameEn' => 'C6 Zone', 'nameSo' => 'Aag C6', 'fee' => '3.00']);
check('Managers cannot create delivery zones (administrator setting)', $s === 403, (string) $s);
[$s, $b] = $c6Admin->request('POST', '/admin/delivery-zones', ['nameEn' => 'C6 Zone North ' . $c6, 'nameSo' => 'Aagga Waqooyi ' . $c6, 'fee' => '3.50', 'isDemo' => true]);
$zoneNorth = (int) (d($b)['id'] ?? 0);
check('Administrator creates a demo delivery zone', $s === 201 && d($b)['fee'] === '3.50' && d($b)['isDemo'] === true, (string) $s);
[$s, $b] = $c6Admin->request('POST', '/admin/delivery-zones', ['nameEn' => 'C6 Zone North ' . $c6, 'nameSo' => 'X', 'fee' => '1.00']);
check('Duplicate zone names are refused', $s === 409, (string) $s);
[$s, $b] = $c6Admin->request('POST', '/admin/delivery-zones', ['nameEn' => 'C6 Far ' . $c6, 'nameSo' => 'Fog', 'fee' => '1000.01']);
check('A fee above 1000.00 is refused', $s === 422, (string) $s);
[$s, $b] = $c6Admin->request('POST', '/admin/delivery-zones', ['nameEn' => 'C6 Zone South ' . $c6, 'nameSo' => 'Aagga Koonfur ' . $c6, 'fee' => '5.00']);
$zoneSouth = (int) (d($b)['id'] ?? 0);
[$s, $b] = $c6Admin->request('PATCH', '/admin/delivery-zones/' . $zoneSouth, ['isActive' => false]);
check('A zone can be deactivated', $s === 200 && d($b)['isActive'] === false, (string) $s);
[$s, $b] = $c6Admin->request('PATCH', '/admin/delivery-zones/' . $zoneSouth, ['nameEn' => 'C6 Zone North ' . $c6]);
check('Renaming a zone to a name in use is refused like a new duplicate (409 DUPLICATE_ZONE)', $s === 409 && code($b) === 'DUPLICATE_ZONE', $s . ' ' . code($b));
[$s, $b] = $c6Admin->request('PATCH', '/admin/delivery-zones/' . $zoneSouth, ['nameEn' => 'C6 Zone South ' . $c6, 'fee' => '5.00']);
check('Saving a zone under its own name is still allowed', $s === 200, $s . ' ' . code($b));
[$s, $b] = $c6Manager->request('GET', '/admin/delivery-zones');
check('Managers can read delivery zones', $s === 200 && count(d($b)) >= 2, (string) $s);
[$s, $b] = $c6Anon->request('GET', '/store/settings');
$publicZones = array_column(d($b)['deliveryZones'] ?? [], 'id');
check('Only active zones are offered publicly', in_array($zoneNorth, $publicZones, true) && !in_array($zoneSouth, $publicZones, true));

[$s, $b] = $c6Manager->request('GET', '/admin/store-settings');
check('Store settings are administrator-only', $s === 403, (string) $s);
[$s, $b] = $c6Admin->request('PUT', '/admin/store-settings', ['settings' => ['store_whatsapp' => 'not a number']]);
check('An invalid WhatsApp number is refused', $s === 422 && $c6Detail($b, 'settings.store_whatsapp') === 'INVALID_PHONE', (string) $s);
[$s, $b] = $c6Admin->request('PUT', '/admin/store-settings', ['settings' => ['store_owner_secret' => 'x']]);
check('Unknown settings are refused', $s === 422, (string) $s);
[$s, $b] = $c6Admin->request('PUT', '/admin/store-settings', ['settings' => ['store_whatsapp' => '+252 00 000 0000', 'opening_hours_en' => 'DEMO hours']]);
check('Administrator saves a clearly labelled demo setting', $s === 200, (string) $s);
[$s, $b] = $c6Anon->request('GET', '/catalog/products/' . $phoneA['slug']);
check('The WhatsApp enquiry link appears once a number is configured', str_starts_with((string) (d($b)['whatsappUrl'] ?? ''), 'https://wa.me/252000000000?text='), (string) (d($b)['whatsappUrl'] ?? 'none'));
// RC3: a number WhatsApp cannot open (local, without the country code) gives no link instead of a broken one.
[$s, $b] = $c6Admin->request('PUT', '/admin/store-settings', ['settings' => ['store_whatsapp' => '0610000000']]);
[$s2, $b2] = $c6Anon->request('GET', '/catalog/products/' . $phoneA['slug']);
check('RC3: a local WhatsApp number without country code is kept but gives no WhatsApp link', $s === 200 && $s2 === 200 && array_key_exists('whatsappUrl', d($b2) ?? []) && d($b2)['whatsappUrl'] === null, $s . ' ' . $s2 . ' ' . (string) (d($b2)['whatsappUrl'] ?? 'none'));
[$s, $b] = $c6Admin->request('PUT', '/admin/store-settings', ['settings' => ['store_whatsapp' => null, 'opening_hours_en' => null]]);
[$s, $b] = $c6Anon->request('GET', '/catalog/products/' . $phoneA['slug']);
check('Clearing the number removes the WhatsApp link (null restores the default)', $s === 200 && d($b)['whatsappUrl'] === null);

/* --------------------------------------------------------------- storefront */
section('Phase 6C - public storefront, filters and data minimisation');
[$s, $b] = $c6Anon->request('GET', '/catalog/home');
$featuredIds = array_column(d($b)['featuredSmartphones'] ?? [], 'id');
check('Home lists featured smartphones and laptops', $s === 200 && in_array($phoneA['id'], $featuredIds, true) && in_array($laptopA['id'], array_column(d($b)['featuredLaptops'], 'id'), true), (string) $s);
check('Home lists offers (sale prices) and brands', in_array($phoneA['id'], array_column(d($b)['offers'], 'id'), true) && in_array('c6-phones', array_column(d($b)['brands'], 'slug'), true));
check('Home answer has no internal inventory fields', $c6HasKey($b, $c6Forbidden) === null, (string) $c6HasKey($b, $c6Forbidden));
[$s, $b] = $c6Anon->request('GET', '/catalog/products?brand=c6-phones&perPage=48');
$ids = array_column(d($b) ?? [], 'id');
check('Brand filter', $s === 200 && in_array($phoneA['id'], $ids, true) && in_array($phoneB['id'], $ids, true) && !in_array($laptopA['id'], $ids, true), (string) $s);
check('Unpublished products are never listed', !in_array($hidden['id'], $ids, true));
$cardA = array_values(array_filter(d($b), static fn (array $c): bool => $c['id'] === $phoneA['id']))[0] ?? [];
check('Card shows the lowest price, the original price and the discount', ($cardA['priceFrom'] ?? null) === '250.00' && ($cardA['maxDiscountPercent'] ?? null) === 10, json_encode([$cardA['priceFrom'] ?? null, $cardA['maxDiscountPercent'] ?? null]));
check('Card stock is a band, never a count', ($cardA['stockBand'] ?? null) === 'in_stock' && !array_key_exists('available', $cardA));
[$s, $b] = $c6Anon->request('GET', '/catalog/products?brand=c6-phones&condition=refurbished');
check('Condition filter', $s === 200 && array_column(d($b), 'id') === [$phoneB['id']], json_encode(array_column(d($b) ?? [], 'id')));
[$s, $b] = $c6Anon->request('GET', '/catalog/products?brand=c6-phones,c6-computers&ram=16');
check('RAM filter', $s === 200 && array_column(d($b), 'id') === [$laptopA['id']], json_encode(array_column(d($b) ?? [], 'id')));
[$s, $b] = $c6Anon->request('GET', '/catalog/products?brand=c6-phones&storage=64');
check('Storage filter', $s === 200 && array_column(d($b), 'id') === [$phoneB['id']]);
[$s, $b] = $c6Anon->request('GET', '/catalog/products?brand=c6-phones,c6-computers&minPrice=300&maxPrice=999');
check('Price range filter uses the selling price', $s === 200 && array_column(d($b), 'id') === [$phoneA['id']], json_encode(array_column(d($b) ?? [], 'id')));
[$s, $b] = $c6Anon->request('GET', '/catalog/products?brand=c6-phones&warranty=365');
check('Warranty filter (variant warranty overrides the product period)', $s === 200 && !in_array($phoneB['id'], array_column(d($b), 'id'), true) && in_array($phoneA['id'], array_column(d($b), 'id'), true));
[$s, $b] = $c6Anon->request('GET', '/catalog/products?q=' . rawurlencode('Book 14 ' . $c6));
check('Search', $s === 200, (string) $s);
[$s, $b] = $c6Anon->request('GET', '/catalog/products?q=Book%2014&brand=c6-computers');
check('Search by model name', $s === 200 && array_column(d($b), 'id') === [$laptopA['id']]);
[$s, $b] = $c6Anon->request('GET', '/catalog/products?brand=c6-phones,c6-computers&sort=price_desc');
check('Sorting by price (highest first)', $s === 200 && (d($b)[0]['id'] ?? 0) === $laptopA['id']);
[$s, $b] = $c6Anon->request('GET', '/catalog/products?brand=c6-phones,c6-computers&sort=price_asc&perPage=1&page=2');
check('Pagination', $s === 200 && count(d($b)) === 1 && ($b['meta']['total'] ?? 0) >= 4 && ($b['meta']['pages'] ?? 0) >= 4, json_encode($b['meta'] ?? null));
check('Listing returns facets for the filter panel', isset($b['meta']['facets']['brands'], $b['meta']['facets']['ram'], $b['meta']['facets']['priceMax']));
foreach (['sort=cheapest', 'perPage=500', 'condition=broken', 'ram=abc', 'minPrice=-1', 'category=../x'] as $bad) {
    [$s] = $c6Anon->request('GET', '/catalog/products?' . $bad);
    check('Invalid listing parameter is refused: ' . $bad, $s === 422, (string) $s);
}
[$s, $b] = $c6Anon->request('GET', '/catalog/products/' . $phoneA['slug']);
check('Product page by slug', $s === 200 && d($b)['id'] === $phoneA['id'] && count(d($b)['variants']) === 2, (string) $s);
$variantNew = array_values(array_filter(d($b)['variants'], static fn (array $v): bool => $v['id'] === $aNew))[0];
check('Variant shows original and selling price with the discount', $variantNew['listPrice'] === '400.00' && $variantNew['price'] === '360.00' && $variantNew['discountPercent'] === 10);
check('Variant colours come with a stock band each', array_column($variantNew['colors'], 'name') === ['Black', 'Blue'] && $variantNew['colors'][0]['stockBand'] === 'low_stock' && $variantNew['colors'][1]['stockBand'] === 'in_stock', json_encode($variantNew['colors']));
check('Product page exposes no IMEI, serial, cost, supplier or note', $c6HasKey($b, $c6Forbidden) === null && !str_contains(json_encode($b), 'SUPPLIER-SECRET') && !str_contains(json_encode($b), '111.11'), (string) $c6HasKey($b, $c6Forbidden));
check('Specifications are public', (d($b)['specifications']['processor'] ?? '') === 'Synthetic test chip');
[$s] = $c6Anon->request('GET', '/catalog/products/' . $hidden['slug']);
check('An unpublished product page is 404', $s === 404, (string) $s);
[$s] = $c6Anon->request('GET', '/catalog/products/no-such-product-' . $c6);
check('An unknown product page is 404', $s === 404, (string) $s);

section('Phase 6E - quotes: server prices, stock and delivery fees');
[$s, $b] = $rawPost('/catalog/quote', json_encode(['lines' => [['variantId' => $aNew, 'quantity' => 2, 'price' => '1.00']]]), 'application/json');
check('Quote uses the database price, not the browser\'s', $s === 200 && d($b)['subtotal'] === '720.00' && d($b)['total'] === '720.00' && d($b)['lines'][0]['priceChanged'] === true, json_encode(d($b)['subtotal'] ?? null));
[$s, $b] = $rawPost('/catalog/quote', json_encode(['lines' => [['variantId' => $aNew, 'quantity' => 2]], 'fulfilment' => 'delivery', 'deliveryZoneId' => $zoneNorth]), 'application/json');
check('Delivery adds the zone fee', $s === 200 && d($b)['deliveryFee'] === '3.50' && d($b)['total'] === '723.50', json_encode(d($b)['total'] ?? null));
[$s, $b] = $rawPost('/catalog/quote', json_encode(['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'fulfilment' => 'delivery', 'deliveryZoneId' => $zoneSouth]), 'application/json');
check('An inactive zone is refused, never treated as free', $s === 422 && $c6Detail($b, 'deliveryZoneId') === 'DELIVERY_ZONE_UNKNOWN', (string) $s);
[$s, $b] = $rawPost('/catalog/quote', json_encode(['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'fulfilment' => 'delivery', 'deliveryZoneId' => 999999]), 'application/json');
check('An unknown zone is refused', $s === 422 && $c6Detail($b, 'deliveryZoneId') === 'DELIVERY_ZONE_UNKNOWN', (string) $s);
[$s, $b] = $rawPost('/catalog/quote', json_encode(['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'fulfilment' => 'delivery']), 'application/json');
check('Delivery without a zone is not orderable', $s === 200 && d($b)['orderable'] === false && in_array('DELIVERY_ZONE_REQUIRED', array_column(d($b)['issues'], 'code'), true));
[$s, $b] = $rawPost('/catalog/quote', json_encode(['lines' => [['variantId' => $aUsed, 'quantity' => 3]]]), 'application/json');
check('Insufficient stock is reported with what can be bought', $s === 200 && d($b)['orderable'] === false && d($b)['lines'][0]['availableQuantity'] === 1, json_encode(d($b)['lines'][0] ?? null));
[$s, $b] = $rawPost('/catalog/quote', json_encode(['lines' => [['variantId' => $hidden['variants'][0], 'quantity' => 1], ['variantId' => $noWarranty['variants'][0], 'quantity' => 1]]]), 'application/json');
check('Unpublished products and products without a warranty period cannot be bought', $s === 200 && d($b)['orderable'] === false && array_column(d($b)['issues'], 'code') === ['UNAVAILABLE', 'WARRANTY_POLICY_MISSING'], json_encode(d($b)['issues'] ?? null));
[$s, $b] = $rawPost('/catalog/quote', json_encode(['lines' => [['variantId' => $aNew, 'quantity' => 11]]]), 'application/json');
check('Quantity is capped at 10 per line', $s === 422, (string) $s);
[$s, $b] = $rawPost('/catalog/quote', json_encode(['lines' => [['variantId' => $aNew, 'quantity' => 1, 'unitPrice' => '1.00']]]), 'application/json');
check('Unknown line fields (such as a unit price) are refused', $s === 422, (string) $s);
[$s] = $rawPost('/catalog/quote', 'lines=1', 'application/x-www-form-urlencoded');
check('Quote accepts JSON only (no cross-site form posts)', $s === 415, (string) $s);

/* --------------------------------------------------------------- registration */
section('Phase 6D - customer registration and email confirmation');
$register = function (array $body) use ($rawPost, $base): array {
    $answer = $rawPost('/auth/register', json_encode($body), 'application/json');
    (new Client($base))->request('GET', '/health'); // waits for the email work after the answer
    return $answer;
};
$password = 'Store-' . bin2hex(random_bytes(4)) . '!9';
$emailA = 'c6.alice.' . $c6 . '@integration.example.test';
$valid = ['fullName' => 'Alice Synthetic', 'email' => $emailA, 'phone' => '+252 61 000 0001', 'password' => $password, 'passwordConfirm' => $password, 'language' => 'so'];
[$s, $b] = $register(['password' => $password, 'passwordConfirm' => 'different'] + $valid);
check('Password confirmation must match', $s === 422 && $c6Detail($b, 'passwordConfirm') === 'PASSWORD_MISMATCH', (string) $s);
[$s, $b] = $register(['phone' => '12'] + $valid);
check('Phone number is validated', $s === 422 && $c6Detail($b, 'phone') === 'INVALID_PHONE', (string) $s);
[$s, $b] = $register(['password' => 'short', 'passwordConfirm' => 'short'] + $valid);
check('The password policy applies', $s === 422 && $c6Detail($b, 'password') !== null, (string) $s);
[$s, $b] = $register($valid + ['role' => 'administrator']);
check('A role cannot be chosen at registration', $s === 422 && code($b) === 'VALIDATION_FAILED', (string) $s);
[$s, $b] = $register($valid + ['roleId' => 1]);
check('A role id cannot be chosen at registration', $s === 422, (string) $s);
[$s, $b] = $register($valid);
check('Registration is accepted (202)', $s === 202 && d($b)['accepted'] === true, (string) $s);
$alice = $pdo->query('SELECT u.id, u.email_verified_at, u.preferred_language, u.self_registered_at, r.name AS role, c.id AS customer_id, c.phone FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN customers c ON c.user_id = u.id WHERE u.email = ' . $pdo->quote($emailA))->fetch();
check('Public registration creates a customer account and record only', ($alice['role'] ?? null) === 'customer' && (int) $alice['customer_id'] > 0 && $alice['phone'] === '+252 61 000 0001', json_encode($alice));
check('The new account is unconfirmed and keeps the chosen language', $alice['email_verified_at'] === null && $alice['preferred_language'] === 'so' && $alice['self_registered_at'] !== null);
$mails = $capturedFor($emailA);
$verifyToken = $mails === [] ? null : $tokenIn(end($mails));
check('A confirmation email was captured (Somali, link with the token in the fragment)', count($mails) === 1 && $verifyToken !== null && str_contains($mails[0]['html'], 'Xaqiiji'), count($mails) . ' mail(s)');
check('RC2: the confirmation email greets without the typed name and has no display name (registration cannot send chosen text to another address)', $mails !== []
    && !str_contains($mails[0]['html'] . $mails[0]['eml'], (string) $valid['fullName']) && str_contains($mails[0]['html'], 'Salaan,') && preg_match('/^To: <' . preg_quote($emailA, '/') . '>\r?$/mi', $mails[0]['eml']) === 1);
check('Only the hash of the confirmation token is stored', (int) $pdo->query('SELECT COUNT(*) FROM email_verification_tokens WHERE token_hash = ' . $pdo->quote(hash('sha256', (string) $verifyToken)))->fetchColumn() === 1
    && (int) $pdo->query('SELECT COUNT(*) FROM email_verification_tokens WHERE token_hash = ' . $pdo->quote((string) $verifyToken))->fetchColumn() === 0);
[$s, $b] = $register($valid);
check('Registering a known email gives the same answer (no account enumeration)', $s === 202 && d($b)['accepted'] === true, (string) $s);
check('No second account is created', (int) $pdo->query('SELECT COUNT(*) FROM users WHERE email = ' . $pdo->quote($emailA))->fetchColumn() === 1);
$mails = $capturedFor($emailA);
check('The owner of the known address gets a notice instead', count($mails) === 2 && str_contains($mails[1]['eml'] . $mails[1]['html'], 'Akoon'), count($mails) . ' mail(s)');
[$s, $b] = $register(['email' => strtoupper($emailA)] + $valid);
check('Email addresses are compared case-insensitively', $s === 202 && (int) $pdo->query('SELECT COUNT(*) FROM users WHERE LOWER(email) = ' . $pdo->quote($emailA))->fetchColumn() === 1);
$aliceClient = $c6Login($emailA, $password);
[$s, $b] = $aliceClient->request('GET', '/me');
check('The unconfirmed customer can sign in and sees emailVerified=false', $s === 200 && d($b)['role'] === 'customer' && d($b)['emailVerified'] === false, (string) $s);
[$s, $b] = $rawPost('/auth/verify-email', json_encode(['token' => str_repeat('A', 43)]), 'application/json');
check('An unknown confirmation token is refused (410)', $s === 410 && code($b) === 'VERIFICATION_LINK_INVALID', (string) $s);
[$s, $b] = $rawPost('/auth/verify-email', json_encode(['token' => $verifyToken]), 'application/json');
check('The confirmation link confirms the email', $s === 200 && d($b)['emailVerified'] === true, (string) $s);
[$s, $b] = $rawPost('/auth/verify-email', json_encode(['token' => $verifyToken]), 'application/json');
check('A confirmation link works only once', $s === 410, (string) $s);
[$s, $b] = $aliceClient->request('GET', '/me');
check('The profile now reports a confirmed email', d($b)['emailVerified'] === true);
[$s, $b] = $aliceClient->request('POST', '/me/email-verification', []);
check('A confirmed account cannot request another link', $s === 409 && code($b) === 'ALREADY_VERIFIED', (string) $s);

$emailB = 'c6.bob.' . $c6 . '@integration.example.test';
[$s] = $register(['fullName' => 'Bob Synthetic', 'email' => $emailB, 'phone' => '0610000002'] + $valid);
$bobClient = $c6Login($emailB, $password);
[$s, $b] = $bobClient->request('POST', '/me/email-verification', []);
check('An unconfirmed customer can request a new link', $s === 202 && d($b)['sent'] === true, (string) $s);
$bobMails = $capturedFor($emailB);
check('The new link replaces the old one', count($bobMails) === 2 && (int) $pdo->query("SELECT COUNT(*) FROM email_verification_tokens t JOIN users u ON u.id = t.user_id WHERE u.email = " . $pdo->quote($emailB) . ' AND t.used_at IS NULL AND t.invalidated_at IS NULL')->fetchColumn() === 1);
[$s] = $c6Staff->request('POST', '/me/email-verification', []);
check('Staff accounts have no customer email confirmation', $s === 403, (string) $s);

/* --------------------------------------------------------------- cart etc. */
section('Phase 6E - server cart, guest cart merge, wishlist and addresses');
[$s, $b] = $aliceClient->request('POST', '/me/cart/merge', ['lines' => [['variantId' => $aNew, 'color' => 'Blue', 'quantity' => 1], ['variantId' => $hidden['variants'][0], 'quantity' => 1]]]);
check('A guest cart is merged after sign-in (unavailable products skipped)', $s === 200 && count(d($b)['lines']) === 1 && d($b)['skippedUnavailable'] === 1, (string) $s);
[$s, $b] = $aliceClient->request('POST', '/me/cart/items', ['variantId' => $aNew, 'color' => 'Blue', 'quantity' => 1]);
check('Adding the same line again adds the quantities', $s === 200 && d($b)['lines'][0]['quantity'] === 2 && d($b)['subtotal'] === '720.00', json_encode(d($b)['lines'][0]['quantity'] ?? null));
$cartItem = (int) (d($b)['lines'][0]['cartItemId'] ?? 0);
[$s, $b] = $aliceClient->request('PATCH', '/me/cart/items/' . $cartItem, ['quantity' => 11]);
check('Cart quantity is capped', $s === 422, (string) $s);
[$s, $b] = $bobClient->request('PATCH', '/me/cart/items/' . $cartItem, ['quantity' => 1]);
check('Another customer cannot change this cart line (404)', $s === 404, (string) $s);
[$s, $b] = $aliceClient->request('GET', '/me/cart');
check('The cart line is unchanged after the refused change', d($b)['lines'][0]['quantity'] === 2);
[$s, $b] = $aliceClient->request('DELETE', '/me/cart/items/' . $cartItem);
check('A cart line can be removed', $s === 200 && d($b)['lines'] === [], (string) $s);
[$s] = $c6Staff->request('GET', '/me/cart');
check('Staff have no shopping cart', $s === 403, (string) $s);
[$s] = $c6Anon->request('GET', '/me/cart');
check('The server cart needs sign-in', $s === 401, (string) $s);

[$s, $b] = $aliceClient->request('PUT', '/me/wishlist/' . $phoneB['id'], []);
check('Wishlist: add', $s === 200 && d($b)['saved'] === true, (string) $s);
[$s, $b] = $aliceClient->request('PUT', '/me/wishlist/' . $hidden['id'], []);
check('Wishlist: an unpublished product cannot be saved', $s === 404, (string) $s);
[$s, $b] = $aliceClient->request('POST', '/me/wishlist/merge', ['productIds' => [$laptopA['id'], $phoneB['id'], $hidden['id']]]);
check('Wishlist: a guest list is merged without duplicates', $s === 200 && d($b)['added'] === 1, json_encode(d($b) ?? null));
[$s, $b] = $aliceClient->request('GET', '/me/wishlist');
check('Wishlist: list', $s === 200 && count(d($b)) === 2);
[$s] = $aliceClient->request('DELETE', '/me/wishlist/' . $laptopA['id']);
check('Wishlist: remove', $s === 204, (string) $s);

[$s, $b] = $aliceClient->request('POST', '/me/addresses', ['recipientName' => 'Alice', 'phone' => '+252610000001', 'addressLine' => 'Synthetic street 1', 'deliveryZoneId' => $zoneNorth, 'isDefault' => true]);
$addressA = (int) (d($b)['id'] ?? 0);
check('Address: create with a delivery zone', $s === 201 && d($b)['deliveryZoneId'] === $zoneNorth && d($b)['isDefault'] === true, (string) $s);
[$s, $b] = $aliceClient->request('POST', '/me/addresses', ['recipientName' => 'Alice', 'phone' => '+252610000001', 'addressLine' => 'Synthetic street 2', 'deliveryZoneId' => $zoneSouth]);
check('Address: an inactive zone is refused', $s === 422, (string) $s);
[$s, $b] = $bobClient->request('PATCH', '/me/addresses/' . $addressA, ['label' => 'mine']);
check('Address: another customer cannot change it (404)', $s === 404, (string) $s);
[$s, $b] = $aliceClient->request('GET', '/me/addresses');
check('Address: list', $s === 200 && count(d($b)) === 1);

/* --------------------------------------------------------------- checkout */
section('Phase 6E/6F - checkout, reservations, duplicates and overselling');
[$s, $b] = $bobClient->request('POST', '/orders', ['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'fulfilment' => 'pickup', 'paymentMethod' => 'evc_plus', 'expectedTotal' => '360.00', 'idempotencyKey' => $c6Key()]);
check('An unconfirmed customer cannot place an order', $s === 403 && code($b) === 'EMAIL_NOT_VERIFIED', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders', ['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'fulfilment' => 'pickup', 'paymentMethod' => 'evc_plus', 'expectedTotal' => '360.00', 'idempotencyKey' => $c6Key()]);
check('Staff cannot use the online checkout', $s === 403, (string) $s);
$checkout = static fn (Client $client, array $body): array => $client->request('POST', '/orders', $body + ['fulfilment' => 'pickup', 'paymentMethod' => 'evc_plus']);
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'expectedTotal' => '360.00']);
check('An idempotency key is required', $s === 422 && $c6Detail($b, 'idempotencyKey') === 'REQUIRED', (string) $s);
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'expectedTotal' => '300.00', 'idempotencyKey' => $c6Key()]);
check('A total that differs from the server\'s is refused (409 PRICE_CHANGED)', $s === 409 && code($b) === 'PRICE_CHANGED', (string) $s);
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'expectedTotal' => '360.00', 'idempotencyKey' => $c6Key(), 'total' => '1.00']);
check('A client total or price field is refused', $s === 422, (string) $s);
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'expectedTotal' => '360.00', 'idempotencyKey' => $c6Key(), 'pin' => '1234']);
check('A payment PIN is never accepted (422 CREDENTIALS_NOT_ACCEPTED)', $s === 422 && $c6Detail($b, 'pin') === 'CREDENTIALS_NOT_ACCEPTED', (string) $s);
[$s, $b] = $aliceClient->request('POST', '/orders', ['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'fulfilment' => 'delivery', 'deliveryZoneId' => $zoneNorth, 'addressId' => $addressA, 'paymentMethod' => 'pay_at_store', 'expectedTotal' => '363.50', 'idempotencyKey' => $c6Key()]);
check('Pay at Store is for pickup only', $s === 422 && $c6Detail($b, 'paymentMethod') === 'PAYMENT_METHOD_NOT_ALLOWED', (string) $s);
[$s, $b] = $aliceClient->request('POST', '/orders', ['lines' => [['variantId' => $aNew, 'quantity' => 1]], 'fulfilment' => 'delivery', 'deliveryZoneId' => $zoneSouth, 'addressId' => $addressA, 'paymentMethod' => 'zaad', 'expectedTotal' => '365.00', 'idempotencyKey' => $c6Key()]);
check('Checkout refuses an inactive delivery zone', $s === 422 && $c6Detail($b, 'deliveryZoneId') === 'DELIVERY_ZONE_UNKNOWN', (string) $s);

$keyDelivery = $c6Key();
$deliveryBody = ['lines' => [['variantId' => $aNew, 'color' => 'Blue', 'quantity' => 2]], 'fulfilment' => 'delivery', 'deliveryZoneId' => $zoneNorth, 'addressId' => $addressA, 'paymentMethod' => 'zaad', 'expectedTotal' => '723.50', 'idempotencyKey' => $keyDelivery];
[$s, $b] = $aliceClient->request('POST', '/orders', $deliveryBody);
$orderDelivery = d($b);
check('Delivery order placed with the server total (720.00 + 3.50)', $s === 201 && ($orderDelivery['total'] ?? '') === '723.50' && $orderDelivery['deliveryFee'] === '3.50' && $orderDelivery['status'] === 'pending', $s . ' ' . json_encode(d($b)['total'] ?? code($b)));
check('Order number format and reservation deadline', preg_match('/^DE-\d{6}-\d{5}$/', (string) ($orderDelivery['orderNumber'] ?? '')) === 1 && $orderDelivery['reservedUntil'] !== null);
$deliveryUnits = array_column($orderDelivery['items'][0]['units'] ?? [], 'id');
$reservedItems = array_map('intval', $pdo->query('SELECT product_item_id FROM order_item_units WHERE id IN (' . implode(',', $deliveryUnits ?: [0]) . ')')->fetchAll(PDO::FETCH_COLUMN));
check('Two blue units were reserved in inventory', count($reservedItems) === 2 && array_map($c6Stock, $reservedItems) === ['reserved', 'reserved']
    && (int) $pdo->query("SELECT COUNT(*) FROM product_items WHERE id IN (" . implode(',', $reservedItems ?: [0]) . ") AND color = 'Blue'")->fetchColumn() === 2);
check('Reservation is recorded in the inventory history', (int) $pdo->query("SELECT COUNT(*) FROM inventory_events WHERE event_type = 'order_reserved' AND product_item_id IN (" . implode(',', $reservedItems ?: [0]) . ')')->fetchColumn() === 2);
$firstUnit = $orderDelivery['items'][0]['units'][0] ?? [];
check('The customer does not see unit identifiers before hand-over', array_key_exists('imei', $firstUnit) && $firstUnit['imei'] === null && array_key_exists('serialNumber', $firstUnit) && $firstUnit['serialNumber'] === null, json_encode($firstUnit));
check('Order keeps a copy of the customer and catalog details', ($orderDelivery['customer']['name'] ?? '') === 'Alice Synthetic' && $orderDelivery['items'][0]['listPrice'] === '400.00' && $orderDelivery['items'][0]['unitPrice'] === '360.00' && $orderDelivery['items'][0]['warrantyDays'] === 365);
[$s, $b] = $aliceClient->request('POST', '/orders', $deliveryBody);
check('Repeating the request with the same key returns the same order (no duplicate)', $s === 200 && d($b)['id'] === $orderDelivery['id'] && ($b['meta']['duplicate'] ?? false) === true, (string) $s);
check('No extra units were reserved by the repeat', (int) $pdo->query("SELECT COUNT(*) FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id WHERE i.order_id = " . (int) $orderDelivery['id'])->fetchColumn() === 2);
[$s, $b] = $bobClient->request('GET', '/orders/' . $orderDelivery['id']);
check('Another customer cannot see the order (404)', $s === 404, (string) $s);

// Database-level guard: a unit cannot be in two active allocations.
$guard = false;
try {
    $pdo->prepare("INSERT INTO order_item_units (order_item_id, product_item_id, status, unit_price) VALUES (:i, :p, 'reserved', '1.00')")
        ->execute(['i' => (int) $orderDelivery['items'][0]['id'], 'p' => $reservedItems[0]]);
} catch (PDOException $exception) {
    $guard = (int) ($exception->errorInfo[1] ?? 0) === 1062;
}
check('The database refuses a second active allocation of the same unit (unique key)', $guard);
// Reservations take turns on the variant row: a second transaction waits for the first.
$p1 = pdoTest($db);
$p2 = pdoTest($db);
$p2->exec('SET SESSION innodb_lock_wait_timeout = 1');
$p1->beginTransaction();
$p1->query('SELECT id FROM product_variants WHERE id = ' . $aNew . ' FOR UPDATE')->fetchAll();
$waited = false;
try {
    $p2->beginTransaction();
    $p2->query('SELECT id FROM product_variants WHERE id = ' . $aNew . ' FOR UPDATE')->fetchAll();
} catch (PDOException $exception) {
    $waited = (int) ($exception->errorInfo[1] ?? 0) === 1205;
}
$p1->rollBack();
if ($p2->inTransaction()) {
    $p2->rollBack();
}
unset($p1, $p2);
check('Concurrent checkouts for the same configuration are serialised (variant row lock)', $waited);

[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $aUsed, 'quantity' => 1]], 'expectedTotal' => '250.00', 'idempotencyKey' => $c6Key()]);
$orderUsed = d($b);
check('Buy Now with explicit lines (last used unit)', $s === 201, (string) $s);
[$s, $b] = $checkout($bobClient, ['lines' => [['variantId' => $aUsed, 'quantity' => 1]], 'expectedTotal' => '250.00', 'idempotencyKey' => $c6Key()]);
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $aUsed, 'quantity' => 1]], 'expectedTotal' => '250.00', 'idempotencyKey' => $c6Key()]);
check('The last unit cannot be sold twice (409 CART_NOT_ORDERABLE)', $s === 409 && code($b) === 'CART_NOT_ORDERABLE', (string) $s);
[$s, $b] = $c6Anon->request('GET', '/catalog/products/' . $phoneA['slug']);
$usedVariant = array_values(array_filter(d($b)['variants'], static fn (array $v): bool => $v['id'] === $aUsed))[0];
check('Reserved units are no longer offered (out of stock)', $usedVariant['stockBand'] === 'out_of_stock');
check('No unit is ever negative or double-booked', (int) $pdo->query("SELECT COUNT(*) FROM (SELECT product_item_id FROM order_item_units WHERE status IN ('reserved', 'sold') GROUP BY product_item_id HAVING COUNT(*) > 1) x")->fetchColumn() === 0);

[$s, $b] = $aliceClient->request('POST', '/me/cart/items', ['variantId' => $bRefurb, 'quantity' => 1]);
[$s, $b] = $checkout($aliceClient, ['paymentMethod' => 'pay_at_store', 'expectedTotal' => '180.00', 'idempotencyKey' => $c6Key()]);
$orderStore = d($b);
check('Checkout from the server cart (Pay at Store, pickup)', $s === 201 && $orderStore['paymentMethod'] === 'pay_at_store' && $orderStore['total'] === '180.00', (string) $s);
[$s, $b] = $aliceClient->request('GET', '/me/cart');
check('The ordered cart is emptied', d($b)['lines'] === []);
[$s, $b] = $aliceClient->request('POST', '/orders/' . (int) $orderStore['id'] . '/payments', ['method' => 'evc_plus', 'scenario' => 'success', 'idempotencyKey' => $c6Key()]);
$storeOrderPay = $orderStore['actions']['pay'] ?? null;
check('A Pay at Store order is not paid online by the customer (409 PAY_AT_STORE) and no payment is offered', $s === 409 && code($b) === 'PAY_AT_STORE' && $storeOrderPay === false
    && (int) $pdo->query('SELECT COUNT(*) FROM demo_payments WHERE order_id = ' . (int) $orderStore['id'])->fetchColumn() === 0, $s . ' ' . code($b));

/* --------------------------------------------------------------- payments */
section('Phase 6F - simulated payments');
$orderId = (int) $orderDelivery['id'];
$pay = static fn (Client $client, int $id, array $body): array => $client->request('POST', '/orders/' . $id . '/payments', $body + ['idempotencyKey' => 'k' . bin2hex(random_bytes(8))]);
[$s, $b] = $pay($aliceClient, $orderId, ['method' => 'zaad', 'scenario' => 'success', 'otp' => '000000']);
check('An OTP is never accepted', $s === 422 && $c6Detail($b, 'otp') === 'CREDENTIALS_NOT_ACCEPTED', (string) $s);
[$s, $b] = $pay($aliceClient, $orderId, ['method' => 'zaad', 'scenario' => 'success', 'cardNumber' => '4111']);
check('Card details are never accepted', $s === 422, (string) $s);
[$s, $b] = $pay($aliceClient, $orderId, ['method' => 'pay_at_store', 'scenario' => 'success']);
check('Customers cannot record Pay at Store themselves', $s === 403, (string) $s);
[$s, $b] = $pay($bobClient, $orderId, ['method' => 'zaad', 'scenario' => 'success']);
check('Another customer cannot pay this order (404)', $s === 404, (string) $s);
[$s, $b] = $pay($c6Admin, $orderId, ['method' => 'zaad', 'scenario' => 'success']);
check('Administrators cannot record payments (read-only)', $s === 403, (string) $s);
[$s, $b] = $pay($aliceClient, $orderId, ['method' => 'zaad', 'scenario' => 'failure']);
check('Failed payment: recorded as failed, order stays unpaid', $s === 201 && d($b)['payment']['status'] === 'failed' && d($b)['order']['paymentStatus'] === 'unpaid', (string) $s);
[$s, $b] = $pay($aliceClient, $orderId, ['method' => 'zaad', 'scenario' => 'cancelled']);
check('Cancelled payment: recorded, order stays unpaid', $s === 201 && d($b)['payment']['status'] === 'cancelled' && d($b)['order']['paymentStatus'] === 'unpaid', (string) $s);
[$s, $b] = $pay($aliceClient, $orderId, ['method' => 'zaad', 'scenario' => 'pending']);
$pendingPayment = (int) (d($b)['payment']['id'] ?? 0);
check('Pending payment: recorded as pending', $s === 201 && d($b)['payment']['status'] === 'pending' && d($b)['payment']['simulated'] === true, (string) $s);
[$s, $b] = $pay($aliceClient, $orderId, ['method' => 'evc_plus', 'scenario' => 'success']);
check('A second payment while one is pending is refused', $s === 409 && code($b) === 'PAYMENT_PENDING', (string) $s);
[$s, $b] = $bobClient->request('POST', '/demo-payments/' . $pendingPayment . '/resolve', ['outcome' => 'success']);
check('Another customer cannot settle the payment (404)', $s === 404, (string) $s);
[$s, $b] = $aliceClient->request('POST', '/demo-payments/' . $pendingPayment . '/resolve', ['outcome' => 'success']);
check('Settling the pending payment marks the order paid and confirmed', $s === 200 && d($b)['paymentStatus'] === 'paid' && d($b)['status'] === 'confirmed' && d($b)['reservedUntil'] === null, (string) $s);
[$s, $b] = $aliceClient->request('POST', '/demo-payments/' . $pendingPayment . '/resolve', ['outcome' => 'success']);
check('A settled payment cannot be settled again', $s === 409 && code($b) === 'PAYMENT_NOT_PENDING', (string) $s);
// Regression: the order owner was passed as a nested list, so every customer
// order notice went to "user 0" and was dropped with a PHP warning.
$aliceOrderNotices = (string) $pdo->query("SELECT GROUP_CONCAT(DISTINCT type ORDER BY type) FROM notifications WHERE user_id = " . (int) $alice['id'] . " AND entity_type = 'order' AND entity_id = " . $orderId)->fetchColumn();
check('The customer is notified about their own order (placed and paid)', str_contains($aliceOrderNotices, 'order.placed') && str_contains($aliceOrderNotices, 'order.paid'), $aliceOrderNotices);
$repeatKey = $c6Key();
[$s, $b] = $aliceClient->request('POST', '/orders/' . $orderId . '/payments', ['method' => 'evc_plus', 'scenario' => 'success', 'idempotencyKey' => $repeatKey]);
check('A paid order cannot be paid again', $s === 409 && code($b) === 'ALREADY_PAID', (string) $s);
[$s, $b] = $pay($aliceClient, (int) $orderUsed['id'], ['method' => 'edahab', 'scenario' => 'success', 'idempotencyKey' => 'dup-key-' . $c6]);
[$s2, $b2] = $pay($aliceClient, (int) $orderUsed['id'], ['method' => 'edahab', 'scenario' => 'success', 'idempotencyKey' => 'dup-key-' . $c6]);
check('A duplicate submission returns the first payment (idempotent)', $s === 201 && $s2 === 200 && d($b)['payment']['id'] === d($b2)['payment']['id'] && ($b2['meta']['duplicate'] ?? false) === true, $s . '/' . $s2);
check('Exactly one successful payment exists for the order', (int) $pdo->query("SELECT COUNT(*) FROM demo_payments WHERE order_id = " . (int) $orderUsed['id'] . " AND status = 'succeeded'")->fetchColumn() === 1);
$dbGuard = false;
try {
    $pdo->prepare("INSERT INTO demo_payments (order_id, method, scenario, status, amount, reference, idempotency_key, is_simulated, created_by) VALUES (:o, 'zaad', 'success', 'succeeded', '1.00', :r, :k, 1, :u)")
        ->execute(['o' => (int) $orderUsed['id'], 'r' => 'DEMO-X-' . $c6, 'k' => 'second-' . $c6, 'u' => $accounts['staff']['id'] ?? 1]);
} catch (PDOException $exception) {
    $dbGuard = (int) ($exception->errorInfo[1] ?? 0) === 1062;
}
check('The database allows only one successful payment per order', $dbGuard);
$simGuard = false;
try {
    $pdo->prepare("INSERT INTO demo_payments (order_id, method, scenario, status, amount, reference, idempotency_key, is_simulated, created_by) VALUES (:o, 'zaad', 'failure', 'failed', '1.00', :r, :k, 0, :u)")
        ->execute(['o' => (int) $orderUsed['id'], 'r' => 'DEMO-Y-' . $c6, 'k' => 'real-' . $c6, 'u' => $accounts['staff']['id'] ?? 1]);
} catch (PDOException $exception) {
    $simGuard = in_array((int) ($exception->errorInfo[1] ?? 0), [4025, 3819], true);
}
check('The database refuses any payment row that is not simulated (CHECK)', $simGuard);
$audits = $pdo->query("SELECT details FROM audit_logs WHERE action LIKE 'payment.%' ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_COLUMN);
check('Payment audit rows hold no credentials', !str_contains(implode(' ', $audits), '0000') && !str_contains(implode(' ', $audits), '4111'));

/* --------------------------------------------------------------- statuses and hand-over */
section('Phase 6F/6G - order statuses, hand-over and warranty activation');
[$s, $b] = $aliceClient->request('POST', '/orders/' . $orderId . '/status', ['status' => 'preparing']);
check('Customers cannot change order status', $s === 403, (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/status', ['status' => 'completed']);
check('Skipping to completed is refused (hand-over required)', $s === 409 && code($b) === 'INVALID_TRANSITION', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/status', ['status' => 'preparing']);
check('Staff: confirmed -> preparing', $s === 200 && d($b)['status'] === 'preparing', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/status', ['status' => 'ready_for_pickup']);
check('A delivery order cannot become ready for pickup', $s === 409, (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/handover', ['confirmHandover' => true]);
check('Hand-over before dispatch is refused', $s === 409 && code($b) === 'INVALID_STATE', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/status', ['status' => 'out_for_delivery']);
check('Staff: preparing -> out for delivery (paid)', $s === 200 && d($b)['status'] === 'out_for_delivery', (string) $s);
[$s, $b] = $aliceClient->request('POST', '/orders/' . $orderId . '/cancel', []);
check('The customer cannot cancel once the order is on its way', $s === 409, (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/handover', []);
check('Hand-over must be confirmed explicitly', $s === 422 && $c6Detail($b, 'confirmHandover') === 'CONFIRMATION_REQUIRED', (string) $s);
[$s, $b] = $c6Admin->request('POST', '/orders/' . $orderId . '/handover', ['confirmHandover' => true]);
check('Administrators cannot hand over (read-only)', $s === 403, (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/handover', ['confirmHandover' => true, 'unitIds' => [$deliveryUnits[0]]]);
check('Partial hand-over: one unit, the order stays out for delivery', $s === 200 && d($b)['remainingUnits'] === 1 && d($b)['order']['status'] === 'out_for_delivery' && count(d($b)['warranties']) === 1, (string) $s);
$firstWarranty = d($b)['warranties'][0] ?? [];
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/handover', ['confirmHandover' => true, 'unitIds' => [$deliveryUnits[0]]]);
check('A unit cannot be handed over twice', $s === 422 && $c6Detail($b, 'unitIds') === 'UNIT_NOT_PENDING', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/handover', ['confirmHandover' => true]);
check('Remaining unit handed over: the order is delivered', $s === 200 && d($b)['remainingUnits'] === 0 && d($b)['order']['status'] === 'delivered', (string) $s);
$w = $pdo->query('SELECT * FROM warranties WHERE id = ' . (int) ($firstWarranty['id'] ?? 0))->fetch();
$today = $pdo->query('SELECT 1')->fetchColumn() ? (new DateTimeImmutable('now', new DateTimeZone('Africa/Mogadishu')))->format('Y-m-d') : '';
check('Warranty starts on the hand-over business date (Africa/Mogadishu)', ($w['coverage_start'] ?? '') === $today && ($w['handover_date'] ?? '') === $today, json_encode([$w['coverage_start'] ?? null, $today]));
check('Warranty keeps the sale details (price paid, discount, terms, receipt)', ($w['sale_price'] ?? '') === '360.00' && $w['sale_discount'] === '40.00' && $w['receipt_reference'] === $orderDelivery['orderNumber'] && $w['terms_en'] !== null && $w['order_item_unit_id'] !== null);
check('Warranty length comes from the order line (365 days)', (int) ($w['coverage_duration_days'] ?? 0) === 365);
check('Sold units are recorded as sold', array_map($c6Stock, $reservedItems) === ['sold', 'sold']);
check('One warranty per handed-over unit', (int) $pdo->query('SELECT COUNT(*) FROM warranties WHERE order_item_unit_id IN (' . implode(',', $deliveryUnits) . ')')->fetchColumn() === 2);
// The public QR check itself is covered earlier (its per-address limit is used up by now):
// here the QR given at hand-over must be the warranty's own, stored only as a hash.
$qrToken = (string) ($firstWarranty['qr']['opaqueToken'] ?? '');
check('The QR code given at hand-over belongs to the new warranty (only its hash is stored)', strlen($qrToken) === 64 && hash('sha256', $qrToken) === ($w['qr_token_hash'] ?? '') && str_contains((string) ($firstWarranty['qr']['verificationUrl'] ?? ''), $qrToken));
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/status', ['status' => 'completed']);
check('Staff: delivered -> completed', $s === 200 && d($b)['status'] === 'completed', (string) $s);
[$s, $b] = $aliceClient->request('GET', '/orders/' . $orderId);
check('After hand-over the customer sees the device identifiers', ($b['data']['items'][0]['units'][0]['imei'] ?? null) !== null);
[$s, $b] = $aliceClient->request('GET', '/me/devices');
$device = array_values(array_filter(d($b) ?? [], static fn (array $dv): bool => $dv['warrantyId'] === (int) ($firstWarranty['id'] ?? 0)))[0] ?? [];
check('My devices: the purchased device with its warranty progress', $s === 200 && ($device['status'] ?? '') === 'active' && $device['remainingDays'] === 365 && $device['percentRemaining'] === 100 && $device['pricePaid'] === '360.00', json_encode($device));
check('My devices: progress is calculated from the dates', ($b['meta']['today'] ?? '') === $today && $device['totalDays'] === 365 && $device['elapsedDays'] === 0);
[$s, $b] = $bobClient->request('GET', '/me/devices');
check('Another customer does not see these devices', $s === 200 && d($b) === []);

// Pay at Store pickup: staff confirm, prepare, get ready, take the payment, hand over.
$storeOrderId = (int) $orderStore['id'];
[$s, $b] = $c6Staff->request('POST', '/orders/' . $storeOrderId . '/status', ['status' => 'confirmed']);
check('Staff confirm a Pay at Store order before payment', $s === 200 && d($b)['status'] === 'confirmed', (string) $s);
$c6Staff->request('POST', '/orders/' . $storeOrderId . '/status', ['status' => 'preparing']);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $storeOrderId . '/status', ['status' => 'ready_for_pickup']);
check('Pickup order ready for pickup', $s === 200 && d($b)['status'] === 'ready_for_pickup', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $storeOrderId . '/handover', ['confirmHandover' => true]);
check('No hand-over and no warranty without payment', $s === 409 && code($b) === 'PAYMENT_REQUIRED' && (int) $pdo->query('SELECT COUNT(*) FROM warranties w JOIN order_item_units u ON u.id = w.order_item_unit_id JOIN order_items i ON i.id = u.order_item_id WHERE i.order_id = ' . $storeOrderId)->fetchColumn() === 0, (string) $s);
[$s, $b] = $pay($c6Staff, $storeOrderId, ['method' => 'pay_at_store', 'scenario' => 'success']);
check('Staff record the Pay at Store payment at the counter', $s === 201 && d($b)['order']['paymentStatus'] === 'paid', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $storeOrderId . '/handover', ['confirmHandover' => true]);
check('Pickup hand-over completes the order and starts the warranty (refurbished: 180 days)', $s === 200 && d($b)['order']['status'] === 'completed' && (int) $pdo->query('SELECT coverage_duration_days FROM warranties WHERE id = ' . (int) (d($b)['warranties'][0]['id'] ?? 0))->fetchColumn() === 180, (string) $s);

/* --------------------------------------------------------------- cancellations and expiry */
section('Phase 6F - cancellation, simulated refunds and reservation expiry');
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $lNew, 'quantity' => 1]], 'expectedTotal' => '1000.00', 'idempotencyKey' => $c6Key()]);
$cancelMe = d($b);
$cancelItem = (int) $pdo->query('SELECT product_item_id FROM order_item_units WHERE id = ' . (int) $cancelMe['items'][0]['units'][0]['id'])->fetchColumn();
[$s, $b] = $aliceClient->request('POST', '/orders/' . $cancelMe['id'] . '/cancel', ['reason' => 'Changed my mind']);
check('Customer cancels a pending order; the unit is released', $s === 200 && d($b)['status'] === 'cancelled' && $c6Stock($cancelItem) === 'in_stock', (string) $s);
[$s, $b] = $pay($aliceClient, (int) $cancelMe['id'], ['method' => 'zaad', 'scenario' => 'success']);
check('A cancelled order cannot be paid', $s === 409, (string) $s);
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $lNew, 'quantity' => 1]], 'expectedTotal' => '1000.00', 'idempotencyKey' => $c6Key()]);
$paidCancel = d($b);
$pay($aliceClient, (int) $paidCancel['id'], ['method' => 'evc_plus', 'scenario' => 'success']);
[$s, $b] = $c6Manager->request('GET', '/orders/' . $paidCancel['id']);
$openRefundOffered = d($b)['actions']['refund'] ?? null;
[$s, $b] = $c6Manager->request('POST', '/orders/' . $paidCancel['id'] . '/refunds', ['reason' => 'Goodwill (test)', 'idempotencyKey' => $c6Key()]);
check('An open paid order is refunded by cancelling it, not directly (409 CANCEL_TO_REFUND)', $s === 409 && code($b) === 'CANCEL_TO_REFUND' && $openRefundOffered === false
    && $pdo->query('SELECT payment_status FROM orders WHERE id = ' . (int) $paidCancel['id'])->fetchColumn() === 'paid', $s . ' ' . code($b));
[$s, $b] = $aliceClient->request('POST', '/orders/' . $paidCancel['id'] . '/cancel', []);
check('Cancelling a paid, not yet prepared order refunds it in full (simulated)', $s === 200 && d($b)['status'] === 'cancelled' && d($b)['paymentStatus'] === 'refunded' && (d($b)['refunds'][0]['amount'] ?? '') === '1000.00' && d($b)['refunds'][0]['simulated'] === true, (string) $s);
// Payments, cancellations and refunds reach the customer even when they made the change themselves (their receipts).
$paidCancelNotices = (string) $pdo->query("SELECT GROUP_CONCAT(DISTINCT type ORDER BY type) FROM notifications WHERE user_id = " . (int) $alice['id'] . " AND entity_type = 'order' AND entity_id = " . (int) $paidCancel['id'])->fetchColumn();
check('The customer who paid and then cancelled is told about the payment, the cancellation and the refund', $paidCancelNotices === 'order.cancelled,order.paid,order.placed,order.refunded', $paidCancelNotices);
$staffSelfNotices = (int) $pdo->query("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id = n.user_id JOIN roles r ON r.id = u.role_id WHERE r.name IN ('staff', 'manager') AND n.entity_type = 'order' AND n.entity_id = " . (int) $paidCancel['id'] . " AND n.type IN ('order.paid', 'order.cancelled')")->fetchColumn();
check('Store staff are told about the customer\'s payment and cancellation', $staffSelfNotices > 0, (string) $staffSelfNotices);
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $lNew, 'quantity' => 1]], 'expectedTotal' => '1000.00', 'idempotencyKey' => $c6Key()]);
$staffCancel = d($b);
$pay($aliceClient, (int) $staffCancel['id'], ['method' => 'evc_plus', 'scenario' => 'success']);
$c6Staff->request('POST', '/orders/' . $staffCancel['id'] . '/status', ['status' => 'preparing']);
[$s, $b] = $aliceClient->request('POST', '/orders/' . $staffCancel['id'] . '/cancel', []);
check('The customer cannot cancel an order being prepared', $s === 409, (string) $s);
[, $staffView] = $c6Staff->request('GET', '/orders/' . $staffCancel['id']);
[, $managerView] = $c6Manager->request('GET', '/orders/' . $staffCancel['id']);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $staffCancel['id'] . '/cancel', ['reason' => 'Out of stock']);
check('Staff cannot cancel a paid order (manager only)', $s === 403 && code($b) === 'MANAGER_REQUIRED', (string) $s);
check('The cancel action is offered to the manager only for a paid order', (d($staffView)['actions']['cancel'] ?? null) === false && (d($managerView)['actions']['cancel'] ?? null) === true);
[$s, $b] = $c6Manager->request('POST', '/orders/' . $staffCancel['id'] . '/cancel', ['reason' => 'Damaged in store']);
check('A manager cancels and refunds a paid order', $s === 200 && d($b)['paymentStatus'] === 'refunded', (string) $s);

[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $lNew, 'quantity' => 1]], 'expectedTotal' => '1000.00', 'idempotencyKey' => $c6Key()]);
$expiring = d($b);
$expItem = (int) $pdo->query('SELECT product_item_id FROM order_item_units WHERE id = ' . (int) $expiring['items'][0]['units'][0]['id'])->fetchColumn();
$pdo->exec('UPDATE orders SET reserved_until = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ' . (int) $expiring['id']);
[$s, $b] = $aliceClient->request('GET', '/orders/' . $expiring['id']);
check('An expired unpaid reservation is cancelled when orders are read (no scheduled task needed)', $s === 200 && d($b)['status'] === 'cancelled' && d($b)['cancelReason'] === 'reservation_expired', (string) $s);
check('Its unit is back in stock and the release is in the history', $c6Stock($expItem) === 'in_stock' && (int) $pdo->query("SELECT COUNT(*) FROM inventory_events WHERE event_type = 'order_released' AND product_item_id = " . $expItem)->fetchColumn() >= 1);
[$s, $b] = $pay($aliceClient, (int) $expiring['id'], ['method' => 'zaad', 'scenario' => 'success']);
check('An expired order cannot be paid (409 RESERVATION_EXPIRED)', $s === 409 && code($b) === 'RESERVATION_EXPIRED', (string) $s);
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $lNew, 'quantity' => 1]], 'expectedTotal' => '1000.00', 'idempotencyKey' => $c6Key()]);
$cliOrder = d($b);
$pdo->exec('UPDATE orders SET reserved_until = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id = ' . (int) $cliOrder['id']);
[$code, $out] = runCliTool($php, $root, $db, ['cli/orders.php', 'expire', '--dry-run', '--json']);
$dry = json_decode($out, true);
check('CLI dry run reports the due reservation without changing it', $code === 0 && ($dry['due'] ?? 0) >= 1 && $pdo->query('SELECT status FROM orders WHERE id = ' . (int) $cliOrder['id'])->fetchColumn() === 'pending', substr($out, 0, 200));
[$code, $out] = runCliTool($php, $root, $db, ['cli/orders.php', 'expire', '--json']);
check('CLI expiry cancels it and releases the unit', $code === 0 && (json_decode($out, true)['expired'] ?? 0) >= 1 && $pdo->query('SELECT status FROM orders WHERE id = ' . (int) $cliOrder['id'])->fetchColumn() === 'cancelled', substr($out, 0, 200));
[$code, $out] = runCliTool($php, $root, $db, ['cli/orders.php', 'expire', '--json']);
check('Running the expiry again changes nothing', $code === 0 && (json_decode($out, true)['expired'] ?? -1) === 0, substr($out, 0, 200));
$protectedOrdersDb = $db;
$protectedOrdersDb['name'] = 'dammaanad_db';
[$code, , $err] = runCliTool($php, $root, $protectedOrdersDb, ['cli/orders.php', 'expire', '--dry-run', '--json']);
$refusedDb = $code === 2 && str_contains($err, 'Refusing to use the protected database');
$protectedOrdersDb['name'] = 'dammaanad_test';
[$code, , $err] = runCliTool($php, $root, $protectedOrdersDb, ['cli/orders.php', 'expire', '--json']);
check('The order expiry tool refuses the protected databases before connecting, also for a dry run', $refusedDb && $code === 2 && str_contains($err, 'Refusing'), $code . ' ' . trim($err));

// RC2: nor with large or paid orders: at most MAX_OPEN_ONLINE_UNITS (10) devices in online orders that
// are not handed over yet, paid or not (simulated payments cost nothing).
$ordersBefore = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $aNew, 'quantity' => 10], ['variantId' => $lNew, 'quantity' => 1]], 'expectedTotal' => '4600.00', 'idempotencyKey' => $c6Key()]);
check('One customer may hold at most 10 devices in online orders not yet handed over (409 TOO_MANY_UNITS_HELD), nothing is reserved', $s === 409 && code($b) === 'TOO_MANY_UNITS_HELD'
    && (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === $ordersBefore, $s . ' ' . code($b));

// One customer cannot hold the stock with endless unpaid orders (MAX_OPEN_UNPAID_ORDERS, 3 by default).
$aliceOpen = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM orders o JOIN customers c ON c.id = o.customer_id WHERE c.user_id = " . (int) $alice['id']
    . " AND o.channel = 'online' AND o.payment_status = 'unpaid' AND o.status IN ('pending', 'confirmed', 'preparing', 'ready_for_pickup', 'out_for_delivery')")->fetchColumn();
$heldOrders = [];
$placedAll = $aliceOpen() === 0;
for ($i = 0; $i < 3; $i++) {
    [$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $lNew, 'quantity' => 1]], 'expectedTotal' => '1000.00', 'idempotencyKey' => $c6Key()]);
    $placedAll = $placedAll && $s === 201;
    $heldOrders[] = (int) (d($b)['id'] ?? 0);
}
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $lNew, 'quantity' => 1]], 'expectedTotal' => '1000.00', 'idempotencyKey' => $c6Key()]);
check('A customer may hold three unpaid orders; the fourth is refused (409 TOO_MANY_OPEN_ORDERS)', $placedAll && $s === 409 && code($b) === 'TOO_MANY_OPEN_ORDERS' && $aliceOpen() === 3, $s . ' ' . code($b) . ' open=' . $aliceOpen());

// A pending payment that can no longer succeed is cancelled, and that cancellation is kept although the request is refused.
[$s, $b] = $pay($aliceClient, $heldOrders[0], ['method' => 'zaad', 'scenario' => 'pending']);
$stalePayment = (int) (d($b)['payment']['id'] ?? 0);
$pdo->exec("UPDATE orders SET status = 'cancelled' WHERE id = " . $heldOrders[0]);
[$s, $b] = $aliceClient->request('POST', '/demo-payments/' . $stalePayment . '/resolve', ['outcome' => 'success']);
check('Settling a payment for an order that can no longer be paid is refused and the payment stays cancelled', $s === 409 && code($b) === 'INVALID_STATE'
    && $pdo->query('SELECT status FROM demo_payments WHERE id = ' . $stalePayment)->fetchColumn() === 'cancelled'
    && $pdo->query("SELECT payment_status FROM orders WHERE id = " . $heldOrders[0])->fetchColumn() === 'unpaid', $s . ' ' . code($b));
$pdo->exec("UPDATE orders SET status = 'pending' WHERE id = " . $heldOrders[0]);
$released = true;
foreach ($heldOrders as $heldId) {
    [$s] = $aliceClient->request('POST', '/orders/' . $heldId . '/cancel', []);
    $released = $released && $s === 200;
}
check('The held orders are cancelled and their units are back in stock', $released && $aliceOpen() === 0
    && (int) $pdo->query("SELECT COUNT(*) FROM product_items WHERE variant_id = {$lNew} AND stock_status = 'in_stock'")->fetchColumn() === 3);
[$s, $b] = $bobClient->request('POST', '/demo-payments/999999999/resolve', ['outcome' => 'success']);
$missingMessage = $b['error']['message'] ?? '';
[$s2, $b2] = $bobClient->request('POST', '/demo-payments/' . $stalePayment . '/resolve', ['outcome' => 'success']);
check('A payment of someone else\'s order looks exactly like a payment that does not exist', $s === 404 && $s2 === 404 && $missingMessage === ($b2['error']['message'] ?? null), json_encode([$missingMessage, $b2['error']['message'] ?? null]));

/* --------------------------------------------------------------- point of sale */
section('Phase 6G - point of sale, discount approval, receipt and purchase linking');
$walkInEmail = 'c6.walkin.' . $c6 . '@integration.example.test';
[$s, $b] = $c6Staff->request('POST', '/customers', ['fullName' => 'Walk-in Synthetic', 'phone' => '+252610000009', 'email' => $walkInEmail]);
$walkIn = (int) (d($b)['id'] ?? 0);
check('Staff register a walk-in customer', $s === 201 && $walkIn > 0, (string) $s);
[$s, $b] = $c6Staff->request('GET', '/pos/units?q=35');
check('Unit search needs at least 4 characters', $s === 422, (string) $s);
$blueImei = (string) $pdo->query("SELECT imei FROM product_items WHERE variant_id = {$aNew} AND stock_status = 'in_stock' AND color = 'Blue' LIMIT 1")->fetchColumn();
$blueId = (int) $pdo->query('SELECT id FROM product_items WHERE imei = ' . $pdo->quote($blueImei))->fetchColumn();
[$s, $b] = $c6Staff->request('GET', '/pos/units?q=' . substr($blueImei, 0, 10));
check('Staff find a unit by IMEI with its catalog price', $s === 200 && (d($b)[0]['productItemId'] ?? 0) === $blueId && d($b)[0]['price'] === '360.00' && d($b)[0]['sellable'] === true, (string) $s);
[$s, $b] = $aliceClient->request('GET', '/pos/units?q=' . substr($blueImei, 0, 10));
check('Customers cannot use the point of sale', $s === 403, (string) $s);
[$s, $b] = $c6Staff->request('POST', '/pos/sales', ['customerId' => $walkIn, 'items' => [['productItemId' => $blueId, 'unitPrice' => '1.00']], 'idempotencyKey' => $c6Key()]);
check('The point of sale accepts no price (no price override)', $s === 422, (string) $s);
[$s, $b] = $c6Staff->request('POST', '/pos/sales', ['customerId' => $walkIn, 'items' => [['productItemId' => $reservedItems[0]]], 'idempotencyKey' => $c6Key()]);
check('A sold unit cannot be sold again', $s === 409 && code($b) === 'UNIT_NOT_AVAILABLE', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/pos/sales', ['customerId' => $walkIn, 'items' => [['productItemId' => $blueId, 'discount' => '360.00']], 'idempotencyKey' => $c6Key()]);
check('A discount cannot reach the price', $s === 422 && $c6Detail($b, 'items') === 'DISCOUNT_TOO_LARGE', (string) $s);
$saleKey = $c6Key();
[$s, $b] = $c6Staff->request('POST', '/pos/sales', ['customerId' => $walkIn, 'items' => [['productItemId' => $blueId, 'discount' => '18.00']], 'idempotencyKey' => $saleKey]);
$sale5 = d($b);
check('Staff discount of exactly 5% needs no approval', $s === 201 && $sale5['discountApproval'] === 'not_required' && $sale5['total'] === '342.00' && $sale5['channel'] === 'in_store', $s . ' ' . json_encode([$sale5['discountApproval'] ?? null, $sale5['total'] ?? null]));
[$s, $b] = $c6Staff->request('POST', '/pos/sales', ['customerId' => $walkIn, 'items' => [['productItemId' => $blueId, 'discount' => '18.00']], 'idempotencyKey' => $saleKey]);
check('Repeating the sale request returns the same sale', $s === 200 && d($b)['id'] === $sale5['id'], (string) $s);
$blackId = (int) $pdo->query("SELECT id FROM product_items WHERE variant_id = {$aNew} AND stock_status = 'in_stock' AND color = 'Black' LIMIT 1")->fetchColumn();
[$s, $b] = $c6Staff->request('POST', '/pos/sales', ['customerId' => $walkIn, 'items' => [['productItemId' => $blackId, 'discount' => '18.01']], 'idempotencyKey' => $c6Key()]);
$saleBig = d($b);
check('A staff discount above 5% waits for a manager', $s === 201 && $saleBig['discountApproval'] === 'pending', (string) $s);
[$s, $b] = $pay($c6Staff, (int) $saleBig['id'], ['method' => 'pay_at_store', 'scenario' => 'success']);
check('Payment is blocked until the discount is approved', $s === 409 && code($b) === 'DISCOUNT_APPROVAL_PENDING', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $saleBig['id'] . '/discount-decision', ['decision' => 'approve']);
check('Staff cannot approve discounts', $s === 403, (string) $s);
[$s, $b] = $c6Manager->request('POST', '/orders/' . $saleBig['id'] . '/discount-decision', ['decision' => 'approve', 'note' => 'Loyal customer']);
check('A manager approves the discount', $s === 200 && d($b)['discountApproval'] === 'approved', (string) $s);
$pay($c6Staff, (int) $saleBig['id'], ['method' => 'evc_plus', 'scenario' => 'success']);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $saleBig['id'] . '/handover', ['confirmHandover' => true]);
check('In-store sale: payment then hand-over completes it with a warranty', $s === 200 && d($b)['order']['status'] === 'completed' && count(d($b)['warranties']) === 1, (string) $s);
$walkInWarranty = (int) (d($b)['warranties'][0]['id'] ?? 0);
check('The warranty records the approved discount', $pdo->query('SELECT sale_price FROM warranties WHERE id = ' . $walkInWarranty)->fetchColumn() === '341.99');
$otherBlack = (int) $pdo->query("SELECT id FROM product_items WHERE variant_id = {$aNew} AND stock_status = 'in_stock' AND color = 'Black' LIMIT 1")->fetchColumn();
[$s, $b] = $c6Manager->request('POST', '/pos/sales', ['customerId' => $walkIn, 'items' => [['productItemId' => $otherBlack, 'discount' => '50.00']], 'idempotencyKey' => $c6Key()]);
$managerSale = d($b);
check('A manager\'s own larger discount is approved by them', $s === 201 && $managerSale['discountApproval'] === 'approved', (string) $s);
[$s, $b] = $c6Manager->request('POST', '/orders/' . $managerSale['id'] . '/cancel', ['reason' => 'Test sale']);
check('An unpaid store sale can be cancelled; the unit returns to stock', $s === 200 && $c6Stock($otherBlack) === 'in_stock', (string) $s);
// A store sale recorded for a customer who has an account: the counter decides, not the customer.
$aliceCustomerId = (int) $pdo->query('SELECT id FROM customers WHERE user_id = ' . (int) $alice['id'])->fetchColumn();
[$s, $b] = $c6Staff->request('POST', '/pos/sales', ['customerId' => $aliceCustomerId, 'items' => [['productItemId' => $otherBlack]], 'note' => 'Internal: asked for ID twice', 'idempotencyKey' => $c6Key()]);
$aliceStoreSale = (int) (d($b)['id'] ?? 0);
check('Staff record an unpaid store sale for a customer with an account', $s === 201 && (d($b)['channel'] ?? '') === 'in_store', (string) $s);
[$s, $b] = $aliceClient->request('GET', '/orders/' . $aliceStoreSale);
$customerNotes = implode(' | ', array_filter(array_column(d($b)['history'] ?? [], 'note')));
check('The customer sees the store sale without a cancel action and without the note staff typed', $s === 200 && d($b)['actions']['cancel'] === false
    && !str_contains($customerNotes, 'Internal') && count(d($b)['history']) >= 1, $s . ' ' . $customerNotes);
[$s, $b] = $c6Staff->request('GET', '/orders/' . $aliceStoreSale);
check('Store staff still see their note in the history', $s === 200 && str_contains(implode(' ', array_filter(array_column(d($b)['history'] ?? [], 'note'))), 'Internal: asked for ID twice'));
[$s, $b] = $aliceClient->request('POST', '/orders/' . $aliceStoreSale . '/cancel', []);
check('A customer cannot cancel a store sale (403); the unit stays with the sale', $s === 403 && code($b) === 'FORBIDDEN' && $c6Stock($otherBlack) !== 'in_stock', $s . ' ' . code($b));
[$s, $b] = $pay($c6Staff, $aliceStoreSale, ['method' => 'zaad', 'scenario' => 'pending']);
$storePending = (int) (d($b)['payment']['id'] ?? 0);
[$s, $b] = $aliceClient->request('POST', '/demo-payments/' . $storePending . '/resolve', ['outcome' => 'success']);
check('A customer cannot settle the payment of a store sale (403)', $s === 403 && $pdo->query('SELECT status FROM demo_payments WHERE id = ' . $storePending)->fetchColumn() === 'pending'
    && $pdo->query('SELECT payment_status FROM orders WHERE id = ' . $aliceStoreSale)->fetchColumn() === 'unpaid', $s . ' ' . code($b));
[$s] = $c6Staff->request('POST', '/demo-payments/' . $storePending . '/resolve', ['outcome' => 'failure']);
[$s2] = $c6Manager->request('POST', '/orders/' . $aliceStoreSale . '/cancel', ['reason' => 'Test sale']);
check('The store settles and cancels it; the unit returns to stock', $s === 200 && $s2 === 200 && $c6Stock($otherBlack) === 'in_stock', $s . ' ' . $s2);
$pay($c6Staff, (int) $sale5['id'], ['method' => 'zaad', 'scenario' => 'success']);
$c6Staff->request('POST', '/orders/' . $sale5['id'] . '/handover', ['confirmHandover' => true]);

[$s, $b] = $c6Staff->request('POST', '/orders/' . $saleBig['id'] . '/link-code', []);
$linkCode = (string) (d($b)['code'] ?? '');
check('Staff issue a purchase linking code once (16 characters)', $s === 201 && preg_match('/^[2-9A-HJKMNP-Z]{4}(-[2-9A-HJKMNP-Z]{4}){3}$/', $linkCode) === 1, $s . ' ' . $linkCode);
check('Only a hash of the linking code is stored', (int) $pdo->query('SELECT COUNT(*) FROM purchase_link_codes WHERE code_hash = ' . $pdo->quote(str_replace('-', '', $linkCode)))->fetchColumn() === 0
    && (int) $pdo->query('SELECT COUNT(*) FROM purchase_link_codes WHERE order_id = ' . (int) $saleBig['id'] . ' AND revoked_at IS NULL AND used_at IS NULL')->fetchColumn() === 1);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $saleBig['id'] . '/link-code', []);
$linkCode2 = (string) (d($b)['code'] ?? '');
check('A new code revokes the previous one', $s === 201 && $linkCode2 !== $linkCode && (int) $pdo->query('SELECT COUNT(*) FROM purchase_link_codes WHERE order_id = ' . (int) $saleBig['id'] . ' AND revoked_at IS NULL')->fetchColumn() === 1);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $orderId . '/link-code', []);
check('No linking code for a customer who already has an account', $s === 409 && code($b) === 'ALREADY_LINKED', (string) $s);

// The walk-in customer creates an account with the same email and links the purchase.
[$s] = $register(['fullName' => 'Walk-in Synthetic', 'email' => $walkInEmail, 'phone' => '+252610000009'] + $valid);
$walkClient = $c6Login($walkInEmail, $password);
[$s, $b] = $walkClient->request('POST', '/me/purchase-links', ['code' => $linkCode2]);
check('Linking needs a confirmed email', $s === 403 && code($b) === 'EMAIL_NOT_VERIFIED', (string) $s);
$walkMails = $capturedFor($walkInEmail);
$rawPost('/auth/verify-email', json_encode(['token' => $tokenIn(end($walkMails))]), 'application/json');
[$s, $b] = $walkClient->request('POST', '/me/purchase-links', ['code' => $linkCode]);
check('A revoked code does not link', $s === 422 && code($b) === 'LINK_CODE_INVALID', (string) $s);
[$s, $b] = $walkClient->request('POST', '/me/purchase-links', ['code' => (string) $saleBig['orderNumber']]);
check('A receipt number alone never links', $s === 422, (string) $s);
[$s, $b] = $walkClient->request('POST', '/me/purchase-links', ['code' => strtolower($linkCode2)]);
check('A valid code with the matching confirmed email links the purchase', $s === 200 && d($b)['result'] === 'linked', $s . ' ' . json_encode(d($b) ?? code($b)));
[$s, $b] = $walkClient->request('GET', '/me/devices');
check('The linked customer sees the store purchase and its warranty', $s === 200 && in_array($walkInWarranty, array_column(d($b), 'warrantyId'), true), json_encode(array_column(d($b) ?? [], 'warrantyId')));
[$s, $b] = $walkClient->request('POST', '/me/purchase-links', ['code' => $linkCode2]);
check('A linking code works once', $s === 422, (string) $s);
check('The merge is audited and the store record is kept', (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action IN ('purchase_link.linked', 'customer.merged')")->fetchColumn() >= 1);

// Mismatched contact: goes to a manager for review.
[$s, $b] = $c6Staff->request('POST', '/customers', ['fullName' => 'Second Walk-in', 'phone' => '+252610000010', 'email' => 'other.' . $c6 . '@integration.example.test']);
$walkIn2 = (int) d($b)['id'];
$unit2 = (int) $pdo->query("SELECT id FROM product_items WHERE variant_id = {$aNew} AND stock_status = 'in_stock' LIMIT 1")->fetchColumn();
[$s, $b] = $c6Staff->request('POST', '/pos/sales', ['customerId' => $walkIn2, 'items' => [['productItemId' => $unit2]], 'idempotencyKey' => $c6Key()]);
$sale2 = d($b);
$pay($c6Staff, (int) $sale2['id'], ['method' => 'zaad', 'scenario' => 'success']);
$c6Staff->request('POST', '/orders/' . $sale2['id'] . '/handover', ['confirmHandover' => true]);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $sale2['id'] . '/link-code', []);
$mismatchCode = (string) d($b)['code'];
[$s, $b] = $bobClient->request('POST', '/me/purchase-links', ['code' => $mismatchCode]);
check('Unconfirmed account cannot link even with a valid code', $s === 403, (string) $s);
[$s, $b] = $aliceClient->request('POST', '/me/purchase-links', ['code' => $mismatchCode]);
$reviewId = (int) (d($b)['reviewId'] ?? 0);
check('A different email goes to manager review (202) instead of linking', $s === 202 && d($b)['result'] === 'review' && (int) $pdo->query('SELECT user_id IS NULL FROM customers WHERE id = ' . $walkIn2)->fetchColumn() === 1, (string) $s);
[$s, $b] = $c6Staff->request('GET', '/account-link-reviews');
check('Staff cannot see link reviews', $s === 403, (string) $s);
[$s, $b] = $c6Manager->request('GET', '/account-link-reviews');
check('Managers see the pending review', $s === 200 && in_array($reviewId, array_column(d($b), 'id'), true), (string) $s);
[$s, $b] = $c6Manager->request('POST', '/account-link-reviews/' . $reviewId . '/decision', ['decision' => 'approve']);
check('Approval needs a note on how identity was checked', $s === 422, (string) $s);
[$s, $b] = $c6Manager->request('POST', '/account-link-reviews/' . $reviewId . '/decision', ['decision' => 'reject', 'note' => 'Receipt name does not match ID']);
check('A manager rejects the review: nothing is linked', $s === 200 && (int) $pdo->query('SELECT user_id IS NULL FROM customers WHERE id = ' . $walkIn2)->fetchColumn() === 1, (string) $s);
check('The customer is told the review was rejected', (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int) $alice['id'] . " AND type = 'account_link.rejected' AND entity_type = 'account_link_review' AND entity_id = " . $reviewId)->fetchColumn() === 1);
for ($i = 0; $i < 5; $i++) {
    $aliceClient->request('POST', '/me/purchase-links', ['code' => 'AAAA-BBBB-CCCC-DDD' . $i]);
}
[$s, $b] = $aliceClient->request('POST', '/me/purchase-links', ['code' => 'AAAA-BBBB-CCCC-DDDD']);
check('Repeated wrong codes are rate limited', $s === 429, (string) $s);

/* --------------------------------------------------------------- returns */
section('Phase 6H - returns, inspection, refunds and exchanges');
$returnUnit = $deliveryUnits[1];
[$s, $b] = $bobClient->request('POST', '/returns', ['orderItemUnitId' => $returnUnit, 'reason' => 'Not mine']);
check('Another customer cannot return this device (404)', $s === 404, (string) $s);
[$s, $b] = $aliceClient->request('POST', '/returns', ['orderItemUnitId' => $returnUnit, 'reason' => 'Screen tint', 'preferredResolution' => 'refund']);
$returnId = (int) (d($b)['id'] ?? 0);
check('The customer requests a return within 7 days', $s === 201 && d($b)['status'] === 'requested', (string) $s);
[$s, $b] = $aliceClient->request('POST', '/returns', ['orderItemUnitId' => $returnUnit, 'reason' => 'Again']);
check('Only one open return per device (409 RETURN_ALREADY_OPEN)', $s === 409 && code($b) === 'RETURN_ALREADY_OPEN', $s . ' ' . code($b));
[$s, $b] = $c6Staff->request('POST', '/returns/' . $returnId . '/decision', ['decision' => 'approve']);
check('Staff cannot approve returns', $s === 403, (string) $s);
[$s, $b] = $c6Staff->request('POST', '/returns/' . $returnId . '/receive', []);
check('The device cannot be received before approval', $s === 409, (string) $s);
[$s, $b] = $c6Manager->request('POST', '/returns/' . $returnId . '/decision', ['decision' => 'approve']);
check('A manager approves the return', $s === 200 && d($b)['status'] === 'approved', (string) $s);
check('The customer is told the return was approved', (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE user_id = " . (int) $alice['id'] . " AND type = 'return.approved' AND entity_type = 'return_request' AND entity_id = " . $returnId)->fetchColumn() === 1);
[$s, $b] = $c6Staff->request('POST', '/returns/' . $returnId . '/receive', []);
$returnedItem = (int) $pdo->query('SELECT product_item_id FROM order_item_units WHERE id = ' . $returnUnit)->fetchColumn();
check('Receiving the device revokes its warranty and marks it returned', $s === 200 && d($b)['warrantyRevoked'] === true
    && $pdo->query('SELECT revoked_at IS NOT NULL FROM warranties WHERE order_item_unit_id = ' . $returnUnit)->fetchColumn() == 1 && $c6Stock($returnedItem) === 'returned', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/returns/' . $returnId . '/inspect', ['result' => 'resellable', 'note' => 'Like new']);
check('Inspected as resellable: still not back on sale automatically', $s === 200 && $c6Stock($returnedItem) === 'returned', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/returns/' . $returnId . '/refund', ['idempotencyKey' => $c6Key()]);
check('Staff cannot refund', $s === 403, (string) $s);
[$s, $b] = $c6Manager->request('POST', '/returns/' . $returnId . '/refund', ['idempotencyKey' => $c6Key()]);
check('A manager refunds what was paid for the device (simulated)', $s === 200 && d($b)['status'] === 'refunded' && (d($b)['refund']['amount'] ?? '') === '360.00', (string) $s);
[$s, $b] = $aliceClient->request('GET', '/orders/' . $orderId);
check('The order shows a partial refund (delivery fee and the other device kept)', d($b)['paymentStatus'] === 'partially_refunded' && d($b)['status'] === 'completed', json_encode([d($b)['paymentStatus'] ?? null, d($b)['status'] ?? null]));
[$s, $b] = $aliceClient->request('GET', '/me/devices');
$revoked = array_values(array_filter(d($b), static fn (array $dv): bool => $dv['status'] === 'revoked'));
check('My devices shows the returned device as revoked', count($revoked) === 1);
// Exchange: the pickup refurbished order.
$storeUnit = (int) $pdo->query('SELECT u.id FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id WHERE i.order_id = ' . $storeOrderId . " AND u.status = 'sold'")->fetchColumn();
[$s, $b] = $aliceClient->request('POST', '/returns', ['orderItemUnitId' => $storeUnit, 'reason' => 'Battery drains fast', 'preferredResolution' => 'exchange']);
$exchangeReturn = (int) d($b)['id'];
$c6Manager->request('POST', '/returns/' . $exchangeReturn . '/decision', ['decision' => 'approve']);
$c6Staff->request('POST', '/returns/' . $exchangeReturn . '/receive', []);
[$s, $b] = $c6Staff->request('POST', '/returns/' . $exchangeReturn . '/inspect', ['result' => 'faulty', 'note' => 'Battery fault']);
$faultyItem = (int) $pdo->query('SELECT product_item_id FROM order_item_units WHERE id = ' . $storeUnit)->fetchColumn();
check('A faulty return becomes damaged stock, never sellable', $s === 200 && $c6Stock($faultyItem) === 'damaged', (string) $s);
[$s, $b] = $c6Staff->request('POST', '/returns/' . $exchangeReturn . '/exchange', ['productItemId' => $blueId]);
check('Exchange needs a unit of the same configuration', $s === 409 && code($b) === 'EXCHANGE_UNIT_INVALID', (string) $s);
$spareGreen = (int) $pdo->query("SELECT id FROM product_items WHERE variant_id = {$bRefurb} AND stock_status = 'in_stock' LIMIT 1")->fetchColumn();
[$s, $b] = $c6Staff->request('POST', '/returns/' . $exchangeReturn . '/exchange', ['productItemId' => $spareGreen]);
check('Exchange: the new unit is handed over with a new warranty', $s === 200 && (d($b)['return']['status'] ?? '') === 'exchanged' && (int) (d($b)['warranty']['id'] ?? 0) > 0 && $c6Stock($spareGreen) === 'sold', (string) $s);
// A device returned as faulty goes back on sale only by a manager's decision, whatever the route.
[$s] = $c6Staff->request('POST', '/inventory/units/' . $faultyItem . '/status', ['status' => 'unavailable', 'reason' => 'Moved to the back room (test).']);
[$s2, $b2] = $c6Staff->request('POST', '/inventory/units/' . $faultyItem . '/status', ['status' => 'in_stock', 'reason' => 'Looks fine now (test).']);
check('Staff cannot put a unit returned as faulty back on sale through another status (403 MANAGER_REQUIRED)', $s === 200 && $s2 === 403 && code($b2) === 'MANAGER_REQUIRED' && $c6Stock($faultyItem) === 'unavailable', $s . ' ' . $s2 . ' ' . code($b2));
[$s, $b] = $c6Staff->request('GET', '/inventory/units/' . $faultyItem);
[$s2, $b2] = $c6Manager->request('GET', '/inventory/units/' . $faultyItem);
check('The status menu offers "in stock" for that unit to managers only', $s === 200 && d($b)['returnedFaulty'] === true && !in_array('in_stock', d($b)['allowedTransitions'], true)
    && $s2 === 200 && in_array('in_stock', d($b2)['allowedTransitions'], true), json_encode([d($b)['allowedTransitions'] ?? null, d($b2)['allowedTransitions'] ?? null]));
[$s, $b] = $c6Manager->request('GET', '/returns?status=open');
check('Managers list open returns', $s === 200, (string) $s);
[$s, $b] = $aliceClient->request('GET', '/returns');
check('Customers list only their own returns', $s === 200 && count(d($b)) === 2);
$pdo->exec('UPDATE order_item_units SET handed_over_at = UTC_TIMESTAMP() - INTERVAL 9 DAY WHERE id = ' . $deliveryUnits[0]);
[$s, $b] = $aliceClient->request('POST', '/returns', ['orderItemUnitId' => $deliveryUnits[0], 'reason' => 'Late']);
check('Returns after the 7-day window are refused', $s === 409 && code($b) === 'RETURN_WINDOW_CLOSED', (string) $s);

// Devices the customer already has are refunded through Returns (inspection, warranty closed), never directly.
[$s, $b] = $checkout($aliceClient, ['lines' => [['variantId' => $lNew, 'quantity' => 2]], 'expectedTotal' => '2000.00', 'idempotencyKey' => $c6Key()]);
$twoOrder = (int) (d($b)['id'] ?? 0);
$pay($aliceClient, $twoOrder, ['method' => 'evc_plus', 'scenario' => 'success']);
$c6Staff->request('POST', '/orders/' . $twoOrder . '/status', ['status' => 'preparing']);
$c6Staff->request('POST', '/orders/' . $twoOrder . '/status', ['status' => 'ready_for_pickup']);
[$s, $b] = $c6Staff->request('POST', '/orders/' . $twoOrder . '/handover', ['confirmHandover' => true]);
$twoUnits = array_column(d($b)['order']['items'][0]['units'] ?? [], 'id');
check('Two laptops are paid and handed over', $s === 200 && d($b)['order']['status'] === 'completed' && count($twoUnits) === 2, (string) $s);
[$s, $b] = $c6Manager->request('GET', '/orders/' . $twoOrder);
$refundOffered = d($b)['actions']['refund'] ?? null;
[$s, $b] = $c6Manager->request('POST', '/orders/' . $twoOrder . '/refunds', ['reason' => 'Goodwill (test)', 'idempotencyKey' => $c6Key()]);
check('A handed-over order is not refunded directly (409 USE_RETURNS) and no refund is offered', $s === 409 && code($b) === 'USE_RETURNS' && $refundOffered === false
    && (int) $pdo->query('SELECT COUNT(*) FROM demo_refunds WHERE order_id = ' . $twoOrder)->fetchColumn() === 0
    && (int) $pdo->query('SELECT COUNT(*) FROM warranties WHERE revoked_at IS NULL AND order_item_unit_id IN (' . implode(',', array_map('intval', $twoUnits ?: [0])) . ')')->fetchColumn() === 2, $s . ' ' . code($b));
[$s, $b] = $aliceClient->request('POST', '/returns', ['orderItemUnitId' => $twoUnits[0], 'reason' => 'First try (test)']);
$c6Manager->request('POST', '/returns/' . (int) (d($b)['id'] ?? 0) . '/decision', ['decision' => 'reject', 'note' => 'Photos needed (test)']);
[$s, $b] = $aliceClient->request('GET', '/orders/' . $twoOrder);
$afterReject = array_values(array_filter(d($b)['items'][0]['units'] ?? [], static fn (array $u): bool => $u['id'] === $twoUnits[0]))[0] ?? [];
check('After a rejected return the customer may ask again within the window', ($afterReject['canRequestReturn'] ?? null) === true && ($afterReject['return']['status'] ?? '') === 'rejected', json_encode($afterReject['return'] ?? null));
$twoReturns = [];
foreach ($twoUnits as $unitId) {
    [$s, $b] = $aliceClient->request('POST', '/returns', ['orderItemUnitId' => $unitId, 'reason' => 'Two returns (test)', 'preferredResolution' => 'refund']);
    $rid = (int) (d($b)['id'] ?? 0);
    $c6Manager->request('POST', '/returns/' . $rid . '/decision', ['decision' => 'approve']);
    $c6Staff->request('POST', '/returns/' . $rid . '/receive', []);
    $c6Staff->request('POST', '/returns/' . $rid . '/inspect', ['result' => 'resellable']);
    $twoReturns[] = $rid;
}
$sharedRefundKey = $c6Key();
[$s, $b] = $c6Manager->request('POST', '/returns/' . $twoReturns[0] . '/refund', ['idempotencyKey' => $sharedRefundKey]);
[$s2, $b2] = $c6Manager->request('POST', '/returns/' . $twoReturns[1] . '/refund', ['idempotencyKey' => $sharedRefundKey]);
check('The refund key of one return cannot settle another (409 IDEMPOTENCY_CONFLICT); that return stays unrefunded', $s === 200 && $s2 === 409 && code($b2) === 'IDEMPOTENCY_CONFLICT'
    && $pdo->query('SELECT status FROM return_requests WHERE id = ' . $twoReturns[1])->fetchColumn() === 'inspected'
    && (int) $pdo->query('SELECT COUNT(*) FROM demo_refunds WHERE return_request_id = ' . $twoReturns[1])->fetchColumn() === 0, $s . ' ' . $s2 . ' ' . code($b2));
[$s, $b] = $c6Manager->request('POST', '/returns/' . $twoReturns[1] . '/refund', ['idempotencyKey' => $c6Key()]);
check('With its own key the second return is refunded; the order is fully refunded', $s === 200 && d($b)['status'] === 'refunded'
    && $pdo->query('SELECT payment_status FROM orders WHERE id = ' . $twoOrder)->fetchColumn() === 'refunded', (string) $s);
// RC2: ?status=closed is the counterpart of ?status=open: every finished return.
[$s, $b] = $c6Manager->request('GET', '/returns?status=closed&limit=100');
[$s2, $b2] = $c6Manager->request('GET', '/returns?status=open&limit=100');
$closedSeen = array_values(array_unique(array_column(d($b), 'status')));
sort($closedSeen);
$finishedReturns = (int) $pdo->query("SELECT COUNT(*) FROM return_requests WHERE status IN ('rejected', 'refunded', 'exchanged', 'closed')")->fetchColumn();
check('GET /returns?status=closed lists every finished return (rejected, refunded, exchanged) and open + closed = all', $s === 200 && $s2 === 200
    && $closedSeen === ['exchanged', 'refunded', 'rejected'] && count(d($b)) === $finishedReturns
    && count(d($b)) + count(d($b2)) === (int) $pdo->query('SELECT COUNT(*) FROM return_requests')->fetchColumn(), json_encode($closedSeen) . ' ' . count(d($b)) . '/' . $finishedReturns);

/* --------------------------------------------------------------- reports */
section('Phase 6H - sales reports');
[$s, $b] = $c6Staff->request('GET', '/reports/sales');
check('Staff cannot open sales reports', $s === 403, (string) $s);
[$s, $b] = $aliceClient->request('GET', '/reports/sales');
check('Customers cannot open sales reports', $s === 403, (string) $s);
[$s, $b] = $c6Manager->request('GET', '/reports/sales');
$expected = (int) $pdo->query("SELECT COALESCE(SUM((u.unit_price - u.discount) * 100), 0) FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id JOIN orders o ON o.id = i.order_id
    WHERE u.handed_over_at IS NOT NULL AND o.payment_status <> 'unpaid' AND u.id NOT IN (SELECT exchange_unit_id FROM return_requests WHERE exchange_unit_id IS NOT NULL)")->fetchColumn();
check('Revenue counts paid, handed-over units only, without exchange units', $s === 200 && d($b)['summary']['grossRevenue'] === centsToDecimalForTest($expected), json_encode([d($b)['summary']['grossRevenue'] ?? null, $expected]));
check('The report is labelled as demonstration data', d($b)['demonstrationData'] === true);
check('Refunds are counted once and subtracted', (float) d($b)['summary']['netRevenue'] === round((float) d($b)['summary']['grossRevenue'] + (float) d($b)['summary']['deliveryFees'] - (float) d($b)['summary']['refunds'], 2));
check('Online and in-store sales are separated', count(array_intersect(['online', 'in_store'], array_column(d($b)['byChannel'], 'channel'))) === 2);
check('Pending and cancelled orders do not add revenue', d($b)['summary']['openUnpaidOrdersExcluded'] >= 0 && (int) d($b)['summary']['unitsSold'] >= 5);
[$s, $b] = $c6Admin->request('GET', '/reports/sales?from=2026-12-31&to=2026-01-01');
check('A reversed date range is refused', $s === 422, (string) $s);
[$s, $body, $headers] = $c6Admin->download('/reports/sales/export');
check('CSV export is labelled as demonstration data', $s === 200 && str_contains($headers['content-type'] ?? '', 'text/csv') && str_contains($body, 'DEMONSTRATION DATA'), (string) $s);

/* --------------------------------------------------------------- permissions sweep */
section('Phase 6C-6H - authentication and role boundaries on every new endpoint');
$protected = [
    ['GET', '/me/addresses'], ['GET', '/me/wishlist'], ['GET', '/me/cart'], ['GET', '/me/devices'], ['POST', '/me/purchase-links'], ['GET', '/orders'],
    ['GET', '/orders/' . $orderId], ['POST', '/orders/' . $orderId . '/status'], ['POST', '/orders/' . $orderId . '/payments'], ['POST', '/orders/' . $orderId . '/handover'],
    ['POST', '/orders/' . $orderId . '/refunds'], ['GET', '/pos/units?q=1234'], ['POST', '/pos/sales'], ['GET', '/returns'], ['POST', '/returns'],
    ['GET', '/admin/store-settings'], ['GET', '/admin/delivery-zones'], ['GET', '/account-link-reviews'], ['GET', '/reports/sales'], ['POST', '/me/email-verification'],
];
$unauth = [];
foreach ($protected as [$method, $path]) {
    [$s] = $c6Anon->request($method, $path, $method === 'GET' ? null : []);
    if ($s !== 401) {
        $unauth[] = $method . ' ' . $path . ' -> ' . $s;
    }
}
check('Every account, order, POS, return, admin and report endpoint needs sign-in', $unauth === [], implode('; ', $unauth));
$roleCases = [
    [$aliceClient, 'POST', '/orders/' . $orderId . '/refunds', ['reason' => 'x', 'idempotencyKey' => $c6Key()], 403],
    [$c6Staff, 'POST', '/orders/' . $orderId . '/refunds', ['reason' => 'x', 'idempotencyKey' => $c6Key()], 403],
    [$c6Admin, 'POST', '/pos/sales', ['customerId' => $walkIn, 'items' => [['productItemId' => $blueId]], 'idempotencyKey' => $c6Key()], 403],
    [$c6Admin, 'POST', '/returns', ['orderItemUnitId' => $returnUnit, 'reason' => 'x'], 403],
    [$c6Admin, 'POST', '/orders/' . $orderId . '/status', ['status' => 'completed'], 403],
    [$c6Manager, 'PUT', '/admin/store-settings', ['settings' => ['store_name' => 'X']], 403],
    [$c6Staff, 'GET', '/admin/delivery-zones', null, 403],
    [$aliceClient, 'GET', '/admin/delivery-zones', null, 403],
    [$c6OldCustomer, 'POST', '/pos/sales', ['customerId' => $walkIn, 'items' => [['productItemId' => $blueId]], 'idempotencyKey' => $c6Key()], 403],
];
$wrong = [];
foreach ($roleCases as $index => [$client, $method, $path, $body, $expectedStatus]) {
    [$s] = $client->request($method, $path, $body);
    if ($s !== $expectedStatus) {
        $wrong[] = $index . ': ' . $method . ' ' . $path . ' -> ' . $s;
    }
}
check('Role boundaries: refunds manager-only, administrators read-only, settings administrator-only', $wrong === [], implode('; ', $wrong));
[$s, $b] = $c6Admin->request('GET', '/orders/' . $orderId);
check('Administrators can read orders', $s === 200, (string) $s);
[$s] = $c6Staff->request('POST', '/orders', ['lines' => []], false);
check('Order writes need the CSRF token', $s === 403, (string) $s);
[$s, $b] = $c6OldCustomer->request('GET', '/orders');
check('A customer with no orders sees an empty list', $s === 200 && d($b) === [], (string) $s);
[$s, $b] = $c6OldCustomer->request('GET', '/me');
check('Accounts created before Phase 6D are not assumed to be confirmed', $s === 200 && d($b)['emailVerified'] === false);

/* --------------------------------------------------------------- demo payments switched off */
section('Phase 6F - demo payments can be switched off');
$restartServer(['DEMO_PAYMENTS' => 'off'] + $c6Env);
$aliceOff = $c6Login($emailA, $password);
[$s, $b] = $c6Anon->request('GET', '/store/settings');
check('With demo payments off no payment method is offered', $s === 200 && d($b)['demoPayments'] === false && d($b)['paymentMethods'] === []);
[$s, $b] = $checkout($aliceOff, ['lines' => [['variantId' => $lNew, 'quantity' => 1]], 'expectedTotal' => '1000.00', 'idempotencyKey' => $c6Key()]);
check('Checkout is unavailable (503) rather than silently taking orders', $s === 503 && code($b) === 'PAYMENTS_UNAVAILABLE', (string) $s);
[$code, $out] = runCliTool($php, $root, $db, ['cli/check_config.php', '--json'], ['APP_ENV' => 'production', 'APP_PUBLIC_URL' => 'https://shop.example.test', 'DEMO_PAYMENTS' => 'on', 'ACADEMIC_DEMO_SITE' => 'off', 'MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => 'smtp.example.test']);
check('Production refuses demo payments unless it is a labelled academic demonstration', str_contains($out, 'ACADEMIC_DEMO_SITE'), substr($out, 0, 300));
$restartServer($c6Env);

/* --------------------------------------------------------------- store catalog seed */
section('Phase 6C - store catalog seed: 47 models, verified specifications, demo prices, synthetic stock');
$storeFile = json_decode((string) file_get_contents($root . '/database/catalog/store_catalog.json'), true);
$planList = json_decode((string) file_get_contents($root . '/database/catalog/catalog_plan.json'), true)['products'];
$storeSkus = array_column($storeFile['products'] ?? [], 'sku');
$planSkuList = array_column($planList, 'sku');
sort($storeSkus);
sort($planSkuList);
$unsourced = [];
foreach ($storeFile['products'] ?? [] as $entry) {
    foreach (array_keys($entry['specifications'] ?? []) as $specKey) {
        if (!preg_match('#^https://#', (string) ($entry['research']['sources'][$specKey] ?? ''))) {
            $unsourced[] = $entry['sku'] . '.' . $specKey;
        }
    }
}
check('The store catalog covers exactly the 47 plan models', $storeSkus === $planSkuList && count($storeSkus) === 47);
check('Every specification in it has a recorded https source', $unsourced === [], implode(', ', array_slice($unsourced, 0, 5)));
check('Unverifiable values are left empty and listed, not invented', count($storeFile['missingSpecifications'] ?? []) >= 1 && ($storeFile['demoPrices'] ?? false) === true);
$storeVariants = 0;
$storeUnits = 0;
$storeConditions = [];
$storeBands = [];
$badImei = [];
foreach ($storeFile['products'] as $entry) {
    foreach ($entry['variants'] as $variant) {
        $storeVariants++;
        $storeConditions[$variant['condition']] = true;
        $count = count($variant['units']);
        $storeUnits += $count;
        $storeBands[$count === 0 ? 'out' : ($count <= (int) $variant['lowStockThreshold'] ? 'low' : 'in')] = true;
        foreach ($variant['units'] as $unit) {
            if (isset($unit['imei']) && ($unit['imei'] !== luhnImei(substr($unit['imei'], 0, 14)) || !str_starts_with($unit['imei'], '00'))) {
                $badImei[] = $unit['imei'];
            }
        }
    }
}
check('Demo stock covers new, used and refurbished, and in-stock, low-stock and sold-out variants', count($storeConditions) === 3 && count($storeBands) === 3, json_encode([array_keys($storeConditions), array_keys($storeBands)]));
check('Synthetic IMEIs use the reserved test range and valid check digits', $badImei === [], implode(', ', array_slice($badImei, 0, 3)));
// A draft created earlier under the former short plan name is renamed to HP's official name.
$pdo->exec("UPDATE products SET model = 'EliteBook 1040 G8', name = 'HP EliteBook 1040 G8' WHERE sku = 'LT-HP-EB1040G8'");
// The store seed copies the licensed photos: only ever into the temporary
// folder phase6b_integration.php created, never the real upload folder.
if (!isset($p6ImageDir) || preg_match('/dmdimg-[a-f0-9]{10}$/', $p6ImageDir) !== 1 || !is_dir($p6ImageDir)) {
    throw new RuntimeException('Phase 6C needs the temporary product image folder created by phase6b_integration.php.');
}
$seedEnv = ['PRODUCT_IMAGE_DIR' => $p6ImageDir];
[$code, $out] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'store', '--json'], $seedEnv);
$storeDry = json_decode($out, true);
check('Store seed dry run lists every variant and unit and writes nothing', $code === 0 && ($storeDry['applied'] ?? true) === false && ($storeDry['variants']['created'] ?? 0) === $storeVariants
    && (int) $pdo->query("SELECT COUNT(*) FROM product_variants WHERE sku LIKE 'PH-SAM-S25U-%'")->fetchColumn() === 0, $code . ' ' . substr($out, 0, 300));
[$code, $out, $storeErr] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'store', '--apply', '--json'], $seedEnv);
$storeRun = json_decode($out, true);
check('Store seed applies: every variant, unit and demo delivery zone', $code === 0 && ($storeRun['variants']['created'] ?? 0) === $storeVariants && ($storeRun['units']['created'] ?? 0) === $storeUnits && ($storeRun['deliveryZones']['created'] ?? 0) === 3, $code . ' ' . substr($out, 0, 300) . ' ' . substr(trim((string) $storeErr), 0, 300));
$storePublished = (int) $pdo->query("SELECT COUNT(*) FROM products p WHERE p.is_published = 1 AND (p.sku LIKE 'PH-%' OR p.sku LIKE 'LT-%') AND p.sku NOT LIKE 'PH-SAM-LEGACY-%' AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.sku LIKE CONCAT(p.sku, '-%'))")->fetchColumn();
check('46 plan products and the Galaxy A55 reused by brand and model are published with variants', $storePublished === 46 && (int) $pdo->query("SELECT is_published FROM products WHERE brand = 'Samsung' AND model = 'Galaxy A55'")->fetchColumn() === 1, (string) $storePublished);
check('The draft gets HP\'s official name', $pdo->query("SELECT name FROM products WHERE sku = 'LT-HP-EB1040G8'")->fetchColumn() === 'HP EliteBook x360 1040 G8');
check('Store warranty policy per condition: new 365, refurbished 180, used 90 days',
    // Sorted as text: ORDER BY an ENUM column follows the ENUM's declaration order (new, used, refurbished).
    $pdo->query("SELECT GROUP_CONCAT(DISTINCT CONCAT(item_condition, ':', warranty_days) ORDER BY CAST(item_condition AS CHAR)) FROM product_variants WHERE sku LIKE 'PH-SAM-S2%' OR sku LIKE 'PH-IPH-1%'")->fetchColumn() === 'new:365,refurbished:180,used:90');
check('Every seeded price is flagged as a demonstration price', (int) $pdo->query("SELECT COUNT(*) FROM product_variants WHERE (sku LIKE 'PH-%' OR sku LIKE 'LT-%') AND sku NOT LIKE 'PH-SAM-LEGACY%' AND price_is_demo <> 1")->fetchColumn() === 0);
check('Seeded delivery zones are labelled as demo zones', (int) $pdo->query("SELECT COUNT(*) FROM delivery_zones WHERE name_en LIKE 'Demo zone %' AND is_demo = 1")->fetchColumn() === 3);
[$s, $b] = $c6Anon->request('GET', '/catalog/products?q=Galaxy%20A12&category=smartphones');
$soldOut = array_values(array_filter(d($b) ?? [], static fn (array $c): bool => $c['name'] === 'Samsung Galaxy A12'))[0] ?? [];
check('A model with no units is listed as sold out', $s === 200 && ($soldOut['stockBand'] ?? '') === 'out_of_stock', json_encode($soldOut));
[$s, $b] = $c6Anon->request('GET', '/catalog/products?brand=apple&category=smartphones&perPage=48');
check('The storefront lists the seeded models', $s === 200 && ($b['meta']['total'] ?? 0) >= 12, (string) ($b['meta']['total'] ?? 'none'));
$seededSlug = (string) $pdo->query("SELECT slug FROM products WHERE sku = 'PH-IPH-15'")->fetchColumn();
[$s, $b] = $c6Anon->request('GET', '/catalog/products/' . $seededSlug);
check('A seeded product page shows manufacturer specifications and no unit identifiers', $s === 200 && str_contains((string) (d($b)['specifications']['processor'] ?? ''), 'A16') && $c6HasKey($b, $c6Forbidden) === null && !str_contains(json_encode($b), 'DEMO-PH-IPH-15'), (string) $s);
$manifestFile = $root . '/database/catalog/images/manifest.json';
if (is_file($manifestFile)) {
    $manifestImages = json_decode((string) file_get_contents($manifestFile), true)['images'] ?? [];
    // The names the seed must use: content-derived, in the upload API's form.
    // The product is the one the catalog SKU resolved to: by SKU, or the
    // product reused by brand and model (the Galaxy A55 here keeps its SKU).
    $storeEntries = array_column(json_decode((string) file_get_contents($root . '/database/catalog/store_catalog.json'), true)['products'] ?? [], null, 'sku');
    $resolveProduct = $pdo->prepare('(SELECT id FROM products WHERE sku = :sku) UNION ALL (SELECT id FROM products WHERE brand = :brand AND model = :model) LIMIT 1');
    $expectedNames = [];
    foreach ($manifestImages as $image) {
        $imageId = substr(hash_file('sha256', $root . '/database/catalog/images/' . basename((string) $image['file'])), 0, 32);
        $entry = $storeEntries[$image['sku']] ?? ['brand' => '', 'model' => ''];
        $resolveProduct->execute(['sku' => $image['sku'], 'brand' => $entry['brand'], 'model' => $entry['model']]);
        $expectedNames[$imageId . '.webp'] = ['thumb' => $imageId . '-thumb.webp', 'sku' => $image['sku'], 'productId' => (int) $resolveProduct->fetchColumn(), 'credit' => $image['credit'], 'altSo' => $image['altSo']];
    }
    $seededRows = [];
    foreach ($pdo->query("SELECT i.file_name, i.thumb_file_name, i.source_note, i.alt_en, i.alt_so, i.is_primary, i.product_id, p.sku FROM product_images i JOIN products p ON p.id = i.product_id WHERE i.source_note LIKE '%Wikimedia Commons%'") as $row) {
        $seededRows[$row['file_name']] = $row;
    }
    $a55Photo = array_filter($expectedNames, static fn (array $want): bool => $want['sku'] === 'PH-SAM-A55');
    $a55Name = (string) array_key_first($a55Photo);
    check('The Galaxy A55 photo goes to the product reused by brand and model', $a55Name !== '' && isset($seededRows[$a55Name])
        && (int) $seededRows[$a55Name]['product_id'] === (int) $pdo->query("SELECT id FROM products WHERE brand = 'Samsung' AND model = 'Galaxy A55'")->fetchColumn(), json_encode($seededRows[$a55Name] ?? null));
    $badRows = array_filter($expectedNames, static fn (array $want, string $name): bool => !isset($seededRows[$name])
        || $seededRows[$name]['thumb_file_name'] !== $want['thumb'] || (int) $seededRows[$name]['product_id'] !== $want['productId'] || $want['productId'] === 0
        || $seededRows[$name]['source_note'] !== $want['credit'] || $seededRows[$name]['alt_so'] !== $want['altSo'] || (int) $seededRows[$name]['is_primary'] !== 1, ARRAY_FILTER_USE_BOTH);
    check('Licensed product photos are added to the right products with their credit line and Somali alt text', ($storeRun['images']['created'] ?? 0) === count($manifestImages) && count($seededRows) === count($manifestImages) && $badRows === [], json_encode([$storeRun['images'] ?? null, array_slice(array_keys($badRows), 0, 3)]));
    $servedNames = array_merge(array_keys($expectedNames), array_column($expectedNames, 'thumb'));
    // The same name rule as api/helpers/images.php (PRODUCT_IMAGE_NAME_PATTERN) and web/uploads/.htaccess.
    $uploadNamePattern = '/^[a-f0-9]{32}(?:-thumb)?\.(?:webp|jpg)$/D';
    check('Seeded photo names have the upload form the web server serves and image removal accepts', $servedNames !== []
        && array_filter($servedNames, static fn (string $name): bool => preg_match($uploadNamePattern, $name) !== 1) === []
        && str_contains((string) file_get_contents($root . '/web/uploads/.htaccess'), '<FilesMatch "^[a-f0-9]{32}(-thumb)?\.(webp|jpg)$">')
        && str_contains((string) file_get_contents($root . '/api/helpers/images.php'), "PRODUCT_IMAGE_NAME_PATTERN = '/^[a-f0-9]{32}(?:-thumb)?\\.(?:webp|jpg)$/D'"));
    check('The photo files were copied into the product image folder', array_filter($servedNames, static fn (string $name): bool => !is_file($p6ImageDir . DIRECTORY_SEPARATOR . $name)) === []);
    $iphonePhoto = array_search('PH-IPH-15', array_map(static fn (array $want): string => $want['sku'], $expectedNames), true);
    [$s, $b] = $c6Anon->request('GET', '/catalog/products/' . $seededSlug);
    $photo = d($b)['images'][0] ?? [];
    check('The storefront shows the photo with its credit and alt text', $s === 200 && is_string($iphonePhoto) && str_ends_with((string) ($photo['url'] ?? ''), '/' . $iphonePhoto)
        && str_contains((string) ($photo['credit'] ?? ''), 'Wikimedia Commons') && str_starts_with((string) ($photo['altSo'] ?? ''), 'Sawirka Apple iPhone 15'), json_encode($photo));
}
[$code, $out] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'store', '--apply', '--json'], $seedEnv);
$storeAgain = json_decode($out, true);
check('Running the store seed again creates nothing', $code === 0 && ($storeAgain['variants']['created'] ?? -1) === 0 && ($storeAgain['units']['created'] ?? -1) === 0
    && ($storeAgain['products']['created'] ?? -1) === 0 && ($storeAgain['deliveryZones']['created'] ?? -1) === 0 && ($storeAgain['images']['created'] ?? -1) === 0, substr($out, 0, 400));
$protectedStore = $db;
$protectedStore['name'] = 'dammaanad_db';
[$code, , $err] = runCliTool($php, $root, $protectedStore, ['cli/catalog_seed.php', 'store', '--apply']);
check('The store seed refuses the protected database before connecting (exit 2)', $code === 2 && str_contains($err, 'Refusing to use the protected database'), $code . ' ' . trim($err));

// Server logs of the Phase 6B-correction and 6C servers (earlier phases check
// and delete their own logs, so the ones still on disk are exactly these).
foreach ($p5Logs as $log) {
    if (!is_file($log)) {
        continue;
    }
    $text = (string) @file_get_contents($log);
    $errors = preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $text);
    check('No PHP errors in a Phase 6B-correction or 6C server log', $errors === 0, $errors . ' found: ' . substr((string) preg_replace('/\s+/', ' ', $text), 0, 300));
    @unlink($log);
}

/** Cents to "12.34" (test-side copy, so the check does not rely on the code under test). */
function centsToDecimalForTest(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}
