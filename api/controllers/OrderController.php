<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/commerce.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/AccountController.php';

/*
 * Orders (Lab 06 Phase 6E-6G).
 *
 *   POST /orders                               customer checkout (online)
 *   GET  /orders, GET /orders/{id}             customers: their own; store roles: all
 *   POST /orders/{id}/cancel                   customer (before preparation) or store
 *   POST /orders/{id}/status                   staff, manager
 *   POST /orders/{id}/payments                 SIMULATED payment (customer online, or store)
 *   POST /demo-payments/{id}/resolve           settles a "pending" simulated payment
 *   POST /orders/{id}/handover                 staff, manager: activates warranties
 *   POST /orders/{id}/refunds                  manager: simulated refund
 *   POST /orders/{id}/discount-decision        manager
 *   POST /orders/{id}/link-code                staff, manager: in-store purchase linking code
 *
 * Administrators can read orders but not process them (operational
 * read-only rule kept from earlier phases).
 */
final class OrderController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function checkout(): never
    {
        $user = requireRole('customer');
        requireCommerceSchema($this->pdo);
        requireDemoPayments();
        $userId = (int) $user['id'];
        $verified = $this->pdo->prepare('SELECT email_verified_at FROM users WHERE id = :id');
        $verified->execute(['id' => $userId]);
        if ($verified->fetchColumn() === null) {
            apiError(403, 'EMAIL_NOT_VERIFIED', 'Confirm your email address before placing an order. We can send you a new link.');
        }
        $customerId = customerProfileId($this->pdo, $userId);
        if ($customerId === null) {
            apiError(409, 'CUSTOMER_PROFILE_REQUIRED', 'Your account has no customer profile yet.');
        }
        $input = readJsonBody();
        assertNoPaymentCredentials($input);
        $allowed = ['lines', 'fulfilment', 'deliveryZoneId', 'addressId', 'address', 'saveAddress', 'paymentMethod', 'expectedTotal', 'idempotencyKey'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported checkout field. Prices and totals are calculated by the store.']]);
        }
        $key = idempotencyKey($input);
        $existing = $this->existingOrder($customerId, $key);
        if ($existing !== null) {
            sendSuccess(200, orderDetail($this->pdo, $existing), ['duplicate' => true]);
        }
        $fulfilment = $input['fulfilment'] ?? null;
        if (!in_array($fulfilment, ['pickup', 'delivery'], true)) {
            validateFields([['field' => 'fulfilment', 'code' => 'INVALID_VALUE', 'message' => 'Choose store pickup or delivery.']]);
        }
        $method = $input['paymentMethod'] ?? null;
        if (!in_array($method, DEMO_PAYMENT_METHODS, true)) {
            validateFields([['field' => 'paymentMethod', 'code' => 'INVALID_VALUE', 'message' => 'Choose EVC Plus, ZAAD, eDahab or Pay at Store.']]);
        }
        if ($method === 'pay_at_store' && $fulfilment !== 'pickup') {
            validateFields([['field' => 'paymentMethod', 'code' => 'PAYMENT_METHOD_NOT_ALLOWED', 'message' => 'Pay at Store is available for store pickup only.']]);
        }
        $expectedTotal = parseMoneyCents($input['expectedTotal'] ?? null, 'expectedTotal', true, true);
        $fromCart = !array_key_exists('lines', $input);
        $lines = $fromCart ? $this->cartLines($customerId) : normalizeCartLines($input['lines']);
        if ($lines === []) {
            validateFields([['field' => 'lines', 'code' => 'CART_EMPTY', 'message' => 'Your cart is empty.']]);
        }
        $address = $fulfilment === 'delivery' ? $this->deliveryAddress($customerId, $input) : null;
        $zoneId = $address['zoneId'] ?? null;
        reconcileReservations($this->pdo);

        try {
            $orderId = runTransaction($this->pdo, function () use ($customerId, $userId, $key, $fulfilment, $method, $expectedTotal, $lines, $address, $zoneId, $fromCart, $input): int {
                // One customer may hold at most MAX_OPEN_UNPAID_ORDERS unpaid reservations at a time
                // (the customer row lock makes parallel checkouts take turns on the count).
                $this->pdo->prepare('SELECT id FROM customers WHERE id = :id FOR UPDATE')->execute(['id' => $customerId]);
                $open = $this->pdo->prepare(
                    "SELECT COUNT(*) FROM orders WHERE customer_id = :c AND channel = 'online' AND payment_status = 'unpaid'
                       AND status IN ('" . implode("', '", ORDER_OPEN_STATUSES) . "')"
                );
                $open->execute(['c' => $customerId]);
                if ((int) $open->fetchColumn() >= MAX_OPEN_UNPAID_ORDERS) {
                    apiError(409, 'TOO_MANY_OPEN_ORDERS', 'You already have ' . MAX_OPEN_UNPAID_ORDERS . ' unpaid orders holding devices. Pay for or cancel one of them first.');
                }
                // RC2: and at most MAX_OPEN_ONLINE_UNITS devices in online orders that are not handed
                // over yet, paid or not. Simulated payments cost nothing, so paying must not let one
                // account keep stock from everyone else (a paid order holds its units until hand-over).
                $held = $this->pdo->prepare(
                    "SELECT COALESCE(SUM(i.quantity), 0) FROM order_items i JOIN orders o ON o.id = i.order_id
                     WHERE o.customer_id = :c AND o.channel = 'online' AND o.status IN ('" . implode("', '", ORDER_OPEN_STATUSES) . "')"
                );
                $held->execute(['c' => $customerId]);
                if ((int) $held->fetchColumn() + array_sum(array_column($lines, 'quantity')) > MAX_OPEN_ONLINE_UNITS) {
                    apiError(409, 'TOO_MANY_UNITS_HELD', 'Online orders that are not handed over yet may hold at most ' . MAX_OPEN_ONLINE_UNITS
                        . ' devices per customer. Collect or cancel an order first; larger purchases are made at the store.');
                }
                $customer = customerSnapshot($this->pdo, $customerId);
                $variants = lockVariants($this->pdo, array_column($lines, 'variantId'));
                $quote = quoteCartLines($this->pdo, $lines);
                if (!$quote['orderable']) {
                    apiError(409, 'CART_NOT_ORDERABLE', 'Some items are no longer available in the quantity you chose. Review your cart.', array_map(
                        static fn (array $i): array => ['field' => 'lines', 'code' => $i['code'], 'message' => 'Variant ' . $i['variantId']], $quote['issues']
                    ));
                }
                $delivery = deliveryCharge($this->pdo, $fulfilment, $zoneId, true);
                $total = $quote['subtotalCents'] + $delivery['fee'];
                $priceChanged = array_filter($quote['issues'], static fn (array $i): bool => $i['code'] === 'PRICE_CHANGED') !== [];
                if ($total !== $expectedTotal || $priceChanged) {
                    apiError(409, 'PRICE_CHANGED', 'Prices or the delivery fee changed since you looked. Check the new total and confirm again.', [
                        ['field' => 'expectedTotal', 'code' => 'PRICE_CHANGED', 'message' => 'New total: ' . centsToDecimal($total) . ' USD.'],
                    ]);
                }
                $order = insertOrderHeader($this->pdo, $customer + [
                    'channel' => 'online',
                    'status' => 'pending',
                    'fulfilment' => $fulfilment,
                    'delivery_zone_id' => $delivery['zoneId'],
                    'delivery_zone_name' => $delivery['zoneName'],
                    'delivery_fee' => centsToDecimal($delivery['fee']),
                    'recipient_name' => $address['recipientName'] ?? $customer['customer_name'],
                    'recipient_phone' => $address['phone'] ?? $customer['customer_phone'],
                    'address_line' => $address['addressLine'] ?? null,
                    'delivery_directions' => $address['directions'] ?? null,
                    'subtotal' => centsToDecimal($quote['subtotalCents']),
                    'discount_total' => '0.00',
                    'total' => centsToDecimal($total),
                    'payment_method' => $method,
                    'idempotency_key' => $key,
                    'created_by' => $userId,
                ]);
                foreach ($quote['lines'] as $line) {
                    $variant = $variants[$line['variantId']];
                    $unitCents = (int) decimalToCents($line['unitPrice']);
                    $itemId = insertOrderItem($this->pdo, $order['id'], $variant, $line['color'], $line['quantity'], $unitCents, 0);
                    reserveUnits($this->pdo, $itemId, $line['variantId'], $line['color'], $line['quantity'], $unitCents, 0, $userId, $order['number']);
                }
                recordOrderStatus($this->pdo, $order['id'], null, 'pending', $userId, 'Order placed online.');
                if ($fromCart) {
                    $this->pdo->prepare('DELETE ci FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.customer_id = :c')->execute(['c' => $customerId]);
                }
                if ($address !== null && ($input['saveAddress'] ?? false) === true && ($address['addressId'] ?? null) === null) {
                    $this->pdo->prepare(
                        'INSERT INTO customer_addresses (customer_id, recipient_name, phone, delivery_zone_id, address_line, directions) VALUES (:c, :n, :p, :z, :a, :d)'
                    )->execute(['c' => $customerId, 'n' => $address['recipientName'], 'p' => $address['phone'], 'z' => $delivery['zoneId'], 'a' => $address['addressLine'], 'd' => $address['directions']]);
                }
                writeAudit($this->pdo, $userId, 'order.placed', 'order', $order['id'], ['channel' => 'online', 'lines' => count($quote['lines'])]);
                notifyOrderEvent($this->pdo, $order['id'], 'placed', [], null, true);
                return $order['id'];
            });
        } catch (PDOException $exception) {
            if (conflictFrom($exception)) {
                $existing = $this->existingOrder($customerId, $key);
                if ($existing !== null) {
                    sendSuccess(200, orderDetail($this->pdo, $existing), ['duplicate' => true]);
                }
            }
            throw $exception;
        }
        sendSuccess(201, orderDetail($this->pdo, $orderId), ['duplicate' => false]);
    }

    public function index(): never
    {
        $user = requireRole('customer', 'staff', 'manager', 'administrator');
        requireCommerceSchema($this->pdo);
        reconcileReservations($this->pdo);
        $pagination = paginationParams();
        $where = ['1 = 1'];
        $params = [];
        if ($user['role'] === 'customer') {
            $own = customerProfileId($this->pdo, (int) $user['id']);
            $where[] = 'o.customer_id = :own';
            $params['own'] = $own ?? 0;
        }
        $status = enumFilter('status', array_merge(ORDER_STATUSES, ['open']));
        if ($status === 'open') {
            [$in, $values] = sqlPlaceholders('open', ORDER_OPEN_STATUSES);
            $where[] = 'o.status IN (' . $in . ')';
            $params += $values;
        } elseif ($status !== null) {
            $where[] = 'o.status = :status';
            $params['status'] = $status;
        }
        foreach (['channel' => ['online', 'in_store'], 'fulfilment' => ['pickup', 'delivery'], 'paymentStatus' => ['unpaid', 'paid', 'partially_refunded', 'refunded']] as $param => $values) {
            $value = enumFilter($param, $values);
            if ($value !== null) {
                $column = $param === 'paymentStatus' ? 'payment_status' : $param;
                $where[] = 'o.' . $column . ' = :' . $param;
                $params[$param] = $value;
            }
        }
        if (($_GET['discountApproval'] ?? '') === 'pending') {
            $where[] = "o.discount_approval = 'pending'";
        }
        $q = searchTerm('q');
        if ($q !== null && $user['role'] !== 'customer') {
            $where[] = '(o.order_number LIKE :q1 OR o.customer_name LIKE :q2 OR o.customer_phone LIKE :q3 OR o.customer_email LIKE :q4)';
            foreach (['q1', 'q2', 'q3', 'q4'] as $k) {
                $params[$k] = likePattern($q);
            }
        }
        $sql = ' FROM orders o WHERE ' . implode(' AND ', $where);
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*)' . $sql,
            'SELECT o.id, o.order_number, o.channel, o.status, o.fulfilment, o.total, o.payment_method, o.payment_status, o.discount_approval, o.customer_name,
                    o.reserved_until, o.created_at, o.is_demo,
                    (SELECT COALESCE(SUM(i.quantity), 0) FROM order_items i WHERE i.order_id = o.id) AS units,
                    (SELECT i.product_name FROM order_items i WHERE i.order_id = o.id ORDER BY i.id LIMIT 1) AS first_item,
                    (SELECT i.product_id FROM order_items i WHERE i.order_id = o.id ORDER BY i.id LIMIT 1) AS first_product_id'
                . $sql . ' ORDER BY o.created_at DESC, o.id DESC',
            $params,
            $pagination
        );
        // RC4: "image" is the first item's product photo (thumbnail URL or null).
        sendSuccess(200, withProductImages($this->pdo, array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'orderNumber' => $r['order_number'],
            'channel' => $r['channel'],
            'status' => $r['status'],
            'fulfilment' => $r['fulfilment'],
            'total' => $r['total'],
            'paymentMethod' => $r['payment_method'],
            'paymentStatus' => $r['payment_status'],
            'discountApproval' => $r['discount_approval'],
            'customerName' => $r['customer_name'],
            'units' => (int) $r['units'],
            'firstItem' => $r['first_item'],
            'firstProductId' => $r['first_product_id'] === null ? null : (int) $r['first_product_id'],
            'reservedUntil' => isoUtc($r['reserved_until']),
            'createdAt' => isoUtc($r['created_at']),
            'isDemo' => (int) $r['is_demo'] === 1,
        ], $rows), 'firstProductId'), paginationMeta($pagination, $total));
    }

    public function show(int $orderId): never
    {
        requireRole('customer', 'staff', 'manager', 'administrator');
        requireCommerceSchema($this->pdo);
        reconcileReservations($this->pdo);
        sendSuccess(200, orderDetail($this->pdo, $orderId));
    }

    public function cancel(int $orderId): never
    {
        $user = requireRole('customer', 'staff', 'manager');
        requireCommerceSchema($this->pdo);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['reason']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide reason only.']]);
        }
        $reason = optionalString($input, 'reason', 200, 'reason') ?? ($user['role'] === 'customer' ? 'Cancelled by the customer.' : 'Cancelled by the store.');
        runTransaction($this->pdo, function () use ($orderId, $user, $reason): void {
            $order = lockAccessibleOrder($this->pdo, $orderId);
            if ($user['role'] === 'customer' && $order['channel'] !== 'online') {
                apiError(403, 'FORBIDDEN', 'Store sales are cancelled or returned at the store.');
            }
            $allowed = $user['role'] === 'customer' ? ['pending', 'confirmed'] : ['pending', 'confirmed', 'preparing', 'ready_for_pickup'];
            if (!in_array($order['status'], $allowed, true)) {
                apiError(409, 'INVALID_STATE', $user['role'] === 'customer'
                    ? 'This order is already being prepared and can no longer be cancelled online. Contact the store.'
                    : 'This order cannot be cancelled in its current status (' . $order['status'] . ').');
            }
            if ($user['role'] === 'staff' && $order['payment_status'] !== 'unpaid') {
                apiError(403, 'MANAGER_REQUIRED', 'A paid order can be cancelled (and refunded) by a manager only.');
            }
            cancelLockedOrder($this->pdo, $order, (int) $user['id'], $reason, 'cancel-' . $orderId);
        });
        sendSuccess(200, orderDetail($this->pdo, $orderId));
    }

    public function changeStatus(int $orderId): never
    {
        $user = requireRole('staff', 'manager');
        requireCommerceSchema($this->pdo);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['status', 'note']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide status and, optionally, note.']]);
        }
        $to = $input['status'] ?? null;
        if (!is_string($to) || !in_array($to, ORDER_STATUSES, true)) {
            validateFields([['field' => 'status', 'code' => 'INVALID_VALUE', 'message' => 'Unknown order status.']]);
        }
        if ($to === 'cancelled') {
            validateFields([['field' => 'status', 'code' => 'USE_CANCEL', 'message' => 'Use the cancel action to cancel an order.']]);
        }
        $note = optionalString($input, 'note', 200, 'note');
        runTransaction($this->pdo, function () use ($orderId, $to, $note, $user): void {
            $order = lockAccessibleOrder($this->pdo, $orderId);
            $from = (string) $order['status'];
            if (!orderManualTransitionAllowed($from, $to)) {
                apiError(409, 'INVALID_TRANSITION', 'An order cannot move from ' . $from . ' to ' . $to . '.' . (in_array($to, ['completed', 'delivered'], true) ? ' Use hand-over: it records the hand-over and starts the warranties.' : ''));
            }
            $paid = $order['payment_status'] === 'paid';
            if ($to === 'confirmed' && !$paid && !($order['payment_method'] === 'pay_at_store' || $order['channel'] === 'in_store')) {
                apiError(409, 'PAYMENT_REQUIRED', 'This order is confirmed automatically when its payment succeeds.');
            }
            if (in_array($order['discount_approval'], ['pending', 'rejected'], true)) {
                apiError(409, 'DISCOUNT_APPROVAL_PENDING', 'A manager must approve the discount first.');
            }
            if ($to === 'ready_for_pickup' && $order['fulfilment'] !== 'pickup') {
                apiError(409, 'INVALID_TRANSITION', 'Only pickup orders become ready for pickup.');
            }
            if ($to === 'out_for_delivery' && ($order['fulfilment'] !== 'delivery' || !$paid)) {
                apiError(409, 'PAYMENT_REQUIRED', 'Only paid delivery orders can go out for delivery.');
            }
            $this->pdo->prepare('UPDATE orders SET status = :to, completed_at = IF(:done = 1, UTC_TIMESTAMP(), completed_at) WHERE id = :id AND status = :from')
                ->execute(['to' => $to, 'done' => $to === 'completed' ? 1 : 0, 'id' => $orderId, 'from' => $from]);
            recordOrderStatus($this->pdo, $orderId, $from, $to, (int) $user['id'], $note);
            writeAudit($this->pdo, (int) $user['id'], 'order.status_changed', 'order', $orderId, ['from' => $from, 'to' => $to]);
            notifyOrderEvent($this->pdo, $orderId, $to, ['eventSuffix' => (string) time()], (int) $user['id']);
        });
        sendSuccess(200, orderDetail($this->pdo, $orderId));
    }

    /** POST /orders/{id}/payments {method, scenario, idempotencyKey}: a SIMULATED payment. */
    public function pay(int $orderId): never
    {
        $user = requireRole('customer', 'staff', 'manager');
        requireCommerceSchema($this->pdo);
        requireDemoPayments();
        $input = readJsonBody();
        assertNoPaymentCredentials($input);
        if (array_diff(array_keys($input), ['method', 'scenario', 'idempotencyKey']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide method, scenario and idempotencyKey only. No payment details are ever needed.']]);
        }
        $method = $input['method'] ?? null;
        $scenario = $input['scenario'] ?? 'success';
        if (!in_array($method, DEMO_PAYMENT_METHODS, true)) {
            validateFields([['field' => 'method', 'code' => 'INVALID_VALUE', 'message' => 'Use evc_plus, zaad, edahab or pay_at_store.']]);
        }
        if (!in_array($scenario, DEMO_PAYMENT_SCENARIOS, true)) {
            validateFields([['field' => 'scenario', 'code' => 'INVALID_VALUE', 'message' => 'Use success, failure, cancelled or pending.']]);
        }
        $key = idempotencyKey($input);
        $isCustomer = $user['role'] === 'customer';
        if ($isCustomer && !in_array($method, ONLINE_PAYMENT_METHODS, true)) {
            apiError(403, 'FORBIDDEN', 'Pay at Store is recorded by the store when you collect your order.');
        }
        reconcileReservations($this->pdo);
        $result = runTransaction($this->pdo, function () use ($orderId, $method, $scenario, $key, $user, $isCustomer): array {
            $order = lockAccessibleOrder($this->pdo, $orderId);
            $existing = $this->pdo->prepare('SELECT * FROM demo_payments WHERE order_id = :o AND idempotency_key = :k');
            $existing->execute(['o' => $orderId, 'k' => $key]);
            $row = $existing->fetch();
            if ($row) {
                return ['payment' => $row, 'duplicate' => true];
            }
            if ($isCustomer && $order['channel'] !== 'online') {
                apiError(403, 'FORBIDDEN', 'Store sales are paid at the counter.');
            }
            if ($isCustomer && $order['payment_method'] === 'pay_at_store') {
                apiError(409, 'PAY_AT_STORE', 'You chose to pay at the store: the payment is recorded when you collect your order.');
            }
            if ($order['payment_status'] !== 'unpaid') {
                apiError(409, 'ALREADY_PAID', 'This order has already been paid.');
            }
            if (!in_array($order['status'], ORDER_OPEN_STATUSES, true)) {
                apiError(409, $order['cancel_reason'] === 'reservation_expired' ? 'RESERVATION_EXPIRED' : 'INVALID_STATE',
                    $order['cancel_reason'] === 'reservation_expired' ? 'The reservation expired and the order was cancelled. Place a new order.' : 'This order can no longer be paid.');
            }
            if (in_array($order['discount_approval'], ['pending', 'rejected'], true)) {
                apiError(409, 'DISCOUNT_APPROVAL_PENDING', 'A manager must approve the discount before payment.');
            }
            $due = $this->pdo->prepare('SELECT :t < UTC_TIMESTAMP()');
            $due->execute(['t' => $order['reserved_until'] ?? '9999-12-31 00:00:00']);
            if ((int) $due->fetchColumn() === 1) {
                apiError(409, 'RESERVATION_EXPIRED', 'The reservation has expired. Refresh the order.');
            }
            $pending = $this->pdo->prepare("SELECT COUNT(*) FROM demo_payments WHERE order_id = :o AND status = 'pending'");
            $pending->execute(['o' => $orderId]);
            if ((int) $pending->fetchColumn() > 0) {
                apiError(409, 'PAYMENT_PENDING', 'A payment for this order is still pending. Wait for its result.');
            }
            $status = match ($scenario) {
                'success' => 'succeeded',
                'failure' => 'failed',
                'cancelled' => 'cancelled',
                default => 'pending',
            };
            $this->pdo->prepare(
                'INSERT INTO demo_payments (order_id, method, scenario, status, amount, reference, idempotency_key, is_simulated, created_by, resolved_at)
                 VALUES (:o, :m, :s, :st, :a, :r, :k, 1, :u, ' . ($status === 'pending' ? 'NULL' : 'UTC_TIMESTAMP()') . ')'
            )->execute(['o' => $orderId, 'm' => $method, 's' => $scenario, 'st' => $status, 'a' => $order['total'], 'r' => demoReference('PAY'), 'k' => $key, 'u' => (int) $user['id']]);
            $paymentId = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $user['id'], 'payment.simulated', 'order', $orderId, ['paymentId' => $paymentId, 'method' => $method, 'result' => $status]);
            if ($status === 'succeeded') {
                markOrderPaid($this->pdo, $order, $method, (int) $user['id']);
            }
            $find = $this->pdo->prepare('SELECT * FROM demo_payments WHERE id = :id');
            $find->execute(['id' => $paymentId]);
            return ['payment' => $find->fetch(), 'duplicate' => false];
        });
        $payment = $result['payment'];
        sendSuccess($result['duplicate'] ? 200 : 201, [
            'payment' => $this->presentPayment($payment),
            'order' => orderDetail($this->pdo, $orderId),
        ], ['duplicate' => $result['duplicate'], 'simulated' => true]);
    }

    /** POST /demo-payments/{id}/resolve {outcome: success|failure}: the simulated provider answers. */
    public function resolvePayment(int $paymentId): never
    {
        $user = requireRole('customer', 'staff', 'manager');
        requireCommerceSchema($this->pdo);
        requireDemoPayments();
        $input = readJsonBody();
        assertNoPaymentCredentials($input);
        if (array_keys($input) !== ['outcome'] || !in_array($input['outcome'], ['success', 'failure'], true)) {
            validateFields([['field' => 'outcome', 'code' => 'INVALID_VALUE', 'message' => 'Provide outcome: success or failure.']]);
        }
        $find = $this->pdo->prepare('SELECT order_id FROM demo_payments WHERE id = :id');
        $find->execute(['id' => $paymentId]);
        $orderId = $find->fetchColumn();
        if ($orderId === false) {
            apiError(404, 'NOT_FOUND', 'The requested payment was not found.');
        }
        $orderId = (int) $orderId;
        $outcome = runTransaction($this->pdo, function () use ($paymentId, $orderId, $input, $user): string {
            // Same answer whether the payment does not exist or belongs to someone else's order.
            $order = lockAccessibleOrder($this->pdo, $orderId, true, 'The requested payment was not found.');
            if ($user['role'] === 'customer' && $order['channel'] !== 'online') {
                apiError(403, 'FORBIDDEN', 'Store sales are paid at the counter.');
            }
            $lock = $this->pdo->prepare('SELECT * FROM demo_payments WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $paymentId]);
            $payment = $lock->fetch();
            if ($payment['status'] !== 'pending') {
                apiError(409, 'PAYMENT_NOT_PENDING', 'This payment already has a result.');
            }
            if ($input['outcome'] === 'success' && ($order['payment_status'] !== 'unpaid' || !in_array($order['status'], ORDER_OPEN_STATUSES, true))) {
                // Kept: the transaction commits the cancellation; the refusal is sent afterwards.
                $this->pdo->prepare("UPDATE demo_payments SET status = 'cancelled', resolved_at = UTC_TIMESTAMP(), resolved_by = :u WHERE id = :id")
                    ->execute(['u' => (int) $user['id'], 'id' => $paymentId]);
                writeAudit($this->pdo, (int) $user['id'], 'payment.resolved', 'order', $orderId, ['paymentId' => $paymentId, 'result' => 'cancelled']);
                return 'cancelled';
            }
            $status = $input['outcome'] === 'success' ? 'succeeded' : 'failed';
            $this->pdo->prepare('UPDATE demo_payments SET status = :s, resolved_at = UTC_TIMESTAMP(), resolved_by = :u WHERE id = :id AND status = \'pending\'')
                ->execute(['s' => $status, 'u' => (int) $user['id'], 'id' => $paymentId]);
            writeAudit($this->pdo, (int) $user['id'], 'payment.resolved', 'order', $orderId, ['paymentId' => $paymentId, 'result' => $status]);
            if ($status === 'succeeded') {
                markOrderPaid($this->pdo, $order, (string) $payment['method'], (int) $user['id']);
            }
            return $status;
        });
        if ($outcome === 'cancelled') {
            apiError(409, 'INVALID_STATE', 'The order can no longer be paid; the pending payment was cancelled.');
        }
        sendSuccess(200, orderDetail($this->pdo, $orderId), ['simulated' => true]);
    }

    /** POST /orders/{id}/handover {unitIds?, confirmHandover: true}. */
    public function handOver(int $orderId): never
    {
        $user = requireRole('staff', 'manager');
        requireCommerceSchema($this->pdo);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['unitIds', 'confirmHandover']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide confirmHandover and, for a partial hand-over, unitIds.']]);
        }
        if (($input['confirmHandover'] ?? null) !== true) {
            validateFields([['field' => 'confirmHandover', 'code' => 'CONFIRMATION_REQUIRED', 'message' => 'Confirm that the device(s) were physically handed to the customer.']]);
        }
        $unitIds = null;
        if (array_key_exists('unitIds', $input)) {
            if (!is_array($input['unitIds']) || !array_is_list($input['unitIds']) || $input['unitIds'] === [] || count($input['unitIds']) > 50) {
                validateFields([['field' => 'unitIds', 'code' => 'INVALID_VALUE', 'message' => 'Provide a list of unit ids.']]);
            }
            $unitIds = array_map(static fn ($v): int => positiveInt($v, 'unitIds'), $input['unitIds']);
        }
        $result = runTransaction($this->pdo, function () use ($orderId, $unitIds, $user): array {
            lockAccessibleOrder($this->pdo, $orderId);
            return handOverOrderUnits($this->pdo, $orderId, $unitIds, (int) $user['id']);
        });
        sendSuccess(200, ['warranties' => $result['warranties'], 'remainingUnits' => $result['remaining'], 'order' => orderDetail($this->pdo, $orderId)]);
    }

    /** POST /orders/{id}/refunds {amount?, reason, idempotencyKey}: manager, simulated. */
    public function refund(int $orderId): never
    {
        $user = requireRole('manager');
        requireCommerceSchema($this->pdo);
        requireDemoPayments();
        $input = readJsonBody();
        assertNoPaymentCredentials($input);
        if (array_diff(array_keys($input), ['amount', 'reason', 'idempotencyKey']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide amount, reason and idempotencyKey.']]);
        }
        $reason = requiredString($input, 'reason', 200, 'Reason');
        $key = idempotencyKey($input);
        $amount = parseMoneyCents($input['amount'] ?? null, 'amount', false);
        $result = runTransaction($this->pdo, function () use ($orderId, $amount, $reason, $key, $user): array {
            $order = lockAccessibleOrder($this->pdo, $orderId);
            // A device the customer already has is refunded through Returns, which inspects it and closes its warranty.
            $handed = $this->pdo->prepare("SELECT COUNT(*) FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id
                WHERE i.order_id = :id AND u.status = 'sold' AND u.handed_over_at IS NOT NULL");
            $handed->execute(['id' => $orderId]);
            if ((int) $handed->fetchColumn() > 0) {
                apiError(409, 'USE_RETURNS', 'Devices from this order were already handed over. Refund them through Returns so each device is inspected and its warranty is closed.');
            }
            if (in_array($order['status'], ORDER_OPEN_STATUSES, true)) {
                apiError(409, 'CANCEL_TO_REFUND', 'This order is still open. Cancel it instead: the payment is refunded in full and its devices go back on sale.');
            }
            if ($amount === null) {
                $paid = $this->pdo->prepare("SELECT amount FROM demo_payments WHERE order_id = :id AND status = 'succeeded'");
                $paid->execute(['id' => $orderId]);
                $refunded = $this->pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM demo_refunds WHERE order_id = :id');
                $refunded->execute(['id' => $orderId]);
                $amount = (int) decimalToCents((string) $paid->fetchColumn()) - (int) decimalToCents((string) $refunded->fetchColumn());
            }
            return recordDemoRefund($this->pdo, $order, $amount, $reason, $key, (int) $user['id']);
        });
        sendSuccess($result['duplicate'] ? 200 : 201, ['order' => orderDetail($this->pdo, $orderId)], ['duplicate' => $result['duplicate'], 'simulated' => true]);
    }

    /** POST /orders/{id}/discount-decision {decision: approve|reject, note?}: manager. */
    public function decideDiscount(int $orderId): never
    {
        $user = requireRole('manager');
        requireCommerceSchema($this->pdo);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['decision', 'note']) !== [] || !in_array($input['decision'] ?? null, ['approve', 'reject'], true)) {
            validateFields([['field' => 'decision', 'code' => 'INVALID_VALUE', 'message' => 'Provide decision (approve or reject) and an optional note.']]);
        }
        $note = optionalString($input, 'note', 200, 'note');
        runTransaction($this->pdo, function () use ($orderId, $input, $note, $user): void {
            $order = lockAccessibleOrder($this->pdo, $orderId);
            if ($order['discount_approval'] !== 'pending') {
                apiError(409, 'INVALID_STATE', 'This order has no discount waiting for approval.');
            }
            $approved = $input['decision'] === 'approve';
            $this->pdo->prepare('UPDATE orders SET discount_approval = :d, discount_approved_by = :u, discount_approved_at = UTC_TIMESTAMP() WHERE id = :id')
                ->execute(['d' => $approved ? 'approved' : 'rejected', 'u' => (int) $user['id'], 'id' => $orderId]);
            recordOrderStatus($this->pdo, $orderId, (string) $order['status'], (string) $order['status'], (int) $user['id'], ($approved ? 'Discount approved' : 'Discount rejected') . ($note !== null ? ': ' . $note : '.'));
            writeAudit($this->pdo, (int) $user['id'], $approved ? 'order.discount_approved' : 'order.discount_rejected', 'order', $orderId);
            if (!$approved) {
                $order['discount_approval'] = 'rejected';
                cancelLockedOrder($this->pdo, $order, (int) $user['id'], 'Discount rejected by a manager.', 'discount-reject-' . $orderId);
            }
        });
        sendSuccess(200, orderDetail($this->pdo, $orderId));
    }

    /** POST /orders/{id}/link-code: a new single-use code for the customer to attach this purchase to an online account. */
    public function issueLinkCode(int $orderId): never
    {
        $user = requireRole('staff', 'manager');
        requireCommerceSchema($this->pdo);
        $input = readJsonBody();
        if ($input !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Send an empty JSON object.']]);
        }
        if (countRecentAudit($this->pdo, 'purchase_link.issued', ['entity_type' => 'order', 'entity_id' => $orderId], 1440) >= 5) {
            throttleError('RATE_LIMITED', 'Too many codes were issued for this order today.', 1440);
        }
        $code = runTransaction($this->pdo, function () use ($orderId, $user): array {
            $order = lockAccessibleOrder($this->pdo, $orderId);
            if (!in_array($order['status'], ['completed', 'delivered'], true)) {
                apiError(409, 'INVALID_STATE', 'A linking code is issued after the devices are handed over.');
            }
            $customer = $this->pdo->prepare('SELECT user_id FROM customers WHERE id = :id');
            $customer->execute(['id' => (int) $order['customer_id']]);
            if ($customer->fetchColumn() !== null) {
                apiError(409, 'ALREADY_LINKED', 'This customer already has an online account; the purchase is visible there.');
            }
            return issuePurchaseLinkCode($this->pdo, $order, (int) $user['id']);
        });
        sendSuccess(201, $code + ['validForDays' => PURCHASE_LINK_TTL_DAYS]);
    }

    // ------------------------------------------------------------------

    private function existingOrder(int $customerId, string $key): ?int
    {
        $statement = $this->pdo->prepare('SELECT id FROM orders WHERE customer_id = :c AND idempotency_key = :k');
        $statement->execute(['c' => $customerId, 'k' => $key]);
        $id = $statement->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    private function cartLines(int $customerId): array
    {
        $statement = $this->pdo->prepare('SELECT ci.variant_id, ci.color, ci.quantity FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.customer_id = :c ORDER BY ci.id');
        $statement->execute(['c' => $customerId]);
        return array_map(static fn (array $r): array => ['variantId' => (int) $r['variant_id'], 'color' => (string) $r['color'], 'quantity' => (int) $r['quantity'], 'priceSeen' => null], $statement->fetchAll());
    }

    /** Delivery address from a saved address (addressId) or typed in (address {...}). */
    private function deliveryAddress(int $customerId, array $input): array
    {
        if (isset($input['addressId'])) {
            $statement = $this->pdo->prepare('SELECT * FROM customer_addresses WHERE id = :id AND customer_id = :c');
            $statement->execute(['id' => positiveInt($input['addressId'], 'addressId'), 'c' => $customerId]);
            $row = $statement->fetch();
            if (!$row) {
                validateFields([['field' => 'addressId', 'code' => 'NOT_FOUND', 'message' => 'Choose one of your saved addresses.']]);
            }
            return ['addressId' => (int) $row['id'], 'recipientName' => $row['recipient_name'], 'phone' => $row['phone'], 'addressLine' => $row['address_line'],
                'directions' => $row['directions'], 'zoneId' => $input['deliveryZoneId'] ?? $row['delivery_zone_id']];
        }
        $address = $input['address'] ?? null;
        if (is_object($address)) {
            $address = get_object_vars($address);
        }
        if (!is_array($address) || array_diff(array_keys($address), ['recipientName', 'phone', 'addressLine', 'directions']) !== []) {
            validateFields([['field' => 'address', 'code' => 'REQUIRED', 'message' => 'Enter the delivery address (recipient, phone and address).']]);
        }
        $phone = normalizePhone($address['phone'] ?? null);
        if ($phone === null) {
            validateFields([['field' => 'address.phone', 'code' => 'INVALID_PHONE', 'message' => 'Enter a phone number with 7 to 15 digits.']]);
        }
        return [
            'addressId' => null,
            'recipientName' => requiredString($address, 'recipientName', 160, 'Recipient name'),
            'phone' => $phone,
            'addressLine' => requiredString($address, 'addressLine', 255, 'Address'),
            'directions' => optionalString($address, 'directions', 255, 'directions'),
            'zoneId' => $input['deliveryZoneId'] ?? null,
        ];
    }

    private function presentPayment(array $p): array
    {
        return ['id' => (int) $p['id'], 'method' => $p['method'], 'scenario' => $p['scenario'], 'status' => $p['status'], 'amount' => $p['amount'],
            'reference' => $p['reference'], 'simulated' => (int) $p['is_simulated'] === 1, 'createdAt' => isoUtc($p['created_at']), 'resolvedAt' => isoUtc($p['resolved_at'])];
    }
}
