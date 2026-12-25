<?php
declare(strict_types=1);

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/clock.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/email_templates.php';

/*
 * In-app notifications and the email outbox (Phase 5C).
 *
 * notify() is called inside the same transaction as the business change it
 * reports, so a notification exists exactly when the change was committed
 * (a rolled-back request leaves none). Each (recipient, event_key) pair is
 * unique: a retried request, a double click or a repeated reminder run cannot
 * create a second notification or a second email.
 *
 * Recipients come from existing roles and ownership only (the customer who
 * owns the warranty, or every active account of a role that acts on the
 * event). No assignment relationship is invented.
 *
 * Text is not stored: a notification keeps its type and a few plain values
 * (references, statuses, dates). The web app renders it in the reader's
 * language, and emails are rendered from templates in the recipient's language.
 */

// "order" (Phase 6E-6H: orders, payments, returns) exists once migration 012 is applied.
const NOTIFICATION_CATEGORIES = ['security', 'account', 'system', 'warranty', 'reminder', 'claim', 'repair', 'replacement', 'order'];

/** Categories a role can receive, and the channels offered for each. Security is mandatory and not listed. */
function notificationCategoriesForRole(string $role): array
{
    $categories = match ($role) {
        'customer' => [
            'warranty' => ['in_app', 'email'],
            'reminder' => ['in_app', 'email'],
            'claim' => ['in_app', 'email'],
            'repair' => ['in_app', 'email'],
            'replacement' => ['in_app', 'email'],
            'order' => ['in_app', 'email'],
        ],
        'staff', 'manager' => ['claim' => ['in_app'], 'replacement' => ['in_app'], 'order' => ['in_app']],
        'administrator' => ['account' => ['in_app'], 'system' => ['in_app']],
        default => [],
    };
    if (isset($categories['order']) && !ordersEnabled(schemaConnection())) {
        unset($categories['order']);
    }
    return $categories;
}

/** Default when a person has not saved a choice: in-app on; email on for a customer's own records. */
function notificationDefault(string $role, string $category, string $channel): bool
{
    if ($channel === 'in_app') {
        return true;
    }
    return $role === 'customer';
}

/** Effective preference. Security notices are always delivered on both channels. */
function notificationAllowed(PDO $pdo, int $userId, string $role, string $category, string $channel): bool
{
    if ($category === 'security') {
        return true;
    }
    $offered = notificationCategoriesForRole($role)[$category] ?? [];
    if (!in_array($channel, $offered, true)) {
        return false;
    }
    $statement = $pdo->prepare('SELECT enabled FROM notification_preferences WHERE user_id = :user AND category = :category AND channel = :channel');
    $statement->execute(['user' => $userId, 'category' => $category, 'channel' => $channel]);
    $value = $statement->fetchColumn();
    return $value === false ? notificationDefault($role, $category, $channel) : (int) $value === 1;
}

/** Active accounts with one role (optionally without the person who caused the event). */
function usersWithRole(PDO $pdo, string $role, ?int $exceptUserId = null): array
{
    $statement = $pdo->prepare(
        'SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.name = :role AND u.is_active = 1' . ($exceptUserId !== null ? ' AND u.id <> :except' : '') . ' ORDER BY u.id'
    );
    $params = ['role' => $role];
    if ($exceptUserId !== null) {
        $params['except'] = $exceptUserId;
    }
    $statement->execute($params);
    return array_map(static fn ($id): array => ['userId' => (int) $id, 'role' => $role], $statement->fetchAll(PDO::FETCH_COLUMN));
}

/** The customer account that owns a warranty, if the customer has an active account. */
function warrantyOwnerRecipient(PDO $pdo, int $warrantyId): array
{
    $statement = $pdo->prepare(
        "SELECT u.id FROM warranties w JOIN customers c ON c.id = w.customer_id
         JOIN users u ON u.id = c.user_id JOIN roles r ON r.id = u.role_id
         WHERE w.id = :id AND u.is_active = 1 AND r.name = 'customer'"
    );
    $statement->execute(['id' => $warrantyId]);
    $id = $statement->fetchColumn();
    return $id === false ? [] : [['userId' => (int) $id, 'role' => 'customer']];
}

/** A specific account as a personal recipient (security notices). */
function personalRecipient(int $userId): array
{
    return [['userId' => $userId, 'role' => null]];
}

/**
 * Records one event for each recipient (deduplicated by event key) and, when
 * $emailTemplate is given and the recipient allows it, queues the email.
 * $params are plain values; never secrets. Does nothing before migration 006.
 */
