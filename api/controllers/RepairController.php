<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/business_rules.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/../helpers/workflow_notifications.php';

final class RepairController
{
    private const STATUSES = ['requested', 'in_progress', 'completed', 'cancelled'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $claimId): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        $status = $input['status'] ?? 'requested';
        if (!in_array($status, self::STATUSES, true) ||
            array_diff(array_keys($input), ['status', 'notes']) !== []) {
            validateFields([['field' => 'status', 'code' => 'INVALID_VALUE', 'message' => 'Use a supported repair status and fields.']]);
        }
        $notes = optionalString($input, 'notes', 10000, 'notes');

        $id = runTransaction($this->pdo, function () use ($claimId, $actor, $status, $notes): int {
            $claim = lockServiceableClaim($this->pdo, $claimId);
            assertNoOpenRepair($this->pdo, $claimId);
            $completedAt = $status === 'completed' ? gmdate('Y-m-d H:i:s') : null;
            $statement = $this->pdo->prepare(
                'INSERT INTO repairs (claim_id, created_by, status, opened_at, completed_at, notes)
                 VALUES (:claim_id, :created_by, :status, UTC_TIMESTAMP(), :completed_at, :notes)'
            );
            $statement->execute([
                'claim_id' => $claimId,
                'created_by' => (int) $actor['id'],
                'status' => $status,
                'completed_at' => $completedAt,
                'notes' => $notes,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            if ($claim['status'] === 'approved') {
                changeClaimStatus($this->pdo, $claimId, 'approved', 'in_repair', (int) $actor['id'], 'Repair opened.');
            }
            writeAudit($this->pdo, (int) $actor['id'], 'repair.created', 'repair', $id);
            if ($status === 'completed' || $status === 'cancelled') {
                notifyRepairChanged($this->pdo, $id, 'requested', (string) $status, (int) $actor['id']);
            }
            return $id;
        });
        $this->respondWithRecord($id, 201);
    }

    public function update(int $repairId): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        $allowedFields = ['status', 'completedAt', 'notes'];
        if ($input === [] || array_diff(array_keys($input), $allowedFields) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide supported repair fields.']]);
        }
        $status = $input['status'] ?? null;
        if ($status !== null && !in_array($status, self::STATUSES, true)) {
            validateFields([['field' => 'status', 'code' => 'INVALID_VALUE', 'message' => 'Unsupported repair status.']]);
        }
        $notes = array_key_exists('notes', $input) ? optionalString($input, 'notes', 10000, 'notes') : null;
        $completedAt = null;
        if (array_key_exists('completedAt', $input) && $input['completedAt'] !== null) {
            if (!is_string($input['completedAt'])) {
                validateFields([['field' => 'completedAt', 'code' => 'INVALID_DATE', 'message' => 'Use an RFC 3339 date-time.']]);
            }
            try {
                $completedAt = (new DateTimeImmutable($input['completedAt']))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            } catch (Throwable) {
                validateFields([['field' => 'completedAt', 'code' => 'INVALID_DATE', 'message' => 'Use an RFC 3339 date-time.']]);
            }
        }

        runTransaction($this->pdo, function () use ($repairId, $status, $completedAt, $input, $notes, $actor): void {
            $find = $this->pdo->prepare('SELECT status, opened_at, completed_at, notes FROM repairs WHERE id = :id FOR UPDATE');
            $find->execute(['id' => $repairId]);
            $repair = $find->fetch();
            if (!$repair) {
                apiError(404, 'NOT_FOUND', 'The requested repair was not found.');
            }
            $nextStatus = $status ?? $repair['status'];
            if (!repairTransitionAllowed((string) $repair['status'], (string) $nextStatus)) {
                apiError(409, 'INVALID_STATE', 'The repair status transition is not allowed.');
            }
            $nextCompleted = array_key_exists('completedAt', $input)
                ? $completedAt
                : ($nextStatus === 'completed' ? ($repair['completed_at'] ?? gmdate('Y-m-d H:i:s')) : null);
            if ($nextCompleted !== null && $nextCompleted < $repair['opened_at']) {
                validateFields([['field' => 'completedAt', 'code' => 'INVALID_DATE', 'message' => 'Completion cannot precede repair opening.']]);
            }
            $statement = $this->pdo->prepare(
                'UPDATE repairs SET status = :status, completed_at = :completed_at, notes = :notes WHERE id = :id'
            );
            $statement->execute([
                'status' => $nextStatus,
                'completed_at' => $nextCompleted,
                'notes' => array_key_exists('notes', $input) ? $notes : $repair['notes'],
                'id' => $repairId,
            ]);
            writeAudit($this->pdo, (int) $actor['id'], 'repair.updated', 'repair', $repairId);
            notifyRepairChanged($this->pdo, $repairId, (string) $repair['status'], (string) $nextStatus, (int) $actor['id']);
        });
        $this->respondWithRecord($repairId);
    }

