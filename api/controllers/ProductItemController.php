<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/roles.php';

final class ProductItemController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $productId): never
    {
        $actor = requireRole('staff', 'manager', 'administrator');
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['serialNumber', 'imei']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Only serialNumber and imei are accepted.']]);
        }
        $serial = requireIdentifier($input['serialNumber'] ?? null, 'serialNumber', 100);
        $imei = requireIdentifier($input['imei'] ?? null, 'imei', 15);
        if ($serial === null && $imei === null) {
            validateFields([['field' => 'identifier', 'code' => 'REQUIRED', 'message' => 'Provide a serial number, an IMEI, or both.']]);
        }
        if ($imei !== null && preg_match('/^[0-9]{15}$/D', $imei) !== 1) {
            validateFields([['field' => 'imei', 'code' => 'INVALID_FORMAT', 'message' => 'IMEI must contain exactly 15 digits.']]);
        }

        $product = $this->pdo->prepare('SELECT id FROM products WHERE id = :id');
        $product->execute(['id' => $productId]);
        if (!$product->fetchColumn()) {
            apiError(404, 'NOT_FOUND', 'The requested product was not found.');
        }

        $checks = [];
        $params = [];
        if ($serial !== null) {
            $checks[] = 'serial_number = :serial';
            $params['serial'] = $serial;
        }
        if ($imei !== null) {
            $checks[] = 'imei = :imei';
            $params['imei'] = $imei;
        }
        $duplicate = $this->pdo->prepare(
            'SELECT id FROM product_items WHERE ' . implode(' OR ', $checks) . ' LIMIT 1'
        );
        $duplicate->execute($params);
        if ($duplicate->fetchColumn()) {
            apiError(409, 'DUPLICATE_IDENTIFIER', 'The serial number or IMEI is already registered.');
        }

        $id = runTransaction($this->pdo, function () use ($productId, $serial, $imei, $actor): int {
            $statement = $this->pdo->prepare(
                'INSERT INTO product_items (product_id, serial_number, imei)
                 VALUES (:product_id, :serial, :imei)'
            );
            $statement->execute([
                'product_id' => $productId,
                'serial' => $serial,
                'imei' => $imei,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $actor['id'], 'product_item.created', 'product_item', $id);
            return $id;
        });

        sendSuccess(201, [
            'id' => $id,
            'productId' => $productId,
            'serialNumber' => $serial,
            'imei' => $imei,
        ]);
    }
}