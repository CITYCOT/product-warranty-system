<?php
declare(strict_types=1);

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/clock.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/business_rules.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/notifications.php';

/*
 * Online store, orders, demo payments, store sales and returns (Lab 06
 * Phase 6C-6H). Shared rules:
 *
 * - Money is handled in whole cents (integers) and written as DECIMAL(10,2).
 *   Prices, discounts, stock and payment status always come from the
 *   database; a browser can only say which variant and how many.
 * - A unit is reserved by locking its variant row (so two checkouts for the
 *   same configuration take turns) and then moving free units from in_stock
 *   to reserved inside the same transaction. order_item_units has a unique
 *   generated column, so a unit can belong to only one active allocation.
 * - An unpaid order holds its units until reserved_until. Expired orders are
 *   cancelled and their units released by cli/orders.php expire and, when no
 *   scheduled task runs, lazily whenever orders or stock are read.
 * - A warranty starts only when the unit is paid for AND handed over.
 * - Payments are SIMULATED (DEMO_PAYMENTS). No payment PIN, OTP, card number
 *   or bank detail is ever accepted.
 */

const ORDER_STATUSES = ['pending', 'confirmed', 'preparing', 'ready_for_pickup', 'out_for_delivery', 'delivered', 'completed', 'cancelled', 'returned', 'refunded'];
/** Statuses in which an order still holds reserved units. */
const ORDER_OPEN_STATUSES = ['pending', 'confirmed', 'preparing', 'ready_for_pickup', 'out_for_delivery'];
const DEMO_PAYMENT_METHODS = ['evc_plus', 'zaad', 'edahab', 'pay_at_store'];
/** Methods a customer can simulate online; Pay at Store is recorded by staff at the counter. */
const ONLINE_PAYMENT_METHODS = ['evc_plus', 'zaad', 'edahab'];
const DEMO_PAYMENT_SCENARIOS = ['success', 'failure', 'cancelled', 'pending'];
const CART_MAX_LINES = 20;
const CART_MAX_QUANTITY = 10;
/** Field names that look like payment credentials: refused outright, never stored or logged. */
const PAYMENT_CREDENTIAL_FIELDS = ['pin', 'otp', 'password', 'cardnumber', 'card', 'cvv', 'cvc', 'expiry', 'iban', 'accountnumber', 'bankpassword', 'securitycode', 'passcode'];

/**
 * Staff status changes. ready_for_pickup -> completed and out_for_delivery ->
 * delivered happen only through hand-over (which activates warranties);
 * returned and refunded only through the returns workflow.
 */
const ORDER_MANUAL_TRANSITIONS = [
    'pending' => ['confirmed', 'cancelled'],
    'confirmed' => ['preparing', 'cancelled'],
    'preparing' => ['ready_for_pickup', 'out_for_delivery', 'cancelled'],
    'ready_for_pickup' => ['cancelled'],
    'out_for_delivery' => ['preparing'],
    'delivered' => ['completed'],
];

function demoPaymentsEnabled(): bool
{
    return DEMO_PAYMENTS === 'on';
}

function requireDemoPayments(): void
{
    if (!demoPaymentsEnabled()) {
        apiError(503, 'PAYMENTS_UNAVAILABLE', 'Payments are not available on this site. Demo payments are turned off.');
    }
}

/** Rejects a body that contains anything resembling a payment credential (whatever its value). */
function assertNoPaymentCredentials(array $input): void
{
    foreach (array_keys($input) as $key) {
        $normalized = strtolower(preg_replace('/[^a-z]/i', '', (string) $key) ?? '');
        if (in_array($normalized, PAYMENT_CREDENTIAL_FIELDS, true)) {
            validateFields([['field' => (string) $key, 'code' => 'CREDENTIALS_NOT_ACCEPTED',
                'message' => 'This is a demonstration: never enter a PIN, OTP, password, card or bank detail. Nothing is charged.']]);
        }
    }
}

function orderManualTransitionAllowed(string $from, string $to): bool
{
    return in_array($to, ORDER_MANUAL_TRANSITIONS[$from] ?? [], true);
}

/** Idempotency key from the Idempotency-Key header or the body (8-64 safe characters). */
function idempotencyKey(array $input, bool $required = true): ?string
{
    $value = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ($input['idempotencyKey'] ?? null);
    if ($value === null || $value === '') {
        if ($required) {
            validateFields([['field' => 'idempotencyKey', 'code' => 'REQUIRED', 'message' => 'An idempotency key is required so a repeated request is not processed twice.']]);
        }
        return null;
    }
    if (!is_string($value) || preg_match('/^[A-Za-z0-9_-]{8,64}$/D', $value) !== 1) {
        validateFields([['field' => 'idempotencyKey', 'code' => 'INVALID_VALUE', 'message' => 'The idempotency key must be 8 to 64 letters, digits, dashes or underscores.']]);
    }
    return $value;
}

/** Reference for a simulated payment or refund ("DEMO-PAY-3F9A1C7B20"). */
function demoReference(string $kind): string
{
    return 'DEMO-' . $kind . '-' . strtoupper(bin2hex(random_bytes(5)));
}

function orderNumberFor(int $orderId, string $businessDate): string
{
    return 'DE-' . str_replace('-', '', substr($businessDate, 2)) . '-' . str_pad((string) $orderId, 5, '0', STR_PAD_LEFT);
}

// ---------------------------------------------------------------------------
// Store settings and delivery zones
// ---------------------------------------------------------------------------

/**
 * Administrator-editable settings. Unknown business facts (telephone,
 * WhatsApp, street address, opening hours) default to null: the storefront
 * hides what is not configured instead of inventing it.
 */
const STORE_SETTING_DEFAULTS = [
    'store_name' => 'Dammaanad Electronics',
    'store_city_en' => 'Boosaaso, Puntland, Somalia',
    'store_city_so' => 'Boosaaso, Puntland, Soomaaliya',
    'store_phone' => null,
    'store_whatsapp' => null,
    'store_email' => null,
    'store_address_en' => null,
    'store_address_so' => null,
    'opening_hours_en' => null,
    'opening_hours_so' => null,
    'warranty_terms_en' => 'Store warranty: covers manufacturing faults under normal use for the period shown. It does not cover accidental damage, liquid damage, loss or unauthorised repairs. Keep your receipt or warranty QR card.',
    'warranty_terms_so' => 'Dammaanadda dukaanka: waxay daboolaysaa cilladaha warshadda ee isticmaalka caadiga ah muddada la muujiyey. Ma daboosho dhaawac shil, biyo, lumis ama dayactir aan la oggolayn. Hayso rasiidkaaga ama kaarka QR ee dammaanadda.',
    // RC2: the owner's pickup wording ("Store pickup — Free" / "Dukaanka kasoo qaado — Free"). A note an
    // administrator already saved in Store settings is kept.
    'delivery_note_en' => 'Store pickup — Free. Delivery fees depend on your neighbourhood and are shown before you place the order.',
    'delivery_note_so' => 'Dukaanka kasoo qaado — Free. Kharashka gaarsiintu wuxuu ku xiran yahay xaafaddaada, waxaana lagu tusayaa ka hor intaadan dalbin.',
];

/** Keys an administrator may change, with their maximum lengths and formats. */
const STORE_SETTING_RULES = [
    'store_name' => ['max' => 120],
    'store_city_en' => ['max' => 160],
    'store_city_so' => ['max' => 160],
    'store_phone' => ['max' => 32, 'phone' => true],
    'store_whatsapp' => ['max' => 32, 'phone' => true],
    'store_email' => ['max' => 254, 'email' => true],
    'store_address_en' => ['max' => 255],
    'store_address_so' => ['max' => 255],
    'opening_hours_en' => ['max' => 255],
    'opening_hours_so' => ['max' => 255],
    'warranty_terms_en' => ['max' => 500],
    'warranty_terms_so' => ['max' => 500],
    'delivery_note_en' => ['max' => 500],
    'delivery_note_so' => ['max' => 500],
];

/** @return array<string, string|null> */
function storeSettings(PDO $pdo): array
{
    $settings = STORE_SETTING_DEFAULTS;
    if (storefrontEnabled($pdo)) {
        foreach ($pdo->query('SELECT setting_key, setting_value FROM store_settings')->fetchAll() as $row) {
            if (array_key_exists($row['setting_key'], $settings)) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        }
    }
    return $settings;
}

/**
 * WhatsApp link for an enquiry, only when a number is configured that can work on wa.me:
 * the international form, 8-15 digits without a leading 0 (RC3: the same rule as the shop's
 * floating WhatsApp button, store-core.js whatsappChatUrl). A local number such as
 * "061 234 5678" is still shown in the footer as text, but gets no WhatsApp link.
 */
function whatsappLink(?string $number, string $text): ?string
{
    $digits = preg_replace('/\D/', '', (string) $number) ?? '';
    if (preg_match('/^[1-9]\d{7,14}$/D', $digits) !== 1) {
        return null;
    }
    return 'https://wa.me/' . $digits . '?text=' . rawurlencode($text);
}

