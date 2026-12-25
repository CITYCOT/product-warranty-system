<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/../helpers/workflow_notifications.php';
require_once __DIR__ . '/PasswordRecoveryController.php';

/*
 * Self-service profile (finding B8).
 *
 * Email model:
 *   - users.email is the sign-in email. Changing it requires the current password.
 *   - customers.email is the customer's contact email ("contactEmail"). Staff can
 *     edit it on the customer record; it never changes how anyone signs in.
 * The account display name and the linked customer record name are kept equal.
 * Roles, activation and customer links cannot be changed here.
 */
final class ProfileController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function update(): never
    {
        $user = authenticatedUser();
        $userId = (int) $user['id'];
        $input = readJsonBody();
        $allowed = ['fullName', 'email', 'phone', 'contactEmail', 'currentPassword'];
        if (array_diff(array_keys($input), $allowed) !== [] || array_diff(array_keys($input), ['currentPassword']) === []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide fullName, email, phone or contactEmail.']]);
        }
        $customerId = customerProfileId($this->pdo, $userId);
        if ((array_key_exists('phone', $input) || array_key_exists('contactEmail', $input))
            && ($user['role'] !== 'customer' || $customerId === null)) {
            validateFields([['field' => 'phone', 'code' => 'NOT_APPLICABLE', 'message' => 'Phone and contact email belong to customer profiles.']]);
        }
        $fullName = array_key_exists('fullName', $input) ? requiredString($input, 'fullName', 160, 'fullName') : null;
        $email = array_key_exists('email', $input) ? validEmail($input['email'], 'email', true) : null;
        $phone = array_key_exists('phone', $input) ? optionalString($input, 'phone', 32, 'phone') : null;
        $contactEmail = array_key_exists('contactEmail', $input) ? validEmail($input['contactEmail'], 'contactEmail') : null;
        $emailChanges = $email !== null && $email !== strtolower((string) $user['email']);
        if ($emailChanges) {
            requireCurrentPassword($this->pdo, $userId, $input['currentPassword'] ?? null);
        }

        runTransaction($this->pdo, function () use ($input, $userId, $customerId, $fullName, $email, $emailChanges, $phone, $contactEmail): void {
            $lock = $this->pdo->prepare('SELECT id FROM users WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $userId]);
            if ($emailChanges) {
                assertEmailAvailable($this->pdo, $email, $userId);
            }
            $userFields = [];
            if ($fullName !== null) {
                $userFields['full_name'] = $fullName;
            }
            if ($emailChanges) {
                $userFields['email'] = $email;
            }
            updateColumns($this->pdo, 'users', $userId, $userFields);
            if ($emailChanges && storefrontEnabled($this->pdo)) {
                // Phase 6D: a new sign-in email must be confirmed again; open links for the old one stop working.
                $this->pdo->prepare('UPDATE users SET email_verified_at = NULL WHERE id = :id')->execute(['id' => $userId]);
                $this->pdo->prepare('UPDATE email_verification_tokens SET invalidated_at = UTC_TIMESTAMP() WHERE user_id = :id AND used_at IS NULL AND invalidated_at IS NULL')
                    ->execute(['id' => $userId]);
            }

            if ($customerId !== null) {
                $customerFields = [];
                if ($fullName !== null) {
                    $customerFields['full_name'] = $fullName;
                }
                if (array_key_exists('phone', $input)) {
                    $customerFields['phone'] = $phone;
                }
                if (array_key_exists('contactEmail', $input)) {
                    $customerFields['email'] = $contactEmail;
                }
                updateColumns($this->pdo, 'customers', $customerId, $customerFields);
            }
            writeAudit($this->pdo, $userId, 'profile.updated', 'user', $userId);
            if ($emailChanges) {
                writeAudit($this->pdo, $userId, 'profile.sign_in_email_changed', 'user', $userId);
                notifyAccountEvent($this->pdo, 'sign_in_email_changed', $userId, $userId, true);
                invalidateRecoveryTokens($this->pdo, $userId);
            }
        });

        $refreshed = $this->pdo->prepare(
            'SELECT u.id, u.full_name, u.email, r.name AS role FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.id = :id'
        );
        $refreshed->execute(['id' => $userId]);
        $profile = userProfile($this->pdo, $refreshed->fetch());
        $profile['csrfToken'] = $_SESSION['csrf_token'] ?? null;
        sendSuccess(200, $profile);
    }

    public function changePassword(): never
    {
        $user = authenticatedUser();
        $userId = (int) $user['id'];
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['currentPassword', 'newPassword']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide currentPassword and newPassword only.']]);
        }
        $errors = passwordPolicyErrors($input['newPassword'] ?? null, (string) $user['email']);
        if ($errors !== []) {
            validateFields($errors);
        }
        requireCurrentPassword($this->pdo, $userId, $input['currentPassword'] ?? null);
        $newPassword = (string) $input['newPassword'];
        if (hash_equals((string) $input['currentPassword'], $newPassword)) {
            validateFields([['field' => 'newPassword', 'code' => 'PASSWORD_UNCHANGED', 'message' => 'Choose a password different from the current one.']]);
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $flag = passwordChangeFlagEnabled($this->pdo) ? ', password_change_required = 0' : '';
        $row = runTransaction($this->pdo, function () use ($userId, $hash, $flag): array {
            $update = $this->pdo->prepare('UPDATE users SET password_hash = :hash' . $flag . ' WHERE id = :id');
            $update->execute(['hash' => $hash, 'id' => $userId]);
            writeAudit($this->pdo, $userId, 'auth.password_changed', 'user', $userId);
            invalidateRecoveryTokens($this->pdo, $userId);
            notifyPasswordChanged($this->pdo, $userId, 'profile', '', '');
            $find = $this->pdo->prepare('SELECT password_hash, role_id, is_active FROM users WHERE id = :id');
            $find->execute(['id' => $userId]);
            return $find->fetch();
        });
        // Keep this session (with a new ID); every other session for the account ends.
        session_regenerate_id(true);
        $_SESSION['auth_fingerprint'] = sessionFingerprint($row);
        sendSuccess(200, ['passwordChanged' => true, 'otherSessionsEnded' => true]);
    }
}

function assertEmailAvailable(PDO $pdo, string $email, ?int $exceptUserId = null): void
{
    $statement = $pdo->prepare('SELECT id FROM users WHERE email = :email' . ($exceptUserId !== null ? ' AND id <> :id' : '') . ' LIMIT 1');
    $params = ['email' => $email];
    if ($exceptUserId !== null) {
        $params['id'] = $exceptUserId;
    }
    $statement->execute($params);
    if ($statement->fetchColumn() !== false) {
        apiError(409, 'EMAIL_IN_USE', 'Another account already uses this sign-in email.');
    }
}

/** Updates whitelisted columns of one row; column names come from code, never input. */
function updateColumns(PDO $pdo, string $table, int $id, array $fields): void
{
    if ($fields === []) {
        return;
    }
    $allowed = [
        'users' => ['full_name', 'email', 'is_active'],
        'customers' => ['full_name', 'phone', 'email', 'user_id'],
    ];
    $assignments = [];
    foreach (array_keys($fields) as $column) {
        if (!in_array($column, $allowed[$table] ?? [], true)) {
            throw new InvalidArgumentException('Unsupported column.');
        }
        $assignments[] = $column . ' = :' . $column;
    }
    $statement = $pdo->prepare('UPDATE ' . $table . ' SET ' . implode(', ', $assignments) . ' WHERE id = :id');
    $statement->execute($fields + ['id' => $id]);
}
