<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/business_rules.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/../helpers/workflow_notifications.php';

final class ClaimController
{
    /** Customer and product details shown with each claim (added in Lab 06 Phase 3; additive). */
    private const DISPLAY_COLUMNS = 'w.customer_id AS customerId, c.full_name AS customerName,
                    p.id AS productId, p.sku, p.brand, p.model, p.category,
                    pi.serial_number AS serialNumber, pi.imei';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $warrantyId): never
    {
        $actor = authenticatedUser();
        if (!in_array($actor['role'] ?? null, ['customer', 'staff'], true)) {
            apiError(403, 'FORBIDDEN', 'You are not authorized to submit a claim.');
        }
        requireWarrantyAccess($this->pdo, $warrantyId);
        $input = readJsonBody();
        $description = requiredString($input, 'description', 10000, 'description');
        if (array_diff(array_keys($input), ['description']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported claim field.']]);
        }

        $id = runTransaction($this->pdo, function () use ($warrantyId, $actor, $description): int {
            // The warranty row lock serializes concurrent submissions for it.
            lockClaimableWarranty($this->pdo, $warrantyId);
            assertNoOpenClaim($this->pdo, $warrantyId);
            $statement = $this->pdo->prepare(
                'INSERT INTO claims (warranty_id, submitted_by, description, status)
                 VALUES (:warranty_id, :submitted_by, :description, :status)'
            );
            $statement->execute([
                'warranty_id' => $warrantyId,
                'submitted_by' => (int) $actor['id'],
                'description' => $description,
                'status' => 'submitted',
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $history = $this->pdo->prepare(
                'INSERT INTO claim_status_history (claim_id, changed_by, previous_status, new_status, reason)
                 VALUES (:claim_id, :changed_by, NULL, :new_status, :reason)'
            );
            $history->execute([
                'claim_id' => $id,
                'changed_by' => (int) $actor['id'],
                'new_status' => 'submitted',
                'reason' => 'Claim submitted.',
            ]);
            writeAudit($this->pdo, (int) $actor['id'], 'claim.submitted', 'claim', $id);
            notifyClaimSubmitted($this->pdo, $id, (int) $actor['id'], (string) $actor['role']);
            return $id;
        });
        $this->show($id, 201);
    }

    public function index(): never
    {
        $user = authenticatedUser();
        $pagination = paginationParams();
        $filters = [];
        $params = [];
        if (($user['role'] ?? null) === 'customer') {
            $customerId = customerProfileId($this->pdo, (int) $user['id']);
            if ($customerId === null) {
                sendSuccess(200, [], paginationMeta($pagination, 0));
            }
            $filters[] = 'w.customer_id = :customer_id';
            $params['customer_id'] = $customerId;
        } elseif (!in_array($user['role'], ['staff', 'manager', 'administrator'], true)) {
            apiError(403, 'FORBIDDEN', 'You are not authorized to list claims.');
        }
        if (isset($_GET['status'])) {
            $status = (string) $_GET['status'];
            $allowed = ['submitted', 'approved', 'rejected', 'in_repair', 'resolved', 'closed'];
            if (!in_array($status, $allowed, true)) {
                validateFields([['field' => 'status', 'code' => 'INVALID_VALUE', 'message' => 'Unsupported claim status.']]);
            }
            $filters[] = 'cl.status = :status';
            $params['status'] = $status;
        }
        if (isset($_GET['warrantyId']) && $_GET['warrantyId'] !== '') {
            $filters[] = 'cl.warranty_id = :warranty_id';
            $params['warranty_id'] = positiveInt($_GET['warrantyId'], 'warrantyId');
        }
        // Optional customer filter (Phase 3) for a customer record's claim history.
        // Customers are already limited to their own record above.
        if (isset($_GET['customerId']) && $_GET['customerId'] !== '') {
            $filters[] = 'w.customer_id = :filter_customer_id';
            $params['filter_customer_id'] = positiveInt($_GET['customerId'], 'customerId');
        }
        // Optional free-text search (Phase 3): customer name, serial number, IMEI, SKU, brand or model.
        if (isset($_GET['q']) && trim((string) $_GET['q']) !== '') {
            $search = likePattern(trim((string) $_GET['q']));
            $filters[] = '(c.full_name LIKE :q_customer OR pi.serial_number LIKE :q_serial OR pi.imei LIKE :q_imei
                           OR p.sku LIKE :q_sku OR p.brand LIKE :q_brand OR p.model LIKE :q_model)';
            foreach (['q_customer', 'q_serial', 'q_imei', 'q_sku', 'q_brand', 'q_model'] as $key) {
                $params[$key] = $search;
            }
        }
        $where = $filters === [] ? '' : ' WHERE ' . implode(' AND ', $filters);
        $joins = ' FROM claims cl JOIN warranties w ON w.id = cl.warranty_id
                   JOIN customers c ON c.id = w.customer_id
                   JOIN product_items pi ON pi.id = w.product_item_id
                   JOIN products p ON p.id = pi.product_id';
        $count = $this->pdo->prepare('SELECT COUNT(*)' . $joins . $where);
        $this->bindParams($count, $params);
        $count->execute();
        $total = (int) $count->fetchColumn();
        $statement = $this->pdo->prepare(
            'SELECT cl.id, cl.warranty_id AS warrantyId, cl.submitted_by AS submittedBy,
                    cl.description, cl.status, cl.created_at AS createdAt, cl.updated_at AS updatedAt,
                    ' . self::DISPLAY_COLUMNS . '
             ' . $joins . $where . ' ORDER BY cl.id DESC LIMIT :limit OFFSET :offset'
        );
        $this->bindParams($statement, $params);
        $statement->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();
        sendSuccess(200, withProductImages($this->pdo, $statement->fetchAll()), paginationMeta($pagination, $total));
    }

    public function show(int $claimId, int $status = 200): never
    {
        $user = authenticatedUser();
        $statement = $this->pdo->prepare(
            'SELECT cl.id, cl.warranty_id AS warrantyId, cl.submitted_by AS submittedBy,
                    cl.description, cl.status, cl.created_at AS createdAt, cl.updated_at AS updatedAt,
                    ' . self::DISPLAY_COLUMNS . '
             FROM claims cl JOIN warranties w ON w.id = cl.warranty_id
             JOIN customers c ON c.id = w.customer_id
             JOIN product_items pi ON pi.id = w.product_item_id
             JOIN products p ON p.id = pi.product_id
             WHERE cl.id = :id'
        );
        $statement->execute(['id' => $claimId]);
        $claim = $statement->fetch();
        if (!$claim) {
            apiError(404, 'NOT_FOUND', 'The requested claim was not found.');
        }
        if (($user['role'] ?? null) === 'customer') {
            requireCustomerOwns($this->pdo, (int) $claim['customerId']);
        } else {
            requireRole('staff', 'manager', 'administrator');
        }

        $history = $this->pdo->prepare(
            'SELECT id, previous_status AS previousStatus, new_status AS newStatus,
                    reason, changed_at AS changedAt
             FROM claim_status_history WHERE claim_id = :claim_id ORDER BY changed_at, id'
        );
        $history->execute(['claim_id' => $claimId]);
        $claim['customerId'] = (int) $claim['customerId'];
        $claim['history'] = $history->fetchAll();
        $claim['repairs'] = $this->repairSummaries($claimId);
        $claim['replacements'] = $this->replacementSummaries($claimId);
        $claim['allowedTransitions'] = array_values(array_filter(
            ['resolved', 'closed'],
            static fn (string $to): bool => claimTransitionAllowed((string) $claim['status'], $to)
        ));
        if (isCustomer()) {
            unset($claim['submittedBy']);
        }
        sendSuccess($status, withProductImages($this->pdo, [$claim])[0]);
    }

    public function decide(int $claimId): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        $decision = $input['decision'] ?? null;
        $reason = optionalString($input, 'reason', 5000, 'reason');
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            validateFields([['field' => 'decision', 'code' => 'INVALID_VALUE', 'message' => 'Decision must be approved or rejected.']]);
        }
        if ($decision === 'rejected' && ($reason === null || trim($reason) === '')) {
            validateFields([['field' => 'reason', 'code' => 'REQUIRED', 'message' => 'A rejection reason is required.']]);
        }
        if (array_diff(array_keys($input), ['decision', 'reason']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported decision field.']]);
        }

        runTransaction($this->pdo, function () use ($claimId, $decision, $reason, $actor): void {
            $find = $this->pdo->prepare('SELECT status FROM claims WHERE id = :id FOR UPDATE');
            $find->execute(['id' => $claimId]);
            $claim = $find->fetch();
            if (!$claim) {
                apiError(404, 'NOT_FOUND', 'The requested claim was not found.');
            }
            if ($claim['status'] !== 'submitted') {
                apiError(409, 'INVALID_STATE', 'Only submitted claims can receive a decision.');
            }
            $update = $this->pdo->prepare('UPDATE claims SET status = :status WHERE id = :id');
            $update->execute(['status' => $decision, 'id' => $claimId]);
            $history = $this->pdo->prepare(
                'INSERT INTO claim_status_history
                 (claim_id, changed_by, previous_status, new_status, reason)
                 VALUES (:claim_id, :changed_by, :previous, :next, :reason)'
            );
            $history->execute([
                'claim_id' => $claimId,
                'changed_by' => (int) $actor['id'],
                'previous' => $claim['status'],
                'next' => $decision,
                'reason' => $reason,
            ]);
            $historyId = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $actor['id'], 'claim.' . $decision, 'claim', $claimId);
            notifyClaimStatusChanged($this->pdo, $claimId, $historyId, 'submitted', (string) $decision, $reason, (int) $actor['id']);
        });
        $this->show($claimId);
    }

