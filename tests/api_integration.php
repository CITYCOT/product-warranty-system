<?php
declare(strict_types=1);

/*
 * End-to-end API tests over HTTP against an ISOLATED, DISPOSABLE database.
 *
 * Usage:  C:\xampp\php\php.exe tests\api_integration.php
 *
 * What it does
 *   1. Refuses to run unless the target database is named "test" or ends in
 *      "_test". The application database (dammaanad_db) is never opened.
 *   2. Drops only the Dammaanad tables inside that test database, loads the
 *      Lab 05 schema (pinned commit) and runs pre-migration checks.
 *   3. Applies database/migrations/001-003 and runs the full Phase 2 suite.
 *   4. Compares the migrated schema with a fresh database/database.sql install
 *      and loads database/seed.sql into the fresh schema.
 *   5. Drops the Dammaanad tables again, leaving the test database empty.
 *
 * The API is served by the PHP built-in server with DB_NAME pointed at the
 * test database. Accounts use random passwords generated for this run; they
 * are never printed or stored.
 *
 * Environment (optional): TEST_DB_NAME (test), TEST_DB_USER (root),
 * TEST_DB_PASS (empty), TEST_DB_HOST (127.0.0.1), TEST_DB_PORT (3306),
 * MYSQL_CLI (C:\xampp\mysql\bin\mysql.exe), TEST_API_PORT (random).
 */

require __DIR__ . '/support.php';

$passed = 0;
$failed = 0;
$failures = [];

function check(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        echo "  PASS  {$name}\n";
        return;
    }
    $failed++;
    $failures[] = $name;
    echo "  FAIL  {$name}" . ($detail !== '' ? "  [{$detail}]" : '') . "\n";
}

function section(string $title): void
{
    echo "\n== {$title}\n";
}

final class Client
{
    private string $cookieFile;
    public ?string $csrf = null;
    public array $lastHeaders = [];

    public function __construct(private readonly string $base)
    {
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'dmd');
    }

    public function __destruct()
    {
        @unlink($this->cookieFile);
    }

    /** @return array{0:int,1:array|null} */
    public function request(string $method, string $path, ?array $body = null, bool $withCsrf = true): array
    {
        $curl = curl_init($this->base . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($withCsrf && $this->csrf !== null && $method !== 'GET') {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        $this->lastHeaders = [];
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HEADERFUNCTION => function ($curl, string $line): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $this->lastHeaders[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body === [] ? new stdClass() : $body));
        }
        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        return [$status, is_array($decoded) ? $decoded : null];
    }

    public function login(string $email, string $password): array
    {
        $this->csrf = null;
        [$status, $body] = $this->request('POST', '/auth/session', ['email' => $email, 'password' => $password]);
        if ($status === 200) {
            $this->csrf = $body['data']['csrfToken'] ?? null;
        }
        return [$status, $body];
    }
}

function code(?array $body): ?string
{
    return $body['error']['code'] ?? null;
}

function d(?array $body): array
{
    $data = $body['data'] ?? [];
    return is_array($data) ? $data : [];
}

function containsKeyRecursive(mixed $value, string $key): bool
{
    if (!is_array($value)) {
        return false;
    }
    foreach ($value as $k => $v) {
        if ($k === $key || containsKeyRecursive($v, $key)) {
            return true;
        }
    }
    return false;
}

