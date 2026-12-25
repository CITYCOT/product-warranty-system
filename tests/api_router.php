<?php
declare(strict_types=1);

// Only for the PHP built-in test server started by the test scripts; never runs under Apache.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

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
// Browser tests (tests/e2e_replay.php) also need the web frontend and the
// end-to-end runner page. Only enabled when E2E_WEB=1.
if (getenv('E2E_WEB') === '1' && !str_starts_with($path, '/lab3/api/v1')) {
    $types = [
        'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
        'svg' => 'image/svg+xml', 'jpg' => 'image/jpeg', 'png' => 'image/png',
        // RC3: the footer device picture (web/assets/images/footer-devices-*.webp).
        'webp' => 'image/webp',
        'html' => 'text/html; charset=utf-8', 'txt' => 'text/plain; charset=utf-8',
    ];
    if ($path === '/lab3/web/' || $path === '/lab3/web/index.php') {
        $_SERVER['SCRIPT_NAME'] = '/lab3/web/index.php';
        require dirname(__DIR__) . '/web/index.php';
        exit;
    }
    $allowed = str_starts_with($path, '/lab3/web/assets/') || $path === '/lab3/tests/e2e_runner.html'
        || $path === '/lab3/tests/frontend.html';
    $file = realpath(dirname(__DIR__) . substr($path, strlen('/lab3')));
    $base = realpath(dirname(__DIR__));
    $extension = strtolower(pathinfo((string) $file, PATHINFO_EXTENSION));
    if ($allowed && $file !== false && str_starts_with($file, $base) && is_file($file) && isset($types[$extension])) {
        header('Content-Type: ' . $types[$extension]);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }
    // Phase 6B: product images uploaded during the run (PRODUCT_IMAGE_DIR is a
    // temporary folder); only the generated file names the API writes.
    if (preg_match('#^/lab3/web/uploads/products/([a-f0-9]{32}(?:-thumb)?\.(webp|jpg))$#D', $path, $image) === 1) {
        $file = rtrim((string) getenv('PRODUCT_IMAGE_DIR'), '\\/') . DIRECTORY_SEPARATOR . $image[1];
        if (getenv('PRODUCT_IMAGE_DIR') !== false && is_file($file)) {
            header('Content-Type: ' . ($image[2] === 'webp' ? 'image/webp' : 'image/jpeg'));
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($file);
            exit;
        }
        http_response_code(404);
        exit;
    }
    if ($path === '/__e2e_env') {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $envFile = (string) getenv('E2E_ENV_FILE');
        echo is_file($envFile) ? (string) file_get_contents($envFile) : '{}';
        exit;
    }
    if ($path === '/__e2e_mail') {
        // Phase 5C: the browser runner reads the reset link from the local mail
        // capture, as a person would open their inbox. Only on this test server
        // (APP_ENV=test, capture transport, a dmdmail-* folder in the temp dir),
        // and only the newest link sent to the e2e.*@example.test address asked for.
        // Phase 6C: also the newest email-verification link (storefront group).
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $folder = (string) getenv('MAIL_CAPTURE_DIR');
        $to = (string) ($_GET['to'] ?? '');
        $usable = getenv('APP_ENV') === 'test' && getenv('MAIL_TRANSPORT') === 'capture'
            && str_starts_with(basename($folder), 'dmdmail-') && dirname($folder) === sys_get_temp_dir() && is_dir($folder)
            && preg_match('/^e2e\.[a-z0-9.]+@example\.test$/', $to) === 1;
        if (!$usable) {
            http_response_code(404);
            echo '{}';
            exit;
        }
        $files = glob($folder . DIRECTORY_SEPARATOR . '*.eml') ?: [];
        sort($files);
        $messages = 0;
        $link = null;
        $subject = null;
        $verifyLink = null;
        foreach ($files as $file) {
            [$head] = explode("\r\n\r\n", (string) file_get_contents($file), 2);
            if (preg_match('/^To: .*<' . preg_quote($to, '/') . '>\r?$/mi', $head) !== 1) {
                continue;
            }
            $messages++;
            $html = (string) @file_get_contents(substr($file, 0, -4) . '.html');
            if (preg_match('#href="([^"]*\?page=reset-password\#token=[A-Za-z0-9_-]{43})"#', $html, $m) === 1) {
                $link = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
                $subject = preg_match('/^Subject: (.*)$/mi', $head, $s) === 1 ? trim($s[1]) : null;
            }
            if (preg_match('#href="([^"]*\?page=verify-email\#token=[A-Za-z0-9_-]{43})"#', $html, $m) === 1) {
                $verifyLink = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
            }
        }
        echo json_encode(['messages' => $messages, 'resetLink' => $link, 'subject' => $subject, 'verifyLink' => $verifyLink]);
        exit;
    }
    http_response_code(404);
    exit;
}
if (!str_starts_with($path, '/lab3/api/v1')) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../api/index.php';
