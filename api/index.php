<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/response.php';
require_once __DIR__ . '/helpers/validation.php';
require_once __DIR__ . '/helpers/schema.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/deployment.php';
require_once __DIR__ . '/helpers/business_rules.php';
require_once __DIR__ . '/helpers/statistics.php';
require_once __DIR__ . '/helpers/clock.php';
require_once __DIR__ . '/helpers/mailer.php';
require_once __DIR__ . '/helpers/email_templates.php';
require_once __DIR__ . '/helpers/notifications.php';
require_once __DIR__ . '/middleware/auth.php';
require_once __DIR__ . '/middleware/roles.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/ProfileController.php';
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
require_once __DIR__ . '/controllers/PasswordRecoveryController.php';
require_once __DIR__ . '/controllers/NotificationController.php';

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

/** Methods supported by each route, for 405 responses with an accurate Allow header. */
function allowedMethods(string $path): ?array
{
    $routes = [
        '#^/health$#' => ['GET'],
        '#^/auth/session$#' => ['POST', 'DELETE'],
        '#^/auth/password-recovery$#' => ['POST'],
        '#^/auth/password-reset(?:/verify)?$#' => ['POST'],
        '#^/notifications$#' => ['GET'],
        '#^/notifications/unread-count$#' => ['GET'],
        '#^/notifications/(?:\d+/read|read-all)$#' => ['POST'],
        '#^/me/notification-preferences$#' => ['GET', 'PUT'],
        '#^/verification/qr$#' => ['POST'],
        '#^/me$#' => ['GET', 'PATCH'],
        '#^/me/password$#' => ['POST'],
        '#^/roles$#' => ['GET'],
        '#^/users$#' => ['GET', 'POST'],
        '#^/users/\d+$#' => ['GET', 'PATCH'],
        '#^/users/\d+/role$#' => ['PUT', 'DELETE'],
        '#^/users/\d+/password-reset$#' => ['POST'],
        '#^/customers$#' => ['GET', 'POST'],
        '#^/customers/\d+$#' => ['GET', 'PATCH', 'PUT'],
        '#^/products$#' => ['GET', 'POST'],
        '#^/products/\d+$#' => ['GET', 'PATCH', 'PUT'],
        '#^/products/\d+/items$#' => ['GET', 'POST'],
        '#^/product-items(?:/\d+)?$#' => ['GET'],
        '#^/warranties$#' => ['GET', 'POST'],
        '#^/warranties/\d+$#' => ['GET'],
        '#^/warranties/\d+/(?:claims|revoke|qr-token)$#' => ['POST'],
        '#^/claims(?:/\d+)?$#' => ['GET'],
        '#^/claims/\d+/(?:decision|status|repairs|replacements)$#' => ['POST'],
        '#^/repairs$#' => ['GET'],
        '#^/repairs/\d+$#' => ['GET', 'PATCH'],
        '#^/replacements(?:/\d+)?$#' => ['GET'],
        '#^/replacements/\d+/(?:decision|finalize)$#' => ['POST'],
        '#^/reports/(?:warranties|summary)$#' => ['GET'],
        '#^/reports/warranties/export$#' => ['GET'],
        '#^/dashboard$#' => ['GET'],
    ];
    foreach ($routes as $pattern => $methods) {
        if (preg_match($pattern, $path) === 1) {
            return $methods;
        }
    }
    return null;
}

