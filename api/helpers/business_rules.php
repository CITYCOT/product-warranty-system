<?php
declare(strict_types=1);

/*
 * Shared warranty, claim, repair and replacement rules.
 *
 * Pure functions (no database) describe the allowed states and transitions.
 * Database assertions must be called inside a transaction: they use locking
 * reads (FOR UPDATE) so that concurrent requests cannot both pass a check
 * and then create conflicting records. Each assertion throws ApiException
 * and never writes a response itself, which keeps the rules testable.
 */

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/clock.php';

/** Claim statuses that still represent unfinished work on a warranty. */
function openClaimStatuses(): array
{
    return ['submitted', 'approved', 'in_repair'];
}

/** Repairs and replacements may only be opened for an approved claim. */
function claimAllowsServiceWork(string $claimStatus): bool
{
    return in_array($claimStatus, ['approved', 'in_repair'], true);
}

/** Repair statuses that mean the repair is still being worked on. */
function openRepairStatuses(): array
{
    return ['requested', 'in_progress'];
}

/** Replacement statuses that block a second replacement request for a claim. */
function blockingReplacementStatuses(): array
{
    return ['pending', 'approved', 'finalized'];
}

function repairTransitionAllowed(string $from, string $to): bool
{
    $transitions = [
        'requested' => ['requested', 'in_progress', 'completed', 'cancelled'],
        'in_progress' => ['in_progress', 'completed', 'cancelled'],
        'completed' => ['completed'],
        'cancelled' => ['cancelled'],
    ];
    return in_array($to, $transitions[$from] ?? [], true);
}

/**
 * Claim life cycle. submitted -> approved/rejected (decision); approved ->
 * in_repair (repair opened) or resolved; in_repair -> resolved; rejected and
 * resolved -> closed. Closed is final.
 */
function claimTransitionAllowed(string $from, string $to): bool
{
    $transitions = [
        'submitted' => ['approved', 'rejected'],
        'approved' => ['in_repair', 'resolved'],
        'in_repair' => ['resolved'],
        'rejected' => ['closed'],
        'resolved' => ['closed'],
        'closed' => [],
    ];
    return in_array($to, $transitions[$from] ?? [], true);
}

/** Replacement statuses that still need a decision or finalization. */
function unfinishedReplacementStatuses(): array
{
    return ['pending', 'approved'];
}

/** Days of coverage a warranty ending $expiresOn still gives on $date (0 once it has ended). */
function coverageDaysRemaining(string $date, string $expiresOn): int
{
    $days = calendarDaysBetween($date, $expiresOn);
    return WARRANTY_DATE_BOUNDARY === 'inclusive' ? max(0, $days + 1) : max(0, $days);
}

/** Expiry date of a warranty that starts on $start and gives $days days of coverage. */
function coverageExpiry(string $start, int $days): string
{
    return addCalendarDays($start, WARRANTY_DATE_BOUNDARY === 'inclusive' ? $days - 1 : $days);
}

/**
 * Coverage given to a replacement unit (Phase 5C decision, docs/DATA_INTEGRITY.md).
 *
 * When a manager approves a replacement, the coverage the original warranty
 * still had that day is recorded (approved_on, approval_remaining_days). The
 * new unit receives exactly that many days, counted from the business day the
 * unit is issued:
 *   - issued on the approval day: the new expiry equals the original expiry;
 *   - issued later: the expiry moves forward by the delay, so waiting for the
 *     unit never costs the customer coverage (extensionDays > 0 is recorded in
 *     the audit trail);
 *   - no coverage left at approval: completion is refused for manual review
 *     (409 COVERAGE_REVIEW_REQUIRED). An expired warranty is never created.
 * A replacement approved before migration 004 has no snapshot. It is completed
 * with the original expiry while the original warranty is still active, and
 * otherwise sent for review: historical decision times are not reinterpreted.
 *
 * Returns coverageStart, expiresOn, durationDays, extensionDays and basis.
 */