/** @return list<array<string, mixed>> */
function activeDeliveryZones(PDO $pdo): array
{
    if (!storefrontEnabled($pdo)) {
        return [];
    }
    $rows = $pdo->query('SELECT id, name_en, name_so, fee, is_demo FROM delivery_zones WHERE is_active = 1 ORDER BY sort_order, name_en')->fetchAll();
    return array_map(static fn (array $row): array => [
        'id' => (int) $row['id'],
        'nameEn' => $row['name_en'],
        'nameSo' => $row['name_so'],
        'fee' => centsToDecimal(decimalToCents($row['fee'])),
        'isDemo' => (int) $row['is_demo'] === 1,
    ], $rows);
}

/**
 * Delivery fee for a fulfilment choice. Pickup is always free; delivery needs
 * an active zone. An unknown or inactive zone is refused, never treated as free.
 *
 * @return array{fee:int, zoneId:?int, zoneName:?string}
 */
function deliveryCharge(PDO $pdo, string $fulfilment, mixed $zoneId, bool $lock = false): array
{
    if ($fulfilment === 'pickup') {
        return ['fee' => 0, 'zoneId' => null, 'zoneName' => null];
    }
    if ($fulfilment !== 'delivery') {
        validateFields([['field' => 'fulfilment', 'code' => 'INVALID_VALUE', 'message' => 'Choose store pickup or delivery.']]);
    }
    if ($zoneId === null || $zoneId === '') {
        validateFields([['field' => 'deliveryZoneId', 'code' => 'DELIVERY_ZONE_REQUIRED', 'message' => 'Choose your delivery neighbourhood.']]);
    }
    $id = filter_var($zoneId, FILTER_VALIDATE_INT);
    $zone = false;
    if ($id !== false && $id > 0) {
        $statement = $pdo->prepare('SELECT id, name_en, fee FROM delivery_zones WHERE id = :id AND is_active = 1' . ($lock ? ' FOR UPDATE' : ''));
        $statement->execute(['id' => $id]);
        $zone = $statement->fetch();
    }
    if (!$zone) {
        validateFields([['field' => 'deliveryZoneId', 'code' => 'DELIVERY_ZONE_UNKNOWN', 'message' => 'We do not deliver to this neighbourhood. Choose another one or store pickup.']]);
    }
    return ['fee' => (int) decimalToCents($zone['fee']), 'zoneId' => (int) $zone['id'], 'zoneName' => (string) $zone['name_en']];
}

// ---------------------------------------------------------------------------
// Cart lines and quotes
// ---------------------------------------------------------------------------

/**
 * Normalizes cart lines from a request: [{variantId, color?, quantity, price?}].
 * Lines for the same variant and colour are merged; the quantity is capped.
 *
 * @return list<array{variantId:int, color:string, quantity:int, priceSeen:?int}>
 */
function normalizeCartLines(mixed $lines, string $field = 'lines'): array
{
    if (!is_array($lines) || !array_is_list($lines)) {
        validateFields([['field' => $field, 'code' => 'INVALID_VALUE', 'message' => 'Lines must be a list.']]);
    }
    if (count($lines) > CART_MAX_LINES) {
        validateFields([['field' => $field, 'code' => 'TOO_MANY_LINES', 'message' => 'A cart can hold at most ' . CART_MAX_LINES . ' different items.']]);
    }
    $merged = [];
    foreach ($lines as $index => $line) {
        if (is_object($line)) {
            $line = get_object_vars($line);
        }
        if (!is_array($line) || array_diff(array_keys($line), ['variantId', 'color', 'quantity', 'price']) !== []) {
            validateFields([['field' => $field . '[' . $index . ']', 'code' => 'INVALID_VALUE', 'message' => 'Each line needs variantId and quantity (and optionally color).']]);
        }
        $variantId = positiveInt($line['variantId'] ?? null, $field . '[' . $index . '].variantId');
        $quantity = positiveInt($line['quantity'] ?? 1, $field . '[' . $index . '].quantity', CART_MAX_QUANTITY);
        $color = $line['color'] ?? '';
        if (!is_string($color) || mb_strlen(trim($color)) > 40) {
            validateFields([['field' => $field . '[' . $index . '].color', 'code' => 'INVALID_VALUE', 'message' => 'Colour is invalid.']]);
        }
        $color = trim($color);
        $priceSeen = array_key_exists('price', $line) && $line['price'] !== null
            ? parseMoneyCents($line['price'], $field . '[' . $index . '].price', false) : null;
        $key = $variantId . '|' . mb_strtolower($color);
        if (isset($merged[$key])) {
            $merged[$key]['quantity'] = min(CART_MAX_QUANTITY, $merged[$key]['quantity'] + $quantity);
        } else {
            $merged[$key] = ['variantId' => $variantId, 'color' => $color, 'quantity' => $quantity, 'priceSeen' => $priceSeen];
        }
    }
    return array_values($merged);
}

/** Primary thumbnail URL of each product (or null). @return array<int, ?string> */
function productThumbnails(PDO $pdo, array $productIds): array
{
    $productIds = array_values(array_unique(array_map('intval', $productIds)));
    if ($productIds === []) {
        return [];
    }
    [$in, $params] = sqlPlaceholders('p', $productIds);
    $statement = $pdo->prepare(
        'SELECT product_id, thumb_file_name FROM product_images WHERE product_id IN (' . $in . ')
         ORDER BY product_id, is_primary DESC, sort_order, id'
    );
    $statement->execute($params);
    $thumbs = [];
    foreach ($statement->fetchAll() as $row) {
        $id = (int) $row['product_id'];
        if (!isset($thumbs[$id])) {
            $thumbs[$id] = PRODUCT_IMAGE_URL . '/' . rawurlencode((string) $row['thumb_file_name']);
        }
    }
    return $thumbs;
}

/**
 * RC4: adds "image" (the product's primary thumbnail URL, or null when the
 * product has no photo) to each record, so warranty, claim, repair,
 * replacement, product and dashboard screens can show the real product photo
 * instead of the generic drawing. $path names the product id in each record:
 * "productId", "id", or "product.id" for records with a nested product (the
 * image is then added to that nested product). One query per call.
 *
 * @param list<array> $records
 * @return list<array>
 */
function withProductImages(PDO $pdo, array $records, string $path = 'productId'): array
{
    $nested = str_starts_with($path, 'product.');
    $key = $nested ? substr($path, 8) : $path;
    $idOf = static fn (array $record): int => (int) ($nested ? ($record['product'][$key] ?? 0) : ($record[$key] ?? 0));
    $thumbs = productThumbnails($pdo, array_filter(array_map($idOf, $records)));
    foreach ($records as $index => $record) {
        $image = $thumbs[$idOf($record)] ?? null;
        if ($nested) {
            if (is_array($record['product'] ?? null)) {
                $records[$index]['product']['image'] = $image;
            }
        } else {
            $records[$index]['image'] = $image;
        }
    }
    return $records;
}

/**
 * Prices, availability and totals for cart lines, computed from the database.
 * Exact stock counts are not revealed; a short line reports how many can be
 * bought (never more than requested).
 *
 * @param list<array{variantId:int, color:string, quantity:int, priceSeen:?int}> $lines
 * @return array{lines:list<array>, subtotalCents:int, savingsCents:int, itemCount:int, issues:list<array>, orderable:bool}
 */
