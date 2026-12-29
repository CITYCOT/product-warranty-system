<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/business_rules.php';
require_once __DIR__ . '/../helpers/inventory.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/../helpers/workflow_notifications.php';

final class WarrantyController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        $customerId = positiveInt($input['customerId'] ?? null, 'customerId');
        $itemId = positiveInt($input['productItemId'] ?? null, 'productItemId');
        $purchaseDate = validDate($input['purchaseDate'] ?? null, 'purchaseDate', false);
        $coverageStart = validDate($input['coverageStart'] ?? null, 'coverageStart');
        $duration = positiveInt($input['coverageDurationDays'] ?? null, 'coverageDurationDays', 65535);
        $receipt = optionalString($input, 'receiptReference', 120, 'receiptReference');
        $allowed = ['customerId', 'productItemId', 'purchaseDate', 'coverageStart', 'coverageDurationDays', 'receiptReference'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported warranty field.']]);
        }

        $customer = $this->pdo->prepare('SELECT id FROM customers WHERE id = :id');
        $customer->execute(['id' => $customerId]);
        if (!$customer->fetchColumn()) {
            apiError(404, 'NOT_FOUND', 'The requested customer was not found.');
        }
        $start = new DateTimeImmutable($coverageStart);
        $daysToAdd = $duration - (WARRANTY_DATE_BOUNDARY === 'inclusive' ? 1 : 0);
        $expiresOn = $start->modify('+' . $daysToAdd . ' days')->format('Y-m-d');
        [$qrToken, $tokenHash] = newQrToken();

        $id = runTransaction($this->pdo, function () use (
            $customerId,
            $itemId,
            $actor,
            $purchaseDate,
            $coverageStart,
            $duration,
            $expiresOn,
            $receipt,
            $tokenHash
        ): int {
            // Lock the physical item so two registrations for it cannot overlap.
            $tracked = inventoryEnabled($this->pdo);
            $item = $this->pdo->prepare('SELECT id' . ($tracked ? ', stock_status' : '') . ' FROM product_items WHERE id = :id FOR UPDATE');
            $item->execute(['id' => $itemId]);
            $itemRow = $item->fetch();
            if (!$itemRow) {
                apiError(404, 'NOT_FOUND', 'The requested product item was not found.');
            }
            // Phase 6B: a tracked inventory unit that is reserved, damaged, under
            // repair, unavailable or returned is not in a state to be handed to a customer.
            $stockStatus = $tracked ? ($itemRow['stock_status'] ?? null) : null;
            if ($stockStatus !== null && !in_array($stockStatus, INVENTORY_WARRANTY_STATUSES, true)) {
                apiError(409, 'UNIT_NOT_AVAILABLE', 'This unit is not available for sale in inventory, so a warranty cannot be registered for it.', [
                    ['field' => 'productItemId', 'code' => 'UNIT_NOT_AVAILABLE', 'message' => 'Inventory status: ' . $stockStatus . '.'],
                ]);
            }
            assertNoOverlappingWarranty($this->pdo, $itemId, $coverageStart, $expiresOn);

            $statement = $this->pdo->prepare(
                'INSERT INTO warranties
                 (customer_id, product_item_id, registered_by, purchase_date, coverage_start,
                  coverage_duration_days, expires_on, receipt_reference, qr_token_hash)
                 VALUES
                 (:customer_id, :item_id, :registrar, :purchase_date, :coverage_start,
                  :duration, :expires_on, :receipt, :token_hash)'
            );
            $statement->execute([
                'customer_id' => $customerId,
                'item_id' => $itemId,
                'registrar' => (int) $actor['id'],
                'purchase_date' => $purchaseDate,
                'coverage_start' => $coverageStart,
                'duration' => $duration,
                'expires_on' => $expiresOn,
                'receipt' => $receipt,
                'token_hash' => $tokenHash,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            if ($stockStatus === 'in_stock') {
                // Registering the warranty records that the unit left the store.
                changeInventoryStatus($this->pdo, $itemId, 'in_stock', 'sold', 'warranty_registered', null, (int) $actor['id'], ['warrantyId' => $id]);
            }
            writeAudit($this->pdo, (int) $actor['id'], 'warranty.registered', 'warranty', $id);
            notifyWarrantyRegistered($this->pdo, $id, (int) $actor['id']);
            return $id;
        });

        sendSuccess(201, [
            'id' => $id,
            'status' => warrantyStatus($expiresOn, null),
            'coverageStart' => $coverageStart,
            'expiresOn' => $expiresOn,
            // The raw token is returned only here; the database keeps its SHA-256 hash.
            'qr' => qrPayload($qrToken),
        ]);
    }

    public function index(): never
    {
        $user = authenticatedUser();
        $pagination = paginationParams();
        $filters = [];
        $params = [];
        $keys = ['customerId', 'productId', 'imei', 'serialNumber', 'customer', 'product'];
        $selected = array_values(array_filter($keys, static fn (string $key): bool => isset($_GET[$key]) && $_GET[$key] !== ''));
        if (count($selected) > 1) {
            validateFields([['field' => 'query', 'code' => 'AMBIGUOUS_SEARCH', 'message' => 'Use one warranty search criterion at a time.']]);
        }
        if ($selected !== []) {
            $key = $selected[0];
            switch ($key) {
                case 'customerId':
                    $filters[] = 'w.customer_id = :customer_id';
                    $params['customer_id'] = positiveInt($_GET[$key], $key);
                    break;
                case 'productId':
                    $filters[] = 'p.id = :product_id';
                    $params['product_id'] = positiveInt($_GET[$key], $key);
                    break;
                case 'imei':
                    if (preg_match('/^[0-9]{15}$/D', (string) $_GET[$key]) !== 1) {
                        validateFields([['field' => 'imei', 'code' => 'INVALID_FORMAT', 'message' => 'IMEI must contain exactly 15 digits.']]);
                    }
                    $filters[] = 'pi.imei = :imei';
                    $params['imei'] = (string) $_GET[$key];
                    break;
                case 'serialNumber':
                    $filters[] = 'pi.serial_number = :serial';
                    $params['serial'] = requireIdentifier((string) $_GET[$key], 'serialNumber', 100);
                    break;
                case 'customer':
                    $filters[] = '(c.full_name LIKE :customer_name OR c.email LIKE :customer_email OR c.phone LIKE :customer_phone)';
                    $search = likePattern(trim((string) $_GET[$key]));
                    $params['customer_name'] = $search;
                    $params['customer_email'] = $search;
                    $params['customer_phone'] = $search;
                    break;
                case 'product':
                    $filters[] = '(p.sku LIKE :product_sku OR p.brand LIKE :product_brand OR p.model LIKE :product_model)';
                    $search = likePattern(trim((string) $_GET[$key]));
                    $params['product_sku'] = $search;
                    $params['product_brand'] = $search;
                    $params['product_model'] = $search;
                    break;
            }
        }
        if (($user['role'] ?? null) === 'customer') {
            $customerId = customerProfileId($this->pdo, (int) $user['id']);
            if ($customerId === null) {
                sendSuccess(200, [], paginationMeta($pagination, 0));
            }
            $filters[] = 'w.customer_id = :own_customer_id';
            $params['own_customer_id'] = $customerId;
        } elseif (!in_array($user['role'], ['staff', 'manager', 'administrator'], true)) {
            apiError(403, 'FORBIDDEN', 'You are not authorized to search warranties.');
        }
        $statusFilter = warrantyStatusFilter('w');
        if ($statusFilter !== null) {
            $filters[] = '(' . $statusFilter . ')';
        }
        $where = $filters === [] ? '' : ' WHERE ' . implode(' AND ', $filters);
        $joins = ' FROM warranties w
                   JOIN customers c ON c.id = w.customer_id
                   JOIN product_items pi ON pi.id = w.product_item_id
                   JOIN products p ON p.id = pi.product_id';
        $count = $this->pdo->prepare('SELECT COUNT(DISTINCT w.id)' . $joins . $where);
        $this->bindParams($count, $params);
        $count->execute();
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT w.id, w.customer_id AS customerId, w.product_item_id AS productItemId,
                    c.full_name AS customerName, p.id AS productId, p.sku, p.brand, p.model, p.category,
                    pi.serial_number AS serialNumber, pi.imei, w.purchase_date AS purchaseDate,
                    w.coverage_start AS coverageStart, w.coverage_duration_days AS coverageDurationDays,
                    w.expires_on AS expiresOn, w.receipt_reference AS receiptReference,
                    w.revoked_at AS revokedAt, ' . $this->transferColumns() . $joins . $where .
            ' ORDER BY w.id DESC LIMIT :limit OFFSET :offset'
        );
        $this->bindParams($statement, $params);
        $statement->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();
        $rows = withProductImages($this->pdo, array_map([$this, 'publicWarranty'], $statement->fetchAll()));
        sendSuccess(200, $rows, paginationMeta($pagination, $total));
    }

    public function show(int $warrantyId): never
    {
        requireWarrantyAccess($this->pdo, $warrantyId);
        $statement = $this->pdo->prepare(
            'SELECT w.id, w.customer_id AS customerId, w.product_item_id AS productItemId,
                    c.full_name AS customerName, c.phone AS customerPhone, c.email AS customerEmail,
                    p.id AS productId, p.sku, p.brand, p.model, p.category, pi.serial_number AS serialNumber, pi.imei,
                    w.purchase_date AS purchaseDate, w.coverage_start AS coverageStart,
                    w.coverage_duration_days AS coverageDurationDays, w.expires_on AS expiresOn,
                    w.receipt_reference AS receiptReference, w.revoked_at AS revokedAt, ' . $this->transferColumns() . '
             FROM warranties w
             JOIN customers c ON c.id = w.customer_id
             JOIN product_items pi ON pi.id = w.product_item_id
             JOIN products p ON p.id = pi.product_id
             WHERE w.id = :id'
        );
        $statement->execute(['id' => $warrantyId]);
        $row = $statement->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'The requested warranty was not found.');
        }
        sendSuccess(200, withProductImages($this->pdo, [$this->publicWarranty($row)])[0]);
    }

    /**
     * Public QR check. Returns only whether the code is recognised, the coverage
     * status and the expiry date: no customer or product details. Failed lookups
     * are audited without the token and limited per network address.
     */
    public function verifyQr(): never
    {
        $ip = clientIp();
        $window = LOGIN_THROTTLE_WINDOW_MINUTES;
        if ($ip !== null && countRecentAudit($this->pdo, 'qr.verification_failed', ['ip_address' => $ip], $window) >= QR_VERIFY_MAX_IP_FAILURES) {
            throttleError('RATE_LIMITED', 'Too many unrecognised codes from this network. Try again later.', $window);
        }
        $input = readJsonBody();
        $token = is_string($input['opaqueToken'] ?? null) ? strtolower(trim($input['opaqueToken'])) : '';
        $warranty = false;
        if (preg_match('/^[a-f0-9]{64}$/D', $token) === 1 && array_diff(array_keys($input), ['opaqueToken']) === []) {
            $statement = $this->pdo->prepare(
                'SELECT expires_on, revoked_at, ' . warrantyTransferredAtSql('w') . ' AS transferred_at
                 FROM warranties w WHERE w.qr_token_hash = :hash LIMIT 1'
            );
            $statement->execute(['hash' => hash('sha256', $token)]);
            $warranty = $statement->fetch();
        }
        if (!$warranty || $warranty['revoked_at'] !== null) {
            writeAudit($this->pdo, null, 'qr.verification_failed', 'warranty', null);
            apiError(404, 'QR_NOT_FOUND', 'The QR code is invalid or unavailable.');
        }
        $status = warrantyStatus($warranty['expires_on'], $warranty['revoked_at'], $warranty['transferred_at']);
        sendSuccess(200, [
            'codeRecognized' => true,
            'warrantyStatus' => $status,
            // A transferred warranty's coverage continues on the replacement unit.
            'expiresOn' => $status === 'transferred' ? null : $warranty['expires_on'],
        ]);
    }

    /**
     * POST /warranties/{id}/qr-token: issues a new verification code and
     * invalidates the previous one. Staff, managers and the owning customer.
     */
    public function reissueQr(int $warrantyId): never
    {
        $actor = requireRole('customer', 'staff', 'manager');
        requireWarrantyAccess($this->pdo, $warrantyId);
        $input = readJsonBody();
        if ($input !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'QR reissue accepts an empty JSON object.']]);
        }
        $actorId = (int) $actor['id'];
        if (countRecentAudit($this->pdo, 'warranty.qr_reissued', ['actor_user_id' => $actorId], 60) >= QR_REISSUE_MAX_PER_ACTOR_HOUR) {
            throttleError('RATE_LIMITED', 'Too many verification codes issued. Try again later.', 60);
        }
        if (countRecentAudit($this->pdo, 'warranty.qr_reissued', ['entity_type' => 'warranty', 'entity_id' => $warrantyId], 1440) >= QR_REISSUE_MAX_PER_WARRANTY_DAY) {
            throttleError('RATE_LIMITED', 'This warranty has reached its daily limit of new verification codes.', 1440);
        }
        [$token, $hash] = newQrToken();
        runTransaction($this->pdo, function () use ($warrantyId, $hash, $actorId): void {
            $find = $this->pdo->prepare(
                'SELECT revoked_at, ' . warrantyTransferredAtSql('w') . ' AS transferred_at FROM warranties w WHERE w.id = :id FOR UPDATE'
            );
            $find->execute(['id' => $warrantyId]);
            $warranty = $find->fetch();
            if (!$warranty) {
                apiError(404, 'NOT_FOUND', 'The requested warranty was not found.');
            }
            if ($warranty['revoked_at'] !== null) {
                apiError(409, 'WARRANTY_NOT_ACTIVE', 'A revoked warranty cannot receive a new verification code.');
            }
            if ($warranty['transferred_at'] !== null) {
                apiError(409, 'WARRANTY_TRANSFERRED', 'This warranty was transferred; use the replacement warranty\'s code.');
            }
            // Replacing the stored hash invalidates the previous token immediately.
            $update = $this->pdo->prepare('UPDATE warranties SET qr_token_hash = :hash WHERE id = :id');
            $update->execute(['hash' => $hash, 'id' => $warrantyId]);
            writeAudit($this->pdo, $actorId, 'warranty.qr_reissued', 'warranty', $warrantyId);
        });
        sendSuccess(201, [
            'warrantyId' => $warrantyId,
            'qr' => qrPayload($token),
            'previousCodeInvalidated' => true,
            'reissuedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    public function revoke(int $warrantyId): never
    {
        $actor = requireRole('manager', 'administrator');
        $input = readJsonBody();
        if ($input !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Warranty revocation accepts an empty JSON object.']]);
        }
        runTransaction($this->pdo, function () use ($warrantyId, $actor): void {
            $find = $this->pdo->prepare(
                'SELECT revoked_at, ' . warrantyTransferredAtSql('w') . ' AS transferred_at FROM warranties w WHERE w.id = :id FOR UPDATE'
            );
            $find->execute(['id' => $warrantyId]);
            $warranty = $find->fetch();
            if (!$warranty) {
                apiError(404, 'NOT_FOUND', 'The requested warranty was not found.');
            }
            if ($warranty['revoked_at'] !== null) {
                apiError(409, 'ALREADY_REVOKED', 'The warranty has already been revoked.');
            }
            if ($warranty['transferred_at'] !== null) {
                apiError(409, 'WARRANTY_TRANSFERRED', 'This warranty was transferred to a replacement item; revoke the replacement warranty instead.');
            }
            $update = $this->pdo->prepare('UPDATE warranties SET revoked_at = UTC_TIMESTAMP() WHERE id = :id');
            $update->execute(['id' => $warrantyId]);
            writeAudit($this->pdo, (int) $actor['id'], 'warranty.revoked', 'warranty', $warrantyId);
            notifyWarrantyRevoked($this->pdo, $warrantyId, (int) $actor['id']);
        });
        sendSuccess(200, ['id' => $warrantyId, 'status' => 'revoked']);
    }

    private function transferColumns(): string
    {
        if (!warrantyTransferEnabled($this->pdo)) {
            return 'NULL AS transferredAt, NULL AS transferredFromWarrantyId, NULL AS transferredToWarrantyId';
        }
        return 'w.transferred_at AS transferredAt, w.transferred_from_warranty_id AS transferredFromWarrantyId,
                (SELECT successor.id FROM warranties successor WHERE successor.transferred_from_warranty_id = w.id) AS transferredToWarrantyId';
    }

    private function publicWarranty(array $row): array
    {
        $row['status'] = warrantyStatus($row['expiresOn'], $row['revokedAt'], $row['transferredAt'] ?? null);
        foreach (['transferredFromWarrantyId', 'transferredToWarrantyId'] as $key) {
            $row[$key] = isset($row[$key]) ? (int) $row[$key] : null;
        }
        unset($row['revokedAt']);
        if (isset($row['productId'])) {
            $row['productId'] = (int) $row['productId'];
        }
        return $row;
    }

    private function bindParams(PDOStatement $statement, array $params): void
    {
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}