function replacementCoverage(?string $approvedOn, ?int $remainingAtApproval, string $originalExpiresOn, string $issueDate): array
{
    if ($approvedOn !== null && $remainingAtApproval !== null) {
        if ($remainingAtApproval < 1) {
            apiError(409, 'COVERAGE_REVIEW_REQUIRED', 'The original warranty had no coverage left when this replacement was approved. A person must review it; it cannot be completed automatically.', [
                ['field' => 'approvalRemainingDays', 'code' => 'NO_COVERAGE_AT_APPROVAL', 'message' => 'Approved on ' . $approvedOn . '; the original warranty ended on ' . $originalExpiresOn . '.'],
            ]);
        }
        $expiresOn = coverageExpiry($issueDate, $remainingAtApproval);
        if ($expiresOn < $originalExpiresOn) {
            // Issued before the approval day (clock change): never shorten coverage.
            $expiresOn = $originalExpiresOn;
        }
        $basis = 'approval_snapshot';
    } else {
        if (coverageDaysRemaining($issueDate, $originalExpiresOn) < 1) {
            apiError(409, 'COVERAGE_REVIEW_REQUIRED', 'The original warranty has expired and this replacement was approved before coverage was recorded at approval. A person must review it; it cannot be completed automatically.', [
                ['field' => 'approvalRemainingDays', 'code' => 'NO_APPROVAL_SNAPSHOT', 'message' => 'The original warranty ended on ' . $originalExpiresOn . '.'],
            ]);
        }
        $expiresOn = $originalExpiresOn;
        $basis = 'issue_date';
    }
    $duration = coverageDaysRemaining($issueDate, $expiresOn);
    if ($duration < 1) {
        apiError(409, 'COVERAGE_REVIEW_REQUIRED', 'The replacement warranty would already be expired.');
    }
    return [
        'coverageStart' => $issueDate,
        'expiresOn' => $expiresOn,
        'durationDays' => $duration,
        'extensionDays' => max(0, calendarDaysBetween($originalExpiresOn, $expiresOn)),
        'basis' => $basis,
    ];
}

/** Luhn check digit of a 15-digit IMEI (the 15th digit). */
function imeiChecksumValid(string $imei): bool
{
    if (preg_match('/^[0-9]{15}$/D', $imei) !== 1) {
        return false;
    }
    $sum = 0;
    for ($index = 0; $index < 15; $index++) {
        $digit = (int) $imei[14 - $index];
        if ($index % 2 === 1) {
            $digit *= 2;
            if ($digit > 9) {
                $digit -= 9;
            }
        }
        $sum += $digit;
    }
    return $sum % 10 === 0;
}

/**
 * Validates an IMEI entered for a new product unit: 15 digits with a valid
 * check digit. It is kept as a string, so leading zeros are preserved. Lookups
 * accept any 15 digits so that older records can still be found.
 */
function assertValidImei(string $imei, string $field = 'imei'): void
{
    if (preg_match('/^[0-9]{15}$/D', $imei) !== 1) {
        validateFields([['field' => $field, 'code' => 'INVALID_FORMAT', 'message' => 'IMEI must contain exactly 15 digits.']]);
    }
    if (!imeiChecksumValid($imei)) {
        validateFields([['field' => $field, 'code' => 'INVALID_CHECK_DIGIT', 'message' => 'The IMEI check digit is not valid. Check the number on the device or its box.']]);
    }
}

/** A claim can be resolved only when no repair or replacement is still open. */
function assertClaimHasNoOpenWork(PDO $pdo, int $claimId): void
{
    [$repairPlaceholders, $repairParams] = sqlPlaceholders('open_repair_', openRepairStatuses());
    $repairs = $pdo->prepare(
        'SELECT id FROM repairs WHERE claim_id = :claim_id AND status IN (' . $repairPlaceholders . ') LIMIT 1 FOR UPDATE'
    );
    $repairs->execute($repairParams + ['claim_id' => $claimId]);
    [$replacementPlaceholders, $replacementParams] = sqlPlaceholders('open_replacement_', unfinishedReplacementStatuses());
    $replacements = $pdo->prepare(
        'SELECT id FROM replacements WHERE claim_id = :claim_id AND status IN (' . $replacementPlaceholders . ') LIMIT 1 FOR UPDATE'
    );
    $replacements->execute($replacementParams + ['claim_id' => $claimId]);
    if ($repairs->fetchColumn() !== false || $replacements->fetchColumn() !== false) {
        apiError(409, 'CLAIM_HAS_OPEN_WORK', 'Finish or cancel the open repair or replacement before resolving this claim.');
    }
}

/** Inclusive date ranges (YYYY-MM-DD) overlap when each starts before the other ends. */
function coverageRangesOverlap(string $startA, string $endA, string $startB, string $endB): bool
{
    return $startA <= $endB && $startB <= $endA;
}

function sqlPlaceholders(string $prefix, array $values): array
{
    $names = [];
    $params = [];
    foreach (array_values($values) as $index => $value) {
        $name = $prefix . $index;
        $names[] = ':' . $name;
        $params[$name] = $value;
    }
    return [implode(', ', $names), $params];
}

/**
 * Rejects a new warranty whose coverage overlaps a non-revoked warranty on the
 * same product item. The caller must already hold a lock on the product item row.
 */
