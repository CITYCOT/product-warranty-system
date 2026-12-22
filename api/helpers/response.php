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

function writeAudit(PDO $pdo, ?int $actorId, string $action, string $entityType, ?int $entityId): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    if ($ip !== null && filter_var($ip, FILTER_VALIDATE_IP) === false) {
        $ip = null;
    }

    $statement = $pdo->prepare(
        'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, ip_address)
         VALUES (:actor, :action, :entity_type, :entity_id, :ip)'
    );
    $statement->execute([
        'actor' => $actorId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'ip' => $ip,
    ]);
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