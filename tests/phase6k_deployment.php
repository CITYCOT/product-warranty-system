<?php
declare(strict_types=1);

/*
 * Phase 6K: deployment preparation. Included by tests/api_integration.php
 * (same scope: check(), section(), runCliTool(), $pdo, $php, $root, $db).
 *
 * - The private settings file (config/settings.php or DAMMAANAD_SETTINGS_FILE)
 *   that hosting without a configurable web-server environment uses, and that
 *   its scheduled tasks read: values are used, environment variables win,
 *   "none" turns it off, malformed entries are ignored.
 * - cli/create_admin.php: the first administrator of a new installation.
 *   Refuses the protected databases before connecting, refuses while an active
 *   administrator exists, generates the password, stores only its hash,
 *   requires a new password at the first sign-in, and is audited.
 * - deploy/build_package.php: the deployment package (built in a temporary
 *   folder of this run, never inside the project). Its layout, checksums and
 *   SQL are checked here; its install.sql is imported into the disposable test
 *   database in the suite's fresh-install section ($packageDir).
 */

section('Phase 6K - private settings file');
$settingsFile = createTestTempFile('dmdset');
file_put_contents($settingsFile, "<?php\nreturn [\n    'APP_PUBLIC_URL' => 'https://settings-file.example.test/shop',\n    'lower_case_name' => 'https://ignored.example.test',\n    'MAIL_FROM_NAME' => ['not', 'a', 'string'],\n];\n");
$configReport = static function (array $env) use ($php, $root, $db): array {
    [$code, $out] = runCliTool($php, $root, $db, ['cli/check_config.php', '--json'], $env);
    return [$code, json_decode($out, true) ?? []];
};
[, $report] = $configReport(['DAMMAANAD_SETTINGS_FILE' => $settingsFile]);
check('A value from the private settings file is used', ($report['publicUrlHost'] ?? '') === 'settings-file.example.test' && ($report['publicUrlScheme'] ?? '') === 'https', json_encode([$report['publicUrlHost'] ?? null, $report['publicUrlScheme'] ?? null]));
[, $report] = $configReport(['DAMMAANAD_SETTINGS_FILE' => $settingsFile, 'APP_PUBLIC_URL' => 'https://environment.example.test/shop']);
check('An environment variable wins over the settings file', ($report['publicUrlHost'] ?? '') === 'environment.example.test', (string) ($report['publicUrlHost'] ?? ''));
[, $report] = $configReport(['DAMMAANAD_SETTINGS_FILE' => 'none']);
check('DAMMAANAD_SETTINGS_FILE=none turns the file off (the tests never read a local settings file)', ($report['publicUrlHost'] ?? '') === 'localhost', (string) ($report['publicUrlHost'] ?? ''));
file_put_contents($settingsFile, "<?php\nreturn 'APP_PUBLIC_URL=https://not-an-array.example.test';\n");
[$code, $report] = $configReport(['DAMMAANAD_SETTINGS_FILE' => $settingsFile]);
check('A settings file that does not return an array is ignored', $code !== 255 && ($report['publicUrlHost'] ?? '') === 'localhost', $code . ' ' . ($report['publicUrlHost'] ?? ''));
removeTestTempFile($settingsFile);
check('The settings file is kept out of Git and the template holds no secret', str_contains((string) file_get_contents($root . '/.gitignore'), '/config/settings.php')
    && is_file($root . '/deploy/settings.example.php')
    && preg_match("/'DB_PASSWORD'\\s*=>\\s*'(?!CHANGE-ME)[^']+'/", (string) file_get_contents($root . '/deploy/settings.example.php')) !== 1);
$unnamedDb = $db;
$unnamedDb['name'] = '';
[$code, $out] = runCliTool($php, $root, $unnamedDb, ['cli/check_config.php', '--json'], ['APP_ENV' => 'production', 'APP_PUBLIC_URL' => 'https://shop.example.test', 'MAIL_TRANSPORT' => 'smtp', 'SMTP_HOST' => 'smtp.example.test']);
check('Production never falls back to the development database name (DB_NAME must be set)', $code === 1 && str_contains($out, 'Production requires DB_NAME'), $code . ' ' . substr($out, 0, 300));

