<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../helpers/schema.php';
require_once __DIR__ . '/../helpers/mailer.php';
require_once __DIR__ . '/../helpers/email_templates.php';
require_once __DIR__ . '/../helpers/notifications.php';

/*
 * Self-service password recovery (Phase 5C).
 *
 *   POST /auth/password-recovery      {email, language}  -> 202, always the same
 *   POST /auth/password-reset/verify  {token}            -> 200 or 410
 *   POST /auth/password-reset         {token, newPassword} -> 200 or 410/422
 *
 * Security controls
 *  - No account enumeration: the request answers 202 with the same body for
 *    known, unknown, inactive and rate-limited accounts, and the response is
 *    sent before any email work starts, so its timing does not depend on the
 *    account either.
 *  - Rate limits: per network address (429, which says nothing about the
 *    account) and per account (silently no further email).
 *  - Tokens: 32 random bytes (random_bytes), base64url in the link; only the
 *    SHA-256 hash is stored. Single use, expire after PASSWORD_RESET_TTL_MINUTES,
 *    and a new request invalidates older links. Consumption is atomic (row
 *    lock + conditional update), so two simultaneous resets cannot both win.
 *  - The link is built from APP_PUBLIC_URL only (never the Host header) and
 *    carries the token in the URL fragment, which browsers never send to
 *    servers, logs or Referer headers; the page removes it from the address
 *    bar and history at once. Production requires an https APP_PUBLIC_URL.
 *  - The recovery email is sent immediately and is not kept in the outbox, so
 *    no usable link is ever stored. A delivery failure invalidates the token.
 *  - After a reset: new password hash (every existing session ends through the
 *    session fingerprint), temporary-password flag cleared, all outstanding
 *    links invalidated, a security notice and email, an audit event without
 *    secrets. The person is not signed in; they sign in normally.
 */
