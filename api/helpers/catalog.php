<?php
declare(strict_types=1);

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/validation.php';

/*
 * Catalog and inventory rules (Lab 06 Phase 6B). Pure functions, so
 * tests/run.php checks them without a database.
 *
 * Money is handled as whole US cents (int) inside PHP and stored as
 * DECIMAL(10,2); it is never a float. The API returns amounts as strings
 * with two decimals ("499.00").
 */

if (!defined('STAFF_DISCOUNT_LIMIT_PERCENT')) {
    // Normally set in api/config/config.php; the default lets tests/run.php load this file alone.
    define('STAFF_DISCOUNT_LIMIT_PERCENT', 5);
}

/** Highest catalog price accepted (USD 100,000.00), a guard against typing mistakes. */
const CATALOG_MAX_PRICE_CENTS = 10000000;

/** Product specification fields (all optional text). RAM, storage and a laptop's processor option are variant fields. */
const CATALOG_SPECIFICATION_KEYS = [
    'processor', 'display', 'battery', 'rearCamera', 'frontCamera',
    'operatingSystem', 'connectivity', 'weight',
];

const CATALOG_CONDITIONS = ['new', 'used', 'refurbished'];

const INVENTORY_STATUSES = ['in_stock', 'reserved', 'sold', 'returned', 'under_repair', 'replaced', 'damaged', 'unavailable'];

const INVENTORY_ACQUISITION_SOURCES = ['supplier', 'trade_in', 'customer_return', 'other'];

/**
 * Status changes staff and managers make by hand on the inventory screen.
 * reserved, sold, replaced and returned are entered only by store workflows
 * (warranty registration and replacement finalization today; orders,
 * hand-over and returns in later phases), never by hand.
 */
const INVENTORY_MANUAL_TRANSITIONS = [
    'in_stock' => ['unavailable', 'damaged', 'under_repair'],
    'unavailable' => ['in_stock', 'damaged'],
    'damaged' => ['under_repair', 'unavailable'],
    'under_repair' => ['in_stock', 'damaged', 'unavailable'],
    'returned' => ['in_stock', 'damaged', 'under_repair', 'unavailable'],
];

/** Changes made by store workflows inside their own transactions. */
const INVENTORY_SYSTEM_TRANSITIONS = [
    'in_stock' => ['reserved', 'sold', 'replaced'],
    'reserved' => ['in_stock', 'sold'],
    'sold' => ['returned'],
    'replaced' => ['returned'],
];

/** Statuses in which a tracked unit may receive a new warranty registration. */
const INVENTORY_WARRANTY_STATUSES = ['in_stock', 'sold', 'replaced'];

/**
 * Parses a price from JSON (number or string) into cents. Accepts at most two
 * decimals and amounts up to CATALOG_MAX_PRICE_CENTS. Returns null for an
 * absent or null value when $required is false.
 */
function parseMoneyCents(mixed $value, string $field, bool $required = true, bool $allowZero = false): ?int
{
    if ($value === null || $value === '') {
        if ($required) {
            validateFields([['field' => $field, 'code' => 'REQUIRED', 'message' => $field . ' is required.']]);
        }
        return null;
    }
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_float($value) && is_finite($value)) {
        // JSON numbers such as 499.99 arrive as floats; their shortest
        // decimal form is exact for two-decimal amounts.
        $text = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    } elseif (is_string($value)) {
        $text = trim($value);
    } else {
        $text = '';
    }
    if (preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/D', $text, $parts) !== 1) {
        validateFields([['field' => $field, 'code' => 'INVALID_PRICE', 'message' => $field . ' must be an amount in US dollars with at most two decimals.']]);
    }
    $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '0', 2, '0');
    if ($cents > CATALOG_MAX_PRICE_CENTS) {
        validateFields([['field' => $field, 'code' => 'PRICE_TOO_HIGH', 'message' => $field . ' may not exceed 100000.00.']]);
    }
    if ($cents === 0 && !$allowZero) {
        validateFields([['field' => $field, 'code' => 'PRICE_NOT_POSITIVE', 'message' => $field . ' must be greater than zero.']]);
    }
    return $cents;
}

/** DECIMAL string from the database ("499.00") to cents. */
function decimalToCents(string|int|float|null $value): ?int
{
    if ($value === null) {
        return null;
    }
    $text = is_string($value) ? $value : number_format((float) $value, 2, '.', '');
    if (preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?/', $text, $parts) !== 1) {
        return null;
    }
    $cents = (int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '0', 2, '0');
    return $parts[1] === '-' ? -$cents : $cents;
}

