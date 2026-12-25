<?php
declare(strict_types=1);

/*
 * RC2: PHPMailer's SMTP client with a hard deadline for one delivery attempt.
 *
 * PHPMailer waits up to SMTP::$Timelimit (300 seconds by default, doubled for
 * the reply after the message text) for every server reply, so a slow or stuck
 * server could hold a web request, or a scheduled task that the hosting stops
 * after 50 seconds, far too long. Before every read this class gives the read
 * at most the time that is left until $deadline; once the deadline has passed,
 * reads fail at once and $deadlineReached is set, so the caller can report a
 * clear "time limit" error and retry later.
 *
 * Loaded only after vendor/autoload.php (see deliverBySmtp()).
 */
final class BoundedSmtp extends PHPMailer\PHPMailer\SMTP
{
    /** Absolute time (microtime(true)) by which the attempt must end. */
    public float $deadline = INF;

    public bool $deadlineReached = false;

    protected function get_lines()
    {
        $remaining = $this->deadline - microtime(true);
        if ($remaining <= 0) {
            $this->deadlineReached = true;
            $this->setError('The time limit for this message was reached.');
            return '';
        }
        if (is_finite($remaining)) {
            $seconds = max(1, (int) ceil($remaining));
            // 0 means "no limit" to PHPMailer: never leave it at 0 here.
            $this->Timelimit = $this->Timelimit > 0 ? min((int) $this->Timelimit, $seconds) : $seconds;
            $this->Timeout = $this->Timeout > 0 ? min((int) $this->Timeout, $seconds) : $seconds;
        }
        $data = parent::get_lines();
        if (microtime(true) >= $this->deadline) {
            $this->deadlineReached = true;
        }
        return $data;
    }
}
