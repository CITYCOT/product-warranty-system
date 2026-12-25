<?php
declare(strict_types=1);

/*
 * First administrator for a new installation (Phase 6K).
 *
 *   php cli/create_admin.php --email=ADDRESS --name="Full name" [--confirm-database=NAME] [--json]
 *
 * A new database has no accounts, and accounts are normally created by an
 * administrator in "Users and roles". This tool creates the first one, and
 * only while the database has no active administrator; it refuses afterwards.
 *
 * The password is generated here (16 characters, no look-alike letters),
 * shown once on this terminal and stored only as a password hash. Where the
 * database has the flag (migration 006), the administrator must choose a new
 * password at the first sign-in. The creation is written to the audit log.
 *
 * Safety: the protected databases dammaanad_db and dammaanad_test are refused
 * unless --confirm-database repeats the exact name (checked before
 * connecting); a test run (APP_ENV=test) never uses them. Configuration: the API's settings (DB_NAME and the other DB_*
 * values, from the environment or the private configuration file).
 */

require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../api/helpers/security.php';

const CREATE_ADMIN_USAGE = 'Usage: php cli/create_admin.php --email=ADDRESS --name="Full name" [--confirm-database=NAME] [--json]';

$options = cliOptions($argv);
$json = isset($options['json']);
cliGuardProtectedDatabase($options);
$email = strtolower(trim(is_string($options['email'] ?? null) ? $options['email'] : ''));
$name = trim(is_string($options['name'] ?? null) ? $options['name'] : '');
$nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254 || $nameLength < 2 || $nameLength > 160) {
    cliFail(CREATE_ADMIN_USAGE, 2);
}

$pdo = cliDatabase();
$password = generateTemporaryPassword(16);
$flagEnabled = passwordChangeFlagEnabled($pdo);
$pdo->beginTransaction();
try {
    // Locking the role row makes two runs at the same time wait for each other.
    $roleId = $pdo->query("SELECT id FROM roles WHERE name = 'administrator' FOR UPDATE")->fetchColumn();
    if ($roleId === false) {
        throw new RuntimeException('The database has no administrator role. Import database/install.sql first.');
    }
    $active = (int) $pdo->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'administrator' AND u.is_active = 1")->fetchColumn();
    if ($active > 0) {
        throw new RuntimeException('An active administrator already exists. Create further accounts in Users and roles.');
    }
    $taken = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
    $taken->execute(['email' => $email]);
    if ((int) $taken->fetchColumn() > 0) {
        throw new RuntimeException('An account with this email address already exists.');
    }
    $pdo->prepare(
        'INSERT INTO users (role_id, full_name, email, password_hash, is_active' . ($flagEnabled ? ', password_change_required' : '') . ')
         VALUES (:role, :name, :email, :hash, 1' . ($flagEnabled ? ', 1' : '') . ')'
    )->execute(['role' => (int) $roleId, 'name' => $name, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int) $pdo->lastInsertId();
    writeAudit($pdo, null, 'user.created', 'user', $userId, ['role' => 'administrator', 'via' => 'cli/create_admin.php']);
    $pdo->commit();
} catch (Throwable $error) {
    $pdo->rollBack();
    cliFail($error instanceof RuntimeException ? $error->getMessage() : 'The administrator could not be created.', 1);
}

if ($json) {
    cliOutput(['database' => DB_NAME, 'userId' => $userId, 'email' => $email, 'temporaryPassword' => $password, 'passwordChangeRequired' => $flagEnabled], true);
} else {
    echo 'Administrator created in database ', DB_NAME, '.', PHP_EOL;
    echo '  Email:     ', $email, PHP_EOL;
    echo '  Password:  ', $password, PHP_EOL;
    echo $flagEnabled
        ? '  This password is shown only now. You will be asked to choose a new one at the first sign-in.'
        : '  This password is shown only now. Change it in Profile after the first sign-in.', PHP_EOL;
}
exit(0);
