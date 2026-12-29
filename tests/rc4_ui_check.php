<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * RC4 regression check: product photos, the account menu, Settings > Security
 * and the light default theme, in real headless Microsoft Edge (default) or
 * Mozilla Firefox (RC4_BROWSER=firefox).
 *
 * Usage:  C:\xampp\php\php.exe tests\rc4_ui_check.php
 *
 *   1. Recreates the tables in the DISPOSABLE test database (refuses
 *      dammaanad_db / dammaanad_test), loads the seed and the store catalogue
 *      (photos into a temporary folder), synthetic contact settings and five
 *      synthetic accounts (administrator, manager, staff, customer and a staff
 *      account whose temporary password must be changed). A synthetic purchase
 *      goes through the real API: cart, checkout, simulated payment (no real
 *      payment), hand-over, a claim, its approval and a repair.
 *   2. Photos: every catalogue product with a reviewed photo in
 *      database/catalog/images/manifest.json gets exactly that photo from the
 *      API (same bytes), the others get none (no generic picture); the record
 *      APIs (cart, orders, warranties, devices, claims, repairs, products)
 *      carry the photo; every screen that shows a product shows the right photo
 *      whole (object-fit: contain), with no broken image, and the drawing only
 *      for a product without a photo.
 *   3. Theme: light on the first visit even when the operating system asks for
 *      dark; dark from the header toggle applies at once, before the first
 *      paint after a reload, on public and signed-in pages and after signing
 *      out and in again; Settings lists Light before Dark and stays in step
 *      with the header toggle.
 *   4. Account menu for every role: avatar, full name and role, then exactly
 *      My profile, Settings and Sign out (no Change password), in English and
 *      Somali, and at 390 px.
 *   5. Settings > Security > Change password: the three fields and "Update
 *      password"; weak, mismatched and wrong-current passwords are refused; a
 *      valid change works (the new password signs in, the old one does not);
 *      the profile has no password form and its old #change-password link
 *      opens Settings; the mandatory change after a reset still works.
 *   6. No script or console errors, no failed assets and no sideways overflow
 *      on any page visited; no PHP warnings in the server log; cleanup.
 *
 * No email leaves the computer (capture transport) and nothing contacts the
 * hosting.
 */

require __DIR__ . '/support.php';
require __DIR__ . '/cdp.php';

$browser = strtolower((string) (getenv('RC4_BROWSER') ?: 'edge'));
$edgePath = getenv('EDGE_PATH') ?: 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
$firefoxPath = getenv('FIREFOX_PATH') ?: getenv('LOCALAPPDATA') . '\\Microsoft\\WindowsApps\\firefox.exe';
$isFirefox = $browser === 'firefox';
if ($isFirefox ? (!is_file($firefoxPath) && @lstat($firefoxPath) === false) : !is_file($edgePath)) {
    fwrite(STDERR, ($isFirefox ? 'Mozilla Firefox was not found; set FIREFOX_PATH.' : 'Microsoft Edge was not found; set EDGE_PATH.') . "\n");
    exit(2);
}

$passed = 0;
$failed = 0;
function rc4Check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $name . ($detail !== '' && !$ok ? '  [' . substr($detail, 0, 900) . ']' : '') . "\n";
}
function rc4Section(string $title): void
{
    echo "\n== {$title}\n";
}

