<?php
declare(strict_types=1);

/*
 * Deployment package for the academic demonstration on the LXI hosting
 * (Phase 6K). Builds the files in a temporary folder (removed afterwards),
 * checks them and writes one ZIP. Nothing is uploaded, deployed or sent, and
 * no database is opened.
 *
 *   php -d extension=zip deploy/build_package.php <output.zip> [--json]
 *
 * (-d extension=zip loads PHP's bundled ZIP extension for this run only;
 * php.ini is not changed.) The output must be outside the project folder.
 *
 * Layout (one top folder, Dammaanad-Electronics-Deployment/):
 *   DEPLOY-LXI.md                    step-by-step instructions
 *   SHA256SUMS.txt                   checksum of every file
 *   set-permissions.sh               file modes after an upload (SSH, no database)
 *   private/       upload to /workspace/dammaanad (NOT inside public_html)
 *     api/ cli/                      application code and command-line tools
 *     vendor/                        PHPMailer (LGPL-2.1) for SMTP; no Composer needed
 *     config/settings.example.php    copy to config/settings.php, fill in
 *     database/install.sql           schema (migrations 001-015) and the roles;
 *                                    no CREATE DATABASE, no USE, no triggers
 *     database/install-triggers.sql  optional: migration 010 (IMEI registry
 *                                    triggers; needs the TRIGGER privilege)
 *     database/catalog/              store catalog (demo prices), photos, plan
 *   public_html/   upload into /workspace/public_html
 *     index.php, .htaccess           the shop is the landing page; HSTS
 *     api/index.php, api/.htaccess   entry point that loads the private API
 *     web/                           the web app (shop and staff workspace)
 *
 * The build stops (exit 1) if a check fails: an SQL file names a database or
 * selects one; a file holds a private key, a personal path or a filled-in
 * secret; the settings template has a value that is not a placeholder; a PHP
 * file does not parse; a required file is missing.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const PACKAGE_TOP = 'Dammaanad-Electronics-Deployment';

$root = dirname(__DIR__);
$args = array_values(array_filter(array_slice($argv, 1), static fn (string $a): bool => $a !== '--json'));
$json = in_array('--json', $argv, true);
$output = $args[0] ?? '';
if ($output === '' || !str_ends_with(strtolower($output), '.zip')) {
    packageFail('Usage: php -d extension=zip deploy/build_package.php <output.zip> [--json]', 2);
}
if (!class_exists('ZipArchive')) {
    packageFail('The ZIP extension is not loaded. Run: php -d extension=zip deploy/build_package.php <output.zip>', 2);
}
$outputDir = realpath(dirname($output));
if ($outputDir === false) {
    packageFail('The output folder does not exist: ' . dirname($output), 2);
}
$rootReal = realpath($root);
if (str_starts_with(strtolower($outputDir . DIRECTORY_SEPARATOR), strtolower($rootReal . DIRECTORY_SEPARATOR))) {
    packageFail('Write the package outside the project folder (archives are not kept in the repository).', 2);
}
$output = $outputDir . DIRECTORY_SEPARATOR . basename($output);

$staging = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdpkg-' . bin2hex(random_bytes(5));
register_shutdown_function(static function () use ($staging): void {
    // Only the folder this run created (dmdpkg-<10 hex>) is removed.
    if (preg_match('/dmdpkg-[a-f0-9]{10}$/', $staging) === 1 && is_dir($staging)) {
        removeTree($staging);
    }
});
$top = $staging . DIRECTORY_SEPARATOR . PACKAGE_TOP;
$private = $top . '/private';
$public = $top . '/public_html';
mkdir($top, 0700, true);

// ---------------------------------------------------------------- private
copyTree($root . '/api', $private . '/api', static fn (string $rel): bool => !preg_match('#(^|/)\.(?!htaccess$)#', $rel) && !preg_match('/\.(md|log|bak|zip)$/i', $rel));
copyTree($root . '/cli', $private . '/cli', static fn (string $rel): bool => !preg_match('#(^|/)\.(?!htaccess$)#', $rel) && !preg_match('/\.(md|log|bak|zip)$/i', $rel));
if (!is_file($root . '/vendor/autoload.php') || !is_dir($root . '/vendor/phpmailer/phpmailer/src')) {
    packageFail('vendor/ with PHPMailer is missing: run "composer install" locally before building the package.');
}
// get_oauth_token.php is an interactive helper PHPMailer ships; the application never uses it.
copyTree($root . '/vendor', $private . '/vendor', static fn (string $rel): bool => !str_ends_with($rel, 'get_oauth_token.php') && !preg_match('#(^|/)\.(?!htaccess$)#', $rel));
mkdir($private . '/config', 0700, true);
copy($root . '/deploy/settings.example.php', $private . '/config/settings.example.php');
file_put_contents($private . '/config/README.txt', "Copy settings.example.php to settings.php in this folder and replace every CHANGE-ME.\nThis folder must stay outside public_html. Never share settings.php.\n");

mkdir($private . '/database/catalog/images', 0700, true);
[$install, $triggerCount] = installSql($root);
file_put_contents($private . '/database/install.sql', $install);
file_put_contents($private . '/database/install-triggers.sql', triggersSql($root));
foreach (['catalog_plan.json', 'store_catalog.json'] as $file) {
    copy($root . '/database/catalog/' . $file, $private . '/database/catalog/' . $file);
}
copyTree($root . '/database/catalog/images', $private . '/database/catalog/images', static fn (string $rel): bool => (bool) preg_match('/^[a-z0-9-]+\.(webp|json)$/', $rel));

// ----------------------------------------------------------------- public
copyTree($root . '/web', $public . '/web', static fn (string $rel): bool => !preg_match('#^uploads/products/#', $rel) && !preg_match('#(^|/)\.(?!htaccess$)#', $rel) && !preg_match('/\.(md|log|bak|zip)$/i', $rel));
if (!is_dir($public . '/web/uploads/products')) {
    mkdir($public . '/web/uploads/products', 0755, true);
}
mkdir($public . '/api', 0755, true);
file_put_contents($public . '/api/index.php', <<<'PHP'
<?php
declare(strict_types=1);

// Public entry point of the REST API (Phase 6K deployment layout). The
// application code lives in the private folder beside public_html
// (/workspace/dammaanad on the LXI hosting) and is never served directly.
require dirname(__DIR__, 2) . '/dammaanad/api/index.php';

PHP);
$apiAccess = (string) file_get_contents($root . '/api/.htaccess');
$apiAccess = str_replace('RewriteBase /lab3/api/', 'RewriteBase /api/', $apiAccess, $rewrites);
if ($rewrites !== 1) {
    packageFail('api/.htaccess no longer has the expected RewriteBase line.');
}
file_put_contents($public . '/api/.htaccess', "# Phase 6K deployment layout: the API is served from /api/ at the domain root.\n" . $apiAccess);
file_put_contents($public . '/index.php', <<<'PHP'
<?php
declare(strict_types=1);

// The shop is the landing page (Phase 6K deployment layout).
header('Location: /web/', true, 302);
exit;

PHP);
file_put_contents($public . '/.htaccess', <<<'HTACCESS'
# Dammaanad Electronics: public folder (Phase 6K deployment layout).
# web/ and api/ have their own rules. The application code, settings and
# database scripts are in the private folder outside public_html.
Options -Indexes
DirectoryIndex index.php

<IfModule mod_authz_core.c>
    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>
</IfModule>

# Tell browsers to use https only (start with 300 seconds; raise to 31536000
# once every page works over https, and set the same value as HSTS_MAX_AGE in
# the private settings file).
<IfModule mod_headers.c>
    Header always set Strict-Transport-Security "max-age=300" "expr=%{HTTPS} == 'on'"
</IfModule>

# If the hosting does not already send http visitors to https, uncomment:
# <IfModule mod_rewrite.c>
#     RewriteEngine On
#     RewriteCond %{HTTPS} !=on
#     RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]
# </IfModule>

HTACCESS);

copy($root . '/deploy/DEPLOY-LXI.md', $top . '/DEPLOY-LXI.md');
// RC3: file modes after an upload, run over SSH (no database). Always LF: it runs on Linux.
file_put_contents($top . '/set-permissions.sh', str_replace("\r\n", "\n", (string) file_get_contents($root . '/deploy/set-permissions.sh')));

// ----------------------------------------------------------------- checks
$problems = [];
$files = listFiles($top);
// This computer's account name, read now and never stored: it must not appear in a packaged file.
$identities = array_values(array_filter([(string) getenv('USERNAME'), (string) getenv('USER'), basename((string) getenv('USERPROFILE')), basename((string) getenv('HOME'))],
    static fn (string $value): bool => strlen($value) >= 4 && !in_array(strtolower($value), ['root', 'user', 'admin', 'administrator', 'runner', 'ubuntu', 'www-data', 'workspace'], true)));
foreach (['private/api/index.php', 'private/cli/create_admin.php', 'private/cli/catalog_seed.php', 'private/cli/catalog_images.php', 'private/vendor/autoload.php', 'private/config/settings.example.php',
    'private/database/install.sql', 'private/database/install-triggers.sql', 'private/database/catalog/store_catalog.json', 'private/database/catalog/images/manifest.json',
    'public_html/index.php', 'public_html/.htaccess', 'public_html/api/index.php', 'public_html/api/.htaccess', 'public_html/web/index.php', 'public_html/web/uploads/.htaccess', 'DEPLOY-LXI.md', 'set-permissions.sh'] as $required) {
    if (!in_array($required, $files, true)) {
        $problems[] = 'Missing ' . $required;
    }
}
foreach ($files as $rel) {
    $content = (string) file_get_contents($top . '/' . $rel);
    if (str_ends_with($rel, '.sql')) {
        // Statements only (comments may explain that there is no such statement).
        $statements = (string) preg_replace(['#/\*.*?\*/#s', '/--[^\n]*/'], '', $content);
        if (preg_match('/\bCREATE\s+(DATABASE|SCHEMA)\b/i', $statements) === 1 || preg_match('/(^|;)\s*USE\s+[`\w]+\s*;/mi', $statements) === 1) {
            $problems[] = $rel . ' creates or selects a database';
        }
        if (preg_match('/dammaanad_(db|test)\b/i', $content) === 1) {
            $problems[] = $rel . ' names a database';
        }
    }
    if (preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----/', $content) === 1) {
        $problems[] = $rel . ' contains a private key';
    }
    if (preg_match('#[A-Za-z]:[\\\\/]Users[\\\\/]|/c/Users/|/home/[a-z]#i', $content) === 1) {
        $problems[] = $rel . ' contains a personal folder path';
    }
    foreach ($identities as $identity) {
        if (stripos($content, $identity) !== false) {
            $problems[] = $rel . ' contains the name of this computer\'s user account';
            break;
        }
    }
    if (preg_match('/\.(env|pem|key|p12|pfx|sqlite|dump|bak|log)$/i', $rel) === 1 || preg_match('#(^|/)(tests?|docs|\.git)/#', $rel) === 1) {
        $problems[] = $rel . ' should not be in the package';
    }
}
$template = (string) file_get_contents($private . '/config/settings.example.php');
foreach (['DB_PASSWORD', 'SMTP_PASSWORD', 'DB_USER', 'SMTP_USERNAME'] as $secret) {
    if (preg_match("/'" . $secret . "'\\s*=>\\s*'([^']*)'/", $template, $match) !== 1) {
        $problems[] = 'settings.example.php: ' . $secret . ' is missing';
        continue;
    }
    // RC2: the SMTP sign-in name may be the public sender mailbox the hosting confirmed
    // (it is the From address of every email anyway); passwords and the database
    // user always stay placeholders.
    $publicMailbox = $secret === 'SMTP_USERNAME' && preg_match("/'MAIL_FROM_ADDRESS'\\s*=>\\s*'([^']*)'/", $template, $from) === 1
        && $from[1] === $match[1] && filter_var($match[1], FILTER_VALIDATE_EMAIL) !== false;
    if ($match[1] !== 'CHANGE-ME' && !$publicMailbox) {
        $problems[] = 'settings.example.php: ' . $secret . ' is not a placeholder';
    }
}
if (file_exists($private . '/config/settings.php')) {
    $problems[] = 'A filled-in settings.php must never be packaged';
}
foreach ($files as $rel) {
    if (str_ends_with($rel, '.php')) {
        $lint = [];
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($top . '/' . $rel) . ' 2>&1', $lint, $code);
        if ($code !== 0) {
            $problems[] = $rel . ' does not parse';
        }
    }
}
if ($problems !== []) {
    packageFail("Package checks failed:\n  - " . implode("\n  - ", $problems));
}

