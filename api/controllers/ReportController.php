<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/statistics.php';
require_once __DIR__ . '/../middleware/roles.php';

/* Management reports: managers and administrators (staff have no report access). */
final class ReportController
{
    private const CATEGORIES = ['active', 'expired', 'revoked', 'transferred', 'claim-related'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function warranties(): never
    {
        requireRole('manager', 'administrator');
        $category = $_GET['category'] ?? null;
        if (!is_string($category) || !in_array($category, self::CATEGORIES, true)) {
            validateFields([['field' => 'category', 'code' => 'INVALID_VALUE', 'message' => 'Use active, expired, revoked, transferred, or claim-related.']]);
        }
        $pagination = paginationParams();
        $filters = [];
        $params = [];
        if ($category !== 'claim-related') {
            $filters[] = warrantyStatusSql('w', $category);
        } else {
            $filters[] = 'EXISTS (SELECT 1 FROM claims cl WHERE cl.warranty_id = w.id)';
        }
        if (isset($_GET['from'])) {
            $filters[] = 'w.coverage_start >= :date_from';
            $params['date_from'] = validDate($_GET['from'], 'from');
        }
        if (isset($_GET['to'])) {
            $filters[] = 'w.coverage_start <= :date_to';
            $params['date_to'] = validDate($_GET['to'], 'to');
        }
        if (isset($params['date_from'], $params['date_to']) && $params['date_from'] > $params['date_to']) {
            validateFields([['field' => 'dateRange', 'code' => 'INVALID_RANGE', 'message' => 'from must not be after to.']]);
        }
        $where = ' WHERE ' . implode(' AND ', $filters);
        $claimJoin = $category === 'claim-related' ? ' JOIN claims cl ON cl.warranty_id = w.id' : '';
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*) FROM warranties w' . $claimJoin . $where,
            'SELECT w.id, w.customer_id AS customerId, c.full_name AS customerName,
                    p.sku, p.brand, p.model, pi.serial_number AS serialNumber, pi.imei,
                    w.coverage_start AS coverageStart, w.expires_on AS expiresOn,
                    w.revoked_at AS revokedAt, ' . warrantyTransferredAtSql('w') . ' AS transferredAt' .
            ($category === 'claim-related' ? ', cl.id AS claimId, cl.status AS claimStatus' : '') .
            ' FROM warranties w
              JOIN customers c ON c.id = w.customer_id
              JOIN product_items pi ON pi.id = w.product_item_id
              JOIN products p ON p.id = pi.product_id' .
            $claimJoin . $where . ' ORDER BY w.id DESC',
            $params,
            $pagination
        );
        $rows = array_map(static function (array $row): array {
            $row['status'] = warrantyStatus($row['expiresOn'], $row['revokedAt'], $row['transferredAt']);
            unset($row['revokedAt'], $row['transferredAt']);
            return $row;
        }, $rows);
        sendSuccess(200, $rows, paginationMeta($pagination, $total));
    }

    /**
     * GET /reports/summary?from&to: record counts created in the range (default:
     * the last 12 months), status distributions and monthly registrations.
     */
    public function summary(): never
    {
        requireRole('manager', 'administrator');
        $range = statisticsRange();
        $range['filtered'] = true; // a summary always reports the selected range
        sendSuccess(200, [
            'range' => ['from' => $range['from'], 'to' => $range['to']],
            'warranties' => warrantyStatusCounts($this->pdo, null, $range),
            'claims' => claimStatusCounts($this->pdo, null, $range),
            'repairs' => repairStatusCounts($this->pdo, null, $range),
            'replacements' => replacementStatusCounts($this->pdo, null, $range),
            'monthlyRegistrations' => monthlyRegistrations($this->pdo, $range),
            'notes' => [
                'Counts include records created between from and to (inclusive).',
                'Warranty status is evaluated today, not on the date the warranty was created.',
            ],
        ]);
    }
}
