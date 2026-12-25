<?php
declare(strict_types=1);

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/clock.php';

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        apiError(400, 'INVALID_JSON', 'A JSON request body is required.');
    }

    try {
        $decoded = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        apiError(400, 'INVALID_JSON', 'The request body is not valid JSON.');
    }

    if (!is_object($decoded)) {
        apiError(400, 'INVALID_JSON', 'The JSON request body must be an object.');
    }
    return get_object_vars($decoded);
}

function validateFields(array $details): never
{
    apiError(422, 'VALIDATION_FAILED', 'One or more fields are invalid.', $details);
}

function requiredString(array $input, string $key, int $maxLength, string $label): string
{
    $value = $input[$key] ?? null;
    $length = is_string($value) ? (function_exists('mb_strlen')
        ? mb_strlen(trim($value), 'UTF-8')
        : strlen(trim($value))) : PHP_INT_MAX;
    if (!is_string($value) || trim($value) === '' || $length > $maxLength) {
        validateFields([['field' => $key, 'code' => 'INVALID_VALUE', 'message' => $label . ' is required and must be within its length limit.']]);
    }
    return trim($value);
}

function optionalString(array $input, string $key, int $maxLength, string $label): ?string
{
    if (!array_key_exists($key, $input) || $input[$key] === null || $input[$key] === '') {
        return null;
    }
    $length = is_string($input[$key]) ? (function_exists('mb_strlen')
        ? mb_strlen(trim($input[$key]), 'UTF-8')
        : strlen(trim($input[$key]))) : PHP_INT_MAX;
    if (!is_string($input[$key]) || $length > $maxLength) {
        validateFields([['field' => $key, 'code' => 'INVALID_VALUE', 'message' => $label . ' is too long or invalid.']]);
    }
    return trim($input[$key]);
}

function positiveInt(mixed $value, string $field, int $maximum = PHP_INT_MAX): int
{
    $parsed = filter_var($value, FILTER_VALIDATE_INT);
    if ($parsed === false || $parsed < 1 || $parsed > $maximum) {
        validateFields([['field' => $field, 'code' => 'INVALID_VALUE', 'message' => $field . ' must be a positive integer.']]);
    }
    return $parsed;
}

function optionalPositiveInt(mixed $value, string $field, int $maximum = PHP_INT_MAX): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    return positiveInt($value, $field, $maximum);
}

function validDate(mixed $value, string $field, bool $required = true): ?string
{
    if (($value === null || $value === '') && !$required) {
        return null;
    }
    if (!is_string($value)) {
        validateFields([['field' => $field, 'code' => 'INVALID_DATE', 'message' => $field . ' must use YYYY-MM-DD format.']]);
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
        $date->format('Y-m-d') !== $value) {
        validateFields([['field' => $field, 'code' => 'INVALID_DATE', 'message' => $field . ' must be a valid YYYY-MM-DD date.']]);
    }
    return $date->format('Y-m-d');
}

function validEmail(mixed $value, string $field = 'email', bool $required = false): ?string
{
    if (($value === null || $value === '') && !$required) {
        return null;
    }
    if (!is_string($value) || strlen($value) > 254 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
        validateFields([['field' => $field, 'code' => 'INVALID_EMAIL', 'message' => 'Enter a valid email address.']]);
    }
    return strtolower(trim($value));
}

function paginationParams(): array
{
    $limit = isset($_GET['limit']) ? filter_var($_GET['limit'], FILTER_VALIDATE_INT) : 25;
    $page = isset($_GET['page']) ? filter_var($_GET['page'], FILTER_VALIDATE_INT) : 1;
    if ($limit === false || $limit < 1 || $limit > 100 || $page === false || $page < 1) {
        validateFields([['field' => 'pagination', 'code' => 'INVALID_VALUE', 'message' => 'Use page >= 1 and limit between 1 and 100.']]);
    }
    return ['limit' => $limit, 'page' => $page, 'offset' => ($page - 1) * $limit];
}

function paginationMeta(array $pagination, int $total): array
{
    return [
        'page' => $pagination['page'],
        'limit' => $pagination['limit'],
        'total' => $total,
        'pages' => (int) ceil($total / $pagination['limit']),
    ];
}

function requireIdentifier(mixed $value, string $field, int $maxLength): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_string($value) || trim($value) === '' || strlen(trim($value)) > $maxLength) {
        validateFields([['field' => $field, 'code' => 'INVALID_IDENTIFIER', 'message' => 'The identifier is invalid.']]);
    }
    return trim($value);
}

function conflictFrom(PDOException $exception): bool
{
    return isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1062;
}

/**
 * Derived warranty status. Precedence: revoked, then transferred (coverage moved
 * to a replacement item), then the coverage dates, compared with today's
 * business date (BUSINESS_TIMEZONE) unless $today is given.
 */