// ---------------------------------------------------------- checksums, ZIP
$sums = '';
foreach ($files as $rel) {
    $sums .= hash_file('sha256', $top . '/' . $rel) . '  ' . $rel . "\n";
}
file_put_contents($top . '/SHA256SUMS.txt', $sums);
$files[] = 'SHA256SUMS.txt';
sort($files);

if (file_exists($output) && !unlink($output)) {
    packageFail('Could not replace ' . $output);
}
$zip = new ZipArchive();
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    packageFail('Could not create ' . $output);
}
$zip->addEmptyDir(PACKAGE_TOP . '/public_html/web/uploads/products');
$bytes = 0;
foreach ($files as $rel) {
    $zip->addFile($top . '/' . $rel, PACKAGE_TOP . '/' . $rel);
    $bytes += filesize($top . '/' . $rel);
}
$zip->close();

$summary = [
    'output' => basename($output),
    'files' => count($files),
    'uncompressedBytes' => $bytes,
    'zipBytes' => filesize($output),
    'zipSha256' => hash_file('sha256', $output),
    'photos' => count(json_decode((string) file_get_contents($private . '/database/catalog/images/manifest.json'), true)['images'] ?? []),
    'optionalTriggers' => $triggerCount,
];
if ($json) {
    echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
} else {
    foreach ($summary as $key => $value) {
        echo str_pad($key, 20), $value, PHP_EOL;
    }
}
exit(0);

