<?php
declare(strict_types=1);

// Command-line only: never runs through a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/*
 * Phase 5C sections of tests/api_integration.php (included from it, in the
 * same scope: $pdo, $db, $root, $php, $base, $port, $accounts, the role
 * clients, $productId, $mailDir, $serverEnv, $server and $serverLog).
 *
 * Covers: IMEI check digits, password recovery, the notification centre and
 * its permissions, notification preferences, the email outbox (local capture,
 * delivery failure, retries, TLS certificate verification), expiry reminders,
 * business-timezone date boundaries and replacement coverage at approval.
 * Every email goes to the private capture folder ($mailDir) or to a local
 * listener that refuses it; nothing leaves this computer.
 */

if (!isset($pdo, $base, $accounts, $mailDir)) {
    fwrite(STDERR, "Run tests/api_integration.php; this file is part of it.\n");
    exit(1);
}

$p5Logs = [];
/** Restarts the API server with extra environment (clock, time zone, mail). */
$restartServer = function (array $extra = []) use (&$server, &$serverLog, &$p5Logs, $php, $root, $db, $port, $serverEnv): void {
    stopServer($server);
    $p5Logs[] = $serverLog;
    [$server, $serverLog] = startServer($php, $root, $db, $port, $extra + $serverEnv);
};

/** Raw POST (own content type and headers); returns [status, body]. */
$rawPost = function (string $path, string $body, string $contentType, array $headers = []) use ($base): array {
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: ' . $contentType], $headers),
        CURLOPT_TIMEOUT => 30,
    ]);
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    return [$status, is_array($decoded) ? $decoded : null];
};
// The recovery answer is sent before the email work; the built-in server runs
// one request at a time, so a follow-up request waits until that work is done.
$recover = function (string $email, string $language = 'en', array $headers = []) use ($rawPost, $base): array {
    $answer = $rawPost('/auth/password-recovery', json_encode(['email' => $email, 'language' => $language]), 'application/json', $headers);
    (new Client($base))->request('GET', '/health');
    return $answer;
};
$verifyToken = fn (string $token): array => $rawPost('/auth/password-reset/verify', json_encode(['token' => $token]), 'application/json');
$resetWith = fn (string $token, string $password): array => $rawPost('/auth/password-reset', json_encode(['token' => $token, 'newPassword' => $password]), 'application/json');

/** Captured messages addressed to $email, oldest first: [{eml, html, headers}]. */
$capturedFor = function (string $email) use ($mailDir): array {
    $found = [];
    $files = glob($mailDir . DIRECTORY_SEPARATOR . '*.eml') ?: [];
    sort($files);
    foreach ($files as $file) {
        $eml = (string) file_get_contents($file);
        [$head] = explode("\r\n\r\n", $eml, 2);
        if (!preg_match('/^To: .*<' . preg_quote($email, '/') . '>\r?$/mi', $head)) {
            continue;
        }
        $found[] = ['eml' => $eml, 'headers' => $head, 'html' => (string) @file_get_contents(substr($file, 0, -4) . '.html')];
    }
    return $found;
};
$tokenIn = function (array $message): ?string {
    return preg_match('/#token=([A-Za-z0-9_-]{43})/', $message['html'], $m) === 1 ? $m[1] : null;
};
/** An account created directly in the test database (password in memory only). */
$makeUser = function (?int $roleId, string $name, bool $mustChange = false) use ($pdo): array {
    $password = newPassword();
    $email = 'p5c.' . bin2hex(random_bytes(4)) . '@integration.example.test';
    $pdo->prepare('INSERT INTO users (role_id, full_name, email, password_hash, password_change_required) VALUES (:role, :name, :email, :hash, :flag)')
        ->execute(['role' => $roleId, 'name' => $name, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT), 'flag' => $mustChange ? 1 : 0]);
    return ['id' => (int) $pdo->lastInsertId(), 'email' => $email, 'password' => $password];
};
$types = static fn (array $list): array => array_values(array_unique(array_column($list, 'type')));
$newImei = static fn (): string => luhnImei('35' . str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT));
$newItem = function () use ($staff, $productId, $newImei): int {
    [, $b] = $staff->request('POST', '/products/' . $productId . '/items', ['serialNumber' => 'P5C-' . bin2hex(random_bytes(4)), 'imei' => $newImei()]);
    return (int) (d($b)['id'] ?? 0);
};
$qrSeq = 0;
/** Warranty inserted directly with chosen dates (timeline tests). */
$insertWarranty = function (int $customerId, int $itemId, string $coverageStart, string $expiresOn) use ($pdo, $accounts, &$qrSeq): int {
    $qrSeq++;
    $duration = (int) (new DateTimeImmutable($coverageStart))->diff(new DateTimeImmutable($expiresOn))->days + 1;
    $pdo->prepare(
        'INSERT INTO warranties (customer_id, product_item_id, registered_by, purchase_date, coverage_start, coverage_duration_days, expires_on, qr_token_hash, created_at)
         VALUES (:customer, :item, :staff, :start, :start, :duration, :expires, :qr, :created)'
    )->execute([
        'customer' => $customerId, 'item' => $itemId, 'staff' => $accounts['staff']['id'], 'start' => $coverageStart,
        'duration' => $duration, 'expires' => $expiresOn, 'qr' => hash('sha256', 'p5c-qr-' . $qrSeq . '-' . bin2hex(random_bytes(8))),
        'created' => $coverageStart . ' 08:00:00',
    ]);
    return (int) $pdo->lastInsertId();
};

// ===========================================================================
section('IMEI check digit (Phase 5C)');
[$s, $b] = $staff->request('POST', '/products/' . $productId . '/items', ['serialNumber' => 'P5C-BAD-' . bin2hex(random_bytes(3)), 'imei' => '356789012340001']);
check('An IMEI whose check digit fails the Luhn test is refused (422 INVALID_CHECK_DIGIT)', $s === 422 && ($b['error']['details'][0]['code'] ?? '') === 'INVALID_CHECK_DIGIT', $s . ' ' . json_encode($b['error']['details'] ?? null));
[$s, $b] = $staff->request('POST', '/products/' . $productId . '/items', ['serialNumber' => 'P5C-SHORT-' . bin2hex(random_bytes(3)), 'imei' => '35678901234000']);
check('A 14-digit IMEI is refused (422)', $s === 422, (string) $s);
[$s, $b] = $staff->request('POST', '/products/' . $productId . '/items', ['serialNumber' => 'P5C-ALPHA-' . bin2hex(random_bytes(3)), 'imei' => '35678901234000A']);
check('An IMEI with a letter is refused (422)', $s === 422, (string) $s);
$zeroImei = luhnImei('01' . str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT));
[$s, $b] = $staff->request('POST', '/products/' . $productId . '/items', ['serialNumber' => 'P5C-ZERO-' . bin2hex(random_bytes(3)), 'imei' => $zeroImei]);
$zeroItemId = (int) (d($b)['id'] ?? 0);
[$s2, $b2] = $staff->request('GET', '/product-items?imei=' . $zeroImei);
check('A valid IMEI with a leading zero is accepted and stored as text', $s === 201 && $s2 === 200 && (d($b2)[0]['imei'] ?? null) === $zeroImei, $s . '/' . $s2 . ' ' . json_encode(d($b2)[0]['imei'] ?? null));
[$s, $b] = $staff->request('POST', '/products/' . $productId . '/items', ['serialNumber' => 'P5C-SERIAL-' . bin2hex(random_bytes(3))]);
check('A serial-only unit (no IMEI) is still accepted', $s === 201, (string) $s);
$legacyImei = '356789012349991';
$pdo->prepare('INSERT INTO product_items (product_id, serial_number, imei) VALUES (:p, :s, :i)')->execute(['p' => $productId, 's' => 'P5C-LEGACY-' . bin2hex(random_bytes(3)), 'i' => $legacyImei]);
$legacyItemId = (int) $pdo->lastInsertId();
[$s, $b] = $staff->request('GET', '/product-items?imei=' . $legacyImei);
check('An older unit with an invalid check digit is still found and is not changed', $s === 200 && (d($b)[0]['id'] ?? 0) === $legacyItemId && (d($b)[0]['imei'] ?? '') === $legacyImei, (string) $s);
$imeiFindings = array_values(array_filter(runIntegrityAudit($pdo, $root), static fn (array $f): bool => $f['check'] === 'IMEI_CHECK_DIGIT_INVALID'));
check('The read-only audit reports that older unit (IMEI_CHECK_DIGIT_INVALID)', count($imeiFindings) === 1 && $imeiFindings[0]['record'] === 'unit ' . $legacyItemId, json_encode($imeiFindings));

// ===========================================================================
section('Password recovery: request, link, generic answers (Phase 5C)');
$target = $makeUser(3, 'Recovery Staff', true);
$targetSession = new Client($base);
[$s, $b] = $targetSession->login($target['email'], $target['password']);
check('Recovery account signs in with its temporary password (session to be ended later)', $s === 200 && (d($b)['user']['passwordChangeRequired'] ?? null) === true, (string) $s);

