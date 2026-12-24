<?php
declare(strict_types=1);

/*
 * Shared start-up for the command-line tools in cli/. Refuses to run from a
 * web server (the folder is also denied in cli/.htaccess). Configuration comes
 * from the same environment variables as the API (api/config/config.php):
 * set DB_NAME and the mail settings in the scheduled task or the shell.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../api/config/config.php';
require_once __DIR__ . '/../api/config/database.php';
require_once __DIR__ . '/../api/helpers/response.php';
require_once __DIR__ . '/../api/helpers/validation.php';
require_once __DIR__ . '/../api/helpers/schema.php';
require_once __DIR__ . '/../api/helpers/clock.php';
require_once __DIR__ . '/../api/helpers/business_rules.php';
require_once __DIR__ . '/../api/helpers/mailer.php';
require_once __DIR__ . '/../api/helpers/email_templates.php';
require_once __DIR__ . '/../api/helpers/notifications.php';

/** --name=value and --flag options. */
function cliOptions(array $argv): array
{
    $options = ['_' => []];
    foreach (array_slice($argv, 1) as $argument) {
        if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $argument, $match) === 1) {
            $options[$match[1]] = $match[2] ?? true;
        } else {
            $options['_'][] = $argument;
        }
    }
    return $options;
}

function cliFail(string $message, int $code = 1): never
{
    fwrite(STDERR, 'ERROR: ' . $message . PHP_EOL);
    exit($code);
}

function cliOutput(array $data, bool $json): void
{
    if ($json) {
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), PHP_EOL;
        return;
    }
    foreach ($data as $key => $value) {
        echo str_pad((string) $key, 16), is_scalar($value) || $value === null ? var_export($value, true) : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), PHP_EOL;
    }
}

/** Connects and registers the connection for the schema checks. */
function cliDatabase(): PDO
{
    try {
        $pdo = getPDO();
    } catch (Throwable) {
        cliFail('Cannot connect to database "' . DB_NAME . '" on ' . DB_HOST . ':' . DB_PORT . '. Check DB_NAME, DB_HOST, DB_USER and DB_PASSWORD.');
    }
    schemaRegisterConnection($pdo);
    return $pdo;
}

/** One run at a time: a scheduled task that starts while the last one is still running exits. */
function cliSingleInstance(string $name)
{
    $handle = fopen(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dammaanad-' . $name . '.lock', 'c');
    if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
        cliFail('Another "' . $name . '" run is still in progress.', 3);
    }
    return $handle;
}
