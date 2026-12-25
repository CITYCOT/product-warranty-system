<?php
declare(strict_types=1);

require_once __DIR__ . '/notifications.php';

/*
 * Who is told about which business event (Phase 5C). Recipients follow the
 * permissions in docs/ROLE_PERMISSIONS.md; there is no assignment of records
 * to individual employees, so an operational notice goes to every active
 * account of the role that acts next. The person who caused the event is not
 * notified about their own action.
 *
 *   Event                         Customer (owner)        Staff            Manager          Administrator
 *   warranty registered           in-app + email          -                -                -
 *   warranty revoked              in-app                  -                -                -
 *   expiry reminder (CLI)         in-app + email          -                -                -
 *   claim submitted               in-app + email*         decision needed  decision needed  -
 *   claim status changed          in-app + email          (approved: act)  -                -
 *   repair completed / cancelled  in-app (+ email done)   -                -                -
 *   replacement requested         -                       -                approval needed  -
 *   replacement decided           in-app + email          requester (1)    -                -
 *   replacement completed         in-app + email          -                -                -
 *   account changes               security notice         -                -                in-app
 *   (* only when staff submitted it for the customer)
 *   (1) Phase 5D: the staff member who requested the replacement
 *       (replacements.requested_by); all active staff if that account is no
 *       longer active staff. Claims record no responsible employee, so claim
 *       notices still go to every active account of the role that acts next.
 */

/** Warranty and product of a claim. */
function claimNotificationContext(PDO $pdo, int $claimId): ?array
{
    $statement = $pdo->prepare(
        'SELECT cl.warranty_id, p.brand, p.model FROM claims cl
         JOIN warranties w ON w.id = cl.warranty_id
         JOIN product_items pi ON pi.id = w.product_item_id
         JOIN products p ON p.id = pi.product_id WHERE cl.id = :id'
    );
    $statement->execute(['id' => $claimId]);
    $row = $statement->fetch();
    return $row ? ['warrantyId' => (int) $row['warranty_id'], 'product' => trim($row['brand'] . ' ' . $row['model'])] : null;
}

function withoutUser(array $recipients, ?int $userId): array
{
    return array_values(array_filter($recipients, static fn (array $recipient): bool => $recipient['userId'] !== $userId));
}

function notifyClaimSubmitted(PDO $pdo, int $claimId, int $actorId, string $actorRole): void
{
    $context = claimNotificationContext($pdo, $claimId);
    if ($context === null) {
        return;
    }
    $params = ['claimId' => $claimId, 'warrantyId' => $context['warrantyId'], 'product' => $context['product']];
    notify($pdo, array_merge(usersWithRole($pdo, 'manager', $actorId), usersWithRole($pdo, 'staff', $actorId)),
        'claim.submitted', 'claim', 'claim:' . $claimId . ':submitted', 'claim', $claimId, $params);
    if ($actorRole !== 'customer') {
        notify($pdo, withoutUser(warrantyOwnerRecipient($pdo, $context['warrantyId']), $actorId),
            'claim.status_changed', 'claim', 'claim:' . $claimId . ':submitted:owner', 'claim', $claimId,
            $params + ['status' => 'submitted', 'previousStatus' => null],
            'claim_status_update', $params + ['status' => 'submitted']);
    }
}

/** Called for every claim status change after its history row was written. */
function notifyClaimStatusChanged(PDO $pdo, int $claimId, int $historyId, ?string $from, string $to, ?string $reason, int $actorId, bool $emailCustomer = true): void
{
    $context = claimNotificationContext($pdo, $claimId);
    if ($context === null) {
        return;
    }
    $params = ['claimId' => $claimId, 'warrantyId' => $context['warrantyId'], 'product' => $context['product'], 'status' => $to, 'previousStatus' => $from];
    if ($reason !== null && $reason !== '') {
        $params['reason'] = mb_substr($reason, 0, 300);
    }
    notify($pdo, withoutUser(warrantyOwnerRecipient($pdo, $context['warrantyId']), $actorId),
        'claim.status_changed', 'claim', 'claim:' . $claimId . ':history:' . $historyId, 'claim', $claimId, $params,
        $emailCustomer ? 'claim_status_update' : null, $params);
    if ($to === 'approved') {
        // Staff open the repair or request the replacement next.
        notify($pdo, usersWithRole($pdo, 'staff', $actorId), 'claim.approved', 'claim',
            'claim:' . $claimId . ':history:' . $historyId . ':staff', 'claim', $claimId,
            ['claimId' => $claimId, 'product' => $context['product']]);
    }
}

