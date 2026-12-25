<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/commerce.php';
require_once __DIR__ . '/../middleware/roles.php';

/*
 * In-store point of sale (Lab 06 Phase 6G).
 *
 *   GET  /pos/units?q=      staff, manager: sellable units found by IMEI or serial number
 *   POST /pos/sales         staff, manager: {customerId, items:[{productItemId, discount?}], idempotencyKey}
 *
 * The price always comes from the catalog (the current selling price); the
 * store cannot type a different price, so a discount cannot be hidden in a
 * price override. Staff may give at most STAFF_DISCOUNT_LIMIT_PERCENT (5 %)
 * off each unit's selling price; anything larger waits for a manager's
 * approval before payment. A sale created by a manager is approved by them.
 * Payment (simulated) and hand-over use the normal order endpoints; the
 * warranty starts only after both.
 */
final class PosController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function units(): never
    {
        requireRole('staff', 'manager');
        requireCommerceSchema($this->pdo);
        reconcileReservations($this->pdo);
        $q = searchTerm('q');
        if ($q === null || mb_strlen($q) < 4) {
            validateFields([['field' => 'q', 'code' => 'INVALID_VALUE', 'message' => 'Type at least 4 characters of the IMEI or serial number.']]);
        }
        $statement = $this->pdo->prepare(
            "SELECT pi.id, pi.serial_number, pi.imei, pi.secondary_imei, pi.color, pi.stock_status, v.id AS variant_id, v.sku, v.item_condition, v.ram_gb, v.storage_gb,
                    v.processor, v.list_price, v.sale_price, COALESCE(v.warranty_days, p.warranty_days) AS warranty_days, v.is_active, p.id AS product_id,
                    p.name, p.brand, p.model, p.archived_at
             FROM product_items pi JOIN product_variants v ON v.id = pi.variant_id JOIN products p ON p.id = pi.product_id
             WHERE (pi.imei LIKE :q1 OR pi.secondary_imei LIKE :q2 OR pi.serial_number LIKE :q3)
             ORDER BY pi.stock_status = 'in_stock' DESC, pi.id LIMIT 20"
        );
        $prefix = addcslashes($q, '\\%_') . '%';
        $statement->execute(['q1' => $prefix, 'q2' => $prefix, 'q3' => $prefix]);
        $rows = $statement->fetchAll();
        $thumbs = productThumbnails($this->pdo, array_column($rows, 'product_id'));
        sendSuccess(200, array_map(function (array $r) use ($thumbs): array {
            $list = (int) decimalToCents($r['list_price']);
            $price = catalogDiscount($list, decimalToCents($r['sale_price']));
            $sellable = $r['stock_status'] === 'in_stock' && (int) $r['is_active'] === 1 && $r['archived_at'] === null && (int) $r['warranty_days'] > 0;
            return [
                'productItemId' => (int) $r['id'],
                'serialNumber' => $r['serial_number'],
                'imei' => $r['imei'],
                'secondaryImei' => $r['secondary_imei'],
                'color' => $r['color'],
                'stockStatus' => $r['stock_status'],
                'sellable' => $sellable,
                'variantId' => (int) $r['variant_id'],
                'sku' => $r['sku'],
                'name' => $r['name'] ?? trim($r['brand'] . ' ' . $r['model']),
                'variantLabel' => variantLabel($r['ram_gb'] === null ? null : (int) $r['ram_gb'], $r['storage_gb'] === null ? null : (int) $r['storage_gb'], (string) $r['item_condition'], $r['processor']),
                'listPrice' => centsToDecimal($list),
                'price' => centsToDecimal($price['priceCents']),
                'warrantyDays' => $r['warranty_days'] === null ? null : (int) $r['warranty_days'],
                'staffDiscountLimit' => centsToDecimal(intdiv($price['priceCents'] * STAFF_DISCOUNT_LIMIT_PERCENT, 100)),
                'image' => $thumbs[(int) $r['product_id']] ?? null,
            ];
        }, $rows), ['staffDiscountLimitPercent' => STAFF_DISCOUNT_LIMIT_PERCENT]);
    }

    public function createSale(): never
    {
        $user = requireRole('staff', 'manager');
        requireCommerceSchema($this->pdo);
        $input = readJsonBody();
        assertNoPaymentCredentials($input);
        if (array_diff(array_keys($input), ['customerId', 'items', 'idempotencyKey', 'note']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide customerId, items and idempotencyKey. Prices come from the catalog.']]);
        }
        $customerId = positiveInt($input['customerId'] ?? null, 'customerId');
        $key = idempotencyKey($input);
        $items = $input['items'] ?? null;
        if (!is_array($items) || !array_is_list($items) || $items === [] || count($items) > 20) {
            validateFields([['field' => 'items', 'code' => 'INVALID_VALUE', 'message' => 'Add 1 to 20 units to the sale.']]);
        }
        $wanted = [];
        foreach ($items as $index => $item) {
            if (is_object($item)) {
                $item = get_object_vars($item);
            }
            if (!is_array($item) || array_diff(array_keys($item), ['productItemId', 'discount']) !== []) {
                validateFields([['field' => 'items[' . $index . ']', 'code' => 'INVALID_FIELDS', 'message' => 'Each item has productItemId and an optional discount (no price).']]);
            }
            $unitId = positiveInt($item['productItemId'] ?? null, 'items[' . $index . '].productItemId');
            if (isset($wanted[$unitId])) {
                validateFields([['field' => 'items[' . $index . ']', 'code' => 'DUPLICATE_UNIT', 'message' => 'The same unit is listed twice.']]);
            }
            $wanted[$unitId] = parseMoneyCents($item['discount'] ?? null, 'items[' . $index . '].discount', false, true) ?? 0;
        }
        $existing = $this->pdo->prepare('SELECT id FROM orders WHERE customer_id = :c AND idempotency_key = :k');
        $existing->execute(['c' => $customerId, 'k' => $key]);
        if (($id = $existing->fetchColumn()) !== false) {
            sendSuccess(200, orderDetail($this->pdo, (int) $id), ['duplicate' => true]);
        }
        $actorId = (int) $user['id'];
        $isManager = $user['role'] === 'manager';
        $note = optionalString($input, 'note', 200, 'note');
        try {
            $orderId = runTransaction($this->pdo, function () use ($customerId, $wanted, $key, $actorId, $isManager, $note): int {
                $customer = customerSnapshot($this->pdo, $customerId);
                $ids = array_keys($wanted);
                sort($ids);
                // Same lock order as the online checkout (configuration rows first, then
                // units), so a counter sale and an online order never wait on each other.
                $peek = $this->pdo->query('SELECT DISTINCT variant_id FROM product_items WHERE variant_id IS NOT NULL AND id IN (' . implode(',', array_map('intval', $ids)) . ')');
                $peekedVariants = array_map('intval', $peek->fetchAll(PDO::FETCH_COLUMN));
                lockVariants($this->pdo, $peekedVariants);
                $lockUnit = $this->pdo->prepare('SELECT id, variant_id, color, stock_status, serial_number, imei, secondary_imei FROM product_items WHERE id = :id FOR UPDATE');
                $units = [];
                foreach ($ids as $unitId) {
                    $lockUnit->execute(['id' => $unitId]);
                    $unit = $lockUnit->fetch();
                    if (!$unit || $unit['variant_id'] === null) {
                        validateFields([['field' => 'items', 'code' => 'UNIT_NOT_FOUND', 'message' => 'Unit ' . $unitId . ' is not a tracked inventory unit.']]);
                    }
                    if (!in_array((int) $unit['variant_id'], $peekedVariants, true)) {
                        apiError(409, 'TRY_AGAIN', 'A unit changed while the sale was being recorded. Try again.');
                    }
                    if ($unit['stock_status'] !== 'in_stock') {
                        apiError(409, 'UNIT_NOT_AVAILABLE', 'A unit is not available for sale (status: ' . $unit['stock_status'] . ').', [
                            ['field' => 'items', 'code' => 'UNIT_NOT_AVAILABLE', 'message' => 'Unit ' . $unitId . '.'],
                        ]);
                    }
                    $units[$unitId] = $unit;
                }
                $variants = $this->lockSellableVariants(array_column($units, 'variant_id'));
                $groups = [];
                $subtotal = 0;
                $discountTotal = 0;
                $needsApproval = false;
                foreach ($units as $unitId => $unit) {
                    $variant = $variants[(int) $unit['variant_id']];
                    $price = catalogDiscount((int) decimalToCents($variant['list_price']), decimalToCents($variant['sale_price']))['priceCents'];
                    $discount = $wanted[$unitId];
                    if ($discount >= $price) {
                        validateFields([['field' => 'items', 'code' => 'DISCOUNT_TOO_LARGE', 'message' => 'A discount must be smaller than the unit price.']]);
                    }
                    if (discountRequiresManagerApproval($price, $price - $discount)) {
                        $needsApproval = true;
                    }
                    $groupKey = $unit['variant_id'] . '|' . (string) $unit['color'] . '|' . $discount;
                    $groups[$groupKey] ??= ['variant' => $variant, 'color' => (string) $unit['color'], 'price' => $price, 'discount' => $discount, 'units' => []];
                    $groups[$groupKey]['units'][] = $unit;
                    $subtotal += $price;
                    $discountTotal += $discount;
                }
                $approval = $discountTotal === 0 ? 'not_required' : ($isManager ? 'approved' : ($needsApproval ? 'pending' : 'not_required'));
                $order = insertOrderHeader($this->pdo, $customer + [
                    'channel' => 'in_store',
                    'status' => 'confirmed',
                    'fulfilment' => 'pickup',
                    'subtotal' => centsToDecimal($subtotal),
                    'discount_total' => centsToDecimal($discountTotal),
                    'total' => centsToDecimal($subtotal - $discountTotal),
                    'idempotency_key' => $key,
                    'created_by' => $actorId,
                    'discount_approval' => $approval,
                    'discount_approved_by' => $approval === 'approved' ? $actorId : null,
                    'discount_approved_at' => $approval === 'approved' ? gmdate('Y-m-d H:i:s') : null,
                ]);
                $insertUnit = $this->pdo->prepare(
                    'INSERT INTO order_item_units (order_item_id, product_item_id, status, serial_number, imei, secondary_imei, unit_price, discount)
                     VALUES (:item, :unit, \'reserved\', :serial, :imei, :secondary, :price, :discount)'
                );
                foreach ($groups as $group) {
                    $itemId = insertOrderItem($this->pdo, $order['id'], $group['variant'], $group['color'], count($group['units']), $group['price'], $group['discount']);
                    foreach ($group['units'] as $unit) {
                        changeInventoryStatus($this->pdo, (int) $unit['id'], 'in_stock', 'reserved', 'order_reserved', null, $actorId, ['order' => $order['number']]);
                        $insertUnit->execute(['item' => $itemId, 'unit' => (int) $unit['id'], 'serial' => $unit['serial_number'], 'imei' => $unit['imei'],
                            'secondary' => $unit['secondary_imei'], 'price' => centsToDecimal($group['price']), 'discount' => centsToDecimal($group['discount'])]);
                    }
                }
                recordOrderStatus($this->pdo, $order['id'], null, 'confirmed', $actorId, 'In-store sale.' . ($note !== null ? ' ' . $note : ''));
                writeAudit($this->pdo, $actorId, 'order.pos_sale_created', 'order', $order['id'], ['units' => count($units), 'discountApproval' => $approval]);
                if ($approval === 'pending') {
                    notify($this->pdo, usersWithRole($this->pdo, 'manager'), 'order.discount_approval', 'order', 'order:' . $order['id'] . ':discount', 'order', $order['id'],
                        ['orderId' => $order['id'], 'orderNumber' => $order['number'], 'discount' => centsToDecimal($discountTotal)]);
                }
                return $order['id'];
            });
        } catch (PDOException $exception) {
            if (conflictFrom($exception)) {
                $existing->execute(['c' => $customerId, 'k' => $key]);
                if (($id = $existing->fetchColumn()) !== false) {
                    sendSuccess(200, orderDetail($this->pdo, (int) $id), ['duplicate' => true]);
                }
            }
            throw $exception;
        }
        sendSuccess(201, orderDetail($this->pdo, $orderId), ['duplicate' => false]);
    }

    /** Locks the variants of the chosen units; each must be active, not archived and have a warranty period. */
    private function lockSellableVariants(array $variantIds): array
    {
        $variants = lockVariants($this->pdo, $variantIds);
        foreach (array_unique(array_map('intval', $variantIds)) as $id) {
            $variant = $variants[$id] ?? null;
            $warranty = (int) ($variant['warranty_days'] ?? $variant['product_warranty'] ?? 0);
            if ($variant === null || (int) $variant['is_active'] !== 1 || $variant['archived_at'] !== null || $warranty < 1) {
                apiError(409, 'UNIT_NOT_AVAILABLE', 'A unit belongs to a configuration that is not on sale (inactive, archived or without a warranty period).');
            }
        }
        return $variants;
    }
}