/** Creates roles and accounts directly in the test database; returns ids and secrets in memory only. */
function seedAccounts(PDO $pdo, bool $withFlag): array
{
    $pdo->exec("INSERT INTO roles (id, name, description) VALUES (1, 'administrator', 'Administration'), (2, 'manager', 'Management'), (3, 'staff', 'Operations'), (4, 'customer', 'Customer access')");
    $accounts = [];
    $definitions = [
        'admin' => [1, 'Integration Administrator'],
        'manager' => [2, 'Integration Manager'],
        'staff' => [3, 'Integration Staff'],
        'customer' => [4, 'Integration Customer One'],
        'customer2' => [4, 'Integration Customer Two'],
        'roleless' => [null, 'Integration Roleless'],
    ];
    $insert = $pdo->prepare('INSERT INTO users (role_id, full_name, email, password_hash) VALUES (:role, :name, :email, :hash)');
    foreach ($definitions as $key => [$role, $name]) {
        $password = newPassword();
        $email = $key . '.' . bin2hex(random_bytes(3)) . '@integration.example.test';
        $insert->execute(['role' => $role, 'name' => $name, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
        $accounts[$key] = ['id' => (int) $pdo->lastInsertId(), 'email' => $email, 'password' => $password];
    }
    $customer = $pdo->prepare('INSERT INTO customers (user_id, full_name, phone, email) VALUES (:user, :name, :phone, :email)');
    foreach (['customer' => 'Integration Customer One', 'customer2' => 'Integration Customer Two'] as $key => $name) {
        $customer->execute(['user' => $accounts[$key]['id'], 'name' => $name, 'phone' => '+252610000000', 'email' => $key . '@contact.example.test']);
        $accounts[$key]['customerId'] = (int) $pdo->lastInsertId();
    }
    return $accounts;
}

// ---------------------------------------------------------------------------
$pdo = pdoTest($db);
$port = (int) (getenv('TEST_API_PORT') ?: random_int(18000, 18999));
$base = 'http://127.0.0.1:' . $port . '/lab3/api/v1';
[$server, $serverLog] = startServer($php, $root, $db, $port);
register_shutdown_function(static function () use (&$server, $pdo): void {
    stopServer($server);
    dropSchemaTables($pdo);
});

try {
    // =======================================================================
    section('Phase A - Lab 05 schema without migrations (fallback behaviour)');
    dropSchemaTables($pdo);
    $legacy = shell_exec('git -C ' . escapeshellarg($root) . ' show ' . LAB05_SCHEMA_COMMIT . ':database/database.sql');
    if (!is_string($legacy) || !str_contains($legacy, 'CREATE TABLE')) {
        echo "  SKIP  Lab 05 schema unavailable from git; phase A skipped\n";
        runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
        $accounts = seedAccounts($pdo, true);
    } else {
        runSqlScript($legacy, $db, $mysqlCli);
        $accounts = seedAccounts($pdo, false);
        $admin = new Client($base);
        [$s, $b] = $admin->login($accounts['admin']['email'], $accounts['admin']['password']);
        check('A: administrator signs in on unmigrated schema', $s === 200, (string) $s);
        [$s, $b] = $admin->request('GET', '/dashboard');
        $migrations = d($b)['system']['migrations'] ?? [];
        check('A: dashboard reports migrations as not applied', $s === 200 && ($migrations['001_warranty_transfer_links'] ?? null) === false && ($migrations['002_user_password_change_flag'] ?? null) === false, json_encode($migrations));
        [$s, $b] = $admin->request('GET', '/users');
        check('A: user directory works without password flag column', $s === 200 && (d($b)[0]['passwordChangeRequired'] ?? null) === false, (string) $s);
        [$s, $b] = $admin->request('GET', '/warranties?status=transferred');
        check('A: transferred filter returns empty list before migration', $s === 200 && d($b) === [], (string) $s);
        $staff = new Client($base);
        $staff->login($accounts['staff']['email'], $accounts['staff']['password']);
        [$s, $b] = $staff->request('POST', '/replacements/999/finalize', ['replacementProductItemId' => 1]);
        check('A: finalization refuses with 503 MIGRATION_REQUIRED', $s === 503 && code($b) === 'MIGRATION_REQUIRED', $s . ' ' . code($b));
        [$s, $b] = $admin->request('POST', '/users', ['fullName' => 'Legacy Staff', 'email' => 'legacy.staff@integration.example.test', 'roleId' => 3]);
        check('A: account creation works without password flag column', $s === 201 && isset(d($b)['temporaryPassword']), (string) $s);

        section('Migrations 001-003 on the Lab 05 schema (with data), applied twice');
        foreach ([1, 2] as $run) {
            foreach (glob($root . '/database/migrations/0*.sql') as $file) {
                runSqlScript((string) file_get_contents($file), $db, $mysqlCli);
            }
        }
        check('Migrations applied twice without error', true);
        [$s, $b] = $admin->request('GET', '/dashboard');
        $migrations = d($b)['system']['migrations'] ?? [];
        check('Dashboard reports all migrations applied', $s === 200 && !in_array(false, $migrations, true) && count($migrations) === 3, json_encode($migrations));
        $migratedFingerprint = schemaFingerprint($pdo);
    }

    // =======================================================================
    section('Authentication, roleless accounts and sessions');
    $anon = new Client($base);
    [$s, $b] = $anon->request('GET', '/health');
    check('Health endpoint', $s === 200 && (d($b)['database'] ?? '') === 'available', (string) $s);
    [$s, $b] = $anon->request('GET', '/warranties');
    check('Unauthenticated request returns 401', $s === 401, (string) $s);
    [$s, $b] = $anon->login('nobody@integration.example.test', 'Wrong-password-1');
    check('Unknown account returns 401 INVALID_CREDENTIALS', $s === 401 && code($b) === 'INVALID_CREDENTIALS', $s . ' ' . code($b));
    [$s, $b] = $anon->login($accounts['roleless']['email'], $accounts['roleless']['password']);
    check('Roleless account is rejected with 403 ACCOUNT_ROLE_REQUIRED', $s === 403 && code($b) === 'ACCOUNT_ROLE_REQUIRED', $s . ' ' . code($b));
    [$s, $b] = $anon->request('GET', '/me');
    check('Rejected roleless sign-in creates no session', $s === 401, (string) $s);

    $clients = [];
    foreach (['admin', 'manager', 'staff', 'customer', 'customer2'] as $key) {
        $clients[$key] = new Client($base);
        [$s, $b] = $clients[$key]->login($accounts[$key]['email'], $accounts[$key]['password']);
        check("Sign in as {$key}", $s === 200 && $clients[$key]->csrf !== null, (string) $s);
        if ($key === 'admin') {
            $cookie = strtolower($clients[$key]->lastHeaders['set-cookie'] ?? '');
            check('Session cookie is HttpOnly and SameSite=Strict', str_contains($cookie, 'httponly') && str_contains($cookie, 'samesite=strict'), $cookie === '' ? 'no cookie' : 'flags missing');
        }
        if ($key === 'customer') {
            $user = d($b)['user'] ?? [];
            check('Customer session includes customerId', ($user['customerId'] ?? null) === $accounts['customer']['customerId'], json_encode($user['customerId'] ?? null));
            check('Session response keeps legacy full_name and adds fullName', isset($user['full_name'], $user['fullName']));
            check('Session response never includes password hash', !containsKeyRecursive($b, 'password_hash') && !containsKeyRecursive($b, 'passwordHash'));
        }
    }
    [$admin, $manager, $staff, $customer, $customer2] = [$clients['admin'], $clients['manager'], $clients['staff'], $clients['customer'], $clients['customer2']];
    [$s, $b] = $customer->request('GET', '/me');
    check('GET /me returns customerId and role', $s === 200 && (d($b)['customerId'] ?? null) === $accounts['customer']['customerId'] && (d($b)['role'] ?? null) === 'customer', (string) $s);
    [$s, $b] = $staff->request('POST', '/customers', ['fullName' => 'No Csrf'], false);
    check('Write without CSRF token is refused', $s === 403 && code($b) === 'CSRF_TOKEN_REQUIRED', $s . ' ' . code($b));
    [$s, $b] = $admin->request('PUT', '/users');
    check('Unsupported method returns 405 with Allow header', $s === 405 && ($admin->lastHeaders['allow'] ?? '') === 'GET, POST', $s . ' ' . ($admin->lastHeaders['allow'] ?? ''));

    // =======================================================================
    section('User directory and account management');
    [$s, $b] = $admin->request('GET', '/users?limit=100');
    check('Administrator lists users', $s === 200 && count(d($b)) >= 6, (string) $s);
    check('User list never exposes password hashes', !containsKeyRecursive($b, 'password_hash') && !containsKeyRecursive($b, 'passwordHash'));
    [$s, $b] = $admin->request('GET', '/users?role=none');
    check('Filter users without a role', $s === 200 && in_array($accounts['roleless']['id'], array_column(d($b), 'id'), true), (string) $s);
    [$s, $b] = $admin->request('GET', '/users?q=' . rawurlencode('Customer Two'));
    check('Search users by name', $s === 200 && count(d($b)) === 1 && d($b)[0]['customerId'] === $accounts['customer2']['customerId'], (string) $s);
    [$s, $b] = $admin->request('GET', '/users/' . $accounts['customer']['id']);
    check('Show one user', $s === 200 && d($b)['email'] === $accounts['customer']['email'], (string) $s);
    foreach (['manager' => $manager, 'staff' => $staff, 'customer' => $customer] as $role => $client) {
        [$s] = $client->request('GET', '/users');
        check("{$role} cannot list users", $s === 403, (string) $s);
    }
    [$s, $b] = $admin->request('POST', '/users', ['fullName' => 'New Staff Member', 'email' => 'new.staff@integration.example.test', 'roleId' => 3]);
    $newStaff = d($b);
    check('Administrator creates a staff account with a one-time temporary password', $s === 201 && strlen((string) ($newStaff['temporaryPassword'] ?? '')) >= 12 && ($newStaff['passwordChangeRequired'] ?? null) === true, (string) $s);
    [$s, $b] = $admin->request('POST', '/users', ['fullName' => 'Duplicate', 'email' => 'NEW.STAFF@integration.example.test', 'roleId' => 3]);
    check('Duplicate sign-in email is refused (409 EMAIL_IN_USE)', $s === 409 && code($b) === 'EMAIL_IN_USE', $s . ' ' . code($b));
    [$s, $b] = $admin->request('POST', '/users', ['fullName' => 'Unlinked', 'email' => 'unlinked@integration.example.test', 'roleId' => 4]);
    check('Customer account requires a customer record', $s === 422, (string) $s);
    [$s, $b] = $admin->request('POST', '/users', ['email' => 'steal@integration.example.test', 'roleId' => 4, 'customerId' => $accounts['customer']['customerId']]);
    check('Customer record already linked is refused (409 CUSTOMER_ALREADY_LINKED)', $s === 409 && code($b) === 'CUSTOMER_ALREADY_LINKED', $s . ' ' . code($b));

    $newStaffClient = new Client($base);
    [$s, $b] = $newStaffClient->login('new.staff@integration.example.test', (string) $newStaff['temporaryPassword']);
    check('New account signs in with temporary password and must change it', $s === 200 && (d($b)['user']['passwordChangeRequired'] ?? null) === true, (string) $s);
    [$s, $b] = $admin->request('PATCH', '/users/' . $accounts['admin']['id'], ['isActive' => false]);
    check('Administrator cannot deactivate own account', $s === 409 && code($b) === 'CANNOT_DEACTIVATE_SELF', $s . ' ' . code($b));
    [$s, $b] = $admin->request('DELETE', '/users/' . $accounts['admin']['id'] . '/role');
    check('Last active administrator keeps the role (409 LAST_ADMINISTRATOR)', $s === 409 && code($b) === 'LAST_ADMINISTRATOR', $s . ' ' . code($b));
    [$s, $b] = $admin->request('PUT', '/users/' . $accounts['admin']['id'] . '/role', ['roleId' => 2]);
    check('Last active administrator cannot be demoted', $s === 409 && code($b) === 'LAST_ADMINISTRATOR', $s . ' ' . code($b));
    [$s, $b] = $admin->request('PATCH', '/users/' . $newStaff['id'], ['isActive' => false]);
    check('Administrator deactivates an account', $s === 200 && d($b)['isActive'] === false, (string) $s);
    [$s, $b] = $newStaffClient->request('GET', '/me');
    check('Deactivated account session is ended', $s === 401, (string) $s);
    [$s, $b] = $newStaffClient->login('new.staff@integration.example.test', (string) $newStaff['temporaryPassword']);
    check('Deactivated account cannot sign in', $s === 401, (string) $s);
    [$s, $b] = $admin->request('PATCH', '/users/' . $newStaff['id'], ['isActive' => true, 'fullName' => 'Renamed Staff Member']);
    check('Administrator reactivates and renames an account', $s === 200 && d($b)['isActive'] === true && d($b)['fullName'] === 'Renamed Staff Member', (string) $s);
    $newStaffClient->login('new.staff@integration.example.test', (string) $newStaff['temporaryPassword']);
    [$s, $b] = $admin->request('PUT', '/users/' . $newStaff['id'] . '/role', ['roleId' => 2]);
    check('Administrator changes a role', $s === 200, (string) $s);
    [$s, $b] = $newStaffClient->request('GET', '/me');
    check('Role change ends the existing session (401 SESSION_REVOKED)', $s === 401 && code($b) === 'SESSION_REVOKED', $s . ' ' . code($b));
    [$s, $b] = $admin->request('POST', '/users/' . $newStaff['id'] . '/password-reset', []);
    $reset = d($b);
    check('Administrator-assisted password reset returns a temporary password once', $s === 200 && strlen((string) ($reset['temporaryPassword'] ?? '')) >= 12 && $reset['temporaryPassword'] !== $newStaff['temporaryPassword'], (string) $s);
    [$s] = $newStaffClient->login('new.staff@integration.example.test', (string) $newStaff['temporaryPassword']);
    check('Old temporary password stops working after reset', $s === 401, (string) $s);
    [$s] = $newStaffClient->login('new.staff@integration.example.test', (string) $reset['temporaryPassword']);
    check('New temporary password works', $s === 200, (string) $s);
    [$s, $b] = $admin->request('POST', '/users/' . $accounts['admin']['id'] . '/password-reset', []);
    check('Administrator cannot reset own password this way', $s === 409 && code($b) === 'SELF_RESET_NOT_ALLOWED', $s . ' ' . code($b));
    [$s, $b] = $manager->request('POST', '/users/' . $accounts['staff']['id'] . '/password-reset', []);
    check('Manager cannot reset passwords', $s === 403, (string) $s);

    // Link an unlinked customer record to a new customer account.
    [$s, $b] = $staff->request('POST', '/customers', ['fullName' => 'Cabdi Integration', 'phone' => '+252615555555']);
    $linkCustomerId = (int) (d($b)['id'] ?? 0);
    [$s, $b] = $admin->request('POST', '/users', ['email' => 'cabdi@integration.example.test', 'roleId' => 4, 'customerId' => $linkCustomerId]);
    check('Customer account created and linked to an existing customer record', $s === 201 && d($b)['customerId'] === $linkCustomerId && d($b)['fullName'] === 'Cabdi Integration', (string) $s);

    // =======================================================================
    section('Profile and password (B8)');
    [$s, $b] = $customer->request('PATCH', '/me', ['fullName' => 'Integration Customer Renamed', 'phone' => '+252617777777']);
    check('Customer updates profile name and phone', $s === 200 && d($b)['fullName'] === 'Integration Customer Renamed', (string) $s);
    [$s, $b] = $staff->request('GET', '/customers/' . $accounts['customer']['customerId']);
    check('Profile name is synchronised to the linked customer record', $s === 200 && (d($b)['fullName'] ?? d($b)['full_name'] ?? null) === 'Integration Customer Renamed', json_encode(d($b)['fullName'] ?? null));
    [$s, $b] = $customer->request('PATCH', '/me', ['email' => 'changed@integration.example.test']);
    check('Sign-in email change requires the current password', in_array($s, [403, 422], true), (string) $s);
    [$s, $b] = $customer->request('PATCH', '/me', ['email' => 'changed@integration.example.test', 'currentPassword' => 'wrong-password']);
    check('Wrong current password is refused (403 REAUTHENTICATION_FAILED)', $s === 403 && code($b) === 'REAUTHENTICATION_FAILED', $s . ' ' . code($b));
    [$s, $b] = $customer->request('PATCH', '/me', ['role' => 'administrator']);
    check('Profile cannot change role', $s === 422, (string) $s);
    [$s, $b] = $staff->request('PATCH', '/me', ['contactEmail' => 'x@example.test']);
    check('Contact email applies only to customer profiles', $s === 422, (string) $s);
    [$s, $b] = $customer->request('POST', '/me/password', ['currentPassword' => $accounts['customer']['password'], 'newPassword' => 'short']);
    check('Weak new password is refused', $s === 422, (string) $s);
    $customerNewPassword = newPassword();
    $otherCustomerSession = new Client($base);
    $otherCustomerSession->login($accounts['customer']['email'], $accounts['customer']['password']);
    [$s, $b] = $customer->request('POST', '/me/password', ['currentPassword' => $accounts['customer']['password'], 'newPassword' => $customerNewPassword]);
    check('Customer changes password', $s === 200 && (d($b)['passwordChanged'] ?? false) === true, (string) $s);
    [$s] = $customer->request('GET', '/me');
    check('Current session stays signed in after password change', $s === 200, (string) $s);
    [$s, $b] = $otherCustomerSession->request('GET', '/me');
    check('Other sessions end after password change', $s === 401, (string) $s);
    [$s] = (new Client($base))->login($accounts['customer']['email'], $accounts['customer']['password']);
    check('Old password no longer signs in', $s === 401, (string) $s);
    $accounts['customer']['password'] = $customerNewPassword;

    // =======================================================================
    section('Customers and products (permission matrix)');
    [$s] = $admin->request('GET', '/customers');
    check('Administrator reads customers', $s === 200, (string) $s);
    [$s] = $admin->request('POST', '/customers', ['fullName' => 'Admin Created']);
    check('Administrator cannot create customers', $s === 403, (string) $s);
    [$s] = $admin->request('PATCH', '/customers/' . $linkCustomerId, ['phone' => '+252610101010']);
    check('Administrator cannot edit customers', $s === 403, (string) $s);
    [$s, $b] = $manager->request('PATCH', '/customers/' . $linkCustomerId, ['fullName' => 'Cabdi Integration Updated']);
    check('Manager updates a customer', $s === 200, (string) $s);
    [$s, $b] = $admin->request('GET', '/users?q=cabdi%40integration');
    check('Customer record rename syncs the linked account name', $s === 200 && (d($b)[0]['fullName'] ?? null) === 'Cabdi Integration Updated', json_encode(d($b)[0]['fullName'] ?? null));
    [$s] = $customer->request('GET', '/customers');
    check('Customer cannot list customers', $s === 403, (string) $s);
    [$s, $b] = $customer2->request('GET', '/customers/' . $accounts['customer']['customerId']);
    check('Customer cannot read another customer record', in_array($s, [403, 404], true), (string) $s);

    $suffix = bin2hex(random_bytes(3));
    [$s, $b] = $staff->request('POST', '/products', ['sku' => 'INT-PHONE-' . $suffix, 'brand' => 'Integration', 'model' => 'Phone X', 'category' => 'Smartphone']);
    $productId = (int) (d($b)['id'] ?? 0);
    check('Staff creates a product', $s === 201 && $productId > 0, (string) $s);
    [$s, $b] = $manager->request('POST', '/products', ['sku' => 'INT-TAB-' . $suffix, 'brand' => 'Integration', 'model' => 'Tablet Y', 'category' => 'Tablet']);
    $otherProductId = (int) (d($b)['id'] ?? 0);
    check('Manager creates a product', $s === 201 && $otherProductId > 0, (string) $s);
    [$s] = $manager->request('PATCH', '/products/' . $productId, ['description' => 'Integration test handset']);
    check('Manager updates a product', $s === 200, (string) $s);
    [$s] = $admin->request('PATCH', '/products/' . $productId, ['description' => 'Admin edit']);
    check('Administrator cannot edit products', $s === 403, (string) $s);
    [$s] = $admin->request('POST', '/products', ['sku' => 'ADM-' . $suffix, 'brand' => 'A', 'model' => 'B', 'category' => 'C']);
    check('Administrator cannot create products', $s === 403, (string) $s);
    [$s] = $customer->request('GET', '/products/' . $productId);
    check('Customer reads the product catalog', $s === 200, (string) $s);

    // =======================================================================
    section('Product items');
    $items = [];
    foreach (['one', 'two', 'three', 'four'] as $index => $label) {
        $imei = '35' . str_pad((string) random_int(0, 9999999999999), 13, '0', STR_PAD_LEFT);
        [$s, $b] = $staff->request('POST', '/products/' . $productId . '/items', ['serialNumber' => 'INT-' . $suffix . '-' . $label, 'imei' => $imei]);
        $items[$label] = ['id' => (int) (d($b)['id'] ?? 0), 'imei' => $imei, 'serial' => 'INT-' . $suffix . '-' . $label];
        check("Staff registers item {$label}", $s === 201, (string) $s);
    }
    [$s, $b] = $staff->request('POST', '/products/' . $otherProductId . '/items', ['serialNumber' => 'INT-' . $suffix . '-tablet']);
    $tabletItemId = (int) (d($b)['id'] ?? 0);
    [$s, $b] = $admin->request('POST', '/products/' . $productId . '/items', ['serialNumber' => 'ADM-' . $suffix]);
    check('Administrator cannot register items', $s === 403, (string) $s);
    [$s, $b] = $staff->request('GET', '/product-items?imei=' . $items['one']['imei']);
    check('Look up item by IMEI', $s === 200 && count(d($b)) === 1 && d($b)[0]['id'] === $items['one']['id'], (string) $s);
    [$s, $b] = $staff->request('GET', '/product-items?serialNumber=' . rawurlencode($items['two']['serial']));
    check('Look up item by serial number', $s === 200 && count(d($b)) === 1, (string) $s);
    [$s, $b] = $manager->request('GET', '/product-items?q=' . rawurlencode('INT-' . $suffix) . '&limit=2');
    check('Search items with pagination', $s === 200 && count(d($b)) === 2 && ($b['meta']['total'] ?? 0) === 5, json_encode($b['meta'] ?? null));
    [$s, $b] = $admin->request('GET', '/products/' . $productId . '/items?availability=in_stock');
    check('Administrator lists items for a product filtered by availability', $s === 200 && count(d($b)) === 4 && d($b)[0]['eligibility']['warrantyRegistration'] === true, (string) $s);
    [$s, $b] = $staff->request('GET', '/product-items?imei=123');
    check('Invalid IMEI filter is refused', $s === 422, (string) $s);
    [$s] = $customer->request('GET', '/product-items');
    check('Customer cannot browse product items', $s === 403, (string) $s);
    [$s] = $staff->request('GET', '/products/999999/items');
    check('Items of unknown product return 404', $s === 404, (string) $s);

    // =======================================================================
    section('Warranties, duplicate coverage and QR reissue (B7)');
    $today = gmdate('Y-m-d');
    $warrantyBody = fn (int $customerId, int $itemId): array => [
        'customerId' => $customerId, 'productItemId' => $itemId, 'purchaseDate' => $today,
        'coverageStart' => $today, 'coverageDurationDays' => 365, 'receiptReference' => 'INT-RCPT-' . $itemId,
    ];
    [$s, $b] = $staff->request('POST', '/warranties', $warrantyBody($accounts['customer']['customerId'], $items['one']['id']));
    $w1 = d($b);
    check('Staff registers a warranty with a printable verification URL', $s === 201 && str_contains((string) ($w1['qr']['verificationUrl'] ?? ''), '#token=' . ($w1['qr']['opaqueToken'] ?? 'x')), (string) $s);
    [$s, $b] = $manager->request('POST', '/warranties', $warrantyBody($accounts['customer']['customerId'], $items['one']['id']));
    check('Duplicate overlapping warranty is refused (409 WARRANTY_OVERLAP)', $s === 409 && code($b) === 'WARRANTY_OVERLAP', $s . ' ' . code($b));
    [$s] = $admin->request('POST', '/warranties', $warrantyBody($accounts['customer']['customerId'], $items['four']['id']));
    check('Administrator cannot register warranties', $s === 403, (string) $s);
    [$s, $b] = $staff->request('GET', '/warranties?status=active');
    check('Warranty status filter', $s === 200 && in_array($w1['id'], array_column(d($b), 'id'), true), (string) $s);
    [$s] = $staff->request('GET', '/warranties?status=unknown');
    check('Unknown warranty status filter is refused', $s === 422, (string) $s);
    [$s, $b] = $customer2->request('GET', '/warranties/' . $w1['id']);
    check('Customer cannot read another customer\'s warranty', $s === 404, (string) $s);
    [$s, $b] = $staff->request('GET', '/product-items/' . $items['one']['id']);
    check('Item detail shows current warranty', $s === 200 && d($b)['availability'] === 'under_warranty' && d($b)['currentWarrantyId'] === $w1['id'] && count(d($b)['warranties']) === 1, (string) $s);

    [$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => $w1['qr']['opaqueToken']]);
    check('Public QR verification returns status only', $s === 200 && d($b)['warrantyStatus'] === 'active' && !isset(d($b)['customerName']), (string) $s);
    [$s, $b] = $customer2->request('POST', '/warranties/' . $w1['id'] . '/qr-token', []);
    check('Non-owner customer cannot reissue a QR code', $s === 404, (string) $s);
    [$s, $b] = $admin->request('POST', '/warranties/' . $w1['id'] . '/qr-token', []);
    check('Administrator cannot reissue a QR code', $s === 403, (string) $s);
    [$s, $b] = $customer->request('POST', '/warranties/' . $w1['id'] . '/qr-token', []);
    $reissued = d($b);
    check('Owning customer reissues the QR code', $s === 201 && ($reissued['previousCodeInvalidated'] ?? false) === true && preg_match('/^[a-f0-9]{64}$/', (string) ($reissued['qr']['opaqueToken'] ?? '')) === 1, (string) $s);
    [$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => $w1['qr']['opaqueToken']]);
    check('Previous QR token no longer verifies', $s === 404 && code($b) === 'QR_NOT_FOUND', $s . ' ' . code($b));
    [$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => $reissued['qr']['opaqueToken']]);
    check('New QR token verifies', $s === 200 && d($b)['warrantyStatus'] === 'active', (string) $s);
    $stored = $pdo->query('SELECT qr_token_hash FROM warranties WHERE id = ' . (int) $w1['id'])->fetchColumn();
    check('Database stores only the token hash', $stored === hash('sha256', $reissued['qr']['opaqueToken']) && $stored !== $reissued['qr']['opaqueToken']);
    $auditLeak = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE '%" . substr($reissued['qr']['opaqueToken'], 0, 16) . "%'")->fetchColumn();
    check('Audit log does not contain the token', $auditLeak === 0);
    $w1Token = $reissued['qr']['opaqueToken'];
    [$s] = $staff->request('POST', '/warranties/' . $w1['id'] . '/qr-token', []);
    [$s] = $manager->request('POST', '/warranties/' . $w1['id'] . '/qr-token', []);
    [$s, $b] = $staff->request('POST', '/warranties/' . $w1['id'] . '/qr-token', []);
    check('QR reissue is limited per warranty per day (429 RATE_LIMITED)', $s === 429 && code($b) === 'RATE_LIMITED' && isset($staff->lastHeaders['retry-after']), $s . ' ' . code($b));
    $w1Token = null; // latest token was not captured; QR checks below use other warranties

    // =======================================================================
    section('Claims and validated transitions');
    [$s, $b] = $manager->request('POST', '/warranties/' . $w1['id'] . '/claims', ['description' => 'Manager attempt']);
    check('Manager cannot submit claims', $s === 403, (string) $s);
    [$s, $b] = $customer2->request('POST', '/warranties/' . $w1['id'] . '/claims', ['description' => 'Not my warranty']);
    check('Customer cannot claim another customer\'s warranty', $s === 404, (string) $s);
    [$s, $b] = $customer->request('POST', '/warranties/' . $w1['id'] . '/claims', ['description' => 'Screen flickers after update.']);
    $claim1 = d($b);
    check('Customer submits a claim on own warranty', $s === 201 && $claim1['status'] === 'submitted' && !isset($claim1['submittedBy']), (string) $s);
    [$s, $b] = $customer2->request('GET', '/claims/' . $claim1['id']);
    check('Customer cannot read another customer\'s claim', in_array($s, [403, 404], true), (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim1['id'] . '/status', ['status' => 'resolved']);
    check('Submitted claim cannot be resolved (409 INVALID_STATE)', $s === 409 && code($b) === 'INVALID_STATE', $s . ' ' . code($b));
    [$s, $b] = $staff->request('POST', '/claims/' . $claim1['id'] . '/status', ['status' => 'in_repair']);
    check('Status endpoint accepts only resolved or closed', $s === 422, (string) $s);
    [$s, $b] = $admin->request('POST', '/claims/' . $claim1['id'] . '/decision', ['decision' => 'approved']);
    check('Administrator cannot decide claims', $s === 403, (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim1['id'] . '/decision', ['decision' => 'approved']);
    check('Staff approves a claim', $s === 200 && d($b)['status'] === 'approved' && d($b)['allowedTransitions'] === ['resolved'], (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim1['id'] . '/status', ['status' => 'closed']);
    check('Approved claim cannot be closed directly', $s === 409 && code($b) === 'INVALID_STATE', $s . ' ' . code($b));

    // =======================================================================
    section('Repairs');
    [$s, $b] = $customer->request('POST', '/claims/' . $claim1['id'] . '/repairs', ['notes' => 'x']);
    check('Customer cannot open repairs', $s === 403, (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim1['id'] . '/repairs', ['notes' => 'Internal: replace display flex cable.']);
    $repair1 = d($b);
    check('Staff opens a repair (claim moves to in_repair)', $s === 201 && $repair1['status'] === 'requested', (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim1['id'] . '/status', ['status' => 'resolved']);
    check('Claim with open repair cannot be resolved (409 CLAIM_HAS_OPEN_WORK)', $s === 409 && code($b) === 'CLAIM_HAS_OPEN_WORK', $s . ' ' . code($b));
    [$s, $b] = $manager->request('PATCH', '/repairs/' . $repair1['id'], ['status' => 'in_progress']);
    check('Manager updates repair', $s === 200 && d($b)['status'] === 'in_progress', (string) $s);
    [$s, $b] = $staff->request('PATCH', '/repairs/' . $repair1['id'], ['status' => 'completed']);
    check('Staff completes repair', $s === 200 && d($b)['completedAt'] !== null, (string) $s);
    [$s, $b] = $staff->request('PATCH', '/repairs/' . $repair1['id'], ['status' => 'requested']);
    check('Completed repair cannot reopen', $s === 409, (string) $s);
    [$s, $b] = $customer->request('GET', '/repairs');
    check('Customer lists own repairs without internal notes', $s === 200 && count(d($b)) === 1 && !array_key_exists('notes', d($b)[0]) && !array_key_exists('createdBy', d($b)[0]), (string) $s);
    [$s, $b] = $customer2->request('GET', '/repairs');
    check('Other customer sees no repairs', $s === 200 && d($b) === [] && ($b['meta']['total'] ?? -1) === 0, (string) $s);
    [$s, $b] = $customer2->request('GET', '/repairs/' . $repair1['id']);
    check('Other customer cannot open the repair', $s === 404, (string) $s);
    [$s, $b] = $admin->request('GET', '/repairs?status=completed&q=' . rawurlencode('Customer Renamed'));
    check('Administrator lists repairs with status and search filters', $s === 200 && count(d($b)) === 1 && d($b)[0]['notes'] !== null && d($b)[0]['product']['id'] === $productId, (string) $s);
    [$s, $b] = $staff->request('GET', '/repairs/' . $repair1['id']);
    check('Repair detail includes history', $s === 200 && count(d($b)['history'] ?? []) === 3 && d($b)['history'][0]['event'] === 'opened', (string) $s);
    [$s] = $staff->request('GET', '/repairs?status=broken');
    check('Unknown repair status filter is refused', $s === 422, (string) $s);
    [$s, $b] = $customer->request('GET', '/claims/' . $claim1['id']);
    check('Claim detail includes repairs (customer view without notes)', $s === 200 && count(d($b)['repairs']) === 1 && !array_key_exists('notes', d($b)['repairs'][0]) && d($b)['replacements'] === [], (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim1['id'] . '/status', ['status' => 'resolved', 'reason' => 'Repaired and returned.']);
    check('Claim resolved after repair completes', $s === 200 && d($b)['status'] === 'resolved', (string) $s);
    [$s, $b] = $manager->request('POST', '/claims/' . $claim1['id'] . '/status', ['status' => 'closed']);
    check('Resolved claim closed', $s === 200 && d($b)['status'] === 'closed' && count(d($b)['history']) === 5, (string) $s);
    [$s, $b] = $manager->request('POST', '/claims/' . $claim1['id'] . '/status', ['status' => 'closed']);
    check('Closed claim cannot change again', $s === 409, (string) $s);

    // =======================================================================
    section('Replacements, eligibility and warranty transfer (B3)');
    [$s, $b] = $staff->request('POST', '/warranties', $warrantyBody($accounts['customer']['customerId'], $items['two']['id']));
    $w2 = d($b);
    check('Second warranty registered', $s === 201, (string) $s);
    [$s, $b] = $staff->request('POST', '/warranties/' . $w2['id'] . '/claims', ['description' => 'Battery swelling.']);
    $claim2 = d($b);
    check('Staff submits a claim for the customer', $s === 201, (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim2['id'] . '/replacements', []);
    check('Replacement needs an approved claim (409 CLAIM_NOT_ELIGIBLE)', $s === 409 && code($b) === 'CLAIM_NOT_ELIGIBLE', $s . ' ' . code($b));
    $manager->request('POST', '/claims/' . $claim2['id'] . '/decision', ['decision' => 'approved']);
    [$s] = $manager->request('POST', '/claims/' . $claim2['id'] . '/replacements', []);
    check('Manager cannot request replacements', $s === 403, (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim2['id'] . '/replacements', []);
    $replacement = d($b);
    check('Staff requests a replacement', $s === 201 && $replacement['status'] === 'pending', (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim2['id'] . '/replacements', []);
    check('Second replacement request is refused', $s === 409 && code($b) === 'REPLACEMENT_EXISTS', $s . ' ' . code($b));
    [$s, $b] = $staff->request('POST', '/replacements/' . $replacement['id'] . '/finalize', ['replacementProductItemId' => $items['three']['id']]);
    check('Pending replacement cannot be finalized (409 APPROVAL_REQUIRED)', $s === 409 && code($b) === 'APPROVAL_REQUIRED', $s . ' ' . code($b));
    [$s] = $staff->request('POST', '/replacements/' . $replacement['id'] . '/decision', ['decision' => 'approved']);
    check('Staff cannot approve replacements', $s === 403, (string) $s);
    [$s] = $admin->request('POST', '/replacements/' . $replacement['id'] . '/decision', ['decision' => 'approved']);
    check('Administrator cannot approve replacements', $s === 403, (string) $s);
    [$s, $b] = $manager->request('POST', '/replacements/' . $replacement['id'] . '/decision', ['decision' => 'approved']);
    check('Manager approves the replacement', $s === 200 && d($b)['status'] === 'approved', (string) $s);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim2['id'] . '/status', ['status' => 'resolved']);
    check('Claim with unfinished replacement cannot be resolved', $s === 409 && code($b) === 'CLAIM_HAS_OPEN_WORK', $s . ' ' . code($b));
    [$s] = $manager->request('POST', '/replacements/' . $replacement['id'] . '/finalize', ['replacementProductItemId' => $items['three']['id']]);
    check('Manager cannot finalize replacements', $s === 403, (string) $s);
    [$s] = $admin->request('POST', '/replacements/' . $replacement['id'] . '/finalize', ['replacementProductItemId' => $items['three']['id']]);
    check('Administrator cannot finalize replacements', $s === 403, (string) $s);
    [$s, $b] = $staff->request('POST', '/replacements/' . $replacement['id'] . '/finalize', ['replacementProductItemId' => $tabletItemId]);
    check('Replacement item must be the same model', $s === 422, (string) $s);
    [$s, $b] = $staff->request('POST', '/replacements/' . $replacement['id'] . '/finalize', ['replacementProductItemId' => $items['one']['id']]);
    check('Item already under warranty cannot be issued', $s === 409 && code($b) === 'REPLACEMENT_ITEM_UNAVAILABLE', $s . ' ' . code($b));
    [$s, $b] = $staff->request('POST', '/replacements/' . $replacement['id'] . '/finalize', ['replacementProductItemId' => $items['two']['id']]);
    check('Original item cannot be issued as its own replacement', $s === 422, (string) $s);
    [$s, $b] = $staff->request('POST', '/replacements/' . $replacement['id'] . '/finalize', ['replacementProductItemId' => $items['three']['id']]);
    $final = d($b);
    $transfer = $final['transfer'] ?? [];
    check('Staff finalizes and coverage transfers', $s === 200 && $final['status'] === 'finalized' && ($transfer['originalWarrantyId'] ?? 0) === $w2['id'] && ($transfer['replacementWarrantyId'] ?? 0) > 0, $s . ' ' . json_encode($b['error'] ?? null));
    check('Transferred coverage keeps the original expiry date', ($transfer['expiresOn'] ?? '') === $w2['expiresOn'] && ($transfer['coverageStart'] ?? '') === $today, json_encode($transfer));
    check('Finalization returns the new QR code once', str_contains((string) ($transfer['qr']['verificationUrl'] ?? ''), '#token='), json_encode(array_keys($transfer['qr'] ?? [])));
    $w3Id = (int) ($transfer['replacementWarrantyId'] ?? 0);
    [$s, $b] = $staff->request('POST', '/replacements/' . $replacement['id'] . '/finalize', ['replacementProductItemId' => $items['four']['id']]);
    check('Replacement cannot be finalized twice', $s === 409, (string) $s);
    [$s, $b] = $customer->request('GET', '/warranties/' . $w2['id']);
    check('Original warranty is kept and marked transferred', $s === 200 && d($b)['status'] === 'transferred' && d($b)['transferredToWarrantyId'] === $w3Id && d($b)['transferredAt'] !== null, json_encode(d($b)['status'] ?? null));
    [$s, $b] = $customer->request('GET', '/warranties/' . $w3Id);
    check('Replacement warranty is active, owned by the same customer, linked to the original', $s === 200 && d($b)['status'] === 'active' && d($b)['transferredFromWarrantyId'] === $w2['id'] && d($b)['productItemId'] === $items['three']['id'] && d($b)['expiresOn'] === $w2['expiresOn'], (string) $s);
    [$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => $w2['qr']['opaqueToken']]);
    check('Original QR reports transferred without an expiry date', $s === 200 && d($b)['warrantyStatus'] === 'transferred' && d($b)['expiresOn'] === null, (string) $s);
    [$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => $transfer['qr']['opaqueToken'] ?? '']);
    check('Replacement QR verifies as active', $s === 200 && d($b)['warrantyStatus'] === 'active', (string) $s);
    [$s, $b] = $customer->request('POST', '/warranties/' . $w2['id'] . '/claims', ['description' => 'Claim on old unit']);
    check('Transferred warranty cannot receive claims', $s === 409 && code($b) === 'WARRANTY_NOT_ACTIVE', $s . ' ' . code($b));
    [$s, $b] = $manager->request('POST', '/warranties/' . $w2['id'] . '/revoke', []);
    check('Transferred warranty cannot be revoked (409 WARRANTY_TRANSFERRED)', $s === 409 && code($b) === 'WARRANTY_TRANSFERRED', $s . ' ' . code($b));
    [$s, $b] = $customer->request('POST', '/warranties/' . $w2['id'] . '/qr-token', []);
    check('Transferred warranty cannot get a new QR code', $s === 409 && code($b) === 'WARRANTY_TRANSFERRED', $s . ' ' . code($b));
    [$s, $b] = $staff->request('POST', '/warranties', $warrantyBody($accounts['customer2']['customerId'], $items['three']['id']));
    check('Replacement unit cannot get duplicate active coverage', $s === 409 && code($b) === 'WARRANTY_OVERLAP', $s . ' ' . code($b));
    [$s, $b] = $staff->request('GET', '/claims/' . $claim2['id']);
    check('Claim resolved by finalization; detail lists the replacement and new warranty', $s === 200 && d($b)['status'] === 'resolved' && (d($b)['replacements'][0]['replacementWarrantyId'] ?? 0) === $w3Id, (string) $s);
    [$s, $b] = $staff->request('GET', '/product-items/' . $items['three']['id']);
    check('Replacement unit shows issuing replacement and new warranty', $s === 200 && d($b)['issuedAsReplacement'] === true && d($b)['currentWarrantyId'] === $w3Id && (d($b)['issuedByReplacement']['id'] ?? 0) === $replacement['id'], (string) $s);
    $audit = $pdo->query("SELECT action FROM audit_logs WHERE (entity_type = 'replacement' AND entity_id = " . (int) $replacement['id'] . ") OR (entity_type = 'warranty' AND entity_id IN (" . (int) $w2['id'] . ',' . $w3Id . "))")->fetchAll(PDO::FETCH_COLUMN);
    check('Transfer is audited', in_array('replacement.finalized', $audit, true) && in_array('warranty.transferred', $audit, true) && in_array('warranty.registered_by_transfer', $audit, true), implode(',', $audit));

    [$s, $b] = $customer->request('GET', '/replacements');
    check('Customer lists own replacements without staff identities', $s === 200 && count(d($b)) === 1 && d($b)[0]['replacementWarrantyId'] === $w3Id && !array_key_exists('requestedBy', d($b)[0]), (string) $s);
    [$s, $b] = $customer2->request('GET', '/replacements/' . $replacement['id']);
    check('Other customer cannot open the replacement', $s === 404, (string) $s);
    [$s, $b] = $manager->request('GET', '/replacements?status=finalized');
    check('Manager lists replacements by status', $s === 200 && count(d($b)) === 1 && d($b)[0]['originalImei'] === $items['two']['imei'] && d($b)[0]['replacementImei'] === $items['three']['imei'], (string) $s);
    [$s, $b] = $admin->request('GET', '/replacements/' . $replacement['id']);
    check('Administrator reads replacement detail', $s === 200 && d($b)['requestedBy'] === $accounts['staff']['id'], (string) $s);
    [$s, $b] = $staff->request('GET', '/product-items?availability=in_stock&productId=' . $productId);
    check('Only never-issued units remain in stock', $s === 200 && array_column(d($b), 'id') === [$items['four']['id']], json_encode(array_column(d($b), 'id')));

    // Rejected replacement path
    [$s, $b] = $staff->request('POST', '/warranties', $warrantyBody($accounts['customer2']['customerId'], $items['four']['id']));
    $w4 = d($b);
    [$s, $b] = $customer2->request('POST', '/warranties/' . $w4['id'] . '/claims', ['description' => 'Speaker crackles.']);
    $claim4 = d($b);
    $staff->request('POST', '/claims/' . $claim4['id'] . '/decision', ['decision' => 'approved']);
    [$s, $b] = $staff->request('POST', '/claims/' . $claim4['id'] . '/replacements', []);
    $replacement4 = d($b);
    [$s, $b] = $manager->request('POST', '/replacements/' . $replacement4['id'] . '/decision', ['decision' => 'rejected']);
    check('Rejection needs a reason', $s === 422, (string) $s);
    [$s, $b] = $manager->request('POST', '/replacements/' . $replacement4['id'] . '/decision', ['decision' => 'rejected', 'reason' => 'Damage not covered.']);
    check('Manager rejects a replacement', $s === 200 && d($b)['status'] === 'rejected', (string) $s);

    [$s, $b] = $manager->request('POST', '/warranties/' . $w3Id . '/revoke', []);
    check('Manager revokes the replacement warranty', $s === 200 && d($b)['status'] === 'revoked', (string) $s);
    [$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => $transfer['qr']['opaqueToken'] ?? '']);
    check('Revoked warranty QR is not disclosed', $s === 404, (string) $s);
    [$s, $b] = $admin->request('POST', '/warranties/' . $w4['id'] . '/revoke', []);
    check('Administrator revokes a warranty', $s === 200, (string) $s);
    [$s] = $staff->request('POST', '/warranties/' . $w1['id'] . '/revoke', []);
    check('Staff cannot revoke warranties', $s === 403, (string) $s);

    // =======================================================================
    section('Reports and dashboards');
    [$s] = $staff->request('GET', '/reports/warranties?category=active');
    check('Staff cannot open management reports', $s === 403, (string) $s);
    [$s, $b] = $manager->request('GET', '/reports/warranties?category=transferred');
    check('Manager report of transferred warranties', $s === 200 && array_column(d($b), 'id') === [$w2['id']], json_encode(array_column(d($b), 'id')));
    [$s, $b] = $admin->request('GET', '/reports/warranties?category=revoked');
    check('Administrator report of revoked warranties', $s === 200 && count(d($b)) === 2, (string) $s);
    [$s, $b] = $manager->request('GET', '/reports/summary');
    $summary = d($b);
    check('Summary report counts stored records', $s === 200 && $summary['warranties']['total'] === 4 && $summary['warranties']['transferred'] === 1 && $summary['replacements']['finalized'] === 1 && count($summary['monthlyRegistrations']) === 12, json_encode($summary['warranties'] ?? null));
    $month = gmdate('Y-m');
    $current = array_values(array_filter($summary['monthlyRegistrations'] ?? [], static fn ($m) => $m['month'] === $month))[0] ?? [];
    check('Monthly registrations include this month', ($current['warranties'] ?? 0) === 4 && ($current['claims'] ?? 0) === 3, json_encode($current));
    [$s, $b] = $manager->request('GET', '/reports/summary?from=2030-01-01&to=2029-01-01');
    check('Invalid report range is refused', $s === 422, (string) $s);
    [$s] = $staff->request('GET', '/reports/summary');
    check('Staff cannot open the summary report', $s === 403, (string) $s);

    [$s, $b] = $admin->request('GET', '/dashboard');
    $dash = d($b);
    check('Administrator dashboard includes users, roles and replacements', $s === 200 && $dash['role'] === 'administrator' && $dash['users']['byRole']['administrator'] === 1 && $dash['users']['withoutRole'] >= 1 && isset($dash['replacements']['finalized']), (string) $s);
    [$s, $b] = $manager->request('GET', '/dashboard');
    $dash = d($b);
    check('Manager dashboard keeps Lab 05 keys and adds approvals and charts', $s === 200 && isset($dash['customers']['total'], $dash['products']['catalog'], $dash['warranties']['active'], $dash['pendingApprovals'], $dash['charts']['monthlyRegistrations'], $dash['expiringSoon']['withinDays']) && is_array($dash['claims']), (string) $s);
    check('Dashboard warranty distribution matches records', ($dash['charts']['warrantyStatus']['transferred'] ?? null) === 1 && ($dash['charts']['warrantyStatus']['revoked'] ?? null) === 2, json_encode($dash['charts']['warrantyStatus'] ?? null));
    [$s, $b] = $staff->request('GET', '/dashboard');
    $dash = d($b);
    check('Staff dashboard includes workload', $s === 200 && $dash['role'] === 'staff' && isset($dash['workload']['openRepairs'], $dash['workload']['registeredByMe']['claimsSubmitted']) && !isset($dash['users']), (string) $s);
    [$s, $b] = $customer->request('GET', '/dashboard');
    $dash = d($b);
    check('Customer dashboard shows only own records', $s === 200 && $dash['customerId'] === $accounts['customer']['customerId'] && $dash['warranties']['total'] === 3 && $dash['warranties']['transferred'] === 1 && !isset($dash['users']), json_encode($dash['warranties'] ?? null));
    [$s, $b] = $customer2->request('GET', '/dashboard');
    check('Second customer dashboard counts only their warranty', $s === 200 && d($b)['warranties']['total'] === 1, json_encode(d($b)['warranties'] ?? null));
    [$s, $b] = $manager->request('GET', '/dashboard?from=2026-13-01');
    check('Invalid dashboard date filter is refused', $s === 422, (string) $s);

    // =======================================================================
    section('Throttling (run last: it blocks the test address)');
    $throttled = new Client($base);
    $codes = [];
    for ($i = 0; $i < 5; $i++) {
        [$s] = $throttled->login($accounts['customer2']['email'], 'Wrong-password-' . $i);
        $codes[] = $s;
    }
    [$s, $b] = $throttled->login($accounts['customer2']['email'], $accounts['customer2']['password']);
    check('Sign-in is throttled after 5 failures, even with the right password (429 LOGIN_THROTTLED)', $codes === [401, 401, 401, 401, 401] && $s === 429 && code($b) === 'LOGIN_THROTTLED', implode(',', $codes) . ' then ' . $s);
    [$s] = $throttled->login($accounts['manager']['email'], $accounts['manager']['password']);
    check('Other accounts can still sign in', $s === 200, (string) $s);
    $codes = [];
    for ($i = 0; $i < 5; $i++) {
        [$s] = $anon->request('POST', '/verification/qr', ['opaqueToken' => str_repeat('0', 63) . $i]);
        $codes[] = $s;
    }
    [$s, $b] = $anon->request('POST', '/verification/qr', ['opaqueToken' => str_repeat('a', 64)]);
    check('Public QR verification is rate limited per address (429 RATE_LIMITED)', $s === 429 && code($b) === 'RATE_LIMITED', implode(',', $codes) . ' then ' . $s);
    $leak = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'qr.verification_failed' AND entity_id IS NOT NULL")->fetchColumn();
    check('Failed QR checks are audited without identifying a warranty', $leak === 0);

    // =======================================================================
    section('Fresh install schema equals migrated schema; seed data loads');
    if (isset($migratedFingerprint)) {
        dropSchemaTables($pdo);
        runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
        check('database/database.sql matches Lab 05 schema + migrations 001-003', schemaFingerprint($pdo) === $migratedFingerprint);
    }
    runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
    $seeded = (int) $pdo->query('SELECT COUNT(*) FROM warranties')->fetchColumn();
    check('database/seed.sql loads into the fresh schema', $seeded >= 10, (string) $seeded);
} catch (Throwable $exception) {
    check('Unexpected error: ' . $exception->getMessage(), false);
}

stopServer($server);
$server = null;
$log = (string) @file_get_contents($serverLog);
$phpErrors = preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $log);
check('No PHP errors, warnings or notices in the API server log', $phpErrors === 0, $phpErrors . ' found');
if ($phpErrors > 0) {
    foreach (preg_split('/\R/', $log) as $line) {
        if (preg_match('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $line)) {
            echo '        ' . substr($line, 0, 300) . "\n";
        }
    }
}
@unlink($serverLog);

echo "\nIntegration result: {$passed} passed, {$failed} failed\n";
if ($failures !== []) {
    echo "Failed checks:\n  - " . implode("\n  - ", $failures) . "\n";
}
exit($failed === 0 ? 0 : 1);
