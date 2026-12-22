<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/auth.php';

final class AuthController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function createSession(): never
    {
        startApiSession();
        $input = readJsonBody();
        $email = validEmail($input['email'] ?? null, 'email', true);
        $password = $input['password'] ?? null;
        if (!is_string($password) || $password === '' || strlen($password) > 1024) {
            apiError(422, 'VALIDATION_FAILED', 'One or more fields are invalid.', [
                ['field' => 'password', 'code' => 'INVALID_VALUE', 'message' => 'A password is required.'],
            ]);
        }

        $statement = $this->pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.password_hash, u.is_active, r.name AS role
             FROM users u LEFT JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();
        if (!$user || (int) $user['is_active'] !== 1 || !password_verify($password, $user['password_hash'])) {
            apiError(401, 'INVALID_CREDENTIALS', 'Email or password is incorrect.');
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $update = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $update->execute([
                'hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => $user['id'],
            ]);
        }

        writeAudit($this->pdo, (int) $user['id'], 'auth.login', 'user', (int) $user['id']);
        session_regenerate_id(true);
        $_SESSION = [
            'user_id' => (int) $user['id'],
            'auth_started_at' => time(),
            'last_activity_at' => time(),
            'csrf_token' => bin2hex(random_bytes(32)),
        ];

        unset($user['password_hash']);
        unset($user['is_active']);
        $user['id'] = (int) $user['id'];
        sendSuccess(200, [
            'user' => $user,
            'csrfToken' => $_SESSION['csrf_token'],
            'expiresInSeconds' => SESSION_IDLE_TIMEOUT,
            'absoluteExpiresInSeconds' => SESSION_ABSOLUTE_TIMEOUT,
        ]);
    }

    public function deleteSession(): never
    {
        $user = authenticatedUser();
        writeAudit($this->pdo, (int) $user['id'], 'auth.logout', 'user', (int) $user['id']);
        destroyApiSession();
        sendNoContent();
    }

    public function currentUser(): never
    {
        $user = authenticatedUser();
        sendSuccess(200, [
            'id' => (int) $user['id'],
            'fullName' => $user['full_name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'csrfToken' => $_SESSION['csrf_token'] ?? null,
        ]);
    }
}