    /** GET /repairs */
    public function index(): never
    {
        requireRole('customer', 'staff', 'manager', 'administrator');
        $pagination = paginationParams();
        $filters = [];
        $params = [];
        if (!applyCustomerScope($this->pdo, 'w', $filters, $params)) {
            sendSuccess(200, [], paginationMeta($pagination, 0));
        }
        $status = enumFilter('status', self::STATUSES);
        if ($status !== null) {
            $filters[] = 'rp.status = :status';
            $params['status'] = $status;
        }
        foreach (['claimId' => 'rp.claim_id', 'warrantyId' => 'cl.warranty_id'] as $param => $column) {
            if (isset($_GET[$param]) && $_GET[$param] !== '') {
                $filters[] = $column . ' = :' . $param;
                $params[$param] = positiveInt($_GET[$param], $param);
            }
        }
        serviceSearchFilter($filters, $params);
        $where = $filters === [] ? '' : ' WHERE ' . implode(' AND ', $filters);
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*)' . self::FROM . $where,
            'SELECT ' . self::COLUMNS . self::FROM . $where . ' ORDER BY rp.id DESC',
            $params,
            $pagination
        );
        sendSuccess(200, withProductImages($this->pdo, array_map([$this, 'present'], $rows), 'product.id'), paginationMeta($pagination, $total));
    }

    /** GET /repairs/{id} */
    public function show(int $repairId): never
    {
        requireRole('customer', 'staff', 'manager', 'administrator');
        $repair = withProductImages($this->pdo, [$this->findScoped($repairId)], 'product.id')[0];
        $history = $this->pdo->prepare(
            "SELECT action, occurred_at FROM audit_logs
             WHERE entity_type = 'repair' AND entity_id = :id ORDER BY occurred_at, id"
        );
        $history->execute(['id' => $repairId]);
        $repair['history'] = array_map(static fn (array $row): array => [
            'event' => $row['action'] === 'repair.created' ? 'opened' : 'updated',
            'occurredAt' => $row['occurred_at'],
        ], $history->fetchAll());
        sendSuccess(200, $repair);
    }

    private const COLUMNS = 'rp.id, rp.claim_id, cl.status AS claim_status, cl.warranty_id, w.customer_id,
        c.full_name AS customer_name, p.id AS product_id, p.sku, p.brand, p.model, p.category,
        pi.serial_number, pi.imei, rp.status, rp.opened_at, rp.completed_at, rp.notes, rp.created_by,
        rp.created_at, rp.updated_at';

    private const FROM = ' FROM repairs rp
        JOIN claims cl ON cl.id = rp.claim_id
        JOIN warranties w ON w.id = cl.warranty_id
        JOIN customers c ON c.id = w.customer_id
        JOIN product_items pi ON pi.id = w.product_item_id
        JOIN products p ON p.id = pi.product_id';

    private function findScoped(int $repairId): array
    {
        $filters = ['rp.id = :id'];
        $params = ['id' => $repairId];
        $visible = applyCustomerScope($this->pdo, 'w', $filters, $params);
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . self::FROM . ' WHERE ' . implode(' AND ', $filters));
        bindAll($statement, $params);
        $statement->execute();
        $row = $statement->fetch();
        if (!$visible || !$row) {
            apiError(404, 'NOT_FOUND', 'The requested repair was not found.');
        }
        return $this->present($row);
    }

    private function present(array $row): array
    {
        $repair = [
            'id' => (int) $row['id'],
            'claimId' => (int) $row['claim_id'],
            'claimStatus' => $row['claim_status'],
            'warrantyId' => (int) $row['warranty_id'],
            'customerId' => (int) $row['customer_id'],
            'customerName' => $row['customer_name'],
            'product' => [
                'id' => (int) $row['product_id'],
                'sku' => $row['sku'],
                'brand' => $row['brand'],
                'model' => $row['model'],
                'category' => $row['category'],
            ],
            'serialNumber' => $row['serial_number'],
            'imei' => $row['imei'],
            'status' => $row['status'],
            'openedAt' => $row['opened_at'],
            'completedAt' => $row['completed_at'],
            'createdAt' => $row['created_at'],
            'updatedAt' => $row['updated_at'],
        ];
        if (!isCustomer()) {
            // Internal service notes and staff identities are not shown to customers.
            $repair['notes'] = $row['notes'];
            $repair['createdBy'] = (int) $row['created_by'];
        }
        return $repair;
    }

    /** Lab 05 response shape for create and update, kept for existing clients. */
    private function respondWithRecord(int $repairId, int $status = 200): never
    {
        $statement = $this->pdo->prepare(
            'SELECT id, claim_id AS claimId, created_by AS createdBy, status,
                    opened_at AS openedAt, completed_at AS completedAt, notes,
                    created_at AS createdAt, updated_at AS updatedAt
             FROM repairs WHERE id = :id'
        );
        $statement->execute(['id' => $repairId]);
        $repair = $statement->fetch();
        if (!$repair) {
            apiError(404, 'NOT_FOUND', 'The requested repair was not found.');
        }
        sendSuccess($status, $repair);
    }
}

/** Shared free-text search for repair and replacement lists. */
function serviceSearchFilter(array &$filters, array &$params): void
{
    $search = searchTerm();
    if ($search === null) {
        return;
    }
    $filters[] = '(c.full_name LIKE :q_customer OR pi.serial_number LIKE :q_serial OR pi.imei LIKE :q_imei
                   OR p.sku LIKE :q_sku OR p.brand LIKE :q_brand OR p.model LIKE :q_model)';
    foreach (['q_customer', 'q_serial', 'q_imei', 'q_sku', 'q_brand', 'q_model'] as $key) {
        $params[$key] = likePattern($search);
    }
}
