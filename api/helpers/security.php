<?php
declare(strict_types=1);

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/validation.php';

/*
 * Account security helpers: password policy, temporary passwords, session
 * fingerprints, throttling and verification links.
 *
 * Throttling counts recent rows in audit_logs, so it needs no extra table.
 * Raw passwords and QR tokens are never written to the audit log.
 */

// Used to keep failed sign-ins for unknown emails as slow as real ones.
const DUMMY_PASSWORD_HASH = '$2y$10$r4jInLo9gz2pfGWh0.eE8OC4n2UbeIeVU3g0xC7TUSmhcndIXtpOa';

const PASSWORD_MIN_LENGTH = 10;
// bcrypt ignores bytes after 72, so longer passwords would be silently truncated.
const PASSWORD_MAX_BYTES = 72;

/** Client address for rate limits and audits (forwarded only through TRUSTED_PROXIES, Phase 5D). */
function clientIp(): ?string
{
    require_once __DIR__ . '/deployment.php';
    return forwardedClientIp();
}

/** Returns validation details for a new password, or [] when it is acceptable. */
function passwordPolicyErrors(mixed $password, string $email = '', string $field = 'newPassword'): array
{
    if (!is_string($password)) {
        return [['field' => $field, 'code' => 'REQUIRED', 'message' => 'A new password is required.']];
    }
    $length = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);
    if ($length < PASSWORD_MIN_LENGTH) {
        return [['field' => $field, 'code' => 'PASSWORD_TOO_SHORT', 'message' => 'Use at least ' . PASSWORD_MIN_LENGTH . ' characters.']];
    }
    if (strlen($password) > PASSWORD_MAX_BYTES) {
        return [['field' => $field, 'code' => 'PASSWORD_TOO_LONG', 'message' => 'Use at most ' . PASSWORD_MAX_BYTES . ' bytes.']];
    }
    if (trim($password) !== $password) {
        return [['field' => $field, 'code' => 'PASSWORD_WHITESPACE', 'message' => 'The password cannot start or end with spaces.']];
    }
    $lower = strtolower($password);
    if ($email !== '' && ($lower === strtolower($email) || $lower === strtolower(strstr($email, '@', true) ?: ''))) {
        return [['field' => $field, 'code' => 'PASSWORD_MATCHES_EMAIL', 'message' => 'The password must not match the email address.']];
    }
    if (count(array_unique(str_split($password))) < 4) {
        return [['field' => $field, 'code' => 'PASSWORD_TOO_SIMPLE', 'message' => 'The password is too simple.']];
    }
    return [];
}

/** Readable one-time password for administrator-assisted recovery (no ambiguous characters). */
function generateTemporaryPassword(int $length = 16): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $max = strlen($alphabet) - 1;
    $password = '';
    for ($index = 0; $index < $length; $index++) {
        $password .= $alphabet[random_int(0, $max)];
    }
    return $password;
}

/**
 * Binds a session to the account state that grants access. A password change,
 * role change or deactivation changes the fingerprint, which ends every other
 * session for that account on its next request.
 */
function sessionFingerprint(array $userRow): string
{
    return hash('sha256', implode('|', [
        (string) ($userRow['password_hash'] ?? ''),
        (string) ($userRow['role_id'] ?? ''),
        (string) ($userRow['is_active'] ?? ''),
    ]));
}

function countRecentAudit(PDO $pdo, string $action, array $conditions, int $minutes): int
{
    $where = ['action = :action', 'occurred_at > (NOW() - INTERVAL ' . max(1, $minutes) . ' MINUTE)'];
    $params = ['action' => $action];
    foreach ($conditions as $column => $value) {
        if (!in_array($column, ['actor_user_id', 'entity_type', 'entity_id', 'ip_address'], true)) {
            throw new InvalidArgumentException('Unsupported audit condition.');
        }
        if ($value === null) {
            $where[] = $column . ' IS NULL';
        } else {
            $where[] = $column . ' = :' . $column;
            $params[$column] = $value;
        }
    }
    $statement = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE ' . implode(' AND ', $where));
    $statement->execute($params);
    return (int) $statement->fetchColumn();
}

function throttleError(string $code, string $message, int $minutes): never
{
    if (!headers_sent()) {
        header('Retry-After: ' . ($minutes * 60));
    }
    apiError(429, $code, $message, [
        ['field' => 'retryAfterSeconds', 'code' => 'RETRY_AFTER', 'message' => (string) ($minutes * 60)],
    ]);
}

/**
 * Refuses a sign-in attempt after repeated failures for the same account (since
 * its last successful sign-in) or from the same network address.
 * RC2: failures for an email address without an account are counted the same
 * way (by a hash of the address), so the answer after five failures is the
 * same whether or not the account exists: sign-in cannot reveal which
 * addresses have accounts.
 */
