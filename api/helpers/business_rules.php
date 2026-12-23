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

/**
 * Coverage carried to a replacement item: it starts on the transfer date (or on
 * the original expiry date if that has already passed) and keeps the original
 * expiry date. Returns [coverageStart, coverageDurationDays].
 */
function transferredCoverage(string $originalExpiresOn, string $transferDate): array
{
    $expiry = new DateTimeImmutable($originalExpiresOn);
    $start = new DateTimeImmutable($transferDate);
    if ($start > $expiry) {
        $start = $expiry;
    }
    $days = (int) $start->diff($expiry)->days;
    if (WARRANTY_DATE_BOUNDARY === 'inclusive') {
        return [$start->format('Y-m-d'), $days + 1];
    }
    if ($days === 0) {
        // Exclusive boundary: expires_on = start + duration, so keep one day.
        return [$expiry->modify('-1 day')->format('Y-m-d'), 1];
    }
    return [$start->format('Y-m-d'), $days];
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

/** Records a claim status change together with its history entry. */
function changeClaimStatus(PDO $pdo, int $claimId, string $from, string $to, int $actorId, ?string $reason): void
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
}