function assertNoOverlappingWarranty(PDO $pdo, int $productItemId, string $coverageStart, string $expiresOn): void
{
    $statement = $pdo->prepare(
        'SELECT id FROM warranties
         WHERE product_item_id = :item_id
           AND revoked_at IS NULL' . (warrantyTransferEnabled($pdo) ? ' AND transferred_at IS NULL' : '') . '
           AND coverage_start <= :new_end
           AND expires_on >= :new_start
         LIMIT 1 FOR UPDATE'
    );
    $statement->execute([
        'item_id' => $productItemId,
        'new_end' => $expiresOn,
        'new_start' => $coverageStart,
    ]);
    if ($statement->fetchColumn() !== false) {
        apiError(409, 'WARRANTY_OVERLAP', 'This product item already has warranty coverage for the selected period.');
    }
}

/** Locks a warranty and confirms it can receive a new claim. */
function lockClaimableWarranty(PDO $pdo, int $warrantyId): array
{
    $statement = $pdo->prepare(
        'SELECT id, expires_on, revoked_at, ' . (warrantyTransferEnabled($pdo) ? 'transferred_at' : 'NULL AS transferred_at') . '
         FROM warranties WHERE id = :id FOR UPDATE'
    );
    $statement->execute(['id' => $warrantyId]);
    $warranty = $statement->fetch();
    if (!$warranty) {
        apiError(404, 'NOT_FOUND', 'The requested warranty was not found.');
    }
    $status = warrantyStatus($warranty['expires_on'], $warranty['revoked_at'], $warranty['transferred_at']);
    if ($status !== 'active') {
        apiError(409, 'WARRANTY_NOT_ACTIVE', 'Claims can only be submitted for an active warranty.', [
            ['field' => 'warrantyStatus', 'code' => strtoupper($status), 'message' => 'The warranty is ' . $status . '.'],
        ]);
    }
    return $warranty;
}

/** The warranty row must already be locked so concurrent submissions serialize. */
function assertNoOpenClaim(PDO $pdo, int $warrantyId): void
{
    [$placeholders, $params] = sqlPlaceholders('open_status_', openClaimStatuses());
    $statement = $pdo->prepare(
        'SELECT id FROM claims WHERE warranty_id = :warranty_id AND status IN (' . $placeholders . ')
         LIMIT 1 FOR UPDATE'
    );
    $statement->execute($params + ['warranty_id' => $warrantyId]);
    if ($statement->fetchColumn() !== false) {
        apiError(409, 'OPEN_CLAIM_EXISTS', 'This warranty already has an open claim.');
    }
}

/** Locks a claim and confirms repairs or replacements may be handled for it. */
function lockServiceableClaim(PDO $pdo, int $claimId): array
{
    $statement = $pdo->prepare('SELECT id, status FROM claims WHERE id = :id FOR UPDATE');
    $statement->execute(['id' => $claimId]);
    $claim = $statement->fetch();
    if (!$claim) {
        apiError(404, 'NOT_FOUND', 'The requested claim was not found.');
    }
    if (!claimAllowsServiceWork((string) $claim['status'])) {
        apiError(409, 'CLAIM_NOT_ELIGIBLE', 'Repairs and replacements require an approved claim.');
    }
    return $claim;
}

function assertNoOpenRepair(PDO $pdo, int $claimId): void
{
    [$placeholders, $params] = sqlPlaceholders('repair_status_', openRepairStatuses());
    $statement = $pdo->prepare(
        'SELECT id FROM repairs WHERE claim_id = :claim_id AND status IN (' . $placeholders . ')
         LIMIT 1 FOR UPDATE'
    );
    $statement->execute($params + ['claim_id' => $claimId]);
    if ($statement->fetchColumn() !== false) {
        apiError(409, 'REPAIR_ALREADY_OPEN', 'This claim already has an open repair.');
    }
}

/**
 * Phase 5B: a replacement can be finalized only when every repair of the same
 * claim is completed or cancelled, because finalization resolves the claim.
 * Call it while holding the claim lock (lockServiceableClaim): repair creation
 * takes the same lock first, so no repair can be opened between this check and
 * the claim moving to resolved. The repair rows are read FOR UPDATE so a
 * concurrent repair update waits for this transaction. Repairs are never closed
 * automatically; the details name the repair so staff can finish it.
 */
