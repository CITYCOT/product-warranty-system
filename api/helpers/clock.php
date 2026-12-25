<?php
declare(strict_types=1);

/*
 * One clock (Phase 5B) and one business calendar (Phase 5C).
 *
 *  - Stored times (created_at, decision_at, ...) are UTC moments.
 *  - Business dates ("today", a warranty's status, reminder days, replacement
 *    coverage) are calendar days in BUSINESS_TIMEZONE (default
 *    Africa/Mogadishu, UTC+3). A warranty that ends on 9 March is active until
 *    the end of 9 March in Mogadishu - 21:00 UTC - and not until midnight UTC.
 *  - Warranty dates (purchase date, coverage start, expiry) are plain dates and
 *    are never converted.
 *
 * In APP_ENV=test only, APP_TEST_NOW (an ISO-8601 moment) replaces the current
 * time for business-date decisions, so boundary tests can stand just before
 * and after midnight. It never changes stored UTC timestamps.
 */

/** Configured zone name (config.php defines it; pure-function tests may not load config). */
function businessTimezoneName(): string
{
    return defined('BUSINESS_TIMEZONE') ? (string) constant('BUSINESS_TIMEZONE') : 'Africa/Mogadishu';
}

function businessTimezoneValid(): bool
{
    $name = businessTimezoneName();
    return $name === 'UTC' || in_array($name, DateTimeZone::listIdentifiers(), true);
}

function businessTimezone(): DateTimeZone
{
    static $zone = null;
    if ($zone === null) {
        $zone = new DateTimeZone(businessTimezoneValid() ? businessTimezoneName() : 'UTC');
    }
    return $zone;
}

function appNowUtc(): DateTimeImmutable
{
    $utc = new DateTimeZone('UTC');
    if (defined('APP_ENV') && constant('APP_ENV') === 'test') {
        $fixed = getenv('APP_TEST_NOW');
        if (is_string($fixed) && $fixed !== '') {
            return (new DateTimeImmutable($fixed, $utc))->setTimezone($utc);
        }
    }
    return new DateTimeImmutable('now', $utc);
}

/** Business date (YYYY-MM-DD) of a UTC moment; defaults to now. */
function businessToday(?DateTimeImmutable $moment = null): string
{
    return ($moment ?? appNowUtc())->setTimezone(businessTimezone())->format('Y-m-d');
}

/** Business date of a stored UTC 'Y-m-d H:i:s' value. */
function businessDateOfUtc(string $utcDateTime): string
{
    return businessToday(new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC')));
}

/** UTC 'Y-m-d H:i:s' at which a business day starts (for created_at comparisons). */
function businessDayStartUtc(string $businessDate): string
{
    return (new DateTimeImmutable($businessDate . ' 00:00:00', businessTimezone()))
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Y-m-d H:i:s');
}

/** Today's business date as an SQL literal (the value is generated here, never from input). */
function sqlBusinessToday(): string
{
    return "'" . businessToday() . "'";
}

/** Whole calendar days from $from to $to (negative when $to is earlier). */
function calendarDaysBetween(string $from, string $to): int
{
    $start = new DateTimeImmutable($from, new DateTimeZone('UTC'));
    $end = new DateTimeImmutable($to, new DateTimeZone('UTC'));
    $days = (int) $start->diff($end)->days;
    return $end < $start ? -$days : $days;
}

/** Days of coverage left on $date for a warranty ending $expiresOn, counting both days (0 once it has ended). */
function inclusiveDaysRemaining(string $date, string $expiresOn): int
{
    return max(0, calendarDaysBetween($date, $expiresOn) + 1);
}

function addCalendarDays(string $date, int $days): string
{
    return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
}
