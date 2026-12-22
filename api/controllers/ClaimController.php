<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/roles.php';

final class ClaimController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $warrantyId): never
    {
        $actor = authenticatedUser();
        if (!in_array($actor['role'] ?? null, ['customer', 'staff', 'manager', 'administrator'], true)) {
            apiError(403, 'FORBIDDEN', 'You are not authorized to submit a claim.');
        }
        requireWarrantyAccess($this->pdo, $warrantyId);
        $input = readJsonBody();
        $description = requiredString($input, 'description', 10000, 'description');
        if (array_diff(array_keys($input), ['description']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported claim field.']]);
        }

        $id = runTransaction($this->pdo, function () use ($warrantyId, $actor, $description): int {
            $exists = $this->pdo->prepare('SELECT id FROM warranties WHERE id = :id FOR UPDATE');
            $exists->execute(['id' => $warrantyId]);
            if (!$exists->fetchColumn()) {
                apiError(404, 'NOT_FOUND', 'The requested warranty was not found.');
            }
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
        $where = $filters === [] ? '' : ' WHERE ' . implode(' AND ', $filters);
        $joins = ' FROM claims cl JOIN warranties w ON w.id = cl.warranty_id';
        $count = $this->pdo->prepare('SELECT COUNT(*)' . $joins . $where);
        $this->bindParams($count, $params);
        $count->execute();
        $total = (int) $count->fetchColumn();
        $statement = $this->pdo->prepare(
            'SELECT cl.id, cl.warranty_id AS warrantyId, cl.submitted_by AS submittedBy,
                    cl.description, cl.status, cl.created_at AS createdAt, cl.updated_at AS updatedAt
             ' . $joins . $where . ' ORDER BY cl.id DESC LIMIT :limit OFFSET :offset'
        );
        $this->bindParams($statement, $params);
        $statement->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();
        sendSuccess(200, $statement->fetchAll(), paginationMeta($pagination, $total));
    }

    public function show(int $claimId, int $status = 200): never
    {
        $user = authenticatedUser();
        $statement = $this->pdo->prepare(
            'SELECT cl.id, cl.warranty_id AS warrantyId, cl.submitted_by AS submittedBy,
                    cl.description, cl.status, cl.created_at AS createdAt, cl.updated_at AS updatedAt,
                    w.customer_id AS customerId
             FROM claims cl JOIN warranties w ON w.id = cl.warranty_id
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
        unset($claim['customerId']);
        $claim['history'] = $history->fetchAll();
        sendSuccess($status, $claim);
    }

    public function decide(int $claimId): never
    {
        $actor = requireRole('staff', 'manager', 'administrator');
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
            writeAudit($this->pdo, (int) $actor['id'], 'claim.' . $decision, 'claim', $claimId);
        });
        $this->show($claimId);
    }

    private function bindParams(PDOStatement $statement, array $params): void
    {
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}