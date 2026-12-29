<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/business_rules.php';
require_once __DIR__ . '/../helpers/inventory.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/RepairController.php';
require_once __DIR__ . '/../helpers/workflow_notifications.php';

/*
 * Replacement workflow: staff request -> manager approves or rejects -> staff
 * finalize by issuing an unused unit of the same model. Finalization transfers
 * the remaining coverage to the new unit (finding B3):
 *   - the original warranty is kept and marked transferred (history preserved);
 *   - a new warranty is created for the replacement unit with the same customer
 *     and the original expiry date, linked through transferred_from_warranty_id;
 *   - the replacement records replacement_warranty_id;
 *   - the claim moves to resolved.
 * Finalization is refused (409 OPEN_REPAIR_EXISTS) while a repair of the same
 * claim is requested or in progress (Phase 5B); repairs are never closed for you.
 * Coverage (Phase 5C): approval records the coverage left that business day;
 * the new unit receives that many days from the day it is issued
 * (replacementCoverage() in business_rules.php). No expired warranty is ever
 * created; a replacement approved without coverage left needs manual review.
 * Lock order everywhere: claim -> replacement/warranty -> repairs -> product item.
 */
final class ReplacementController
{
    private const STATUSES = ['pending', 'approved', 'rejected', 'finalized'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $claimId): never
    {
        $actor = requireRole('staff');
        $input = readJsonBody();
        if ($input !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Replacement request accepts an empty JSON object.']]);
        }

        $replacement = runTransaction($this->pdo, function () use ($claimId, $actor): array {
            lockServiceableClaim($this->pdo, $claimId);
            assertNoActiveReplacement($this->pdo, $claimId);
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
            notifyReplacementRequested($this->pdo, $id, $claimId, (int) $actor['id']);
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
            // Lock order matches create(): claim first, then replacement.
            $claimId = $this->claimIdFor($replacementId);
            lockServiceableClaim($this->pdo, $claimId);
            $find = $this->pdo->prepare(
                'SELECT r.status, w.expires_on FROM replacements r
                 JOIN claims c ON c.id = r.claim_id JOIN warranties w ON w.id = c.warranty_id
                 WHERE r.id = :id FOR UPDATE'
            );
            $find->execute(['id' => $replacementId]);
            $replacement = $find->fetch();
            if (!$replacement) {
                apiError(404, 'NOT_FOUND', 'The requested replacement was not found.');
            }
            if ($replacement['status'] !== 'pending') {
                apiError(409, 'INVALID_STATE', 'Only pending replacement requests can be decided.');
            }
            // Coverage snapshot (migration 004): the business date of the approval,
            // the original expiry that day and the coverage days left (inclusive).
            $snapshot = null;
            if ($decision === 'approved' && replacementCoverageEnabled($this->pdo)) {
                $approvedOn = businessToday();
                $snapshot = [
                    'approvedOn' => $approvedOn,
                    'originalExpiresOn' => (string) $replacement['expires_on'],
                    'remainingDays' => coverageDaysRemaining($approvedOn, (string) $replacement['expires_on']),
                ];
            }
            $statement = $this->pdo->prepare(
                'UPDATE replacements
                 SET status = :status, decision_by = :decision_by, decision_at = UTC_TIMESTAMP(),
                     decision_reason = :reason'
                 . ($snapshot !== null ? ', approved_on = :approved_on, approval_expires_on = :approval_expires_on, approval_remaining_days = :approval_remaining_days' : '') . '
                 WHERE id = :id'
            );
            $values = [
                'status' => $decision,
                'decision_by' => (int) $actor['id'],
                'reason' => $reason,
                'id' => $replacementId,
            ];
            if ($snapshot !== null) {
                $values += [
                    'approved_on' => $snapshot['approvedOn'],
                    'approval_expires_on' => $snapshot['originalExpiresOn'],
                    'approval_remaining_days' => $snapshot['remainingDays'],
                ];
            }
            $statement->execute($values);
            writeAudit($this->pdo, (int) $actor['id'], 'replacement.' . $decision, 'replacement', $replacementId, $snapshot);
            notifyReplacementDecided($this->pdo, $replacementId, $claimId, (string) $decision, $reason, (int) $actor['id'], $snapshot['remainingDays'] ?? null);
            return $this->find($replacementId);
        });
        sendSuccess(200, $replacement);
    }