function notifyRepairChanged(PDO $pdo, int $repairId, string $from, string $to, int $actorId): void
{
    if ($from === $to || !in_array($to, ['completed', 'cancelled'], true)) {
        return;
    }
    $statement = $pdo->prepare('SELECT claim_id FROM repairs WHERE id = :id');
    $statement->execute(['id' => $repairId]);
    $claimId = (int) $statement->fetchColumn();
    $context = claimNotificationContext($pdo, $claimId);
    if ($context === null) {
        return;
    }
    $params = ['repairId' => $repairId, 'claimId' => $claimId, 'product' => $context['product']];
    notify($pdo, withoutUser(warrantyOwnerRecipient($pdo, $context['warrantyId']), $actorId),
        'repair.' . $to, 'repair', 'repair:' . $repairId . ':' . $to, 'repair', $repairId, $params,
        $to === 'completed' ? 'repair_completed' : null, $params);
}

function notifyReplacementRequested(PDO $pdo, int $replacementId, int $claimId, int $actorId): void
{
    $context = claimNotificationContext($pdo, $claimId);
    notify($pdo, usersWithRole($pdo, 'manager', $actorId), 'replacement.requested', 'replacement',
        'replacement:' . $replacementId . ':requested', 'replacement', $replacementId,
        ['replacementId' => $replacementId, 'claimId' => $claimId, 'product' => $context['product'] ?? '']);
}

function notifyReplacementDecided(PDO $pdo, int $replacementId, int $claimId, string $decision, ?string $reason, int $actorId, ?int $remainingDays): void
{
    $context = claimNotificationContext($pdo, $claimId);
    if ($context === null) {
        return;
    }
    $params = ['replacementId' => $replacementId, 'claimId' => $claimId, 'product' => $context['product'], 'decision' => $decision];
    if ($reason !== null && $reason !== '') {
        $params['reason'] = mb_substr($reason, 0, 300);
    }
    notify($pdo, withoutUser(warrantyOwnerRecipient($pdo, $context['warrantyId']), $actorId),
        'replacement.decided', 'replacement', 'replacement:' . $replacementId . ':' . $decision, 'replacement', $replacementId,
        $params, 'replacement_decision', $params);
    $staffParams = $params;
    if ($decision === 'approved' && $remainingDays === 0) {
        $staffParams['coverageReview'] = true;
    }
    notify($pdo, replacementStaffRecipients($pdo, $replacementId, $actorId), 'replacement.decided', 'replacement',
        'replacement:' . $replacementId . ':' . $decision . ':staff', 'replacement', $replacementId, $staffParams);
}

/**
 * Staff told about a replacement decision (Phase 5D). The replacement records
 * who requested it (replacements.requested_by), so that person is told. If
 * they no longer hold an active staff account, every active staff account is
 * told instead, so the decision is never lost. Any staff member may still
 * complete the replacement; this only decides who is notified.
 */
function replacementStaffRecipients(PDO $pdo, int $replacementId, int $actorId): array
{
    $statement = $pdo->prepare(
        "SELECT u.id FROM replacements rp
         JOIN users u ON u.id = rp.requested_by AND u.is_active = 1
         JOIN roles r ON r.id = u.role_id AND r.name = 'staff'
         WHERE rp.id = :id"
    );
    $statement->execute(['id' => $replacementId]);
    $requesterId = $statement->fetchColumn();
    if ($requesterId !== false && (int) $requesterId !== $actorId) {
        return [['userId' => (int) $requesterId, 'role' => 'staff']];
    }
    return usersWithRole($pdo, 'staff', $actorId);
}

