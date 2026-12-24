<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/schema.php';
require_once __DIR__ . '/../helpers/notifications.php';
require_once __DIR__ . '/../middleware/roles.php';

/*
 * In-app notification centre and notification preferences (Phase 5C).
 *
 * Every query is limited to the signed-in account (user_id = me). A
 * notification written for a role (audience_role) is listed only while the
 * account still has that role, so a person who changes role no longer sees
 * operational notices from the old one. Personal notices (security, a
 * customer's own records) have no audience role and are always listed.
 * Opening the linked record still goes through the normal permission checks.
 */
final class NotificationController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** GET /notifications?filter=all|unread&page&limit */
    public function index(): never
    {
        $user = $this->requireFeature();
        $pagination = paginationParams();
        $filter = enumFilter('filter', ['all', 'unread']) ?? 'all';
        [$where, $params] = $this->scope($user);
        if ($filter === 'unread') {
            $where .= ' AND read_at IS NULL';
        }
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*) FROM notifications' . $where,
            'SELECT id, category, type, entity_type, entity_id, params, created_at, read_at FROM notifications' . $where . ' ORDER BY created_at DESC, id DESC',
            $params,
            $pagination
        );
        sendSuccess(200, array_map([$this, 'present'], $rows), paginationMeta($pagination, $total) + [
            'unread' => $this->unread($user),
            'filter' => $filter,
        ]);
    }

    /** GET /notifications/unread-count */
    public function unreadCount(): never
    {
        $user = $this->requireFeature();
        sendSuccess(200, ['unread' => $this->unread($user)]);
    }

    /** POST /notifications/{id}/read */
    public function markRead(int $id): never
    {
        $user = $this->requireFeature();
        $input = readJsonBody();
        if ($input !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Send an empty JSON object.']]);
        }
        [$where, $params] = $this->scope($user);
        $find = $this->pdo->prepare('SELECT id, read_at FROM notifications' . $where . ' AND id = :id');
        bindAll($find, $params + ['id' => $id]);
        $find->execute();
        $row = $find->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'The requested notification was not found.');
        }
        $this->pdo->prepare('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE id = :id AND user_id = :user AND read_at IS NULL')
            ->execute(['id' => $id, 'user' => (int) $user['id']]);
        sendSuccess(200, ['id' => $id, 'read' => true, 'unread' => $this->unread($user)]);
    }

    /** POST /notifications/read-all */
    public function markAllRead(): never
    {
        $user = $this->requireFeature();
        $input = readJsonBody();
        if ($input !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Send an empty JSON object.']]);
        }
        [$where, $params] = $this->scope($user);
        $statement = $this->pdo->prepare('UPDATE notifications SET read_at = UTC_TIMESTAMP()' . $where . ' AND read_at IS NULL');
        bindAll($statement, $params);
        $statement->execute();
        sendSuccess(200, ['updated' => $statement->rowCount(), 'unread' => 0]);
    }

    /** GET /me/notification-preferences */
    public function preferences(): never
    {
        $user = $this->requireFeature();
        sendSuccess(200, $this->preferencePayload($user));
    }

    /** PUT /me/notification-preferences {language?, preferences: [{category, inApp?, email?}]} */
    public function updatePreferences(): never
    {
        $user = $this->requireFeature();
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['language', 'preferences']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Use language and preferences only.']]);
        }
        $offered = notificationCategoriesForRole((string) $user['role']);
        $changes = [];
        if (array_key_exists('preferences', $input)) {
            if (!is_array($input['preferences'])) {
                validateFields([['field' => 'preferences', 'code' => 'INVALID_VALUE', 'message' => 'preferences must be a list.']]);
            }
            foreach ($input['preferences'] as $index => $entry) {
                $entry = is_object($entry) ? get_object_vars($entry) : null;
                $category = $entry['category'] ?? null;
                if ($category === 'security') {
                    validateFields([['field' => 'preferences', 'code' => 'MANDATORY_NOTIFICATION', 'message' => 'Security notices cannot be turned off.']]);
                }
                if (!is_array($entry) || !is_string($category) || !isset($offered[$category]) || array_diff(array_keys($entry), ['category', 'inApp', 'email']) !== []) {
                    validateFields([['field' => 'preferences', 'code' => 'INVALID_VALUE', 'message' => 'Entry ' . $index . ' is not a notification category for your role.']]);
                }
                foreach (['inApp' => 'in_app', 'email' => 'email'] as $key => $channel) {
                    if (!array_key_exists($key, $entry)) {
                        continue;
                    }
                    if (!in_array($channel, $offered[$category], true)) {
                        validateFields([['field' => 'preferences', 'code' => 'CHANNEL_NOT_AVAILABLE', 'message' => ucfirst($category) . ' notices are not sent by ' . ($channel === 'email' ? 'email' : 'in-app') . ' for your role.']]);
                    }
                    $changes[] = [$category, $channel, boolParam($entry[$key], $key)];
                }
            }
        }
        $language = null;
        if (array_key_exists('language', $input)) {
            if (!in_array($input['language'], ['en', 'so'], true)) {
                validateFields([['field' => 'language', 'code' => 'INVALID_VALUE', 'message' => 'language must be en or so.']]);
            }
            $language = $input['language'];
        }
        runTransaction($this->pdo, function () use ($user, $changes, $language): void {
            $upsert = $this->pdo->prepare(
                'INSERT INTO notification_preferences (user_id, category, channel, enabled) VALUES (:user, :category, :channel, :enabled)
                 ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)'
            );
            foreach ($changes as [$category, $channel, $enabled]) {
                $upsert->execute(['user' => (int) $user['id'], 'category' => $category, 'channel' => $channel, 'enabled' => $enabled ? 1 : 0]);
            }
            if ($language !== null) {
                $this->pdo->prepare('UPDATE users SET preferred_language = :language WHERE id = :id')
                    ->execute(['language' => $language, 'id' => (int) $user['id']]);
            }
            if ($changes !== [] || $language !== null) {
                writeAudit($this->pdo, (int) $user['id'], 'notification_preferences.updated', 'user', (int) $user['id']);
            }
        });
        sendSuccess(200, $this->preferencePayload($user));
    }

    private function preferencePayload(array $user): array
    {
        $userId = (int) $user['id'];
        $role = (string) $user['role'];
        $categories = [];
        foreach (notificationCategoriesForRole($role) as $category => $channels) {
            $categories[] = [
                'category' => $category,
                'inApp' => notificationAllowed($this->pdo, $userId, $role, $category, 'in_app'),
                'email' => in_array('email', $channels, true) ? notificationAllowed($this->pdo, $userId, $role, $category, 'email') : null,
                'channels' => array_map(static fn (string $channel): string => $channel === 'in_app' ? 'inApp' : 'email', $channels),
            ];
        }
        $language = $this->pdo->prepare('SELECT preferred_language FROM users WHERE id = :id');
        $language->execute(['id' => $userId]);
        return [
            'language' => $language->fetchColumn() === 'so' ? 'so' : 'en',
            'categories' => $categories,
            'mandatory' => [[
                'category' => 'security',
                'inApp' => true,
                'email' => true,
                'locked' => true,
            ]],
        ];
    }

    private function requireFeature(): array
    {
        $user = requireRole('customer', 'staff', 'manager', 'administrator');
        requireSchemaFeature(notificationsEnabled($this->pdo), '006_notifications.sql', 'Notifications');
        return $user;
    }

    /** WHERE clause limiting rows to this account and its current role. */
    private function scope(array $user): array
    {
        return [
            ' WHERE user_id = :scope_user AND (audience_role IS NULL OR audience_role = :scope_role)',
            ['scope_user' => (int) $user['id'], 'scope_role' => (string) $user['role']],
        ];
    }

    private function unread(array $user): int
    {
        [$where, $params] = $this->scope($user);
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM notifications' . $where . ' AND read_at IS NULL');
        bindAll($statement, $params);
        $statement->execute();
        return (int) $statement->fetchColumn();
    }

    private function present(array $row): array
    {
        $params = $row['params'] === null ? [] : json_decode((string) $row['params'], true);
        return [
            'id' => (int) $row['id'],
            'category' => $row['category'],
            'type' => $row['type'],
            'entityType' => $row['entity_type'],
            'entityId' => $row['entity_id'] === null ? null : (int) $row['entity_id'],
            'params' => is_array($params) ? $params : [],
            'createdAt' => $row['created_at'],
            'readAt' => $row['read_at'],
            'read' => $row['read_at'] !== null,
        ];
    }
}
