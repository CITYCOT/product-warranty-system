<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

/*
 * Email delivery (Phase 5C).
 *
 * Transports (MAIL_TRANSPORT, see config.php):
 *   capture   Writes each message to MAIL_CAPTURE_DIR as an .eml file (opens in
 *             any mail program) plus an .html preview. The folder is created
 *             with owner-only permissions and must stay outside the web root.
 *             For local development and tests only; refused in production.
 *   smtp      PHPMailer (Composer package phpmailer/phpmailer in vendor/).
 *             TLS is required in production, and the server certificate is
 *             always verified (verify_peer, verify_peer_name, no self-signed
 *             certificates). SMTP_CA_FILE can add a private CA; it never turns
 *             verification off.
 *   disabled  Nothing is sent. Queued messages stay pending. Refused in production.
 *
 * Credentials come only from the environment and are never logged. Delivery
 * errors are reduced to a short, secret-free description before they are
 * stored or logged.
 */

final class MailDeliveryException extends RuntimeException
{
}

final class MailMessage
{
    public function __construct(
        public readonly string $toEmail,
        public readonly string $toName,
        public readonly string $subject,
        public readonly string $html,
        public readonly string $text,
        public readonly string $messageId,
        public readonly string $language = 'en'
    ) {
    }
}

/** Why email cannot be sent with the current configuration, or null when it can. */
function mailConfigurationError(): ?string
{
    $transport = MAIL_TRANSPORT;
    if (!in_array($transport, ['capture', 'smtp', 'disabled'], true)) {
        return 'MAIL_TRANSPORT must be capture, smtp or disabled.';
    }
    if (APP_ENV === 'production') {
        if ($transport !== 'smtp') {
            return 'Production requires MAIL_TRANSPORT=smtp; capture and disabled are for development only.';
        }
        if (SMTP_ENCRYPTION === 'none') {
            return 'Production requires SMTP_ENCRYPTION=starttls or smtps.';
        }
        if (!str_starts_with(APP_PUBLIC_URL, 'https://')) {
            return 'Production requires an https APP_PUBLIC_URL for links in emails.';
        }
    }
    if (filter_var(MAIL_FROM_ADDRESS, FILTER_VALIDATE_EMAIL) === false) {
        return 'MAIL_FROM_ADDRESS is not a valid email address.';
    }
    if ($transport === 'smtp') {
        if (SMTP_HOST === '') {
            return 'SMTP_HOST is required for MAIL_TRANSPORT=smtp.';
        }
        if (!in_array(SMTP_ENCRYPTION, ['starttls', 'smtps', 'none'], true)) {
            return 'SMTP_ENCRYPTION must be starttls, smtps or none.';
        }
        if (!is_file(dirname(__DIR__, 2) . '/vendor/autoload.php')) {
            return 'MAIL_TRANSPORT=smtp needs the PHPMailer dependency: run "composer install" in the project folder.';
        }
        if (SMTP_CA_FILE !== '' && !is_file(SMTP_CA_FILE)) {
            return 'SMTP_CA_FILE does not point to a readable file.';
        }
    }
    return null;
}

/** Message-ID that stays the same for every attempt of one outbox row (receivers can drop repeats). */
function mailMessageId(string $key): string
{
    $domain = substr((string) strrchr(MAIL_FROM_ADDRESS, '@'), 1) ?: 'dammaanad.example';
    return '<' . preg_replace('/[^A-Za-z0-9.\-]/', '-', $key) . '@' . $domain . '>';
}

/** Short description of a delivery failure without credentials, links or message content. */
function safeMailError(string $message): string
{
    $message = preg_replace('#https?://\S+#', '[link]', $message) ?? '';
    $message = preg_replace('/[A-Za-z0-9_\-]{32,}/', '[redacted]', $message) ?? '';
    if (SMTP_PASSWORD !== '') {
        $message = str_replace(SMTP_PASSWORD, '[redacted]', $message);
    }
    $message = trim(preg_replace('/\s+/', ' ', $message) ?? '');
    return mb_substr($message === '' ? 'Delivery failed.' : $message, 0, 240);
}

/**
 * Delivers one message with the configured transport. Returns the Message-ID.
 * Throws MailDeliveryException (secret-free message) on failure.
 */
