<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../helpers/response.php';

function requireRole(string ...$allowedRoles): array
{
    $user = authenticatedUser();
    $role = $user['role'] ?? null;
    if (!is_string($role) || !in_array($role, $allowedRoles, true)) {
        apiError(403, 'FORBIDDEN', 'You are not authorized to perform this operation.');
    }
    return $user;
}

function customerProfileId(PDO $pdo, int $userId): ?int
{
    $statement = $pdo->prepare('SELECT id FROM customers WHERE user_id = :user_id LIMIT 1');
    $statement->execute(['user_id' => $userId]);
    $id = $statement->fetchColumn();
    return $id === false ? null : (int) $id;
}

function requireCustomerOwns(PDO $pdo, int $customerId): array
{
    $user = authenticatedUser();
    if (($user['role'] ?? null) === 'customer') {
        $ownCustomerId = customerProfileId($pdo, (int) $user['id']);
        if ($ownCustomerId === null || $ownCustomerId !== $customerId) {
            apiError(404, 'NOT_FOUND', 'The requested resource was not found.');
        }
    }
    return $user;
}

function requireWarrantyAccess(PDO $pdo, int $warrantyId): array
{
    $user = authenticatedUser();
    if (($user['role'] ?? null) === 'customer') {
        $customerId = customerProfileId($pdo, (int) $user['id']);
        $statement = $pdo->prepare('SELECT 1 FROM warranties WHERE id = :id AND customer_id = :customer_id');
        $statement->execute(['id' => $warrantyId, 'customer_id' => $customerId ?? 0]);
        if (!$statement->fetchColumn()) {
            apiError(404, 'NOT_FOUND', 'The requested resource was not found.');
        }
    } elseif (!in_array($user['role'] ?? null, ['staff', 'manager', 'administrator'], true)) {
        apiError(403, 'FORBIDDEN', 'You are not authorized to access warranties.');
    }
    return $user;
}

/**
 * Adds the customer-ownership condition for list queries joined to warranties.
 * Returns false when a customer has no linked customer record (empty result).
 * Other roles must already have passed requireRole().
 */
function applyCustomerScope(PDO $pdo, string $warrantyAlias, array &$filters, array &$params): bool
{
    $user = authenticatedUser();
    if (($user['role'] ?? null) !== 'customer') {
        return true;
    }
    $customerId = customerProfileId($pdo, (int) $user['id']);
    if ($customerId === null) {
        return false;
    }
    $filters[] = $warrantyAlias . '.customer_id = :scope_customer_id';
    $params['scope_customer_id'] = $customerId;
    return true;
}

function isCustomer(): bool
{
    return (authenticatedUser()['role'] ?? null) === 'customer';
}