[$s, $b] = $rawPost('/auth/password-recovery', 'email=' . rawurlencode($target['email']), 'application/x-www-form-urlencoded');
check('A form post (not JSON) is refused with 415, so a cross-site form cannot trigger emails', $s === 415 && code($b) === 'UNSUPPORTED_MEDIA_TYPE', $s . ' ' . code($b));
[$s, $b] = $recover('not-an-email');
check('A malformed email address is refused (422)', $s === 422, (string) $s);
[$s, $b] = $rawPost('/auth/password-recovery', json_encode(['email' => $target['email'], 'role' => 'administrator']), 'application/json');
check('Unknown request fields are refused (422)', $s === 422, (string) $s);

$before = count(glob($mailDir . DIRECTORY_SEPARATOR . '*.eml') ?: []);
[$sUnknown, $bUnknown] = $recover('nobody.' . bin2hex(random_bytes(3)) . '@integration.example.test');
[$sKnown, $bKnown] = $recover($target['email'], 'en', ['Host: attacker.example', 'X-Forwarded-Host: attacker.example']);
check('Known and unknown addresses get the same 202 answer (no account enumeration)', $sUnknown === 202 && $sKnown === 202 && $bUnknown === $bKnown && (d($bKnown)['accepted'] ?? false) === true, $sUnknown . '/' . $sKnown);
check('The answer states the link lifetime and nothing about the account', (d($bKnown)['expiresInMinutes'] ?? 0) === 30 && !containsKeyRecursive($bKnown, 'email') && !containsKeyRecursive($bKnown, 'userId'), json_encode(d($bKnown)));
$messages = $capturedFor($target['email']);
check('Exactly one recovery email was captured, and none for the unknown address', count($messages) === 1 && count(glob($mailDir . DIRECTORY_SEPARATOR . '*.eml') ?: []) === $before + 1, count($messages) . ' message(s)');
$firstToken = $messages ? $tokenIn($messages[0]) : null;
check('The email carries a 43-character link token in the URL fragment', $firstToken !== null, '');
check('The link is built from APP_PUBLIC_URL, not from the Host or X-Forwarded-Host header', $messages !== [] && str_contains($messages[0]['html'], 'http://127.0.0.1:' . $port . '/lab3/web/?page=reset-password#token=') && !str_contains($messages[0]['html'] . $messages[0]['eml'], 'attacker.example'), '');
check('The captured message is marked as local capture and has a text part and an HTML part', $messages !== [] && str_contains($messages[0]['headers'], 'X-Dammaanad-Transport: local-capture') && substr_count($messages[0]['eml'], 'Content-Type: text/') === 2, '');
$firstToken = (string) $firstToken;
if ($firstToken === '') {
    $firstToken = 'no-token-captured-' . bin2hex(random_bytes(8));
}
$stored = $pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = :u AND token_hash = :h');
$stored->execute(['u' => $target['id'], 'h' => hash('sha256', $firstToken)]);
$plain = (int) $pdo->query('SELECT (SELECT COUNT(*) FROM password_reset_tokens WHERE token_hash = ' . $pdo->quote($firstToken) . ')
    + (SELECT COUNT(*) FROM email_outbox WHERE CONCAT_WS(\'|\', subject, body_html, body_text, last_error) LIKE ' . $pdo->quote('%' . $firstToken . '%') . ')
    + (SELECT COUNT(*) FROM audit_logs WHERE details LIKE ' . $pdo->quote('%' . $firstToken . '%') . ')
    + (SELECT COUNT(*) FROM notifications WHERE params LIKE ' . $pdo->quote('%' . $firstToken . '%') . ')')->fetchColumn();
check('Only the SHA-256 hash of the token is stored; the token is in no table', (int) $stored->fetchColumn() === 1 && $plain === 0, 'plain copies: ' . $plain);
$delivery = $pdo->prepare("SELECT status, body_html IS NULL AND body_text IS NULL AS no_body FROM email_outbox WHERE user_id = :u AND template = 'password_recovery'");
$delivery->execute(['u' => $target['id']]);
$deliveryRow = $delivery->fetch();
check('The outbox keeps a delivery record without the message body (no usable link stored)', ($deliveryRow['status'] ?? '') === 'sent' && (int) ($deliveryRow['no_body'] ?? 0) === 1, json_encode($deliveryRow));
$audit = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.recovery_requested' AND entity_id = :u");
$audit->execute(['u' => $target['id']]);
check('The request is audited against the account, without secrets', (int) $audit->fetchColumn() === 1);

[$s, $b] = $verifyToken($firstToken);
check('A valid link verifies (200) and shows only a masked address', $s === 200 && (d($b)['valid'] ?? false) === true && str_contains((string) (d($b)['email'] ?? ''), '***') && (d($b)['email'] ?? '') !== $target['email'], $s . ' ' . json_encode(d($b)));
[$s, $b] = $recover($target['email'], 'so');
$messages = $capturedFor($target['email']);
$secondToken = $messages ? (string) $tokenIn(end($messages)) : '';
check('A second request sends a new link in the requested language (Somali)', $s === 202 && count($messages) === 2 && $secondToken !== '' && $secondToken !== $firstToken && str_contains(end($messages)['headers'], 'Content-Language: so'), count($messages) . ' message(s)');
[$s, $b] = $verifyToken($firstToken);
check('The new link invalidates the previous one (410 RESET_LINK_INVALID)', $s === 410 && code($b) === 'RESET_LINK_INVALID', $s . ' ' . code($b));
[$s, $b] = $verifyToken(str_repeat('A', 43));
check('An unknown link gets the same 410 answer', $s === 410 && code($b) === 'RESET_LINK_INVALID', $s . ' ' . code($b));
[$s, $b] = $verifyToken('short');
check('A malformed link gets the same 410 answer', $s === 410 && code($b) === 'RESET_LINK_INVALID', $s . ' ' . code($b));

// ===========================================================================
section('Password recovery: reset, policy, single use, concurrency, sessions (Phase 5C)');
[$s, $b] = $resetWith($secondToken, 'short');
check('A new password that breaks the password policy is refused (422)', $s === 422, (string) $s);
[$s, $b] = $resetWith($secondToken, $target['password']);
check('The current password cannot be reused (422 PASSWORD_UNCHANGED)', $s === 422 && ($b['error']['details'][0]['code'] ?? '') === 'PASSWORD_UNCHANGED', $s . ' ' . json_encode($b['error']['details'] ?? null));
[$s, $b] = $verifyToken($secondToken);
check('A refused reset leaves the link usable', $s === 200, (string) $s);

// A reset that waits on a link another request is consuming is refused.
$lockPdo = pdoTest($db);
$lockPdo->beginTransaction();
$lockPdo->query('SELECT id FROM password_reset_tokens WHERE token_hash = ' . $lockPdo->quote(hash('sha256', $secondToken)) . ' FOR UPDATE')->fetchAll();
$waiting = curl_init($base . '/auth/password-reset');
curl_setopt_array($waiting, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['token' => $secondToken, 'newPassword' => newPassword()])]);
$multi = curl_multi_init();
curl_multi_add_handle($multi, $waiting);
$deadline = microtime(true) + 1.5;
do {
    curl_multi_exec($multi, $running);
    curl_multi_select($multi, 0.1);
} while ($running && microtime(true) < $deadline);
$stillWaiting = $running > 0;
$lockPdo->exec('UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE token_hash = ' . $lockPdo->quote(hash('sha256', $secondToken)));
$lockPdo->commit();
do {
    curl_multi_exec($multi, $running);
    curl_multi_select($multi, 0.1);
} while ($running);
$waitStatus = (int) curl_getinfo($waiting, CURLINFO_HTTP_CODE);
$waitBody = json_decode((string) curl_multi_getcontent($waiting), true);
curl_multi_remove_handle($multi, $waiting);
curl_multi_close($multi);
$lockPdo = null;
check('A reset waits while another request holds the link, then is refused because it was used (410)', $stillWaiting && $waitStatus === 410 && ($waitBody['error']['code'] ?? '') === 'RESET_LINK_INVALID', ($stillWaiting ? 'waited' : 'did not wait') . ' ' . $waitStatus);
$probe = new Client($base);
[$s] = $probe->login($target['email'], $target['password']);
check('That refused reset changed nothing: the old password still works', $s === 200, (string) $s);
$probe->request('DELETE', '/auth/session');

[$s, $b] = $recover($target['email']);
$messages = $capturedFor($target['email']);
$resetToken = $messages ? (string) $tokenIn(end($messages)) : '';
$newSecret = newPassword();
[$sA, $bA] = $resetWith($resetToken, $newSecret);
[$sB, $bB] = $resetWith($resetToken, newPassword());
check('A valid link resets the password once (200) and asks for a normal sign-in', $sA === 200 && (d($bA)['passwordReset'] ?? false) === true && (d($bA)['signInRequired'] ?? false) === true && !containsKeyRecursive($bA, 'csrfToken'), $sA . ' ' . json_encode(d($bA)));
check('The same link cannot be used twice (410)', $sB === 410 && code($bB) === 'RESET_LINK_INVALID', $sB . ' ' . code($bB));
[$s] = $targetSession->request('GET', '/me');
check('Every existing session of the account has ended (401)', $s === 401, (string) $s);
$anonAfter = new Client($base);
[$s] = $anonAfter->request('GET', '/me');
check('The person is not signed in automatically after the reset', $s === 401, (string) $s);
[$s] = $anonAfter->login($target['email'], $target['password']);
check('The old password no longer works', $s === 401, (string) $s);
$targetClient = new Client($base);
[$s, $b] = $targetClient->login($target['email'], $newSecret);
check('The new password signs in and the temporary-password requirement is cleared', $s === 200 && (d($b)['user']['passwordChangeRequired'] ?? null) === false, (string) $s);
$open = $pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = :u AND used_at IS NULL AND invalidated_at IS NULL');
$open->execute(['u' => $target['id']]);
check('No usable link remains for the account', (int) $open->fetchColumn() === 0);
[$s, $b] = $targetClient->request('GET', '/notifications');
$securityNotice = array_values(array_filter(d($b), static fn (array $n): bool => $n['type'] === 'security.password_changed'));
check('The account holder gets a security notification (method: recovery)', $s === 200 && count($securityNotice) === 1 && ($securityNotice[0]['params']['method'] ?? '') === 'recovery' && $securityNotice[0]['category'] === 'security', $s . ' ' . json_encode($types(d($b))));
$mail = $pdo->prepare("SELECT COUNT(*) FROM email_outbox WHERE user_id = :u AND template = 'password_changed' AND body_html NOT LIKE '%#token=%'");
$mail->execute(['u' => $target['id']]);
check('A "password changed" security email is queued for the account holder', (int) $mail->fetchColumn() === 1);
[$s, $b] = $admin->request('GET', '/notifications');
$adminNotice = array_values(array_filter(d($b), static fn (array $n): bool => $n['type'] === 'account.password_recovered' && $n['entityId'] === $target['id']));
check('Administrators get an account notice about the recovery', $s === 200 && count($adminNotice) === 1, (string) $s);
$audit = $pdo->prepare("SELECT details FROM audit_logs WHERE action = 'auth.password_recovered' AND entity_id = :u");
$audit->execute(['u' => $target['id']]);
$details = json_decode((string) $audit->fetchColumn(), true);
check('The reset is audited with the method only (no password, no token)', $details === ['method' => 'recovery_link'], json_encode($details));
$serverText = (string) @file_get_contents($serverLog);
check('No link token appears in the API server log', !str_contains($serverText, $firstToken) && !str_contains($serverText, $secondToken) && !str_contains($serverText, $resetToken));

$pdo->prepare('UPDATE password_reset_tokens SET invalidated_at = NULL WHERE user_id = :u')->execute(['u' => $target['id']]);
$recover($target['email']);
$messages = $capturedFor($target['email']);
$expiring = $messages ? (string) $tokenIn(end($messages)) : '';
$pdo->prepare('UPDATE password_reset_tokens SET created_at = UTC_TIMESTAMP() - INTERVAL 2 HOUR, expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE token_hash = :h')
    ->execute(['h' => hash('sha256', $expiring)]);
[$s, $b] = $verifyToken($expiring);
[$s2, $b2] = $resetWith($expiring, newPassword());
check('An expired link is refused for checking and for resetting (410)', $s === 410 && $s2 === 410 && code($b2) === 'RESET_LINK_INVALID', $s . '/' . $s2);

$inactive = $makeUser(3, 'Recovery Inactive');
$pdo->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute(['id' => $inactive['id']]);
$roleless = $makeUser(null, 'Recovery Roleless');
[$s1, $b1] = $recover($inactive['email']);
[$s2, $b2] = $recover($roleless['email']);
check('Deactivated and roleless accounts get the same 202 answer and no email', $s1 === 202 && $s2 === 202 && $b1 === $bKnown && $capturedFor($inactive['email']) === [] && $capturedFor($roleless['email']) === [], $s1 . '/' . $s2);

$adminReset = $makeUser(3, 'Recovery Admin Reset');
$recover($adminReset['email']);
$messages = $capturedFor($adminReset['email']);
$adminResetToken = $messages ? (string) $tokenIn($messages[0]) : '';
[$s] = $admin->request('POST', '/users/' . $adminReset['id'] . '/password-reset', []);
[$s2] = $verifyToken($adminResetToken);
check('An administrator password reset invalidates outstanding recovery links', $s === 200 && $s2 === 410, $s . '/' . $s2);
$emailChange = $makeUser(3, 'Recovery Email Change');
$recover($emailChange['email']);
$messages = $capturedFor($emailChange['email']);
$emailChangeToken = $messages ? (string) $tokenIn($messages[0]) : '';
[$s] = $admin->request('PATCH', '/users/' . $emailChange['id'], ['email' => 'p5c.changed.' . bin2hex(random_bytes(3)) . '@integration.example.test']);
[$s2] = $verifyToken($emailChangeToken);
check('Changing the sign-in email invalidates outstanding recovery links', $s === 200 && $s2 === 410, $s . '/' . $s2);
$profileChange = $makeUser(3, 'Recovery Profile Change');
$profileClient = new Client($base);
$profileClient->login($profileChange['email'], $profileChange['password']);
$recover($profileChange['email']);
$messages = $capturedFor($profileChange['email']);
$profileToken = $messages ? (string) $tokenIn($messages[0]) : '';
[$s] = $profileClient->request('POST', '/me/password', ['currentPassword' => $profileChange['password'], 'newPassword' => newPassword()]);
[$s2] = $verifyToken($profileToken);
check('Changing the password in the profile invalidates outstanding recovery links', $s === 200 && $s2 === 410, $s . '/' . $s2);

$limited = $makeUser(3, 'Recovery Limit');
$answers = [];
for ($i = 0; $i < 4; $i++) {
    [$s, $b] = $recover($limited['email']);
    $answers[] = $s;
}
$count = $pdo->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = :u');
$count->execute(['u' => $limited['id']]);
check('Per account: a 4th request within the hour still answers 202 but sends no email (limit 3)', $answers === [202, 202, 202, 202] && (int) $count->fetchColumn() === 3 && count($capturedFor($limited['email'])) === 3, implode(',', $answers));

// ===========================================================================
section('Notification centre: ownership, roles and read state (Phase 5C)');
[$s, $b] = $customer->request('GET', '/notifications?limit=100');
$customerList = d($b);
check('Customer lists own notifications, with the unread count in meta', $s === 200 && is_int($b['meta']['unread'] ?? null) && ($b['meta']['filter'] ?? '') === 'all', (string) $s);
check('Customer sees the registration of their warranty', in_array('warranty.registered', $types($customerList), true), json_encode($types($customerList)));
$forbiddenForCustomer = array_filter($types($customerList), static fn (string $t): bool => str_starts_with($t, 'account.') || str_starts_with($t, 'system.') || in_array($t, ['replacement.requested', 'claim.approved'], true));
check('Customer never receives staff, manager or administrator notices', $forbiddenForCustomer === [], json_encode(array_values($forbiddenForCustomer)));
[$s, $b] = $manager->request('GET', '/notifications?limit=100');
$managerList = d($b);
check('Manager is told about replacement requests waiting for a decision', in_array('replacement.requested', $types($managerList), true), json_encode($types($managerList)));
check('Manager notices carry no customer contact details', !containsKeyRecursive($managerList, 'email') && !containsKeyRecursive($managerList, 'phone') && !str_contains(json_encode($managerList), '@'), '');
[$s, $b] = $staff->request('GET', '/notifications?limit=100');
$staffList = d($b);
check('Staff are told about replacement decisions and approved claims', in_array('replacement.decided', $types($staffList), true) && in_array('claim.approved', $types($staffList), true), json_encode($types($staffList)));
check('Staff do not receive manager-only notices', !in_array('replacement.requested', $types($staffList), true));
[$s, $b] = $admin->request('GET', '/notifications?limit=100');
$adminTypes = $types(d($b));
check('Administrator receives account and security events only', $adminTypes !== [] && array_filter($adminTypes, static fn (string $t): bool => !str_starts_with($t, 'account.') && !str_starts_with($t, 'system.') && !str_starts_with($t, 'security.')) === [], json_encode($adminTypes));
$customerNoticeId = (int) ($customerList[0]['id'] ?? 0);
[$s, $b] = $customer2->request('POST', '/notifications/' . $customerNoticeId . '/read', []);
check('Another customer cannot mark someone else\'s notification (404)', $s === 404, (string) $s);
[$s, $b] = $staff->request('POST', '/notifications/' . $customerNoticeId . '/read', []);
check('Staff cannot mark a customer\'s notification either (404)', $s === 404, (string) $s);
[$s] = (new Client($base))->request('GET', '/notifications');
check('Notifications need a session (401)', $s === 401, (string) $s);

[$s, $b] = $customer->request('GET', '/notifications/unread-count');
$unreadBefore = (int) (d($b)['unread'] ?? -1);
[$s, $b] = $customer->request('GET', '/notifications?filter=unread');
check('The unread filter lists unread notices only and matches the count', $s === 200 && array_filter(d($b), static fn (array $n): bool => $n['read']) === [] && ($b['meta']['total'] ?? -1) === $unreadBefore, $unreadBefore . ' vs ' . ($b['meta']['total'] ?? '?'));
[$s, $b] = $customer->request('POST', '/notifications/' . $customerNoticeId . '/read', []);
[$s2, $b2] = $customer->request('POST', '/notifications/' . $customerNoticeId . '/read', []);
check('Marking one notice read lowers the unread count; repeating it is harmless', $s === 200 && (d($b)['unread'] ?? -1) === $unreadBefore - 1 && $s2 === 200 && (d($b2)['unread'] ?? -1) === $unreadBefore - 1, $s . ' ' . json_encode(d($b)));
$readAt = $pdo->prepare('SELECT read_at FROM notifications WHERE id = :id');
$readAt->execute(['id' => $customerNoticeId]);
check('Read state is stored in the database', $readAt->fetchColumn() !== null);
[$s, $b] = $customer->request('POST', '/notifications/' . $customerNoticeId . '/read', ['force' => true]);
check('Mark-read accepts an empty JSON object only (422)', $s === 422, (string) $s);
[$s, $b] = $customer->request('POST', '/notifications/read-all', []);
[$s2, $b2] = $customer->request('GET', '/notifications?filter=unread');
check('Mark all read clears the unread list', $s === 200 && (d($b)['unread'] ?? -1) === 0 && $s2 === 200 && d($b2) === [], $s . '/' . $s2);
[$s, $b] = $manager->request('GET', '/notifications?limit=1&page=2');
check('The list is paginated', $s === 200 && count(d($b)) === 1 && ($b['meta']['page'] ?? 0) === 2 && ($b['meta']['total'] ?? 0) >= 2, json_encode($b['meta'] ?? null));
[$s] = $manager->request('GET', '/notifications?filter=bogus');
check('An unknown filter is refused (422)', $s === 422, (string) $s);
$duplicates = (int) $pdo->query('SELECT COUNT(*) FROM (SELECT user_id, event_key FROM notifications GROUP BY user_id, event_key HAVING COUNT(*) > 1) d')->fetchColumn();
$outboxDuplicates = (int) $pdo->query('SELECT COUNT(*) FROM (SELECT event_key FROM email_outbox GROUP BY event_key HAVING COUNT(*) > 1) d')->fetchColumn();
check('No event was recorded twice for the same person, and no email was queued twice', $duplicates === 0 && $outboxDuplicates === 0, $duplicates . '/' . $outboxDuplicates);
$actorNotified = (int) $pdo->query("SELECT COUNT(*) FROM notifications n JOIN audit_logs a ON a.entity_type = 'replacement' AND a.action = 'replacement.approved' AND a.entity_id = n.entity_id AND a.actor_user_id = n.user_id WHERE n.type = 'replacement.decided'")->fetchColumn();
check('Nobody is notified about their own action', $actorNotified === 0, (string) $actorNotified);

// ===========================================================================
section('Notification preferences (Phase 5C)');
[$s, $b] = $customer->request('GET', '/me/notification-preferences');
$prefs = d($b);
$categories = array_column($prefs['categories'] ?? [], null, 'category');
// Migration 012 (orders) adds the order category; this suite runs with every migration applied.
check('Customer preferences list warranty, reminder, claim, repair, replacement and order, email on by default', $s === 200 && array_keys($categories) === ['warranty', 'reminder', 'claim', 'repair', 'replacement', 'order'] && ($categories['claim']['email'] ?? null) === true && ($categories['claim']['inApp'] ?? null) === true && ($categories['order']['email'] ?? null) === true, json_encode($prefs));
check('Security notices are listed as mandatory and locked', ($prefs['mandatory'][0]['category'] ?? '') === 'security' && ($prefs['mandatory'][0]['locked'] ?? false) === true);
[$s, $b] = $customer->request('PUT', '/me/notification-preferences', ['preferences' => [['category' => 'security', 'email' => false]]]);
check('Security notices cannot be turned off (422 MANDATORY_NOTIFICATION)', $s === 422 && ($b['error']['details'][0]['code'] ?? '') === 'MANDATORY_NOTIFICATION', $s . ' ' . json_encode($b['error']['details'] ?? null));
[$s, $b] = $staff->request('GET', '/me/notification-preferences');
$staffCategories = array_column(d($b)['categories'] ?? [], null, 'category');
check('Staff preferences offer claim, replacement and order updates in the app only', $s === 200 && array_keys($staffCategories) === ['claim', 'replacement', 'order'] && array_key_exists('email', $staffCategories['claim']) && $staffCategories['claim']['email'] === null && $staffCategories['order']['email'] === null, json_encode(d($b)));
[$s, $b] = $staff->request('PUT', '/me/notification-preferences', ['preferences' => [['category' => 'claim', 'email' => true]]]);
check('A channel the role does not offer is refused (422 CHANNEL_NOT_AVAILABLE)', $s === 422 && ($b['error']['details'][0]['code'] ?? '') === 'CHANNEL_NOT_AVAILABLE', $s . ' ' . json_encode($b['error']['details'] ?? null));
[$s, $b] = $staff->request('PUT', '/me/notification-preferences', ['preferences' => [['category' => 'warranty', 'inApp' => false]]]);
check('A category the role does not receive is refused (422)', $s === 422, (string) $s);
[$s, $b] = $customer->request('PUT', '/me/notification-preferences', ['preferences' => [['category' => 'claim', 'email' => 'no']]]);
check('A preference must be true or false (422)', $s === 422, (string) $s);
[$s, $b] = $customer->request('PUT', '/me/notification-preferences', ['language' => 'fr']);
check('Language must be en or so (422)', $s === 422, (string) $s);
[$s, $b] = $customer->request('PUT', '/me/notification-preferences', ['language' => 'so', 'preferences' => [['category' => 'claim', 'email' => false], ['category' => 'repair', 'inApp' => false]]]);
[$s2, $b2] = $customer->request('GET', '/me/notification-preferences');
$saved = array_column(d($b2)['categories'] ?? [], null, 'category');
check('Customer turns off claim emails and in-app repair notices, and chooses Somali; it is saved', $s === 200 && $s2 === 200 && ($saved['claim']['email'] ?? null) === false && ($saved['repair']['inApp'] ?? null) === false && (d($b2)['language'] ?? '') === 'so', json_encode(d($b2)));

// Preferences take effect on the next events.
$prefItem = $newItem();
[$s, $b] = $staff->request('POST', '/warranties', ['customerId' => $accounts['customer']['customerId'], 'productItemId' => $prefItem, 'purchaseDate' => gmdate('Y-m-d'), 'coverageStart' => gmdate('Y-m-d'), 'coverageDurationDays' => 365]);
$prefWarranty = (int) (d($b)['id'] ?? 0);
$registeredMail = $pdo->prepare("SELECT language, subject FROM email_outbox WHERE user_id = :u AND template = 'warranty_registered' ORDER BY id DESC LIMIT 1");
$registeredMail->execute(['u' => $accounts['customer']['id']]);
$registeredRow = $registeredMail->fetch();
check('Emails follow the saved language (Somali registration email)', ($registeredRow['language'] ?? '') === 'so', json_encode($registeredRow));
[$s, $b] = $customer->request('POST', '/warranties/' . $prefWarranty . '/claims', ['description' => 'Preference test: speaker crackles.']);
$prefClaim = (int) (d($b)['id'] ?? 0);
$outboxMark = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM email_outbox')->fetchColumn();
$manager->request('POST', '/claims/' . $prefClaim . '/decision', ['decision' => 'approved']);
$claimMail = $pdo->prepare("SELECT COUNT(*) FROM email_outbox WHERE id > :mark AND user_id = :u AND template = 'claim_status_update'");
$claimMail->execute(['mark' => $outboxMark, 'u' => $accounts['customer']['id']]);
$claimNotice = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :u AND type = 'claim.status_changed' AND entity_id = :c");
$claimNotice->execute(['u' => $accounts['customer']['id'], 'c' => $prefClaim]);
check('With claim emails off, a claim decision is shown in the app but not emailed', (int) $claimMail->fetchColumn() === 0 && (int) $claimNotice->fetchColumn() === 1);
[$s, $b] = $staff->request('POST', '/claims/' . $prefClaim . '/repairs', ['notes' => 'Preference test repair.']);
$prefRepair = (int) (d($b)['id'] ?? 0);
$staff->request('PATCH', '/repairs/' . $prefRepair, ['status' => 'completed']);
$repairNotice = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :u AND type = 'repair.completed' AND entity_id = :r");
$repairNotice->execute(['u' => $accounts['customer']['id'], 'r' => $prefRepair]);
$repairMail = $pdo->prepare("SELECT COUNT(*) FROM email_outbox WHERE user_id = :u AND template = 'repair_completed' AND event_key LIKE :key");
$repairMail->execute(['u' => $accounts['customer']['id'], 'key' => 'repair:' . $prefRepair . ':completed%']);
check('With in-app repair notices off, a completed repair is emailed but not shown in the app', (int) $repairNotice->fetchColumn() === 0 && (int) $repairMail->fetchColumn() === 1);
$customer->request('PUT', '/me/notification-preferences', ['language' => 'en', 'preferences' => [['category' => 'claim', 'email' => true], ['category' => 'repair', 'inApp' => true]]]);
$outboxMark = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM email_outbox')->fetchColumn();
[$s] = $staff->request('POST', '/claims/' . $prefClaim . '/status', ['status' => 'resolved']);
$claimMail->execute(['mark' => $outboxMark, 'u' => $accounts['customer']['id']]);
check('After turning claim emails back on, the next claim update is emailed', $s === 200 && (int) $claimMail->fetchColumn() === 1, (string) $s);

// ===========================================================================
section('Email outbox and command-line processing (Phase 5C)');
$cliEnv = ['MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $mailDir];
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'status', '--json'], $cliEnv);
$status = json_decode($out, true);
check('notifications.php status reports the queue (exit 0)', $code === 0 && ($status['database'] ?? '') === $db['name'] && ($status['mailConfig'] ?? '') === 'ok', $code . ' ' . substr($out, 0, 200));
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'bogus'], $cliEnv);
check('An unknown command prints the usage and exits 2', $code === 2, (string) $code);
$cgi = dirname($php) . DIRECTORY_SEPARATOR . 'php-cgi.exe';
if (is_file($cgi)) {
    $process = proc_open([$cgi, '-q', 'cli/notifications.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, ['REDIRECT_STATUS' => '1', 'SCRIPT_FILENAME' => $root . '/cli/notifications.php', 'REQUEST_METHOD' => 'GET'] + getenv());
    $cgiOut = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    check('Run by a web server (CGI), the command answers 404 and does nothing', str_contains((string) $cgiOut, '404') && !str_contains((string) $cgiOut, 'Usage'), substr((string) $cgiOut, 0, 120));
} else {
    echo "  SKIP  php-cgi not found; web-server guard not exercised\n";
}
check('The cli/ folder is denied to web requests (cli/.htaccess)', str_contains((string) @file_get_contents($root . '/cli/.htaccess'), 'Require all denied'));

$pending = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE status = 'pending'")->fetchColumn();
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'outbox', '--dry-run', '--limit=500', '--json'], $cliEnv);
$dry = json_decode($out, true);
$pendingAfterDry = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE status = 'pending'")->fetchColumn();
check('outbox --dry-run reports the due messages and sends nothing', $code === 0 && ($dry['outbox']['due'] ?? -1) === $pending && $pending > 0 && $pendingAfterDry === $pending, $code . ' due ' . ($dry['outbox']['due'] ?? '?') . ' pending ' . $pending);
$filesBefore = count(glob($mailDir . DIRECTORY_SEPARATOR . '*.eml') ?: []);
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'outbox', '--limit=500', '--json'], $cliEnv);
$run = json_decode($out, true);
$filesAfter = count(glob($mailDir . DIRECTORY_SEPARATOR . '*.eml') ?: []);
check('outbox delivers every due message to the local capture folder', $code === 0 && ($run['outbox']['sent'] ?? -1) === $pending && $filesAfter - $filesBefore === $pending, $code . ' ' . substr($out, 0, 200));
$unsent = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE status <> 'sent' OR message_id IS NULL OR sent_at IS NULL")->fetchColumn();
check('Every delivered row is marked sent with its Message-ID and time', $unsent === 0, (string) $unsent);
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'outbox', '--json'], $cliEnv);
$again = json_decode($out, true);
check('Running outbox again sends nothing twice', $code === 0 && ($again['outbox']['due'] ?? -1) === 0 && count(glob($mailDir . DIRECTORY_SEPARATOR . '*.eml') ?: []) === $filesAfter, substr($out, 0, 200));
$customerMails = $capturedFor($accounts['customer']['email']);
$somali = array_values(array_filter($customerMails, static fn (array $m): bool => str_contains($m['headers'], 'Content-Language: so')));
check('Captured customer emails include the Somali registration email, with no external resources', $somali !== [] && !preg_match('/<(img|link|script)\b|src="https?:|url\(/i', $somali[0]['html']), count($somali) . ' Somali message(s)');