    /**
     * POST /claims/{id}/status {status: resolved|closed, reason}
     * Allowed transitions: approved|in_repair -> resolved, rejected|resolved -> closed.
     * in_repair is entered automatically when a repair is opened; approved and
     * rejected come from the decision endpoint.
     */
    public function transition(int $claimId): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['status', 'reason']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Use status and reason.']]);
        }
        $next = $input['status'] ?? null;
        if (!in_array($next, ['resolved', 'closed'], true)) {
            validateFields([['field' => 'status', 'code' => 'INVALID_VALUE', 'message' => 'Status must be resolved or closed. Use the decision endpoint to approve or reject.']]);
        }
        $reason = optionalString($input, 'reason', 5000, 'reason');

        runTransaction($this->pdo, function () use ($claimId, $next, $reason, $actor): void {
            $find = $this->pdo->prepare('SELECT status FROM claims WHERE id = :id FOR UPDATE');
            $find->execute(['id' => $claimId]);
            $current = $find->fetchColumn();
            if ($current === false) {
                apiError(404, 'NOT_FOUND', 'The requested claim was not found.');
            }
            if (!claimTransitionAllowed((string) $current, (string) $next)) {
                apiError(409, 'INVALID_STATE', sprintf('A %s claim cannot move to %s.', $current, $next), [
                    ['field' => 'status', 'code' => 'TRANSITION_NOT_ALLOWED', 'message' => 'Current status: ' . $current . '.'],
                ]);
            }
            if ($next === 'resolved') {
                // Open repairs or undecided/unfinished replacements must be completed first.
                assertClaimHasNoOpenWork($this->pdo, $claimId);
            }
            changeClaimStatus($this->pdo, $claimId, (string) $current, (string) $next, (int) $actor['id'], $reason);
            writeAudit($this->pdo, (int) $actor['id'], 'claim.' . $next, 'claim', $claimId);
        });
        $this->show($claimId);
    }

    private function repairSummaries(int $claimId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, status, opened_at, completed_at, notes FROM repairs WHERE claim_id = :id ORDER BY id'
        );
        $statement->execute(['id' => $claimId]);
        $customer = isCustomer();
        return array_map(static function (array $row) use ($customer): array {
            $repair = [
                'id' => (int) $row['id'],
                'status' => $row['status'],
                'openedAt' => $row['opened_at'],
                'completedAt' => $row['completed_at'],
            ];
            if (!$customer) {
                $repair['notes'] = $row['notes'];
            }
            return $repair;
        }, $statement->fetchAll());
    }

    private function replacementSummaries(int $claimId): array
    {
        $warrantyColumn = warrantyTransferEnabled($this->pdo) ? 'r.replacement_warranty_id' : 'NULL';
        $statement = $this->pdo->prepare(
            'SELECT r.id, r.status, r.decision_at, r.decision_reason, r.replacement_product_item_id,
                    pi.serial_number, pi.imei, ' . $warrantyColumn . ' AS replacement_warranty_id, r.finalized_at, r.created_at
             FROM replacements r LEFT JOIN product_items pi ON pi.id = r.replacement_product_item_id
             WHERE r.claim_id = :id ORDER BY r.id'
        );
        $statement->execute(['id' => $claimId]);
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'status' => $row['status'],
            'requestedAt' => $row['created_at'],
            'decisionAt' => $row['decision_at'],
            'decisionReason' => $row['decision_reason'],
            'replacementProductItemId' => $row['replacement_product_item_id'] === null ? null : (int) $row['replacement_product_item_id'],
            'replacementSerialNumber' => $row['serial_number'],
            'replacementImei' => $row['imei'],
            'replacementWarrantyId' => $row['replacement_warranty_id'] === null ? null : (int) $row['replacement_warranty_id'],
            'finalizedAt' => $row['finalized_at'],
        ], $statement->fetchAll());
    }

    private function bindParams(PDOStatement $statement, array $params): void
    {
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}