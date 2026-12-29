<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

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
 *   3. Applies database/migrations/001-009 and runs the full suite (Phase 2
 *      onwards; Phase 5C adds recovery, notifications, email and reminders).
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
        $this->cookieFile = createTestTempFile('dmdck');
    }

    public function __destruct()
    {
        removeTestTempFile($this->cookieFile);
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

    /**
     * Raw GET for downloads (Phase 5D CSV export): [status, body, headers].
     * Header names are lower case; repeated headers are joined with "\n".
     * @return array{0:int,1:string,2:array<string,string>}
     */
    public function download(string $path, array $extraHeaders = []): array
    {
        $curl = curl_init($this->base . $path);
        $headers = [];
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array_merge(['Accept: text/csv, application/json'], $extraHeaders),
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $key = strtolower(trim($name));
                    $headers[$key] = isset($headers[$key]) ? $headers[$key] . "\n" . trim($value) : trim($value);
                }
                return strlen($line);
            },
        ]);
        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        return [$status, is_string($raw) ? $raw : '', $headers];
    }

    /**
     * Phase 6B: multipart/form-data POST (image uploads) with the session and
     * CSRF header. $file is [local path, file name sent, content type] or null.
     * @return array{0:int,1:array|null}
     */
    public function upload(string $path, array $fields, ?array $file, bool $withCsrf = true): array
    {
        $curl = curl_init($this->base . $path);
        $headers = ['Accept: application/json'];
        if ($withCsrf && $this->csrf !== null) {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        if ($file !== null) {
            $fields['image'] = new CURLFile($file[0], $file[2], $file[1]);
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_POSTFIELDS => $fields,
            CURLOPT_TIMEOUT => 60,
        ]);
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
// Emails are captured as files in a private temporary folder; nothing is sent.
$mailDir = testMailDirectory();
// RECOVERY_MAX_PER_IP is raised so the many recovery checks fit in one hour; the
// limit itself is tested at the end of the Phase 5C sections.
$serverEnv = ['MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $mailDir, 'RECOVERY_MAX_PER_IP' => '40'];
[$server, $serverLog] = startServer($php, $root, $db, $port, $serverEnv);
register_shutdown_function(static function () use (&$server, $pdo, $mailDir): void {
    stopServer($server);
    dropSchemaTables($pdo);
    removeTestMailDirectory($mailDir);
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
        runSqlScript(historicalSchemaForServer($legacy, $pdo), $db, $mysqlCli);
        $accounts = seedAccounts($pdo, false);
        $admin = new Client($base);
        [$s, $b] = $admin->login($accounts['admin']['email'], $accounts['admin']['password']);
        check('A: administrator signs in on unmigrated schema', $s === 200, (string) $s);
        [$s, $b] = $admin->request('GET', '/dashboard');
        $migrations = d($b)['system']['migrations'] ?? [];
        check('A: dashboard reports migrations as not applied', $s === 200 && ($migrations['001_warranty_transfer_links'] ?? null) === false && ($migrations['002_user_password_change_flag'] ?? null) === false, json_encode($migrations));
        // RC3: 015 is not reported as installed on a schema without migrations 007-014 (seven of its
        // nine keys are missing; the two of replacements still cascade).
        check('A: dashboard reports migration 015 as not applied on the unmigrated schema', ($migrations['015_foreign_key_update_restrict'] ?? null) === false, json_encode($migrations));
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
        $publicA = new Client($base);
        [$s, $b] = $publicA->request('GET', '/store/settings');
        check('A: store settings answer before migrations, reporting the shop and orders as not ready', $s === 200 && d($b)['storeReady'] === false && d($b)['ordersReady'] === false && d($b)['deliveryZones'] === [], (string) $s);
        [$s, $b] = $publicA->request('GET', '/catalog/products');
        check('A: the public catalog refuses with 503 MIGRATION_REQUIRED', $s === 503 && code($b) === 'MIGRATION_REQUIRED', (string) $s);
        [$s, $b] = $publicA->request('POST', '/auth/register', ['fullName' => 'Too Early', 'email' => 'early@integration.example.test', 'phone' => '0610000000', 'password' => 'Early-Password-1!', 'passwordConfirm' => 'Early-Password-1!']);
        check('A: registration refuses with 503 MIGRATION_REQUIRED (no half-created account)', $s === 503 && code($b) === 'MIGRATION_REQUIRED', (string) $s);
        [$s, $b] = $staff->request('GET', '/orders');
        check('A: orders refuse with 503 MIGRATION_REQUIRED', $s === 503 && code($b) === 'MIGRATION_REQUIRED', (string) $s);
        [$s, $b] = $admin->request('GET', '/reports/sales');
        check('A: sales reports refuse with 503 MIGRATION_REQUIRED', $s === 503 && code($b) === 'MIGRATION_REQUIRED', (string) $s);

        section('Migrations 001-015 on the Lab 05 schema (with data), applied twice');
        foreach ([1, 2] as $run) {
            foreach (glob($root . '/database/migrations/0*.sql') as $file) {
                runSqlScript((string) file_get_contents($file), $db, $mysqlCli);
            }
        }
        check('Migrations applied twice without error', true);
        [$s, $b] = $admin->request('GET', '/dashboard');
        $migrations = d($b)['system']['migrations'] ?? [];
        $migrationFiles = count(glob($root . '/database/migrations/0*.sql'));
        check('Dashboard reports all migrations applied', $s === 200 && !in_array(false, $migrations, true) && count($migrations) === $migrationFiles && $migrationFiles === 15, json_encode($migrations));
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
    $cabdiUserId = (int) (d($b)['id'] ?? 0);

    // =======================================================================
    section('Customer role and account linking (Phase 4)');
    [$s, $b] = $admin->request('POST', '/users', ['fullName' => 'Link Test', 'email' => 'link.test@integration.example.test', 'roleId' => 3]);
    $linkTestId = (int) (d($b)['id'] ?? 0);
    [$s, $b] = $admin->request('PUT', '/users/' . $linkTestId . '/role', ['roleId' => 4]);
    check('Customer role without a customer record is refused (422 CUSTOMER_LINK_REQUIRED)', $s === 422 && (d($b)['details'][0]['code'] ?? ($b['error']['details'][0]['code'] ?? null)) === 'CUSTOMER_LINK_REQUIRED', $s . ' ' . json_encode($b['error']['details'] ?? null));
    [$s, $b] = $admin->request('PUT', '/users/' . $linkTestId . '/role', ['roleId' => 4, 'customerId' => $accounts['customer']['customerId']]);
    check('Customer role with a record linked to someone else is refused (409 CUSTOMER_ALREADY_LINKED)', $s === 409 && code($b) === 'CUSTOMER_ALREADY_LINKED', $s . ' ' . code($b));
    [$s, $b] = $admin->request('PUT', '/users/' . $linkTestId . '/role', ['roleId' => 3, 'customerId' => $linkCustomerId]);
    check('customerId with a staff role is refused (422)', $s === 422, (string) $s);
    [$s, $b] = $admin->request('PUT', '/users/' . $linkTestId . '/role', ['roleId' => 3, 'extra' => 1]);
    check('Unknown role-assignment fields are refused (422 INVALID_FIELDS)', $s === 422, (string) $s);
    [$s, $b] = $staff->request('POST', '/customers', ['fullName' => 'Link Target Integration']);
    $linkTargetId = (int) (d($b)['id'] ?? 0);
    [$s, $b] = $admin->request('PUT', '/users/' . $linkTestId . '/role', ['roleId' => 4, 'customerId' => $linkTargetId]);
    check('Customer role and customer link are set together', $s === 200 && (d($b)['customerId'] ?? null) === $linkTargetId, $s . ' ' . json_encode(d($b)));
    [$s, $b] = $admin->request('GET', '/users/' . $linkTestId);
    check('Linked account shows its customer record', $s === 200 && d($b)['role'] === 'customer' && d($b)['customerId'] === $linkTargetId, (string) $s);
    [$s, $b] = $admin->request('PUT', '/users/' . $linkTestId . '/role', ['roleId' => 3]);
    check('Linked customer account cannot become staff (409 CUSTOMER_LINK_CONFLICT)', $s === 409 && code($b) === 'CUSTOMER_LINK_CONFLICT', $s . ' ' . code($b));
    [$s, $b] = $admin->request('PATCH', '/users/' . $linkTestId, ['customerId' => null]);
    check('Customer account cannot be left without a record (422 CUSTOMER_LINK_REQUIRED)', $s === 422, (string) $s);
    [$s, $b] = $admin->request('PUT', '/users/' . $linkTestId . '/role', ['roleId' => 4, 'customerId' => $linkCustomerId]);
    check('A second, different record cannot be linked through a role change (409)', $s === 409 && in_array(code($b), ['CUSTOMER_LINK_CONFLICT', 'CUSTOMER_ALREADY_LINKED'], true), $s . ' ' . code($b));
    [$s] = $admin->request('DELETE', '/users/' . $linkTestId . '/role');
    [$s, $b] = $admin->request('PATCH', '/users/' . $linkTestId, ['customerId' => null]);
    check('After removing the role, the record can be unlinked', $s === 200 && d($b)['customerId'] === null && d($b)['role'] === null, (string) $s);
    [$s, $b] = $staff->request('GET', '/customers/' . $linkTargetId);
    check('Unlinking keeps the customer record', $s === 200 && array_key_exists('userId', d($b)) && d($b)['userId'] === null, (string) $s);
    [$s, $b] = $admin->request('PUT', '/users/' . $linkTestId . '/role', ['roleId' => 3]);
    check('Unlinked account can then become staff', $s === 200, (string) $s);
    [$s, $b] = $admin->request('PUT', '/users/' . $cabdiUserId . '/role', ['roleId' => 4]);
    check('Re-assigning the customer role to an already linked account needs no customerId', $s === 200 && (d($b)['customerId'] ?? null) === $linkCustomerId, $s . ' ' . json_encode(d($b)));

    // =======================================================================
    section('Mandatory password change, enforced by the API (Phase 4)');
    $forced = new Client($base);
    [$s, $b] = $forced->login('new.staff@integration.example.test', (string) $reset['temporaryPassword']);
    check('Temporary-password sign-in reports passwordChangeRequired', $s === 200 && (d($b)['user']['passwordChangeRequired'] ?? null) === true, (string) $s);
    foreach ([['GET', '/customers'], ['GET', '/dashboard'], ['GET', '/warranties'], ['GET', '/claims']] as [$m, $p]) {
        [$s, $b] = $forced->request($m, $p);
        check("{$m} {$p} is refused until the password is changed (403 PASSWORD_CHANGE_REQUIRED)", $s === 403 && code($b) === 'PASSWORD_CHANGE_REQUIRED', $s . ' ' . code($b));
    }
    [$s, $b] = $forced->request('POST', '/customers', ['fullName' => 'Should Not Exist']);
    check('Writes are refused until the password is changed', $s === 403 && code($b) === 'PASSWORD_CHANGE_REQUIRED', $s . ' ' . code($b));
    [$s, $b] = $forced->request('PATCH', '/me', ['fullName' => 'Should Not Change']);
    check('Profile edits wait until the password is changed', $s === 403 && code($b) === 'PASSWORD_CHANGE_REQUIRED', $s . ' ' . code($b));
    [$s, $b] = $forced->request('GET', '/me');
    check('GET /me stays available and still reports the requirement', $s === 200 && d($b)['passwordChangeRequired'] === true, (string) $s);
    [$s, $b] = $forced->request('POST', '/customers', ['fullName' => 'x'], false);
    check('CSRF is still checked before the password-change gate', $s === 403 && code($b) === 'CSRF_TOKEN_REQUIRED', $s . ' ' . code($b));
    [$s, $b] = $forced->request('POST', '/me/password', ['currentPassword' => (string) $reset['temporaryPassword'], 'newPassword' => 'x'], false);
    check('Password change itself still requires CSRF', $s === 403 && code($b) === 'CSRF_TOKEN_REQUIRED', $s . ' ' . code($b));
    [$s] = $manager->request('GET', '/customers');
    check('Other accounts are unaffected', $s === 200, (string) $s);
    $forcedLogout = new Client($base);
    $forcedLogout->login('new.staff@integration.example.test', (string) $reset['temporaryPassword']);
    [$s] = $forcedLogout->request('DELETE', '/auth/session');
    check('Sign-out works while a password change is required', in_array($s, [200, 204], true), (string) $s);
    [$s] = $forcedLogout->request('GET', '/me');
    check('Signed-out session is gone', $s === 401, (string) $s);
    $forcedNewPassword = newPassword();
    [$s, $b] = $forced->request('POST', '/me/password', ['currentPassword' => (string) $reset['temporaryPassword'], 'newPassword' => $forcedNewPassword]);
    check('Required password change succeeds', $s === 200, $s . ' ' . code($b));
    [$s, $b] = $forced->request('GET', '/me');
    check('Flag is cleared after the change', $s === 200 && d($b)['passwordChangeRequired'] === false, (string) $s);
    [$s] = $forced->request('GET', '/customers');
    check('Normal access returns after the change', $s === 200, (string) $s);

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
        $imei = luhnImei('35' . str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT));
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
    // The server's business date (BUSINESS_TIMEZONE, default Africa/Mogadishu), not the UTC
    // date: between 21:00 and 24:00 UTC the two differ and coverage starts on the business date.
    $today = (new DateTimeImmutable('now', new DateTimeZone(getenv('BUSINESS_TIMEZONE') ?: 'Africa/Mogadishu')))->format('Y-m-d');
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
    // Phase 3 additive claim list fields and filters.
    [$s, $b] = $staff->request('GET', '/claims?customerId=' . $accounts['customer']['customerId']);
    $rows = d($b);
    check('Claims filter by customerId (staff) with display names', $s === 200 && count($rows) >= 1
        && array_reduce($rows, static fn (bool $ok, array $row): bool => $ok && $row['customerId'] === $accounts['customer']['customerId'], true)
        && isset($rows[0]['customerName'], $rows[0]['brand'], $rows[0]['model']), (string) $s);
    [$s, $b] = $customer2->request('GET', '/claims?customerId=' . $accounts['customer']['customerId']);
    check('customerId filter cannot widen a customer\'s own scope', $s === 200 && count(d($b)) === 0, (string) $s);
    [$s, $b] = $staff->request('GET', '/claims?q=' . rawurlencode((string) $rows[0]['customerName']));
    check('Claims free-text search by customer name', $s === 200 && in_array($claim1['id'], array_column(d($b), 'id'), true), (string) $s);
    [$s, $b] = $staff->request('GET', '/claims?customerId=abc');
    check('Invalid customerId filter is a validation error', $s === 422, (string) $s);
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
    section('Open repair blocks replacement finalization (Phase 5B)');
    // Runs after the report counts above so those totals stay unchanged.
    $ruleItems = [];
    foreach (['a-original', 'a-replacement', 'b-original', 'b-replacement', 'c-original', 'c-replacement'] as $label) {
        [$s, $b] = $staff->request('POST', '/products/' . $productId . '/items', ['serialNumber' => 'RULE-' . $suffix . '-' . $label]);
        $ruleItems[$label] = (int) (d($b)['id'] ?? 0);
    }
    check('Units for the open-repair scenarios are registered', count(array_filter($ruleItems)) === 6);
    $approvedClaim = function (string $label) use ($staff, $manager, $warrantyBody, $accounts, $ruleItems): array {
        [, $b] = $staff->request('POST', '/warranties', $warrantyBody($accounts['customer2']['customerId'], $ruleItems[$label . '-original']));
        $warranty = d($b);
        [, $b] = $staff->request('POST', '/warranties/' . ($warranty['id'] ?? 0) . '/claims', ['description' => 'Rule scenario ' . $label . ': device will not power on.']);
        $claim = d($b);
        $manager->request('POST', '/claims/' . ($claim['id'] ?? 0) . '/decision', ['decision' => 'approved']);
        return [$warranty, $claim];
    };
    $requestAndApprove = function (int $claimId) use ($staff, $manager): array {
        [$s, $b] = $staff->request('POST', '/claims/' . $claimId . '/replacements', []);
        $replacement = d($b);
        [$s2] = $manager->request('POST', '/replacements/' . ($replacement['id'] ?? 0) . '/decision', ['decision' => 'approved']);
        return [$replacement, $s, $s2];
    };

    // A: requested -> in progress -> completed.
    [$warrantyA, $claimA] = $approvedClaim('a');
    [$s, $b] = $staff->request('POST', '/claims/' . $claimA['id'] . '/repairs', ['notes' => 'Rule A: diagnose power board.']);
    $repairA = d($b);
    check('Rule A: repair opened on the approved claim', $s === 201 && $repairA['status'] === 'requested', (string) $s);
    [$replacementA, $requestStatus, $decisionStatus] = $requestAndApprove((int) $claimA['id']);
    check('A replacement can still be requested and approved while a repair is open', $requestStatus === 201 && $decisionStatus === 200, $requestStatus . '/' . $decisionStatus);
    $finalizeA = fn (Client $as): array => $as->request('POST', '/replacements/' . $replacementA['id'] . '/finalize', ['replacementProductItemId' => $ruleItems['a-replacement']]);
    [$s, $b] = $finalizeA($staff);
    $detail = $b['error']['details'][0] ?? [];
    check('Finalization with a requested repair is refused (409 OPEN_REPAIR_EXISTS)', $s === 409 && code($b) === 'OPEN_REPAIR_EXISTS', $s . ' ' . code($b));
    check('The refusal names the open repair and its status', count($b['error']['details'] ?? []) === 1 && ($detail['repairId'] ?? 0) === $repairA['id'] && ($detail['repairStatus'] ?? '') === 'requested' && str_contains((string) ($detail['message'] ?? ''), sprintf('RPR-%06d', $repairA['id'])), json_encode($detail));
    check('The refusal message is plain language without internal data', str_contains((string) ($b['error']['message'] ?? ''), 'Complete or cancel the open repair') && !str_contains((string) ($b['error']['message'] ?? ''), 'SQL'), (string) ($b['error']['message'] ?? ''));
    [$s, $b] = $staff->request('GET', '/replacements/' . $replacementA['id']);
    check('Refused finalization leaves the replacement approved with no unit issued', $s === 200 && d($b)['status'] === 'approved' && d($b)['replacementProductItemId'] === null && d($b)['replacementWarrantyId'] === null, json_encode([d($b)['status'] ?? null, d($b)['replacementProductItemId'] ?? null]));
    [$s, $b] = $staff->request('GET', '/claims/' . $claimA['id']);
    check('Refused finalization leaves the claim in repair', $s === 200 && d($b)['status'] === 'in_repair', (string) (d($b)['status'] ?? $s));
    [$s, $b] = $staff->request('GET', '/warranties/' . $warrantyA['id']);
    check('Refused finalization does not transfer the warranty', $s === 200 && d($b)['status'] === 'active' && d($b)['transferredToWarrantyId'] === null, (string) (d($b)['status'] ?? $s));
    [$s, $b] = $staff->request('GET', '/product-items/' . $ruleItems['a-replacement']);
    check('Refused finalization keeps the chosen unit in stock', $s === 200 && d($b)['issuedAsReplacement'] === false && d($b)['currentWarrantyId'] === null, json_encode([d($b)['issuedAsReplacement'] ?? null, d($b)['currentWarrantyId'] ?? null]));
    [$s, $b] = $staff->request('GET', '/repairs/' . $repairA['id']);
    check('The open repair is not closed automatically', $s === 200 && d($b)['status'] === 'requested', (string) (d($b)['status'] ?? $s));
    $finalAudit = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'replacement.finalized' AND entity_id = " . (int) $replacementA['id'])->fetchColumn();
    check('A refused finalization writes no finalization audit entry', $finalAudit === 0, (string) $finalAudit);
    [$s] = $finalizeA($manager);
    check('Managers still cannot finalize (403), open repair or not', $s === 403, (string) $s);
    [$s] = $finalizeA($admin);
    check('Administrators still cannot finalize (403)', $s === 403, (string) $s);
    [$s] = $finalizeA($customer2);
    check('The customer cannot finalize their own replacement (403)', $s === 403, (string) $s);
    $staff->request('PATCH', '/repairs/' . $repairA['id'], ['status' => 'in_progress']);
    [$s, $b] = $finalizeA($staff);
    check('Finalization with a repair in progress is refused', $s === 409 && code($b) === 'OPEN_REPAIR_EXISTS' && ($b['error']['details'][0]['repairStatus'] ?? '') === 'in_progress', $s . ' ' . code($b));
    [$s] = $staff->request('PATCH', '/repairs/' . $repairA['id'], ['status' => 'completed']);
    check('Staff complete the repair through the normal repair update', $s === 200, (string) $s);
    [$s, $b] = $finalizeA($staff);
    check('After the repair is completed the replacement finalizes', $s === 200 && d($b)['status'] === 'finalized' && (d($b)['transfer']['replacementWarrantyId'] ?? 0) > 0, $s . ' ' . json_encode($b['error'] ?? null));
    [$s, $b] = $staff->request('GET', '/claims/' . $claimA['id']);
    check('The claim is resolved only after its repair finished', $s === 200 && d($b)['status'] === 'resolved' && array_column(d($b)['repairs'], 'status') === ['completed'], json_encode([d($b)['status'] ?? null, array_column(d($b)['repairs'] ?? [], 'status')]));
    [$s, $b] = $staff->request('GET', '/repairs/' . $repairA['id']);
    check('Repair history is preserved (opened, in progress, completed)', $s === 200 && count(d($b)['history'] ?? []) === 3, (string) count(d($b)['history'] ?? []));
    $actions = $pdo->query("SELECT action FROM audit_logs WHERE (entity_type = 'repair' AND entity_id = " . (int) $repairA['id'] . ") OR (entity_type = 'replacement' AND entity_id = " . (int) $replacementA['id'] . ') ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    check('Audit history keeps every step in order', $actions === ['repair.created', 'replacement.requested', 'replacement.approved', 'repair.updated', 'repair.updated', 'replacement.finalized'], implode(',', $actions));
    [$s, $b] = $staff->request('POST', '/claims/' . $claimA['id'] . '/repairs', ['notes' => 'Too late.']);
    check('No repair can be opened once the claim is resolved', $s === 409 && code($b) === 'CLAIM_NOT_ELIGIBLE', $s . ' ' . code($b));

    // B: an earlier completed repair does not block; a second open one does until cancelled.
    [, $claimB] = $approvedClaim('b');
    [, $b] = $staff->request('POST', '/claims/' . $claimB['id'] . '/repairs', ['notes' => 'Rule B first visit.']);
    $repairB1 = d($b);
    $staff->request('PATCH', '/repairs/' . $repairB1['id'], ['status' => 'completed']);
    [$s, $b] = $staff->request('POST', '/claims/' . $claimB['id'] . '/repairs', ['notes' => 'Rule B second visit.']);
    $repairB2 = d($b);
    check('Rule B: a second repair opens after the first completed', $s === 201, (string) $s);
    [$replacementB] = $requestAndApprove((int) $claimB['id']);
    $finalizeB = fn (): array => $staff->request('POST', '/replacements/' . $replacementB['id'] . '/finalize', ['replacementProductItemId' => $ruleItems['b-replacement']]);
    [$s, $b] = $finalizeB();
    check('Only the open repair is reported, not the completed one', $s === 409 && array_column($b['error']['details'] ?? [], 'repairId') === [$repairB2['id']], json_encode($b['error']['details'] ?? null));
    [$s] = $staff->request('PATCH', '/repairs/' . $repairB2['id'], ['status' => 'cancelled']);
    check('Staff cancel the second repair', $s === 200, (string) $s);
    [$s, $b] = $finalizeB();
    check('After the open repair is cancelled the replacement finalizes', $s === 200 && d($b)['status'] === 'finalized', $s . ' ' . code($b));

    // C: concurrency. Finalization and repair creation both lock the claim row
    // first, so neither can slip past the other. Two real database sessions.
    require_once $root . '/api/helpers/business_rules.php';
    [, $claimC] = $approvedClaim('c');
    [$replacementC] = $requestAndApprove((int) $claimC['id']);
    $sessionA = pdoTest($db);
    $sessionB = pdoTest($db);
    foreach ([$sessionA, $sessionB] as $session) {
        $session->exec('SET SESSION innodb_lock_wait_timeout = 1');
    }
    $waitsForLock = static function (PDO $session, int $claimId): bool {
        try {
            lockServiceableClaim($session, $claimId);
            return false;
        } catch (PDOException $exception) {
            return (int) ($exception->errorInfo[1] ?? 0) === 1205; // lock wait timeout
        }
    };
    // C1: a finalization that has passed the open-repair check holds the claim;
    // a repair being opened at the same moment must wait for it.
    $sessionA->beginTransaction();
    lockServiceableClaim($sessionA, (int) $claimC['id']);
    $checkPassed = true;
    try {
        assertNoOpenRepairBeforeFinalization($sessionA, (int) $claimC['id']);
    } catch (ApiException) {
        $checkPassed = false;
    }
    $sessionB->beginTransaction();
    $repairWaited = $waitsForLock($sessionB, (int) $claimC['id']);
    $sessionB->rollBack();
    $sessionA->rollBack();
    check('Concurrent repair creation waits while a finalization holds the claim', $checkPassed && $repairWaited);
    // C2: a repair being opened holds the claim; the finalization must wait and
    // then sees the new repair.
    $sessionB->beginTransaction();
    $lockedClaim = lockServiceableClaim($sessionB, (int) $claimC['id']);
    $sessionB->prepare("INSERT INTO repairs (claim_id, created_by, status, opened_at, notes) VALUES (:claim, :by, 'requested', UTC_TIMESTAMP(), 'Rule C: opened concurrently.')")
        ->execute(['claim' => $claimC['id'], 'by' => $accounts['staff']['id']]);
    $repairCId = (int) $sessionB->lastInsertId();
    changeClaimStatus($sessionB, (int) $claimC['id'], (string) $lockedClaim['status'], 'in_repair', (int) $accounts['staff']['id'], 'Repair opened.');
    $sessionA->beginTransaction();
    $finalizeWaited = $waitsForLock($sessionA, (int) $claimC['id']);
    $sessionA->rollBack();
    $sessionB->commit();
    check('Finalization waits while a repair is being opened on the same claim', $finalizeWaited);
    $finalizeC = fn (): array => $staff->request('POST', '/replacements/' . $replacementC['id'] . '/finalize', ['replacementProductItemId' => $ruleItems['c-replacement']]);
    [$s, $b] = $finalizeC();
    check('Once that repair is committed, finalization is refused and names it', $s === 409 && code($b) === 'OPEN_REPAIR_EXISTS' && ($b['error']['details'][0]['repairId'] ?? 0) === $repairCId, $s . ' ' . code($b));
    $staff->request('PATCH', '/repairs/' . $repairCId, ['status' => 'cancelled']);
    [$s, $b] = $finalizeC();
    check('Rule C: finalization succeeds after the repair is cancelled', $s === 200 && d($b)['status'] === 'finalized', $s . ' ' . code($b));
    $sessionA = $sessionB = null;
    $inconsistent = (int) $pdo->query("SELECT COUNT(*) FROM claims c JOIN repairs r ON r.claim_id = c.id WHERE c.status IN ('resolved', 'closed') AND r.status IN ('requested', 'in_progress')")->fetchColumn();
    check('No resolved or closed claim has an unfinished repair', $inconsistent === 0, (string) $inconsistent);

    // =======================================================================
    section('One clock for every stored time (Phase 5B)');
    // Event times are written with UTC_TIMESTAMP(); creation times come from
    // DEFAULT CURRENT_TIMESTAMP, which follows the connection's time zone.
    // Both must be UTC, or a record's own events appear hours before it
    // existed on any server whose local time is not UTC.
    $replacementCRecordId = (int) ($replacementC['id'] ?? 0);
    $times = $pdo->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), r.created_at) AS created_offset,
            TIMESTAMPDIFF(SECOND, r.created_at, r.decision_at) AS decided_after,
            TIMESTAMPDIFF(SECOND, c.created_at, rp.opened_at) AS repair_after_claim
        FROM replacements r JOIN claims c ON c.id = r.claim_id JOIN repairs rp ON rp.claim_id = c.id
        WHERE r.id = ' . $replacementCRecordId . ' ORDER BY rp.id LIMIT 1')->fetch();
    check('A record created through the API carries the UTC creation time', abs((int) ($times['created_offset'] ?? 99999)) <= 600, 'offset ' . ($times['created_offset'] ?? '?') . ' s');
    check('A replacement is decided after it was requested (same clock)', (int) ($times['decided_after'] ?? -1) >= 0, ($times['decided_after'] ?? '?') . ' s');
    check('A repair opens after its claim was submitted (same clock)', (int) ($times['repair_after_claim'] ?? -1) >= 0, ($times['repair_after_claim'] ?? '?') . ' s');
    $allFindings = runIntegrityAudit($pdo, $root);
    $chronology = array_values(array_filter($allFindings, static fn (array $f): bool => in_array($f['check'], ['REPLACEMENT_DECIDED_BEFORE_REQUEST', 'REPLACEMENT_FINALIZED_BEFORE_DECISION', 'REPAIR_BEFORE_CLAIM', 'CLAIM_HISTORY_BEFORE_CLAIM', 'REPLACEMENT_BEFORE_CLAIM'], true)));
    // This suite loads no seed data, so every record here was created through the API.
    check('No record created through the API breaks the audit\'s chronology checks', $chronology === [], count($chronology) . ' of ' . count($allFindings) . ' findings: ' . implode(' | ', array_map(static fn (array $f): string => $f['check'] . ' ' . $f['record'], array_slice($chronology, 0, 4))));

    // =======================================================================
    // Phase 5C: IMEI, recovery, notifications, preferences, outbox, reminders,
    // business time zone and replacement coverage (tests/phase5c_integration.php).
    require __DIR__ . '/phase5c_integration.php';
    // Phase 5D: CSV export, HTTPS readiness, QR states, recipients (tests/phase5d_integration.php).
    require __DIR__ . '/phase5d_integration.php';
    // Phase 6B: catalog, variants, prices, images, inventory and their links to
    // warranties and replacements (tests/phase6b_integration.php).
    require __DIR__ . '/phase6b_integration.php';
    // Phase 6B final corrections: mixed stock, IMEI registry (010), linking
    // older units, unknown session ids (tests/phase6b_corrections.php).
    require __DIR__ . '/phase6b_corrections.php';
    // Phases 6C-6H: storefront, customer accounts, cart and checkout, simulated
    // payments, point of sale, warranties at hand-over, purchase linking,
    // returns and sales reports (tests/phase6c_commerce.php).
    require __DIR__ . '/phase6c_commerce.php';

    // Phase 6K: deployment preparation (private settings file, first
    // administrator on a new installation; tests/phase6k_deployment.php).
    require __DIR__ . '/phase6k_deployment.php';

    // RC2: protected databases in every command-line tool, bounded email delivery (local SMTP
    // fixture), production email settings, the scheduled-task dispatcher and security corrections.
    require __DIR__ . '/rc2_operations.php';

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
    // RC2: an address without an account is throttled after the same number of failures, so the
    // answer does not reveal which addresses have accounts. Another unknown address is unaffected.
    $ghostEmail = 'rc2.no.account.' . bin2hex(random_bytes(3)) . '@example.test';
    $codes = [];
    for ($i = 0; $i < 5; $i++) {
        [$s] = $throttled->login($ghostEmail, 'Wrong-password-' . $i);
        $codes[] = $s;
    }
    [$s, $b] = $throttled->login($ghostEmail, 'Wrong-password-x');
    [$otherStatus] = $throttled->login('rc2.other.' . bin2hex(random_bytes(3)) . '@example.test', 'Wrong-password-y');
    check('An address without an account is throttled after the same 5 failures (429): sign-in does not reveal which accounts exist', $codes === [401, 401, 401, 401, 401]
        && $s === 429 && code($b) === 'LOGIN_THROTTLED' && $otherStatus === 401
        && (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login_failed' AND details LIKE '%" . substr($ghostEmail, 0, 4) . "%'")->fetchColumn() === 0,
        implode(',', $codes) . ' then ' . $s . ', other ' . $otherStatus);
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
    // Phase 6K: a new installation from the deployment package, as DEPLOY-LXI.md describes it.
    $packageSql = isset($packageDir) ? $packageDir . '/x/Dammaanad-Electronics-Deployment/private/database/' : '';
    if (isset($migratedFingerprint) && is_file($packageSql . 'install.sql')) {
        dropSchemaTables($pdo);
        runSqlScript((string) file_get_contents($packageSql . 'install.sql'), $db, $mysqlCli);
        runSqlScript((string) file_get_contents($packageSql . 'install.sql'), $db, $mysqlCli);
        $installRoles = $pdo->query('SELECT GROUP_CONCAT(name ORDER BY id) FROM roles')->fetchColumn();
        check('The package install.sql creates the schema and the four roles, and can be imported twice', $installRoles === 'administrator,manager,staff,customer'
            && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0 && (int) $pdo->query('SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()')->fetchColumn() === 0, (string) $installRoles);
        [$code, $out] = runCliTool($php, $root, $db, ['cli/create_admin.php', '--email=package.admin@example.test', '--name=Package Admin', '--json']);
        check('A new installation gets its first administrator', $code === 0 && (json_decode($out, true)['email'] ?? '') === 'package.admin@example.test', $code . ' ' . substr($out, 0, 120));
        [$code, $out, $err] = runCliTool($php, $root, $db, ['cli/catalog_seed.php', 'store', '--apply', '--json'], ['PRODUCT_IMAGE_DIR' => $p6ImageDir]);
        $installProducts = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
        $installPhotos = (int) $pdo->query('SELECT COUNT(*) FROM product_images')->fetchColumn();
        // RC4: 35 licensed photos (32 until RC3); the number comes from the manifest.
        $manifestPhotos = count(json_decode((string) file_get_contents($root . '/database/catalog/images/manifest.json'), true)['images'] ?? []);
        check('The store catalog loads into the new installation (47 models, ' . $manifestPhotos . ' photos, labelled demo zones)', $code === 0 && $installProducts === 47 && $manifestPhotos >= 35 && $installPhotos === $manifestPhotos
            && (int) $pdo->query('SELECT COUNT(*) FROM delivery_zones WHERE is_demo = 1')->fetchColumn() > 0, $code . ' ' . $installProducts . '/' . $installPhotos . ' ' . trim($err));
        $installConflicts = foreignKeyActionConflicts($pdo);
        check('The package install.sql has no foreign key that MariaDB 10.11 refuses (error 1901: ON UPDATE CASCADE on a column used by a CHECK constraint or a generated column)', $installConflicts === [], json_encode($installConflicts));
        runSqlScript((string) file_get_contents($packageSql . 'install-triggers.sql'), $db, $mysqlCli);
        check('With the optional trigger script the schema equals the migrated one', schemaFingerprint($pdo) === $migratedFingerprint
            && (int) $pdo->query('SELECT COUNT(*) FROM product_item_imeis')->fetchColumn() === (int) $pdo->query('SELECT COUNT(imei) + COUNT(secondary_imei) FROM product_items')->fetchColumn());
    }
    if (isset($migratedFingerprint)) {
        dropSchemaTables($pdo);
        runSqlScript((string) file_get_contents($root . '/database/database.sql'), $db, $mysqlCli);
        check('database/database.sql matches Lab 05 schema + migrations 001-015', schemaFingerprint($pdo) === $migratedFingerprint);
    }
    runSqlScript((string) file_get_contents($root . '/database/seed.sql'), $db, $mysqlCli);
    $seeded = (int) $pdo->query('SELECT COUNT(*) FROM warranties')->fetchColumn();
    check('database/seed.sql loads into the fresh schema', $seeded >= 10, (string) $seeded);

    // Phase 6B: upgrading a Phase 5E database that holds data, and rolling back.
    require __DIR__ . '/phase6b_migrations.php';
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
// Stop the server before removing its log: Windows cannot delete an open file.
stopServer($server);
removeTestTempFile($serverLog);

echo "\nIntegration result: {$passed} passed, {$failed} failed\n";
if ($failures !== []) {
    echo "Failed checks:\n  - " . implode("\n  - ", $failures) . "\n";
}
exit($failed === 0 ? 0 : 1);