function deliverMail(MailMessage $message): string
{
    $configError = mailConfigurationError();
    if ($configError !== null) {
        throw new MailDeliveryException('Email is not configured: ' . $configError);
    }
    if (MAIL_TRANSPORT === 'disabled') {
        throw new MailDeliveryException('Email delivery is disabled (MAIL_TRANSPORT=disabled).');
    }
    if (filter_var($message->toEmail, FILTER_VALIDATE_EMAIL) === false) {
        throw new MailDeliveryException('The recipient address is not valid.');
    }
    return MAIL_TRANSPORT === 'smtp' ? deliverBySmtp($message) : deliverByCapture($message);
}

function encodeMailHeader(string $value): string
{
    return preg_match('/[^\x20-\x7E]/', $value) === 1 ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
}

/** Local capture: an .eml file per message in a private folder outside the web root. */
function deliverByCapture(MailMessage $message): string
{
    $directory = MAIL_CAPTURE_DIR;
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new MailDeliveryException('The mail capture folder could not be created.');
    }
    $real = realpath($directory);
    // Captured messages can contain recovery links: never inside the project or
    // the web server's document root, where they could be downloaded.
    $forbidden = array_filter([realpath(dirname(__DIR__, 2)), isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false]);
    foreach ($forbidden as $root) {
        if ($real !== false && str_starts_with(strtolower($real) . DIRECTORY_SEPARATOR, strtolower($root) . DIRECTORY_SEPARATOR)) {
            $real = false;
        }
    }
    if ($real === false) {
        throw new MailDeliveryException('MAIL_CAPTURE_DIR must be outside the project and the web server document root.');
    }
    $boundary = 'dmd-' . bin2hex(random_bytes(12));
    $headers = [
        'Message-ID: ' . $message->messageId,
        'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
        'From: ' . encodeMailHeader(MAIL_FROM_NAME) . ' <' . MAIL_FROM_ADDRESS . '>',
        'To: ' . encodeMailHeader($message->toName) . ' <' . $message->toEmail . '>',
        'Subject: ' . encodeMailHeader($message->subject),
        'Content-Language: ' . $message->language,
        'MIME-Version: 1.0',
        'X-Dammaanad-Transport: local-capture',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $body = implode("\r\n", $headers) . "\r\n\r\n"
        . '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($message->text)) . "\r\n"
        . '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($message->html)) . "\r\n"
        . '--' . $boundary . "--\r\n";
    $name = gmdate('Ymd-His') . '-' . substr(hash('sha256', $message->messageId), 0, 12);
    if (@file_put_contents($real . DIRECTORY_SEPARATOR . $name . '.eml', $body, LOCK_EX) === false
        || @file_put_contents($real . DIRECTORY_SEPARATOR . $name . '.html', $message->html, LOCK_EX) === false) {
        throw new MailDeliveryException('The message could not be written to the mail capture folder.');
    }
    return $message->messageId;
}

/** SMTP through PHPMailer with verified TLS. */
function deliverBySmtp(MailMessage $message): string
{
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->Port = SMTP_PORT;
        $mail->Timeout = SMTP_TIMEOUT;
        $mail->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
        $mail->SMTPDebug = 0;
        if (SMTP_ENCRYPTION === 'starttls') {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->SMTPAutoTLS = true;
        } elseif (SMTP_ENCRYPTION === 'smtps') {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            // Local test servers only (refused in production by mailConfigurationError).
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }
        $tls = ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false];
        if (SMTP_CA_FILE !== '') {
            $tls['cafile'] = SMTP_CA_FILE;
        }
        $mail->SMTPOptions = ['ssl' => $tls];
        if (SMTP_USERNAME !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USERNAME;
            $mail->Password = SMTP_PASSWORD;
        }
        $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
        $mail->addAddress($message->toEmail, $message->toName);
        $mail->MessageID = $message->messageId;
        $mail->Subject = $message->subject;
        $mail->isHTML(true);
        $mail->Body = $message->html;
        $mail->AltBody = $message->text;
        $mail->addCustomHeader('Content-Language', $message->language);
        $mail->send();
    } catch (Throwable $exception) {
        throw new MailDeliveryException(safeMailError($mail->ErrorInfo !== '' ? $mail->ErrorInfo : $exception->getMessage()));
    }
    return $message->messageId;
}