// Delivery failure: SMTP to a closed local port; retries with back-off, then failed + admin alert.
$closedPort = random_int(19000, 19499);
$smtpEnv = ['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => (string) $closedPort, 'SMTP_ENCRYPTION' => 'none', 'SMTP_TIMEOUT' => '3', 'MAIL_MAX_ATTEMPTS' => '2', 'SMTP_USERNAME' => 'synthetic-user', 'SMTP_PASSWORD' => 'synthetic-' . bin2hex(random_bytes(6))];
$failItem = $newItem();
$staff->request('POST', '/warranties', ['customerId' => $accounts['customer']['customerId'], 'productItemId' => $failItem, 'purchaseDate' => gmdate('Y-m-d'), 'coverageStart' => gmdate('Y-m-d'), 'coverageDurationDays' => 365]);
$failRow = (int) $pdo->query("SELECT MAX(id) FROM email_outbox WHERE status = 'pending'")->fetchColumn();
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'outbox', '--json'], $smtpEnv);
$first = json_decode($out, true);
$row = $pdo->query('SELECT status, attempts, last_error, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), next_attempt_at) AS wait FROM email_outbox WHERE id = ' . $failRow)->fetch();
check('A failed delivery is kept for a retry with back-off (pending, attempt 1, about 60 s)', $code === 0 && ($first['outbox']['retry'] ?? 0) === 1 && $row['status'] === 'pending' && (int) $row['attempts'] === 1 && (int) $row['wait'] >= 50 && (int) $row['wait'] <= 70, $code . ' ' . json_encode($row));
check('The stored error is short and contains no SMTP password', $row['last_error'] !== null && strlen((string) $row['last_error']) <= 255 && !str_contains((string) $row['last_error'], $smtpEnv['SMTP_PASSWORD']), (string) $row['last_error']);
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'outbox', '--json'], $smtpEnv);
$notDue = json_decode($out, true);
check('The message is not retried before its next attempt time', ($notDue['outbox']['due'] ?? -1) === 0, substr($out, 0, 160));
$pdo->exec('UPDATE email_outbox SET next_attempt_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id = ' . $failRow);
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'outbox', '--json'], $smtpEnv);
$second = json_decode($out, true);
$row = $pdo->query('SELECT status, attempts FROM email_outbox WHERE id = ' . $failRow)->fetch();
check('After the last attempt (MAIL_MAX_ATTEMPTS) the message is marked failed', ($second['outbox']['failed'] ?? 0) === 1 && $row['status'] === 'failed' && (int) $row['attempts'] === 2, json_encode($row));
[$s, $b] = $admin->request('GET', '/notifications');
$alert = array_values(array_filter(d($b), static fn (array $n): bool => $n['type'] === 'system.email_failed' && ($n['params']['outboxId'] ?? 0) === $failRow));
check('Administrators are alerted about the undelivered email (no recipient address in the notice)', count($alert) === 1 && !str_contains(json_encode($alert), '@'), json_encode($alert));
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'outbox', '--json'], $smtpEnv);
check('A failed message is not sent again automatically', (json_decode($out, true)['outbox']['due'] ?? -1) === 0, substr($out, 0, 160));

