<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/roles.php';

final class CustomerController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function index(): never
    {
        requireRole('staff', 'manager', 'administrator');
        $pagination = paginationParams();
        $search = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
        $where = '';
        $params = [];
        if ($search !== '') {
            $where = ' WHERE full_name LIKE :name_q OR email LIKE :email_q OR phone LIKE :phone_q';
            $query = '%' . $search . '%';
            $params['name_q'] = $query;
            $params['email_q'] = $query;
            $params['phone_q'] = $query;
        }
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM customers' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT id, user_id AS userId, full_name AS fullName, phone, email,
                    created_at AS createdAt, updated_at AS updatedAt
             FROM customers' . $where . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();
        sendSuccess(200, $statement->fetchAll(), paginationMeta($pagination, $total));
    }

    public function create(): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        $name = requiredString($input, 'fullName', 160, 'fullName');
        $phone = optionalString($input, 'phone', 32, 'phone');
        $email = validEmail($input['email'] ?? null);
        if (array_diff(array_keys($input), ['fullName', 'phone', 'email']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported customer field.']]);
        }

        $id = runTransaction($this->pdo, function () use ($actor, $name, $phone, $email): int {
            $statement = $this->pdo->prepare(
                'INSERT INTO customers (full_name, phone, email) VALUES (:name, :phone, :email)'
            );
            $statement->execute(['name' => $name, 'phone' => $phone, 'email' => $email]);
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $actor['id'], 'customer.created', 'customer', $id);
            return $id;
        });
        $this->show($id, 201);
    }

    public function show(int $customerId, int $status = 200): never
    {
        $role = authenticatedUser()['role'] ?? null;
        if ($role === 'customer') {
            requireCustomerOwns($this->pdo, $customerId);
        } else {
            requireRole('staff', 'manager', 'administrator');
        }
        $statement = $this->pdo->prepare(
            'SELECT id, user_id AS userId, full_name AS fullName, phone, email,
                    created_at AS createdAt, updated_at AS updatedAt
             FROM customers WHERE id = :id'
        );
        $statement->execute(['id' => $customerId]);
        $customer = $statement->fetch();
        if (!$customer) {
            apiError(404, 'NOT_FOUND', 'The requested customer was not found.');
        }
        sendSuccess($status, $customer);
    }

    public function update(int $customerId, bool $replace = false): never
    {
        $role = authenticatedUser()['role'] ?? null;
        $actor = $role === 'customer'
            ? requireCustomerOwns($this->pdo, $customerId)
            : requireRole('staff', 'manager');
        $input = readJsonBody();
        $allowed = ['fullName', 'phone', 'email'];
        $fields = [];
        if ($replace && array_diff(['fullName', 'phone', 'email'], array_keys($input)) !== []) {
            validateFields([['field' => 'body', 'code' => 'REQUIRED_FIELDS', 'message' => 'PUT requires fullName, phone, and email fields.']]);
        }
        if (array_key_exists('fullName', $input)) {
            $fields['full_name'] = requiredString($input, 'fullName', 160, 'fullName');
        }
        if (array_key_exists('phone', $input)) {
            $fields['phone'] = optionalString($input, 'phone', 32, 'phone');
        }
        if (array_key_exists('email', $input)) {
            $fields['email'] = validEmail($input['email']);
        }
        if (array_diff(array_keys($input), $allowed) !== [] || $fields === []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide one or more supported customer fields only.']]);
        }

        runTransaction($this->pdo, function () use ($customerId, $fields, $actor): void {
            $exists = $this->pdo->prepare('SELECT id FROM customers WHERE id = :id FOR UPDATE');
            $exists->execute(['id' => $customerId]);
            if (!$exists->fetchColumn()) {
                apiError(404, 'NOT_FOUND', 'The requested customer was not found.');
            }
            $assignments = [];
            foreach ($fields as $column => $value) {
                $assignments[] = $column . ' = :' . $column;
            }
            $statement = $this->pdo->prepare(
                'UPDATE customers SET ' . implode(', ', $assignments) . ' WHERE id = :id'
            );
            $statement->execute($fields + ['id' => $customerId]);
            if (isset($fields['full_name'])) {
                // Keep the linked sign-in account's display name in step with the customer record.
                $sync = $this->pdo->prepare(
                    'UPDATE users u JOIN customers c ON c.user_id = u.id SET u.full_name = :name WHERE c.id = :id'
                );
                $sync->execute(['name' => $fields['full_name'], 'id' => $customerId]);
            }
            writeAudit($this->pdo, (int) $actor['id'], 'customer.updated', 'customer', $customerId);
        });
        $this->show($customerId);
    }
}