// ---------------------------------------------------------------- helpers

function packageFail(string $message, int $code = 1): never
{
    fwrite(STDERR, 'ERROR: ' . $message . PHP_EOL);
    exit($code);
}

/** database/database.sql without its CREATE DATABASE / USE lines and triggers, plus the roles. */
function installSql(string $root): array
{
    $schema = str_replace("\r\n", "\n", (string) file_get_contents($root . '/database/database.sql'));
    $body = (string) preg_replace('/\A(?:--[^\n]*\n)+/', '', $schema);
    $body = (string) preg_replace('/^CREATE DATABASE\b[^;]*;\n?/mi', '', $body, -1, $databases);
    $body = (string) preg_replace('/^USE\s+[^;\n]+;\n?/mi', '', $body, -1, $uses);
    $body = (string) preg_replace('/^CREATE TRIGGER\b.*?;\n/ms', '', $body, -1, $triggers);
    if ($databases !== 1 || $uses !== 1 || $triggers < 1) {
        packageFail('database/database.sql no longer has the expected layout (one CREATE DATABASE, one USE, the IMEI triggers).');
    }
    $reference = str_replace("\r\n", "\n", (string) file_get_contents($root . '/deploy/reference_data.sql'));
    $header = <<<'SQL'
-- Dammaanad Electronics: new installation (Phase 6K deployment package).
--
-- Import into the EMPTY database created for the site (phpMyAdmin: select the
-- database, then Import; or: mysql -h HOST -u USER -p DATABASE < install.sql).
-- It creates the tables of migrations 001-015 and the four roles. It has no
-- CREATE DATABASE or USE statement: it only ever works on the database you
-- selected. It never drops anything and can be run again safely.
-- Works on MariaDB 10.4 to 10.11 (foreign keys on columns used by CHECK
-- constraints or generated columns use ON UPDATE RESTRICT).
--
-- Not included: the three optional IMEI registry triggers (migration 010).
-- They need the TRIGGER privilege; see install-triggers.sql. Without them the
-- application checks IMEI uniqueness itself.
-- Not included: accounts (create the first administrator with
-- cli/create_admin.php) and sample data.


SQL;
    return [$header . trim($body) . "\n\n" . $reference, $triggers];
}