// TLS: an SMTP server with a self-signed certificate is refused.
$tlsPort = random_int(19500, 19999);
// The certificate file is created (and later removed) here: the sink is
// stopped from outside, so its own shutdown function would never run.
$tlsPemFile = createTestTempFile('dmdtls');
$sink = proc_open([$php, $root . '/tests/tls_sink.php', (string) $tlsPort, '12', $tlsPemFile], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sinkPipes, $root);
$ready = trim((string) fgets($sinkPipes[1]));
if ($ready === 'ready') {
    $tlsItem = $newItem();
    $staff->request('POST', '/warranties', ['customerId' => $accounts['customer']['customerId'], 'productItemId' => $tlsItem, 'purchaseDate' => gmdate('Y-m-d'), 'coverageStart' => gmdate('Y-m-d'), 'coverageDurationDays' => 365]);
    $tlsRow = (int) $pdo->query("SELECT MAX(id) FROM email_outbox WHERE status = 'pending'")->fetchColumn();
    [$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'outbox', '--json'], ['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => (string) $tlsPort, 'SMTP_ENCRYPTION' => 'smtps', 'SMTP_TIMEOUT' => '5']);
    proc_terminate($sink);
    $sinkLog = (string) stream_get_contents($sinkPipes[1]);
    $row = $pdo->query('SELECT status, attempts, sent_at FROM email_outbox WHERE id = ' . $tlsRow)->fetch();
    check('SMTP over TLS refuses a server whose certificate cannot be verified (nothing is sent)', str_contains($sinkLog, 'handshake-failed') && !str_contains($sinkLog, 'handshake-ok') && $row['status'] === 'pending' && $row['sent_at'] === null && (int) $row['attempts'] === 1, trim($sinkLog) . ' ' . json_encode($row));
    $pdo->exec("UPDATE email_outbox SET status = 'cancelled' WHERE id = " . $tlsRow);
} else {
    proc_terminate($sink);
    echo "  SKIP  TLS listener could not start ({$ready}); certificate verification not exercised\n";
}
fclose($sinkPipes[1]);
fclose($sinkPipes[2]);
proc_close($sink);
removeTestTempFile($tlsPemFile);
check('The temporary TLS certificate file is removed after the check', !is_file($tlsPemFile), $tlsPemFile);

$inside = $root . DIRECTORY_SEPARATOR . 'p5c-capture-' . bin2hex(random_bytes(3));
[$code, $out] = runCliTool($php, $root, $db, ['-r', 'require "api/config/config.php"; require "api/helpers/mailer.php"; try { deliverMail(new MailMessage("x@example.test", "X", "s", "<p>h</p>", "t", mailMessageId("probe"), "en")); echo "delivered"; } catch (MailDeliveryException $e) { echo "refused: ", $e->getMessage(); }'], ['MAIL_TRANSPORT' => 'capture', 'MAIL_CAPTURE_DIR' => $inside]);
check('Local capture refuses a folder inside the project (it could be downloaded)', str_contains($out, 'refused') && str_contains($out, 'outside the project'), trim($out));
if (is_dir($inside)) {
    @rmdir($inside);
}
$probe = 'require "api/config/config.php"; require "api/helpers/mailer.php"; echo json_encode(["transport" => MAIL_TRANSPORT, "error" => mailConfigurationError()]);';
$prodBase = ['APP_ENV' => 'production', 'APP_PUBLIC_URL' => 'https://warranty.example.test/lab3', 'MAIL_TRANSPORT' => ''];
$results = [];
foreach ([
    'unset' => [],
    'capture' => ['MAIL_TRANSPORT' => 'capture'],
    'plain smtp' => ['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => 'smtp.example.test', 'SMTP_ENCRYPTION' => 'none'],
    'http url' => ['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => 'smtp.example.test', 'APP_PUBLIC_URL' => 'http://warranty.example.test/lab3'],
    // RC2: production SMTP must sign in with the sender mailbox (tests/rc2_operations.php covers the refusals).
    'complete' => ['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => 'smtp.example.test', 'SMTP_ENCRYPTION' => 'starttls', 'SMTP_USERNAME' => 'noreply@warranty.example.test',
        'MAIL_FROM_ADDRESS' => 'noreply@warranty.example.test', 'SMTP_PASSWORD' => 'synthetic-' . bin2hex(random_bytes(6))],
] as $label => $env) {
    [, $out] = runCliTool($php, $root, $db, ['-r', $probe], $env + $prodBase);
    $results[$label] = json_decode($out, true)['error'] ?? 'ok';
}
check('Production never falls back to local capture: unset, capture, unencrypted SMTP and an http link are configuration errors', $results['unset'] !== 'ok' && $results['capture'] !== 'ok' && $results['plain smtp'] !== 'ok' && $results['http url'] !== 'ok' && $results['complete'] === 'ok', json_encode($results));

// ===========================================================================
section('Expiry reminders (Phase 5C)');
$T = '2031-03-01';
$reminderCustomer = $accounts['customer2'];
$reminderSet = [];
foreach (['d30' => 30, 'd20' => 20, 'd7' => 7, 'd1' => 1, 'd0' => 0, 'past' => -1, 'revoked' => 7, 'transferred' => 7, 'far' => 45] as $label => $days) {
    $expires = addCalendarDaysTest($T, $days);
    $reminderSet[$label] = $insertWarranty($reminderCustomer['customerId'], $newItem(), addCalendarDaysTest($expires, -364), $expires);
}
$pdo->exec('UPDATE warranties SET revoked_at = UTC_TIMESTAMP() WHERE id = ' . $reminderSet['revoked']);
$pdo->exec('UPDATE warranties SET transferred_at = UTC_TIMESTAMP() WHERE id = ' . $reminderSet['transferred']);
$pdo->prepare('INSERT INTO customers (full_name, phone, email) VALUES (:n, :p, :e)')->execute(['n' => 'Walk-in Customer', 'p' => '+252610009999', 'e' => 'walkin.' . bin2hex(random_bytes(3)) . '@contact.example.test']);
$walkIn = (int) $pdo->lastInsertId();
$reminderSet['walkin'] = $insertWarranty($walkIn, $newItem(), addCalendarDaysTest(addCalendarDaysTest($T, 7), -364), addCalendarDaysTest($T, 7));
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'reminders', '--dry-run', '--test-date=' . $T, '--json'], $cliEnv);
$dry = json_decode($out, true);
$recorded = (int) $pdo->query('SELECT COUNT(*) FROM warranty_reminders')->fetchColumn();
$dryIds = array_column($dry['reminderItems'] ?? [], 'warrantyId');
sort($dryIds);
$expectedIds = [$reminderSet['d30'], $reminderSet['d20'], $reminderSet['d7'], $reminderSet['d1'], $reminderSet['d0']];
sort($expectedIds);
check('reminders --dry-run lists the 30, 20 (catch-up), 7, 1 and 0-day warranties and records nothing', $code === 0 && $dryIds === $expectedIds && $recorded === 0 && ($dry['reminders']['noRecipient'] ?? 0) === 1, $code . ' ' . substr($out, 0, 300));
$offsets = array_column($dry['reminderItems'] ?? [], 'offset', 'warrantyId');
check('Each warranty gets the right reminder (20 days left uses the 30-day reminder)', ($offsets[$reminderSet['d30']] ?? null) === 30 && ($offsets[$reminderSet['d20']] ?? null) === 30 && ($offsets[$reminderSet['d7']] ?? null) === 7 && ($offsets[$reminderSet['d1']] ?? null) === 1 && ($offsets[$reminderSet['d0']] ?? null) === 0, json_encode($offsets));
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'reminders', '--test-date=' . $T, '--json'], $cliEnv);
$sent = json_decode($out, true);
$reminderNotices = $pdo->prepare("SELECT entity_id, params FROM notifications WHERE user_id = :u AND type = 'warranty.expiry_reminder' ORDER BY entity_id");
$reminderNotices->execute(['u' => $reminderCustomer['id']]);
$noticeRows = $reminderNotices->fetchAll();
$noticeIds = array_map('intval', array_column($noticeRows, 'entity_id'));
sort($noticeIds);
check('reminders sends five in-app reminders to the warranty owner', $code === 0 && ($sent['reminders']['sent'] ?? 0) === 5 && $noticeIds === $expectedIds, substr($out, 0, 200));
$excluded = array_intersect($noticeIds, [$reminderSet['past'], $reminderSet['revoked'], $reminderSet['transferred'], $reminderSet['far'], $reminderSet['walkin']]);
check('Expired, revoked, transferred and far-off warranties get no reminder', $excluded === []);
$reminderMails = $pdo->prepare("SELECT COUNT(*) FROM email_outbox WHERE user_id = :u AND template = 'warranty_expiry_reminder'");
$reminderMails->execute(['u' => $reminderCustomer['id']]);
check('Each reminder is also queued as an email (customer emails on by default)', (int) $reminderMails->fetchColumn() === 5);
$dayZero = array_values(array_filter($noticeRows, static fn (array $r): bool => (int) $r['entity_id'] === $reminderSet['d0']));
check('The reminder states the days left (0 = ends today)', ($dayZero ? json_decode($dayZero[0]['params'], true)['daysLeft'] ?? null : null) === 0);
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'reminders', '--test-date=' . $T, '--json'], $cliEnv);
$repeat = json_decode($out, true);
check('Running reminders again the same day sends nothing twice', ($repeat['reminders']['sent'] ?? -1) === 0 && ($repeat['reminders']['alreadySent'] ?? 0) === 5, substr($out, 0, 200));
[$code, $out] = runCliTool($php, $root, $db, ['cli/notifications.php', 'reminders', '--test-date=' . addCalendarDaysTest($T, 1), '--json'], $cliEnv);
$next = json_decode($out, true);
check('The next day only the 1-day warranty gets its "ends today" reminder', ($next['reminders']['sent'] ?? -1) === 1, substr($out, 0, 200));
$customer2->request('PUT', '/me/notification-preferences', ['preferences' => [['category' => 'reminder', 'email' => false]]]);
$extra = $insertWarranty($reminderCustomer['customerId'], $newItem(), addCalendarDaysTest(addCalendarDaysTest($T, 31), -364), addCalendarDaysTest($T, 31));
$mailsBefore = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE template = 'warranty_expiry_reminder'")->fetchColumn();
runCliTool($php, $root, $db, ['cli/notifications.php', 'reminders', '--test-date=' . addCalendarDaysTest($T, 1)], $cliEnv);
$mailsAfter = (int) $pdo->query("SELECT COUNT(*) FROM email_outbox WHERE template = 'warranty_expiry_reminder'")->fetchColumn();
$extraNotice = (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE type = 'warranty.expiry_reminder' AND entity_id = " . $extra)->fetchColumn();
check('With reminder emails turned off, the reminder is shown in the app only', $extraNotice === 1 && $mailsAfter === $mailsBefore, $extraNotice . ' / ' . ($mailsAfter - $mailsBefore));
$customer2->request('PUT', '/me/notification-preferences', ['preferences' => [['category' => 'reminder', 'email' => true]]]);
// Synthetic set-up only: the "transferred" warranty above has no successor; revoke it
// instead so the integrity audit later in this suite sees consistent data.
$pdo->exec('UPDATE warranties SET transferred_at = NULL, revoked_at = UTC_TIMESTAMP() WHERE id = ' . $reminderSet['transferred']);
[$code] = runCliTool($php, $root, $db, ['cli/notifications.php', 'reminders', '--test-date=2031-02-30'], $cliEnv);
check('An impossible --test-date is refused (exit 2)', $code === 2, (string) $code);
[$code, , $err] = runCliTool($php, $root, $db, ['cli/notifications.php', 'reminders', '--dry-run', '--test-date=' . $T], $cliEnv + ['APP_ENV' => 'production']);
check('--test-date is refused in production (exit 2)', $code === 2 && str_contains($err, 'test mode'), $code . ' ' . trim($err));
[$code, $out] = runCliTool($php, $root, $db, ['cli/maintenance.php', '--dry-run', '--json'], $cliEnv);
$maintenance = json_decode($out, true);
check('maintenance.php --dry-run reports retention counts and deletes nothing', $code === 0 && is_array($maintenance['deleted'] ?? null), $code . ' ' . substr($out, 0, 200));

// ===========================================================================
section('Business time zone: date boundaries at midnight (Phase 5C)');
$D = '2030-06-15';
$tzWarranty = $insertWarranty($accounts['customer']['customerId'], $newItem(), '2029-06-16', $D);
$pdo->exec("UPDATE warranties SET created_at = '{$D} 20:30:00' WHERE id = " . $tzWarranty);
$statusAt = function (string $moment, string $zone) use ($restartServer, $staff, $tzWarranty): array {
    $restartServer(['APP_TEST_NOW' => $moment, 'BUSINESS_TIMEZONE' => $zone]);
    [$s, $b] = $staff->request('GET', '/warranties/' . $tzWarranty);
    [$s2, $b2] = $staff->request('GET', '/dashboard');
    return [d($b)['status'] ?? '?', (int) (d($b2)['workload']['registeredByMe']['warrantiesToday'] ?? -1)];
};
[$st1, $today1] = $statusAt($D . 'T20:59:59Z', 'Africa/Mogadishu');
[$st2, $today2] = $statusAt($D . 'T21:00:00Z', 'Africa/Mogadishu');
check('Africa/Mogadishu: a warranty ending on 15 June is active at 23:59:59 local time (20:59:59 UTC)', $st1 === 'active', $st1);
check('Africa/Mogadishu: the same warranty is expired at local midnight (21:00 UTC)', $st2 === 'expired', $st2);
check('"Registered today" follows the business day: 20:30 UTC counts on 15 June, not after local midnight', $today1 >= 1 && $today2 === $today1 - 1, $today1 . ' then ' . $today2);
[$st3] = $statusAt($D . 'T21:00:00Z', 'UTC');
[$st4] = $statusAt('2030-06-16T00:00:00Z', 'UTC');
check('With BUSINESS_TIMEZONE=UTC the change happens at UTC midnight instead', $st3 === 'active' && $st4 === 'expired', $st3 . '/' . $st4);
$stored = $pdo->query('SELECT created_at, expires_on FROM warranties WHERE id = ' . $tzWarranty)->fetch();
check('Stored values are unchanged: UTC timestamp and date-only expiry', $stored['created_at'] === $D . ' 20:30:00' && $stored['expires_on'] === $D, json_encode($stored));
$restartServer(['BUSINESS_TIMEZONE' => 'Mars/Olympus']);
[$s, $b] = $staff->request('GET', '/warranties/' . $tzWarranty);
check('An invalid BUSINESS_TIMEZONE stops the API with a configuration error, not a wrong date', $s === 500 && code($b) === 'CONFIGURATION_ERROR', $s . ' ' . code($b));
$restartServer();

// ===========================================================================
section('Replacement coverage at approval (Phase 5C)');
$D0 = '2031-05-10';
$at = static fn (string $date): string => $date . 'T09:00:00Z';
$scenario = [];
// expiries: delayed (65 days left at approval), same-day, ends on the approval day,
// already ended at approval, and two approvals from before migration 004.
foreach (['delayed' => 64, 'sameDay' => 40, 'lastDay' => 0, 'ended' => -1, 'legacyActive' => 30, 'legacyEnded' => 2] as $label => $offset) {
    $expires = addCalendarDaysTest($D0, $offset);
    $warrantyId = $insertWarranty($accounts['customer']['customerId'], $newItem(), addCalendarDaysTest($expires, -364), $expires);
    $scenario[$label] = ['warranty' => $warrantyId, 'expires' => $expires, 'item' => $newItem()];
}
$restartServer(['APP_TEST_NOW' => $at(addCalendarDaysTest($D0, -5))]);
foreach ($scenario as $label => $data) {
    [$s, $b] = $staff->request('POST', '/warranties/' . $data['warranty'] . '/claims', ['description' => 'Coverage test ' . $label . ': device will not power on.']);
    $claimId = (int) (d($b)['id'] ?? 0);
    $manager->request('POST', '/claims/' . $claimId . '/decision', ['decision' => 'approved']);
    [$s, $b] = $staff->request('POST', '/claims/' . $claimId . '/replacements', []);
    $scenario[$label]['replacement'] = (int) (d($b)['id'] ?? 0);
}
check('Six replacement requests prepared five days before approval', count(array_filter(array_column($scenario, 'replacement'))) === 6, json_encode(array_column($scenario, 'replacement')));
$restartServer(['APP_TEST_NOW' => $at($D0)]);
$approvals = [];
foreach ($scenario as $label => $data) {
    [$s, $b] = $manager->request('POST', '/replacements/' . $data['replacement'] . '/decision', ['decision' => 'approved']);
    $approvals[$label] = d($b) + ['httpStatus' => $s, 'errorCode' => code($b)];
}
check('Approval records the business date, original expiry and coverage left (65 days, inclusive)', ($approvals['delayed']['approvedOn'] ?? '') === $D0 && ($approvals['delayed']['approvalExpiresOn'] ?? '') === $scenario['delayed']['expires'] && ($approvals['delayed']['approvalRemainingDays'] ?? 0) === 65, json_encode(array_intersect_key($approvals['delayed'], array_flip(['httpStatus', 'errorCode', 'approvedOn', 'approvalExpiresOn', 'approvalRemainingDays']))));
check('Approval on the last day of coverage records 1 day left; after expiry it records 0', ($approvals['lastDay']['approvalRemainingDays'] ?? -1) === 1 && ($approvals['ended']['approvalRemainingDays'] ?? -1) === 0, ($approvals['lastDay']['approvalRemainingDays'] ?? '?') . '/' . ($approvals['ended']['approvalRemainingDays'] ?? '?'));
$auditSnapshot = $pdo->query("SELECT details FROM audit_logs WHERE action = 'replacement.approved' AND entity_id = " . $scenario['delayed']['replacement'])->fetchColumn();
check('The approval audit records the snapshot', json_decode((string) $auditSnapshot, true) === ['approvedOn' => $D0, 'originalExpiresOn' => $scenario['delayed']['expires'], 'remainingDays' => 65], (string) $auditSnapshot);
[$s, $b] = $staff->request('GET', '/notifications?limit=100');
$review = array_values(array_filter(d($b), static fn (array $n): bool => $n['type'] === 'replacement.decided' && $n['entityId'] === $scenario['ended']['replacement']));
check('Staff are told that the approval without coverage needs review', count($review) === 1 && ($review[0]['params']['coverageReview'] ?? false) === true, json_encode($review));
$pdo->exec('UPDATE replacements SET approved_on = NULL, approval_expires_on = NULL, approval_remaining_days = NULL WHERE id IN (' . $scenario['legacyActive']['replacement'] . ', ' . $scenario['legacyEnded']['replacement'] . ')');

[$s, $b] = $staff->request('POST', '/replacements/' . $scenario['sameDay']['replacement'] . '/finalize', ['replacementProductItemId' => $scenario['sameDay']['item']]);
$same = d($b);
check('Completed on the approval day: the new warranty ends on the original date (no extension)', $s === 200 && ($same['transfer']['expiresOn'] ?? '') === $scenario['sameDay']['expires'] && ($same['transfer']['extensionDays'] ?? -1) === 0, $s . ' ' . json_encode($same['transfer'] ?? code($b)));
[$s, $b] = $staff->request('POST', '/replacements/' . $scenario['ended']['replacement'] . '/finalize', ['replacementProductItemId' => $scenario['ended']['item']]);
$untouched = $pdo->query('SELECT transferred_at FROM warranties WHERE id = ' . $scenario['ended']['warranty'])->fetchColumn();
check('No coverage at approval: completion is refused for review (409 COVERAGE_REVIEW_REQUIRED) and nothing is transferred', $s === 409 && code($b) === 'COVERAGE_REVIEW_REQUIRED' && ($b['error']['details'][0]['code'] ?? '') === 'NO_COVERAGE_AT_APPROVAL' && $untouched === null, $s . ' ' . code($b));

$restartServer(['APP_TEST_NOW' => $at(addCalendarDaysTest($D0, 10))]);
$finalizeDelayed = curl_multi_init();
$handles = [];
foreach ([0, 1] as $n) {
    $handle = curl_init($base . '/replacements/' . $scenario['delayed']['replacement'] . '/finalize');
    curl_setopt_array($handle, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => (fn () => $this->cookieFile)->call($staff),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-CSRF-Token: ' . $staff->csrf],
        CURLOPT_POSTFIELDS => json_encode(['replacementProductItemId' => $scenario['delayed']['item']])]);
    curl_multi_add_handle($finalizeDelayed, $handle);
    $handles[] = $handle;
}
do {
    curl_multi_exec($finalizeDelayed, $running);
    curl_multi_select($finalizeDelayed, 0.1);
} while ($running);
$results = array_map(static fn ($h): array => [(int) curl_getinfo($h, CURLINFO_HTTP_CODE), json_decode((string) curl_multi_getcontent($h), true)], $handles);
foreach ($handles as $handle) {
    curl_multi_remove_handle($finalizeDelayed, $handle);
}
curl_multi_close($finalizeDelayed);
$statuses = array_column($results, 0);
sort($statuses);
$won = array_values(array_filter($results, static fn (array $r): bool => $r[0] === 200))[0][1]['data'] ?? [];
$expectedExpiry = addCalendarDaysTest($scenario['delayed']['expires'], 10);
check('Two simultaneous completions: exactly one succeeds, the other is refused (409)', $statuses === [200, 409], json_encode($statuses));
check('Completed 10 days after approval: the new warranty keeps the 65 days left (ends 10 days later)', ($won['transfer']['expiresOn'] ?? '') === $expectedExpiry && ($won['transfer']['coverageStart'] ?? '') === addCalendarDaysTest($D0, 10) && ($won['transfer']['extensionDays'] ?? 0) === 10 && ($won['transfer']['remainingDaysAtApproval'] ?? 0) === 65, json_encode($won['transfer'] ?? null));
$transfers = (int) $pdo->query('SELECT COUNT(*) FROM warranties WHERE transferred_from_warranty_id = ' . $scenario['delayed']['warranty'])->fetchColumn();
check('Only one replacement warranty continues the original', $transfers === 1, (string) $transfers);
$finalAudit = json_decode((string) $pdo->query("SELECT details FROM audit_logs WHERE action = 'replacement.finalized' AND entity_id = " . $scenario['delayed']['replacement'])->fetchColumn(), true);
check('The completion audit documents approval date, original expiry, coverage left, new expiry and extension', ($finalAudit['approvedOn'] ?? '') === $D0 && ($finalAudit['originalExpiresOn'] ?? '') === $scenario['delayed']['expires'] && ($finalAudit['remainingDaysAtApproval'] ?? 0) === 65 && ($finalAudit['replacementExpiresOn'] ?? '') === $expectedExpiry && ($finalAudit['extensionDays'] ?? 0) === 10, json_encode($finalAudit));
[$s, $b] = $staff->request('POST', '/replacements/' . $scenario['lastDay']['replacement'] . '/finalize', ['replacementProductItemId' => $scenario['lastDay']['item']]);
check('Approved on the last day, completed later: the new warranty covers the issue day (never already expired)', $s === 200 && ($b['data']['transfer']['expiresOn'] ?? '') === addCalendarDaysTest($D0, 10) && ($b['data']['transfer']['coverageDurationDays'] ?? 0) === 1, $s . ' ' . json_encode($b['data']['transfer'] ?? code($b)));
[$s, $b] = $staff->request('POST', '/replacements/' . $scenario['legacyActive']['replacement'] . '/finalize', ['replacementProductItemId' => $scenario['legacyActive']['item']]);
check('An approval from before migration 004 completes while the original is active, ending on the original date', $s === 200 && ($b['data']['transfer']['expiresOn'] ?? '') === $scenario['legacyActive']['expires'], $s . ' ' . json_encode($b['data']['transfer'] ?? code($b)));
[$s, $b] = $staff->request('POST', '/replacements/' . $scenario['legacyEnded']['replacement'] . '/finalize', ['replacementProductItemId' => $scenario['legacyEnded']['item']]);
check('An approval from before migration 004 on an expired warranty needs review (409, NO_APPROVAL_SNAPSHOT)', $s === 409 && ($b['error']['details'][0]['code'] ?? '') === 'NO_APPROVAL_SNAPSHOT', $s . ' ' . code($b));
$restartServer();
$coverageFindings = array_values(array_filter(runIntegrityAudit($pdo, $root), static fn (array $f): bool => in_array($f['check'], ['REPLACEMENT_COVERAGE_SHORTENED', 'FINALIZED_WITHOUT_TRANSFER', 'TRANSFER_CHAIN_BROKEN'], true)));
check('The audit finds no shortened coverage and no broken transfer', $coverageFindings === [], json_encode($coverageFindings));
$legacyFindings = array_column(array_filter(runIntegrityAudit($pdo, $root), static fn (array $f): bool => $f['check'] === 'APPROVED_REPLACEMENT_WITHOUT_SNAPSHOT'), 'record');
check('The audit lists the approval still waiting for review without a snapshot', $legacyFindings === ['RPL-' . str_pad((string) $scenario['legacyEnded']['replacement'], 6, '0', STR_PAD_LEFT)], json_encode($legacyFindings));