function quoteCartLines(PDO $pdo, array $lines): array
{
    $variantIds = array_values(array_unique(array_column($lines, 'variantId')));
    $variants = [];
    $stock = [];
    if ($variantIds !== []) {
        [$in, $params] = sqlPlaceholders('v', $variantIds);
        $statement = $pdo->prepare(
            'SELECT v.id, v.product_id, v.sku, v.item_condition, v.ram_gb, v.storage_gb, v.processor, v.list_price, v.sale_price,
                    v.warranty_days AS variant_warranty, v.low_stock_threshold, v.is_active,
                    p.name, p.brand, p.model, p.slug, p.warranty_days AS product_warranty, p.is_published, p.archived_at,
                    p.warranty_summary_en, p.warranty_summary_so
             FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id IN (' . $in . ')'
        );
        $statement->execute($params);
        foreach ($statement->fetchAll() as $row) {
            $variants[(int) $row['id']] = $row;
        }
        $count = $pdo->prepare(
            "SELECT variant_id, IFNULL(color, '') AS color, COUNT(*) AS units FROM product_items
             WHERE variant_id IN (" . $in . ") AND stock_status = 'in_stock' GROUP BY variant_id, IFNULL(color, '')"
        );
        $count->execute($params);
        foreach ($count->fetchAll() as $row) {
            $stock[(int) $row['variant_id']][mb_strtolower((string) $row['color'])] = (int) $row['units'];
        }
    }
    $thumbs = productThumbnails($pdo, array_column($variants, 'product_id'));
    $result = [];
    $issues = [];
    $subtotal = 0;
    $savings = 0;
    $items = 0;
    foreach ($lines as $line) {
        $row = $variants[$line['variantId']] ?? null;
        $sellable = $row !== null && (int) $row['is_active'] === 1 && (int) $row['is_published'] === 1 && $row['archived_at'] === null;
        if (!$sellable) {
            $result[] = ['variantId' => $line['variantId'], 'color' => $line['color'], 'quantity' => $line['quantity'], 'status' => 'unavailable'];
            $issues[] = ['variantId' => $line['variantId'], 'code' => 'UNAVAILABLE'];
            continue;
        }
        $list = (int) decimalToCents($row['list_price']);
        $price = catalogDiscount($list, decimalToCents($row['sale_price']));
        $byColor = $stock[$line['variantId']] ?? [];
        $available = $line['color'] === '' ? array_sum($byColor) : ($byColor[mb_strtolower($line['color'])] ?? 0);
        $status = 'ok';
        $issue = null;
        $warranty = (int) ($row['variant_warranty'] ?? $row['product_warranty'] ?? 0);
        if ($warranty < 1) {
            // A product without a configured warranty period cannot be sold online.
            $status = 'unavailable';
            $issue = 'WARRANTY_POLICY_MISSING';
        } elseif ($available <= 0) {
            $status = 'out_of_stock';
            $issue = 'OUT_OF_STOCK';
        } elseif ($available < $line['quantity']) {
            $status = 'insufficient_stock';
            $issue = 'INSUFFICIENT_STOCK';
        } elseif ($line['priceSeen'] !== null && $line['priceSeen'] !== $price['priceCents']) {
            $issue = 'PRICE_CHANGED';
        }
        $entry = [
            'variantId' => (int) $row['id'],
            'productId' => (int) $row['product_id'],
            'slug' => $row['slug'],
            'name' => $row['name'] ?? trim($row['brand'] . ' ' . $row['model']),
            'brand' => $row['brand'],
            'sku' => $row['sku'],
            'variantLabel' => variantLabel($row['ram_gb'] === null ? null : (int) $row['ram_gb'], $row['storage_gb'] === null ? null : (int) $row['storage_gb'], (string) $row['item_condition'], $row['processor']),
            'condition' => $row['item_condition'],
            'ramGb' => $row['ram_gb'] === null ? null : (int) $row['ram_gb'],
            'storageGb' => $row['storage_gb'] === null ? null : (int) $row['storage_gb'],
            'color' => $line['color'],
            'quantity' => $line['quantity'],
            'listPrice' => centsToDecimal($list),
            'unitPrice' => centsToDecimal($price['priceCents']),
            'discountPercent' => $price['discountPercent'],
            'lineTotal' => centsToDecimal($price['priceCents'] * $line['quantity']),
            'warrantyDays' => $warranty > 0 ? $warranty : null,
            'stockBand' => stockBand($available, (int) $row['low_stock_threshold']),
            'availableQuantity' => $status === 'insufficient_stock' ? $available : null,
            'image' => $thumbs[(int) $row['product_id']] ?? null,
            'status' => $status,
            'priceChanged' => $issue === 'PRICE_CHANGED',
        ];
        $result[] = $entry;
        if ($issue !== null) {
            $issues[] = ['variantId' => (int) $row['id'], 'code' => $issue];
        }
        if ($status === 'ok') {
            $subtotal += $price['priceCents'] * $line['quantity'];
            $savings += $price['discountCents'] * $line['quantity'];
            $items += $line['quantity'];
        }
    }
    $blocking = array_filter($issues, static fn (array $i): bool => $i['code'] !== 'PRICE_CHANGED');
    return [
        'lines' => $result,
        'subtotalCents' => $subtotal,
        'savingsCents' => $savings,
        'itemCount' => $items,
        'issues' => array_values($issues),
        'orderable' => $result !== [] && $blocking === [],
    ];
}

/** Public JSON form of a quote, with delivery and the total. */
function quotePayload(array $quote, array $delivery): array
{
    return [
        'lines' => $quote['lines'],
        'itemCount' => $quote['itemCount'],
        'subtotal' => centsToDecimal($quote['subtotalCents']),
        'savings' => centsToDecimal($quote['savingsCents']),
        'deliveryFee' => centsToDecimal($delivery['fee']),
        'deliveryZoneId' => $delivery['zoneId'],
        'total' => centsToDecimal($quote['subtotalCents'] + $delivery['fee']),
        'currency' => 'USD',
        'issues' => $quote['issues'],
        'orderable' => $quote['orderable'],
    ];
}

// ---------------------------------------------------------------------------
// Reservations
// ---------------------------------------------------------------------------

/**
 * Locks variant rows in ascending id order (so concurrent checkouts cannot
 * deadlock) and returns them keyed by id. Must run inside a transaction.
 */
function lockVariants(PDO $pdo, array $variantIds): array
{
    $ids = array_values(array_unique(array_map('intval', $variantIds)));
    sort($ids);
    $locked = [];
    $statement = $pdo->prepare(
        'SELECT v.*, p.name, p.brand, p.model, p.is_published, p.archived_at, p.warranty_days AS product_warranty,
                p.warranty_summary_en, p.warranty_summary_so
         FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = :id FOR UPDATE'
    );
    foreach ($ids as $id) {
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        if ($row) {
            $locked[$id] = $row;
        }
    }
    return $locked;
}

/**
 * Moves $quantity free units of a variant (optionally of one colour) to
 * reserved and allocates them to an order line. The caller holds the
 * variant lock. Throws 409 INSUFFICIENT_STOCK when not enough units are free.
 *
 * @return list<array{id:int, serial:?string, imei:?string, secondary:?string}>
 */
