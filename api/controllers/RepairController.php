<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/roles.php';

final class RepairController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $claimId): never
    {
        $actor = requireRole('staff', 'manager', 'administrator');
        $input = readJsonBody();
        $status = $input['status'] ?? 'requested';
        $allowedStatuses = ['requested', 'in_progress', 'completed', 'cancelled'];
        if (!in_array($status, $allowedStatuses, true) ||
            array_diff(array_keys($input), ['status', 'notes']) !== []) {
            validateFields([['field' => 'status', 'code' => 'INVALID_VALUE', 'message' => 'Use a supported repair status and fields.']]);
        }
        $notes = optionalString($input, 'notes', 10000, 'notes');

        $id = runTransaction($this->pdo, function () use ($claimId, $actor, $status, $notes): int {
            $claim = $this->pdo->prepare('SELECT id FROM claims WHERE id = :id FOR UPDATE');
            $claim->execute(['id' => $claimId]);
            if (!$claim->fetchColumn()) {
                apiError(404, 'NOT_FOUND', 'The requested claim was not found.');
            }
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
            writeAudit($this->pdo, (int) $actor['id'], 'repair.created', 'repair', $id);
            return $id;
        });
        $this->show($id, 201);
    }

    public function update(int $repairId): never
    {
        $actor = requireRole('staff', 'manager', 'administrator');
        $input = readJsonBody();
        $allowedFields = ['status', 'completedAt', 'notes'];
        if ($input === [] || array_diff(array_keys($input), $allowedFields) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide supported repair fields.']]);
        }
        $status = $input['status'] ?? null;
        $allowedStatuses = ['requested', 'in_progress', 'completed', 'cancelled'];
        if ($status !== null && !in_array($status, $allowedStatuses, true)) {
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
            $find = $this->pdo->prepare('SELECT status, opened_at, completed_at FROM repairs WHERE id = :id FOR UPDATE');
            $find->execute(['id' => $repairId]);
            $repair = $find->fetch();
            if (!$repair) {
                apiError(404, 'NOT_FOUND', 'The requested repair was not found.');
            }
            $nextStatus = $status ?? $repair['status'];
            $transitions = [
                'requested' => ['requested', 'in_progress', 'completed', 'cancelled'],
                'in_progress' => ['in_progress', 'completed', 'cancelled'],
                'completed' => ['completed'],
                'cancelled' => ['cancelled'],
            ];
            if (!in_array($nextStatus, $transitions[$repair['status']], true)) {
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
                'notes' => array_key_exists('notes', $input) ? $notes : $this->currentNotes($repairId),
                'id' => $repairId,
            ]);
            writeAudit($this->pdo, (int) $actor['id'], 'repair.updated', 'repair', $repairId);
        });
        $this->show($repairId);
    }

    private function currentNotes(int $repairId): ?string
    {
        $statement = $this->pdo->prepare('SELECT notes FROM repairs WHERE id = :id');
        $statement->execute(['id' => $repairId]);
        $value = $statement->fetchColumn();
        return $value === false ? null : $value;
    }

    private function show(int $repairId, int $status = 200): never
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