function assertNoOpenRepairBeforeFinalization(PDO $pdo, int $claimId): void
{
    [$placeholders, $params] = sqlPlaceholders('open_repair_', openRepairStatuses());
    $statement = $pdo->prepare(
        'SELECT id, status FROM repairs WHERE claim_id = :claim_id AND status IN (' . $placeholders . ')
         ORDER BY id FOR UPDATE'
    );
    $statement->execute($params + ['claim_id' => $claimId]);
    $open = $statement->fetchAll();
    if ($open === []) {
        return;
    }
    $details = array_map(static fn (array $repair): array => [
        'field' => 'repairId',
        'code' => 'REPAIR_OPEN',
        'message' => sprintf('Repair RPR-%06d is still %s.', (int) $repair['id'], str_replace('_', ' ', (string) $repair['status'])),
        'repairId' => (int) $repair['id'],
        'repairStatus' => (string) $repair['status'],
    ], $open);
    apiError(409, 'OPEN_REPAIR_EXISTS', 'Complete or cancel the open repair on this claim before finalizing the replacement.', $details);
}

function assertNoActiveReplacement(PDO $pdo, int $claimId): void
{
    [$placeholders, $params] = sqlPlaceholders('replacement_status_', blockingReplacementStatuses());
    $statement = $pdo->prepare(
        'SELECT id FROM replacements WHERE claim_id = :claim_id AND status IN (' . $placeholders . ')
         LIMIT 1 FOR UPDATE'
    );
    $statement->execute($params + ['claim_id' => $claimId]);
    if ($statement->fetchColumn() !== false) {
        apiError(409, 'REPLACEMENT_EXISTS', 'This claim already has an active or completed replacement request.');
    }
}

/**
 * A replacement item must be stock that has never been issued: it may not be
 * registered under any warranty (active, expired or revoked) and may not have
 * been issued by another replacement. The caller must hold a lock on the item row.
 */
function assertReplacementItemAvailable(PDO $pdo, int $productItemId, int $replacementId): void
{
    $warranty = $pdo->prepare('SELECT id FROM warranties WHERE product_item_id = :item_id LIMIT 1 FOR UPDATE');
    $warranty->execute(['item_id' => $productItemId]);
    if ($warranty->fetchColumn() !== false) {
        apiError(409, 'REPLACEMENT_ITEM_UNAVAILABLE', 'The selected item is already registered to a warranty.');
    }
    $issued = $pdo->prepare(
        'SELECT id FROM replacements
         WHERE replacement_product_item_id = :item_id AND id <> :replacement_id
         LIMIT 1 FOR UPDATE'
    );
    $issued->execute(['item_id' => $productItemId, 'replacement_id' => $replacementId]);
    if ($issued->fetchColumn() !== false) {
        apiError(409, 'REPLACEMENT_ITEM_UNAVAILABLE', 'The selected item has already been issued as a replacement.');
    }
}

/**
 * Prevents an operation from leaving the system without an active administrator.
 * Locks every active administrator row so concurrent demotions serialize.
 */
function assertAdministratorRemains(PDO $pdo, int $targetUserId): void
{
    $statement = $pdo->query(
        "SELECT u.id FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE u.is_active = 1 AND r.name = 'administrator'
         FOR UPDATE"
    );
    $administrators = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    if (in_array($targetUserId, $administrators, true) && count($administrators) <= 1) {
        apiError(409, 'LAST_ADMINISTRATOR', 'The last active administrator cannot be demoted, have the role revoked, or be deactivated.');
    }
}

/**
 * Records a claim status change together with its history entry, and tells the
 * customer (Phase 5C notifications; $emailCustomer false when another email
 * already describes the same moment, such as a completed replacement).
 */
function changeClaimStatus(PDO $pdo, int $claimId, string $from, string $to, int $actorId, ?string $reason, bool $emailCustomer = true): void
{
    if (!claimTransitionAllowed($from, $to)) {
        apiError(409, 'INVALID_STATE', 'The claim cannot move from ' . $from . ' to ' . $to . '.');
    }
    $update = $pdo->prepare('UPDATE claims SET status = :next WHERE id = :id AND status = :previous');
    $update->execute(['next' => $to, 'id' => $claimId, 'previous' => $from]);
    if ($update->rowCount() !== 1) {
        apiError(409, 'INVALID_STATE', 'The claim status changed; reload and try again.');
    }
    $history = $pdo->prepare(
        'INSERT INTO claim_status_history (claim_id, changed_by, previous_status, new_status, reason)
         VALUES (:claim_id, :changed_by, :previous, :next, :reason)'
    );
    $history->execute([
        'claim_id' => $claimId,
        'changed_by' => $actorId,
        'previous' => $from,
        'next' => $to,
        'reason' => $reason,
    ]);
    if (function_exists('notifyClaimStatusChanged')) {
        notifyClaimStatusChanged($pdo, $claimId, (int) $pdo->lastInsertId(), $from, $to, $reason, $actorId, $emailCustomer);
    }
}
