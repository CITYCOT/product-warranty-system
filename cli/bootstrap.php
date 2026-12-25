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

/** dammaanad_db, dammaanad_test and any names listed in CLI_PROTECTED_DATABASES (lower case). */
function cliProtectedDatabases(): array
{
    $names = ['dammaanad_db', 'dammaanad_test'];
    foreach (explode(',', (string) apiEnv('CLI_PROTECTED_DATABASES', '')) as $extra) {
        $extra = strtolower(trim($extra));
        if ($extra !== '') {
            $names[] = $extra;
        }
    }
    return array_values(array_unique($names));
}

/**
 * RC2: every tool that reads or writes the database calls this before it
 * connects. A protected database is
 *   - always refused when APP_ENV is test (automated tests use disposable
 *     databases only, even if a protected name is repeated);
 *   - allowed with --confirm-database=<exact name>;
 *   - refused when its name only comes from the built-in default (DB_NAME set
 *     neither in the environment nor in the private settings file): a
 *     forgotten setting must not reach the real database;
 *   - for the long-standing operational jobs ($operational: notifications,
 *     maintenance, cron), also allowed when DB_NAME names it explicitly, as the
 *     local scheduled task "\Dammaanad\Notifications" does. Other tools still
 *     need --confirm-database.
 */
function cliGuardProtectedDatabase(array $options, bool $operational = false): void
{
    if (!in_array(strtolower(DB_NAME), cliProtectedDatabases(), true)) {
        return;
    }
    $refuse = static function (string $reason): never {
        cliFail('Refusing to use the protected database ' . DB_NAME . ': ' . $reason, 2);
    };
    if (APP_ENV === 'test') {
        $refuse('APP_ENV=test (automated tests use disposable databases only).');
    }
    if (($options['confirm-database'] ?? null) === DB_NAME) {
        return;
    }
    $explicit = getenv('DB_NAME') !== false || array_key_exists('DB_NAME', apiPrivateSettings());
    if (!$explicit) {
        $refuse('the name comes from the built-in default, not from a DB_NAME setting. Set DB_NAME, or repeat its exact name with --confirm-database.');
    }
    if (!$operational) {
        $refuse('repeat its exact name with --confirm-database to proceed.');
    }
}

/** CLI_STATE_DIR, created (owner only) when missing. Lock files and the dispatcher's state live here. */
function cliStateDirectory(): string
{
    $directory = CLI_STATE_DIR !== '' ? CLI_STATE_DIR : sys_get_temp_dir();
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        cliFail('CLI_STATE_DIR does not exist and cannot be created.', 2);
    }
    return $directory;
}

/**
 * Takes the lock of one job without waiting; null when another process holds
 * it. The operating system releases the lock when a process ends, also when it
 * is killed, so a stopped run never leaves a stale lock behind.
 */
function cliTryLock(string $name)
{
    $handle = @fopen(cliStateDirectory() . DIRECTORY_SEPARATOR . 'dammaanad-' . $name . '.lock', 'c');
    if ($handle === false) {
        cliFail('Cannot open the lock file in CLI_STATE_DIR.', 2);
    }
    if (!flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);
        return null;
    }
    return $handle;
}

/** One run at a time: a scheduled task that starts while the last one is still running exits. */
function cliSingleInstance(string $name)
{
    $handle = cliTryLock($name);
    if ($handle === null) {
        cliFail('Another "' . $name . '" run is still in progress.', 3);
    }
    return $handle;
}

/** Replaces a small JSON state file in one step (write a temporary file, then rename it). */
function cliWriteState(string $file, array $state): void
{
    $temporary = $file . '.tmp';
    if (@file_put_contents($temporary, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false) {
        @rename($temporary, $file);
    }
}
