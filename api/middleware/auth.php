<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/security.php';

function requestIsHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function startApiSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_name(SESSION_NAME);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) SESSION_IDLE_TIMEOUT);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => API_BASE_PATH,
        'domain' => '',
        'secure' => requestIsHttps(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function destroyApiSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        startApiSession();
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Strict',
        ]);
    }
    session_destroy();
    unset($GLOBALS['api_current_user']);
}

function requireAuth(PDO $pdo): array
{
    startApiSession();
    $now = time();
    $startedAt = (int) ($_SESSION['auth_started_at'] ?? 0);
    $lastActivity = (int) ($_SESSION['last_activity_at'] ?? 0);
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    if ($userId < 1 || $startedAt < 1 || $lastActivity < 1 ||
        ($now - $lastActivity) > SESSION_IDLE_TIMEOUT ||
        ($now - $startedAt) > SESSION_ABSOLUTE_TIMEOUT) {
        destroyApiSession();
        apiError(401, 'UNAUTHENTICATED', 'Authentication is required or has expired.');
    }

    $statement = $pdo->prepare(
        'SELECT u.id, u.role_id, u.full_name, u.email, u.is_active, u.password_hash, r.name AS role
         FROM users u LEFT JOIN roles r ON r.id = u.role_id
         WHERE u.id = :id LIMIT 1'
    );
    $statement->execute(['id' => $userId]);
    $user = $statement->fetch();
    if (!$user || (int) $user['is_active'] !== 1) {
        destroyApiSession();
        apiError(401, 'UNAUTHENTICATED', 'Authentication is required or has expired.');
    }
    // A password, role or activation change since sign-in ends the session.
    $fingerprint = $_SESSION['auth_fingerprint'] ?? '';
    if (!is_string($fingerprint) || !hash_equals(sessionFingerprint($user), $fingerprint) || $user['role'] === null) {
        destroyApiSession();
        apiError(401, 'SESSION_REVOKED', 'Your session has ended because your account changed. Sign in again.');
    }
    unset($user['password_hash']);

    $_SESSION['last_activity_at'] = $now;
    $GLOBALS['api_current_user'] = $user;
    return $user;
}

function authenticatedUser(): array
{
    if (!isset($GLOBALS['api_current_user']) || !is_array($GLOBALS['api_current_user'])) {
        apiError(401, 'UNAUTHENTICATED', 'Authentication is required.');
    }
    return $GLOBALS['api_current_user'];
}

function requireCsrfToken(): void
{
    $expected = $_SESSION['csrf_token'] ?? null;
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($expected) || !is_string($provided) || $provided === '' ||
        !hash_equals($expected, $provided)) {
        apiError(403, 'CSRF_TOKEN_REQUIRED', 'A valid X-CSRF-Token header is required.');
    }
}