<?php
declare(strict_types=1);

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/catalog.php';

/*
 * Inventory history and identifier rules shared by the inventory screen, the
 * legacy unit registration, warranty registration and replacement
 * finalization (Lab 06 Phase 6B). Every function runs inside the caller's
 * transaction and expects the unit row to be locked.
 */

/**
 * Refuses a serial number or IMEI that another unit already uses, comparing
 * primary IMEIs with secondary IMEIs in both directions. Runs inside the
 * caller's transaction: FOR UPDATE takes locks on the unique indexes (also on
 * the gaps where a missing value would go), so a concurrent registration of
 * the same identifier waits and then fails here or on the unique key.
 */
function assertIdentifiersFree(PDO $pdo, ?string $serial, ?string $imei, ?string $secondary, ?int $exceptId): void
{
    $checks = [];
    $params = ['except' => $exceptId ?? 0];
    if ($serial !== null) {
        $checks[] = ['serialNumber', 'serial_number = :serial', ['serial' => $serial]];
    }
    foreach (['imei' => $imei, 'secondaryImei' => $secondary] as $field => $value) {
        if ($value === null) {
            continue;
        }
        $checks[] = [$field, '(imei = :' . $field . '_a OR secondary_imei = :' . $field . '_b)', [$field . '_a' => $value, $field . '_b' => $value]];
    }
    foreach ($checks as [$field, $condition, $values]) {
        $statement = $pdo->prepare('SELECT id FROM product_items WHERE ' . $condition . ' AND id <> :except LIMIT 1 FOR UPDATE');
        $statement->execute($values + $params);
        if ($statement->fetchColumn() !== false) {
            apiError(409, 'DUPLICATE_IDENTIFIER', 'The serial number or IMEI is already registered.', [
                ['field' => $field, 'code' => 'DUPLICATE_IDENTIFIER', 'message' => 'Another unit already uses this identifier.'],
            ]);
        }
    }
}

/** Appends one inventory history row. $details holds field names or links, never secrets. */
function recordInventoryEvent(PDO $pdo, int $itemId, string $type, ?string $from, ?string $to, ?string $reason, ?int $actorId, ?array $details = null): void
{
    $pdo->prepare(
        'INSERT INTO inventory_events (product_item_id, event_type, from_status, to_status, reason, details, actor_user_id)
         VALUES (:item, :type, :from_status, :to_status, :reason, :details, :actor)'
    )->execute([
        'item' => $itemId,
        'type' => $type,
        'from_status' => $from,
        'to_status' => $to,
        'reason' => $reason,
        'details' => $details === null ? null : json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        'actor' => $actorId,
    ]);
}

/**
 * Changes the status of a locked unit and records it. The caller has checked
 * that the change is allowed (manual or system transition table). The update
 * is conditional on the old status, so a stale caller cannot overwrite a newer one.
 */
function changeInventoryStatus(PDO $pdo, int $itemId, string $from, string $to, string $eventType, ?string $reason, ?int $actorId, ?array $details = null): void
{
    if (!inventoryManualTransitionAllowed($from, $to) && !inventorySystemTransitionAllowed($from, $to)) {
        throw new LogicException('Inventory transition ' . $from . ' -> ' . $to . ' is not defined.');
    }
    $statement = $pdo->prepare(
        'UPDATE product_items SET stock_status = :to_status, status_changed_at = UTC_TIMESTAMP()
         WHERE id = :id AND stock_status = :from_status'
    );
    $statement->execute(['to_status' => $to, 'id' => $itemId, 'from_status' => $from]);
    if ($statement->rowCount() !== 1) {
        apiError(409, 'INVALID_STATE', 'The unit changed meanwhile; reload and try again.');
    }
    recordInventoryEvent($pdo, $itemId, $eventType, $from, $to, $reason, $actorId, $details);
}
