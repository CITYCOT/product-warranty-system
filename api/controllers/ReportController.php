<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/roles.php';

final class ReportController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function warranties(): never
    {
        requireRole('staff', 'manager', 'administrator');
        $category = $_GET['category'] ?? null;
        if (!is_string($category) || !in_array($category, ['active', 'expired', 'revoked', 'claim-related'], true)) {
            validateFields([['field' => 'category', 'code' => 'INVALID_VALUE', 'message' => 'Use active, expired, revoked, or claim-related.']]);
        }
        $pagination = paginationParams();
        $filters = [];
        $params = [];
        if (in_array($category, ['active', 'expired', 'revoked'], true)) {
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
        $claimJoin = $category === 'claim-related'
            ? ' JOIN claims cl ON cl.warranty_id = w.id'
            : '';
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM warranties w' . $claimJoin . $where);
        foreach ($params as $key => $value) {
            $count->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $count->execute();
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT w.id, w.customer_id AS customerId, c.full_name AS customerName,
                    p.sku, p.brand, p.model, pi.serial_number AS serialNumber, pi.imei,
                    w.coverage_start AS coverageStart, w.expires_on AS expiresOn,
                    w.revoked_at AS revokedAt' .
            ($category === 'claim-related' ? ', cl.id AS claimId, cl.status AS claimStatus' : '') .
            ' FROM warranties w
              JOIN customers c ON c.id = w.customer_id
              JOIN product_items pi ON pi.id = w.product_item_id
              JOIN products p ON p.id = pi.product_id' .
            $claimJoin . $where . ' ORDER BY w.id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();
        $rows = array_map(static function (array $row): array {
            $row['status'] = warrantyStatus($row['expiresOn'], $row['revokedAt']);
            unset($row['revokedAt']);
            return $row;
        }, $statement->fetchAll());
        sendSuccess(200, $rows, paginationMeta($pagination, $total));
    }
}