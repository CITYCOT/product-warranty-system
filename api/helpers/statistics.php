<?php
declare(strict_types=1);

require_once __DIR__ . '/validation.php';

/*
 * Aggregate queries shared by the dashboards and the summary report. Every
 * figure is counted from stored records; nothing is estimated or padded except
 * that months without records are reported as zero.
 *
 * $customerId limits every figure to one customer's records (customer dashboard).
 */

/**
 * Reads optional from/to (YYYY-MM-DD) filters. Without them the range is the
 * last 12 calendar months including the current one. At most 36 months.
 */
function statisticsRange(): array
{
    $from = isset($_GET['from']) && $_GET['from'] !== '' ? validDate($_GET['from'], 'from') : null;
    $to = isset($_GET['to']) && $_GET['to'] !== '' ? validDate($_GET['to'], 'to') : null;
    $today = new DateTimeImmutable(businessToday());
    $toDate = $to !== null ? new DateTimeImmutable($to) : $today;
    $fromDate = $from !== null ? new DateTimeImmutable($from) : $toDate->modify('first day of this month')->modify('-11 months');
    if ($fromDate > $toDate) {
        validateFields([['field' => 'dateRange', 'code' => 'INVALID_RANGE', 'message' => 'from must not be after to.']]);
    }
    $months = ((int) $toDate->format('Y') - (int) $fromDate->format('Y')) * 12
        + (int) $toDate->format('n') - (int) $fromDate->format('n') + 1;
    if ($months > 36) {
        validateFields([['field' => 'dateRange', 'code' => 'RANGE_TOO_LARGE', 'message' => 'Choose a range of at most 36 months.']]);
    }
    return [
        'from' => $fromDate->format('Y-m-d'),
        'to' => $toDate->format('Y-m-d'),
        // Exclusive upper bound for DATETIME comparisons.
        'toExclusive' => $toDate->modify('+1 day')->format('Y-m-d'),
        // Stored times are UTC: a business day starts at 00:00 in BUSINESS_TIMEZONE.
        'fromUtc' => businessDayStartUtc($fromDate->format('Y-m-d')),
        'toExclusiveUtc' => businessDayStartUtc($toDate->modify('+1 day')->format('Y-m-d')),
        'filtered' => $from !== null || $to !== null,
    ];
}

function statisticsStatusMap(PDO $pdo, string $sql, array $params, array $statuses): array
{
    $statement = $pdo->prepare($sql);
    bindAll($statement, $params);
    $statement->execute();
    $counts = array_fill_keys($statuses, 0);
    foreach ($statement->fetchAll() as $row) {
        $counts[(string) $row['status']] = (int) $row['total'];
    }
    return $counts;
}

/** Optional created-at condition. $range null means all time. */
function statisticsDateCondition(string $column, ?array $range, array &$params, string $prefix): string
{
    if ($range === null) {
        return '';
    }
    $params[$prefix . '_from'] = $range['fromUtc'] ?? $range['from'];
    $params[$prefix . '_to'] = $range['toExclusiveUtc'] ?? $range['toExclusive'];
    return ' AND ' . $column . ' >= :' . $prefix . '_from AND ' . $column . ' < :' . $prefix . '_to';
}

function statisticsCustomerCondition(?int $customerId, array &$params, string $alias = 'w'): string
{
    if ($customerId === null) {
        return '';
    }
    $params['stat_customer_id'] = $customerId;
    return ' AND ' . $alias . '.customer_id = :stat_customer_id';
}

