<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/statistics.php';
require_once __DIR__ . '/../helpers/schema.php';
require_once __DIR__ . '/../middleware/roles.php';

/*
 * GET /dashboard returns a summary for the signed-in role. The Lab 05 manager
 * keys (customers, products, warranties, claims, repairs) are kept for every
 * staff role so existing clients keep working. Optional from/to filter charts.
 */
final class DashboardController
{
    private const EXPIRING_DAYS = 30;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function show(): never
    {
        $user = requireRole('administrator', 'manager', 'staff', 'customer');
        $range = statisticsRange();
        $role = (string) $user['role'];
        if ($role === 'customer') {
            $this->customer((int) $user['id'], $range);
        }

        $data = ['role' => $role] + $this->operations() + [
            'expiringSoon' => expiringWarranties($this->pdo, self::EXPIRING_DAYS),
            'charts' => statisticsCharts($this->pdo, $range),
        ];
        if ($role === 'administrator') {
            $data['users'] = $this->users();
            $data['system'] = ['migrations' => schemaStatus($this->pdo)];
        }
        if ($role === 'manager' || $role === 'administrator') {
            $data['pendingApprovals'] = [
                'replacements' => $data['replacements']['pending'],
                'claims' => $data['claims']->submitted ?? 0,
            ];
        }
        if ($role === 'staff') {
            $data['workload'] = $this->staffWorkload((int) $user['id']);
        }
        sendSuccess(200, $data);
    }

    private function operations(): array
    {
        $warranties = warrantyStatusCounts($this->pdo);
        return [
            'customers' => ['total' => (int) $this->pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn()],
            'products' => [
                'catalog' => (int) $this->pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(),
                'items' => (int) $this->pdo->query('SELECT COUNT(*) FROM product_items')->fetchColumn(),
            ],
            'warranties' => $warranties,
            // Objects so empty maps encode as {} (Lab 05 contract).
            'claims' => (object) claimStatusCounts($this->pdo),
            'repairs' => (object) repairStatusCounts($this->pdo),
            'replacements' => replacementStatusCounts($this->pdo),
        ];
    }

    private function users(): array
    {
        $totals = $this->pdo->query(
            'SELECT COUNT(*) AS total, COALESCE(SUM(is_active = 1), 0) AS active, COALESCE(SUM(role_id IS NULL), 0) AS without_role FROM users'
        )->fetch();
        $byRole = array_fill_keys(['administrator', 'manager', 'staff', 'customer'], 0);
        foreach ($this->pdo->query(
            'SELECT r.name, COUNT(u.id) AS total FROM roles r LEFT JOIN users u ON u.role_id = r.id GROUP BY r.name'
        )->fetchAll() as $row) {
            $byRole[(string) $row['name']] = (int) $row['total'];
        }
        return [
            'total' => (int) $totals['total'],
            'active' => (int) $totals['active'],
            'inactive' => (int) $totals['total'] - (int) $totals['active'],
            'withoutRole' => (int) $totals['without_role'],
            'byRole' => $byRole,
        ];
    }

    private function staffWorkload(int $userId): array
    {
        $count = fn (string $sql, array $params = []): int => (function () use ($sql, $params): int {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($params);
            return (int) $statement->fetchColumn();
        })();
        return [
            'claimsAwaitingDecision' => $count("SELECT COUNT(*) FROM claims WHERE status = 'submitted'"),
            'approvedClaimsWithoutService' => $count(
                "SELECT COUNT(*) FROM claims cl WHERE cl.status = 'approved'
                 AND NOT EXISTS (SELECT 1 FROM repairs rp WHERE rp.claim_id = cl.id)
                 AND NOT EXISTS (SELECT 1 FROM replacements r WHERE r.claim_id = cl.id)"
            ),
            'openRepairs' => $count("SELECT COUNT(*) FROM repairs WHERE status IN ('requested', 'in_progress')"),
            'replacementsAwaitingManager' => $count("SELECT COUNT(*) FROM replacements WHERE status = 'pending'"),
            'replacementsReadyToFinalize' => $count("SELECT COUNT(*) FROM replacements WHERE status = 'approved'"),
            'registeredByMe' => [
                // created_at is UTC; "today" is the business day (BUSINESS_TIMEZONE).
                'warrantiesToday' => $count('SELECT COUNT(*) FROM warranties WHERE registered_by = :id AND created_at >= :since', ['id' => $userId, 'since' => businessDayStartUtc(businessToday())]),
                'warrantiesLast30Days' => $count('SELECT COUNT(*) FROM warranties WHERE registered_by = :id AND created_at >= :since', ['id' => $userId, 'since' => businessDayStartUtc(addCalendarDays(businessToday(), -30))]),
                'claimsSubmitted' => $count('SELECT COUNT(*) FROM claims WHERE submitted_by = :id', ['id' => $userId]),
                'repairsOpened' => $count('SELECT COUNT(*) FROM repairs WHERE created_by = :id', ['id' => $userId]),
            ],
        ];
    }

    private function customer(int $userId, array $range): never
    {
        $customerId = customerProfileId($this->pdo, $userId);
        if ($customerId === null) {
            // A customer account without a customer record has no records to show.
            sendSuccess(200, ['role' => 'customer', 'customerId' => null, 'linked' => false]);
        }
        $expiring = expiringWarranties($this->pdo, self::EXPIRING_DAYS, $customerId, 5);
        if (isset($expiring['items'])) {
            $expiring['items'] = withProductImages($this->pdo, $expiring['items']);
        }
        sendSuccess(200, [
            'role' => 'customer',
            'customerId' => $customerId,
            'linked' => true,
            'warranties' => warrantyStatusCounts($this->pdo, $customerId),
            'expiringSoon' => $expiring,
            'claims' => (object) claimStatusCounts($this->pdo, $customerId),
            'repairs' => (object) repairStatusCounts($this->pdo, $customerId),
            'replacements' => replacementStatusCounts($this->pdo, $customerId),
            'charts' => statisticsCharts($this->pdo, $range, $customerId),
        ]);
    }
}
