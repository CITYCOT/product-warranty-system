<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/schema.php';
require_once __DIR__ . '/../middleware/roles.php';

final class ProductController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function index(): never
    {
        requireRole('customer', 'staff', 'manager', 'administrator');
        $pagination = paginationParams();
        $search = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
        $where = '';
        $params = [];
        if ($search !== '') {
            $where = ' WHERE sku LIKE :sku_q OR brand LIKE :brand_q OR model LIKE :model_q OR category LIKE :category_q';
            $query = '%' . $search . '%';
            $params['sku_q'] = $query;
            $params['brand_q'] = $query;
            $params['model_q'] = $query;
            $params['category_q'] = $query;
        }
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM products' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $statement = $this->pdo->prepare(
            'SELECT id, sku, brand, model, category, description,
                    created_at AS createdAt, updated_at AS updatedAt
             FROM products' . $where . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $pagination['limit'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();
        sendSuccess(200, withProductImages($this->pdo, $statement->fetchAll(), 'id'), paginationMeta($pagination, $total));
    }

    public function create(): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        $data = $this->validateProduct($input, true);
        $id = runTransaction($this->pdo, function () use ($data, $actor): int {
            $statement = $this->pdo->prepare(
                'INSERT INTO products (sku, brand, model, category, description)
                 VALUES (:sku, :brand, :model, :category, :description)'
            );
            $statement->execute($data);
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $actor['id'], 'product.created', 'product', $id);
            return $id;
        });
        $this->show($id, 201);
    }

    public function show(int $productId, int $status = 200): never
    {
        requireRole('customer', 'staff', 'manager', 'administrator');
        $statement = $this->pdo->prepare(
            'SELECT id, sku, brand, model, category, description,
                    created_at AS createdAt, updated_at AS updatedAt
             FROM products WHERE id = :id'
        );
        $statement->execute(['id' => $productId]);
        $product = $statement->fetch();
        if (!$product) {
            apiError(404, 'NOT_FOUND', 'The requested product was not found.');
        }
        sendSuccess($status, withProductImages($this->pdo, [$product], 'id')[0]);
    }

    public function update(int $productId, bool $replace = false): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        $allowed = ['sku', 'brand', 'model', 'category', 'description'];
        if (array_diff(array_keys($input), $allowed) !== [] || $input === []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide supported product fields only.']]);
        }
        if ($replace && array_diff($allowed, array_keys($input)) !== []) {
            validateFields([['field' => 'body', 'code' => 'REQUIRED_FIELDS', 'message' => 'PUT requires sku, brand, model, category, and description fields.']]);
        }
        $data = [];
        foreach (['sku' => 64, 'brand' => 100, 'model' => 120, 'category' => 80] as $field => $max) {
            if (array_key_exists($field, $input)) {
                $data[$field] = requiredString($input, $field, $max, $field);
            }
        }
        if (array_key_exists('description', $input)) {
            $data['description'] = optionalString($input, 'description', 500, 'description');
        }

        runTransaction($this->pdo, function () use ($productId, $data, $actor): void {
            $linked = catalogEnabled($this->pdo);
            $exists = $this->pdo->prepare('SELECT id, brand, category' . ($linked ? ', brand_id, category_id' : '') . ' FROM products WHERE id = :id FOR UPDATE');
            $exists->execute(['id' => $productId]);
            $current = $exists->fetch();
            if (!$current) {
                apiError(404, 'NOT_FOUND', 'The requested product was not found.');
            }
            // Phase 6B: the brand and category of a catalog product follow its
            // linked brand and category, which are changed in catalog management.
            foreach (['brand' => 'brand_id', 'category' => 'category_id'] as $text => $link) {
                if ($linked && ($current[$link] ?? null) !== null && array_key_exists($text, $data) && $data[$text] !== $current[$text]) {
                    apiError(409, 'CATALOG_MANAGED', 'This product is managed in the store catalog. Change its brand and category there.', [
                        ['field' => $text, 'code' => 'CATALOG_MANAGED', 'message' => 'Edit this field in catalog management.'],
                    ]);
                }
            }
            $assignments = [];
            foreach (array_keys($data) as $column) {
                $assignments[] = $column . ' = :' . $column;
            }
            $statement = $this->pdo->prepare(
                'UPDATE products SET ' . implode(', ', $assignments) . ' WHERE id = :id'
            );
            $statement->execute($data + ['id' => $productId]);
            writeAudit($this->pdo, (int) $actor['id'], 'product.updated', 'product', $productId);
        });
        $this->show($productId);
    }

    private function validateProduct(array $input, bool $allRequired): array
    {
        $result = [];
        foreach (['sku' => 64, 'brand' => 100, 'model' => 120, 'category' => 80] as $field => $max) {
            if ($allRequired || array_key_exists($field, $input)) {
                $result[$field] = requiredString($input, $field, $max, $field);
            }
        }
        $result['description'] = optionalString($input, 'description', 500, 'description');
        if (array_diff(array_keys($input), ['sku', 'brand', 'model', 'category', 'description']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported product field.']]);
        }
        return $result;
    }
}