function warrantyStatusCounts(PDO $pdo, ?int $customerId = null, ?array $range = null): array
{
    $params = [];
    $where = 'WHERE 1 = 1' . statisticsCustomerCondition($customerId, $params)
        . statisticsDateCondition('w.created_at', $range, $params, 'wr');
    $parts = [];
    foreach (warrantyStatuses() as $status) {
        $parts[] = 'COALESCE(SUM(CASE WHEN ' . warrantyStatusSql('w', $status) . ' THEN 1 ELSE 0 END), 0) AS `' . $status . '`';
    }
    $statement = $pdo->prepare('SELECT COUNT(*) AS total, ' . implode(', ', $parts) . ' FROM warranties w ' . $where);
    bindAll($statement, $params);
    $statement->execute();
    return array_map('intval', $statement->fetch() ?: []);
}

function claimStatusCounts(PDO $pdo, ?int $customerId = null, ?array $range = null): array
{
    $params = [];
    $sql = 'SELECT cl.status, COUNT(*) AS total FROM claims cl JOIN warranties w ON w.id = cl.warranty_id WHERE 1 = 1'
        . statisticsCustomerCondition($customerId, $params)
        . statisticsDateCondition('cl.created_at', $range, $params, 'cr') . ' GROUP BY cl.status';
    return statisticsStatusMap($pdo, $sql, $params, ['submitted', 'approved', 'rejected', 'in_repair', 'resolved', 'closed']);
}

function repairStatusCounts(PDO $pdo, ?int $customerId = null, ?array $range = null): array
{
    $params = [];
    $sql = 'SELECT rp.status, COUNT(*) AS total FROM repairs rp JOIN claims cl ON cl.id = rp.claim_id
            JOIN warranties w ON w.id = cl.warranty_id WHERE 1 = 1'
        . statisticsCustomerCondition($customerId, $params)
        . statisticsDateCondition('rp.opened_at', $range, $params, 'rr') . ' GROUP BY rp.status';
    return statisticsStatusMap($pdo, $sql, $params, ['requested', 'in_progress', 'completed', 'cancelled']);
}

function replacementStatusCounts(PDO $pdo, ?int $customerId = null, ?array $range = null): array
{
    $params = [];
    $sql = 'SELECT r.status, COUNT(*) AS total FROM replacements r JOIN claims cl ON cl.id = r.claim_id
            JOIN warranties w ON w.id = cl.warranty_id WHERE 1 = 1'
        . statisticsCustomerCondition($customerId, $params)
        . statisticsDateCondition('r.created_at', $range, $params, 'pr') . ' GROUP BY r.status';
    return statisticsStatusMap($pdo, $sql, $params, ['pending', 'approved', 'rejected', 'finalized']);
}

/** Active warranties whose expiry date falls within the next $days days. */
function expiringWarranties(PDO $pdo, int $days, ?int $customerId = null, int $limit = 0): array
{
    $params = ['days' => $days];
    $where = ' WHERE ' . warrantyActiveSql('w') . ' AND w.expires_on <= (' . sqlBusinessToday() . ' + INTERVAL :days DAY)'
        . statisticsCustomerCondition($customerId, $params);
    $count = $pdo->prepare('SELECT COUNT(*) FROM warranties w' . $where);
    bindAll($count, $params);
    $count->execute();
    $result = ['withinDays' => $days, 'total' => (int) $count->fetchColumn()];
    if ($limit > 0) {
        $statement = $pdo->prepare(
            'SELECT w.id, w.expires_on, c.full_name, p.id AS product_id, p.brand, p.model, pi.serial_number, pi.imei
             FROM warranties w JOIN customers c ON c.id = w.customer_id
             JOIN product_items pi ON pi.id = w.product_item_id JOIN products p ON p.id = pi.product_id'
            . $where . ' ORDER BY w.expires_on, w.id LIMIT ' . max(1, min(50, $limit))
        );
        bindAll($statement, $params);
        $statement->execute();
        $result['items'] = array_map(static fn (array $row): array => [
            'warrantyId' => (int) $row['id'],
            'expiresOn' => $row['expires_on'],
            'customerName' => $row['full_name'],
            'productId' => (int) $row['product_id'],
            'brand' => $row['brand'],
            'model' => $row['model'],
            'serialNumber' => $row['serial_number'],
            'imei' => $row['imei'],
        ], $statement->fetchAll());
    }
    return $result;
}