// --------------------------------------------------------------- data
$pdo = pdoTest($db);
dropSchemaTables($pdo);
runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
$imageDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdimg-' . bin2hex(random_bytes(5));
mkdir($imageDir, 0700, true);
[$code, , $err] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'store', '--apply', '--json'], ['PRODUCT_IMAGE_DIR' => $imageDir]);
if ($code !== 0) {
    fwrite(STDERR, "Store catalog could not be loaded: $err\n");
    exit(1);
}
$setSetting = $pdo->prepare('INSERT INTO store_settings (setting_key, setting_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
foreach (['store_phone' => '+252 00 000 0000', 'store_whatsapp' => '+252 00 000 0001'] as $k => $v) {
    $setSetting->execute(['k' => $k, 'v' => $v]);
}
$roles = array_column($pdo->query('SELECT id, name FROM roles')->fetchAll(), 'id', 'name');
$accounts = [];
$people = [
    'admin' => ['administrator', 'Amina Rc4admin', 'Administrator', 'Maamule nidaam'],
    'manager' => ['manager', 'Hodan Rc4manager', 'Manager', 'Maareeye'],
    'staff' => ['staff', 'Omar Rc4staff', 'Staff', 'Shaqaale'],
    'customer' => ['customer', 'Sahra Rc4customer', 'Customer', 'Macmiil'],
    'forced' => ['staff', 'Yusuf Rc4reset', 'Staff', 'Shaqaale'],
];
foreach ($people as $key => [$role, $fullName, $roleEn, $roleSo]) {
    $password = newPassword();
    $email = "rc4ui.$key@example.test";
    $pdo->prepare('INSERT INTO users (role_id, full_name, email, password_hash, email_verified_at, password_change_required) VALUES (:r, :n, :e, :h, UTC_TIMESTAMP(), :f)')
        ->execute(['r' => $roles[$role], 'n' => $fullName, 'e' => $email, 'h' => password_hash($password, PASSWORD_DEFAULT), 'f' => $key === 'forced' ? 1 : 0]);
    $id = (int) $pdo->lastInsertId();
    if ($role === 'customer') {
        $pdo->prepare('INSERT INTO customers (user_id, full_name, phone, email) VALUES (:u, :n, :p, :e)')->execute(['u' => $id, 'n' => $fullName, 'p' => '+252610000222', 'e' => $email]);
    }
    $accounts[$key] = ['email' => $email, 'password' => $password, 'name' => $fullName, 'roleEn' => $roleEn, 'roleSo' => $roleSo];
}

// Reviewed photos (manifest) and what the store database now holds.
$manifest = json_decode((string) file_get_contents($root . '/database/catalog/images/manifest.json'), true);
$manifestDir = $root . '/database/catalog/images/';
$manifestBySku = [];
foreach ($manifest['images'] ?? [] as $entry) {
    $manifestBySku[(string) $entry['sku']] = $entry;
}
$missingSkus = array_map(static fn (array $m): string => (string) $m['sku'], $manifest['missing'] ?? []);
$catalog = json_decode((string) file_get_contents($root . '/database/catalog/store_catalog.json'), true);
$storeSkus = [];
foreach ($catalog['products'] ?? [] as $product) {
    $storeSkus[] = (string) $product['sku'];
}
$imageBase = '/lab3/web/uploads/products/';
$productRows = $pdo->query('SELECT p.id, p.sku, p.slug, i.file_name, i.thumb_file_name FROM products p
    LEFT JOIN product_images i ON i.product_id = p.id AND i.is_primary = 1')->fetchAll();
$bySku = [];
$urlToSku = [];
foreach ($productRows as $row) {
    $bySku[(string) $row['sku']] = $row;
    if ($row['file_name'] !== null) {
        $urlToSku[$imageBase . rawurlencode((string) $row['file_name'])] = (string) $row['sku'];
        $urlToSku[$imageBase . rawurlencode((string) $row['thumb_file_name'])] = (string) $row['sku'];
    }
}
$slugToSku = array_column($productRows, 'sku', 'slug');
$thumbOf = static fn (string $sku): ?string => isset($bySku[$sku]['thumb_file_name']) ? $imageBase . rawurlencode((string) $bySku[$sku]['thumb_file_name']) : null;

$port = random_int(19000, 19999);
$origin = "http://127.0.0.1:$port";
$base = "$origin/lab3/web/";
$mailDir = testMailDirectory();
[$server, $log] = startServer($php, $root, $db, $port, ['E2E_WEB' => '1', 'MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $mailDir, 'PRODUCT_IMAGE_DIR' => $imageDir, 'NOTIFICATION_POLL_SECONDS' => '0']);

/** Minimal API client: one cookie jar (registered temporary file) per account. */
$api = new class ($origin . '/lab3/api/v1') {
    private array $jars = [];
    private array $csrf = [];
    public function __construct(private string $base) {}
    public function call(string $who, string $method, string $path, ?array $body = null): array
    {
        $jar = $this->jars[$who] ??= createTestTempFile('dmdck');
        $curl = curl_init($this->base . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($method !== 'GET' && isset($this->csrf[$who])) {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf[$who];
        }
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 60]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body === [] ? new stdClass() : $body));
        }
        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return [$status, is_array($decoded) ? $decoded : []];
    }
    public function login(string $who, string $email, string $password): int
    {
        [$status, $body] = $this->call($who, 'POST', '/auth/session', ['email' => $email, 'password' => $password]);
        $this->csrf[$who] = $body['data']['csrfToken'] ?? null;
        return $status;
    }
};
/** Fetches a URL; returns [status, content type, body]. */
$fetch = static function (string $url): array {
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    $body = (string) curl_exec($curl);
    $result = [(int) curl_getinfo($curl, CURLINFO_HTTP_CODE), (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE), $body];
    curl_close($curl);
    return $result;
};
$idem = static fn (): string => 'rc4ui-' . bin2hex(random_bytes(8));
$variantOf = static function (string $sku) use ($bySku, $api): array {
    [, $body] = $api->call('anon', 'GET', '/catalog/products/' . rawurlencode((string) ($bySku[$sku]['slug'] ?? '')));
    foreach ($body['data']['variants'] ?? [] as $variant) {
        if (($variant['stockBand'] ?? '') === 'out_of_stock') {
            continue;
        }
        if (($variant['colors'] ?? []) === []) {
            return ['variantId' => (int) $variant['id'], 'color' => ''];
        }
        foreach ($variant['colors'] as $color) {
            if (($color['stockBand'] ?? '') !== 'out_of_stock') {
                return ['variantId' => (int) $variant['id'], 'color' => (string) $color['name']];
            }
        }
    }
    return ['variantId' => 0, 'color' => ''];
};

// Purchased: two products with a photo and one without (LT-HP-EB840G7 has no suitable photo).
$bought = ['PH-SAM-S23', 'LT-APL-MBA-M4', 'LT-HP-EB840G7'];
$noPhotoSku = 'LT-HP-EB840G7';
$cartSkus = ['PH-GOO-PIX9', 'LT-APL-MBA-M4'];

$session = null;
try {
    rc4Section('Synthetic purchase through the API');
    $setup = [];
    $setup[] = 'login customer ' . $api->login('customer', $accounts['customer']['email'], $accounts['customer']['password']);
    $setup[] = 'login staff ' . $api->login('staff', $accounts['staff']['email'], $accounts['staff']['password']);
    foreach ($bought as $sku) {
        $v = $variantOf($sku);
        [$s, $b] = $api->call('customer', 'POST', '/me/cart/items', ['variantId' => $v['variantId'], 'color' => $v['color'], 'quantity' => 1]);
        $setup[] = "cart $sku $s " . ($b['error']['code'] ?? '');
    }
    [, $cart] = $api->call('customer', 'GET', '/me/cart');
    [$s, $b] = $api->call('customer', 'POST', '/orders', ['fulfilment' => 'pickup', 'paymentMethod' => 'evc_plus', 'expectedTotal' => $cart['data']['total'] ?? $cart['data']['subtotal'] ?? '0', 'idempotencyKey' => $idem()]);
    $orderId = (int) ($b['data']['id'] ?? 0);
    $setup[] = "order $s " . ($b['error']['code'] ?? '');
    [$s, $b] = $api->call('customer', 'POST', "/orders/$orderId/payments", ['method' => 'evc_plus', 'scenario' => 'success', 'idempotencyKey' => $idem()]);
    $setup[] = "pay $s " . ($b['error']['code'] ?? '');
    foreach (['preparing', 'ready_for_pickup'] as $status) {
        [$s, $b] = $api->call('staff', 'POST', "/orders/$orderId/status", ['status' => $status]);
        $setup[] = "status $status $s " . ($b['error']['code'] ?? '');
    }
    [, $b] = $api->call('staff', 'GET', "/orders/$orderId");
    $unitIds = [];
    foreach ($b['data']['items'] ?? [] as $item) {
        foreach ($item['units'] ?? [] as $unit) {
            $unitIds[] = (int) $unit['id'];
        }
    }
    [$s, $b] = $api->call('staff', 'POST', "/orders/$orderId/handover", ['confirmHandover' => true, 'unitIds' => $unitIds]);
    $setup[] = "handover $s " . ($b['error']['code'] ?? '') . ' units ' . count($unitIds);
    $s23Warranty = (int) $pdo->query('SELECT w.id FROM warranties w JOIN product_items pi ON pi.id = w.product_item_id JOIN products p ON p.id = pi.product_id JOIN customers c ON c.id = w.customer_id JOIN users u ON u.id = c.user_id
        WHERE p.sku = \'PH-SAM-S23\' AND u.email = ' . $pdo->quote($accounts['customer']['email']))->fetchColumn();
    [$s, $b] = $api->call('customer', 'POST', "/warranties/$s23Warranty/claims", ['description' => 'The screen flickers after the last update (synthetic RC4 test claim).']);
    $claimId = (int) ($b['data']['id'] ?? 0);
    $setup[] = "claim $s " . ($b['error']['code'] ?? '');
    [$s, $b] = $api->call('staff', 'POST', "/claims/$claimId/decision", ['decision' => 'approved']);
    $setup[] = "approve $s " . ($b['error']['code'] ?? '');
    [$s, $b] = $api->call('staff', 'POST', "/claims/$claimId/repairs", ['status' => 'requested']);
    $setup[] = "repair $s " . ($b['error']['code'] ?? '');
    // A second claim (MacBook Air M4), approved and sent for replacement: the replacement screens.
    $m4Warranty = (int) $pdo->query('SELECT w.id FROM warranties w JOIN product_items pi ON pi.id = w.product_item_id JOIN products p ON p.id = pi.product_id JOIN customers c ON c.id = w.customer_id JOIN users u ON u.id = c.user_id
        WHERE p.sku = \'LT-APL-MBA-M4\' AND u.email = ' . $pdo->quote($accounts['customer']['email']))->fetchColumn();
    [$s, $b] = $api->call('customer', 'POST', "/warranties/$m4Warranty/claims", ['description' => 'The keyboard stopped responding (synthetic RC4 test claim).']);
    $claim2Id = (int) ($b['data']['id'] ?? 0);
    $setup[] = "claim2 $s " . ($b['error']['code'] ?? '');
    [$s, $b] = $api->call('staff', 'POST', "/claims/$claim2Id/decision", ['decision' => 'approved']);
    $setup[] = "approve2 $s " . ($b['error']['code'] ?? '');
    [$s, $b] = $api->call('staff', 'POST', "/claims/$claim2Id/replacements", []);
    $setup[] = "replacement $s " . ($b['error']['code'] ?? '');
    foreach ($cartSkus as $sku) {
        $v = $variantOf($sku);
        [$s, $b] = $api->call('customer', 'POST', '/me/cart/items', ['variantId' => $v['variantId'], 'color' => $v['color'], 'quantity' => 1]);
        $setup[] = "cart2 $sku $s " . ($b['error']['code'] ?? '');
    }
    $warrantyCount = (int) $pdo->query('SELECT COUNT(*) FROM warranties w JOIN customers c ON c.id = w.customer_id JOIN users u ON u.id = c.user_id WHERE u.email = ' . $pdo->quote($accounts['customer']['email']))->fetchColumn();
    $repairCount = (int) $pdo->query('SELECT COUNT(*) FROM repairs WHERE claim_id = ' . $claimId)->fetchColumn();
    $replacementCount = (int) $pdo->query('SELECT COUNT(*) FROM replacements WHERE claim_id = ' . $claim2Id)->fetchColumn();
    rc4Check('Order paid (simulated) and handed over, three warranties, a claim with a repair, a claim with a replacement, a new cart', $orderId > 0 && $warrantyCount === 3 && $claimId > 0 && $repairCount === 1
        && $replacementCount === 1 && !preg_grep('/^(cart2?|order|pay|status|handover|claim2?|approve2?|repair|replacement) [^ ]+ (4|5)\d\d/', $setup), implode('; ', $setup));

    // ---------------------------------------------------------- photos: API
    rc4Section('Product photos: catalogue and record APIs');
    $manifestSkus = array_keys($manifestBySku);
    sort($manifestSkus);
    $all = array_merge($manifestSkus, $missingSkus);
    sort($all);
    $sortedStore = $storeSkus;
    sort($sortedStore);
    rc4Check('The manifest covers every store product exactly once (' . count($manifestSkus) . ' photos, ' . count($missingSkus) . ' listed without a photo)',
        $all === $sortedStore && count($manifestSkus) >= 35, json_encode(array_values(array_diff($sortedStore, $all))) . ' / ' . json_encode(array_values(array_diff($all, $sortedStore))));
    $cards = [];
    for ($page = 1; $page <= 3; $page++) {
        [, $b] = $api->call('anon', 'GET', '/catalog/products?perPage=48&page=' . $page);
        $cards = array_merge($cards, $b['data'] ?? []);
        if ($page >= (int) ($b['meta']['pages'] ?? 1)) {
            break;
        }
    }
    $wrong = [];
    $served = 0;
    foreach ($cards as $card) {
        $sku = $slugToSku[$card['slug']] ?? '?';
        $entry = $manifestBySku[$sku] ?? null;
        if ($entry === null) {
            if ($card['image'] !== null) {
                $wrong[] = "$sku has a picture but no reviewed photo";
            }
            continue;
        }
        $id = substr((string) hash_file('sha256', $manifestDir . $entry['file']), 0, 32);
        $thumbUrl = (string) ($card['image']['thumbUrl'] ?? '');
        $url = (string) ($card['image']['url'] ?? '');
        if ($thumbUrl !== $imageBase . $id . '-thumb.webp' || $url !== $imageBase . $id . '.webp') {
            $wrong[] = "$sku: $url";
            continue;
        }
        [$s1, $type1, $body1] = $fetch($origin . $url);
        [$s2, $type2, $body2] = $fetch($origin . $thumbUrl);
        if ($s1 !== 200 || $s2 !== 200 || !str_contains($type1, 'image/webp') || !str_contains($type2, 'image/webp')
            || !hash_equals((string) hash_file('sha256', $manifestDir . $entry['file']), hash('sha256', $body1))
            || !hash_equals((string) hash_file('sha256', $manifestDir . $entry['thumb']), hash('sha256', $body2))) {
            $wrong[] = "$sku served $s1/$s2 $type1";
            continue;
        }
        $served++;
    }
    rc4Check('Catalogue API: each of the ' . count($manifestSkus) . ' products with a reviewed photo gets exactly that photo (same bytes, WebP, photo and thumbnail); the others get no picture at all',
        array_diff($storeSkus, array_map(static fn ($c) => $slugToSku[$c['slug']] ?? '?', $cards)) === [] && $served === count($manifestSkus) && $wrong === [], count($cards) . ' cards, ' . $served . ' served; ' . implode('; ', $wrong));
    // RC4 photo review: the withdrawn photos are never served; the T14 and M1 Pro cards show their replacements.
    $withdrawnNames = array_column($manifest['withdrawn'] ?? [], 'fileName');
    $servedNames = array_map(static fn ($c) => basename((string) ($c['image']['url'] ?? '')), $cards);
    $cardName = static function (string $sku) use ($cards, $slugToSku): string {
        $card = array_values(array_filter($cards, static fn ($c) => ($slugToSku[$c['slug']] ?? '') === $sku))[0] ?? [];
        return basename((string) ($card['image']['url'] ?? ''));
    };
    $entryName = static fn (string $sku): string => isset($manifestBySku[$sku]) ? substr((string) hash_file('sha256', $manifestDir . $manifestBySku[$sku]['file']), 0, 32) . '.webp' : '?';
    rc4Check('No withdrawn photo is served (RC3 ThinkPad T14 Gen 2 AMD, earlier MacBook Pro 14-inch 2021); the T14 and M1 Pro show their reviewed replacements',
        count($withdrawnNames) === 2 && array_intersect($withdrawnNames, $servedNames) === []
        && $cardName('LT-LEN-T14') === $entryName('LT-LEN-T14') && str_ends_with((string) ($manifestBySku['LT-LEN-T14']['source'] ?? ''), 'File:ThinkPad_T14.jpg')
        && $cardName('LT-APL-MBP-M1PRO') === $entryName('LT-APL-MBP-M1PRO') && str_contains((string) ($manifestBySku['LT-APL-MBP-M1PRO']['source'] ?? ''), 'Apple_Macbook_Pro_14%22_2021'),
        json_encode([$withdrawnNames, $cardName('LT-LEN-T14'), $cardName('LT-APL-MBP-M1PRO')]));
    $hasImage = static fn (?array $record, string $path = 'image'): ?string => $path === 'product.image' ? ($record['product']['image'] ?? null) : ($record['image'] ?? null);
    [, $b] = $api->call('customer', 'GET', '/me/cart');
    $lines = $b['data']['lines'] ?? $b['data']['items'] ?? [];
    $idToSku = array_column($productRows, 'sku', 'id');
    $lineImages = array_map(static fn ($l) => [$idToSku[(int) ($l['productId'] ?? 0)] ?? '?', $l['image'] ?? null], $lines);
    rc4Check('Cart API: each line carries its product thumbnail', count($lines) === 2 && array_column($lineImages, 0) === $cartSkus
        && array_column($lineImages, 1) === array_map($thumbOf, $cartSkus) && !in_array(null, array_column($lineImages, 1), true), json_encode($lineImages));
    [, $b] = $api->call('customer', 'GET', '/warranties');
    $byProduct = [];
    foreach ($b['data'] ?? [] as $w) {
        $byProduct[(int) ($w['productId'] ?? 0)] = array_key_exists('image', $w) ? $w['image'] : 'absent';
    }
    $expected = [];
    foreach ($bought as $sku) {
        $expected[(int) $bySku[$sku]['id']] = $thumbOf($sku);
    }
    ksort($byProduct);
    ksort($expected);
    rc4Check('Warranties API: productId and the thumbnail (null for the model without a photo)', $byProduct === $expected, json_encode([$byProduct, $expected]));
    [, $b] = $api->call('customer', 'GET', '/me/devices');
    $devices = array_column($b['data'] ?? [], 'image', 'productId');
    ksort($devices);
    rc4Check('My devices API: the same thumbnails', $devices === $expected, json_encode($devices));
    [, $b] = $api->call('customer', 'GET', '/claims');
    $claimImages = array_column($b['data'] ?? [], 'image');
    sort($claimImages);
    $wantClaims = [$thumbOf('PH-SAM-S23'), $thumbOf('LT-APL-MBA-M4')];
    sort($wantClaims);
    rc4Check('Claims API: each claim carries its product\'s thumbnail (Galaxy S23, MacBook Air M4)', $claimImages === $wantClaims, json_encode($claimImages));
    [, $b] = $api->call('customer', 'GET', '/replacements');
    [, $staffReplacements] = $api->call('staff', 'GET', '/replacements');
    [, $one] = $api->call('staff', 'GET', '/replacements/' . (int) ($staffReplacements['data'][0]['id'] ?? 0));
    rc4Check('Replacements API (customer, staff, detail): product.image is the MacBook Air M4 thumbnail', $hasImage($b['data'][0] ?? null, 'product.image') === $thumbOf('LT-APL-MBA-M4')
        && $hasImage($staffReplacements['data'][0] ?? null, 'product.image') === $thumbOf('LT-APL-MBA-M4') && $hasImage($one['data'] ?? null, 'product.image') === $thumbOf('LT-APL-MBA-M4'), json_encode([$b['data'][0]['product'] ?? null, $one['data']['product'] ?? null]));
    [, $b] = $api->call('customer', 'GET', '/repairs');
    [, $staffRepairs] = $api->call('staff', 'GET', '/repairs');
    rc4Check('Repairs API (customer and staff): product.image is the Galaxy S23 thumbnail', $hasImage($b['data'][0] ?? null, 'product.image') === $thumbOf('PH-SAM-S23')
        && $hasImage($staffRepairs['data'][0] ?? null, 'product.image') === $thumbOf('PH-SAM-S23'), json_encode([$b['data'][0]['product'] ?? null, $staffRepairs['data'][0]['product'] ?? null]));
    [, $b] = $api->call('customer', 'GET', '/orders');
    $first = $b['data'][0] ?? [];
    $firstSku = array_search((int) ($first['firstProductId'] ?? 0), array_map(static fn ($r) => (int) $r['id'], $bySku), true);
    rc4Check('Orders API: firstProductId and the thumbnail of that product', is_string($firstSku) && in_array($firstSku, $bought, true) && ($first['image'] ?? 'absent') === $thumbOf($firstSku), json_encode($first));
    [, $b] = $api->call('staff', 'GET', '/products?limit=100');
    $products = array_column($b['data'] ?? [], 'image', 'id');
    $productsOk = $products !== [];
    foreach ($products as $productId => $image) {
        $sku = array_search((int) $productId, array_map(static fn ($r) => (int) $r['id'], $bySku), true);
        if ($image !== ($sku === false ? null : $thumbOf((string) $sku))) {
            $productsOk = false;
        }
    }
    rc4Check('Products API (staff): every product carries its own thumbnail, or null', $productsOk && ($products[(int) $bySku['PH-SAM-S23']['id']] ?? null) === $thumbOf('PH-SAM-S23'), count($products) . ' products');
    [, $b] = $api->call('staff', 'GET', '/warranties?limit=100');
    rc4Check('Warranties API (staff): the record without a photo has image null, not a generic picture', in_array(null, array_column($b['data'] ?? [], 'image'), true)
        && in_array($thumbOf('PH-SAM-S23'), array_column($b['data'] ?? [], 'image'), true));

    // ---------------------------------------------------------- browser
    $osDarkPrefs = ['ui.systemUsesDarkTheme' => 1, 'layout.css.prefers-color-scheme.content-override' => 0];
    $session = $isFirefox ? new FirefoxSession($firefoxPath, 1440, 900, $osDarkPrefs) : new EdgeSession($edgePath, 1440, 900);
    // Errors, and the theme the page had when <body> first appeared (a later change would be a flash).
    $recorder = <<<'JS'
window.__rc4Errors = []; window.__rc4ThemeAtBody = null;
const __rc4Err = console.error.bind(console);
console.error = (...a) => { window.__rc4Errors.push('console: ' + a.map(String).join(' ')); __rc4Err(...a); };
addEventListener('error', (e) => window.__rc4Errors.push('error: ' + (e.message || (e.target && (e.target.src || e.target.href)) || 'resource')), true);
addEventListener('unhandledrejection', (e) => window.__rc4Errors.push('rejection: ' + ((e.reason && e.reason.message) || e.reason)));
new MutationObserver((records, observer) => {
    if (document.body) { window.__rc4ThemeAtBody = document.documentElement.getAttribute('data-theme') || ''; observer.disconnect(); }
}).observe(document, { childList: true, subtree: true });
JS;
    if ($isFirefox) {
        $session->send('script.addPreloadScript', ['functionDeclaration' => '() => { ' . $recorder . ' }']);
    } else {
        $session->send('Page.addScriptToEvaluateOnNewDocument', ['source' => $recorder]);
        // The operating system asks for dark mode: the shop must still open in light mode.
        $session->send('Emulation.setEmulatedMedia', ['features' => [['name' => 'prefers-color-scheme', 'value' => 'dark'], ['name' => 'prefers-reduced-motion', 'value' => 'reduce']]]);
    }
    $viewport = static function (int $width, int $height = 900) use ($session, $isFirefox): void {
        $isFirefox ? $session->setViewport($width, $height)
            : $session->send('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => $width < 800]);
    };
    $js = static fn (string $expression): mixed => $session->evaluate($expression);
    $json = static fn (string $expression): array => json_decode((string) $session->evaluate('JSON.stringify(' . $expression . ')'), true) ?: [];
    $storeReady = 'document.documentElement.dataset.storeReady === "true"';
    $workspaceReady = 'document.querySelector("#headerName") && document.querySelector("#headerName").textContent.trim() !== "—" && !document.querySelector(".skeleton-row, .is-loading, [aria-busy=\'true\']")';
    $open = static function (string $query, string $ready, float $timeout = 25) use ($session, $base): bool {
        $session->navigate($base . $query);
        return (bool) $session->waitFor('(' . $ready . ')', $timeout);
    };
    $clearCookies = static function () use ($session, $isFirefox): void {
        $isFirefox ? $session->send('storage.deleteCookies', []) : $session->send('Network.clearBrowserCookies');
    };
    $storage = static function (array $items) use ($js): void {
        $script = 'localStorage.clear();';
        foreach ($items as $k => $v) {
            $script .= ' localStorage.setItem(' . json_encode($k) . ', ' . json_encode($v) . ');';
        }
        $js('(() => { ' . $script . ' return true; })()');
    };
    $signIn = static function (string $key, string $landing = '') use ($session, $base, $clearCookies, $js, &$accounts, $workspaceReady): bool {
        $clearCookies();
        $session->navigate($base . '?page=login');
        $session->waitFor('document.querySelector("#loginForm") !== null', 20);
        $js('(() => { const f = document.querySelector("#loginForm"); f.querySelector("[name=email]").value = ' . json_encode($accounts[$key]['email'])
            . '; f.querySelector("[name=password]").value = ' . json_encode($accounts[$key]['password']) . '; f.requestSubmit(); return true; })()');
        return (bool) $session->waitFor('!location.search.includes("page=login") && ' . ($landing !== '' ? 'location.search.includes(' . json_encode($landing) . ') && ' : '') . $workspaceReady, 25);
    };
    /** Script errors, failed assets, broken images and sideways overflow on the current page. */
    $problems = static function () use ($js): string {
        return (string) $js('(() => {
            const out = [...(window.__rc4Errors || [])];
            const d = document.documentElement;
            if (d.scrollWidth > d.clientWidth + 1) out.push("overflow " + d.scrollWidth + ">" + d.clientWidth);
            for (const img of document.images) if (img.complete && img.getAttribute("src") && img.naturalWidth === 0) out.push("broken image " + img.getAttribute("src"));
            for (const entry of performance.getEntriesByType("resource")) {
                if (typeof entry.responseStatus === "number" && entry.responseStatus >= 400 && /\/assets\/|\/uploads\//.test(entry.name)) out.push("asset " + entry.responseStatus + " " + entry.name);
            }
            return out.join(" | ");
        })()');
    };
    /** Loads every picture on the page (lazy ones too) and describes them. */
    $pictures = static function () use ($js): array {
        $raw = $js(<<<'JS'
(async () => {
    document.querySelectorAll('img[loading="lazy"]').forEach((i) => { i.loading = "eager"; });
    const until = Date.now() + 10000;
    while (Date.now() < until && ![...document.images].every((i) => i.complete)) await new Promise((r) => setTimeout(r, 150));
    const src = (i) => new URL(i.currentSrc || i.src, location.href).pathname;
    const imgs = [...document.images].filter((i) => i.getAttribute("src"));
    const photos = imgs.filter((i) => src(i).includes("/uploads/products/"));
    const urls = [...new Set(photos.map(src))];
    const bad = (await Promise.all(urls.map(async (u) => {
        try { const r = await fetch(u, { cache: "no-store" }); return r.ok && /image\/webp/.test(r.headers.get("content-type") || "") ? "" : u + " " + r.status; } catch (e) { return u + " " + e.message; }
    }))).filter(Boolean);
    return JSON.stringify({
        photos: urls, photoCount: photos.filter((i) => i.naturalWidth > 0).length,
        drawings: imgs.filter((i) => /assets\/images\/(products\/|product-default)/.test(src(i))).map((i) => src(i).split("/").pop()),
        notContained: photos.filter((i) => getComputedStyle(i).objectFit !== "contain").map((i) => (i.className || i.parentElement.className) + ": " + getComputedStyle(i).objectFit),
        // RC4: the picture as drawn (object-fit inside the content box) must lie inside every
        // ancestor that clips it (overflow hidden or clip on that axis); scroll containers
        // are left out, their content can be scrolled into view.
        clipped: imgs.filter((i) => i.naturalWidth > 0 && (src(i).includes("/uploads/products/") || /assets\/images\/(products\/|product-default)/.test(src(i)))).map((i) => {
            const r = i.getBoundingClientRect();
            if (r.width === 0 || r.height === 0) return "";
            const cs = getComputedStyle(i);
            const px = (v) => parseFloat(v) || 0;
            const l = px(cs.paddingLeft) + px(cs.borderLeftWidth), t = px(cs.paddingTop) + px(cs.borderTopWidth);
            const bw = r.width - l - px(cs.paddingRight) - px(cs.borderRightWidth), bh = r.height - t - px(cs.paddingBottom) - px(cs.borderBottomWidth);
            let w = bw, h = bh;
            if (cs.objectFit === "contain" || cs.objectFit === "scale-down") {
                const k = Math.min(bw / i.naturalWidth, bh / i.naturalHeight, cs.objectFit === "scale-down" ? 1 : Infinity);
                w = i.naturalWidth * k; h = i.naturalHeight * k;
            }
            const x = r.left + l + (bw - w) / 2, y = r.top + t + (bh - h) / 2;
            for (let a = i.parentElement; a && a !== document.body; a = a.parentElement) {
                const ac = getComputedStyle(a);
                const clipX = /hidden|clip/.test(ac.overflowX), clipY = /hidden|clip/.test(ac.overflowY);
                if (!clipX && !clipY) continue;
                const b = a.getBoundingClientRect();
                const left = b.left + px(ac.borderLeftWidth), right = b.right - px(ac.borderRightWidth);
                const top = b.top + px(ac.borderTopWidth), bottom = b.bottom - px(ac.borderBottomWidth);
                if ((clipX && (x < left - 1 || x + w > right + 1)) || (clipY && (y < top - 1 || y + h > bottom + 1))) {
                    return src(i).split("/").pop() + " drawn " + Math.round(w) + "x" + Math.round(h) + " at " + Math.round(x - left) + "," + Math.round(y - top)
                        + " in " + (a.className || a.tagName) + " " + Math.round(right - left) + "x" + Math.round(bottom - top);
                }
            }
            return "";
        }).filter(Boolean),
        broken: imgs.filter((i) => i.complete && i.naturalWidth === 0).map((i) => i.getAttribute("src")),
        bad
    });
})()
JS);
        return json_decode((string) $raw, true) ?: [];
    };
    $skusOf = static fn (array $urls): array => array_values(array_unique(array_map(static fn (string $u): string => $urlToSku[$u] ?? ('unknown ' . $u), $urls)));
    $menuState = 'JSON.stringify((() => {
        const d = document.querySelector("#accountDropdown");
        const items = [...d.querySelectorAll(".account-dropdown-list a, .account-dropdown-list button")];
        const r = d.getBoundingClientRect();
        return { open: !d.hidden, items: items.map((e) => e.textContent.trim()), hrefs: items.map((e) => e.getAttribute("href") || e.id),
            avatar: document.querySelector("#accountMenuAvatar").textContent.trim(), name: document.querySelector("#accountMenuName").textContent.trim(),
            role: document.querySelector("#accountMenuRole").textContent.trim(), text: d.textContent.replace(/\s+/g, " ").trim(),
            left: Math.round(r.left), right: Math.round(r.right), width: innerWidth,
            visible: items.every((e) => { const b = e.getBoundingClientRect(); return b.width > 0 && b.height > 0 && b.right <= innerWidth + 1 && b.left >= -1; }) };
    })())';
    $openMenu = static function () use ($session, $js, $menuState): array {
        $js('(() => { const d = document.querySelector("#accountDropdown"); if (d.hidden) document.querySelector("#accountMenuButton").click(); return true; })()');
        $session->waitFor('!document.querySelector("#accountDropdown").hidden', 5);
        usleep(300000);
        return json_decode((string) $js($menuState), true) ?: [];
    };
    $initials = static function (string $name): string {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        return strtoupper(substr($parts[0] ?? '', 0, 1) . (count($parts) > 1 ? substr((string) end($parts), 0, 1) : ''));
    };

    $session->navigate($base . '?page=home');
    $storage([]);

    // ---------------------------------------------------------- theme
    rc4Section('Theme: light by default, dark on request, remembered');
    $osDark = $js('matchMedia("(prefers-color-scheme: dark)").matches') === true;
    echo $osDark ? "  INFO  the browser reports the operating system colour scheme as dark\n" : "  INFO  this browser could not emulate a dark operating system colour scheme\n";
    $first = [];
    foreach (['?page=home' => $storeReady, '?page=login' => 'document.querySelector("#loginForm") !== null', '?page=verify' => 'document.readyState === "complete"', '?page=shop&category=smartphones' => $storeReady] as $query => $ready) {
        $open($query, $ready);
        $first[$query] = [$js('document.documentElement.dataset.theme'), $js('window.__rc4ThemeAtBody'), $js('localStorage.getItem("dammaanad-theme")')];
    }
    $allLight = array_filter($first, static fn ($v) => $v[0] !== 'light' || $v[1] !== 'light' || $v[2] !== null) === [];
    rc4Check('First visit, nothing saved' . ($osDark ? ', system colour scheme dark' : '') . ': home, sign-in, warranty check and shop are light from the first paint, and nothing is saved', $allLight, json_encode($first));
    $iconsLight = $json('[...document.querySelectorAll(".theme-toggle")].map((b) => [b.getAttribute("aria-pressed"), b.querySelector("use")?.getAttribute("href")])');
    rc4Check('The header toggle offers dark mode (moon icon, not pressed)', $iconsLight !== [] && $iconsLight[0][0] === 'false' && str_ends_with((string) $iconsLight[0][1], '#moon'), json_encode($iconsLight));
    $open('?page=home', $storeReady);
    $js('document.querySelector(".theme-toggle").click(); true');
    usleep(200000);
    $afterToggle = [$js('document.documentElement.dataset.theme'), $js('localStorage.getItem("dammaanad-theme")'), $js('getComputedStyle(document.body).backgroundColor')];
    rc4Check('Header toggle: dark applies at once and is saved', $afterToggle[0] === 'dark' && $afterToggle[1] === 'dark', json_encode($afterToggle));
    $open('?page=home', $storeReady);
    $reload = [$js('document.documentElement.dataset.theme'), $js('window.__rc4ThemeAtBody')];
    $open('?page=login', 'document.querySelector("#loginForm") !== null');
    $login = [$js('document.documentElement.dataset.theme'), $js('window.__rc4ThemeAtBody')];
    rc4Check('Dark survives a reload and opens the sign-in page dark, with no light flash (dark before the body is drawn)', $reload === ['dark', 'dark'] && $login === ['dark', 'dark'], json_encode([$reload, $login]));
    $signedIn = $signIn('customer');
    $workspace = [$js('document.documentElement.dataset.theme'), $js('window.__rc4ThemeAtBody')];
    rc4Check('Signed in: the customer dashboard is dark from the first paint', $signedIn && $workspace === ['dark', 'dark'], json_encode($workspace));
    $openMenu();
    $js('document.querySelector("#logoutButton").click(); true');
    $out = (bool) $session->waitFor('location.search.includes("page=login") && document.querySelector("#loginForm") !== null', 20);
    $afterLogout = [$js('document.documentElement.dataset.theme'), $js('localStorage.getItem("dammaanad-theme")')];
    $signIn('customer');
    $afterLogin = $js('document.documentElement.dataset.theme');
    rc4Check('Dark is kept after signing out (sign-in page) and signing in again', $out && $afterLogout === ['dark', 'dark'] && $afterLogin === 'dark', json_encode([$out, $afterLogout, $afterLogin]));
    $open('?page=module&module=settings', $workspaceReady . ' && document.querySelector("#settingsForm") !== null');
    $radios = $json('[...document.querySelectorAll("#settingsForm [name=theme]")].map((r) => [r.value, r.checked, r.closest("label").textContent.replace(/\s+/g, " ").trim()])');
    rc4Check('Settings > Appearance lists Light before Dark, with Dark selected', array_column($radios, 0) === ['light', 'dark'] && ($radios[1][1] ?? false) === true && preg_match('/^(Light|Iftiin)/', (string) ($radios[0][2] ?? '')) === 1, json_encode($radios));
    $js('document.querySelector(".topbar .theme-toggle, header .theme-toggle").click(); true');
    usleep(200000);
    $synced = [$js('document.documentElement.dataset.theme'), $js('document.querySelector("#settingsForm [name=theme][value=light]").checked'), $js('localStorage.getItem("dammaanad-theme")')];
    $js('document.querySelector("#settingsForm [name=theme][value=dark]").click(); true');
    usleep(200000);
    $radioDark = [$js('document.documentElement.dataset.theme'), $js('localStorage.getItem("dammaanad-theme")'), $js('document.querySelector(".theme-toggle").getAttribute("aria-pressed")')];
    $js('document.querySelector("#settingsForm [name=theme][value=light]").click(); true');
    usleep(200000);
    $radioLight = [$js('document.documentElement.dataset.theme'), $js('localStorage.getItem("dammaanad-theme")')];
    rc4Check('The header toggle and the Settings choice stay in step and both save the choice', $synced === ['light', true, 'light'] && $radioDark === ['dark', 'dark', 'true'] && $radioLight === ['light', 'light'], json_encode([$synced, $radioDark, $radioLight]));
    $open('?page=home', $storeReady);
    rc4Check('Light chosen in Settings is used by the shop as well', $js('document.documentElement.dataset.theme') === 'light' && $js('window.__rc4ThemeAtBody') === 'light');
    $clearCookies();

    // ---------------------------------------------------------- account menu
    rc4Section('Account menu (every role, English and Somali)');
    foreach (['admin', 'manager', 'staff', 'customer'] as $key) {
        $storage(['dammaanad-language' => 'en', 'dammaanad-theme' => 'light']);
        $signedIn = $signIn($key);
        $menu = $openMenu();
        $person = $accounts[$key];
        rc4Check("{$person['roleEn']}: avatar, full name and role, then exactly My profile, Settings and Sign out", $signedIn && ($menu['open'] ?? false)
            && ($menu['items'] ?? []) === ['My profile', 'Settings', 'Sign out'] && ($menu['name'] ?? '') === $person['name'] && ($menu['role'] ?? '') === $person['roleEn']
            && ($menu['avatar'] ?? '') === $initials($person['name']) && ($menu['hrefs'] ?? []) === ['?page=module&module=profile', '?page=module&module=settings', 'logoutButton'], json_encode($menu));
        rc4Check("{$person['roleEn']}: no Change password entry and no email address in the menu", stripos((string) ($menu['text'] ?? ''), 'password') === false && !str_contains((string) ($menu['text'] ?? ''), '@'), (string) ($menu['text'] ?? ''));
        $js('localStorage.setItem("dammaanad-language", "so"); true');
        $open('?page=dashboard', $workspaceReady);
        $menuSo = $openMenu();
        rc4Check("{$person['roleEn']} in Somali: Xogtayda, Dejinta, Ka bax and the role {$person['roleSo']}", ($menuSo['items'] ?? []) === ['Xogtayda', 'Dejinta', 'Ka bax'] && ($menuSo['role'] ?? '') === $person['roleSo']
            && stripos((string) ($menuSo['text'] ?? ''), 'furaha sirta') === false, json_encode($menuSo));
        $issues = $problems();
        rc4Check("{$person['roleEn']}: no script errors, failed assets or overflow on the dashboard", $issues === '', $issues);
    }
    $js('localStorage.setItem("dammaanad-language", "en"); true');
    $open('?page=module&module=settings', $workspaceReady . ' && document.querySelector("#settingsForm") !== null');
    $openMenu();
    $js('document.querySelector("#accountDropdown a[href*=\"module=settings\"]").click(); true');
    rc4Check('The menu\'s Settings entry opens Settings with the password section', (bool) $session->waitFor('location.search.includes("module=settings") && document.querySelector("#change-password #passwordForm") !== null', 15));
    $viewport(390, 844);
    $open('?page=dashboard', $workspaceReady);
    $mobileMenu = $openMenu();
    $issues = $problems();
    rc4Check('390 px: the menu opens inside the screen with its three entries and no sideways overflow', ($mobileMenu['items'] ?? []) === ['My profile', 'Settings', 'Sign out'] && ($mobileMenu['visible'] ?? false)
        && ($mobileMenu['left'] ?? -1) >= 0 && ($mobileMenu['right'] ?? 9999) <= ($mobileMenu['width'] ?? 0) && $issues === '', json_encode($mobileMenu) . ' ' . $issues);
    $viewport(1440);

    // ---------------------------------------------------------- profile and settings
    rc4Section('Profile and Settings > Security > Change password');
    $storage(['dammaanad-language' => 'en', 'dammaanad-theme' => 'light']);
    $signIn('customer');
    $open('?page=module&module=profile', $workspaceReady . ' && document.querySelector("#profileForm") !== null');
    $profile = $json('{ form: !!document.querySelector("#passwordForm"), link: document.querySelector("a[href$=\"module=settings#change-password\"]")?.textContent.trim() || "", fields: [...document.querySelectorAll("#profileForm [name]")].map((f) => f.name) }');
    rc4Check('My profile shows personal details only: no password form, a link to the security settings', !($profile['form'] ?? true) && ($profile['link'] ?? '') === 'Open security settings' && in_array('fullName', $profile['fields'] ?? [], true), json_encode($profile));
    // A change of the #fragment alone fires no load event: start from another screen.
    $open('?page=dashboard', $workspaceReady);
    $session->navigate($base . '?page=module&module=profile#change-password');
    rc4Check('The old profile#change-password link opens Settings at the password section', (bool) $session->waitFor('location.search.includes("module=settings") && location.hash === "#change-password" && document.querySelector("#change-password #passwordForm") !== null', 20));
    $open('?page=module&module=settings', $workspaceReady . ' && document.querySelector("#change-password #passwordForm") !== null');
    $section = $json('(() => { const s = document.querySelector("#change-password"); const f = s.querySelector("#passwordForm"); return {
        inSecurity: !!s.closest(".settings-security"), title: s.querySelector("h3")?.textContent.trim(), security: s.closest(".settings-security")?.querySelector("h2, .card-title")?.textContent.trim(),
        fields: [...f.querySelectorAll("input")].map((i) => [i.name, i.type, i.autocomplete, i.closest(".form-field, label, div")?.querySelector("label")?.textContent.trim() || ""]),
        submit: f.querySelector("[type=submit]")?.textContent.trim(), forms: document.querySelectorAll("#passwordForm").length,
        order: [...document.querySelectorAll(".settings-grid > *")].map((c) => c.id || c.querySelector("h2")?.textContent.trim() || c.className) }; })()');
    rc4Check('Settings > Security: Change password with Current, New and Confirm new password and an "Update password" button, once on the page',
        ($section['inSecurity'] ?? false) && ($section['title'] ?? '') === 'Change password' && array_column($section['fields'] ?? [], 0) === ['currentPassword', 'newPassword', 'confirmPassword']
        && array_unique(array_column($section['fields'] ?? [], 1)) === ['password'] && ($section['submit'] ?? '') === 'Update password' && ($section['forms'] ?? 0) === 1, json_encode($section));
    $submitPassword = static function (string $current, string $next, string $confirm) use ($js, $session): string {
        $js('(() => { const f = document.querySelector("#passwordForm"); f.querySelector(".form-error-slot").replaceChildren();
            const set = (n, v) => { const i = f.querySelector("[name=" + n + "]"); i.value = v; i.dispatchEvent(new Event("input", { bubbles: true })); };
            set("currentPassword", ' . json_encode($current) . '); set("newPassword", ' . json_encode($next) . '); set("confirmPassword", ' . json_encode($confirm) . ');
            f.requestSubmit(); return true; })()');
        $session->waitFor('document.querySelector("#passwordForm .form-error-slot").textContent.trim() !== "" || document.querySelector("#passwordForm [name=currentPassword]").value === ""', 15);
        usleep(300000);
        return trim((string) $js('document.querySelector("#passwordForm .form-error-slot").textContent'));
    };
    $old = $accounts['customer']['password'];
    $weak = $submitPassword($old, 'short', 'short');
    $mismatch = $submitPassword($old, 'Rc4-Settings-Change-7q!', 'Rc4-Settings-Change-8q!');
    $wrongCurrent = $submitPassword('Not-The-Password-5x!', 'Rc4-Settings-Change-7q!', 'Rc4-Settings-Change-7q!');
    $oldStillWorks = $api->login('check-old', $accounts['customer']['email'], $old);
    rc4Check('Weak, mismatched and wrong-current passwords are refused with a message, and the password is unchanged', str_contains($weak, 'needs') && str_contains($mismatch, 'do not match')
        && str_contains($wrongCurrent, 'incorrect') && in_array($oldStillWorks, [200, 201], true), json_encode([$weak, $mismatch, $wrongCurrent, $oldStillWorks]));
    $newPassword = newPassword();
    $success = $submitPassword($old, $newPassword, $newPassword);
    $stillSignedIn = (bool) $session->waitFor('location.search.includes("module=settings") && ' . $workspaceReady, 10);
    $newLogin = $api->login('check-new', $accounts['customer']['email'], $newPassword);
    $oldLogin = $api->login('check-old3', $accounts['customer']['email'], $old);
    rc4Check('A valid change works: the form clears, this device stays signed in, the new password signs in and the old one no longer does', $success === '' && $stillSignedIn
        && in_array($newLogin, [200, 201], true) && $oldLogin === 401, json_encode([$success, $stillSignedIn, $newLogin, $oldLogin]));
    $accounts['customer']['password'] = $newPassword;
    $js('localStorage.setItem("dammaanad-language", "so"); true');
    $open('?page=module&module=settings', $workspaceReady . ' && document.querySelector("#change-password #passwordForm") !== null');
    $somali = $json('{ title: document.querySelector("#changePasswordTitle")?.textContent.trim(), submit: document.querySelector("#passwordForm [type=submit]")?.textContent.trim(),
        security: [...document.querySelectorAll(".settings-security h2, .settings-security .card-title")].map((h) => h.textContent.trim()), theme: [...document.querySelectorAll("#settingsForm [name=theme]")].map((r) => r.closest("label").querySelector("strong").textContent.trim()) }');
    rc4Check('Somali: Ammaanka > Beddel furaha sirta, "Cusboonaysii furaha sirta", and Iftiin before Madow', ($somali['title'] ?? '') === 'Beddel furaha sirta' && ($somali['submit'] ?? '') === 'Cusboonaysii furaha sirta'
        && in_array('Ammaanka', $somali['security'] ?? [], true) && ($somali['theme'] ?? []) === ['Iftiin', 'Madow'], json_encode($somali));
    $issues = $problems();
    rc4Check('Settings: no script errors, failed assets or overflow', $issues === '', $issues);
    $viewport(390, 844);
    $open('?page=module&module=settings', $workspaceReady . ' && document.querySelector("#change-password #passwordForm") !== null');
    $js('document.querySelector("#change-password").scrollIntoView({ block: "start" }); true');
    usleep(300000);
    $mobile = $json('(() => { const f = document.querySelector("#passwordForm"); const r = f.getBoundingClientRect(); return { left: Math.round(r.left), right: Math.round(r.right), width: innerWidth,
        inputs: [...f.querySelectorAll("input, button")].every((i) => { const b = i.getBoundingClientRect(); return b.width > 0 && b.right <= innerWidth + 1; }) }; })()');
    $issues = $problems();
    rc4Check('390 px Settings: the password form fits the screen, no sideways overflow', ($mobile['inputs'] ?? false) && ($mobile['left'] ?? -1) >= 0 && ($mobile['right'] ?? 9999) <= ($mobile['width'] ?? 0) && $issues === '', json_encode($mobile) . ' ' . $issues);
    $viewport(1440);

    // ---------------------------------------------------------- forced change
    rc4Section('Mandatory password change after a reset');
    $storage(['dammaanad-language' => 'en', 'dammaanad-theme' => 'light']);
    $landed = $signIn('forced', 'module=profile') && (bool) $session->waitFor('document.querySelector("#change-password #passwordForm") !== null', 15);
    $forced = $json('{ banner: document.querySelector(".notice-banner[role=alert]")?.textContent.trim() || "", form: !!document.querySelector("#change-password #passwordForm"),
        label: document.querySelector("#passwordForm [name=currentPassword]")?.closest("div")?.querySelector("label")?.textContent.trim() || "", nav: [...document.querySelectorAll("#sidebarNav a")].map((a) => a.getAttribute("href")) }');
    rc4Check('Signing in with a temporary password lands on the mandatory change (banner, form, no other screens in the navigation)', $landed && ($forced['form'] ?? false) && str_contains((string) ($forced['banner'] ?? ''), 'new password')
        && ($forced['nav'] ?? []) !== [] && array_filter($forced['nav'] ?? [], static fn ($h) => !str_contains((string) $h, 'module=profile')) === [], json_encode($forced));
    $session->navigate($base . '?page=module&module=settings');
    rc4Check('Settings (and every other screen) still sends the account back to the mandatory change', (bool) $session->waitFor('location.search.includes("module=profile") && document.querySelector("#passwordForm") !== null', 15));
    $forcedNew = newPassword();
    $js('(() => { const f = document.querySelector("#passwordForm"); f.querySelector("[name=currentPassword]").value = ' . json_encode($accounts['forced']['password']) . ';
        f.querySelector("[name=newPassword]").value = ' . json_encode($forcedNew) . '; f.querySelector("[name=confirmPassword]").value = ' . json_encode($forcedNew) . '; f.requestSubmit(); return true; })()');
    $dashboard = (bool) $session->waitFor('location.search.includes("page=dashboard") && ' . $workspaceReady, 20);
    $flag = (int) $pdo->query('SELECT password_change_required FROM users WHERE email = ' . $pdo->quote($accounts['forced']['email']))->fetchColumn();
    $menu = $dashboard ? $openMenu() : [];
    rc4Check('After the change: dashboard, the flag is cleared and the normal menu appears', $dashboard && $flag === 0 && ($menu['items'] ?? []) === ['My profile', 'Settings', 'Sign out'], json_encode([$dashboard, $flag, $menu['items'] ?? null]));
    $accounts['forced']['password'] = $forcedNew;

    // ---------------------------------------------------------- photos on screens
    rc4Section('Product photos on every screen');
    $storage(['dammaanad-language' => 'en', 'dammaanad-theme' => 'light']);
    $expectBought = ['PH-SAM-S23', 'LT-APL-MBA-M4'];
    // $drawingExpected: true = the model without a photo is listed (its drawing must show), false = no drawing
    // may show, null = other records (seed demonstration data) may show drawings.
    $screen = static function (string $label, array $mustShow, ?bool $drawingExpected, ?array $allowed = null) use ($pictures, $problems, $skusOf): void {
        $pics = $pictures();
        $skus = $skusOf($pics['photos'] ?? []);
        $allowed ??= $mustShow;
        $issues = $problems();
        rc4Check("$label: the right photos (" . implode(', ', $mustShow) . ')' . ($drawingExpected ? ', the drawing only for the model without a photo' : ''),
            array_diff($mustShow, $skus) === [] && array_diff($skus, $allowed) === [] && ($pics['photoCount'] ?? 0) >= count($mustShow)
            && ($drawingExpected !== true || count($pics['drawings'] ?? []) >= 1) && ($drawingExpected !== false || $mustShow === [] || ($pics['drawings'] ?? []) === []), json_encode(['skus' => $skus, 'drawings' => $pics['drawings'] ?? null]));
        rc4Check("$label: photos shown whole (object-fit: contain, not cut off by their frame), served as WebP, no broken picture, no errors or overflow", ($pics['notContained'] ?? ['?']) === [] && ($pics['clipped'] ?? ['?']) === [] && ($pics['broken'] ?? ['?']) === []
            && ($pics['bad'] ?? ['?']) === [] && $issues === '', json_encode([$pics['notContained'] ?? null, $pics['clipped'] ?? null, $pics['broken'] ?? null, $pics['bad'] ?? null]) . ' ' . $issues);
    };
    // Shop listings: every card shows the photo of its own product, or the drawing when there is none.
    foreach (['smartphones', 'laptops'] as $category) {
        $open('?page=shop&category=' . $category, $storeReady . ' && document.querySelectorAll(".store-card").length > 0');
        $cardsShown = [];
        $mismatch = [];
        $issues = '';
        // Every page of results (the pager's Next button), so every model is seen.
        for ($shopPage = 1; $shopPage <= 5; $shopPage++) {
            $mismatch = array_merge($mismatch ?? [], array_map(static fn (string $c): string => "page $shopPage cut off: $c", $pictures()['clipped'] ?? ['clip check did not run']));
            $cardsShown = array_merge($cardsShown, $json('[...document.querySelectorAll(".store-card")].map((c) => { const a = c.querySelector("a[href*=\"slug=\"]"); const i = c.querySelector("img");
                return [a ? new URL(a.href, location.href).searchParams.get("slug") : "", i ? new URL(i.currentSrc || i.getAttribute("src") || "about:blank", location.href).pathname : "", i ? getComputedStyle(i).objectFit : "", i ? i.naturalWidth : 0]; })'));
            $issues .= $problems();
            $next = $js('(() => { const b = [...document.querySelectorAll(".store-pager .store-page")].pop(); if (!b || b.disabled) return false; window.__rc4Page = document.querySelector(".store-page.is-current")?.textContent; b.click(); return true; })()');
            if ($next !== true || !$session->waitFor('document.querySelector(".store-page.is-current")?.textContent !== window.__rc4Page && document.querySelectorAll(".store-card .store-card-image img").length > 0 && !document.querySelector(".store-results-grid .skeleton, .store-skeleton")', 20)) {
                break;
            }
        }
        $expectedCount = (int) $pdo->query('SELECT COUNT(*) FROM products p JOIN catalog_categories c ON c.id = p.category_id WHERE c.slug = ' . $pdo->quote($category) . ' AND p.is_published = 1 AND p.archived_at IS NULL')->fetchColumn();
        $mismatch = array_merge($mismatch, count(array_unique(array_column($cardsShown, 0))) === $expectedCount ? [] : ['shown ' . count(array_unique(array_column($cardsShown, 0))) . ' of ' . $expectedCount]);
        foreach ($cardsShown as [$slug, $src, $fit, $width]) {
            $sku = $slugToSku[$slug] ?? '?';
            $photoSku = $urlToSku[$src] ?? null;
            $ok = isset($manifestBySku[$sku]) ? $photoSku === $sku : ($photoSku === null && str_contains($src, '/assets/images/products/'));
            if (!$ok || $fit !== 'contain' || $width === 0) {
                $mismatch[] = "$sku: $src ($fit, $width)";
            }
        }
        rc4Check("Shop ($category, every page): each of the " . count($cardsShown) . ' cards shows its own product\'s photo whole (not cut off), or the drawing when the model has none', $cardsShown !== [] && $mismatch === [] && $issues === '', implode('; ', $mismatch) . ' ' . $issues);
    }
    $open('?page=product&slug=' . rawurlencode((string) $bySku['PH-SAM-S23']['slug']), $storeReady . ' && document.querySelector(".store-gallery-stage img") !== null');
    $screen('Product page (Galaxy S23)', ['PH-SAM-S23'], false, ['PH-SAM-S23', ...array_keys($manifestBySku)]);
    $viewport(390, 844);
    $open('?page=product&slug=' . rawurlencode((string) $bySku['PH-SAM-S23']['slug']), $storeReady . ' && document.querySelector(".store-gallery-stage img") !== null');
    $screen('Product page at 390 px (Galaxy S23)', ['PH-SAM-S23'], false, ['PH-SAM-S23', ...array_keys($manifestBySku)]);
    $open('?page=shop&category=smartphones', $storeReady . ' && document.querySelectorAll(".store-card").length > 0');
    $screen('Shop at 390 px (smartphones, first page)', [], null, array_keys($manifestBySku));
    $viewport(1440);
    $open('?page=product&slug=' . rawurlencode((string) $bySku[$noPhotoSku]['slug']), $storeReady . ' && document.querySelector(".store-gallery-stage img") !== null');
    $gallery = $json('{ src: [...document.querySelectorAll(".store-gallery img")].map((i) => i.currentSrc || i.getAttribute("src") || "").filter(Boolean), placeholder: document.querySelector(".store-gallery-stage").classList.contains("is-placeholder"), credit: document.querySelector(".store-image-credit")?.textContent.trim() || "" }');
    rc4Check('Product page without a photo (EliteBook 840 G7): the laptop drawing, labelled as a placeholder, never another product\'s photo', ($gallery['src'] ?? []) !== []
        && array_filter($gallery['src'], static fn ($s) => !str_contains((string) $s, '/assets/images/products/laptop.svg')) === [] && ($gallery['placeholder'] ?? false)
        && str_contains((string) ($gallery['credit'] ?? ''), 'placeholder'), json_encode($gallery));
    $compareIds = [(int) $bySku['PH-SAM-S23']['id'], (int) $bySku['LT-APL-MBA-M4']['id']];
    $js('localStorage.setItem("dammaanad-compare", ' . json_encode(json_encode($compareIds)) . '); true');
    $open('?page=compare', $storeReady . ' && document.querySelectorAll(".store-compare-image img").length >= 2');
    $screen('Comparison', $expectBought, false);
    $signIn('customer');
    $open('?page=cart', $storeReady . ' && document.querySelectorAll(".store-cart-image img").length >= 2');
    $screen('Cart', $cartSkus, false);
    $open('?page=checkout', $storeReady . ' && document.querySelectorAll(".store-review-image img").length >= 2');
    $screen('Checkout', $cartSkus, false);
    $customerScreens = [
        'my-warranties' => ['My warranties', $expectBought, true],
        'my-devices' => ['My devices', $expectBought, true],
        'my-orders' => ['My orders', [], false],
        'claim-tracking' => ['Claim tracking', $expectBought, false],
        'repairs' => ['Repairs (customer)', ['PH-SAM-S23'], false],
        'replacements' => ['Replacements (customer)', ['LT-APL-MBA-M4'], false],
    ];
    foreach ($customerScreens as $module => [$label, $must, $drawing]) {
        $open('?page=module&module=' . $module, $workspaceReady . ' && document.querySelectorAll("img.product-media").length > 0', 20);
        $screen($label, $module === 'my-orders' ? [$firstSku] : $must, $drawing, $module === 'my-orders' ? $bought : null);
    }
    $open('?page=module&module=my-orders', $workspaceReady . ' && document.querySelector("a[href*=\"module=my-orders\"][href*=\"id=\"], a[href*=\"my-orders&id\"]") !== null', 20);
    $js('document.querySelector("a[href*=\"my-orders&id\"], a[href*=\"module=my-orders\"][href*=\"id=\"]").click(); true');
    $session->waitFor('document.querySelectorAll("img.product-media").length >= 3', 20);
    $screen('Order details (customer)', $expectBought, true);
    $open('?page=dashboard', $workspaceReady, 20);
    $session->waitFor('document.querySelectorAll("img.product-media").length > 0', 15);
    $screen('Customer dashboard', $expectBought, true);
    $signIn('staff');
    // Staff screens also list the seed's demonstration records (other products).
    $staffScreens = [
        'warranty-lookup' => ['Warranty lookup (staff)', $expectBought, true],
        'claims' => ['Claims (staff)', $expectBought, null],
        'repairs' => ['Repairs (staff)', ['PH-SAM-S23'], null],
        'replacements' => ['Replacements (staff)', ['LT-APL-MBA-M4'], null],
        'orders' => ['Orders (staff, all statuses)', [$firstSku], null],
    ];
    foreach ($staffScreens as $module => [$label, $must, $drawing]) {
        $allowed = array_keys($manifestBySku);
        $open('?page=module&module=' . $module . ($module === 'orders' ? '&status=' : ''), $workspaceReady . ' && document.querySelectorAll("img.product-media").length > 0', 20);
        $screen($label, $must, $drawing, $allowed);
    }
    /** Screens listing many products: photos known, whole, served, nothing broken. */
    $listing = static function (string $label) use ($pictures, $problems, $skusOf): void {
        $pics = $pictures();
        $issues = $problems();
        rc4Check("$label: product photos shown whole (not cut off by their frame), served as WebP, each one a known product photo, no broken picture or errors", ($pics['photoCount'] ?? 0) > 0 && ($pics['notContained'] ?? ['?']) === []
            && ($pics['clipped'] ?? ['?']) === [] && ($pics['broken'] ?? ['?']) === [] && ($pics['bad'] ?? ['?']) === [] && array_filter($skusOf($pics['photos'] ?? []), static fn ($s) => str_starts_with($s, 'unknown')) === [] && $issues === '',
            json_encode([$pics['photoCount'] ?? null, $pics['notContained'] ?? null, $pics['clipped'] ?? null, $pics['broken'] ?? null, $pics['bad'] ?? null]) . ' ' . $issues);
    };
    $open('?page=module&module=products', $workspaceReady . ' && document.querySelectorAll("img.product-media-photo").length > 0', 20);
    $listing('Products (staff)');
    // Point of sale: search an in-stock Galaxy S23 unit by IMEI.
    $imei = (string) $pdo->query("SELECT i.imei FROM product_items i JOIN products p ON p.id = i.product_id WHERE p.sku = 'PH-SAM-S23' AND i.stock_status = 'in_stock' AND i.imei IS NOT NULL ORDER BY i.id LIMIT 1")->fetchColumn();
    $open('?page=module&module=pos', $workspaceReady . ' && document.querySelector("[name=posQuery]") !== null', 20);
    $js('(() => { const q = document.querySelector("[name=posQuery]"); q.value = ' . json_encode($imei) . '; q.form.requestSubmit(); return true; })()');
    $session->waitFor('document.querySelectorAll("img.product-media").length > 0', 15);
    $screen('Point of sale search (staff)', $imei !== '' ? ['PH-SAM-S23'] : [], false);
    $signIn('admin');
    $open('?page=module&module=catalog', $workspaceReady . ' && document.querySelectorAll("img.product-photo, img.product-media-photo").length > 0', 20);
    $listing('Admin catalogue');
    // Dark theme: photos keep their frame and stay whole.
    $js('localStorage.setItem("dammaanad-theme", "dark"); true');
    $open('?page=module&module=warranty-lookup', $workspaceReady . ' && document.querySelectorAll("img.product-media").length > 0', 20);
    $darkClipped = $pictures()['clipped'] ?? ['clip check did not run'];
    $dark = $json('[...document.querySelectorAll("img.product-media-photo")].map((i) => [getComputedStyle(i).objectFit, getComputedStyle(i).borderTopStyle, i.naturalWidth > 0])');
    rc4Check('Dark theme: workspace photos stay whole and framed', $js('document.documentElement.dataset.theme') === 'dark' && $dark !== [] && $darkClipped === []
        && array_filter($dark, static fn ($d) => $d !== ['contain', 'solid', true]) === [], json_encode([$dark, $darkClipped]));
    $js('localStorage.setItem("dammaanad-theme", "light"); true');
} catch (Throwable $error) {
    rc4Check('Run stopped: ' . $error->getMessage(), false, $error->getFile() . ':' . $error->getLine());
} finally {
    $session?->close();
    stopServer($server);
    $serverLog = (string) @file_get_contents($log);
    rc4Check('No PHP errors, warnings or notices in the server log', preg_match('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $serverLog) !== 1, substr($serverLog, 0, 400));
    removeTestMailDirectory($mailDir);
    // Only the photo folder this run created (dmdimg-<10 hex>).
    if (preg_match('/dmdimg-[a-f0-9]{10}$/', $imageDir) === 1 && is_dir($imageDir)) {
        array_map('unlink', glob($imageDir . DIRECTORY_SEPARATOR . '*') ?: []);
        @rmdir($imageDir);
    }
    cleanupTestResources();
    dropSchemaTables($pdo);
    rc4Check('Cleanup: the test database is empty again', (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() === 0);
}
echo "\nResult (" . ($isFirefox ? 'Firefox' : 'Edge') . "): {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
