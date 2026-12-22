<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/roles.php';

final class WarrantyController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(): never
    {
        $actor = requireRole('staff', 'manager', 'administrator');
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
        $item = $this->pdo->prepare('SELECT id FROM product_items WHERE id = :id');
        $item->execute(['id' => $itemId]);
        if (!$item->fetchColumn()) {
            apiError(404, 'NOT_FOUND', 'The requested product item was not found.');
        }

        $start = new DateTimeImmutable($coverageStart);
        $daysToAdd = $duration - (WARRANTY_DATE_BOUNDARY === 'inclusive' ? 1 : 0);
        $expiresOn = $start->modify('+' . $daysToAdd . ' days')->format('Y-m-d');
        $qrToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $qrToken);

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
            writeAudit($this->pdo, (int) $actor['id'], 'warranty.registered', 'warranty', $id);
            return $id;
        });

        sendSuccess(201, [
            'id' => $id,
            'status' => warrantyStatus($expiresOn, null),
            'coverageStart' => $coverageStart,
            'expiresOn' => $expiresOn,
            'qr' => ['opaqueToken' => $qrToken],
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
                    $search = '%' . trim((string) $_GET[$key]) . '%';
                    $params['customer_name'] = $search;
                    $params['customer_email'] = $search;
                    $params['customer_phone'] = $search;
                    break;
                case 'product':
                    $filters[] = '(p.sku LIKE :product_sku OR p.brand LIKE :product_brand OR p.model LIKE :product_model)';
                    $search = '%' . trim((string) $_GET[$key]) . '%';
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
                    c.full_name AS customerName, p.sku, p.brand, p.model,
                    pi.serial_number AS serialNumber, pi.imei, w.purchase_date AS purchaseDate,
                    w.coverage_start AS coverageStart, w.coverage_duration_days AS coverageDurationDays,
                    w.expires_on AS expiresOn, w.receipt_reference AS receiptReference,
                    w.revoked_at AS revokedAt' . $joins . $where .
            ' ORDER BY w.id DESC LIMIT :limit OFFSET :offset'
        );
        $this->bindParams($statement, $params);
        $statement->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();
        $rows = array_map([$this, 'publicWarranty'], $statement->fetchAll());
        sendSuccess(200, $rows, paginationMeta($pagination, $total));
    }

    public function show(int $warrantyId): never
    {
        requireWarrantyAccess($this->pdo, $warrantyId);
        $statement = $this->pdo->prepare(
            'SELECT w.id, w.customer_id AS customerId, w.product_item_id AS productItemId,
                    c.full_name AS customerName, c.phone AS customerPhone, c.email AS customerEmail,
                    p.sku, p.brand, p.model, pi.serial_number AS serialNumber, pi.imei,
                    w.purchase_date AS purchaseDate, w.coverage_start AS coverageStart,
                    w.coverage_duration_days AS coverageDurationDays, w.expires_on AS expiresOn,
                    w.receipt_reference AS receiptReference, w.revoked_at AS revokedAt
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
        sendSuccess(200, $this->publicWarranty($row));
    }

    public function verifyQr(): never
    {
        $input = readJsonBody();
        $token = requiredString($input, 'opaqueToken', 128, 'opaqueToken');
        if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1 ||
            array_diff(array_keys($input), ['opaqueToken']) !== []) {
            apiError(404, 'QR_NOT_FOUND', 'The QR code is invalid or unavailable.');
        }
        $statement = $this->pdo->prepare(
            'SELECT expires_on, revoked_at FROM warranties WHERE qr_token_hash = :hash LIMIT 1'
        );
        $statement->execute(['hash' => hash('sha256', $token)]);
        $warranty = $statement->fetch();
        if (!$warranty || $warranty['revoked_at'] !== null) {
            apiError(404, 'QR_NOT_FOUND', 'The QR code is invalid or unavailable.');
        }
        sendSuccess(200, [
            'codeRecognized' => true,
            'warrantyStatus' => warrantyStatus($warranty['expires_on'], $warranty['revoked_at']),
            'expiresOn' => $warranty['expires_on'],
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
            $find = $this->pdo->prepare('SELECT revoked_at FROM warranties WHERE id = :id FOR UPDATE');
            $find->execute(['id' => $warrantyId]);
            $warranty = $find->fetch();
            if (!$warranty) {
                apiError(404, 'NOT_FOUND', 'The requested warranty was not found.');
            }
            if ($warranty['revoked_at'] !== null) {
                apiError(409, 'ALREADY_REVOKED', 'The warranty has already been revoked.');
            }
            $update = $this->pdo->prepare('UPDATE warranties SET revoked_at = UTC_TIMESTAMP() WHERE id = :id');
            $update->execute(['id' => $warrantyId]);
            writeAudit($this->pdo, (int) $actor['id'], 'warranty.revoked', 'warranty', $warrantyId);
        });
        sendSuccess(200, ['id' => $warrantyId, 'status' => 'revoked']);
    }

    private function publicWarranty(array $row): array
    {
        $row['status'] = warrantyStatus($row['expiresOn'], $row['revokedAt']);
        unset($row['revokedAt']);
        return $row;
    }

    private function bindParams(PDOStatement $statement, array $params): void
    {
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}