/** Cents to the API and database form "1234.50". */
function centsToDecimal(?int $cents): ?string
{
    if ($cents === null) {
        return null;
    }
    $sign = $cents < 0 ? '-' : '';
    $cents = abs($cents);
    return $sign . intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Catalog discount of a variant. The selling price is the sale price when one
 * is set, otherwise the list (original) price. The percentage is rounded down
 * to a whole number so the store never advertises more than it gives.
 *
 * @return array{priceCents:int, discountCents:int, discountPercent:int}
 */
function catalogDiscount(int $listCents, ?int $saleCents): array
{
    if ($saleCents === null || $saleCents >= $listCents || $listCents <= 0) {
        return ['priceCents' => $listCents, 'discountCents' => 0, 'discountPercent' => 0];
    }
    $discount = $listCents - $saleCents;
    return [
        'priceCents' => $saleCents,
        'discountCents' => $discount,
        'discountPercent' => intdiv($discount * 100, $listCents),
    ];
}

/** A sale price must be positive and lower than the list price (else there is no discount). */
function assertValidSalePrice(int $listCents, ?int $saleCents, string $field = 'salePrice'): void
{
    if ($saleCents !== null && $saleCents >= $listCents) {
        validateFields([['field' => $field, 'code' => 'SALE_PRICE_NOT_LOWER', 'message' => 'The sale price must be lower than the original price. Clear it to sell at the original price.']]);
    }
}

/**
 * Approved store policy for later sales phases: staff may give at most
 * STAFF_DISCOUNT_LIMIT_PERCENT off the list price; a larger discount needs a
 * manager. Integer arithmetic only (no rounding at the boundary: exactly 5% is
 * allowed).
 */
function discountRequiresManagerApproval(int $listCents, int $priceCents, int $limitPercent = STAFF_DISCOUNT_LIMIT_PERCENT): bool
{
    if ($priceCents >= $listCents) {
        return false;
    }
    return ($listCents - $priceCents) * 100 > $limitPercent * $listCents;
}

/**
 * Public availability band of a variant (exact counts stay internal):
 * out_of_stock (0 units), low_stock (1 .. threshold) or in_stock.
 */
function stockBand(int $available, int $lowStockThreshold): string
{
    if ($available <= 0) {
        return 'out_of_stock';
    }
    return $available <= $lowStockThreshold ? 'low_stock' : 'in_stock';
}

function inventoryManualTransitionAllowed(string $from, string $to): bool
{
    return in_array($to, INVENTORY_MANUAL_TRANSITIONS[$from] ?? [], true);
}

function inventorySystemTransitionAllowed(string $from, string $to): bool
{
    return in_array($to, INVENTORY_SYSTEM_TRANSITIONS[$from] ?? [], true);
}

/** Returned units are inspected and put back (or written off) by a manager. */
function inventoryTransitionRequiresManager(string $from, string $to): bool
{
    return $from === 'returned';
}

/** Lower-case URL slug from a product or brand name ("Galaxy S24 Ultra" -> "galaxy-s24-ultra"). */
function catalogSlug(string $value, int $maxLength = 160): string
{
    $text = $value;
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($converted)) {
            $text = $converted;
        }
    }
    $text = strtolower($text);
    $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    if (strlen($text) > $maxLength) {
        $text = rtrim(substr($text, 0, $maxLength), '-');
    }
    return $text;
}

function validSlug(string $slug, int $maxLength = 160): bool
{
    return $slug !== '' && strlen($slug) <= $maxLength && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) === 1;
}

/**
 * Validates the specifications object: only CATALOG_SPECIFICATION_KEYS, each a
 * string of at most 200 characters. Empty values are dropped. Returns the JSON
 * to store, or null when nothing is left.
 */
function normalizeSpecifications(mixed $value, string $field = 'specifications'): ?string
{
    if ($value === null) {
        return null;
    }
    if (is_object($value)) {
        $value = get_object_vars($value);
    }
    if (!is_array($value) || ($value !== [] && array_is_list($value))) {
        validateFields([['field' => $field, 'code' => 'INVALID_VALUE', 'message' => 'Specifications must be an object of named text values.']]);
    }
    $clean = [];
    foreach ($value as $key => $text) {
        if (!in_array($key, CATALOG_SPECIFICATION_KEYS, true)) {
            validateFields([['field' => $field . '.' . $key, 'code' => 'UNKNOWN_SPECIFICATION', 'message' => 'Use only: ' . implode(', ', CATALOG_SPECIFICATION_KEYS) . '.']]);
        }
        if ($text === null || (is_string($text) && trim($text) === '')) {
            continue;
        }
        if (!is_string($text) || mb_strlen(trim($text), 'UTF-8') > 200) {
            validateFields([['field' => $field . '.' . $key, 'code' => 'INVALID_VALUE', 'message' => 'Each specification is text of at most 200 characters.']]);
        }
        $clean[$key] = trim($text);
    }
    if ($clean === []) {
        return null;
    }
    // Stored in a fixed key order so the same content always gives the same JSON.
    $ordered = [];
    foreach (CATALOG_SPECIFICATION_KEYS as $key) {
        if (isset($clean[$key])) {
            $ordered[$key] = $clean[$key];
        }
    }
    return json_encode($ordered, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

/** Text a person reads for a variant: "8 GB RAM · 256 GB · Refurbished". */
function variantLabel(?int $ramGb, ?int $storageGb, string $condition, ?string $processor = null): string
{
    $parts = [];
    if ($processor !== null && $processor !== '') {
        $parts[] = $processor;
    }
    if ($ramGb !== null) {
        $parts[] = $ramGb . ' GB RAM';
    }
    if ($storageGb !== null) {
        $parts[] = $storageGb >= 1024 && $storageGb % 1024 === 0 ? ($storageGb / 1024) . ' TB' : $storageGb . ' GB';
    }
    $parts[] = ucfirst($condition);
    return implode(' · ', $parts);
}
