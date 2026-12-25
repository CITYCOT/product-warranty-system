<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../middleware/roles.php';

final class AuthController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function createSession(): never
    {
        startApiSession();
        // RC2: JSON only, so a cross-site form (enctype text/plain) cannot sign a visitor in to
        // another account (login CSRF); the other public endpoints already require this.
        requireJsonContentType();
        $input = readJsonBody();
        $email = validEmail($input['email'] ?? null, 'email', true);
        $password = $input['password'] ?? null;
        if (!is_string($password) || $password === '' || strlen($password) > 1024) {
            apiError(422, 'VALIDATION_FAILED', 'One or more fields are invalid.', [
                ['field' => 'password', 'code' => 'INVALID_VALUE', 'message' => 'A password is required.'],
            ]);
        }

        $statement = $this->pdo->prepare(
            'SELECT u.id, u.role_id, u.full_name, u.email, u.password_hash, u.is_active, r.name AS role
             FROM users u LEFT JOIN roles r ON r.id = u.role_id
             WHERE u.email = :email LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        // Throttle before checking the password so guessing stops early.
        assertLoginAllowed($this->pdo, $user ? (int) $user['id'] : null, clientIp(), $email);
        $passwordValid = password_verify($password, $user ? $user['password_hash'] : DUMMY_PASSWORD_HASH);
        if (!$user || !$passwordValid || (int) $user['is_active'] !== 1) {
            recordLoginFailure($this->pdo, $user ? (int) $user['id'] : null, $email);
            apiError(401, 'INVALID_CREDENTIALS', 'Email or password is incorrect.');
        }
        if ($user['role'] === null) {
            // Correct credentials, but no role grants any access.
            writeAudit($this->pdo, (int) $user['id'], 'auth.login_rejected_no_role', 'user', (int) $user['id']);
            apiError(403, 'ACCOUNT_ROLE_REQUIRED', 'This account has no assigned role. Contact your system administrator.');
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $user['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $update = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $update->execute(['hash' => $user['password_hash'], 'id' => $user['id']]);
        }

        writeAudit($this->pdo, (int) $user['id'], 'auth.login', 'user', (int) $user['id']);
        session_regenerate_id(true);
        $_SESSION = [
            'user_id' => (int) $user['id'],
            'auth_started_at' => time(),
            'last_activity_at' => time(),
            'csrf_token' => bin2hex(random_bytes(32)),
            'auth_fingerprint' => sessionFingerprint($user),
        ];

        $profile = userProfile($this->pdo, $user);
        // full_name is kept for clients written against the Lab 05 response.
        $profile['full_name'] = $profile['fullName'];
        sendSuccess(200, [
            'user' => $profile,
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
        $profile = userProfile($this->pdo, authenticatedUser());
        $profile['csrfToken'] = $_SESSION['csrf_token'] ?? null;
        sendSuccess(200, $profile);
    }
}

/**
 * Account profile shared by sign-in, GET /me and PATCH /me. Customers also get
 * their linked customer record (customerId, phone, contactEmail).
 */
function userProfile(PDO $pdo, array $user): array
{
    $userId = (int) $user['id'];
    $flagColumn = passwordChangeFlagEnabled($pdo) ? 'u.password_change_required' : '0';
    $verifiedColumn = storefrontEnabled($pdo) ? 'u.email_verified_at' : 'NULL';
    $statement = $pdo->prepare(
        'SELECT u.full_name, u.email, u.created_at, ' . $flagColumn . ' AS password_change_required, ' . $verifiedColumn . ' AS email_verified_at,
                c.id AS customer_id, c.phone, c.email AS contact_email
         FROM users u LEFT JOIN customers c ON c.user_id = u.id
         WHERE u.id = :id'
    );
    $statement->execute(['id' => $userId]);
    $row = $statement->fetch() ?: [];
    $profile = [
        'id' => $userId,
        'fullName' => $row['full_name'] ?? $user['full_name'],
        'email' => $row['email'] ?? $user['email'],
        'role' => $user['role'],
        'customerId' => null,
        'passwordChangeRequired' => (int) ($row['password_change_required'] ?? 0) === 1,
        'createdAt' => $row['created_at'] ?? null,
    ];
    if ($user['role'] === 'customer' && isset($row['customer_id'])) {
        $profile['customerId'] = (int) $row['customer_id'];
        $profile['phone'] = $row['phone'];
        $profile['contactEmail'] = $row['contact_email'];
    }
    if ($user['role'] === 'customer' && storefrontEnabled($pdo)) {
        // Phase 6D: checkout and purchase linking need a confirmed email address.
        $profile['emailVerified'] = ($row['email_verified_at'] ?? null) !== null;
    }
    return $profile;
}