final class PasswordRecoveryController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function request(): never
    {
        requireJsonContentType();
        requireSchemaFeature(passwordRecoveryEnabled($this->pdo), '005_password_recovery.sql', 'Password recovery');
        $configError = mailConfigurationError();
        if ($configError !== null) {
            error_log('[Dammaanad API ' . requestId() . '] Password recovery unavailable: ' . $configError);
            apiError(503, 'RECOVERY_UNAVAILABLE', 'Password recovery is not available right now. Contact your system administrator.');
        }
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['email', 'language']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide email and, optionally, language.']]);
        }
        $email = validEmail($input['email'] ?? null, 'email', true);
        $language = ($input['language'] ?? 'en') === 'so' ? 'so' : 'en';
        $ip = clientIp();
        if ($ip !== null && countRecentAudit($this->pdo, 'auth.recovery_requested', ['ip_address' => $ip], RECOVERY_WINDOW_MINUTES) >= RECOVERY_MAX_PER_IP) {
            throttleError('RECOVERY_THROTTLED', 'Too many password recovery requests from this network. Try again later.', RECOVERY_WINDOW_MINUTES);
        }

        $statement = $this->pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.is_active, r.name AS role
             FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.email = :email LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch() ?: null;
        $eligible = $user !== null && (int) $user['is_active'] === 1 && $user['role'] !== null;
        $userId = $eligible ? (int) $user['id'] : null;
        $withinAccountLimit = $userId !== null
            && countRecentAudit($this->pdo, 'auth.recovery_requested', ['entity_type' => 'user', 'entity_id' => $userId], RECOVERY_WINDOW_MINUTES) < RECOVERY_MAX_PER_ACCOUNT;
        writeAudit($this->pdo, null, 'auth.recovery_requested', 'user', $userId);

        // Same answer in every case; the email (if any) is sent after it.
        finishResponse(202, ['data' => [
            'accepted' => true,
            'message' => 'If an account uses this email address, a password reset link has been sent to it. The link expires in ' . PASSWORD_RESET_TTL_MINUTES . ' minutes.',
            'expiresInMinutes' => PASSWORD_RESET_TTL_MINUTES,
        ]]);

        if ($userId !== null && $withinAccountLimit) {
            $this->issueAndSend($user, $language, $ip);
        }
        exit;
    }

    public function verify(): never
    {
        requireJsonContentType();
        requireSchemaFeature(passwordRecoveryEnabled($this->pdo), '005_password_recovery.sql', 'Password recovery');
        $this->assertResetAllowed();
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['token']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide token only.']]);
        }
        $row = $this->findUsableToken($input['token'] ?? null, false);
        if ($row === null) {
            $this->invalidLink();
        }
        sendSuccess(200, [
            'valid' => true,
            'email' => maskEmail((string) $row['email']),
            'expiresAt' => str_replace(' ', 'T', (string) $row['expires_at']) . 'Z',
        ]);
    }

    public function reset(): never
    {
        requireJsonContentType();
        requireSchemaFeature(passwordRecoveryEnabled($this->pdo), '005_password_recovery.sql', 'Password recovery');
        $this->assertResetAllowed();
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['token', 'newPassword']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide token and newPassword only.']]);
        }
        $newPassword = $input['newPassword'] ?? null;
        $token = $input['token'] ?? null;

        $result = null;
        try {
            $result = runTransaction($this->pdo, function () use ($token, $newPassword): array {
                $row = $this->findUsableToken($token, true);
                if ($row === null) {
                    throw new ApiException(410, 'RESET_LINK_INVALID', 'invalid');
                }
                $userId = (int) $row['user_id'];
                $errors = passwordPolicyErrors($newPassword, (string) $row['email']);
                if ($errors !== []) {
                    validateFields($errors);
                }
                if (password_verify((string) $newPassword, (string) $row['password_hash'])) {
                    validateFields([['field' => 'newPassword', 'code' => 'PASSWORD_UNCHANGED', 'message' => 'Choose a password different from the current one.']]);
                }
                $flag = passwordChangeFlagEnabled($this->pdo) ? ', password_change_required = 0' : '';
                $this->pdo->prepare('UPDATE users SET password_hash = :hash' . $flag . ' WHERE id = :id')
                    ->execute(['hash' => password_hash((string) $newPassword, PASSWORD_DEFAULT), 'id' => $userId]);
                $consume = $this->pdo->prepare('UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE id = :id AND used_at IS NULL AND invalidated_at IS NULL');
                $consume->execute(['id' => (int) $row['token_id']]);
                if ($consume->rowCount() !== 1) {
                    throw new ApiException(410, 'RESET_LINK_INVALID', 'invalid');
                }
                invalidateRecoveryTokens($this->pdo, $userId);
                writeAudit($this->pdo, $userId, 'auth.password_recovered', 'user', $userId, ['method' => 'recovery_link']);
                notifyPasswordChanged($this->pdo, $userId, 'recovery', (string) $row['full_name'], (string) $row['role']);
                return ['userId' => $userId];
            });
        } catch (ApiException $exception) {
            if ($exception->errorCode === 'RESET_LINK_INVALID') {
                $this->invalidLink();
            }
            throw $exception;
        }
        sendSuccess(200, [
            'passwordReset' => true,
            'signInRequired' => true,
            'otherSessionsEnded' => true,
        ]);
    }

    /** Creates the token and sends the email; runs after the response was sent. */
    private function issueAndSend(array $user, string $language, ?string $ip): void
    {
        $userId = (int) $user['id'];
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $hash = hash('sha256', $token);
        try {
            $tokenId = runTransaction($this->pdo, function () use ($userId, $hash, $ip): int {
                invalidateRecoveryTokens($this->pdo, $userId);
                $this->pdo->prepare(
                    'INSERT INTO password_reset_tokens (user_id, token_hash, created_at, expires_at, requested_ip)
                     VALUES (:user, :hash, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL :minutes MINUTE, :ip)'
                )->execute(['user' => $userId, 'hash' => $hash, 'minutes' => PASSWORD_RESET_TTL_MINUTES, 'ip' => $ip]);
                return (int) $this->pdo->lastInsertId();
            });
            $link = APP_PUBLIC_URL . '/web/?page=reset-password#token=' . $token;
            $rendered = renderEmail('password_recovery', $language, [
                'name' => $user['full_name'],
                'link' => $link,
                'minutes' => PASSWORD_RESET_TTL_MINUTES,
            ]);
            $status = 'sent';
            $error = null;
            $messageId = mailMessageId('recovery-' . $tokenId);
            try {
                deliverMail(new MailMessage((string) $user['email'], (string) $user['full_name'], $rendered['subject'], $rendered['html'], $rendered['text'], $messageId, $language));
            } catch (MailDeliveryException $exception) {
                $status = 'failed';
                $error = safeMailError($exception->getMessage());
                $this->pdo->prepare('UPDATE password_reset_tokens SET invalidated_at = UTC_TIMESTAMP() WHERE id = :id AND used_at IS NULL')
                    ->execute(['id' => $tokenId]);
                writeAudit($this->pdo, null, 'auth.recovery_delivery_failed', 'user', $userId);
                error_log('[Dammaanad API ' . requestId() . '] Recovery email not delivered: ' . $error);
            }
            unset($token, $link, $rendered);
            if (notificationsEnabled($this->pdo)) {
                // Delivery record only: no body, so no usable link is stored.
                $this->pdo->prepare(
                    'INSERT IGNORE INTO email_outbox (event_key, user_id, recipient_email, template, language, subject, body_html, body_text, status, attempts, last_error, message_id, created_at, sent_at)
                     VALUES (:event_key, :user, :email, \'password_recovery\', :language, :subject, NULL, NULL, :status, 1, :error, :message_id, UTC_TIMESTAMP(), ' . ($status === 'sent' ? 'UTC_TIMESTAMP()' : 'NULL') . ')'
                )->execute([
                    'event_key' => 'recovery:' . $tokenId,
                    'user' => $userId,
                    'email' => $user['email'],
                    'language' => $language,
                    'subject' => $language === 'so' ? 'Dib u deji furaha sirta Dammaanad' : 'Reset your Dammaanad password',
                    'status' => $status,
                    'error' => $error,
                    'message_id' => $messageId,
                ]);
            }
        } catch (Throwable $exception) {
            error_log('[Dammaanad API ' . requestId() . '] Recovery processing failed: ' . get_class($exception));
        }
    }

    /** Valid, unused, unexpired token joined to an active account with a role, or null. */
    private function findUsableToken(mixed $token, bool $lock): ?array
    {
        if (!is_string($token) || preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) !== 1) {
            return null;
        }
        $statement = $this->pdo->prepare(
            'SELECT t.id AS token_id, t.user_id, t.expires_at, u.email, u.full_name, u.password_hash, r.name AS role
             FROM password_reset_tokens t
             JOIN users u ON u.id = t.user_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE t.token_hash = :hash AND t.used_at IS NULL AND t.invalidated_at IS NULL
               AND t.expires_at > UTC_TIMESTAMP() AND u.is_active = 1 AND r.name IS NOT NULL
             LIMIT 1' . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->execute(['hash' => hash('sha256', $token)]);
        $row = $statement->fetch();
        return $row ?: null;
    }

    private function assertResetAllowed(): void
    {
        $ip = clientIp();
        if ($ip !== null && countRecentAudit($this->pdo, 'auth.reset_failed', ['ip_address' => $ip], LOGIN_THROTTLE_WINDOW_MINUTES) >= RESET_MAX_IP_FAILURES) {
            throttleError('RESET_THROTTLED', 'Too many invalid reset attempts from this network. Try again later.', LOGIN_THROTTLE_WINDOW_MINUTES);
        }
    }

    /** One answer for unknown, expired, used and invalidated links. */
    private function invalidLink(): never
    {
        writeAudit($this->pdo, null, 'auth.reset_failed', 'user', null);
        apiError(410, 'RESET_LINK_INVALID', 'This password reset link is invalid, has already been used or has expired. Request a new link.');
    }
}

