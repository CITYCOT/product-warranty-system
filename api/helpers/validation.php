<?php
declare(strict_types=1);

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

function warrantyStatus(string $expiresOn, ?string $revokedAt): string
{
    if ($revokedAt !== null) {
        return 'revoked';
    }

    $today = new DateTimeImmutable('today');
    $expiry = new DateTimeImmutable($expiresOn);
    $active = WARRANTY_DATE_BOUNDARY === 'inclusive'
        ? $expiry >= $today
        : $expiry > $today;
    return $active ? 'active' : 'expired';
}

function warrantyStatusSql(string $alias, string $status): string
{
    if (!in_array($status, ['active', 'expired', 'revoked'], true)) {
        apiError(422, 'VALIDATION_FAILED', 'Warranty status must be active, expired, or revoked.', [
            ['field' => 'category', 'code' => 'INVALID_VALUE', 'message' => 'Unsupported warranty status.'],
        ]);
    }
    if ($status === 'revoked') {
        return $alias . '.revoked_at IS NOT NULL';
    }
    $comparison = WARRANTY_DATE_BOUNDARY === 'inclusive'
        ? ($status === 'active' ? '>=' : '<')
        : ($status === 'active' ? '>' : '<=');
    return $alias . '.revoked_at IS NULL AND ' . $alias . '.expires_on ' . $comparison . ' UTC_DATE()';
}