section('Phase 6K - first administrator (cli/create_admin.php)');
$protectedAdminDb = $db;
$protectedAdminDb['name'] = 'dammaanad_db';
[$code, , $err] = runCliTool($php, $root, $protectedAdminDb, ['cli/create_admin.php', '--email=first.admin@example.test', '--name=First Admin']);
check('create_admin refuses the protected database before connecting (exit 2)', $code === 2 && str_contains($err, 'Refusing to use the protected database'), $code . ' ' . trim($err));
$protectedAdminDb['name'] = 'dammaanad_test';
[$code, , $err] = runCliTool($php, $root, $protectedAdminDb, ['cli/create_admin.php', '--email=first.admin@example.test', '--name=First Admin']);
check('create_admin refuses the protected test database too (exit 2)', $code === 2 && str_contains($err, 'Refusing'), (string) $code);
[$code, , $err] = runCliTool($php, $root, $db, ['cli/create_admin.php', '--email=not-an-address', '--name=First Admin']);
check('create_admin needs a valid email address and a name (exit 2)', $code === 2 && str_contains($err, 'Usage'), (string) $code);
[$code, $out, $err] = runCliTool($php, $root, $db, ['cli/create_admin.php', '--email=first.admin@example.test', '--name=First Admin']);
check('create_admin refuses while an active administrator exists', $code === 1 && str_contains($err, 'already exists') && !str_contains($out, 'Password'), $code . ' ' . trim($err));