function warrantyStatus(string $expiresOn, ?string $revokedAt, ?string $transferredAt = null, ?string $today = null): string
{
    if ($revokedAt !== null) {
        return 'revoked';
    }
    if ($transferredAt !== null) {
        return 'transferred';
    }

    $todayDate = $today ?? businessToday();
    $active = WARRANTY_DATE_BOUNDARY === 'inclusive'
        ? $expiresOn >= $todayDate
        : $expiresOn > $todayDate;
    return $active ? 'active' : 'expired';
}

function warrantyStatuses(): array
{
    // "transferred" is always a valid value so the API contract does not change
    // with migration 001; before it is applied the filter simply matches nothing.
    return ['active', 'expired', 'revoked', 'transferred'];
}

/** SQL expression selecting transferred_at, or NULL before migration 001. */
function warrantyTransferredAtSql(string $alias): string
{
    return warrantyTransferEnabled() ? $alias . '.transferred_at' : 'NULL';
}

/** Condition for a warranty that currently provides coverage. */
function warrantyActiveSql(string $alias): string
{
    return warrantyStatusSql($alias, 'active');
}

function warrantyStatusSql(string $alias, string $status, string $field = 'category'): string
{
    if (!in_array($status, warrantyStatuses(), true)) {
        apiError(422, 'VALIDATION_FAILED', 'Unsupported warranty status.', [
            ['field' => $field, 'code' => 'INVALID_VALUE', 'message' => 'Use one of: ' . implode(', ', warrantyStatuses()) . '.'],
        ]);
    }
    if ($status === 'revoked') {
        return $alias . '.revoked_at IS NOT NULL';
    }
    if ($status === 'transferred') {
        if (!warrantyTransferEnabled()) {
            return '0 = 1'; // no transfers can exist before migration 001
        }
        return $alias . '.revoked_at IS NULL AND ' . $alias . '.transferred_at IS NOT NULL';
    }
    $notTransferred = warrantyTransferEnabled() ? ' AND ' . $alias . '.transferred_at IS NULL' : '';
    $comparison = WARRANTY_DATE_BOUNDARY === 'inclusive'
        ? ($status === 'active' ? '>=' : '<')
        : ($status === 'active' ? '>' : '<=');
    // Business date (BUSINESS_TIMEZONE), not the database server's UTC date.
    return $alias . '.revoked_at IS NULL' . $notTransferred . ' AND ' . $alias . '.expires_on ' . $comparison . ' ' . sqlBusinessToday();
}

/** Applies a "status" query filter for warranty lists. */
function warrantyStatusFilter(string $alias): ?string
{
    if (!isset($_GET['status']) || $_GET['status'] === '') {
        return null;
    }
    return warrantyStatusSql($alias, (string) $_GET['status'], 'status');
}

/** Optional exact-match status filter for claims, repairs and replacements. */
function enumFilter(string $param, array $allowed): ?string
{
    if (!isset($_GET[$param]) || $_GET[$param] === '') {
        return null;
    }
    $value = (string) $_GET[$param];
    if (!in_array($value, $allowed, true)) {
        validateFields([['field' => $param, 'code' => 'INVALID_VALUE', 'message' => 'Use one of: ' . implode(', ', $allowed) . '.']]);
    }
    return $value;
}

/** Optional free-text search term (trimmed, at most 160 characters). */
function searchTerm(string $param = 'q'): ?string
{
    if (!isset($_GET[$param])) {
        return null;
    }
    $value = trim((string) $_GET[$param]);
    if ($value === '') {
        return null;
    }
    if ((function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value)) > 160) {
        validateFields([['field' => $param, 'code' => 'INVALID_VALUE', 'message' => 'The search text is too long.']]);
    }
    return $value;
}

/** Escapes LIKE wildcards so user input is matched literally. */
function likePattern(string $value): string
{
    return '%' . addcslashes($value, '\\%_') . '%';
}

function bindAll(PDOStatement $statement, array $params): void
{
    foreach ($params as $key => $value) {
        $statement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
    }
}

/** Runs a COUNT query and a paginated SELECT that share filters and parameters. */
function paginatedQuery(PDO $pdo, string $countSql, string $selectSql, array $params, array $pagination): array
{
    $count = $pdo->prepare($countSql);
    bindAll($count, $params);
    $count->execute();
    $total = (int) $count->fetchColumn();
    $statement = $pdo->prepare($selectSql . ' LIMIT :limit OFFSET :offset');
    bindAll($statement, $params);
    $statement->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
    $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
    $statement->execute();
    return [$statement->fetchAll(), $total];
}

function boolParam(mixed $value, string $field): bool
{
    if (!is_bool($value)) {
        validateFields([['field' => $field, 'code' => 'INVALID_VALUE', 'message' => $field . ' must be true or false.']]);
    }
    return $value;
}