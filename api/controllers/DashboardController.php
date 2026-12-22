<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../middleware/roles.php';

final class DashboardController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function show(): never
    {
        requireRole('manager', 'administrator');
        $customers = (int) $this->pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
        $products = (int) $this->pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
        $items = (int) $this->pdo->query('SELECT COUNT(*) FROM product_items')->fetchColumn();
        $warrantyStatement = $this->pdo->query(
            'SELECT
               SUM(CASE WHEN revoked_at IS NOT NULL THEN 1 ELSE 0 END) AS revoked,
               SUM(CASE WHEN revoked_at IS NULL AND expires_on ' .
               (WARRANTY_DATE_BOUNDARY === 'inclusive' ? '>=' : '>') . ' UTC_DATE() THEN 1 ELSE 0 END) AS active,
               SUM(CASE WHEN revoked_at IS NULL AND expires_on ' .
               (WARRANTY_DATE_BOUNDARY === 'inclusive' ? '<' : '<=') . ' UTC_DATE() THEN 1 ELSE 0 END) AS expired
             FROM warranties'
        );
        $warranties = $warrantyStatement->fetch() ?: [];
        $claimRows = $this->pdo->query('SELECT status, COUNT(*) AS total FROM claims GROUP BY status')->fetchAll();
        $repairRows = $this->pdo->query('SELECT status, COUNT(*) AS total FROM repairs GROUP BY status')->fetchAll();
        $claims = [];
        foreach ($claimRows as $row) {
            $claims[$row['status']] = (int) $row['total'];
        }
        $repairs = [];
        foreach ($repairRows as $row) {
            $repairs[$row['status']] = (int) $row['total'];
        }
        sendSuccess(200, [
            'customers' => ['total' => $customers],
            'products' => ['catalog' => $products, 'items' => $items],
            'warranties' => [
                'total' => array_sum(array_map('intval', array_values($warranties))),
                'active' => (int) ($warranties['active'] ?? 0),
                'expired' => (int) ($warranties['expired'] ?? 0),
                'revoked' => (int) ($warranties['revoked'] ?? 0),
            ],
            'claims' => $claims,
            'repairs' => $repairs,
        ]);
    }
}