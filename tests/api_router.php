<?php
declare(strict_types=1);

// Router for the PHP built-in server used by tests/api_integration.php and
// tests/postman_replay.php. Only API paths are served, plus (for the Postman
// replay only) the runner page, the collection and a one-time variables file.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$replayEnv = getenv('POSTMAN_ENV_FILE');
if (is_string($replayEnv) && $replayEnv !== '') {
    $static = [
        '/lab3/tests/postman_runner.html' => [__DIR__ . '/postman_runner.html', 'text/html; charset=utf-8'],
        '/lab3/postman/Dammaanad.postman_collection.json' => [dirname(__DIR__) . '/postman/Dammaanad.postman_collection.json', 'application/json'],
    ];
    if (isset($static[$path])) {
        header('Content-Type: ' . $static[$path][1]);
        header('Cache-Control: no-store');
        readfile($static[$path][0]);
        exit;
    }
    if ($path === '/__postman_env') {
        // Run-only variables (generated passwords). Served once, then deleted.
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $content = is_file($replayEnv) ? (string) file_get_contents($replayEnv) : '{}';
        @unlink($replayEnv);
        echo $content;
        exit;
    }
}
if (!str_starts_with($path, '/lab3/api/v1')) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../api/index.php';