/** Ends every outstanding recovery link of an account (after any password change). */
function invalidateRecoveryTokens(PDO $pdo, int $userId): void
{
    if (!passwordRecoveryEnabled($pdo)) {
        return;
    }
    $pdo->prepare('UPDATE password_reset_tokens SET invalidated_at = UTC_TIMESTAMP() WHERE user_id = :user AND used_at IS NULL AND invalidated_at IS NULL')
        ->execute(['user' => $userId]);
}

/**
 * Security notice (in-app and email, mandatory) to the account holder, and an
 * account notice to the other administrators. $method: recovery, profile or
 * admin_reset. Called inside the password-change transaction.
 */
function notifyPasswordChanged(PDO $pdo, int $userId, string $method, string $fullName, string $role, ?int $actorId = null): void
{
    $changedAt = gmdate('Y-m-d H:i:s');
    $eventKey = 'password:' . $userId . ':' . $method . ':' . bin2hex(random_bytes(6));
    notify($pdo, personalRecipient($userId), 'security.password_changed', 'security', $eventKey, 'user', $userId, [
        'method' => $method,
        'changedAt' => $changedAt,
    ], 'password_changed', ['method' => $method, 'changedAt' => $changedAt]);
    if ($method !== 'profile') {
        notify($pdo, usersWithRole($pdo, 'administrator', $actorId ?? $userId), 'account.password_' . ($method === 'recovery' ? 'recovered' : 'reset'), 'account', $eventKey . ':admins', 'user', $userId, [
            'userId' => $userId,
            'name' => $fullName,
            'role' => $role,
        ]);
    }
}

/** "a***@example.test": enough to recognise the account, not enough to harvest addresses. */
function maskEmail(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $first = mb_substr($local, 0, 1);
    return $first . str_repeat('*', max(3, min(8, mb_strlen($local) - 1))) . '@' . $domain;
}

/** Public endpoints accept JSON only, so a cross-site form cannot post to them. */
function requireJsonContentType(): void
{
    $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/json') {
        apiError(415, 'UNSUPPORTED_MEDIA_TYPE', 'Send the request body as application/json.');
    }
}

/**
 * Sends a complete JSON response and closes the connection, then lets the
 * script continue (work that must not change the response or its timing).
 */
function finishResponse(int $status, array $payload): void
{
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    ignore_user_abort(true);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Content-Length: ' . strlen((string) $body));
    header('Connection: close');
    echo $body;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}