function notify(PDO $pdo, array $recipients, string $type, string $category, string $eventKey, ?string $entityType, ?int $entityId, array $params, ?string $emailTemplate = null, array $emailParams = []): void
{
    if (!in_array($category, NOTIFICATION_CATEGORIES, true)) {
        throw new InvalidArgumentException('Unknown notification category.');
    }
    if (!notificationsEnabled($pdo) || ($category === 'order' && !ordersEnabled($pdo))) {
        return;
    }
    $seen = [];
    foreach ($recipients as $recipient) {
        $userId = (int) $recipient['userId'];
        if (isset($seen[$userId])) {
            continue;
        }
        $seen[$userId] = true;
        $account = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.is_active, u.preferred_language, r.name AS role
             FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.id = :id'
        );
        $account->execute(['id' => $userId]);
        $user = $account->fetch();
        if (!$user || (int) $user['is_active'] !== 1 || $user['role'] === null) {
            continue;
        }
        $audience = $recipient['role'] ?? null;
        if ($audience !== null && $audience !== $user['role']) {
            continue;
        }
        if (notificationAllowed($pdo, $userId, (string) $user['role'], $category, 'in_app')) {
            $insert = $pdo->prepare(
                'INSERT IGNORE INTO notifications (user_id, audience_role, category, type, event_key, entity_type, entity_id, params, created_at)
                 VALUES (:user, :audience, :category, :type, :event_key, :entity_type, :entity_id, :params, UTC_TIMESTAMP())'
            );
            $insert->execute([
                'user' => $userId,
                'audience' => $audience,
                'category' => $category,
                'type' => $type,
                'event_key' => $eventKey,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'params' => json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        }
        if ($emailTemplate !== null && notificationAllowed($pdo, $userId, (string) $user['role'], $category, 'email')) {
            $language = $user['preferred_language'] === 'so' ? 'so' : 'en';
            $rendered = renderEmail($emailTemplate, $language, ['name' => $user['full_name']] + $emailParams);
            queueEmail($pdo, $eventKey . ':email:' . $userId, $userId, (string) $user['email'], $emailTemplate, $language, $rendered);
        }
    }
}

/** Adds a message to the outbox once (the event key is unique). */
function queueEmail(PDO $pdo, string $eventKey, ?int $userId, string $email, string $template, string $language, array $rendered): void
{
    $statement = $pdo->prepare(
        'INSERT IGNORE INTO email_outbox (event_key, user_id, recipient_email, template, language, subject, body_html, body_text, status, next_attempt_at, created_at)
         VALUES (:event_key, :user, :email, :template, :language, :subject, :html, :text, \'pending\', UTC_TIMESTAMP(), UTC_TIMESTAMP())'
    );
    $statement->execute([
        'event_key' => mb_substr($eventKey, 0, 190),
        'user' => $userId,
        'email' => $email,
        'template' => $template,
        'language' => $language,
        'subject' => $rendered['subject'],
        'html' => $rendered['html'],
        'text' => $rendered['text'],
    ]);
}

/** Seconds to wait before attempt n+1 (1, 5, 15, 60 minutes, then 3 hours). */
function outboxBackoffSeconds(int $attempts): int
{
    return [60, 300, 900, 3600][$attempts - 1] ?? 10800;
}

/**
 * Delivers due outbox messages. Each row is claimed with a conditional UPDATE
 * (status pending -> sending, with a lock time), so two workers never send the
 * same row. A failure schedules a retry with back-off; after MAIL_MAX_ATTEMPTS
 * the row is marked failed and administrators are told. The Message-ID is the
 * same for every attempt of a row. Returns counts.
 *
 * RC2: with a $deadline (absolute microtime) a new message is only started while
 * a whole MAIL_MESSAGE_TIME_LIMIT still fits before it; rows not started are
 * counted as "waiting" and stay untouched for the next run. Delivery is at least
 * once, not exactly once: when a server stops answering after receiving the text
 * of a message, the row is retried with the same Message-ID.
 */
function processOutbox(PDO $pdo, int $limit = 50, bool $dryRun = false, ?float $deadline = null): array
{
    $counts = ['due' => 0, 'sent' => 0, 'retry' => 0, 'failed' => 0, 'waiting' => 0];
    // Time one message may need before the deadline: the SMTP limit, or a moment for capture.
    $reserve = MAIL_TRANSPORT === 'smtp' ? (float) MAIL_MESSAGE_TIME_LIMIT : 2.0;
    // Rows left in "sending" by a worker that stopped mid-way (killed, or stopped by the
    // hosting's time limit) are retried after their 5-minute claim expires (at-least-once;
    // the Message-ID stays the same).
    $due = $pdo->prepare(
        "SELECT id FROM email_outbox
         WHERE body_html IS NOT NULL AND (
               (status = 'pending' AND next_attempt_at <= UTC_TIMESTAMP())
            OR (status = 'sending' AND locked_until < UTC_TIMESTAMP()))
         ORDER BY next_attempt_at, id LIMIT " . max(1, min(500, $limit))
    );
    $due->execute();
    $ids = array_map('intval', $due->fetchAll(PDO::FETCH_COLUMN));
    $counts['due'] = count($ids);
    if ($dryRun) {
        return $counts;
    }
    foreach ($ids as $position => $id) {
        if ($deadline !== null && microtime(true) + $reserve > $deadline) {
            $counts['waiting'] = count($ids) - $position;
            break; // not enough time left for one more message: the next run continues
        }
        $claim = $pdo->prepare(
            "UPDATE email_outbox SET status = 'sending', attempts = attempts + 1, locked_until = UTC_TIMESTAMP() + INTERVAL 5 MINUTE
             WHERE id = :id AND body_html IS NOT NULL
               AND ((status = 'pending' AND next_attempt_at <= UTC_TIMESTAMP()) OR (status = 'sending' AND locked_until < UTC_TIMESTAMP()))"
        );
        $claim->execute(['id' => $id]);
        if ($claim->rowCount() !== 1) {
            continue; // another worker took it
        }
        $row = $pdo->prepare(
            'SELECT o.*, u.full_name FROM email_outbox o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = :id'
        );
        $row->execute(['id' => $id]);
        $message = $row->fetch();
        try {
            $messageId = deliverMail(new MailMessage(
                (string) $message['recipient_email'],
                (string) ($message['full_name'] ?? ''),
                (string) $message['subject'],
                (string) $message['body_html'],
                (string) $message['body_text'],
                mailMessageId('outbox-' . $id),
                (string) $message['language']
            ));
            $pdo->prepare("UPDATE email_outbox SET status = 'sent', sent_at = UTC_TIMESTAMP(), locked_until = NULL, last_error = NULL, message_id = :message_id WHERE id = :id")
                ->execute(['message_id' => $messageId, 'id' => $id]);
            $counts['sent']++;
        } catch (MailDeliveryException $exception) {
            $attempts = (int) $message['attempts'];
            $error = safeMailError($exception->getMessage());
            if ($attempts >= MAIL_MAX_ATTEMPTS) {
                $pdo->prepare("UPDATE email_outbox SET status = 'failed', locked_until = NULL, last_error = :error WHERE id = :id")
                    ->execute(['error' => $error, 'id' => $id]);
                $counts['failed']++;
                notify($pdo, usersWithRole($pdo, 'administrator'), 'system.email_failed', 'system', 'outbox-failed:' . $id, null, null, [
                    'outboxId' => $id,
                    'template' => (string) $message['template'],
                    'attempts' => $attempts,
                ]);
            } else {
                $pdo->prepare("UPDATE email_outbox SET status = 'pending', locked_until = NULL, last_error = :error, next_attempt_at = UTC_TIMESTAMP() + INTERVAL :wait SECOND WHERE id = :id")
                    ->execute(['error' => $error, 'wait' => outboxBackoffSeconds($attempts), 'id' => $id]);
                $counts['retry']++;
            }
        }
    }
    return $counts;
}

/** Configured reminder offsets in days, largest first (for example 30, 7, 1, 0). */
function reminderOffsets(): array
{
    $offsets = array_values(array_unique(array_filter(array_map(
        static fn (string $part): ?int => preg_match('/^\d{1,3}$/', trim($part)) === 1 ? (int) trim($part) : null,
        explode(',', REMINDER_OFFSETS)
    ), static fn (?int $value): bool => $value !== null && $value <= 365)));
    rsort($offsets);
    return $offsets === [] ? [30, 7, 1, 0] : $offsets;
}

/**
 * The reminder due for a warranty with $daysLeft days to its expiry date: the
 * smallest configured offset that is at least $daysLeft. A missed run (for
 * example a weekend) therefore sends the nearest reminder once instead of
 * every skipped one. Null when no reminder applies.
 */
function reminderOffsetFor(int $daysLeft, array $offsets): ?int
{
    if ($daysLeft < 0) {
        return null;
    }
    $due = null;
    foreach ($offsets as $offset) {
        if ($offset >= $daysLeft && ($due === null || $offset < $due)) {
            $due = $offset;
        }
    }
    return $due;
}

/**
 * Sends warranty expiry reminders for business date $today. Only warranties
 * that still give coverage are considered (not revoked, not transferred, not
 * expired). Each (warranty, offset, expiry date) is recorded once in
 * warranty_reminders, so running the command twice sends nothing new.
 * $dryRun lists what would be sent and writes nothing.
 * RC2: with a $deadline (absolute microtime) the loop stops when it is reached;
 * 'complete' is then false and the next run continues (nothing is sent twice).
 */
function processReminders(PDO $pdo, string $today, bool $dryRun = false, ?float $deadline = null): array
{
    $offsets = reminderOffsets();
    $comparison = WARRANTY_DATE_BOUNDARY === 'inclusive' ? '>=' : '>';
    $statement = $pdo->prepare(
        "SELECT w.id, w.expires_on, p.brand, p.model
         FROM warranties w
         JOIN product_items pi ON pi.id = w.product_item_id
         JOIN products p ON p.id = pi.product_id
         WHERE w.revoked_at IS NULL AND w.transferred_at IS NULL
           AND w.expires_on {$comparison} :today AND w.expires_on <= :last
         ORDER BY w.expires_on, w.id"
    );
    $statement->execute(['today' => $today, 'last' => addCalendarDays($today, max($offsets))]);
    $result = ['date' => $today, 'offsets' => $offsets, 'considered' => 0, 'sent' => 0, 'alreadySent' => 0, 'noRecipient' => 0, 'items' => [], 'complete' => true];
    foreach ($statement->fetchAll() as $warranty) {
        if ($deadline !== null && microtime(true) >= $deadline) {
            $result['complete'] = false;
            break;
        }
        $result['considered']++;
        $daysLeft = calendarDaysBetween($today, (string) $warranty['expires_on']);
        if (WARRANTY_DATE_BOUNDARY === 'exclusive') {
            $daysLeft--; // the expiry date itself is not covered
        }
        $offset = reminderOffsetFor($daysLeft, $offsets);
        if ($offset === null) {
            continue;
        }
        $warrantyId = (int) $warranty['id'];
        $recipients = warrantyOwnerRecipient($pdo, $warrantyId);
        $item = ['warrantyId' => $warrantyId, 'expiresOn' => $warranty['expires_on'], 'daysLeft' => $daysLeft, 'offset' => $offset];
        $exists = $pdo->prepare('SELECT 1 FROM warranty_reminders WHERE warranty_id = :id AND offset_days = :offset AND expires_on = :expires');
        $exists->execute(['id' => $warrantyId, 'offset' => $offset, 'expires' => $warranty['expires_on']]);
        if ($exists->fetchColumn() !== false) {
            $result['alreadySent']++;
            continue;
        }
        if ($recipients === []) {
            $result['noRecipient']++;
            continue;
        }
        $result['items'][] = $item;
        if ($dryRun) {
            continue;
        }
        runTransaction($pdo, function () use ($pdo, $warranty, $warrantyId, $offset, $daysLeft, $today, $recipients, &$result): void {
            $record = $pdo->prepare(
                'INSERT IGNORE INTO warranty_reminders (warranty_id, offset_days, expires_on, business_date, created_at)
                 VALUES (:id, :offset, :expires, :today, UTC_TIMESTAMP())'
            );
            $record->execute(['id' => $warrantyId, 'offset' => $offset, 'expires' => $warranty['expires_on'], 'today' => $today]);
            if ($record->rowCount() !== 1) {
                $result['alreadySent']++;
                return; // a concurrent run recorded it first
            }
            $product = trim($warranty['brand'] . ' ' . $warranty['model']);
            notify($pdo, $recipients, 'warranty.expiry_reminder', 'reminder', 'reminder:' . $warrantyId . ':' . $offset . ':' . $warranty['expires_on'], 'warranty', $warrantyId, [
                'warrantyId' => $warrantyId,
                'product' => $product,
                'expiresOn' => $warranty['expires_on'],
                'daysLeft' => $daysLeft,
            ], 'warranty_expiry_reminder', [
                'warrantyId' => $warrantyId,
                'product' => $product,
                'expiresOn' => $warranty['expires_on'],
                'daysLeft' => $daysLeft,
            ]);
            $result['sent']++;
        });
    }
    return $result;
}

/** Retention clean-up (php cli/maintenance.php). Returns deleted row counts. */
function applyRetention(PDO $pdo, bool $dryRun = false): array
{
    $rules = [];
    if (notificationsEnabled($pdo)) {
        $rules['notifications'] = ['notifications', 'read_at IS NOT NULL AND created_at < UTC_TIMESTAMP() - INTERVAL ' . NOTIFICATION_RETENTION_DAYS . ' DAY'];
        $rules['email_outbox'] = ['email_outbox', "status IN ('sent', 'cancelled', 'failed') AND created_at < UTC_TIMESTAMP() - INTERVAL " . OUTBOX_RETENTION_DAYS . ' DAY'];
    }
    if (passwordRecoveryEnabled($pdo)) {
        $rules['password_reset_tokens'] = ['password_reset_tokens', 'created_at < UTC_TIMESTAMP() - INTERVAL ' . PASSWORD_RESET_RETENTION_DAYS . ' DAY'];
    }
    $counts = [];
    foreach ($rules as $name => [$table, $where]) {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $where)->fetchColumn();
        if (!$dryRun && $count > 0) {
            $pdo->exec('DELETE FROM ' . $table . ' WHERE ' . $where);
        }
        $counts[$name] = $count;
    }
    return $counts;
}