function reserveUnits(PDO $pdo, int $orderItemId, int $variantId, string $color, int $quantity, int $unitPriceCents, int $discountCents, int $actorId, string $orderNumber): array
{
    $sql = "SELECT id, serial_number, imei, secondary_imei FROM product_items
            WHERE variant_id = :variant AND stock_status = 'in_stock'" . ($color !== '' ? ' AND color = :color' : '') . '
            ORDER BY acquired_on IS NULL, acquired_on, id LIMIT ' . (int) $quantity . ' FOR UPDATE';
    $statement = $pdo->prepare($sql);
    $statement->execute(['variant' => $variantId] + ($color !== '' ? ['color' => $color] : []));
    $units = $statement->fetchAll();
    if (count($units) < $quantity) {
        apiError(409, 'INSUFFICIENT_STOCK', 'Not enough units are in stock for one of the items. Review your cart.', [
            ['field' => 'lines', 'code' => 'INSUFFICIENT_STOCK', 'message' => 'Variant ' . $variantId . ': only ' . count($units) . ' available.'],
        ]);
    }
    $insert = $pdo->prepare(
        'INSERT INTO order_item_units (order_item_id, product_item_id, status, serial_number, imei, secondary_imei, unit_price, discount)
         VALUES (:item, :unit, \'reserved\', :serial, :imei, :secondary, :price, :discount)'
    );
    $allocated = [];
    foreach ($units as $unit) {
        changeInventoryStatus($pdo, (int) $unit['id'], 'in_stock', 'reserved', 'order_reserved', null, $actorId, ['order' => $orderNumber]);
        $insert->execute([
            'item' => $orderItemId,
            'unit' => (int) $unit['id'],
            'serial' => $unit['serial_number'],
            'imei' => $unit['imei'],
            'secondary' => $unit['secondary_imei'],
            'price' => centsToDecimal($unitPriceCents),
            'discount' => centsToDecimal($discountCents),
        ]);
        $allocated[] = ['id' => (int) $unit['id'], 'serial' => $unit['serial_number'], 'imei' => $unit['imei'], 'secondary' => $unit['secondary_imei']];
    }
    return $allocated;
}

/** Releases every still-reserved unit of an order back to stock. The caller holds the order lock. */
function releaseOrderUnits(PDO $pdo, int $orderId, string $orderNumber, ?int $actorId, string $reason): int
{
    $statement = $pdo->prepare(
        "SELECT u.id, u.product_item_id FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id
         WHERE i.order_id = :order AND u.status = 'reserved' ORDER BY u.product_item_id FOR UPDATE"
    );
    $statement->execute(['order' => $orderId]);
    $released = 0;
    $lockItem = $pdo->prepare('SELECT stock_status FROM product_items WHERE id = :id FOR UPDATE');
    $markUnit = $pdo->prepare("UPDATE order_item_units SET status = 'released', released_at = UTC_TIMESTAMP() WHERE id = :id AND status = 'reserved'");
    foreach ($statement->fetchAll() as $unit) {
        $lockItem->execute(['id' => (int) $unit['product_item_id']]);
        if ($lockItem->fetchColumn() === 'reserved') {
            changeInventoryStatus($pdo, (int) $unit['product_item_id'], 'reserved', 'in_stock', 'order_released', $reason, $actorId, ['order' => $orderNumber]);
        }
        $markUnit->execute(['id' => (int) $unit['id']]);
        $released++;
    }
    return $released;
}

function recordOrderStatus(PDO $pdo, int $orderId, ?string $from, string $to, ?int $actorId, ?string $note): void
{
    $pdo->prepare(
        'INSERT INTO order_status_history (order_id, from_status, to_status, actor_user_id, note) VALUES (:order, :from_status, :to_status, :actor, :note)'
    )->execute(['order' => $orderId, 'from_status' => $from, 'to_status' => $to, 'actor' => $actorId, 'note' => $note === null ? null : mb_substr($note, 0, 255)]);
}

/** Customer account (if any) behind an order, for notifications. */
function orderOwnerRecipients(PDO $pdo, int $orderId): array
{
    $statement = $pdo->prepare('SELECT c.user_id FROM orders o JOIN customers c ON c.id = o.customer_id WHERE o.id = :id AND c.user_id IS NOT NULL');
    $statement->execute(['id' => $orderId]);
    $userId = $statement->fetchColumn();
    // personalRecipient() already returns a recipient list.
    return $userId === false || $userId === null ? [] : personalRecipient((int) $userId);
}

/**
 * Tells the order's customer (in the app and, for the events listed in
 * orderEmailTemplate, by email) and optionally the store staff. The person who
 * made the change is normally left out. $alwaysTellOwner keeps the customer in
 * even then: payments, cancellations and refunds are their receipts, so an
 * online customer who pays or cancels still gets the confirmation.
 */
function notifyOrderEvent(PDO $pdo, int $orderId, string $event, array $params, ?int $actorId, bool $tellStaff = false, bool $alwaysTellOwner = false): void
{
    $statement = $pdo->prepare('SELECT order_number, status, total, fulfilment FROM orders WHERE id = :id');
    $statement->execute(['id' => $orderId]);
    $order = $statement->fetch();
    if (!$order) {
        return;
    }
    $params += ['orderId' => $orderId, 'orderNumber' => $order['order_number'], 'status' => $order['status'], 'total' => $order['total'], 'fulfilment' => $order['fulfilment']];
    $recipients = orderOwnerRecipients($pdo, $orderId);
    if ($actorId !== null && !$alwaysTellOwner) {
        $recipients = array_values(array_filter($recipients, static fn (array $r): bool => (int) $r['userId'] !== $actorId));
    }
    $template = orderEmailTemplate($event);
    notify($pdo, $recipients, 'order.' . $event, 'order', 'order:' . $orderId . ':' . $event . (isset($params['eventSuffix']) ? ':' . $params['eventSuffix'] : ''),
        'order', $orderId, $params, $template, $params);
    if ($tellStaff) {
        $staff = array_merge(usersWithRole($pdo, 'staff', $actorId), usersWithRole($pdo, 'manager', $actorId));
        notify($pdo, $staff, 'order.' . $event, 'order', 'order:' . $orderId . ':' . $event . ':staff', 'order', $orderId, $params);
    }
}

function orderEmailTemplate(string $event): ?string
{
    return match ($event) {
        'placed' => 'order_confirmation',
        'paid', 'confirmed', 'preparing', 'cancelled', 'refunded', 'expired' => 'order_status_update',
        'ready_for_pickup' => 'order_ready_for_pickup',
        'out_for_delivery' => 'order_out_for_delivery',
        'completed', 'delivered' => 'order_receipt',
        default => null,
    };
}

/**
 * Cancels unpaid orders whose reservation has run out and releases their
 * units. Each order is handled in its own short transaction and re-checked
 * under lock, so running this from several requests at once is safe.
 */
function expireStaleReservations(PDO $pdo, int $limit = 25): int
{
    if (!ordersEnabled($pdo)) {
        return 0;
    }
    $candidates = $pdo->query(
        "SELECT id FROM orders WHERE status IN ('pending', 'confirmed', 'preparing', 'ready_for_pickup') AND payment_status = 'unpaid'
           AND reserved_until IS NOT NULL AND reserved_until < UTC_TIMESTAMP() ORDER BY reserved_until LIMIT " . max(1, min(200, $limit))
    )->fetchAll(PDO::FETCH_COLUMN);
    $expired = 0;
    foreach ($candidates as $orderId) {
        $done = runTransaction($pdo, function () use ($pdo, $orderId): bool {
            $lock = $pdo->prepare('SELECT id, order_number, status, payment_status, reserved_until FROM orders WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => (int) $orderId]);
            $order = $lock->fetch();
            if (!$order || $order['payment_status'] !== 'unpaid' || !in_array($order['status'], ['pending', 'confirmed', 'preparing', 'ready_for_pickup'], true)
                || $order['reserved_until'] === null) {
                return false;
            }
            $stillDue = $pdo->prepare('SELECT :until < UTC_TIMESTAMP()');
            $stillDue->execute(['until' => $order['reserved_until']]);
            if ((int) $stillDue->fetchColumn() !== 1) {
                return false;
            }
            releaseOrderUnits($pdo, (int) $order['id'], (string) $order['order_number'], null, 'reservation_expired');
            $pdo->prepare("UPDATE demo_payments SET status = 'cancelled', resolved_at = UTC_TIMESTAMP() WHERE order_id = :id AND status = 'pending'")
                ->execute(['id' => (int) $order['id']]);
            $pdo->prepare("UPDATE orders SET status = 'cancelled', cancelled_at = UTC_TIMESTAMP(), cancel_reason = 'reservation_expired', reserved_until = NULL WHERE id = :id")
                ->execute(['id' => (int) $order['id']]);
            recordOrderStatus($pdo, (int) $order['id'], (string) $order['status'], 'cancelled', null, 'Unpaid reservation expired after ' . ORDER_RESERVATION_HOURS . ' hours.');
            writeAudit($pdo, null, 'order.reservation_expired', 'order', (int) $order['id']);
            notifyOrderEvent($pdo, (int) $order['id'], 'expired', [], null);
            return true;
        });
        $expired += $done ? 1 : 0;
    }
    return $expired;
}

/**
 * Lazy reconciliation, called by the order, checkout and point-of-sale
 * requests: expires at most 10 overdue reservations each time, so no cron job
 * is needed for correctness. PHP keeps no state between web requests, so in
 * practice this runs once per request; the static guard only limits repeats
 * inside one long-running process (CLI). cli/orders.php catches up in bulk.
 */
function reconcileReservations(PDO $pdo): void
{
    static $last = 0;
    if (time() - $last < 60 && $last !== 0) {
        return;
    }
    $last = time();
    try {
        expireStaleReservations($pdo, 10);
    } catch (ApiException) {
        // A concurrent change won; the next request or the scheduled task retries.
    } catch (PDOException $exception) {
        // A lock wait or deadlock with a sale: the request goes on, the next one retries.
        error_log('[Dammaanad API] Reservation expiry deferred: ' . $exception->getMessage());
    }
}

// ---------------------------------------------------------------------------
// Payments
// ---------------------------------------------------------------------------

/** Marks a locked order as paid after a successful simulated payment. */
function markOrderPaid(PDO $pdo, array $order, string $method, ?int $actorId): void
{
    $nextStatus = $order['status'] === 'pending' ? 'confirmed' : $order['status'];
    $pdo->prepare("UPDATE orders SET payment_status = 'paid', paid_at = UTC_TIMESTAMP(), payment_method = :method, reserved_until = NULL, status = :status WHERE id = :id")
        ->execute(['method' => $method, 'status' => $nextStatus, 'id' => (int) $order['id']]);
    if ($nextStatus !== $order['status']) {
        recordOrderStatus($pdo, (int) $order['id'], (string) $order['status'], $nextStatus, $actorId, 'Payment received (simulated).');
    }
    writeAudit($pdo, $actorId, 'order.paid_demo', 'order', (int) $order['id'], ['method' => $method]);
    notifyOrderEvent($pdo, (int) $order['id'], 'paid', ['method' => $method], $actorId, true, true);
}

/**
 * Records a simulated refund against the order's successful payment and
 * updates the payment status. $amountCents may not exceed what is left.
 */
function recordDemoRefund(PDO $pdo, array $order, int $amountCents, string $reason, string $idempotencyKey, int $actorId, ?int $returnRequestId = null): array
{
    $existing = $pdo->prepare('SELECT * FROM demo_refunds WHERE order_id = :order AND idempotency_key = :key');
    $existing->execute(['order' => (int) $order['id'], 'key' => $idempotencyKey]);
    $row = $existing->fetch();
    if ($row) {
        // A repeat counts only for the same refund: the key of a refund for another return is refused.
        $rowReturn = $row['return_request_id'] === null ? null : (int) $row['return_request_id'];
        if ($rowReturn !== $returnRequestId) {
            apiError(409, 'IDEMPOTENCY_CONFLICT', 'This idempotency key was already used for another refund. Use a new key.');
        }
        return ['refund' => $row, 'duplicate' => true];
    }
    $payment = $pdo->prepare("SELECT id, amount FROM demo_payments WHERE order_id = :order AND status = 'succeeded' FOR UPDATE");
    $payment->execute(['order' => (int) $order['id']]);
    $paid = $payment->fetch();
    if (!$paid) {
        apiError(409, 'NOT_PAID', 'This order has no successful payment to refund.');
    }
    $refunded = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM demo_refunds WHERE order_id = :order');
    $refunded->execute(['order' => (int) $order['id']]);
    $alreadyCents = (int) decimalToCents((string) $refunded->fetchColumn());
    $paidCents = (int) decimalToCents($paid['amount']);
    if ($amountCents <= 0 || $alreadyCents + $amountCents > $paidCents) {
        apiError(422, 'REFUND_TOO_LARGE', 'The refund is larger than what remains of the payment.', [
            ['field' => 'amount', 'code' => 'REFUND_TOO_LARGE', 'message' => 'At most ' . centsToDecimal($paidCents - $alreadyCents) . ' can be refunded.'],
        ]);
    }
    $reference = demoReference('REF');
    $columns = 'order_id, payment_id, amount, reason, reference, idempotency_key, is_simulated, created_by';
    $values = ':order, :payment, :amount, :reason, :reference, :key, 1, :actor';
    $params = ['order' => (int) $order['id'], 'payment' => (int) $paid['id'], 'amount' => centsToDecimal($amountCents), 'reason' => mb_substr($reason, 0, 255),
        'reference' => $reference, 'key' => $idempotencyKey, 'actor' => $actorId];
    if ($returnRequestId !== null) {
        $columns .= ', return_request_id';
        $values .= ', :return_request';
        $params['return_request'] = $returnRequestId;
    }
    $pdo->prepare('INSERT INTO demo_refunds (' . $columns . ') VALUES (' . $values . ')')->execute($params);
    $refundId = (int) $pdo->lastInsertId();
    $fully = $alreadyCents + $amountCents === $paidCents;
    $pdo->prepare('UPDATE orders SET payment_status = :status WHERE id = :id')
        ->execute(['status' => $fully ? 'refunded' : 'partially_refunded', 'id' => (int) $order['id']]);
    writeAudit($pdo, $actorId, 'order.refunded_demo', 'order', (int) $order['id'], ['refundId' => $refundId, 'amount' => centsToDecimal($amountCents)]);
    notifyOrderEvent($pdo, (int) $order['id'], 'refunded', ['amount' => centsToDecimal($amountCents), 'eventSuffix' => (string) $refundId], $actorId, false, true);
    $find = $pdo->prepare('SELECT * FROM demo_refunds WHERE id = :id');
    $find->execute(['id' => $refundId]);
    return ['refund' => $find->fetch(), 'duplicate' => false];
}

// ---------------------------------------------------------------------------
// Hand-over and warranty activation
// ---------------------------------------------------------------------------

/**
 * Activates the warranty of one sold unit allocation. Runs inside the
 * hand-over transaction, after the unit was moved to sold. Every sale detail
 * is copied, so later catalog or customer changes never rewrite it.
 *
 * @return array{id:int, qr:array, expiresOn:string, coverageStart:string}
 */
function activateSaleWarranty(PDO $pdo, array $order, array $unit, int $actorId, string $handoverDate): array
{
    $duration = (int) $unit['warranty_days'];
    if ($duration < 1) {
        apiError(409, 'WARRANTY_POLICY_MISSING', 'This product has no warranty period configured.');
    }
    $daysToAdd = $duration - (WARRANTY_DATE_BOUNDARY === 'inclusive' ? 1 : 0);
    $expiresOn = addCalendarDays($handoverDate, $daysToAdd);
    assertNoOverlappingWarranty($pdo, (int) $unit['product_item_id'], $handoverDate, $expiresOn);
    [$token, $hash] = newQrToken();
    $purchaseDate = $order['paid_at'] !== null ? businessDateOfUtc((string) $order['paid_at']) : $handoverDate;
    $paid = (int) decimalToCents($unit['unit_price']) - (int) decimalToCents($unit['discount']);
    $discount = (int) decimalToCents($unit['list_price']) - $paid;
    $settings = storeSettings($pdo);
    $pdo->prepare(
        'INSERT INTO warranties (customer_id, product_item_id, order_item_unit_id, registered_by, purchase_date, coverage_start,
            coverage_duration_days, expires_on, receipt_reference, sale_price, sale_discount, handover_date, terms_en, terms_so, qr_token_hash)
         VALUES (:customer, :item, :unit, :actor, :purchase, :start, :duration, :expires, :receipt, :price, :discount, :handover, :terms_en, :terms_so, :hash)'
    )->execute([
        'customer' => (int) $order['customer_id'],
        'item' => (int) $unit['product_item_id'],
        'unit' => (int) $unit['id'],
        'actor' => $actorId,
        'purchase' => $purchaseDate,
        'start' => $handoverDate,
        'duration' => $duration,
        'expires' => $expiresOn,
        'receipt' => $order['order_number'],
        'price' => centsToDecimal($paid),
        'discount' => centsToDecimal(max(0, $discount)),
        'handover' => $handoverDate,
        'terms_en' => $unit['warranty_summary_en'] ?? $settings['warranty_terms_en'],
        'terms_so' => $unit['warranty_summary_so'] ?? $settings['warranty_terms_so'],
        'hash' => $hash,
    ]);
    $warrantyId = (int) $pdo->lastInsertId();
    writeAudit($pdo, $actorId, 'warranty.registered', 'warranty', $warrantyId, ['source' => 'sale', 'order' => $order['order_number']]);
    if (function_exists('notifyWarrantyRegistered')) {
        notifyWarrantyRegistered($pdo, $warrantyId, $actorId);
    }
    return ['id' => $warrantyId, 'qr' => qrPayload($token), 'expiresOn' => $expiresOn, 'coverageStart' => $handoverDate];
}

/**
 * Hands over reserved units of a paid order (all of them, or the listed
 * unit allocation ids for a partial hand-over), activates their warranties
 * and moves the order on when nothing is left to hand over.
 *
 * @return array{warranties:list<array>, status:string, remaining:int}
 */
function handOverOrderUnits(PDO $pdo, int $orderId, ?array $unitIds, int $actorId): array
{
    $lock = $pdo->prepare('SELECT * FROM orders WHERE id = :id FOR UPDATE');
    $lock->execute(['id' => $orderId]);
    $order = $lock->fetch();
    if (!$order) {
        apiError(404, 'NOT_FOUND', 'The requested order was not found.');
    }
    if ($order['payment_status'] !== 'paid') {
        apiError(409, 'PAYMENT_REQUIRED', 'Hand-over needs a confirmed payment first. Warranties start only after payment and hand-over.');
    }
    $allowed = $order['channel'] === 'in_store'
        ? ['confirmed', 'preparing', 'ready_for_pickup']
        : ($order['fulfilment'] === 'pickup' ? ['ready_for_pickup'] : ['out_for_delivery']);
    if (!in_array($order['status'], $allowed, true)) {
        apiError(409, 'INVALID_STATE', 'The order is not ready for hand-over (status: ' . $order['status'] . ').');
    }
    $units = $pdo->prepare(
        "SELECT u.*, i.warranty_days, i.list_price, i.warranty_summary_en, i.warranty_summary_so
         FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id
         WHERE i.order_id = :order AND u.status = 'reserved' ORDER BY u.id FOR UPDATE"
    );
    $units->execute(['order' => $orderId]);
    $reserved = $units->fetchAll();
    if ($unitIds !== null) {
        $wanted = array_flip(array_map('intval', $unitIds));
        $known = array_flip(array_map(static fn (array $u): int => (int) $u['id'], $reserved));
        foreach (array_keys($wanted) as $id) {
            if (!isset($known[$id])) {
                validateFields([['field' => 'unitIds', 'code' => 'UNIT_NOT_PENDING', 'message' => 'Unit ' . $id . ' is not waiting for hand-over on this order.']]);
            }
        }
        $reserved = array_values(array_filter($reserved, static fn (array $u): bool => isset($wanted[(int) $u['id']])));
    }
    if ($reserved === []) {
        apiError(409, 'NOTHING_TO_HAND_OVER', 'Every unit of this order has already been handed over.');
    }
    $today = businessToday();
    $lockItem = $pdo->prepare('SELECT stock_status FROM product_items WHERE id = :id FOR UPDATE');
    $markUnit = $pdo->prepare("UPDATE order_item_units SET status = 'sold', handed_over_at = UTC_TIMESTAMP(), handed_over_by = :actor WHERE id = :id AND status = 'reserved'");
    $warranties = [];
    foreach ($reserved as $unit) {
        $lockItem->execute(['id' => (int) $unit['product_item_id']]);
        if ($lockItem->fetchColumn() !== 'reserved') {
            apiError(409, 'INVALID_STATE', 'A unit of this order changed in inventory; reload and try again.');
        }
        changeInventoryStatus($pdo, (int) $unit['product_item_id'], 'reserved', 'sold', 'order_sold', null, $actorId, ['order' => $order['order_number']]);
        $markUnit->execute(['actor' => $actorId, 'id' => (int) $unit['id']]);
        $warranty = activateSaleWarranty($pdo, $order, $unit, $actorId, $today);
        $warranties[] = ['unitId' => (int) $unit['id'], 'productItemId' => (int) $unit['product_item_id']] + $warranty;
    }
    $left = $pdo->prepare("SELECT COUNT(*) FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id WHERE i.order_id = :order AND u.status = 'reserved'");
    $left->execute(['order' => $orderId]);
    $remaining = (int) $left->fetchColumn();
    $status = (string) $order['status'];
    if ($remaining === 0) {
        $status = $order['channel'] === 'online' && $order['fulfilment'] === 'delivery' ? 'delivered' : 'completed';
        $pdo->prepare('UPDATE orders SET status = :status, handed_over_at = UTC_TIMESTAMP(), completed_at = IF(:completed = 1, UTC_TIMESTAMP(), completed_at) WHERE id = :id')
            ->execute(['status' => $status, 'completed' => $status === 'completed' ? 1 : 0, 'id' => $orderId]);
        recordOrderStatus($pdo, $orderId, (string) $order['status'], $status, $actorId, 'Handed over to the customer; warranties activated.');
    } else {
        recordOrderStatus($pdo, $orderId, (string) $order['status'], (string) $order['status'], $actorId, 'Partial hand-over: ' . count($warranties) . ' unit(s); ' . $remaining . ' still to hand over.');
    }
    writeAudit($pdo, $actorId, 'order.handed_over', 'order', $orderId, ['units' => count($warranties), 'remaining' => $remaining]);
    if ($remaining === 0) {
        notifyOrderEvent($pdo, $orderId, $status, [], $actorId);
    }
    return ['warranties' => $warranties, 'status' => $status, 'remaining' => $remaining];
}

// ---------------------------------------------------------------------------
// Purchase linking codes (in-store purchase -> online account)
// ---------------------------------------------------------------------------

/** 16 characters from a 31-symbol unambiguous alphabet (31^16, about 79 bits), shown as XXXX-XXXX-XXXX-XXXX. */
function newPurchaseLinkCode(): string
{
    $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    $code = '';
    for ($i = 0; $i < 16; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return implode('-', str_split($code, 4));
}

function normalizePurchaseLinkCode(mixed $code): ?string
{
    if (!is_string($code)) {
        return null;
    }
    $clean = strtoupper(preg_replace('/[\s-]/', '', $code) ?? '');
    return preg_match('/^[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{16}$/D', $clean) === 1 ? $clean : null;
}

function purchaseLinkCodeHash(string $normalized): string
{
    return hash('sha256', 'dammaanad-purchase-link:' . $normalized);
}

/** Issues a new linking code for an in-store order (older unused codes are revoked). Returns the code once. */
function issuePurchaseLinkCode(PDO $pdo, array $order, int $actorId): array
{
    $pdo->prepare('UPDATE purchase_link_codes SET revoked_at = UTC_TIMESTAMP() WHERE order_id = :order AND used_at IS NULL AND revoked_at IS NULL')
        ->execute(['order' => (int) $order['id']]);
    $code = newPurchaseLinkCode();
    $normalized = str_replace('-', '', $code);
    $pdo->prepare(
        'INSERT INTO purchase_link_codes (order_id, customer_id, code_hash, code_hint, expires_at, created_by)
         VALUES (:order, :customer, :hash, :hint, UTC_TIMESTAMP() + INTERVAL :days DAY, :actor)'
    )->execute(['order' => (int) $order['id'], 'customer' => (int) $order['customer_id'], 'hash' => purchaseLinkCodeHash($normalized),
        'hint' => substr($normalized, -4), 'days' => PURCHASE_LINK_TTL_DAYS, 'actor' => $actorId]);
    $id = (int) $pdo->lastInsertId();
    writeAudit($pdo, $actorId, 'purchase_link.issued', 'order', (int) $order['id'], ['codeId' => $id]);
    $expires = $pdo->prepare('SELECT expires_at FROM purchase_link_codes WHERE id = :id');
    $expires->execute(['id' => $id]);
    return ['code' => $code, 'expiresAt' => str_replace(' ', 'T', (string) $expires->fetchColumn()) . 'Z'];
}

/** Customer records with any purchase history (orders or warranties). */
function customerHasPurchases(PDO $pdo, int $customerId): bool
{
    $statement = $pdo->prepare('SELECT (SELECT COUNT(*) FROM orders WHERE customer_id = :a) + (SELECT COUNT(*) FROM warranties WHERE customer_id = :b)');
    $statement->execute(['a' => $customerId, 'b' => $customerId]);
    return (int) $statement->fetchColumn() > 0;
}

/**
 * Moves an in-store customer's purchases onto an online account's customer
 * record ($target) and marks the in-store record as merged. Used only after
 * a valid linking code and matching verified contact, or a manager's approval.
 */
function mergeCustomerInto(PDO $pdo, int $sourceId, int $targetId, int $actorId, string $basis): void
{
    if ($sourceId === $targetId) {
        return;
    }
    foreach (['orders', 'warranties', 'return_requests'] as $table) {
        if ($table === 'return_requests' && !returnsEnabled($pdo)) {
            continue;
        }
        $pdo->prepare('UPDATE ' . $table . ' SET customer_id = :target WHERE customer_id = :source')->execute(['target' => $targetId, 'source' => $sourceId]);
    }
    $pdo->prepare('UPDATE purchase_link_codes SET revoked_at = COALESCE(revoked_at, UTC_TIMESTAMP()) WHERE customer_id = :source AND used_at IS NULL')
        ->execute(['source' => $sourceId]);
    $pdo->prepare('UPDATE purchase_link_codes SET customer_id = :target WHERE customer_id = :source')->execute(['target' => $targetId, 'source' => $sourceId]);
    $pdo->prepare('UPDATE customers SET merged_into_customer_id = :target, user_id = NULL WHERE id = :source')->execute(['target' => $targetId, 'source' => $sourceId]);
    writeAudit($pdo, $actorId, 'customer.merged', 'customer', $targetId, ['from' => $sourceId, 'basis' => $basis]);
}

// ---------------------------------------------------------------------------
// Warranty progress (customer dashboard)
// ---------------------------------------------------------------------------

/** Days before expiry from which an active warranty is shown as "expiring soon". */
const WARRANTY_EXPIRING_DAYS = 30;

/**
 * Coverage progress computed from the stored dates and today's business date
 * (never hard-coded): status, days left, days used and the share remaining.
 *
 * @return array{status:string, remainingDays:int, elapsedDays:int, totalDays:int, percentRemaining:int}
 */
function warrantyProgress(string $coverageStart, string $expiresOn, int $durationDays, ?string $revokedAt, ?string $transferredAt, string $today): array
{
    $total = max(1, $durationDays);
    $base = warrantyStatus($expiresOn, $revokedAt, $transferredAt, $today);
    if ($base === 'revoked' || $base === 'transferred') {
        return ['status' => $base, 'remainingDays' => 0, 'elapsedDays' => min($total, max(0, calendarDaysBetween($coverageStart, $today))), 'totalDays' => $total, 'percentRemaining' => 0];
    }
    if ($today < $coverageStart) {
        return ['status' => 'upcoming', 'remainingDays' => $total, 'elapsedDays' => 0, 'totalDays' => $total, 'percentRemaining' => 100];
    }
    if ($base === 'expired') {
        return ['status' => 'expired', 'remainingDays' => 0, 'elapsedDays' => $total, 'totalDays' => $total, 'percentRemaining' => 0];
    }
    $remaining = min($total, coverageDaysRemaining($today, $expiresOn));
    $percent = intdiv($remaining * 100, $total);
    if ($remaining > 0 && $percent === 0) {
        $percent = 1; // still covered: never show 0 %
    }
    return [
        'status' => $remaining <= WARRANTY_EXPIRING_DAYS ? 'expiring' : 'active',
        'remainingDays' => $remaining,
        'elapsedDays' => $total - $remaining,
        'totalDays' => $total,
        'percentRemaining' => $percent,
    ];
}

// ---------------------------------------------------------------------------
// Order records and their presentation
// ---------------------------------------------------------------------------

/**
 * Inserts an order header and gives it its order number.
 * @return array{id:int, number:string}
 */
function insertOrderHeader(PDO $pdo, array $fields): array
{
    $columns = ['customer_id', 'customer_name', 'customer_phone', 'customer_email', 'channel', 'status', 'fulfilment', 'delivery_zone_id', 'delivery_zone_name',
        'delivery_fee', 'recipient_name', 'recipient_phone', 'address_line', 'delivery_directions', 'subtotal', 'discount_total', 'total', 'payment_method',
        'idempotency_key', 'created_by', 'discount_approval', 'discount_approved_by', 'discount_approved_at', 'is_demo'];
    $values = [];
    foreach ($columns as $column) {
        $values[$column] = $fields[$column] ?? null;
    }
    $values['delivery_fee'] ??= '0.00';
    $values['discount_total'] ??= '0.00';
    $values['discount_approval'] ??= 'not_required';
    $values['is_demo'] ??= 1;
    $pdo->prepare(
        'INSERT INTO orders (' . implode(', ', $columns) . ', reserved_until)
         VALUES (:' . implode(', :', $columns) . ', UTC_TIMESTAMP() + INTERVAL ' . ORDER_RESERVATION_HOURS . ' HOUR)'
    )->execute($values);
    $id = (int) $pdo->lastInsertId();
    $number = orderNumberFor($id, businessToday());
    $pdo->prepare('UPDATE orders SET order_number = :number WHERE id = :id')->execute(['number' => $number, 'id' => $id]);
    return ['id' => $id, 'number' => $number];
}

/** Inserts one order line with the catalog details copied. Returns its id. */
function insertOrderItem(PDO $pdo, int $orderId, array $variant, string $color, int $quantity, int $unitPriceCents, int $discountPerUnitCents): int
{
    $warrantyDays = (int) ($variant['warranty_days'] ?? $variant['product_warranty'] ?? 0);
    if ($warrantyDays < 1) {
        apiError(409, 'WARRANTY_POLICY_MISSING', 'A product in this order has no warranty period configured; it cannot be sold yet.');
    }
    $settings = storeSettings($pdo);
    $pdo->prepare(
        'INSERT INTO order_items (order_id, product_id, variant_id, sku, product_name, variant_label, item_condition, color, quantity, list_price, unit_price,
            discount_per_unit, line_total, warranty_days, warranty_summary_en, warranty_summary_so)
         VALUES (:order, :product, :variant, :sku, :name, :label, :condition, :color, :qty, :list, :unit, :discount, :total, :warranty, :summary_en, :summary_so)'
    )->execute([
        'order' => $orderId,
        'product' => (int) $variant['product_id'],
        'variant' => (int) $variant['id'],
        'sku' => $variant['sku'],
        'name' => $variant['name'] ?? trim($variant['brand'] . ' ' . $variant['model']),
        'label' => variantLabel($variant['ram_gb'] === null ? null : (int) $variant['ram_gb'], $variant['storage_gb'] === null ? null : (int) $variant['storage_gb'], (string) $variant['item_condition'], $variant['processor']),
        'condition' => $variant['item_condition'],
        'color' => $color === '' ? null : $color,
        'qty' => $quantity,
        'list' => $variant['list_price'],
        'unit' => centsToDecimal($unitPriceCents),
        'discount' => centsToDecimal($discountPerUnitCents),
        'total' => centsToDecimal(($unitPriceCents - $discountPerUnitCents) * $quantity),
        'warranty' => $warrantyDays,
        'summary_en' => $variant['warranty_summary_en'] ?? $settings['warranty_terms_en'],
        'summary_so' => $variant['warranty_summary_so'] ?? $settings['warranty_terms_so'],
    ]);
    return (int) $pdo->lastInsertId();
}

/** Locks and returns an order the current user may see (customers: only their own; 404 otherwise). */
function lockAccessibleOrder(PDO $pdo, int $orderId, bool $lock = true, string $notFound = 'The requested order was not found.'): array
{
    $statement = $pdo->prepare('SELECT * FROM orders WHERE id = :id' . ($lock ? ' FOR UPDATE' : ''));
    $statement->execute(['id' => $orderId]);
    $order = $statement->fetch();
    $user = authenticatedUser();
    if ($order && ($user['role'] ?? null) === 'customer') {
        $own = customerProfileId($pdo, (int) $user['id']);
        if ($own === null || (int) $order['customer_id'] !== $own) {
            $order = false;
        }
    } elseif ($order && !in_array($user['role'] ?? null, ['staff', 'manager', 'administrator'], true)) {
        $order = false;
    }
    if (!$order) {
        apiError(404, 'NOT_FOUND', $notFound);
    }
    return $order;
}

function isoUtc(?string $value): ?string
{
    return $value === null ? null : str_replace(' ', 'T', $value) . 'Z';
}

/** Full order for its customer or the store. Unit identifiers are shown to staff, and to the customer once handed over. */
function orderDetail(PDO $pdo, int $orderId): array
{
    $order = lockAccessibleOrder($pdo, $orderId, false);
    $user = authenticatedUser();
    $role = (string) $user['role'];
    $isStore = in_array($role, ['staff', 'manager', 'administrator'], true);
    $items = $pdo->prepare('SELECT i.*, p.slug FROM order_items i JOIN products p ON p.id = i.product_id WHERE i.order_id = :id ORDER BY i.id');
    $items->execute(['id' => $orderId]);
    $itemRows = $items->fetchAll();
    $thumbs = productThumbnails($pdo, array_column($itemRows, 'product_id'));
    $units = $pdo->prepare(
        'SELECT u.*, w.id AS warranty_id, w.expires_on, w.revoked_at FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id
         LEFT JOIN warranties w ON w.order_item_unit_id = u.id WHERE i.order_id = :id ORDER BY u.id'
    );
    $units->execute(['id' => $orderId]);
    $byItem = [];
    $returnable = [];
    $openReturns = [];
    if (returnsEnabled($pdo)) {
        $returns = $pdo->prepare('SELECT order_item_unit_id, id, status FROM return_requests WHERE order_id = :id ORDER BY id');
        $returns->execute(['id' => $orderId]);
        foreach ($returns->fetchAll() as $r) {
            $openReturns[(int) $r['order_item_unit_id']] = ['id' => (int) $r['id'], 'status' => $r['status']];
        }
    }
    $today = businessToday();
    foreach ($units->fetchAll() as $unit) {
        $handed = $unit['handed_over_at'] !== null;
        $showIds = $isStore || ($handed && $unit['status'] === 'sold');
        $handoverDate = $handed ? businessDateOfUtc((string) $unit['handed_over_at']) : null;
        $returnUntil = $handoverDate !== null ? addCalendarDays($handoverDate, RETURN_WINDOW_DAYS) : null;
        $byItem[(int) $unit['order_item_id']][] = [
            'id' => (int) $unit['id'],
            'status' => $unit['status'],
            'serialNumber' => $showIds ? $unit['serial_number'] : null,
            'imei' => $showIds ? $unit['imei'] : null,
            'secondaryImei' => $showIds ? $unit['secondary_imei'] : null,
            'unitPrice' => $unit['unit_price'],
            'discount' => $unit['discount'],
            'handedOverAt' => isoUtc($unit['handed_over_at']),
            'warrantyId' => $unit['warranty_id'] === null ? null : (int) $unit['warranty_id'],
            'warrantyExpiresOn' => $unit['expires_on'],
            'warrantyRevoked' => $unit['revoked_at'] !== null,
            'returnUntil' => $returnUntil,
            'return' => $openReturns[(int) $unit['id']] ?? null,
            'canRequestReturn' => $unit['status'] === 'sold' && $returnUntil !== null && $today <= $returnUntil
                && !in_array($openReturns[(int) $unit['id']]['status'] ?? null, ['requested', 'approved', 'received', 'inspected'], true)
                && returnsEnabled($pdo) && in_array($role, ['customer', 'staff', 'manager'], true),
        ];
    }
    $history = $pdo->prepare('SELECT h.from_status, h.to_status, h.note, h.created_at, u.full_name, r.name AS role FROM order_status_history h
        LEFT JOIN users u ON u.id = h.actor_user_id LEFT JOIN roles r ON r.id = u.role_id WHERE h.order_id = :id ORDER BY h.id');
    $history->execute(['id' => $orderId]);
    $payments = $pdo->prepare('SELECT id, method, scenario, status, amount, reference, is_simulated, created_at, resolved_at FROM demo_payments WHERE order_id = :id ORDER BY id');
    $payments->execute(['id' => $orderId]);
    $refunds = $pdo->prepare('SELECT id, amount, reason, reference, is_simulated, created_at FROM demo_refunds WHERE order_id = :id ORDER BY id');
    $refunds->execute(['id' => $orderId]);
    $customerLinked = null;
    if ($isStore) {
        $linked = $pdo->prepare('SELECT user_id FROM customers WHERE id = :id');
        $linked->execute(['id' => (int) $order['customer_id']]);
        $customerLinked = $linked->fetchColumn() !== null;
    }
    $paid = $order['payment_status'] === 'paid';
    $open = in_array($order['status'], ORDER_OPEN_STATUSES, true);
    $pendingPayment = false;
    $paymentRows = array_map(static function (array $p) use (&$pendingPayment): array {
        $pendingPayment = $pendingPayment || $p['status'] === 'pending';
        return ['id' => (int) $p['id'], 'method' => $p['method'], 'scenario' => $p['scenario'], 'status' => $p['status'], 'amount' => $p['amount'],
            'reference' => $p['reference'], 'simulated' => (int) $p['is_simulated'] === 1, 'createdAt' => isoUtc($p['created_at']), 'resolvedAt' => isoUtc($p['resolved_at'])];
    }, $payments->fetchAll());
    $handedAny = false;
    $handedSold = false;
    foreach ($byItem as $list) {
        foreach ($list as $u) {
            $handedAny = $handedAny || $u['handedOverAt'] !== null;
            $handedSold = $handedSold || ($u['handedOverAt'] !== null && $u['status'] === 'sold');
        }
    }
    $storeActor = in_array($role, ['staff', 'manager'], true);
    $actions = [
        'pay' => demoPaymentsEnabled() && $open && $order['payment_status'] === 'unpaid' && !$pendingPayment
            && !in_array($order['discount_approval'], ['pending', 'rejected'], true)
            && (($role === 'customer' && $order['channel'] === 'online' && $order['payment_method'] !== 'pay_at_store') || $storeActor),
        'payMethods' => $role === 'customer' ? ($order['payment_method'] === 'pay_at_store' ? [] : ONLINE_PAYMENT_METHODS) : ($storeActor ? DEMO_PAYMENT_METHODS : []),
        'cancel' => !$handedAny && (($role === 'customer' && $order['channel'] === 'online' && in_array($order['status'], ['pending', 'confirmed'], true))
            || ($storeActor && in_array($order['status'], ['pending', 'confirmed', 'preparing', 'ready_for_pickup'], true) && ($order['payment_status'] === 'unpaid' || $role === 'manager'))),
        'nextStatuses' => $storeActor ? array_values(array_filter(ORDER_MANUAL_TRANSITIONS[$order['status']] ?? [], static fn (string $s): bool => $s !== 'cancelled'
            && !($s === 'ready_for_pickup' && $order['fulfilment'] !== 'pickup') && !($s === 'out_for_delivery' && ($order['fulfilment'] !== 'delivery' || !$paid))
            && !($s === 'confirmed' && !$paid && $order['payment_method'] !== 'pay_at_store' && $order['channel'] === 'online'))) : [],
        'handOver' => $storeActor && $paid && in_array($order['status'], $order['channel'] === 'in_store' ? ['confirmed', 'preparing', 'ready_for_pickup']
            : ($order['fulfilment'] === 'pickup' ? ['ready_for_pickup'] : ['out_for_delivery']), true),
        'decideDiscount' => $role === 'manager' && $order['discount_approval'] === 'pending' && $open,
        'refund' => $role === 'manager' && demoPaymentsEnabled() && !$open && !$handedSold && in_array($order['payment_status'], ['paid', 'partially_refunded'], true),
        'issueLinkCode' => $storeActor && $customerLinked === false && in_array($order['status'], ['completed', 'delivered'], true),
    ];
    return [
        'id' => (int) $order['id'],
        'orderNumber' => $order['order_number'],
        'channel' => $order['channel'],
        'status' => $order['status'],
        'fulfilment' => $order['fulfilment'],
        'deliveryZoneName' => $order['delivery_zone_name'],
        'deliveryFee' => $order['delivery_fee'],
        'recipientName' => $order['recipient_name'],
        'recipientPhone' => $order['recipient_phone'],
        'addressLine' => $order['address_line'],
        'deliveryDirections' => $order['delivery_directions'],
        'customer' => [
            'id' => (int) $order['customer_id'],
            'name' => $order['customer_name'],
            'phone' => $order['customer_phone'],
            'email' => $order['customer_email'],
            'hasAccount' => $customerLinked,
        ],
        'subtotal' => $order['subtotal'],
        'discountTotal' => $order['discount_total'],
        'total' => $order['total'],
        'currency' => $order['currency'],
        'paymentMethod' => $order['payment_method'],
        'paymentStatus' => $order['payment_status'],
        'discountApproval' => $order['discount_approval'],
        'reservedUntil' => isoUtc($order['reserved_until']),
        'createdAt' => isoUtc($order['created_at']),
        'paidAt' => isoUtc($order['paid_at']),
        'handedOverAt' => isoUtc($order['handed_over_at']),
        'completedAt' => isoUtc($order['completed_at']),
        'cancelledAt' => isoUtc($order['cancelled_at']),
        'cancelReason' => $order['cancel_reason'],
        'isDemo' => (int) $order['is_demo'] === 1,
        'items' => array_map(static fn (array $i): array => [
            'id' => (int) $i['id'],
            'productId' => (int) $i['product_id'],
            'slug' => $i['slug'],
            'variantId' => (int) $i['variant_id'],
            'sku' => $i['sku'],
            'name' => $i['product_name'],
            'variantLabel' => $i['variant_label'],
            'condition' => $i['item_condition'],
            'color' => $i['color'],
            'quantity' => (int) $i['quantity'],
            'listPrice' => $i['list_price'],
            'unitPrice' => $i['unit_price'],
            'discountPerUnit' => $i['discount_per_unit'],
            'lineTotal' => $i['line_total'],
            'warrantyDays' => (int) $i['warranty_days'],
            'warrantySummaryEn' => $i['warranty_summary_en'],
            'warrantySummarySo' => $i['warranty_summary_so'],
            'image' => $thumbs[(int) $i['product_id']] ?? null,
            'units' => $byItem[(int) $i['id']] ?? [],
        ], $itemRows),
        // Notes typed by the store are internal; the customer sees their own and the system's.
        'history' => array_map(static fn (array $h): array => ['from' => $h['from_status'], 'to' => $h['to_status'],
            'note' => $isStore || $h['role'] === null || $h['role'] === 'customer' ? $h['note'] : null,
            'at' => isoUtc($h['created_at']), 'by' => $isStore ? $h['full_name'] : null, 'byRole' => $h['role']], $history->fetchAll()),
        'payments' => $paymentRows,
        'refunds' => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'amount' => $r['amount'], 'reason' => $r['reason'],
            'reference' => $r['reference'], 'simulated' => (int) $r['is_simulated'] === 1, 'createdAt' => isoUtc($r['created_at'])], $refunds->fetchAll()),
        'actions' => $actions,
    ];
}

