<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/commerce.php';
require_once __DIR__ . '/../middleware/roles.php';

/*
 * Returns (Lab 06 Phase 6H), demonstration policy: RETURN_WINDOW_DAYS (7)
 * calendar days after hand-over (business dates, Africa/Mogadishu).
 *
 *   requested -> approved | rejected                      manager
 *   approved  -> received   (device back; warranty revoked) staff, manager
 *   received  -> inspected  (resellable | damaged | faulty) staff, manager
 *   inspected -> refunded   (simulated refund)              manager
 *   inspected -> exchanged  (another unit, same configuration) staff, manager
 *
 * A returned device is never put back on sale automatically: it stays in
 * stock status "returned" (resellable) or becomes "damaged" (damaged or
 * faulty). Only a manager can put a returned unit back in stock, on the
 * inventory screen, after inspection.
 */
final class ReturnController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(): never
    {
        $user = requireRole('customer', 'staff', 'manager');
        requireCommerceSchema($this->pdo, true);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['orderItemUnitId', 'reason', 'preferredResolution']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide orderItemUnitId, reason and preferredResolution.']]);
        }
        $unitId = positiveInt($input['orderItemUnitId'] ?? null, 'orderItemUnitId');
        $reason = requiredString($input, 'reason', 500, 'Reason');
        $resolution = $input['preferredResolution'] ?? 'refund';
        if (!in_array($resolution, ['refund', 'exchange'], true)) {
            validateFields([['field' => 'preferredResolution', 'code' => 'INVALID_VALUE', 'message' => 'Choose refund or exchange.']]);
        }
        $id = runTransaction($this->pdo, function () use ($unitId, $reason, $resolution, $user): int {
            $find = $this->pdo->prepare('SELECT u.*, i.order_id FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id WHERE u.id = :id');
            $find->execute(['id' => $unitId]);
            $unit = $find->fetch();
            if (!$unit) {
                apiError(404, 'NOT_FOUND', 'The requested unit was not found.');
            }
            $order = lockAccessibleOrder($this->pdo, (int) $unit['order_id']);
            $lock = $this->pdo->prepare('SELECT * FROM order_item_units WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $unitId]);
            $unit = $lock->fetch() + ['order_id' => (int) $order['id']];
            if ($unit['status'] !== 'sold' || $unit['handed_over_at'] === null) {
                apiError(409, 'NOT_RETURNABLE', 'Only a device that was handed over can be returned.');
            }
            $until = addCalendarDays(businessDateOfUtc((string) $unit['handed_over_at']), RETURN_WINDOW_DAYS);
            if (businessToday() > $until) {
                apiError(409, 'RETURN_WINDOW_CLOSED', 'The ' . RETURN_WINDOW_DAYS . '-day return period ended on ' . $until . '. Warranty claims remain available for faults.');
            }
            $open = $this->pdo->prepare("SELECT id FROM return_requests WHERE order_item_unit_id = :u AND status IN ('requested', 'approved', 'received', 'inspected') LIMIT 1");
            $open->execute(['u' => $unitId]);
            if ($open->fetchColumn() !== false) {
                apiError(409, 'RETURN_ALREADY_OPEN', 'A return for this device is already in progress.');
            }
            try {
                $this->pdo->prepare(
                    'INSERT INTO return_requests (order_id, order_item_unit_id, customer_id, reason, preferred_resolution, requested_by) VALUES (:o, :u, :c, :r, :p, :by)'
                )->execute(['o' => (int) $order['id'], 'u' => $unitId, 'c' => (int) $order['customer_id'], 'r' => $reason, 'p' => $resolution, 'by' => (int) $user['id']]);
            } catch (PDOException $exception) {
                if (conflictFrom($exception)) {
                    apiError(409, 'RETURN_ALREADY_OPEN', 'A return for this device is already in progress.');
                }
                throw $exception;
            }
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $user['id'], 'return.requested', 'return_request', $id, ['order' => $order['order_number']]);
            notify($this->pdo, usersWithRole($this->pdo, 'manager', (int) $user['id']), 'return.requested', 'order', 'return:' . $id . ':requested', 'return_request', $id,
                ['returnId' => $id, 'orderNumber' => $order['order_number']]);
            return $id;
        });
        sendSuccess(201, $this->detail($id));
    }

    public function index(): never
    {
        $user = requireRole('customer', 'staff', 'manager', 'administrator');
        requireCommerceSchema($this->pdo, true);
        $pagination = paginationParams();
        $where = ['1 = 1'];
        $params = [];
        if ($user['role'] === 'customer') {
            $where[] = 'r.customer_id = :own';
            $params['own'] = customerProfileId($this->pdo, (int) $user['id']) ?? 0;
        }
        $status = enumFilter('status', ['requested', 'approved', 'rejected', 'received', 'inspected', 'refunded', 'exchanged', 'closed', 'open']);
        if ($status === 'open') {
            $where[] = "r.status IN ('requested', 'approved', 'received', 'inspected')";
        } elseif ($status === 'closed') {
            // RC2: the counterpart of "open": every finished return. No workflow sets the
            // reserved schema status "closed" itself; the finished ones end as rejected,
            // refunded or exchanged (a "closed" row, should one ever exist, is included).
            $where[] = "r.status IN ('rejected', 'refunded', 'exchanged', 'closed')";
        } elseif ($status !== null) {
            $where[] = 'r.status = :status';
            $params['status'] = $status;
        }
        $sql = ' FROM return_requests r JOIN orders o ON o.id = r.order_id JOIN order_item_units u ON u.id = r.order_item_unit_id
                 JOIN order_items i ON i.id = u.order_item_id WHERE ' . implode(' AND ', $where);
        [$rows, $total] = paginatedQuery($this->pdo, 'SELECT COUNT(*)' . $sql,
            'SELECT r.id, r.status, r.preferred_resolution, r.created_at, r.inspection_result, o.order_number, o.customer_name, i.product_name, i.variant_label' . $sql . ' ORDER BY r.created_at DESC, r.id DESC',
            $params, $pagination);
        sendSuccess(200, array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'status' => $r['status'],
            'preferredResolution' => $r['preferred_resolution'],
            'inspectionResult' => $r['inspection_result'],
            'orderNumber' => $r['order_number'],
            'customerName' => $r['customer_name'],
            'product' => $r['product_name'],
            'variantLabel' => $r['variant_label'],
            'createdAt' => isoUtc($r['created_at']),
        ], $rows), paginationMeta($pagination, $total));
    }

    public function show(int $returnId): never
    {
        requireRole('customer', 'staff', 'manager', 'administrator');
        requireCommerceSchema($this->pdo, true);
        sendSuccess(200, $this->detail($returnId));
    }

    public function decide(int $returnId): never
    {
        $user = requireRole('manager');
        requireCommerceSchema($this->pdo, true);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['decision', 'note']) !== [] || !in_array($input['decision'] ?? null, ['approve', 'reject'], true)) {
            validateFields([['field' => 'decision', 'code' => 'INVALID_VALUE', 'message' => 'Provide decision (approve or reject) and an optional note.']]);
        }
        $note = optionalString($input, 'note', 255, 'note');
        if ($input['decision'] === 'reject' && $note === null) {
            validateFields([['field' => 'note', 'code' => 'REQUIRED', 'message' => 'Give the customer a reason for the rejection.']]);
        }
        runTransaction($this->pdo, function () use ($returnId, $input, $note, $user): void {
            $return = $this->lockReturn($returnId, ['requested']);
            $status = $input['decision'] === 'approve' ? 'approved' : 'rejected';
            $this->pdo->prepare('UPDATE return_requests SET status = :s, decided_by = :u, decided_at = UTC_TIMESTAMP(), decision_note = :n WHERE id = :id')
                ->execute(['s' => $status, 'u' => (int) $user['id'], 'n' => $note, 'id' => $returnId]);
            $this->recordStep($return, $status, (int) $user['id']);
        });
        sendSuccess(200, $this->detail($returnId));
    }

    /** POST /returns/{id}/receive: the device is back in the store; its warranty is revoked. */
    public function receive(int $returnId): never
    {
        $user = requireRole('staff', 'manager');
        requireCommerceSchema($this->pdo, true);
        $this->emptyBody();
        runTransaction($this->pdo, function () use ($returnId, $user): void {
            $return = $this->lockReturn($returnId, ['approved']);
            $order = lockAccessibleOrder($this->pdo, (int) $return['order_id']);
            $unit = $this->lockUnit((int) $return['order_item_unit_id']);
            $warranty = $this->pdo->prepare('SELECT id, revoked_at FROM warranties WHERE order_item_unit_id = :u FOR UPDATE');
            $warranty->execute(['u' => (int) $unit['id']]);
            $warrantyRow = $warranty->fetch();
            if ($warrantyRow) {
                $open = $this->pdo->prepare('SELECT COUNT(*) FROM claims WHERE warranty_id = :w AND status IN (\'' . implode("', '", openClaimStatuses()) . '\')');
                $open->execute(['w' => (int) $warrantyRow['id']]);
                if ((int) $open->fetchColumn() > 0) {
                    apiError(409, 'OPEN_CLAIM', 'This device has an open warranty claim. Finish or close the claim first.');
                }
            }
            $item = $this->pdo->prepare('SELECT stock_status FROM product_items WHERE id = :id FOR UPDATE');
            $item->execute(['id' => (int) $unit['product_item_id']]);
            changeInventoryStatus($this->pdo, (int) $unit['product_item_id'], (string) $item->fetchColumn(), 'returned', 'order_returned', 'Customer return', (int) $user['id'], ['return' => $returnId]);
            $this->pdo->prepare("UPDATE order_item_units SET status = 'returned' WHERE id = :id AND status = 'sold'")->execute(['id' => (int) $unit['id']]);
            $revoked = false;
            if ($warrantyRow && $warrantyRow['revoked_at'] === null) {
                $this->pdo->prepare('UPDATE warranties SET revoked_at = UTC_TIMESTAMP() WHERE id = :id AND revoked_at IS NULL')->execute(['id' => (int) $warrantyRow['id']]);
                writeAudit($this->pdo, (int) $user['id'], 'warranty.revoked', 'warranty', (int) $warrantyRow['id'], ['reason' => 'returned', 'return' => $returnId]);
                $revoked = true;
            }
            $this->pdo->prepare("UPDATE return_requests SET status = 'received', received_by = :u, received_at = UTC_TIMESTAMP(), warranty_revoked = :w WHERE id = :id")
                ->execute(['u' => (int) $user['id'], 'w' => $revoked ? 1 : 0, 'id' => $returnId]);
            $this->recordStep($return, 'received', (int) $user['id']);
            $left = $this->pdo->prepare("SELECT COUNT(*) FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id WHERE i.order_id = :o AND u.status IN ('sold', 'reserved')");
            $left->execute(['o' => (int) $order['id']]);
            if ((int) $left->fetchColumn() === 0 && in_array($order['status'], ['completed', 'delivered'], true)) {
                $this->pdo->prepare("UPDATE orders SET status = 'returned' WHERE id = :id")->execute(['id' => (int) $order['id']]);
                recordOrderStatus($this->pdo, (int) $order['id'], (string) $order['status'], 'returned', (int) $user['id'], 'Every device of this order was returned.');
            }
        });
        sendSuccess(200, $this->detail($returnId));
    }

    /** POST /returns/{id}/inspect {result: resellable|damaged|faulty, note?}. */
    public function inspect(int $returnId): never
    {
        $user = requireRole('staff', 'manager');
        requireCommerceSchema($this->pdo, true);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['result', 'note']) !== [] || !in_array($input['result'] ?? null, ['resellable', 'damaged', 'faulty'], true)) {
            validateFields([['field' => 'result', 'code' => 'INVALID_VALUE', 'message' => 'Provide result (resellable, damaged or faulty) and an optional note.']]);
        }
        $note = optionalString($input, 'note', 255, 'note');
        runTransaction($this->pdo, function () use ($returnId, $input, $note, $user): void {
            $return = $this->lockReturn($returnId, ['received']);
            $unit = $this->lockUnit((int) $return['order_item_unit_id']);
            if ($input['result'] !== 'resellable') {
                $item = $this->pdo->prepare('SELECT stock_status FROM product_items WHERE id = :id FOR UPDATE');
                $item->execute(['id' => (int) $unit['product_item_id']]);
                if ($item->fetchColumn() === 'returned') {
                    changeInventoryStatus($this->pdo, (int) $unit['product_item_id'], 'returned', 'damaged', 'status_changed', 'Return inspection: ' . $input['result'], (int) $user['id'], ['return' => $returnId]);
                }
            }
            $this->pdo->prepare("UPDATE return_requests SET status = 'inspected', inspection_result = :r, inspection_note = :n, inspected_by = :u, inspected_at = UTC_TIMESTAMP() WHERE id = :id")
                ->execute(['r' => $input['result'], 'n' => $note, 'u' => (int) $user['id'], 'id' => $returnId]);
            $this->recordStep($return, 'inspected', (int) $user['id']);
        });
        sendSuccess(200, $this->detail($returnId));
    }

    /** POST /returns/{id}/refund {idempotencyKey}: manager, simulated refund of what was paid for the unit. */
    public function refund(int $returnId): never
    {
        $user = requireRole('manager');
        requireCommerceSchema($this->pdo, true);
        requireDemoPayments();
        $input = readJsonBody();
        assertNoPaymentCredentials($input);
        if (array_diff(array_keys($input), ['idempotencyKey']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide idempotencyKey only.']]);
        }
        $key = idempotencyKey($input);
        runTransaction($this->pdo, function () use ($returnId, $key, $user): void {
            $return = $this->lockReturn($returnId, ['inspected', 'refunded']);
            if ($return['status'] === 'refunded') {
                return; // repeated request
            }
            $order = lockAccessibleOrder($this->pdo, (int) $return['order_id']);
            $unit = $this->lockUnit((int) $return['order_item_unit_id']);
            $amount = (int) decimalToCents($unit['unit_price']) - (int) decimalToCents($unit['discount']);
            recordDemoRefund($this->pdo, $order, $amount, 'Return ' . $returnId, $key, (int) $user['id'], $returnId);
            $this->pdo->prepare("UPDATE return_requests SET status = 'refunded' WHERE id = :id")->execute(['id' => $returnId]);
            $this->recordStep($return, 'refunded', (int) $user['id']);
            $fresh = lockAccessibleOrder($this->pdo, (int) $order['id']);
            if ($fresh['status'] === 'returned') {
                $this->pdo->prepare("UPDATE orders SET status = 'refunded' WHERE id = :id")->execute(['id' => (int) $order['id']]);
                recordOrderStatus($this->pdo, (int) $order['id'], 'returned', 'refunded', (int) $user['id'], 'Returned devices refunded (simulated).');
            }
        });
        sendSuccess(200, $this->detail($returnId), ['simulated' => true]);
    }

    /** POST /returns/{id}/exchange {productItemId}: another in-stock unit of the same configuration, handed over now. */
    public function exchange(int $returnId): never
    {
        $user = requireRole('staff', 'manager');
        requireCommerceSchema($this->pdo, true);
        $input = readJsonBody();
        if (array_keys($input) !== ['productItemId']) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide productItemId only.']]);
        }
        $newItemId = positiveInt($input['productItemId'], 'productItemId');
        $warranty = runTransaction($this->pdo, function () use ($returnId, $newItemId, $user): array {
            $return = $this->lockReturn($returnId, ['inspected']);
            $order = lockAccessibleOrder($this->pdo, (int) $return['order_id']);
            $old = $this->lockUnit((int) $return['order_item_unit_id']);
            $line = $this->pdo->prepare('SELECT * FROM order_items WHERE id = :id');
            $line->execute(['id' => (int) $old['order_item_id']]);
            $lineRow = $line->fetch();
            $item = $this->pdo->prepare('SELECT id, variant_id, stock_status, serial_number, imei, secondary_imei FROM product_items WHERE id = :id FOR UPDATE');
            $item->execute(['id' => $newItemId]);
            $newItem = $item->fetch();
            if (!$newItem || $newItem['stock_status'] !== 'in_stock' || (int) $newItem['variant_id'] !== (int) $lineRow['variant_id']) {
                apiError(409, 'EXCHANGE_UNIT_INVALID', 'Choose an in-stock unit of the same configuration (' . $lineRow['variant_label'] . ').');
            }
            changeInventoryStatus($this->pdo, $newItemId, 'in_stock', 'sold', 'order_sold', 'Exchange for return ' . $returnId, (int) $user['id'], ['order' => $order['order_number']]);
            $this->pdo->prepare(
                'INSERT INTO order_item_units (order_item_id, product_item_id, status, serial_number, imei, secondary_imei, unit_price, discount, handed_over_at, handed_over_by)
                 VALUES (:item, :unit, \'sold\', :serial, :imei, :secondary, :price, :discount, UTC_TIMESTAMP(), :u)'
            )->execute(['item' => (int) $lineRow['id'], 'unit' => $newItemId, 'serial' => $newItem['serial_number'], 'imei' => $newItem['imei'],
                'secondary' => $newItem['secondary_imei'], 'price' => $old['unit_price'], 'discount' => $old['discount'], 'u' => (int) $user['id']]);
            $newUnitId = (int) $this->pdo->lastInsertId();
            $unitRow = ['id' => $newUnitId, 'product_item_id' => $newItemId, 'unit_price' => $old['unit_price'], 'discount' => $old['discount'],
                'warranty_days' => $lineRow['warranty_days'], 'list_price' => $lineRow['list_price'],
                'warranty_summary_en' => $lineRow['warranty_summary_en'], 'warranty_summary_so' => $lineRow['warranty_summary_so']];
            $warranty = activateSaleWarranty($this->pdo, $order, $unitRow, (int) $user['id'], businessToday());
            $this->pdo->prepare("UPDATE return_requests SET status = 'exchanged', exchange_unit_id = :n WHERE id = :id")->execute(['n' => $newUnitId, 'id' => $returnId]);
            if ($order['status'] === 'returned') {
                $back = $order['fulfilment'] === 'delivery' && $order['channel'] === 'online' ? 'delivered' : 'completed';
                $this->pdo->prepare('UPDATE orders SET status = :s WHERE id = :id')->execute(['s' => $back, 'id' => (int) $order['id']]);
                recordOrderStatus($this->pdo, (int) $order['id'], 'returned', $back, (int) $user['id'], 'Exchanged device handed over.');
            }
            $this->recordStep($return, 'exchanged', (int) $user['id']);
            return $warranty;
        });
        sendSuccess(200, ['warranty' => $warranty, 'return' => $this->detail($returnId)]);
    }

    // ------------------------------------------------------------------

    private function emptyBody(): void
    {
        $raw = file_get_contents('php://input');
        if ($raw !== false && trim($raw) !== '' && trim($raw) !== '{}') {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Send an empty JSON object.']]);
        }
    }

    private function lockReturn(int $returnId, array $allowedStatuses): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM return_requests WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $returnId]);
        $row = $statement->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'The requested return was not found.');
        }
        lockAccessibleOrder($this->pdo, (int) $row['order_id']);
        if (!in_array($row['status'], $allowedStatuses, true)) {
            apiError(409, 'INVALID_STATE', 'This return is ' . $row['status'] . '; that step is not possible now.');
        }
        return $row;
    }

    private function lockUnit(int $unitId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM order_item_units WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $unitId]);
        return $statement->fetch();
    }

    private function recordStep(array $return, string $status, int $actorId): void
    {
        writeAudit($this->pdo, $actorId, 'return.' . $status, 'return_request', (int) $return['id']);
        $owner = orderOwnerRecipients($this->pdo, (int) $return['order_id']);
        notify($this->pdo, array_values(array_filter($owner, static fn (array $r): bool => (int) $r['userId'] !== $actorId)), 'return.' . $status, 'order',
            'return:' . (int) $return['id'] . ':' . $status, 'return_request', (int) $return['id'], ['returnId' => (int) $return['id'], 'status' => $status]);
    }

    private function detail(int $returnId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.*, o.order_number, o.customer_name, i.product_name, i.variant_label, u.unit_price, u.discount, u.serial_number, u.imei, u.handed_over_at,
                    d.full_name AS decided_by_name
             FROM return_requests r JOIN orders o ON o.id = r.order_id JOIN order_item_units u ON u.id = r.order_item_unit_id
             JOIN order_items i ON i.id = u.order_item_id LEFT JOIN users d ON d.id = r.decided_by WHERE r.id = :id'
        );
        $statement->execute(['id' => $returnId]);
        $row = $statement->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'The requested return was not found.');
        }
        lockAccessibleOrder($this->pdo, (int) $row['order_id'], false);
        $user = authenticatedUser();
        $isStore = $user['role'] !== 'customer';
        $refund = $this->pdo->prepare('SELECT amount, reference, created_at FROM demo_refunds WHERE return_request_id = :id');
        $refund->execute(['id' => $returnId]);
        $refundRow = $refund->fetch();
        $handover = $row['handed_over_at'] === null ? null : businessDateOfUtc((string) $row['handed_over_at']);
        return [
            'id' => (int) $row['id'],
            'orderId' => (int) $row['order_id'],
            'orderNumber' => $row['order_number'],
            'customerName' => $row['customer_name'],
            'orderItemUnitId' => (int) $row['order_item_unit_id'],
            'product' => $row['product_name'],
            'variantLabel' => $row['variant_label'],
            'serialNumber' => $row['serial_number'],
            'imei' => $row['imei'],
            'pricePaid' => centsToDecimal((int) decimalToCents($row['unit_price']) - (int) decimalToCents($row['discount'])),
            'handoverDate' => $handover,
            'returnUntil' => $handover === null ? null : addCalendarDays($handover, RETURN_WINDOW_DAYS),
            'reason' => $row['reason'],
            'preferredResolution' => $row['preferred_resolution'],
            'status' => $row['status'],
            'decisionNote' => $row['decision_note'],
            'decidedBy' => $isStore ? $row['decided_by_name'] : null,
            'decidedAt' => isoUtc($row['decided_at']),
            'receivedAt' => isoUtc($row['received_at']),
            'inspectionResult' => $row['inspection_result'],
            'inspectionNote' => $isStore ? $row['inspection_note'] : null,
            'inspectedAt' => isoUtc($row['inspected_at']),
            'warrantyRevoked' => (int) $row['warranty_revoked'] === 1,
            'exchangeUnitId' => $row['exchange_unit_id'] === null ? null : (int) $row['exchange_unit_id'],
            'refund' => $refundRow ? ['amount' => $refundRow['amount'], 'reference' => $refundRow['reference'], 'simulated' => true, 'createdAt' => isoUtc($refundRow['created_at'])] : null,
            'createdAt' => isoUtc($row['created_at']),
            'actions' => [
                'decide' => $user['role'] === 'manager' && $row['status'] === 'requested',
                'receive' => in_array($user['role'], ['staff', 'manager'], true) && $row['status'] === 'approved',
                'inspect' => in_array($user['role'], ['staff', 'manager'], true) && $row['status'] === 'received',
                'refund' => $user['role'] === 'manager' && $row['status'] === 'inspected' && demoPaymentsEnabled(),
                'exchange' => in_array($user['role'], ['staff', 'manager'], true) && $row['status'] === 'inspected',
            ],
        ];
    }
}
