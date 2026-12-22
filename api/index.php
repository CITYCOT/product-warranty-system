<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/response.php';
require_once __DIR__ . '/helpers/validation.php';
require_once __DIR__ . '/middleware/auth.php';
require_once __DIR__ . '/middleware/roles.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/UserController.php';
require_once __DIR__ . '/controllers/CustomerController.php';
require_once __DIR__ . '/controllers/ProductController.php';
require_once __DIR__ . '/controllers/ProductItemController.php';
require_once __DIR__ . '/controllers/WarrantyController.php';
require_once __DIR__ . '/controllers/ClaimController.php';
require_once __DIR__ . '/controllers/RepairController.php';
require_once __DIR__ . '/controllers/ReplacementController.php';
require_once __DIR__ . '/controllers/ReportController.php';
require_once __DIR__ . '/controllers/DashboardController.php';

function applyCors(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && in_array($origin, CORS_ALLOWED_ORIGINS, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
}

function normalizedRoute(): string
{
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (str_starts_with($requestPath, API_BASE_PATH)) {
        $route = substr($requestPath, strlen(API_BASE_PATH));
        return '/' . trim($route, '/');
    }

    $fallback = $_GET['route'] ?? $_SERVER['PATH_INFO'] ?? null;
    if (is_string($fallback) && $fallback !== '') {
        $route = '/' . trim($fallback, '/');
        foreach (['/api/v1', '/v1'] as $prefix) {
            if ($route === $prefix) {
                return '/';
            }
            if (str_starts_with($route, $prefix . '/')) {
                return substr($route, strlen($prefix));
            }
        }
        return $route;
    }
    return '/';
}

function routeRequest(PDO $pdo, string $method, string $path): void
{
    $auth = new AuthController($pdo);
    if ($path === '/health' && $method === 'GET') {
        try {
            $pdo->query('SELECT 1');
            sendSuccess(200, ['api' => 'available', 'database' => 'available']);
        } catch (Throwable) {
            sendJson(503, ['data' => ['api' => 'available', 'database' => 'unavailable']]);
        }
    }

    if ($path === '/auth/session' && $method === 'POST') {
        $auth->createSession();
    }
    if ($path === '/verification/qr' && $method === 'POST') {
        (new WarrantyController($pdo))->verifyQr();
    }

    $user = requireAuth($pdo);
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        requireCsrfToken();
    }

    if ($path === '/auth/session' && $method === 'DELETE') {
        $auth->deleteSession();
    }
    if ($path === '/me' && $method === 'GET') {
        $auth->currentUser();
    }
    if ($path === '/roles' && $method === 'GET') {
        (new UserController($pdo))->roles();
    }
    if (preg_match('#^/users/(\d+)/role$#', $path, $matches)) {
        $controller = new UserController($pdo);
        if ($method === 'PUT') {
            $controller->assignRole((int) $matches[1]);
        }
        if ($method === 'DELETE') {
            $controller->revokeRole((int) $matches[1]);
        }
    }

    if ($path === '/customers') {
        $controller = new CustomerController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $controller->create();
        }
    }
    if (preg_match('#^/customers/(\d+)$#', $path, $matches)) {
        $controller = new CustomerController($pdo);
        if ($method === 'GET') {
            $controller->show((int) $matches[1]);
        }
        if ($method === 'PATCH' || $method === 'PUT') {
            $controller->update((int) $matches[1], $method === 'PUT');
        }
    }

    if ($path === '/products') {
        $controller = new ProductController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $controller->create();
        }
    }
    if (preg_match('#^/products/(\d+)/items$#', $path, $matches) && $method === 'POST') {
        (new ProductItemController($pdo))->create((int) $matches[1]);
    }
    if (preg_match('#^/products/(\d+)$#', $path, $matches)) {
        $controller = new ProductController($pdo);
        if ($method === 'GET') {
            $controller->show((int) $matches[1]);
        }
        if ($method === 'PATCH' || $method === 'PUT') {
            $controller->update((int) $matches[1], $method === 'PUT');
        }
    }

    if ($path === '/warranties') {
        $controller = new WarrantyController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $controller->create();
        }
    }
    if (preg_match('#^/warranties/(\d+)/claims$#', $path, $matches) && $method === 'POST') {
        (new ClaimController($pdo))->create((int) $matches[1]);
    }
    if (preg_match('#^/warranties/(\d+)/revoke$#', $path, $matches) && $method === 'POST') {
        (new WarrantyController($pdo))->revoke((int) $matches[1]);
    }
    if (preg_match('#^/warranties/(\d+)$#', $path, $matches) && $method === 'GET') {
        (new WarrantyController($pdo))->show((int) $matches[1]);
    }

    if ($path === '/claims' && $method === 'GET') {
        (new ClaimController($pdo))->index();
    }
    if (preg_match('#^/claims/(\d+)/decision$#', $path, $matches) && $method === 'POST') {
        (new ClaimController($pdo))->decide((int) $matches[1]);
    }
    if (preg_match('#^/claims/(\d+)/repairs$#', $path, $matches) && $method === 'POST') {
        (new RepairController($pdo))->create((int) $matches[1]);
    }
    if (preg_match('#^/claims/(\d+)/replacements$#', $path, $matches) && $method === 'POST') {
        (new ReplacementController($pdo))->create((int) $matches[1]);
    }
    if (preg_match('#^/claims/(\d+)$#', $path, $matches) && $method === 'GET') {
        (new ClaimController($pdo))->show((int) $matches[1]);
    }
    if (preg_match('#^/repairs/(\d+)$#', $path, $matches) && $method === 'PATCH') {
        (new RepairController($pdo))->update((int) $matches[1]);
    }
    if (preg_match('#^/replacements/(\d+)/decision$#', $path, $matches) && $method === 'POST') {
        (new ReplacementController($pdo))->decide((int) $matches[1]);
    }
    if (preg_match('#^/replacements/(\d+)/finalize$#', $path, $matches) && $method === 'POST') {
        (new ReplacementController($pdo))->finalize((int) $matches[1]);
    }
    if ($path === '/reports/warranties' && $method === 'GET') {
        (new ReportController($pdo))->warranties();
    }
    if ($path === '/dashboard' && $method === 'GET') {
        (new DashboardController($pdo))->show();
    }

    if (preg_match(
        '#^/(health|auth/session|me|roles|users/\d+/role|customers(?:/\d+)?|products(?:/\d+)?(?:/items)?|warranties(?:/\d+)?(?:/(?:claims|revoke))?|verification/qr|claims(?:/\d+)?(?:/(?:decision|repairs|replacements))?|repairs/\d+|replacements/\d+/(?:decision|finalize)|reports/warranties|dashboard)$#',
        $path
    ) === 1) {
        header('Allow: GET, POST, PUT, PATCH, DELETE');
        apiError(405, 'METHOD_NOT_ALLOWED', 'This HTTP method is not supported for the requested endpoint.');
    }
    apiError(404, 'NOT_FOUND', 'The requested endpoint was not found.');
}

