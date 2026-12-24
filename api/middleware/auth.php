<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../helpers/deployment.php';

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
        'secure' => sessionCookieSecure(),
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

/**
 * True when the request brought no session cookie, or one whose session the
 * server no longer has (ended by sign-out, replaced at sign-in, or removed
 * by garbage collection): strict mode then started a new, empty session
 * under a fresh id.
 */
function apiSessionWasUnknown(): bool
{
    $presented = $_COOKIE[session_name()] ?? null;
    return !is_string($presented) || $presented === '' || !hash_equals((string) session_id(), $presented);
}

/**
 * Phase 6B final corrections: answers an unknown session without touching the
 * browser's cookie. Removes the Set-Cookie for the fresh id that
 * session_start() queued (other cookies are kept) and deletes the empty
 * session. Sending an expiring cookie here would also remove a newer, valid
 * session that the browser obtained while this request was in flight (a
 * late request from before a sign-in carries the old id).
 */
function discardUnknownApiSession(): void
{
    $prefix = 'set-cookie: ' . strtolower(session_name()) . '=';
    $kept = array_values(array_filter(
        headers_list(),
        static fn (string $header): bool => stripos($header, 'set-cookie:') === 0 && !str_starts_with(strtolower($header), $prefix)
    ));
    header_remove('Set-Cookie');
    foreach ($kept as $header) {
        header($header, false);
    }
    $_SESSION = [];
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
        if (apiSessionWasUnknown()) {
            // Nothing to end on the server: leave the browser's cookie alone.
            discardUnknownApiSession();
        } else {
            // A known session that expired: end it and clear its cookie.
            destroyApiSession();
        }
        apiError(401, 'UNAUTHENTICATED', 'Authentication is required or has expired.');
    }

    // Migration 002 adds password_change_required; older schemas read it as 0.
    $flagColumn = function_exists('passwordChangeFlagEnabled') && passwordChangeFlagEnabled($pdo)
        ? 'u.password_change_required' : '0';
    $statement = $pdo->prepare(
        'SELECT u.id, u.role_id, u.full_name, u.email, u.is_active, u.password_hash, r.name AS role,
                ' . $flagColumn . ' AS password_change_required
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
    $user['password_change_required'] = (int) $user['password_change_required'] === 1;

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

/**
 * Requests a signed-in account may still make while it must change its
 * password (after an administrator reset): read its own session, change the
 * password, and sign out. Public routes are handled before authentication.
 */
function passwordChangeAllowsRoute(string $method, string $path): bool
{
    return ($method === 'GET' && $path === '/me')
        || ($method === 'POST' && $path === '/me/password')
        || ($method === 'DELETE' && $path === '/auth/session');
}

/** Central gate: every other authenticated request is refused until the password is changed. */
function enforcePasswordChange(array $user, string $method, string $path): void
{
    if (($user['password_change_required'] ?? false) === true && !passwordChangeAllowsRoute($method, $path)) {
        apiError(403, 'PASSWORD_CHANGE_REQUIRED', 'Change your temporary password before continuing.');
    }
}
