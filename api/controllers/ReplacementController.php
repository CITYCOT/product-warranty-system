<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/roles.php';

final class ReplacementController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $claimId): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        if ($input !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Replacement request accepts an empty JSON object.']]);
        }

        $replacement = runTransaction($this->pdo, function () use ($claimId, $actor): array {
            $claim = $this->pdo->prepare('SELECT id FROM claims WHERE id = :id FOR UPDATE');
            $claim->execute(['id' => $claimId]);
            if (!$claim->fetchColumn()) {
                apiError(404, 'NOT_FOUND', 'The requested claim was not found.');
            }
            $statement = $this->pdo->prepare(
                'INSERT INTO replacements (claim_id, requested_by, status)
                 VALUES (:claim_id, :requested_by, :status)'
            );
            $statement->execute([
                'claim_id' => $claimId,
                'requested_by' => (int) $actor['id'],
                'status' => 'pending',
            ]);
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $actor['id'], 'replacement.requested', 'replacement', $id);
            return $this->find($id);
        });
        sendSuccess(201, $replacement);
    }

    public function decide(int $replacementId): never
    {
        $actor = requireRole('manager');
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

        $replacement = runTransaction($this->pdo, function () use ($replacementId, $decision, $reason, $actor): array {
            $find = $this->pdo->prepare('SELECT status FROM replacements WHERE id = :id FOR UPDATE');
            $find->execute(['id' => $replacementId]);
            $replacement = $find->fetch();
            if (!$replacement) {
                apiError(404, 'NOT_FOUND', 'The requested replacement was not found.');
            }
            if ($replacement['status'] !== 'pending') {
                apiError(409, 'INVALID_STATE', 'Only pending replacement requests can be decided.');
            }
            $statement = $this->pdo->prepare(
                'UPDATE replacements
                 SET status = :status, decision_by = :decision_by, decision_at = UTC_TIMESTAMP(),
                     decision_reason = :reason
                 WHERE id = :id'
            );
            $statement->execute([
                'status' => $decision,
                'decision_by' => (int) $actor['id'],
                'reason' => $reason,
                'id' => $replacementId,
            ]);
            writeAudit($this->pdo, (int) $actor['id'], 'replacement.' . $decision, 'replacement', $replacementId);
            return $this->find($replacementId);
        });
        sendSuccess(200, $replacement);
    }

    public function finalize(int $replacementId): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        $itemId = positiveInt($input['replacementProductItemId'] ?? null, 'replacementProductItemId');
        if (array_diff(array_keys($input), ['replacementProductItemId']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported finalization field.']]);
        }

        $replacement = runTransaction($this->pdo, function () use ($replacementId, $itemId, $actor): array {
            $find = $this->pdo->prepare(
                'SELECT r.status, c.warranty_id, w.product_item_id AS original_item_id,
                        original.product_id AS original_product_id
                 FROM replacements r
                 JOIN claims c ON c.id = r.claim_id
                 JOIN warranties w ON w.id = c.warranty_id
                 JOIN product_items original ON original.id = w.product_item_id
                 WHERE r.id = :id FOR UPDATE'
            );
            $find->execute(['id' => $replacementId]);
            $replacement = $find->fetch();
            if (!$replacement) {
                apiError(404, 'NOT_FOUND', 'The requested replacement was not found.');
            }
            if ($replacement['status'] !== 'approved') {
                apiError(409, 'APPROVAL_REQUIRED', 'Only an approved replacement can be finalized.');
            }

            $itemQuery = $this->pdo->prepare('SELECT id, product_id FROM product_items WHERE id = :id FOR UPDATE');
            $itemQuery->execute(['id' => $itemId]);
            $item = $itemQuery->fetch();
            if (!$item) {
                apiError(404, 'NOT_FOUND', 'The replacement product item was not found.');
            }
            if ((int) $item['id'] === (int) $replacement['original_item_id']) {
                validateFields([['field' => 'replacementProductItemId', 'code' => 'INVALID_VALUE', 'message' => 'Replacement item must differ from the original item.']]);
            }
            if ((int) $item['product_id'] !== (int) $replacement['original_product_id']) {
                validateFields([['field' => 'replacementProductItemId', 'code' => 'PRODUCT_MISMATCH', 'message' => 'Replacement item must match the original product model.']]);
            }

            $statement = $this->pdo->prepare(
                "UPDATE replacements
                 SET status = 'finalized', replacement_product_item_id = :item_id,
                     finalized_at = UTC_TIMESTAMP()
                 WHERE id = :id AND status = 'approved'"
            );
            $statement->execute(['item_id' => $itemId, 'id' => $replacementId]);
            if ($statement->rowCount() !== 1) {
                apiError(409, 'INVALID_STATE', 'The replacement state changed; reload and retry.');
            }
            writeAudit($this->pdo, (int) $actor['id'], 'replacement.finalized', 'replacement', $replacementId);
            return $this->find($replacementId);
        });
        sendSuccess(200, $replacement);
    }

    private function find(int $replacementId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT replacements.id AS id,
                    replacements.claim_id AS claimId,
                    replacements.requested_by AS requestedBy,
                    replacements.status AS status,
                    replacements.decision_by AS decisionBy,
                    replacements.decision_at AS decisionAt,
                    replacements.decision_reason AS decisionReason,
                    replacements.replacement_product_item_id AS replacementProductItemId,
                    replacement_item.serial_number AS replacementSerialNumber,
                    replacement_item.imei AS replacementImei,
                    replacement_item.product_id AS replacementProductId,
                    replacements.finalized_at AS finalizedAt,
                    replacements.created_at AS createdAt,
                    replacements.updated_at AS updatedAt
             FROM replacements
             LEFT JOIN product_items replacement_item
               ON replacement_item.id = replacements.replacement_product_item_id
             WHERE replacements.id = :id'
        );
        $statement->execute(['id' => $replacementId]);
        $replacement = $statement->fetch();
        if (!$replacement) {
            apiError(404, 'NOT_FOUND', 'The requested replacement was not found.');
        }
        return $replacement;
    }
}