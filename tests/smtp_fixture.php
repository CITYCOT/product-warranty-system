<?php
declare(strict_types=1);

/*
 * Scriptable local SMTP server for the email delivery tests (RC2). It listens
 * on 127.0.0.1 only, serves one connection at a time for a few seconds and
 * appends one line per event to a log file, so a test can see exactly what a
 * client did. It never relays or stores mail and never logs passwords.
 *
 * Usage: php tests/smtp_fixture.php <port> <seconds> <mode> <log file> [delay ms] [certificate file]
 *
 * Modes
 *   ok                   a normal server (no STARTTLS offered)
 *   slow                 like ok, but waits <delay ms> before every reply
 *   hang-after-data      accepts the message text, then never answers the final "."
 *                        (the client cannot know whether the message was accepted)
 *   tempfail             answers 451 (try again later) to RCPT TO
 *   starttls-selfsigned  offers STARTTLS and then presents a freshly generated
 *                        self-signed certificate, which a client must refuse
 *
 * Log lines: ready, connect, ehlo, starttls, tls-ok, tls-failed, auth <user>,
 * mail-from <address>, rcpt <address>, data <message-id> from=<address>,
 * accepted, quit, closed. The log file must be an existing, empty dmd*.tmp file
 * created by the caller with tempnam(); the certificate file likewise (the
 * caller removes both: the fixture may be stopped from outside).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$port = (int) ($argv[1] ?? 0);
$seconds = max(1, min(120, (int) ($argv[2] ?? 10)));
$mode = (string) ($argv[3] ?? 'ok');
$logFile = (string) ($argv[4] ?? '');
$delayMs = max(0, min(30000, (int) ($argv[5] ?? 0)));
$certFile = (string) ($argv[6] ?? '');

$callerFile = static fn (string $path): bool => is_file($path) && filesize($path) === 0 && preg_match('/^dmd\w*\.tmp$/i', basename($path)) === 1;
if (!in_array($mode, ['ok', 'slow', 'hang-after-data', 'tempfail', 'starttls-selfsigned'], true) || $port < 1024 || !$callerFile($logFile)) {
    fwrite(STDERR, "usage: smtp_fixture.php <port> <seconds> <mode> <empty dmd*.tmp log file> [delay ms] [empty dmd*.tmp certificate file]\n");
    exit(2);
}

$log = static function (string $line) use ($logFile): void {
    file_put_contents($logFile, $line . "\n", FILE_APPEND | LOCK_EX);
};

if ($mode === 'starttls-selfsigned') {
    if (!$callerFile($certFile)) {
        fwrite(STDERR, "starttls-selfsigned needs an empty dmd*.tmp certificate file\n");
        exit(2);
    }
    $config = array_filter(['config' => getenv('OPENSSL_CONF') ?: (is_file('C:/xampp/php/extras/ssl/openssl.cnf') ? 'C:/xampp/php/extras/ssl/openssl.cnf' : null)]);
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $config);
    $csr = $key ? openssl_csr_new(['commonName' => '127.0.0.1'], $key, $config + ['digest_alg' => 'sha256']) : false;
    $cert = $csr ? openssl_csr_sign($csr, null, $key, 1, $config + ['digest_alg' => 'sha256']) : false;
    if ($cert === false || !openssl_x509_export($cert, $certPem) || !openssl_pkey_export($key, $keyPem, null, $config)) {
        $log('setup-failed');
        exit(1);
    }
    file_put_contents($certFile, $certPem . $keyPem);
}

$context = stream_context_create($mode === 'starttls-selfsigned'
    ? ['ssl' => ['local_cert' => $certFile, 'verify_peer' => false, 'allow_self_signed' => true]]
    : []);
$server = @stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($server === false) {
    $log('listen-failed');
    exit(1);
}
$log('ready');

$reply = static function ($client, string $text) use ($mode, $delayMs): void {
    if ($mode === 'slow' && $delayMs > 0) {
        usleep($delayMs * 1000);
    }
    @fwrite($client, $text . "\r\n");
};

$deadline = microtime(true) + $seconds;
while (microtime(true) < $deadline) {
    $client = @stream_socket_accept($server, 0.25);
    if ($client === false) {
        continue;
    }
    $log('connect');
    stream_set_timeout($client, 30);
    $reply($client, '220 fixture.test ESMTP test fixture');
    $inData = false;
    $headers = [];
    $inHeaders = true;
    $authStep = null;
    while (microtime(true) < $deadline && is_resource($client) && !feof($client)) {
        $line = fgets($client, 4096);
        if ($line === false) {
            break;
        }
        $line = rtrim($line, "\r\n");
        if ($inData) {
            if ($line === '.') {
                $inData = false;
                $messageId = '';
                $from = '';
                foreach ($headers as $header) {
                    if (preg_match('/^Message-ID:\s*(\S+)/i', $header, $m) === 1) {
                        $messageId = $m[1];
                    }
                    if (preg_match('/^From:.*?([^\s<>"]+@[^\s<>"]+)/i', $header, $m) === 1) {
                        $from = $m[1];
                    }
                }
                $log('data ' . $messageId . ' from=' . $from);
                if ($mode === 'hang-after-data') {
                    // Never answer: keep reading until the client gives up and closes.
                    while (!feof($client) && fgets($client, 4096) !== false) {
                    }
                    break;
                }
                $log('accepted');
                $reply($client, '250 2.0.0 accepted for the test');
                continue;
            }
            if ($inHeaders) {
                if ($line === '') {
                    $inHeaders = false;
                } elseif (($line[0] ?? '') === ' ' || ($line[0] ?? '') === "\t") {
                    $headers[count($headers) - 1] = ($headers[count($headers) - 1] ?? '') . ' ' . trim($line);
                } else {
                    $headers[] = $line;
                }
            }
            continue;
        }
        if ($authStep === 'login-user') {
            $log('auth ' . (string) base64_decode($line, true));
            $authStep = 'login-pass';
            $reply($client, '334 UGFzc3dvcmQ6');
            continue;
        }
        if ($authStep === 'login-pass') {
            $authStep = null;
            $reply($client, '235 2.7.0 authenticated');
            continue;
        }
        $verb = strtoupper((string) strtok($line, ' '));
        switch ($verb) {
            case 'EHLO':
            case 'HELO':
                $log('ehlo');
                $reply($client, "250-fixture.test\r\n" . ($mode === 'starttls-selfsigned' ? "250-STARTTLS\r\n" : '') . "250-AUTH PLAIN LOGIN\r\n250 SIZE 10485760");
                break;
            case 'STARTTLS':
                $log('starttls');
                if ($mode !== 'starttls-selfsigned') {
                    // Not offered: a client that requires TLS must stop here, never continue in plain text.
                    $reply($client, '502 5.5.1 STARTTLS not available');
                    break;
                }
                $reply($client, '220 2.0.0 ready to start TLS');
                $ok = @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
                $log($ok === true ? 'tls-ok' : 'tls-failed');
                if ($ok !== true) {
                    break 2;
                }
                break;
            case 'AUTH':
                $parts = explode(' ', $line);
                $mechanism = strtoupper($parts[1] ?? '');
                if ($mechanism === 'PLAIN') {
                    $decoded = (string) base64_decode($parts[2] ?? '', true);
                    $log('auth ' . (explode("\0", $decoded)[1] ?? ''));
                    $reply($client, '235 2.7.0 authenticated');
                } elseif ($mechanism === 'LOGIN') {
                    $authStep = 'login-user';
                    $reply($client, '334 VXNlcm5hbWU6');
                } else {
                    $reply($client, '504 5.5.4 mechanism not supported');
                }
                break;
            case 'MAIL':
                $log('mail-from ' . (preg_match('/<([^>]*)>/', $line, $m) === 1 ? $m[1] : ''));
                $reply($client, '250 2.1.0 sender ok');
                break;
            case 'RCPT':
                $log('rcpt ' . (preg_match('/<([^>]*)>/', $line, $m) === 1 ? $m[1] : ''));
                $reply($client, $mode === 'tempfail' ? '451 4.3.0 try again later (test)' : '250 2.1.5 recipient ok');
                break;
            case 'DATA':
                $inData = true;
                $inHeaders = true;
                $headers = [];
                $reply($client, '354 end with <CRLF>.<CRLF>');
                break;
            case 'RSET':
            case 'NOOP':
                $reply($client, '250 2.0.0 ok');
                break;
            case 'QUIT':
                $log('quit');
                $reply($client, '221 2.0.0 bye');
                break 2;
            default:
                $reply($client, '502 5.5.2 command not implemented');
        }
    }
    @fclose($client);
    $log('closed');
}
fclose($server);