// A new installation: no active administrator (the suite's administrators are
// switched off for this section and switched back on afterwards).
$adminRoleId = (int) $pdo->query("SELECT id FROM roles WHERE name = 'administrator'")->fetchColumn();
$activeAdmins = array_map('intval', $pdo->query('SELECT id FROM users WHERE is_active = 1 AND role_id = ' . $adminRoleId)->fetchAll(PDO::FETCH_COLUMN));
$firstAdminEmail = 'first.admin.' . bin2hex(random_bytes(3)) . '@example.test';
try {
    $pdo->exec('UPDATE users SET is_active = 0 WHERE role_id = ' . $adminRoleId . ' AND id IN (' . implode(',', $activeAdmins ?: [0]) . ')');
    [$code, $out, $err] = runCliTool($php, $root, $db, ['cli/create_admin.php', '--email=' . strtoupper($firstAdminEmail), '--name=First Admin', '--json']);
    $created = json_decode($out, true) ?? [];
    $row = $pdo->query('SELECT u.id, u.email, u.password_hash, u.is_active, u.password_change_required, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ' . (int) ($created['userId'] ?? 0))->fetch() ?: [];
    check('create_admin creates the first administrator', $code === 0 && ($row['role'] ?? '') === 'administrator' && (int) ($row['is_active'] ?? 0) === 1 && ($row['email'] ?? '') === $firstAdminEmail, $code . ' ' . trim($err));
    $temporary = (string) ($created['temporaryPassword'] ?? '');
    check('The generated password is long, stored only as a hash, and must be changed at the first sign-in', strlen($temporary) === 16 && password_verify($temporary, (string) ($row['password_hash'] ?? '')) && !str_contains((string) ($row['password_hash'] ?? ''), $temporary)
        && (int) ($row['password_change_required'] ?? 0) === 1 && !str_contains($out, (string) ($row['password_hash'] ?? 'x')), strlen($temporary) . ' ' . ($row['password_change_required'] ?? '?'));
    check('The creation is audited', (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.created' AND entity_type = 'user' AND entity_id = " . (int) ($row['id'] ?? 0))->fetchColumn() === 1);
    [$code, $out, $err] = runCliTool($php, $root, $db, ['cli/create_admin.php', '--email=second.admin@example.test', '--name=Second Admin']);
    check('A second run is refused: further accounts are made in Users and roles', $code === 1 && str_contains($err, 'already exists') && (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email = 'second.admin@example.test'")->fetchColumn() === 0, $code . ' ' . trim($err));
    $pdo->exec('UPDATE users SET is_active = 0 WHERE id = ' . (int) ($row['id'] ?? 0));
    [$code, , $err] = runCliTool($php, $root, $db, ['cli/create_admin.php', '--email=' . $firstAdminEmail, '--name=First Admin again']);
    check('An email address already in use is refused', $code === 1 && str_contains($err, 'email address already exists'), $code . ' ' . trim($err));
    // Two runs at the same time create one administrator (the role row is locked).
    $parallelEmail = static fn (int $n): string => 'parallel.' . $n . '.' . bin2hex(random_bytes(2)) . '@example.test';
    $runs = [];
    $runPipes = [];
    foreach ([1, 2] as $n) {
        $env = ['DB_NAME' => $db['name'], 'DB_HOST' => $db['host'], 'DB_PORT' => $db['port'], 'DB_USER' => $db['user'], 'DB_PASSWORD' => $db['pass'], 'APP_ENV' => 'test', 'DAMMAANAD_SETTINGS_FILE' => 'none'] + getenv();
        $runs[] = proc_open([$php, 'cli/create_admin.php', '--email=' . $parallelEmail($n), '--name=Parallel ' . $n], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
        $runPipes[] = $pipes;
    }
    $exitCodes = [];
    foreach ($runs as $i => $process) {
        stream_get_contents($runPipes[$i][1]);
        stream_get_contents($runPipes[$i][2]);
        fclose($runPipes[$i][1]);
        fclose($runPipes[$i][2]);
        $exitCodes[] = proc_close($process);
    }
    sort($exitCodes);
    $parallelActive = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE is_active = 1 AND role_id = " . $adminRoleId . " AND email LIKE 'parallel.%'")->fetchColumn();
    check('Two runs at the same time create exactly one administrator', $exitCodes === [0, 1] && $parallelActive === 1, json_encode([$exitCodes, $parallelActive]));
} finally {
    // Back to the suite's own administrators.
    $pdo->exec("UPDATE users SET is_active = 0 WHERE role_id = " . $adminRoleId . " AND (email LIKE 'first.admin.%' OR email LIKE 'parallel.%')");
    if ($activeAdmins !== []) {
        $pdo->exec('UPDATE users SET is_active = 1 WHERE id IN (' . implode(',', $activeAdmins) . ')');
    }
}
check('The suite\'s administrators are active again', (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1 AND role_id = ' . $adminRoleId)->fetchColumn() === count($activeAdmins));

section('Phase 6K - deployment package (deploy/build_package.php)');
$packageDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dmdpkgt-' . bin2hex(random_bytes(5));
mkdir($packageDir, 0700, true);
register_shutdown_function(static function () use ($packageDir): void {
    // Only this run's folder (dmdpkgt-<10 hex>) is removed.
    if (preg_match('/dmdpkgt-[a-f0-9]{10}$/', $packageDir) !== 1 || !is_dir($packageDir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($packageDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($packageDir);
});
$zipOption = extension_loaded('zip') ? [] : ['-d', 'extension=zip'];
$packageZip = $packageDir . DIRECTORY_SEPARATOR . 'package.zip';
[$code, $out, $err] = runCliTool($php, $root, $db, array_merge($zipOption, ['deploy/build_package.php', $packageZip, '--json']));
$packageSummary = json_decode($out, true) ?? [];
// RC4: 35 licensed photos (32 until RC3); the number comes from the manifest.
$manifestPhotoCount = count(json_decode((string) file_get_contents($root . '/database/catalog/images/manifest.json'), true)['images'] ?? []);
check('The deployment package builds and passes its own checks', $code === 0 && is_file($packageZip) && $manifestPhotoCount >= 35 && ($packageSummary['photos'] ?? 0) === $manifestPhotoCount
    && ($packageSummary['optionalTriggers'] ?? 0) === 3 && ($packageSummary['zipSha256'] ?? '') === hash_file('sha256', $packageZip), $code . ' ' . trim($err) . ' ' . substr($out, 0, 200));
[$code, , $err] = runCliTool($php, $root, $db, array_merge($zipOption, ['deploy/build_package.php', $root . DIRECTORY_SEPARATOR . 'package-inside.zip']));
check('The package is never written inside the project folder', $code === 2 && !file_exists($root . DIRECTORY_SEPARATOR . 'package-inside.zip') && str_contains($err, 'outside the project'), $code . ' ' . trim($err));
$extracted = $packageDir . DIRECTORY_SEPARATOR . 'x';
[$code, , $err] = runCliTool($php, $root, $db, array_merge($zipOption, ['-r', '$z = new ZipArchive(); if ($z->open($argv[1]) !== true || !$z->extractTo($argv[2])) { exit(1); }', $packageZip, $extracted]));
$top = $extracted . DIRECTORY_SEPARATOR . 'Dammaanad-Electronics-Deployment';
$packageFiles = [];
if ($code === 0 && is_dir($top)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($top, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile()) {
            $packageFiles[] = str_replace('\\', '/', substr($file->getPathname(), strlen($top) + 1));
        }
    }
}
sort($packageFiles);
check('The package unpacks into one folder with the guide and checksums', $code === 0 && in_array('DEPLOY-LXI.md', $packageFiles, true) && in_array('SHA256SUMS.txt', $packageFiles, true), $code . ' ' . trim($err));
$sumLines = array_filter(explode("\n", (string) @file_get_contents($top . '/SHA256SUMS.txt')));
$badSums = [];
foreach ($sumLines as $line) {
    [$hash, $file] = explode('  ', $line, 2) + [1 => ''];
    if (!is_file($top . '/' . $file) || hash_file('sha256', $top . '/' . $file) !== $hash) {
        $badSums[] = $file;
    }
}
check('Every file matches its checksum and every file is listed', $sumLines !== [] && $badSums === [] && count($sumLines) === count($packageFiles) - 1, implode(', ', array_slice($badSums, 0, 5)) . ' ' . count($sumLines) . '/' . count($packageFiles));
$misplaced = array_values(array_filter($packageFiles, static fn (string $f): bool => !preg_match('#^(DEPLOY-LXI\.md|SHA256SUMS\.txt|set-permissions\.sh|private/|public_html/)#', $f)
    || preg_match('#(^|/)(tests?|docs|app|stitch-reference|migrations|\.git)/#', $f) === 1
    || preg_match('#(^|/)(seed\.sql|demo_data_cleanup\.sql|integrity_audit\.sql|fixtures\.json|settings\.php|README\.md\.bak|\.env)$#', $f) === 1
    || preg_match('#^public_html/(?!index\.php$|\.htaccess$|api/(index\.php|\.htaccess)$|web/)#', $f) === 1
    || preg_match('#^public_html/web/uploads/products/.#', $f) === 1
    || str_ends_with($f, 'get_oauth_token.php')));
check('Code, settings and database scripts are outside public_html; no tests, documents, development data or settings', $misplaced === [] && in_array('private/config/settings.example.php', $packageFiles, true)
    && in_array('public_html/web/uploads/.htaccess', $packageFiles, true) && is_dir($top . '/public_html/web/uploads/products'), implode(', ', array_slice($misplaced, 0, 8)));
// RC3: the permissions script (run over SSH on Linux; touches only the files listed in SHA256SUMS.txt).
$permissionsScript = (string) @file_get_contents($top . '/set-permissions.sh');
$permissionsCode = (string) preg_replace('/^\s*#.*$/m', '', $permissionsScript);
check('set-permissions.sh is packaged with LF line endings and never uses 0777, chown or a recursive chmod', str_starts_with($permissionsScript, "#!/bin/sh\n")
    && !str_contains($permissionsScript, "\r") && preg_match('/\b0?777\b|\bchown\b|chmod\s+-[a-zA-Z]*R/', $permissionsCode) !== 1 && str_contains($permissionsCode, 'SHA256SUMS.txt'));
$shell = getenv('POSIX_SH') ?: 'sh';
$runShell = static function (array $arguments, array $extraEnv = []) use ($shell, $top): array {
    $process = @proc_open(array_merge([$shell], $arguments), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $top, array_merge(getenv(), $extraEnv));
    if (!is_resource($process)) {
        return [-1, '', ''];
    }
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    return [proc_close($process), $out, $err];
};
[$shellCode] = $runShell(['-c', 'command -v stat >/dev/null && command -v find >/dev/null']);
if ($shellCode !== 0) {
    echo "  SKIP  no POSIX sh with stat and find on this computer (set POSIX_SH); set-permissions.sh was only checked statically\n";
} else {
    $layout = ['PRIVATE_DIR' => str_replace('\\', '/', $top . '/private'), 'PUBLIC_DIR' => str_replace('\\', '/', $top . '/public_html')];
    [$syntaxCode, , $syntaxErr] = $runShell(['-n', 'set-permissions.sh']);
    [$dryCode, $dryOut, $dryErr] = $runShell(['set-permissions.sh'], $layout);
    check('set-permissions.sh: valid sh syntax; a run without --apply lists the planned modes and changes nothing', $syntaxCode === 0 && $dryCode === 0
        && preg_match('/(to change|Nothing to change)/', $dryOut) === 1 && preg_match('/[(,] ?0 listed files not found on the server\./', $dryOut) === 1
        && !file_exists($top . '/restore-permissions.sh'), $syntaxCode . ' ' . $dryCode . ' ' . trim($syntaxErr . ' ' . $dryErr) . ' ' . substr($dryOut, -200));
    [$applyCode, $applyOut, $applyErr] = $runShell(['set-permissions.sh', '--apply'], $layout);
    $restoreLines = array_values(array_filter(explode("\n", (string) @file_get_contents($top . '/restore-permissions.sh')), static fn (string $l): bool => str_starts_with($l, 'chmod ')));
    $outside = array_filter($restoreLines, static fn (string $l): bool => preg_match("/^chmod [0-7]{3,4} '(" . preg_quote($layout['PRIVATE_DIR'], '/') . '|' . preg_quote($layout['PUBLIC_DIR'], '/') . ")(\/[^']*)?'$/", $l) !== 1);
    [$wrongCode] = $runShell(['set-permissions.sh', '--everything'], $layout);
    check('set-permissions.sh --apply writes a restore script that names only package paths; an unknown option is refused', $applyCode === 0 && $outside === [] && $wrongCode === 2
        && (str_contains($applyOut, 'Nothing to change') || ($restoreLines !== [] && str_contains($applyOut, 'restore-permissions.sh'))), $applyCode . ' ' . $wrongCode . ' ' . trim($applyErr) . ' ' . implode(' | ', array_slice($outside, 0, 3)));
    @unlink($top . '/restore-permissions.sh');
}
// Identities of this machine, read now and never written anywhere: the account name and the Git email.
$identities = array_values(array_filter([getenv('USERNAME') ?: '', basename((string) (getenv('USERPROFILE') ?: '')), trim((string) @shell_exec('git config user.email'))],
    static fn (string $v): bool => strlen($v) >= 4));
$leaks = [];
foreach ($packageFiles as $file) {
    $content = (string) file_get_contents($top . '/' . $file);
    $personal = false;
    foreach ($identities as $identity) {
        $personal = $personal || stripos($content, $identity) !== false;
    }
    if ($personal || preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----|[A-Za-z]:[\\\\\/]Users[\\\\\/]|\/home\/[a-z]|xampp[\\\\\/]htdocs/i', $content) === 1) {
        $leaks[] = $file;
    }
}
check('No private key, personal path or personal address in any packaged file', $leaks === [], implode(', ', $leaks));
$installSql = (string) @file_get_contents($top . '/private/database/install.sql');
$installStatements = (string) preg_replace(['#/\*.*?\*/#s', '/--[^\n]*/'], '', $installSql);
check('install.sql never creates or selects a database, names none and leaves out the optional triggers', $installSql !== ''
    && preg_match('/\bCREATE\s+(DATABASE|SCHEMA)\b|(^|;)\s*USE\s/mi', $installStatements) !== 1 && preg_match('/dammaanad_(db|test)\b/i', $installSql) !== 1
    && preg_match('/\bCREATE\s+TRIGGER\b/i', $installStatements) !== 1 && str_contains($installStatements, 'INSERT IGNORE INTO roles'));
$apiStub = (string) @file_get_contents($top . '/public_html/api/index.php');
check('The public API entry point only loads the private application', str_contains($apiStub, "require dirname(__DIR__, 2) . '/dammaanad/api/index.php';")
    && str_contains((string) @file_get_contents($top . '/public_html/api/.htaccess'), 'RewriteBase /api/')
    && str_contains((string) @file_get_contents($top . '/public_html/.htaccess'), 'max-age=300'));
