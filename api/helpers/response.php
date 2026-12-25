<?php
declare(strict_types=1);

final class ApiException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = []
    ) {
        parent::__construct($message);
    }
}

function apiError(int $status, string $code, string $message, array $details = []): never
{
    throw new ApiException($status, $code, $message, $details);
}

function sendJson(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function sendSuccess(int $status, mixed $data, array $meta = []): never
{
    $payload = ['data' => $data];
    if ($meta !== []) {
        $payload['meta'] = $meta;
    }
    sendJson($status, $payload);
}

function sendNoContent(): never
{
    http_response_code(204);
    header('Cache-Control: no-store');
    exit;
}

function sendApiError(ApiException $exception, string $requestId): never
{
    $error = [
        'code' => $exception->errorCode,
        'message' => $exception->getMessage(),
        'requestId' => $requestId,
    ];
    if ($exception->details !== []) {
        $error['details'] = $exception->details;
    }
    sendJson($exception->httpStatus, ['error' => $error]);
}

function requestId(): string
{
    if (!isset($GLOBALS['api_request_id'])) {
        $GLOBALS['api_request_id'] = bin2hex(random_bytes(12));
    }
    return $GLOBALS['api_request_id'];
}

/**
 * Appends an audit row. $details (migration 004) is a small object of facts
 * about the event, such as dates and day counts. Callers never pass
 * passwords, tokens, links or other secrets.
 */
function writeAudit(PDO $pdo, ?int $actorId, string $action, string $entityType, ?int $entityId, ?array $details = null): void
{
    // Phase 5D: the same address the rate limits use (behind a trusted proxy,
    // the client from X-Forwarded-For; otherwise the connection's address).
    require_once __DIR__ . '/deployment.php';
    $ip = forwardedClientIp();
    $withDetails = $details !== null && function_exists('auditDetailsEnabled') && auditDetailsEnabled($pdo);

    $statement = $pdo->prepare(
        'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, ip_address' . ($withDetails ? ', details' : '') . ')
         VALUES (:actor, :action, :entity_type, :entity_id, :ip' . ($withDetails ? ', :details' : '') . ')'
    );
    $params = [
        'actor' => $actorId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'ip' => $ip,
    ];
    if ($withDetails) {
        $params['details'] = json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
    $statement->execute($params);
}

function runTransaction(PDO $pdo, callable $operation): mixed
{
    $pdo->beginTransaction();
    try {
        $result = $operation();
        $pdo->commit();
        return $result;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}