// ===========================================================================
section('Notifications follow the current role (Phase 5C)');
$mover = $makeUser(3, 'Role Mover');
$moverClient = new Client($base);
$moverClient->login($mover['email'], $mover['password']);
$moverItem = $newItem();
[, $b] = $staff->request('POST', '/warranties', ['customerId' => $accounts['customer2']['customerId'], 'productItemId' => $moverItem, 'purchaseDate' => gmdate('Y-m-d'), 'coverageStart' => gmdate('Y-m-d'), 'coverageDurationDays' => 365]);
[, $b] = $staff->request('POST', '/warranties/' . (int) (d($b)['id'] ?? 0) . '/claims', ['description' => 'Role test: cracked casing.']);
$moverClaim = (int) (d($b)['id'] ?? 0);
$manager->request('POST', '/claims/' . $moverClaim . '/decision', ['decision' => 'approved']);
[$s, $b] = $moverClient->request('GET', '/notifications');
$beforeMove = array_values(array_filter(d($b), static fn (array $n): bool => $n['type'] === 'claim.approved' && $n['entityId'] === $moverClaim));
check('As staff, the account is told the claim was approved', count($beforeMove) === 1, json_encode($types(d($b))));
[$s] = $admin->request('PUT', '/users/' . $mover['id'] . '/role', ['roleId' => 2]);
$moverClient->login($mover['email'], $mover['password']);
[$s2, $b] = $moverClient->request('GET', '/notifications');
$afterTypes = $types(d($b));
check('After moving to manager, staff notices are no longer listed, and the role change is shown as a security notice', $s === 200 && $s2 === 200 && !in_array('claim.approved', $afterTypes, true) && in_array('security.role_changed', $afterTypes, true), $s . ' ' . json_encode($afterTypes));
[$s] = $moverClient->request('POST', '/notifications/' . (int) ($beforeMove[0]['id'] ?? 0) . '/read', []);
check('A notice from the previous role cannot be opened or marked (404)', $s === 404, (string) $s);

