<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/commerce.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/ReportController.php';

/*
 * Sales and store reports (Lab 06 Phase 6H): managers and administrators.
 *
 *   GET /reports/sales?from=YYYY-MM-DD&to=YYYY-MM-DD
 *   GET /reports/sales/export?from&to   (CSV)
 *
 * Revenue rules: a unit counts as sold revenue on the business date it was
 * handed over, and only when its order was paid. Pending, unpaid and
 * cancelled orders never count. Units given in an exchange are not counted
 * again (the original sale already was). Refunds are subtracted on the date
 * they were made. Delivery fees count when the whole order was handed over.
 * Every figure comes from simulated (demo) payments: the answer says so.
 */
final class SalesReportController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function sales(): never
    {
        requireRole('manager', 'administrator');
        requireCommerceSchema($this->pdo);
        [$from, $to] = $this->range();
        sendSuccess(200, $this->report($from, $to));
    }

    public function export(): never
    {
        requireRole('manager', 'administrator');
        requireCommerceSchema($this->pdo);
        [$from, $to] = $this->range();
        $report = $this->report($from, $to);
        $lines = [ReportController::csvLine(['Dammaanad Electronics sales report', $from . ' to ' . $to, 'DEMONSTRATION DATA - simulated payments, USD'])];
        $lines[] = ReportController::csvLine([]);
        $lines[] = ReportController::csvLine(['Measure', 'Value']);
        foreach ($report['summary'] as $key => $value) {
            $lines[] = ReportController::csvLine([$key, is_bool($value) ? ($value ? 'yes' : 'no') : $value]);
        }
        $sections = [
            'Sales channel' => [['channel', 'units', 'revenue'], $report['byChannel']],
            'Brand' => [['brand', 'units', 'revenue'], $report['byBrand']],
            'Category' => [['category', 'units', 'revenue'], $report['byCategory']],
            'Best sellers' => [['product', 'units', 'revenue'], $report['bestSellers']],
            'Daily' => [['date', 'units', 'revenue', 'refunds'], $report['daily']],
            'Low stock' => [['product', 'variant', 'available', 'threshold'], $report['stock']['lowStock']],
        ];
        foreach ($sections as $title => [$headers, $rows]) {
            $lines[] = ReportController::csvLine([]);
            $lines[] = ReportController::csvLine([$title]);
            $lines[] = ReportController::csvLine($headers);
            foreach ($rows as $row) {
                $lines[] = ReportController::csvLine(array_map(static fn (string $h) => $row[$h] ?? '', $headers));
            }
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="dammaanad-sales_' . $from . '_to_' . $to . '_demo.csv"');
        header('Cache-Control: no-store');
        header('Access-Control-Expose-Headers: Content-Disposition');
        echo "\xEF\xBB\xBF" . implode('', $lines);
        exit;
    }

    /** @return array{0:string, 1:string} business dates, default: the last 30 days */
    private function range(): array
    {
        $today = businessToday();
        $from = validDate($_GET['from'] ?? null, 'from', false) ?? addCalendarDays($today, -29);
        $to = validDate($_GET['to'] ?? null, 'to', false) ?? $today;
        if ($from > $to || calendarDaysBetween($from, $to) > 366) {
            validateFields([['field' => 'from', 'code' => 'INVALID_RANGE', 'message' => 'Choose a range of at most one year, with from before to.']]);
        }
        return [$from, $to];
    }

    private function report(string $from, string $to): array
    {
        $start = businessDayStartUtc($from);
        $end = businessDayStartUtc(addCalendarDays($to, 1));
        $range = ['s' => $start, 'e' => $end];
        $exchangeExclusion = returnsEnabled($this->pdo) ? ' AND u.id NOT IN (SELECT exchange_unit_id FROM return_requests WHERE exchange_unit_id IS NOT NULL)' : '';
        $soldBase = 'FROM order_item_units u JOIN order_items i ON i.id = u.order_item_id JOIN orders o ON o.id = i.order_id';
        $soldCondition = " WHERE u.handed_over_at >= :s AND u.handed_over_at < :e AND u.handed_over_at IS NOT NULL
                        AND o.payment_status IN ('paid', 'partially_refunded', 'refunded')" . $exchangeExclusion;
        $soldUnits = $soldBase . $soldCondition;
        $fetch = function (string $sql, array $params = []) use ($range): array {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($params + $range);
            return $statement->fetchAll();
        };
        $totals = $fetch('SELECT COUNT(*) AS units, COALESCE(SUM(u.unit_price - u.discount), 0) AS revenue, COALESCE(SUM(u.discount), 0) AS staff_discounts,
                                 COALESCE(SUM(i.list_price - u.unit_price), 0) AS catalog_discounts ' . $soldUnits)[0];
        $fees = $fetch("SELECT COALESCE(SUM(delivery_fee), 0) AS fees FROM orders WHERE handed_over_at >= :s AND handed_over_at < :e AND payment_status IN ('paid', 'partially_refunded', 'refunded')")[0];
        $refunds = $fetch('SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total FROM demo_refunds WHERE created_at >= :s AND created_at < :e')[0];
        $placed = $fetch("SELECT channel, COUNT(*) AS n, SUM(status = 'cancelled') AS cancelled FROM orders WHERE created_at >= :s AND created_at < :e GROUP BY channel");
        $openUnpaid = (int) $this->pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status = 'unpaid' AND status IN ('pending', 'confirmed', 'preparing', 'ready_for_pickup')")->fetchColumn();
        $money = static fn ($v): string => centsToDecimal((int) decimalToCents((string) $v));
        $group = function (string $column, string $join = '') use ($fetch, $soldBase, $soldCondition, $money): array {
            $sql = 'SELECT ' . $column . ' AS label, COUNT(*) AS units, COALESCE(SUM(u.unit_price - u.discount), 0) AS revenue ' . $soldBase . $join . $soldCondition
                . ' GROUP BY ' . $column . ' ORDER BY revenue DESC, label';
            return array_map(static fn (array $r): array => ['label' => $r['label'], 'units' => (int) $r['units'], 'revenue' => $money($r['revenue'])], $fetch($sql));
        };
        $byChannel = array_map(static fn (array $r): array => ['channel' => $r['label'], 'units' => $r['units'], 'revenue' => $r['revenue']], $group('o.channel'));
        $byBrand = array_map(static fn (array $r): array => ['brand' => $r['label'], 'units' => $r['units'], 'revenue' => $r['revenue']], $group('p.brand', ' JOIN products p ON p.id = i.product_id'));
        $byCategory = array_map(static fn (array $r): array => ['category' => $r['label'], 'units' => $r['units'], 'revenue' => $r['revenue']],
            $group('c.name_en', ' JOIN products p ON p.id = i.product_id JOIN catalog_categories c ON c.id = p.category_id'));
        $best = array_slice(array_map(static fn (array $r): array => ['product' => $r['label'], 'units' => $r['units'], 'revenue' => $r['revenue']], $group('i.product_name')), 0, 10);
        usort($best, static fn (array $a, array $b): int => [$b['units'], $a['product']] <=> [$a['units'], $b['product']]);
        // Daily series by business date (hand-over date in BUSINESS_TIMEZONE).
        $daily = [];
        for ($d = $from; $d <= $to; $d = addCalendarDays($d, 1)) {
            $daily[$d] = ['date' => $d, 'units' => 0, 'revenue' => '0.00', 'refunds' => '0.00'];
        }
        foreach ($fetch('SELECT u.handed_over_at AS at, (u.unit_price - u.discount) AS amount ' . $soldUnits) as $row) {
            $day = businessDateOfUtc((string) $row['at']);
            if (isset($daily[$day])) {
                $daily[$day]['units']++;
                $daily[$day]['revenue'] = centsToDecimal((int) decimalToCents($daily[$day]['revenue']) + (int) decimalToCents((string) $row['amount']));
            }
        }
        foreach ($fetch('SELECT created_at AS at, amount FROM demo_refunds WHERE created_at >= :s AND created_at < :e') as $row) {
            $day = businessDateOfUtc((string) $row['at']);
            if (isset($daily[$day])) {
                $daily[$day]['refunds'] = centsToDecimal((int) decimalToCents($daily[$day]['refunds']) + (int) decimalToCents((string) $row['amount']));
            }
        }
        $stockCounts = [];
        foreach ($this->pdo->query('SELECT stock_status, COUNT(*) AS n FROM product_items WHERE stock_status IS NOT NULL GROUP BY stock_status')->fetchAll() as $r) {
            $stockCounts[$r['stock_status']] = (int) $r['n'];
        }
        $lowStock = $this->pdo->query(
            "SELECT p.name, p.brand, p.model, v.ram_gb, v.storage_gb, v.item_condition, v.processor, v.low_stock_threshold,
                    (SELECT COUNT(*) FROM product_items pi WHERE pi.variant_id = v.id AND pi.stock_status = 'in_stock') AS available
             FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.is_active = 1 AND p.archived_at IS NULL
             HAVING available <= v.low_stock_threshold ORDER BY available, p.name LIMIT 25"
        )->fetchAll();
        $today = businessToday();
        $warrantyRegistered = $fetch('SELECT COUNT(*) AS n FROM warranties WHERE created_at >= :s AND created_at < :e')[0]['n'];
        $expiring = $this->pdo->prepare('SELECT COUNT(*) FROM warranties w WHERE ' . warrantyActiveSql('w') . ' AND w.expires_on <= :limit');
        $expiring->execute(['limit' => addCalendarDays($today, WARRANTY_EXPIRING_DAYS)]);
        $customers = $this->pdo->query(
            'SELECT COUNT(*) AS total, SUM(user_id IS NOT NULL) AS with_account, SUM(merged_into_customer_id IS NOT NULL) AS merged FROM customers'
        )->fetch();
        $selfRegistered = $fetch('SELECT COUNT(*) AS n FROM users WHERE self_registered_at >= :s AND self_registered_at < :e')[0]['n'];
        $revenue = (int) decimalToCents((string) $totals['revenue']);
        $feeCents = (int) decimalToCents((string) $fees['fees']);
        $refundCents = (int) decimalToCents((string) $refunds['total']);
        $placedOnline = 0;
        $placedStore = 0;
        $cancelled = 0;
        foreach ($placed as $row) {
            $row['channel'] === 'online' ? $placedOnline = (int) $row['n'] : $placedStore = (int) $row['n'];
            $cancelled += (int) $row['cancelled'];
        }
        $demo = (int) $this->pdo->query('SELECT COUNT(*) FROM orders WHERE is_demo = 1')->fetchColumn() > 0;
        return [
            'from' => $from,
            'to' => $to,
            'currency' => 'USD',
            'demonstrationData' => $demo || demoPaymentsEnabled(),
            'summary' => [
                'ordersPlacedOnline' => $placedOnline,
                'ordersPlacedInStore' => $placedStore,
                'ordersCancelled' => $cancelled,
                'openUnpaidOrdersExcluded' => $openUnpaid,
                'unitsSold' => (int) $totals['units'],
                'grossRevenue' => centsToDecimal($revenue),
                'deliveryFees' => centsToDecimal($feeCents),
                'catalogDiscounts' => $money($totals['catalog_discounts']),
                'staffDiscounts' => $money($totals['staff_discounts']),
                'refundCount' => (int) $refunds['n'],
                'refunds' => centsToDecimal($refundCents),
                'netRevenue' => centsToDecimal($revenue + $feeCents - $refundCents),
                'warrantiesRegistered' => (int) $warrantyRegistered,
                'warrantiesExpiringWithin30Days' => (int) $expiring->fetchColumn(),
                'claimsOpened' => (int) $fetch('SELECT COUNT(*) AS n FROM claims WHERE created_at >= :s AND created_at < :e')[0]['n'],
                'repairsCompleted' => (int) $fetch("SELECT COUNT(*) AS n FROM repairs WHERE status = 'completed' AND completed_at >= :s AND completed_at < :e")[0]['n'],
                'replacementsCompleted' => (int) $fetch("SELECT COUNT(*) AS n FROM replacements WHERE status = 'finalized' AND finalized_at >= :s AND finalized_at < :e")[0]['n'],
                'customers' => (int) $customers['total'],
                'customersWithOnlineAccount' => (int) $customers['with_account'],
                'newSelfRegistrations' => (int) $selfRegistered,
            ],
            'byChannel' => $byChannel,
            'byBrand' => $byBrand,
            'byCategory' => $byCategory,
            'bestSellers' => $best,
            'daily' => array_values($daily),
            'stock' => [
                'byStatus' => $stockCounts,
                'lowStock' => array_map(static fn (array $r): array => [
                    'product' => $r['name'] ?? trim($r['brand'] . ' ' . $r['model']),
                    'variant' => variantLabel($r['ram_gb'] === null ? null : (int) $r['ram_gb'], $r['storage_gb'] === null ? null : (int) $r['storage_gb'], (string) $r['item_condition'], $r['processor']),
                    'available' => (int) $r['available'],
                    'threshold' => (int) $r['low_stock_threshold'],
                ], $lowStock),
            ],
        ];
    }
}