function notifyReplacementCompleted(PDO $pdo, int $replacementId, int $claimId, int $newWarrantyId, string $expiresOn, int $actorId): void
{
    $context = claimNotificationContext($pdo, $claimId);
    if ($context === null) {
        return;
    }
    $params = ['replacementId' => $replacementId, 'claimId' => $claimId, 'warrantyId' => $newWarrantyId, 'product' => $context['product'], 'expiresOn' => $expiresOn];
    notify($pdo, withoutUser(warrantyOwnerRecipient($pdo, $context['warrantyId']), $actorId),
        'replacement.completed', 'replacement', 'replacement:' . $replacementId . ':completed', 'warranty', $newWarrantyId,
        $params, 'replacement_completed', $params);
}

function warrantyNotificationContext(PDO $pdo, int $warrantyId): ?array
{
    $statement = $pdo->prepare(
        'SELECT w.coverage_start, w.expires_on, p.brand, p.model FROM warranties w
         JOIN product_items pi ON pi.id = w.product_item_id JOIN products p ON p.id = pi.product_id WHERE w.id = :id'
    );
    $statement->execute(['id' => $warrantyId]);
    $row = $statement->fetch();
    return $row ? ['product' => trim($row['brand'] . ' ' . $row['model']), 'coverageStart' => $row['coverage_start'], 'expiresOn' => $row['expires_on']] : null;
}

function notifyWarrantyRegistered(PDO $pdo, int $warrantyId, int $actorId): void
{
    $context = warrantyNotificationContext($pdo, $warrantyId);
    if ($context === null) {
        return;
    }
    $params = ['warrantyId' => $warrantyId] + $context;
    notify($pdo, withoutUser(warrantyOwnerRecipient($pdo, $warrantyId), $actorId), 'warranty.registered', 'warranty',
        'warranty:' . $warrantyId . ':registered', 'warranty', $warrantyId, $params, 'warranty_registered', $params);
}

function notifyWarrantyRevoked(PDO $pdo, int $warrantyId, int $actorId): void
{
    $context = warrantyNotificationContext($pdo, $warrantyId);
    if ($context === null) {
        return;
    }
    notify($pdo, withoutUser(warrantyOwnerRecipient($pdo, $warrantyId), $actorId), 'warranty.revoked', 'warranty',
        'warranty:' . $warrantyId . ':revoked', 'warranty', $warrantyId, ['warrantyId' => $warrantyId, 'product' => $context['product']]);
}

/**
 * Account administration events: an in-app notice for the other
 * administrators and, for changes to someone's access, a security notice for
 * that person. $type is one of: user_created, role_changed, role_revoked,
 * deactivated, reactivated, sign_in_email_changed.
 */
function notifyAccountEvent(PDO $pdo, string $type, int $userId, int $actorId, bool $tellUser = false): void
{
    $statement = $pdo->prepare('SELECT u.full_name, r.name AS role FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.id = :id');
    $statement->execute(['id' => $userId]);
    $user = $statement->fetch();
    if (!$user) {
        return;
    }
    $key = 'account:' . $userId . ':' . $type . ':' . bin2hex(random_bytes(6));
    $params = ['userId' => $userId, 'name' => $user['full_name'], 'role' => $user['role']];
    if ($actorId !== $userId) {
        notify($pdo, usersWithRole($pdo, 'administrator', $actorId), 'account.' . $type, 'account', $key, 'user', $userId, $params);
    }
    if ($tellUser) {
        notify($pdo, personalRecipient($userId), 'security.' . $type, 'security', $key . ':self', 'user', $userId, ['role' => $user['role']]);
    }
}