// ===========================================================================
section('Recovery delivery failure and configuration (Phase 5C)');
$restartServer(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '127.0.0.1', 'SMTP_PORT' => (string) $closedPort, 'SMTP_ENCRYPTION' => 'none', 'SMTP_TIMEOUT' => '3']);
$undelivered = $makeUser(3, 'Recovery Undelivered');
[$s, $b] = $recover($undelivered['email']);
$tokenRow = $pdo->prepare('SELECT invalidated_at IS NOT NULL AS invalidated FROM password_reset_tokens WHERE user_id = :u');
$tokenRow->execute(['u' => $undelivered['id']]);
$failedRecord = $pdo->prepare("SELECT status FROM email_outbox WHERE user_id = :u AND template = 'password_recovery'");
$failedRecord->execute(['u' => $undelivered['id']]);
$failAudit = $pdo->prepare("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.recovery_delivery_failed' AND entity_id = :u");
$failAudit->execute(['u' => $undelivered['id']]);
check('If the recovery email cannot be delivered: same 202 answer, link invalidated, failure recorded and audited', $s === 202 && $b === $bKnown && (int) $tokenRow->fetchColumn() === 1 && $failedRecord->fetchColumn() === 'failed' && (int) $failAudit->fetchColumn() === 1, (string) $s);
$restartServer(['MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => '']);
[$s, $b] = $recover($undelivered['email']);
check('With email not configured, recovery answers 503 RECOVERY_UNAVAILABLE (never pretends to send)', $s === 503 && code($b) === 'RECOVERY_UNAVAILABLE', $s . ' ' . code($b));
$restartServer();

// ===========================================================================
section('Recovery rate limits per network address (run last in Phase 5C)');
$fromIp = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.recovery_requested' AND ip_address = '127.0.0.1' AND occurred_at > UTC_TIMESTAMP() - INTERVAL 60 MINUTE")->fetchColumn();
$limit = (int) ($serverEnv['RECOVERY_MAX_PER_IP'] ?? 10);
$codes = [];
for ($i = $fromIp; $i < $limit; $i++) {
    [$s] = $recover('flood.' . $i . '@integration.example.test');
    $codes[] = $s;
}
[$s, $b] = $recover('flood.last@integration.example.test');
check('Per address: requests above RECOVERY_MAX_PER_IP per hour are refused (429 RECOVERY_THROTTLED)', array_unique($codes ?: [202]) === [202] && $s === 429 && code($b) === 'RECOVERY_THROTTLED', count($codes) . ' accepted, then ' . $s);
$resetFailures = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.reset_failed' AND ip_address = '127.0.0.1' AND occurred_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE")->fetchColumn();
$resetLimit = 20;
for ($i = $resetFailures; $i < $resetLimit; $i++) {
    $verifyToken(str_repeat('B', 42) . chr(65 + $i % 26));
}
[$s, $b] = $verifyToken(str_repeat('C', 43));
check('Per address: repeated invalid reset links are refused (429 RESET_THROTTLED)', $s === 429 && code($b) === 'RESET_THROTTLED', $s . ' ' . code($b));

foreach ($p5Logs as $log) {
    $text = (string) @file_get_contents($log);
    $errors = preg_match_all('/PHP (Fatal|Warning|Notice|Deprecated|Parse)/', $text);
    check('No PHP errors in an earlier Phase 5C server log', $errors === 0, $errors . ' found: ' . substr((string) preg_replace('/\s+/', ' ', $text), 0, 300));
    @unlink($log);
}