/** Customer name, phone and email copied onto a new order. */
function customerSnapshot(PDO $pdo, int $customerId): array
{
    $statement = $pdo->prepare('SELECT id, full_name, phone, email, merged_into_customer_id FROM customers WHERE id = :id FOR UPDATE');
    $statement->execute(['id' => $customerId]);
    $row = $statement->fetch();
    if (!$row) {
        apiError(404, 'NOT_FOUND', 'The requested customer was not found.');
    }
    if ($row['merged_into_customer_id'] !== null) {
        apiError(409, 'CUSTOMER_MERGED', 'This customer record was merged into another one; use that record.');
    }
    return ['customer_id' => (int) $row['id'], 'customer_name' => $row['full_name'], 'customer_phone' => $row['phone'], 'customer_email' => $row['email']];
}

/**
 * Cancels an order (locked by the caller): releases reserved units, cancels
 * pending payments and refunds a successful payment in full (simulated).
 */
function cancelLockedOrder(PDO $pdo, array $order, int $actorId, string $reason, string $refundKey): void
{
    $handed = $pdo->prepare("SELECT COUNT(*) FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id WHERE i.order_id = :id AND u.handed_over_at IS NOT NULL");
    $handed->execute(['id' => (int) $order['id']]);
    if ((int) $handed->fetchColumn() > 0) {
        apiError(409, 'PARTIALLY_HANDED_OVER', 'Some units were already handed over. Use a return for those instead of cancelling.');
    }
    releaseOrderUnits($pdo, (int) $order['id'], (string) $order['order_number'], $actorId, 'order_cancelled');
    $pdo->prepare("UPDATE demo_payments SET status = 'cancelled', resolved_at = UTC_TIMESTAMP(), resolved_by = :actor WHERE order_id = :id AND status = 'pending'")
        ->execute(['actor' => $actorId, 'id' => (int) $order['id']]);
    $pdo->prepare("UPDATE orders SET status = 'cancelled', cancelled_at = UTC_TIMESTAMP(), cancel_reason = :reason, reserved_until = NULL WHERE id = :id")
        ->execute(['reason' => mb_substr($reason, 0, 255), 'id' => (int) $order['id']]);
    recordOrderStatus($pdo, (int) $order['id'], (string) $order['status'], 'cancelled', $actorId, $reason);
    if ($order['payment_status'] === 'paid' || $order['payment_status'] === 'partially_refunded') {
        $paid = $pdo->prepare("SELECT amount FROM demo_payments WHERE order_id = :id AND status = 'succeeded'");
        $paid->execute(['id' => (int) $order['id']]);
        $refunded = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM demo_refunds WHERE order_id = :id');
        $refunded->execute(['id' => (int) $order['id']]);
        $left = (int) decimalToCents((string) $paid->fetchColumn()) - (int) decimalToCents((string) $refunded->fetchColumn());
        if ($left > 0) {
            recordDemoRefund($pdo, $order, $left, 'Order cancelled: ' . $reason, $refundKey, $actorId);
        }
    }
    writeAudit($pdo, $actorId, 'order.cancelled', 'order', (int) $order['id']);
    notifyOrderEvent($pdo, (int) $order['id'], 'cancelled', [], $actorId, true, true);
}