function routeRequest(PDO $pdo, string $method, string $path): void
{
    schemaRegisterConnection($pdo);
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
    // Account recovery is public: the person cannot sign in.
    if ($path === '/auth/password-recovery' && $method === 'POST') {
        (new PasswordRecoveryController($pdo))->request();
    }
    if ($path === '/auth/password-reset/verify' && $method === 'POST') {
        (new PasswordRecoveryController($pdo))->verify();
    }
    if ($path === '/auth/password-reset' && $method === 'POST') {
        (new PasswordRecoveryController($pdo))->reset();
    }

    $user = requireAuth($pdo);
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        requireCsrfToken();
    }
    enforcePasswordChange($user, $method, $path);

    if ($path === '/auth/session' && $method === 'DELETE') {
        $auth->deleteSession();
    }
    if ($path === '/me' && $method === 'GET') {
        $auth->currentUser();
    }
    if ($path === '/me' && $method === 'PATCH') {
        (new ProfileController($pdo))->update();
    }
    if ($path === '/me/password' && $method === 'POST') {
        (new ProfileController($pdo))->changePassword();
    }
    if ($path === '/me/notification-preferences') {
        if ($method === 'GET') {
            (new NotificationController($pdo))->preferences();
        }
        if ($method === 'PUT') {
            (new NotificationController($pdo))->updatePreferences();
        }
    }
    if ($path === '/notifications' && $method === 'GET') {
        (new NotificationController($pdo))->index();
    }
    if ($path === '/notifications/unread-count' && $method === 'GET') {
        (new NotificationController($pdo))->unreadCount();
    }
    if ($path === '/notifications/read-all' && $method === 'POST') {
        (new NotificationController($pdo))->markAllRead();
    }
    if (preg_match('#^/notifications/(\d+)/read$#', $path, $matches) && $method === 'POST') {
        (new NotificationController($pdo))->markRead((int) $matches[1]);
    }
    if ($path === '/users') {
        $controller = new UserController($pdo);
        if ($method === 'GET') {
            $controller->index();
        }
        if ($method === 'POST') {
            $controller->create();
        }
    }
    if (preg_match('#^/users/(\d+)$#', $path, $matches)) {
        $controller = new UserController($pdo);
        if ($method === 'GET') {
            $controller->show((int) $matches[1]);
        }
        if ($method === 'PATCH') {
            $controller->update((int) $matches[1]);
        }
    }
    if (preg_match('#^/users/(\d+)/password-reset$#', $path, $matches) && $method === 'POST') {
        (new UserController($pdo))->resetPassword((int) $matches[1]);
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
    if (preg_match('#^/products/(\d+)/items$#', $path, $matches)) {
        $controller = new ProductItemController($pdo);
        if ($method === 'GET') {
            $controller->indexForProduct((int) $matches[1]);
        }
        if ($method === 'POST') {
            $controller->create((int) $matches[1]);
        }
    }
    if ($path === '/product-items' && $method === 'GET') {
        (new ProductItemController($pdo))->index();
    }
    if (preg_match('#^/product-items/(\d+)$#', $path, $matches) && $method === 'GET') {
        (new ProductItemController($pdo))->show((int) $matches[1]);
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
    if (preg_match('#^/warranties/(\d+)/qr-token$#', $path, $matches) && $method === 'POST') {
        (new WarrantyController($pdo))->reissueQr((int) $matches[1]);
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
    if (preg_match('#^/claims/(\d+)/status$#', $path, $matches) && $method === 'POST') {
        (new ClaimController($pdo))->transition((int) $matches[1]);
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
    if ($path === '/repairs' && $method === 'GET') {
        (new RepairController($pdo))->index();
    }
    if (preg_match('#^/repairs/(\d+)$#', $path, $matches)) {
        if ($method === 'GET') {
            (new RepairController($pdo))->show((int) $matches[1]);
        }
        if ($method === 'PATCH') {
            (new RepairController($pdo))->update((int) $matches[1]);
        }
    }
    if ($path === '/replacements' && $method === 'GET') {
        (new ReplacementController($pdo))->index();
    }
    if (preg_match('#^/replacements/(\d+)$#', $path, $matches) && $method === 'GET') {
        (new ReplacementController($pdo))->show((int) $matches[1]);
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
    if ($path === '/reports/warranties/export' && $method === 'GET') {
        (new ReportController($pdo))->exportWarranties();
    }
    if ($path === '/reports/summary' && $method === 'GET') {
        (new ReportController($pdo))->summary();
    }
    if ($path === '/dashboard' && $method === 'GET') {
        (new DashboardController($pdo))->show();
    }

    $allowed = allowedMethods($path);
    if ($allowed !== null) {
        header('Allow: ' . implode(', ', $allowed));
        apiError(405, 'METHOD_NOT_ALLOWED', 'This HTTP method is not supported for the requested endpoint.');
    }
    apiError(404, 'NOT_FOUND', 'The requested endpoint was not found.');
}

applyCors();
// Phase 5D: baseline security headers on every API answer (JSON and CSV).
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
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
if (!businessTimezoneValid()) {
    error_log('[Dammaanad API ' . $requestId . '] Invalid BUSINESS_TIMEZONE configuration.');
    sendApiError(
        new ApiException(500, 'CONFIGURATION_ERROR', 'The API is not configured correctly.'),
        $requestId
    );
}
$configurationErrors = deploymentConfigurationErrors();
if ($configurationErrors !== []) {
    // Phase 5D: an unsafe deployment (for example production over http) stops
    // here instead of issuing insecure cookies or QR links. Details go to the log only.
    error_log('[Dammaanad API ' . $requestId . '] Configuration: ' . implode(' ', $configurationErrors));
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