/** Migration 010 (IMEI registry triggers), unchanged, with a short header. */
function triggersSql(string $root): string
{
    $files = glob($root . '/database/migrations/010_*.sql') ?: [];
    if (count($files) !== 1) {
        packageFail('Migration 010 was not found.');
    }
    $header = <<<'SQL'
-- Dammaanad Electronics: OPTIONAL IMEI registry triggers (Phase 6K package).
--
-- This is migration 010, unchanged. Run it after install.sql, in the same
-- database, only if the database user has the TRIGGER privilege: run its
-- section A first and read the result. If the privilege is missing (or the
-- hosting has binary logging without log_bin_trust_function_creators), skip
-- this file: the application then checks IMEI uniqueness itself.
-- It may run before or after the store catalog is loaded: section B
-- registers the IMEIs already in use and ends with two verification queries
-- that must return no rows.


SQL;
    return $header . str_replace("\r\n", "\n", (string) file_get_contents($files[0]));
}

function copyTree(string $from, string $to, callable $include): void
{
    $from = rtrim(str_replace('\\', '/', $from), '/');
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $rel = ltrim(substr(str_replace('\\', '/', $file->getPathname()), strlen($from)), '/');
        if (!$include($rel)) {
            continue;
        }
        $target = $to . '/' . $rel;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        if (!copy($file->getPathname(), $target)) {
            packageFail('Could not copy ' . $rel);
        }
    }
}

/** @return list<string> paths relative to $base, with forward slashes, sorted */
function listFiles(string $base): array
{
    $base = rtrim(str_replace('\\', '/', $base), '/');
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile()) {
            $files[] = ltrim(substr(str_replace('\\', '/', $file->getPathname()), strlen($base)), '/');
        }
    }
    sort($files);
    return $files;
}

function removeTree(string $directory): void
{
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($directory);
}