function assertLoginAllowed(PDO $pdo, ?int $userId, ?string $ip, string $email = ''): void
{
    $window = LOGIN_THROTTLE_WINDOW_MINUTES;
    if ($userId === null && $email !== '' && auditDetailsEnabled($pdo)) {
        $statement = $pdo->prepare(
            "SELECT COUNT(*) FROM audit_logs
             WHERE action = 'auth.login_failed' AND entity_type = 'login_email' AND entity_id IS NULL
               AND details = :details AND occurred_at > (NOW() - INTERVAL {$window} MINUTE)"
        );
        $statement->execute(['details' => loginFailureDetails($email)]);
        if ((int) $statement->fetchColumn() >= LOGIN_MAX_ACCOUNT_FAILURES) {
            throttleError('LOGIN_THROTTLED', 'Too many failed sign-in attempts. Try again later.', $window);
        }
    }
    if ($userId !== null) {
        $statement = $pdo->prepare(
            "SELECT COUNT(*) FROM audit_logs
             WHERE action = 'auth.login_failed' AND entity_type = 'user' AND entity_id = :user_id
               AND occurred_at > (NOW() - INTERVAL {$window} MINUTE)
               AND occurred_at > COALESCE(
                 (SELECT MAX(s.occurred_at) FROM audit_logs s
                  WHERE s.action = 'auth.login' AND s.entity_type = 'user' AND s.entity_id = :success_user_id),
                 '1970-01-01')"
        );
        $statement->execute(['user_id' => $userId, 'success_user_id' => $userId]);
        if ((int) $statement->fetchColumn() >= LOGIN_MAX_ACCOUNT_FAILURES) {
            throttleError('LOGIN_THROTTLED', 'Too many failed sign-in attempts. Try again later.', $window);
        }
    }
    if ($ip !== null && countRecentAudit($pdo, 'auth.login_failed', ['ip_address' => $ip], $window) >= LOGIN_MAX_IP_FAILURES) {
        throttleError('LOGIN_THROTTLED', 'Too many failed sign-in attempts. Try again later.', $window);
    }
}

function recordLoginFailure(PDO $pdo, ?int $userId, string $email = ''): void
{
    if ($userId === null && $email !== '') {
        // No account: keyed by a hash of the address (the address itself is not stored).
        writeAudit($pdo, null, 'auth.login_failed', 'login_email', null, json_decode(loginFailureDetails($email), true));
        return;
    }
    writeAudit($pdo, null, 'auth.login_failed', 'user', $userId);
}

/** The audit details that identify failures for one email address without an account. */
function loginFailureDetails(string $email): string
{
    return json_encode(['emailHash' => hash('sha256', 'login:' . strtolower(trim($email)))], JSON_UNESCAPED_SLASHES);
}

/** Limits wrong current-password attempts on profile and password changes. */
function assertReauthenticationAllowed(PDO $pdo, int $userId): void
{
    if (countRecentAudit($pdo, 'auth.reauth_failed', ['actor_user_id' => $userId], LOGIN_THROTTLE_WINDOW_MINUTES) >= LOGIN_MAX_ACCOUNT_FAILURES) {
        throttleError('LOGIN_THROTTLED', 'Too many incorrect password attempts. Try again later.', LOGIN_THROTTLE_WINDOW_MINUTES);
    }
}

/** Verifies the signed-in user's current password before a sensitive change. */
function requireCurrentPassword(PDO $pdo, int $userId, mixed $currentPassword): void
{
    assertReauthenticationAllowed($pdo, $userId);
    if (!is_string($currentPassword) || $currentPassword === '' || strlen($currentPassword) > 1024) {
        validateFields([['field' => 'currentPassword', 'code' => 'REQUIRED', 'message' => 'Enter your current password.']]);
    }
    $statement = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
    $statement->execute(['id' => $userId]);
    $hash = $statement->fetchColumn();
    if (!is_string($hash) || !password_verify($currentPassword, $hash)) {
        writeAudit($pdo, $userId, 'auth.reauth_failed', 'user', $userId);
        apiError(403, 'REAUTHENTICATION_FAILED', 'The current password is incorrect.');
    }
}

/** Printable verification link; the token is in the fragment so it is not sent to servers or logs. */
function verificationUrl(string $token): string
{
    return APP_PUBLIC_URL . '/web/?page=verify#token=' . rawurlencode($token);
}

function newQrToken(): array
{
    $token = bin2hex(random_bytes(32));
    return [$token, hash('sha256', $token)];
}

function qrPayload(string $token): array
{
    return ['opaqueToken' => $token, 'verificationUrl' => verificationUrl($token)];
}
