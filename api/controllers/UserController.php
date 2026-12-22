<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/roles.php';

final class UserController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function roles(): never
    {
        requireRole('administrator');
        $statement = $this->pdo->query('SELECT id, name, description FROM roles ORDER BY name');
        sendSuccess(200, $statement->fetchAll());
    }

    public function assignRole(int $userId): never
    {
        $actor = requireRole('administrator');
        $input = readJsonBody();
        $roleId = positiveInt($input['roleId'] ?? null, 'roleId');

        runTransaction($this->pdo, function () use ($userId, $roleId, $actor): void {
            $findUser = $this->pdo->prepare('SELECT id, role_id FROM users WHERE id = :id FOR UPDATE');
            $findUser->execute(['id' => $userId]);
            $target = $findUser->fetch();
            if (!$target) {
                apiError(404, 'NOT_FOUND', 'The requested user was not found.');
            }

            $findRole = $this->pdo->prepare('SELECT id FROM roles WHERE id = :id');
            $findRole->execute(['id' => $roleId]);
            if (!$findRole->fetchColumn()) {
                validateFields([['field' => 'roleId', 'code' => 'NOT_FOUND', 'message' => 'The selected role does not exist.']]);
            }

            $update = $this->pdo->prepare('UPDATE users SET role_id = :role_id WHERE id = :id');
            $update->execute(['role_id' => $roleId, 'id' => $userId]);
            writeAudit($this->pdo, (int) $actor['id'], 'user.role_assigned', 'user', $userId);
        });

        sendSuccess(200, ['userId' => $userId, 'roleId' => $roleId]);
    }

    public function revokeRole(int $userId): never
    {
        $actor = requireRole('administrator');
        runTransaction($this->pdo, function () use ($userId, $actor): void {
            $findUser = $this->pdo->prepare(
                'SELECT u.id, u.role_id, r.name AS role
                 FROM users u LEFT JOIN roles r ON r.id = u.role_id
                 WHERE u.id = :id FOR UPDATE'
            );
            $findUser->execute(['id' => $userId]);
            $target = $findUser->fetch();
            if (!$target) {
                apiError(404, 'NOT_FOUND', 'The requested user was not found.');
            }

            if ($target['role'] === 'administrator') {
                $count = $this->pdo->query(
                    "SELECT COUNT(*) FROM users u
                     JOIN roles r ON r.id = u.role_id
                     WHERE u.is_active = 1 AND r.name = 'administrator'"
                )->fetchColumn();
                if ((int) $count <= 1) {
                    apiError(409, 'LAST_ADMINISTRATOR', 'The last active administrator role cannot be revoked.');
                }
            }

            $update = $this->pdo->prepare('UPDATE users SET role_id = NULL WHERE id = :id');
            $update->execute(['id' => $userId]);
            writeAudit($this->pdo, (int) $actor['id'], 'user.role_revoked', 'user', $userId);
        });

        sendNoContent();
    }
}