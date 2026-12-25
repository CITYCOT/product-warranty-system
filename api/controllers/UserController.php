<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/business_rules.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/../helpers/workflow_notifications.php';
require_once __DIR__ . '/ProfileController.php';

/*
 * Administrator account management. Password hashes are never selected for
 * output. Session invalidation is automatic: sessions are bound to a
 * fingerprint of the password hash, role and activation state (requireAuth).
 */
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

    public function index(): never
    {
        requireRole('administrator');
        $pagination = paginationParams();
        $filters = [];
        $params = [];
        $search = searchTerm();
        if ($search !== null) {
            $filters[] = '(u.full_name LIKE :name_q OR u.email LIKE :email_q)';
            $params['name_q'] = likePattern($search);
            $params['email_q'] = likePattern($search);
        }
        if (isset($_GET['role']) && $_GET['role'] !== '') {
            $role = (string) $_GET['role'];
            if ($role === 'none') {
                $filters[] = 'u.role_id IS NULL';
            } else {
                $filters[] = 'r.name = :role';
                $params['role'] = enumFilter('role', ['administrator', 'manager', 'staff', 'customer']);
            }
        }
        $status = enumFilter('status', ['active', 'inactive']);
        if ($status !== null) {
            $filters[] = 'u.is_active = :is_active';
            $params['is_active'] = $status === 'active' ? 1 : 0;
        }
        $where = $filters === [] ? '' : ' WHERE ' . implode(' AND ', $filters);
        $from = ' FROM users u LEFT JOIN roles r ON r.id = u.role_id LEFT JOIN customers c ON c.user_id = u.id';
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*)' . $from . $where,
            'SELECT ' . $this->columns() . $from . $where . ' ORDER BY u.id DESC',
            $params,
            $pagination
        );
        sendSuccess(200, array_map([$this, 'present'], $rows), paginationMeta($pagination, $total));
    }

    public function show(int $userId, int $status = 200, array $extra = []): never
    {
        requireRole('administrator');
        sendSuccess($status, $this->present($this->find($userId)) + $extra);
    }

    public function create(): never
    {
        $actor = requireRole('administrator');
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['fullName', 'email', 'roleId', 'customerId']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Use fullName, email, roleId and customerId.']]);
        }
        $email = validEmail($input['email'] ?? null, 'email', true);
        $roleId = positiveInt($input['roleId'] ?? null, 'roleId');
        $customerId = optionalPositiveInt($input['customerId'] ?? null, 'customerId');
        $fullName = array_key_exists('fullName', $input) ? requiredString($input, 'fullName', 160, 'fullName') : null;
        $temporaryPassword = generateTemporaryPassword();
        $hash = password_hash($temporaryPassword, PASSWORD_DEFAULT);
        $flagEnabled = passwordChangeFlagEnabled($this->pdo);

        $id = runTransaction($this->pdo, function () use ($actor, $email, $roleId, $customerId, $fullName, $hash, $flagEnabled): int {
            $roleName = $this->roleName($roleId);
            if ($roleName === 'customer' && $customerId === null) {
                validateFields([['field' => 'customerId', 'code' => 'REQUIRED', 'message' => 'Customer accounts must be linked to a customer record.']]);
            }
            if ($roleName !== 'customer' && $customerId !== null) {
                validateFields([['field' => 'customerId', 'code' => 'NOT_APPLICABLE', 'message' => 'Only customer accounts can be linked to a customer record.']]);
            }
            $customer = $customerId !== null ? $this->lockLinkableCustomer($customerId, null) : null;
            $name = $fullName ?? ($customer['full_name'] ?? null);
            if ($name === null) {
                validateFields([['field' => 'fullName', 'code' => 'REQUIRED', 'message' => 'fullName is required.']]);
            }
            assertEmailAvailable($this->pdo, $email);
            $statement = $this->pdo->prepare(
                'INSERT INTO users (role_id, full_name, email, password_hash, is_active' . ($flagEnabled ? ', password_change_required' : '') . ')
                 VALUES (:role_id, :full_name, :email, :hash, 1' . ($flagEnabled ? ', 1' : '') . ')'
            );
            $statement->execute(['role_id' => $roleId, 'full_name' => $name, 'email' => $email, 'hash' => $hash]);
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $actor['id'], 'user.created', 'user', $id);
            notifyAccountEvent($this->pdo, 'user_created', $id, (int) $actor['id']);
            if ($customer !== null) {
                // The account name and the customer record name stay the same.
                updateColumns($this->pdo, 'customers', $customerId, ['user_id' => $id, 'full_name' => $name]);
                writeAudit($this->pdo, (int) $actor['id'], 'customer.account_linked', 'customer', $customerId);
            }
            return $id;
        });

        // The temporary password is returned once and never stored in plain text.
        $this->show($id, 201, [
            'temporaryPassword' => $temporaryPassword,
            'temporaryPasswordNotice' => 'Give this password to the account holder privately. It is not shown again.',
        ]);
    }

    public function update(int $userId): never
    {
        $actor = requireRole('administrator');
        $input = readJsonBody();
        if ($input === [] || array_diff(array_keys($input), ['fullName', 'email', 'isActive', 'customerId']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Use fullName, email, isActive or customerId. Change roles with /users/{id}/role.']]);
        }
        $fullName = array_key_exists('fullName', $input) ? requiredString($input, 'fullName', 160, 'fullName') : null;
        $email = array_key_exists('email', $input) ? validEmail($input['email'], 'email', true) : null;
        $isActive = array_key_exists('isActive', $input) ? boolParam($input['isActive'], 'isActive') : null;
        $linkChange = array_key_exists('customerId', $input);
        $customerId = $linkChange ? optionalPositiveInt($input['customerId'], 'customerId') : null;
        if ($isActive === false && $userId === (int) $actor['id']) {
            apiError(409, 'CANNOT_DEACTIVATE_SELF', 'You cannot deactivate your own account.');
        }

        runTransaction($this->pdo, function () use ($actor, $userId, $fullName, $email, $isActive, $linkChange, $customerId): void {
            if ($isActive === false) {
                // Locks the administrator set before the target row (same order as role changes).
                assertAdministratorRemains($this->pdo, $userId);
            }
            $target = $this->lockUser($userId);
            $actorId = (int) $actor['id'];
            $fields = [];
            if ($fullName !== null) {
                $fields['full_name'] = $fullName;
            }
            if ($email !== null && $email !== strtolower((string) $target['email'])) {
                assertEmailAvailable($this->pdo, $email, $userId);
                $fields['email'] = $email;
            }
            if ($isActive !== null && (int) $target['is_active'] !== ($isActive ? 1 : 0)) {
                $fields['is_active'] = $isActive ? 1 : 0;
            }
            updateColumns($this->pdo, 'users', $userId, $fields);

            $currentCustomerId = $this->lockedCustomerLink($userId);
            if ($linkChange && $customerId !== $currentCustomerId) {
                if ($customerId !== null && $target['role'] !== 'customer') {
                    validateFields([['field' => 'customerId', 'code' => 'NOT_APPLICABLE', 'message' => 'Only customer accounts can be linked to a customer record.']]);
                }
                if ($customerId === null && $target['role'] === 'customer') {
                    validateFields([['field' => 'customerId', 'code' => 'CUSTOMER_LINK_REQUIRED', 'message' => 'A customer account must stay linked to a customer record. Link a different record or remove the customer role first.']]);
                }
                if ($currentCustomerId !== null) {
                    updateColumns($this->pdo, 'customers', $currentCustomerId, ['user_id' => null]);
                    writeAudit($this->pdo, $actorId, 'customer.account_unlinked', 'customer', $currentCustomerId);
                }
                if ($customerId !== null) {
                    $this->lockLinkableCustomer($customerId, $userId);
                    updateColumns($this->pdo, 'customers', $customerId, ['user_id' => $userId, 'full_name' => $fullName ?? $target['full_name']]);
                    writeAudit($this->pdo, $actorId, 'customer.account_linked', 'customer', $customerId);
                }
                $currentCustomerId = $customerId;
            }
            if ($fullName !== null && $currentCustomerId !== null) {
                updateColumns($this->pdo, 'customers', $currentCustomerId, ['full_name' => $fullName]);
            }
            if (isset($fields['is_active'])) {
                writeAudit($this->pdo, $actorId, $isActive ? 'user.activated' : 'user.deactivated', 'user', $userId);
                notifyAccountEvent($this->pdo, $isActive ? 'reactivated' : 'deactivated', $userId, $actorId);
            }
            if (isset($fields['full_name']) || isset($fields['email'])) {
                writeAudit($this->pdo, $actorId, 'user.updated', 'user', $userId);
            }
            if (isset($fields['email'])) {
                // A new sign-in email is a security-relevant change for the account holder.
                notifyAccountEvent($this->pdo, 'sign_in_email_changed', $userId, $actorId, true);
                invalidateRecoveryTokens($this->pdo, $userId);
                if (storefrontEnabled($this->pdo)) {
                    // RC2: as in ProfileController, the new address must be confirmed by its owner
                    // (checkout and purchase linking rely on it); open links for the old one stop working.
                    $this->pdo->prepare('UPDATE users SET email_verified_at = NULL WHERE id = :id')->execute(['id' => $userId]);
                    $this->pdo->prepare('UPDATE email_verification_tokens SET invalidated_at = UTC_TIMESTAMP() WHERE user_id = :id AND used_at IS NULL AND invalidated_at IS NULL')
                        ->execute(['id' => $userId]);
                }
            }
        });
        $this->show($userId);
    }

    public function resetPassword(int $userId): never
    {
        $actor = requireRole('administrator');
        $input = readJsonBody();
        if ($input !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Password reset accepts an empty JSON object.']]);
        }
        if ($userId === (int) $actor['id']) {
            apiError(409, 'SELF_RESET_NOT_ALLOWED', 'Change your own password from your profile.');
        }
        $temporaryPassword = generateTemporaryPassword();
        $hash = password_hash($temporaryPassword, PASSWORD_DEFAULT);
        $flagEnabled = passwordChangeFlagEnabled($this->pdo);
        runTransaction($this->pdo, function () use ($actor, $userId, $hash, $flagEnabled): void {
            $this->lockUser($userId);
            // A new hash changes the session fingerprint, so existing sessions end.
            $statement = $this->pdo->prepare(
                'UPDATE users SET password_hash = :hash' . ($flagEnabled ? ', password_change_required = 1' : '') . ' WHERE id = :id'
            );
            $statement->execute(['hash' => $hash, 'id' => $userId]);
            writeAudit($this->pdo, (int) $actor['id'], 'user.password_reset', 'user', $userId);
            invalidateRecoveryTokens($this->pdo, $userId);
            $target = $this->pdo->prepare('SELECT u.full_name, r.name AS role FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.id = :id');
            $target->execute(['id' => $userId]);
            $row = $target->fetch() ?: ['full_name' => '', 'role' => ''];
            notifyPasswordChanged($this->pdo, $userId, 'admin_reset', (string) $row['full_name'], (string) $row['role'], (int) $actor['id']);
        });
        sendSuccess(200, [
            'userId' => $userId,
            'temporaryPassword' => $temporaryPassword,
            'passwordChangeRequired' => $flagEnabled,
            'sessionsEnded' => true,
            'temporaryPasswordNotice' => 'Give this password to the account holder privately. It is not shown again.',
        ]);
    }

    public function assignRole(int $userId): never
    {
        $actor = requireRole('administrator');
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['roleId', 'customerId']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Use roleId and, for the customer role, customerId.']]);
        }
        $roleId = positiveInt($input['roleId'] ?? null, 'roleId');
        $customerId = optionalPositiveInt($input['customerId'] ?? null, 'customerId');

        $linkedCustomerId = runTransaction($this->pdo, function () use ($userId, $roleId, $customerId, $actor): ?int {
            $roleName = $this->roleName($roleId);
            // Lock the administrator set before the target row (same order as revokeRole).
            if ($roleName !== 'administrator') {
                assertAdministratorRemains($this->pdo, $userId);
            }
            $target = $this->lockUser($userId);
            $currentCustomerId = $this->lockedCustomerLink($userId);
            $actorId = (int) $actor['id'];

            // Customer accounts always have exactly one customer record; other roles never have one.
            if ($roleName === 'customer') {
                if ($currentCustomerId === null && $customerId === null) {
                    validateFields([['field' => 'customerId', 'code' => 'CUSTOMER_LINK_REQUIRED', 'message' => 'Choose the customer record this account belongs to.']]);
                }
                if ($currentCustomerId !== null && $customerId !== null && $customerId !== $currentCustomerId) {
                    apiError(409, 'CUSTOMER_LINK_CONFLICT', 'This account is already linked to a different customer record. Change the link first.');
                }
                if ($currentCustomerId === null) {
                    $this->lockLinkableCustomer((int) $customerId, $userId);
                    updateColumns($this->pdo, 'customers', (int) $customerId, ['user_id' => $userId, 'full_name' => $target['full_name']]);
                    writeAudit($this->pdo, $actorId, 'customer.account_linked', 'customer', (int) $customerId);
                    $currentCustomerId = $customerId;
                }
            } else {
                if ($customerId !== null) {
                    validateFields([['field' => 'customerId', 'code' => 'NOT_APPLICABLE', 'message' => 'Only customer accounts can be linked to a customer record.']]);
                }
                if ($currentCustomerId !== null) {
                    apiError(409, 'CUSTOMER_LINK_CONFLICT', 'This account is linked to a customer record. Unlink it before giving the account a staff role.');
                }
            }

            $update = $this->pdo->prepare('UPDATE users SET role_id = :role_id WHERE id = :id');
            $update->execute(['role_id' => $roleId, 'id' => $userId]);
            writeAudit($this->pdo, $actorId, 'user.role_assigned', 'user', $userId);
            notifyAccountEvent($this->pdo, 'role_changed', $userId, $actorId, true);
            return $currentCustomerId;
        });

        sendSuccess(200, ['userId' => $userId, 'roleId' => $roleId, 'customerId' => $linkedCustomerId]);
    }

    public function revokeRole(int $userId): never
    {
        $actor = requireRole('administrator');
        runTransaction($this->pdo, function () use ($userId, $actor): void {
            // Locks every active administrator first, then the target row.
            assertAdministratorRemains($this->pdo, $userId);
            $this->lockUser($userId);
            $update = $this->pdo->prepare('UPDATE users SET role_id = NULL WHERE id = :id');
            $update->execute(['id' => $userId]);
            writeAudit($this->pdo, (int) $actor['id'], 'user.role_revoked', 'user', $userId);
            notifyAccountEvent($this->pdo, 'role_revoked', $userId, (int) $actor['id']);
        });

        sendNoContent();
    }

    private function columns(): string
    {
        $flag = passwordChangeFlagEnabled($this->pdo) ? 'u.password_change_required' : '0';
        return 'u.id, u.full_name, u.email, u.role_id, r.name AS role, u.is_active, ' . $flag . ' AS password_change_required,
                c.id AS customer_id, u.created_at, u.updated_at,
                (SELECT MAX(a.occurred_at) FROM audit_logs a
                 WHERE a.action = \'auth.login\' AND a.entity_type = \'user\' AND a.entity_id = u.id) AS last_sign_in_at';
    }

    private function find(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . $this->columns() . ' FROM users u LEFT JOIN roles r ON r.id = u.role_id
             LEFT JOIN customers c ON c.user_id = u.id WHERE u.id = :id'
        );
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch();
        if (!$user) {
            apiError(404, 'NOT_FOUND', 'The requested user was not found.');
        }
        return $user;
    }

    private function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'fullName' => $row['full_name'],
            'email' => $row['email'],
            'roleId' => $row['role_id'] === null ? null : (int) $row['role_id'],
            'role' => $row['role'],
            'isActive' => (int) $row['is_active'] === 1,
            'passwordChangeRequired' => (int) $row['password_change_required'] === 1,
            'customerId' => $row['customer_id'] === null ? null : (int) $row['customer_id'],
            'lastSignInAt' => $row['last_sign_in_at'],
            'createdAt' => $row['created_at'],
            'updatedAt' => $row['updated_at'],
        ];
    }

    private function lockUser(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.is_active, r.name AS role
             FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.id = :id FOR UPDATE'
        );
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch();
        if (!$user) {
            apiError(404, 'NOT_FOUND', 'The requested user was not found.');
        }
        return $user;
    }

    private function roleName(int $roleId): string
    {
        $statement = $this->pdo->prepare('SELECT name FROM roles WHERE id = :id');
        $statement->execute(['id' => $roleId]);
        $name = $statement->fetchColumn();
        if ($name === false) {
            validateFields([['field' => 'roleId', 'code' => 'NOT_FOUND', 'message' => 'The selected role does not exist.']]);
        }
        return (string) $name;
    }

    /** The customer record linked to an account, locked for this transaction. */
    private function lockedCustomerLink(int $userId): ?int
    {
        $linked = $this->pdo->prepare('SELECT id FROM customers WHERE user_id = :user_id FOR UPDATE');
        $linked->execute(['user_id' => $userId]);
        $id = $linked->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** Locks a customer record that is unlinked (or already linked to $userId). */
    private function lockLinkableCustomer(int $customerId, ?int $userId): array
    {
        $statement = $this->pdo->prepare('SELECT id, user_id, full_name FROM customers WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $customerId]);
        $customer = $statement->fetch();
        if (!$customer) {
            validateFields([['field' => 'customerId', 'code' => 'NOT_FOUND', 'message' => 'The customer record does not exist.']]);
        }
        if ($customer['user_id'] !== null && (int) $customer['user_id'] !== $userId) {
            apiError(409, 'CUSTOMER_ALREADY_LINKED', 'This customer record is already linked to another account.');
        }
        return $customer;
    }
}