/**
 * Records created per calendar month in the range, zero-filled. Customer scope
 * reports only that customer's warranties and claims.
 */
function monthlyRegistrations(PDO $pdo, array $range, ?int $customerId = null): array
{
    $series = $customerId === null
        ? [
            'customers' => 'SELECT DATE_FORMAT(DATE_ADD(x.created_at, INTERVAL :tz_offset SECOND), \'%Y-%m\') AS month, COUNT(*) AS total FROM customers x WHERE 1 = 1',
            'productItems' => 'SELECT DATE_FORMAT(DATE_ADD(x.created_at, INTERVAL :tz_offset SECOND), \'%Y-%m\') AS month, COUNT(*) AS total FROM product_items x WHERE 1 = 1',
            'warranties' => 'SELECT DATE_FORMAT(DATE_ADD(x.created_at, INTERVAL :tz_offset SECOND), \'%Y-%m\') AS month, COUNT(*) AS total FROM warranties x WHERE 1 = 1',
            'claims' => 'SELECT DATE_FORMAT(DATE_ADD(x.created_at, INTERVAL :tz_offset SECOND), \'%Y-%m\') AS month, COUNT(*) AS total FROM claims x WHERE 1 = 1',
        ]
        : [
            'warranties' => 'SELECT DATE_FORMAT(DATE_ADD(x.created_at, INTERVAL :tz_offset SECOND), \'%Y-%m\') AS month, COUNT(*) AS total FROM warranties x WHERE x.customer_id = :stat_customer_id',
            'claims' => 'SELECT DATE_FORMAT(DATE_ADD(x.created_at, INTERVAL :tz_offset SECOND), \'%Y-%m\') AS month, COUNT(*) AS total FROM claims x
                         JOIN warranties w ON w.id = x.warranty_id WHERE w.customer_id = :stat_customer_id',
        ];
    $months = [];
    $cursor = (new DateTimeImmutable($range['from']))->modify('first day of this month');
    $last = (new DateTimeImmutable($range['to']))->format('Y-m');
    while ($cursor->format('Y-m') <= $last) {
        $months[$cursor->format('Y-m')] = ['month' => $cursor->format('Y-m')] + array_fill_keys(array_keys($series), 0);
        $cursor = $cursor->modify('+1 month');
    }
    foreach ($series as $name => $sql) {
        // Months are business months: shift the UTC time by the zone's current
        // offset (exact for zones without daylight saving, such as Africa/Mogadishu).
        $params = ['m_from' => $range['fromUtc'], 'm_to' => $range['toExclusiveUtc'], 'tz_offset' => businessTimezone()->getOffset(appNowUtc())];
        if ($customerId !== null) {
            $params['stat_customer_id'] = $customerId;
        }
        $statement = $pdo->prepare($sql . ' AND x.created_at >= :m_from AND x.created_at < :m_to GROUP BY month');
        bindAll($statement, $params);
        $statement->execute();
        foreach ($statement->fetchAll() as $row) {
            if (isset($months[$row['month']])) {
                $months[$row['month']][$name] = (int) $row['total'];
            }
        }
    }
    return array_values($months);
}

function statisticsCharts(PDO $pdo, array $range, ?int $customerId = null): array
{
    $warranties = warrantyStatusCounts($pdo, $customerId, $range['filtered'] ? $range : null);
    unset($warranties['total']);
    return [
        'range' => ['from' => $range['from'], 'to' => $range['to'], 'filtered' => $range['filtered']],
        'monthlyRegistrations' => monthlyRegistrations($pdo, $range, $customerId),
        // Status distributions cover all records unless from/to is supplied.
        'warrantyStatus' => $warranties,
        'claimStatus' => claimStatusCounts($pdo, $customerId, $range['filtered'] ? $range : null),
    ];
}
