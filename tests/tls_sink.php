<?php
declare(strict_types=1);

/*
 * Local TLS listener with a freshly generated SELF-SIGNED certificate, used by
 * tests/api_integration.php to prove that SMTP delivery verifies the server
 * certificate (Phase 5C). It listens on 127.0.0.1 only, accepts connections
 * for a few seconds and writes one line per connection attempt to stdout:
 * "handshake-failed" when the client refused the certificate, "handshake-ok"
 * when a client accepted it (which the test treats as a failure).
 * The key and certificate exist in memory and a private temporary file only,
 * and are deleted on exit. No email is ever accepted.
 *
 * Usage: php tests/tls_sink.php <port> <seconds> [certificate file]
 * The optional certificate file is an empty file created by the caller in
 * the temp folder; the caller removes it (the sink may be stopped from
 * outside, when its own shutdown function does not run).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$port = (int) ($argv[1] ?? 0);
$seconds = max(1, min(60, (int) ($argv[2] ?? 10)));
$config = ['config' => getenv('OPENSSL_CONF') ?: (is_file('C:/xampp/php/extras/ssl/openssl.cnf') ? 'C:/xampp/php/extras/ssl/openssl.cnf' : null)];
$config = array_filter($config);
$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $config);
$csr = $key ? openssl_csr_new(['commonName' => '127.0.0.1'], $key, $config + ['digest_alg' => 'sha256']) : false;
$cert = $csr ? openssl_csr_sign($csr, null, $key, 1, $config + ['digest_alg' => 'sha256']) : false;
if ($cert === false || !openssl_x509_export($cert, $certPem) || !openssl_pkey_export($key, $keyPem, null, $config)) {
    echo "setup-failed\n";
    exit(1);
}
$given = (string) ($argv[3] ?? '');
if ($given !== '') {
    // Only an existing, empty dmd*.tmp file created by the caller with tempnam()
    // (Windows keeps only the first three characters of the prefix).
    if (!is_file($given) || filesize($given) !== 0 || preg_match('/^dmd\w*\.tmp$/i', basename($given)) !== 1) {
        echo "setup-failed\n";
        exit(1);
    }
    $pemFile = $given;
} else {
    $pemFile = tempnam(sys_get_temp_dir(), 'dmdtls');
    register_shutdown_function(static fn () => @unlink($pemFile));
}
file_put_contents($pemFile, $certPem . $keyPem);

$context = stream_context_create(['ssl' => ['local_cert' => $pemFile, 'verify_peer' => false, 'allow_self_signed' => true]]);
$server = @stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($server === false) {
    echo "listen-failed\n";
    exit(1);
}
echo "ready\n";
$deadline = microtime(true) + $seconds;
while (microtime(true) < $deadline) {
    $client = @stream_socket_accept($server, 0.5);
    if ($client === false) {
        continue;
    }
    stream_set_timeout($client, 5);
    $ok = @stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
    echo $ok === true ? "handshake-ok\n" : "handshake-failed\n";
    if ($ok === true) {
        // Never accept mail: answer as a server that is not available.
        fwrite($client, "554 test listener does not accept mail\r\n");
    }
    fclose($client);
}
fclose($server);