    public function finalize(int $replacementId): never
    {
        $actor = requireRole('staff');
        $input = readJsonBody();
        $itemId = positiveInt($input['replacementProductItemId'] ?? null, 'replacementProductItemId');
        if (array_diff(array_keys($input), ['replacementProductItemId']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported finalization field.']]);
        }
        requireWarrantyTransferSchema($this->pdo);
        requireSchemaFeature(replacementCoverageEnabled($this->pdo), '004_replacement_coverage_audit_details.sql', 'Replacement finalization');
        [$qrToken, $qrHash] = newQrToken();

        $result = runTransaction($this->pdo, function () use ($replacementId, $itemId, $actor, $qrHash): array {
            $actorId = (int) $actor['id'];
            // Claim lock first: concurrent finalizations of this claim wait here.
            $claim = lockServiceableClaim($this->pdo, $this->claimIdFor($replacementId));
            $find = $this->pdo->prepare(
                'SELECT r.status, r.approved_on, r.approval_expires_on, r.approval_remaining_days,
                        w.id AS warranty_id, w.customer_id, w.purchase_date, w.expires_on,
                        w.receipt_reference, w.revoked_at, w.transferred_at,
                        w.product_item_id AS original_item_id, original.product_id AS original_product_id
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
            if ($replacement['revoked_at'] !== null) {
                apiError(409, 'WARRANTY_NOT_ACTIVE', 'The warranty was revoked, so its coverage cannot be transferred.', [
                    ['field' => 'warrantyStatus', 'code' => 'REVOKED', 'message' => 'The warranty is revoked.'],
                ]);
            }
            if ($replacement['transferred_at'] !== null) {
                apiError(409, 'WARRANTY_TRANSFERRED', 'This warranty has already been transferred to another item.');
            }
            // Finalization resolves the claim, so no repair of it may still be open.
            assertNoOpenRepairBeforeFinalization($this->pdo, (int) $claim['id']);

            $tracked = inventoryEnabled($this->pdo);
            $itemQuery = $this->pdo->prepare('SELECT id, product_id' . ($tracked ? ', stock_status' : '') . ' FROM product_items WHERE id = :id FOR UPDATE');
            $itemQuery->execute(['id' => $itemId]);
            $item = $itemQuery->fetch();
            if (!$item) {
                apiError(404, 'NOT_FOUND', 'The replacement product item was not found.');
            }
            // Phase 6B: a tracked inventory unit must be in stock to be issued.
            $stockStatus = $tracked ? ($item['stock_status'] ?? null) : null;
            if ($stockStatus !== null && $stockStatus !== 'in_stock') {
                apiError(409, 'REPLACEMENT_ITEM_UNAVAILABLE', 'The selected unit is not in stock (inventory status: ' . $stockStatus . ').');
            }
            if ((int) $item['id'] === (int) $replacement['original_item_id']) {
                validateFields([['field' => 'replacementProductItemId', 'code' => 'INVALID_VALUE', 'message' => 'Replacement item must differ from the original item.']]);
            }
            if ((int) $item['product_id'] !== (int) $replacement['original_product_id']) {
                validateFields([['field' => 'replacementProductItemId', 'code' => 'PRODUCT_MISMATCH', 'message' => 'Replacement item must match the original product model.']]);
            }
            assertReplacementItemAvailable($this->pdo, $itemId, $replacementId);

            $issuedOn = businessToday();
            $coverage = replacementCoverage(
                $replacement['approved_on'] === null ? null : (string) $replacement['approved_on'],
                $replacement['approval_remaining_days'] === null ? null : (int) $replacement['approval_remaining_days'],
                (string) $replacement['expires_on'],
                $issuedOn
            );
            $coverageStart = $coverage['coverageStart'];
            $duration = $coverage['durationDays'];
            $expiresOn = $coverage['expiresOn'];
            assertNoOverlappingWarranty($this->pdo, $itemId, $coverageStart, $expiresOn);
            $originalWarrantyId = (int) $replacement['warranty_id'];
            $insert = $this->pdo->prepare(
                'INSERT INTO warranties
                 (customer_id, product_item_id, registered_by, purchase_date, coverage_start,
                  coverage_duration_days, expires_on, receipt_reference, qr_token_hash, transferred_from_warranty_id)
                 VALUES (:customer_id, :item_id, :registrar, :purchase_date, :coverage_start,
                         :duration, :expires_on, :receipt, :token_hash, :original_id)'
            );
            $insert->execute([
                'customer_id' => (int) $replacement['customer_id'],
                'item_id' => $itemId,
                'registrar' => $actorId,
                'purchase_date' => $replacement['purchase_date'],
                'coverage_start' => $coverageStart,
                'duration' => $duration,
                'expires_on' => $expiresOn,
                'receipt' => $replacement['receipt_reference'],
                'token_hash' => $qrHash,
                'original_id' => $originalWarrantyId,
            ]);
            $newWarrantyId = (int) $this->pdo->lastInsertId();
            if ($stockStatus === 'in_stock') {
                changeInventoryStatus($this->pdo, $itemId, 'in_stock', 'replaced', 'replacement_issued', null, $actorId, ['warrantyId' => $newWarrantyId]);
            }

            $markOriginal = $this->pdo->prepare(
                'UPDATE warranties SET transferred_at = UTC_TIMESTAMP()
                 WHERE id = :id AND transferred_at IS NULL AND revoked_at IS NULL'
            );
            $markOriginal->execute(['id' => $originalWarrantyId]);
            $statement = $this->pdo->prepare(
                "UPDATE replacements
                 SET status = 'finalized', replacement_product_item_id = :item_id,
                     replacement_warranty_id = :warranty_id, finalized_at = UTC_TIMESTAMP()
                 WHERE id = :id AND status = 'approved'"
            );
            $statement->execute(['item_id' => $itemId, 'warranty_id' => $newWarrantyId, 'id' => $replacementId]);
            if ($statement->rowCount() !== 1 || $markOriginal->rowCount() !== 1) {
                apiError(409, 'INVALID_STATE', 'The replacement state changed; reload and retry.');
            }
            // The replacement email below already tells the customer; no second email for "resolved".
            changeClaimStatus($this->pdo, (int) $claim['id'], (string) $claim['status'], 'resolved', $actorId, 'Replacement issued; warranty coverage transferred.', false);

            $coverageFacts = [
                'approvedOn' => $replacement['approved_on'],
                'originalExpiresOn' => (string) $replacement['expires_on'],
                'remainingDaysAtApproval' => $replacement['approval_remaining_days'] === null ? null : (int) $replacement['approval_remaining_days'],
                'issuedOn' => $issuedOn,
                'coverageStart' => $coverageStart,
                'replacementExpiresOn' => $expiresOn,
                'coverageDurationDays' => $duration,
                'extensionDays' => $coverage['extensionDays'],
                'basis' => $coverage['basis'],
            ];
            writeAudit($this->pdo, $actorId, 'replacement.finalized', 'replacement', $replacementId, $coverageFacts);
            writeAudit($this->pdo, $actorId, 'warranty.transferred', 'warranty', $originalWarrantyId, ['replacementWarrantyId' => $newWarrantyId]);
            writeAudit($this->pdo, $actorId, 'warranty.registered_by_transfer', 'warranty', $newWarrantyId, $coverageFacts + ['originalWarrantyId' => $originalWarrantyId]);
            notifyReplacementCompleted($this->pdo, $replacementId, (int) $claim['id'], $newWarrantyId, $expiresOn, $actorId);
            return [
                'replacement' => $this->find($replacementId),
                'transfer' => [
                    'originalWarrantyId' => $originalWarrantyId,
                    'replacementWarrantyId' => $newWarrantyId,
                    'coverageStart' => $coverageStart,
                    'expiresOn' => $expiresOn,
                    'coverageDurationDays' => $duration,
                    'originalExpiresOn' => (string) $replacement['expires_on'],
                    'approvedOn' => $replacement['approved_on'],
                    'remainingDaysAtApproval' => $replacement['approval_remaining_days'] === null ? null : (int) $replacement['approval_remaining_days'],
                    'extensionDays' => $coverage['extensionDays'],
                ],
            ];
        });
        $data = $result['replacement'];
        // The new warranty's verification code is returned once, like a registration.
        $data['transfer'] = $result['transfer'] + ['qr' => qrPayload($qrToken)];
        sendSuccess(200, $data);
    }

    /** GET /replacements */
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
            $filters[] = 'r.status = :status';
            $params['status'] = $status;
        }
        foreach (['claimId' => 'r.claim_id', 'warrantyId' => 'cl.warranty_id'] as $param => $column) {
            if (isset($_GET[$param]) && $_GET[$param] !== '') {
                $filters[] = $column . ' = :' . $param;
                $params[$param] = positiveInt($_GET[$param], $param);
            }
        }
        serviceSearchFilter($filters, $params);
        $where = $filters === [] ? '' : ' WHERE ' . implode(' AND ', $filters);
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*)' . $this->from() . $where,
            'SELECT ' . $this->columns() . $this->from() . $where . ' ORDER BY r.id DESC',
            $params,
            $pagination
        );
        sendSuccess(200, withProductImages($this->pdo, array_map([$this, 'present'], $rows), 'product.id'), paginationMeta($pagination, $total));
    }

    /** GET /replacements/{id} */
    public function show(int $replacementId): never
    {
        requireRole('customer', 'staff', 'manager', 'administrator');
        $filters = ['r.id = :id'];
        $params = ['id' => $replacementId];
        $visible = applyCustomerScope($this->pdo, 'w', $filters, $params);
        $statement = $this->pdo->prepare('SELECT ' . $this->columns() . $this->from() . ' WHERE ' . implode(' AND ', $filters));
        bindAll($statement, $params);
        $statement->execute();
        $row = $statement->fetch();
        if (!$visible || !$row) {
            apiError(404, 'NOT_FOUND', 'The requested replacement was not found.');
        }
        sendSuccess(200, withProductImages($this->pdo, [$this->present($row)], 'product.id')[0]);
    }

    private function from(): string
    {
        return ' FROM replacements r
            JOIN claims cl ON cl.id = r.claim_id
            JOIN warranties w ON w.id = cl.warranty_id
            JOIN customers c ON c.id = w.customer_id
            JOIN product_items pi ON pi.id = w.product_item_id
            JOIN products p ON p.id = pi.product_id
            LEFT JOIN product_items ri ON ri.id = r.replacement_product_item_id';
    }

    private function columns(): string
    {
        return 'r.id, r.claim_id, cl.status AS claim_status, cl.warranty_id, w.customer_id, c.full_name AS customer_name,
                p.id AS product_id, p.sku, p.brand, p.model, p.category, pi.serial_number, pi.imei,
                r.status, r.requested_by, r.decision_by, r.decision_at, r.decision_reason,
                r.replacement_product_item_id, ri.serial_number AS replacement_serial_number, ri.imei AS replacement_imei,
                ' . (warrantyTransferEnabled($this->pdo) ? 'r.replacement_warranty_id' : 'NULL AS replacement_warranty_id') . ',
                r.finalized_at, r.created_at, r.updated_at, w.expires_on AS original_expires_on,
                ' . (replacementCoverageEnabled($this->pdo)
                    ? 'r.approved_on, r.approval_expires_on, r.approval_remaining_days'
                    : 'NULL AS approved_on, NULL AS approval_expires_on, NULL AS approval_remaining_days');
    }

    private function present(array $row): array
    {
        $replacement = [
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
            'originalSerialNumber' => $row['serial_number'],
            'originalImei' => $row['imei'],
            'status' => $row['status'],
            'decisionAt' => $row['decision_at'],
            'decisionReason' => $row['decision_reason'],
            'replacementProductItemId' => $row['replacement_product_item_id'] === null ? null : (int) $row['replacement_product_item_id'],
            'replacementSerialNumber' => $row['replacement_serial_number'],
            'replacementImei' => $row['replacement_imei'],
            'replacementWarrantyId' => $row['replacement_warranty_id'] === null ? null : (int) $row['replacement_warranty_id'],
            'finalizedAt' => $row['finalized_at'],
            'createdAt' => $row['created_at'],
            'updatedAt' => $row['updated_at'],
            // Coverage snapshot recorded at approval (Phase 5C; null before migration 004 or before approval).
            'originalExpiresOn' => $row['original_expires_on'],
            'approvedOn' => $row['approved_on'],
            'approvalExpiresOn' => $row['approval_expires_on'],
            'approvalRemainingDays' => $row['approval_remaining_days'] === null ? null : (int) $row['approval_remaining_days'],
        ];
        if (!isCustomer()) {
            $replacement['requestedBy'] = (int) $row['requested_by'];
            $replacement['decisionBy'] = $row['decision_by'] === null ? null : (int) $row['decision_by'];
        }
        return $replacement;
    }

    private function claimIdFor(int $replacementId): int
    {
        $statement = $this->pdo->prepare('SELECT claim_id FROM replacements WHERE id = :id');
        $statement->execute(['id' => $replacementId]);
        $claimId = $statement->fetchColumn();
        if ($claimId === false) {
            apiError(404, 'NOT_FOUND', 'The requested replacement was not found.');
        }
        return (int) $claimId;
    }

    /** Lab 05 response shape for mutating endpoints (plus replacementWarrantyId). */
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
                    ' . (warrantyTransferEnabled($this->pdo) ? 'replacements.replacement_warranty_id' : 'NULL') . ' AS replacementWarrantyId,
                    replacements.finalized_at AS finalizedAt,
                    replacements.created_at AS createdAt,
                    replacements.updated_at AS updatedAt,
                    ' . (replacementCoverageEnabled($this->pdo)
                        ? 'replacements.approved_on AS approvedOn, replacements.approval_expires_on AS approvalExpiresOn, replacements.approval_remaining_days AS approvalRemainingDays'
                        : 'NULL AS approvedOn, NULL AS approvalExpiresOn, NULL AS approvalRemainingDays') . '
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
        // Coverage snapshot recorded at approval (Phase 5C).
        $replacement['approvalRemainingDays'] = $replacement['approvalRemainingDays'] === null ? null : (int) $replacement['approvalRemainingDays'];
        return $replacement;
    }
}