applyCors();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$requestId = requestId();
if (!in_array(WARRANTY_DATE_BOUNDARY, ['inclusive', 'exclusive'], true)) {
    error_log('[Dammaanad API ' . $requestId . '] Invalid WARRANTY_DATE_BOUNDARY configuration.');
    sendApiError(
        new ApiException(500, 'CONFIGURATION_ERROR', 'The API is not configured correctly.'),
        $requestId
    );
}
$path = normalizedRoute();
if ($path === '/health' && $method === 'GET') {
    try {
        routeRequest(getPDO(), $method, $path);
    } catch (Throwable) {
        sendJson(503, ['data' => ['api' => 'available', 'database' => 'unavailable']]);
    }
}
try {
    $pdo = getPDO();
    routeRequest($pdo, $method, $path);
} catch (ApiException $exception) {
    sendApiError($exception, $requestId);
} catch (PDOException $exception) {
    if (conflictFrom($exception)) {
        sendApiError(new ApiException(409, 'CONFLICT', 'The request conflicts with existing data.'), $requestId);
    }
    $driverCode = $exception->errorInfo[1] ?? 'unknown';
    error_log(
        '[Dammaanad API ' . $requestId . '] Database operation failed (SQLSTATE '
        . $exception->getCode() . ', driver code ' . $driverCode . ').'
    );
    sendApiError(new ApiException(500, 'INTERNAL_ERROR', 'The request could not be completed.'), $requestId);
} catch (Throwable $exception) {
    error_log('[Dammaanad API ' . $requestId . '] Unhandled exception: ' . get_class($exception));
    sendApiError(new ApiException(500, 'INTERNAL_ERROR', 'The request could not be completed.'), $requestId);
}