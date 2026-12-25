<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/*
 * Deployment readiness (Phase 5D): HTTPS detection, trusted proxies, the
 * session cookie's Secure flag and the configuration checks that production
 * must pass. Nothing here redirects: the web server handles http -> https
 * (docs/HTTPS_SETUP.md), which avoids redirect loops behind proxies.
 *
 * Forwarded headers (X-Forwarded-Proto, X-Forwarded-For) are believed only
 * when the request comes straight from an address listed in TRUSTED_PROXIES;
 * from anyone else they are ignored, because a client can send any header.
 */

/** @return list<string> addresses of reverse proxies whose forwarded headers are trusted */
function trustedProxies(): array
{
    return array_values(array_filter(array_map('trim', explode(',', (string) TRUSTED_PROXIES)), static fn (string $ip): bool => $ip !== ''));
}

function requestFromTrustedProxy(): bool
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    return is_string($remote) && $remote !== '' && in_array($remote, trustedProxies(), true);
}

/** True when this request reached the server over https (directly, or through a trusted proxy). */
function requestIsHttps(): bool
{
    $https = $_SERVER['HTTPS'] ?? '';
    if (is_string($https) && $https !== '' && strtolower($https) !== 'off') {
        return true;
    }
    return requestFromTrustedProxy() && strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https';
}

/**
 * Whether the session cookie carries the Secure flag. Production always sets
 * it; elsewhere SESSION_COOKIE_SECURE=auto (default) sets it on https requests,
 * so plain http://localhost development keeps working, and =always forces it.
 */
function sessionCookieSecure(): bool
{
    return APP_ENV === 'production' || SESSION_COOKIE_SECURE === 'always' || requestIsHttps();
}

/**
 * The client's address for rate limits and the audit log. Behind a trusted
 * proxy, the nearest address in X-Forwarded-For that is not itself a trusted
 * proxy; otherwise the connection's own address.
 */
function forwardedClientIp(): ?string
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? null;
    if (!is_string($remote) || filter_var($remote, FILTER_VALIDATE_IP) === false) {
        return null;
    }
    if (!requestFromTrustedProxy()) {
        return $remote;
    }
    $chain = array_reverse(array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))));
    foreach ($chain as $candidate) {
        if (filter_var($candidate, FILTER_VALIDATE_IP) === false) {
            break;
        }
        if (!in_array($candidate, trustedProxies(), true)) {
            return $candidate;
        }
    }
    return $remote;
}

/**
 * Configuration problems that make the API refuse to run (500
 * CONFIGURATION_ERROR). Messages name settings, never their secret values.
 * @return list<string>
 */
function deploymentConfigurationErrors(): array
{
    $errors = [];
    $url = parse_url(APP_PUBLIC_URL);
    $scheme = strtolower((string) ($url['scheme'] ?? ''));
    if ($url === false || !in_array($scheme, ['http', 'https'], true) || empty($url['host'])
        || isset($url['query']) || isset($url['fragment']) || isset($url['user']) || isset($url['pass'])) {
        $errors[] = 'APP_PUBLIC_URL must be an absolute http(s) address without a query, fragment or credentials.';
    }
    if (!in_array(SESSION_COOKIE_SECURE, ['auto', 'always'], true)) {
        $errors[] = 'SESSION_COOKIE_SECURE must be auto or always.';
    }
    foreach (trustedProxies() as $proxy) {
        if (filter_var($proxy, FILTER_VALIDATE_IP) === false) {
            $errors[] = 'TRUSTED_PROXIES must list IP addresses separated by commas.';
            break;
        }
    }
    if (!in_array(DEMO_PAYMENTS, ['on', 'off'], true) || !in_array(ACADEMIC_DEMO_SITE, ['on', 'off'], true)) {
        $errors[] = 'DEMO_PAYMENTS and ACADEMIC_DEMO_SITE must be on or off.';
    }
    if (APP_ENV === 'production') {
        if (DEMO_PAYMENTS === 'on' && ACADEMIC_DEMO_SITE !== 'on') {
            $errors[] = 'DEMO_PAYMENTS=on in production requires ACADEMIC_DEMO_SITE=on: simulated payments are for a labelled academic demonstration only.';
        }
        if ($scheme !== 'https') {
            $errors[] = 'Production requires an https APP_PUBLIC_URL (QR codes and email links use it).';
        }
        // The development defaults (database dammaanad_db, user root) are never used in production.
        foreach (['DB_NAME', 'DB_USER'] as $name) {
            if (trim((string) apiEnv($name, '')) === '') {
                $errors[] = 'Production requires ' . $name . ' to be set (environment or private settings file).';
            }
        }
        foreach (CORS_ALLOWED_ORIGINS as $origin) {
            if ($origin === '*' || !str_starts_with(strtolower($origin), 'https://')) {
                $errors[] = 'Production CORS_ALLOWED_ORIGINS may list https origins only.';
                break;
            }
        }
    }
    return $errors;
}

/**
 * Advice that does not stop the API (shown by cli/check_config.php).
 * @return list<string>
 */
function deploymentConfigurationWarnings(): array
{
    $warnings = [];
    if (APP_ENV === 'production') {
        if (DB_USER === 'root') {
            $warnings[] = 'DB_USER is root: use a dedicated database account with only the rights the API needs.';
        }
        if (DB_PASSWORD === '') {
            $warnings[] = 'DB_PASSWORD is empty.';
        }
        $host = strtolower((string) parse_url(APP_PUBLIC_URL, PHP_URL_HOST));
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            $warnings[] = 'APP_PUBLIC_URL points to this computer: phones and email recipients cannot open it.';
        }
        if (DEMO_PAYMENTS === 'on') {
            $warnings[] = 'Simulated payments are on (academic demonstration). Turn DEMO_PAYMENTS off before any real trading.';
        }
        if ((int) (apiEnv('HSTS_MAX_AGE') ?: 0) <= 0) {
            $warnings[] = 'HSTS_MAX_AGE is not set: browsers are not told to insist on https (enable it once https works everywhere).';
        }
    }
    if (MAIL_MESSAGE_TIME_LIMIT < MAIL_MESSAGE_TIME_LIMIT_REQUESTED) {
        // RC2: one message must fit into a run, or no run would ever start one.
        $warnings[] = 'MAIL_MESSAGE_TIME_LIMIT is lowered from ' . MAIL_MESSAGE_TIME_LIMIT_REQUESTED . ' to ' . MAIL_MESSAGE_TIME_LIMIT
            . ' seconds so that one message fits into OUTBOX_TIME_BUDGET and CRON_TIME_BUDGET (with 5 seconds to spare).';
    }
    return $warnings;
}
