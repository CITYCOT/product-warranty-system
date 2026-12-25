<?php
declare(strict_types=1);

/*
 * Writes every email template, in English and Somali, with synthetic sample
 * values to a folder for review (Phase 5C). No database, no sending.
 *
 *   php cli/mail_preview.php <output-folder>
 *
 * The recovery link in the sample is a placeholder (example.invalid) and
 * cannot reset any password. The folder must be outside the project.
 */

require __DIR__ . '/bootstrap.php';

$options = cliOptions($argv);
$folder = $options['_'][0] ?? '';
if ($folder === '') {
    fwrite(STDERR, "Usage: php cli/mail_preview.php <output-folder>\n");
    exit(2);
}
if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
    cliFail('Cannot create ' . $folder);
}
$project = realpath(dirname(__DIR__));
$real = realpath($folder);
if ($real === false || ($project !== false && str_starts_with(strtolower($real) . DIRECTORY_SEPARATOR, strtolower($project) . DIRECTORY_SEPARATOR))) {
    cliFail('Write the previews outside the project folder.');
}

$samples = [
    'password_recovery' => ['name' => 'Amina Example', 'link' => 'https://example.invalid/web/?page=reset-password#token=PREVIEW-ONLY-NOT-A-TOKEN', 'minutes' => PASSWORD_RESET_TTL_MINUTES],
    'password_changed' => ['name' => 'Amina Example', 'method' => 'recovery', 'changedAt' => '2026-12-24 11:05:00'],
    'warranty_registered' => ['name' => 'Amina Example', 'warrantyId' => 42, 'product' => 'Samsung Galaxy A15', 'coverageStart' => '2026-12-24', 'expiresOn' => '2027-12-23'],
    'warranty_expiry_reminder' => ['name' => 'Amina Example', 'warrantyId' => 42, 'product' => 'Samsung Galaxy A15', 'expiresOn' => '2027-01-23', 'daysLeft' => 30],
    'claim_status_update' => ['name' => 'Amina Example', 'claimId' => 17, 'product' => 'Samsung Galaxy A15', 'status' => 'approved', 'reason' => 'Covered fault confirmed at inspection.'],
    'repair_completed' => ['name' => 'Amina Example', 'repairId' => 9, 'claimId' => 17, 'product' => 'Samsung Galaxy A15'],
    'replacement_decision' => ['name' => 'Amina Example', 'replacementId' => 5, 'claimId' => 17, 'product' => 'Samsung Galaxy A15', 'decision' => 'approved'],
    'replacement_completed' => ['name' => 'Amina Example', 'replacementId' => 5, 'claimId' => 17, 'warrantyId' => 43, 'product' => 'Samsung Galaxy A15', 'expiresOn' => '2027-12-23'],
];
$written = 0;
foreach ($samples as $template => $params) {
    foreach (['en', 'so'] as $language) {
        $email = renderEmail($template, $language, $params);
        $base = $real . DIRECTORY_SEPARATOR . $template . '.' . $language;
        file_put_contents($base . '.html', $email['html']);
        file_put_contents($base . '.txt', 'Subject: ' . $email['subject'] . "\n\n" . $email['text']);
        $written++;
    }
}
echo 'Wrote ', $written, ' previews (HTML and plain text) to ', $real, PHP_EOL;
