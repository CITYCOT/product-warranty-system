<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/schema.php';
require_once __DIR__ . '/../helpers/catalog.php';
require_once __DIR__ . '/../middleware/roles.php';

/*
 * Catalog management (Lab 06 Phase 6B): brands, categories, catalog details of
 * products, publication, featured flags, variants and prices.
 *
 * Permissions (docs/ROLE_PERMISSIONS.md, Phase 6B):
 *   read         staff, manager, administrator (staff need prices and stock to sell)
 *   change       manager and administrator (the administrator manages the
 *                catalog, prices and settings; this is not an operational
 *                action, so Decision 1 still holds for warranties and service)
 *   customers    no access (the public storefront is Phase 6C)
 * Products are archived, never deleted: warranties and inventory history refer
 * to them. Every change is written to audit_logs; price changes record the old
 * and new prices.
 */
final class CatalogController
{
    private const READ_ROLES = ['staff', 'manager', 'administrator'];
    private const WRITE_ROLES = ['manager', 'administrator'];
    private const PRODUCT_FIELDS = [
        'sku', 'brandId', 'categoryId', 'model', 'name', 'slug', 'descriptionEn', 'descriptionSo',
        'specifications', 'releaseYear', 'warrantyDays', 'warrantySummaryEn', 'warrantySummarySo', 'isFeatured',
    ];
    private const VARIANT_FIELDS = [
        'sku', 'condition', 'ramGb', 'storageGb', 'processor', 'listPrice', 'salePrice',
        'priceIsDemo', 'warrantyDays', 'lowStockThreshold', 'isActive',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /* ------------------------------------------------------------ reference */

    /** GET /catalog-admin/categories */
    public function categories(): never
    {
        requireRole(...self::READ_ROLES);
        requireCatalogSchema($this->pdo);
        $rows = $this->pdo->query(
            'SELECT c.id, c.slug, c.name_en, c.name_so, c.sort_order, c.is_active,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
             FROM catalog_categories c ORDER BY c.sort_order, c.id'
        )->fetchAll();
        sendSuccess(200, array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'slug' => $row['slug'],
            'nameEn' => $row['name_en'],
            'nameSo' => $row['name_so'],
            'isActive' => (int) $row['is_active'] === 1,
            'productCount' => (int) $row['product_count'],
        ], $rows));
    }

    /** GET /catalog-admin/brands */
    public function brands(): never
    {
        requireRole(...self::READ_ROLES);
        requireCatalogSchema($this->pdo);
        $rows = $this->pdo->query(
            'SELECT b.id, b.name, b.slug, b.is_active,
                    (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id) AS product_count
             FROM brands b ORDER BY b.name'
        )->fetchAll();
        sendSuccess(200, array_map([$this, 'presentBrand'], $rows));
    }

    /** POST /catalog-admin/brands */
    public function createBrand(): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        $this->rejectUnknown($input, ['name', 'slug']);
        $name = requiredString($input, 'name', 100, 'Brand name');
        $slug = $this->slugInput($input, $name, 100);
        $id = runTransaction($this->pdo, function () use ($name, $slug, $actor): int {
            $this->assertBrandUnique($name, $slug, null);
            $this->pdo->prepare('INSERT INTO brands (name, slug) VALUES (:name, :slug)')->execute(['name' => $name, 'slug' => $slug]);
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $actor['id'], 'catalog.brand_created', 'brand', $id, ['name' => $name]);
            return $id;
        });
        sendSuccess(201, $this->brandById($id));
    }

    /** PATCH /catalog-admin/brands/{id} */
    public function updateBrand(int $brandId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        $this->rejectUnknown($input, ['name', 'slug', 'isActive']);
        if ($input === []) {
            validateFields([['field' => 'body', 'code' => 'REQUIRED_FIELDS', 'message' => 'Provide name, slug or isActive.']]);
        }
        runTransaction($this->pdo, function () use ($brandId, $input, $actor): void {
            $lock = $this->pdo->prepare('SELECT id, name, slug FROM brands WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $brandId]);
            $brand = $lock->fetch();
            if (!$brand) {
                apiError(404, 'NOT_FOUND', 'The requested brand was not found.');
            }
            $name = array_key_exists('name', $input) ? requiredString($input, 'name', 100, 'Brand name') : $brand['name'];
            $slug = array_key_exists('slug', $input) ? $this->slugInput($input, $name, 100) : $brand['slug'];
            $active = array_key_exists('isActive', $input) ? boolParam($input['isActive'], 'isActive') : null;
            $this->assertBrandUnique($name, $slug, $brandId);
            $this->pdo->prepare('UPDATE brands SET name = :name, slug = :slug' . ($active === null ? '' : ', is_active = :active') . ' WHERE id = :id')
                ->execute(['name' => $name, 'slug' => $slug, 'id' => $brandId] + ($active === null ? [] : ['active' => $active ? 1 : 0]));
            if ($name !== $brand['name']) {
                // Keep the brand text that warranty and report screens show in step.
                $this->pdo->prepare('UPDATE products SET brand = :name WHERE brand_id = :id')->execute(['name' => $name, 'id' => $brandId]);
            }
            writeAudit($this->pdo, (int) $actor['id'], 'catalog.brand_updated', 'brand', $brandId, ['fields' => array_keys($input)]);
        });
        sendSuccess(200, $this->brandById($brandId));
    }

    /* ------------------------------------------------------------- products */

    /** GET /catalog-admin/products */
    public function index(): never
    {
        $user = requireRole(...self::READ_ROLES);
        requireCatalogSchema($this->pdo);
        $pagination = paginationParams();
        $filters = [];
        $params = [];
        $search = searchTerm();
        if ($search !== null) {
            $filters[] = '(p.sku LIKE :q_sku OR p.brand LIKE :q_brand OR p.model LIKE :q_model OR p.name LIKE :q_name
                           OR EXISTS (SELECT 1 FROM product_variants qv WHERE qv.product_id = p.id AND qv.sku LIKE :q_variant))';
            foreach (['q_sku', 'q_brand', 'q_model', 'q_name', 'q_variant'] as $key) {
                $params[$key] = likePattern($search);
            }
        }
        foreach (['brandId' => 'p.brand_id', 'categoryId' => 'p.category_id'] as $param => $column) {
            if (isset($_GET[$param]) && $_GET[$param] !== '') {
                $filters[] = $column . ' = :' . $param;
                $params[$param] = positiveInt($_GET[$param], $param);
            }
        }
        $status = enumFilter('status', ['published', 'draft', 'archived', 'all']) ?? 'active';
        $filters[] = match ($status) {
            'published' => 'p.is_published = 1',
            'draft' => 'p.is_published = 0 AND p.archived_at IS NULL',
            'archived' => 'p.archived_at IS NOT NULL',
            'all' => '1 = 1',
            default => 'p.archived_at IS NULL',
        };
        $featured = enumFilter('featured', ['true', 'false']);
        if ($featured !== null) {
            $filters[] = 'p.is_featured = ' . ($featured === 'true' ? '1' : '0');
        }
        $condition = enumFilter('condition', CATALOG_CONDITIONS);
        if ($condition !== null) {
            $filters[] = 'EXISTS (SELECT 1 FROM product_variants cv WHERE cv.product_id = p.id AND cv.is_active = 1 AND cv.item_condition = :condition)';
            $params['condition'] = $condition;
        }
        // Same rules as presentProduct(): "low" = a variant with units is at or
        // below its own low-stock level; "partial" = units available while at
        // least one active variant is sold out.
        $stock = enumFilter('stock', ['available', 'low', 'partial', 'out']);
        if ($stock === 'available') {
            $filters[] = 'IFNULL(st.available, 0) > 0';
        } elseif ($stock === 'low') {
            $filters[] = 'IFNULL(st.available, 0) > 0 AND IFNULL(st.low_variants, 0) > 0';
        } elseif ($stock === 'partial') {
            $filters[] = 'IFNULL(st.available, 0) > 0 AND IFNULL(st.empty_variants, 0) > 0';
        } elseif ($stock === 'out') {
            $filters[] = 'IFNULL(st.available, 0) = 0';
        }
        $sort = enumFilter('sort', ['updated', 'name', 'stock', 'price']) ?? 'updated';
        $order = match ($sort) {
            'name' => 'COALESCE(p.name, CONCAT(p.brand, \' \', p.model)) ASC, p.id ASC',
            'stock' => 'IFNULL(st.available, 0) ASC, p.id DESC',
            'price' => 'st.price_from IS NULL, st.price_from ASC, p.id DESC',
            default => 'p.updated_at DESC, p.id DESC',
        };
        $where = ' WHERE ' . implode(' AND ', $filters);
        $from = ' FROM products p
                  LEFT JOIN catalog_categories c ON c.id = p.category_id
                  LEFT JOIN (' . $this->stockSummarySql() . ') st ON st.product_id = p.id';
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*)' . $from . $where,
            'SELECT ' . $this->productColumns() . $from . $where . ' ORDER BY ' . $order,
            $params,
            $pagination
        );
        $images = $this->primaryImages(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $data = array_map(fn (array $row): array => $this->presentProduct($row, $images[(int) $row['id']] ?? null), $rows);
        sendSuccess(200, $data, paginationMeta($pagination, $total) + ['canEdit' => in_array($user['role'], self::WRITE_ROLES, true)]);
    }

    /** GET /catalog-admin/products/{id} */
    public function show(int $productId, int $status = 200): never
    {
        $user = requireRole(...self::READ_ROLES);
        requireCatalogSchema($this->pdo);
        sendSuccess($status, $this->productDetail($productId, $user));
    }

    /** POST /catalog-admin/products */
    public function create(): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        $this->rejectUnknown($input, self::PRODUCT_FIELDS);
        foreach (['sku', 'brandId', 'categoryId', 'model'] as $required) {
            if (!array_key_exists($required, $input)) {
                validateFields([['field' => $required, 'code' => 'REQUIRED', 'message' => $required . ' is required.']]);
            }
        }
        $data = $this->productInput($input, true);
        $id = runTransaction($this->pdo, function () use ($data, $actor): int {
            $brand = $this->lockReference('brands', 'name', (int) $data['brand_id'], 'brandId', 'brand');
            $category = $this->lockReference('catalog_categories', 'name_en', (int) $data['category_id'], 'categoryId', 'category');
            $data['brand'] = $brand;
            $data['category'] = $category;
            $data['name'] ??= $brand . ' ' . $data['model'];
            $data['slug'] = $this->uniqueSlug($data['slug'] ?? null, (string) $data['name'], null);
            $this->assertSkuFree((string) $data['sku'], null);
            $columns = array_keys($data);
            $statement = $this->pdo->prepare(
                'INSERT INTO products (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')'
            );
            $statement->execute($data);
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $actor['id'], 'catalog.product_created', 'product', $id, ['sku' => $data['sku']]);
            return $id;
        });
        $this->show($id, 201);
    }

    /** PATCH /catalog-admin/products/{id} */
    public function update(int $productId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        $this->rejectUnknown($input, self::PRODUCT_FIELDS);
        if ($input === []) {
            validateFields([['field' => 'body', 'code' => 'REQUIRED_FIELDS', 'message' => 'Provide at least one product field.']]);
        }
        $data = $this->productInput($input, false);
        runTransaction($this->pdo, function () use ($productId, $data, $actor, $input): void {
            $current = $this->lockProduct($productId);
            if (array_key_exists('brand_id', $data)) {
                $data['brand'] = $this->lockReference('brands', 'name', (int) $data['brand_id'], 'brandId', 'brand');
            }
            if (array_key_exists('category_id', $data)) {
                $data['category'] = $this->lockReference('catalog_categories', 'name_en', (int) $data['category_id'], 'categoryId', 'category');
            }
            if (array_key_exists('sku', $data)) {
                $this->assertSkuFree((string) $data['sku'], $productId);
            }
            if (array_key_exists('name', $data) && $data['name'] === null) {
                // Clearing the display name falls back to "brand model".
                $data['name'] = ($data['brand'] ?? $current['brand']) . ' ' . ($data['model'] ?? $current['model']);
            }
            if (array_key_exists('slug', $data)) {
                $data['slug'] = $this->uniqueSlug($data['slug'], (string) ($data['name'] ?? $current['name'] ?? ($current['brand'] . ' ' . $current['model'])), $productId);
            } elseif ($current['slug'] === null) {
                $data['slug'] = $this->uniqueSlug(null, (string) ($data['name'] ?? $current['name'] ?? ($current['brand'] . ' ' . $current['model'])), $productId);
            }
            if ($current['name'] === null && !array_key_exists('name', $data)) {
                $data['name'] = ($data['brand'] ?? $current['brand']) . ' ' . ($data['model'] ?? $current['model']);
            }
            if ((int) $current['is_published'] === 1 && array_key_exists('description_en', $data) && $data['description_en'] === null) {
                apiError(409, 'PUBLISHED_PRODUCT_INCOMPLETE', 'A published product needs an English description. Unpublish it first to clear the description.');
            }
            if ($data === []) {
                return;
            }
            $assignments = array_map(static fn (string $column): string => $column . ' = :' . $column, array_keys($data));
            $this->pdo->prepare('UPDATE products SET ' . implode(', ', $assignments) . ' WHERE id = :id')->execute($data + ['id' => $productId]);
            writeAudit($this->pdo, (int) $actor['id'], 'catalog.product_updated', 'product', $productId, ['fields' => array_keys($input)]);
        });
        $this->show($productId);
    }

    /** POST /catalog-admin/products/{id}/(publish|unpublish|archive|restore) */
    public function changeState(int $productId, string $action): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        runTransaction($this->pdo, function () use ($productId, $action, $actor): void {
            $product = $this->lockProduct($productId);
            $archived = $product['archived_at'] !== null;
            if ($action === 'publish') {
                $missing = [];
                if ($archived) {
                    apiError(409, 'PRODUCT_ARCHIVED', 'Restore the product before publishing it.');
                }
                if ($product['brand_id'] === null) {
                    $missing[] = ['field' => 'brandId', 'code' => 'REQUIRED', 'message' => 'Choose a brand.'];
                }
                if ($product['category_id'] === null) {
                    $missing[] = ['field' => 'categoryId', 'code' => 'REQUIRED', 'message' => 'Choose a category.'];
                }
                if ($product['name'] === null || $product['slug'] === null) {
                    $missing[] = ['field' => 'name', 'code' => 'REQUIRED', 'message' => 'Save the product name and web address first.'];
                }
                if (trim((string) $product['description_en']) === '') {
                    $missing[] = ['field' => 'descriptionEn', 'code' => 'REQUIRED', 'message' => 'Add an English description.'];
                }
                $variants = $this->pdo->prepare('SELECT COUNT(*) FROM product_variants WHERE product_id = :id AND is_active = 1');
                $variants->execute(['id' => $productId]);
                if ((int) $variants->fetchColumn() === 0) {
                    $missing[] = ['field' => 'variants', 'code' => 'REQUIRED', 'message' => 'Add at least one active variant with a price.'];
                }
                if ($missing !== []) {
                    apiError(409, 'PRODUCT_INCOMPLETE', 'Complete the product before publishing it.', $missing);
                }
                $sql = 'UPDATE products SET is_published = 1, published_at = UTC_TIMESTAMP() WHERE id = :id';
            } elseif ($action === 'unpublish') {
                $sql = 'UPDATE products SET is_published = 0 WHERE id = :id';
            } elseif ($action === 'archive') {
                if ($archived) {
                    apiError(409, 'PRODUCT_ARCHIVED', 'The product is already archived.');
                }
                $sql = 'UPDATE products SET is_published = 0, is_featured = 0, archived_at = UTC_TIMESTAMP() WHERE id = :id';
            } else {
                if (!$archived) {
                    apiError(409, 'PRODUCT_NOT_ARCHIVED', 'The product is not archived.');
                }
                $sql = 'UPDATE products SET archived_at = NULL WHERE id = :id';
            }
            $this->pdo->prepare($sql)->execute(['id' => $productId]);
            $actions = ['publish' => 'published', 'unpublish' => 'unpublished', 'archive' => 'archived', 'restore' => 'restored'];
            writeAudit($this->pdo, (int) $actor['id'], 'catalog.product_' . $actions[$action], 'product', $productId);
        });
        $this->show($productId);
    }

    /* ------------------------------------------------------------- variants */

    /** POST /catalog-admin/products/{id}/variants */
    public function createVariant(int $productId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        $this->rejectUnknown($input, self::VARIANT_FIELDS);
        foreach (['sku', 'listPrice'] as $required) {
            if (!array_key_exists($required, $input)) {
                validateFields([['field' => $required, 'code' => 'REQUIRED', 'message' => $required . ' is required.']]);
            }
        }
        $data = $this->variantInput($input, true);
        assertValidSalePrice((int) $data['list_cents'], $data['sale_cents']);
        $id = runTransaction($this->pdo, function () use ($productId, $data, $actor): int {
            $product = $this->lockProduct($productId);
            if ($product['archived_at'] !== null) {
                apiError(409, 'PRODUCT_ARCHIVED', 'Restore the product before adding variants.');
            }
            $this->assertVariantSkuFree((string) $data['sku'], null);
            $row = $this->variantRow($data);
            $row['product_id'] = $productId;
            $columns = array_keys($row);
            $this->pdo->prepare('INSERT INTO product_variants (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($row);
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $actor['id'], 'catalog.variant_created', 'product_variant', $id, [
                'productId' => $productId,
                'listPrice' => centsToDecimal((int) $data['list_cents']),
                'salePrice' => centsToDecimal($data['sale_cents']),
            ]);
            return $id;
        });
        sendSuccess(201, $this->variantById($id));
    }

    /** PATCH /catalog-admin/variants/{id} */
    public function updateVariant(int $variantId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        $this->rejectUnknown($input, self::VARIANT_FIELDS);
        if ($input === []) {
            validateFields([['field' => 'body', 'code' => 'REQUIRED_FIELDS', 'message' => 'Provide at least one variant field.']]);
        }
        $data = $this->variantInput($input, false);
        runTransaction($this->pdo, function () use ($variantId, $data, $actor, $input): void {
            $lock = $this->pdo->prepare('SELECT * FROM product_variants WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $variantId]);
            $variant = $lock->fetch();
            if (!$variant) {
                apiError(404, 'NOT_FOUND', 'The requested variant was not found.');
            }
            $product = $this->lockProduct((int) $variant['product_id']);
            $listCents = array_key_exists('list_cents', $data) ? (int) $data['list_cents'] : (int) decimalToCents($variant['list_price']);
            $saleCents = array_key_exists('sale_cents', $data) ? $data['sale_cents'] : decimalToCents($variant['sale_price']);
            assertValidSalePrice($listCents, $saleCents);
            if (array_key_exists('sku', $data)) {
                $this->assertVariantSkuFree((string) $data['sku'], $variantId);
            }
            if (array_key_exists('is_active', $data) && (int) $data['is_active'] === 0 && (int) $variant['is_active'] === 1 && (int) $product['is_published'] === 1) {
                $others = $this->pdo->prepare('SELECT COUNT(*) FROM product_variants WHERE product_id = :product AND is_active = 1 AND id <> :id');
                $others->execute(['product' => $variant['product_id'], 'id' => $variantId]);
                if ((int) $others->fetchColumn() === 0) {
                    apiError(409, 'LAST_ACTIVE_VARIANT', 'This is the only active variant of a published product. Unpublish the product first.');
                }
            }
            $row = $this->variantRow($data);
            if ($row !== []) {
                $assignments = array_map(static fn (string $column): string => $column . ' = :' . $column, array_keys($row));
                $this->pdo->prepare('UPDATE product_variants SET ' . implode(', ', $assignments) . ' WHERE id = :id')->execute($row + ['id' => $variantId]);
            }
            $details = ['fields' => array_keys($input)];
            $oldList = decimalToCents($variant['list_price']);
            $oldSale = decimalToCents($variant['sale_price']);
            if ($listCents !== $oldList || $saleCents !== $oldSale) {
                $details['price'] = [
                    'listPrice' => ['from' => centsToDecimal($oldList), 'to' => centsToDecimal($listCents)],
                    'salePrice' => ['from' => centsToDecimal($oldSale), 'to' => centsToDecimal($saleCents)],
                ];
                writeAudit($this->pdo, (int) $actor['id'], 'catalog.variant_price_changed', 'product_variant', $variantId, $details);
            } else {
                writeAudit($this->pdo, (int) $actor['id'], 'catalog.variant_updated', 'product_variant', $variantId, $details);
            }
        });
        sendSuccess(200, $this->variantById($variantId));
    }

    /* -------------------------------------------------------------- helpers */

    private function productInput(array $input, bool $creating): array
    {
        $data = [];
        if (array_key_exists('sku', $input)) {
            $data['sku'] = requiredString($input, 'sku', 64, 'SKU');
        }
        if (array_key_exists('model', $input)) {
            $data['model'] = requiredString($input, 'model', 120, 'Model');
        }
        if (array_key_exists('brandId', $input)) {
            $data['brand_id'] = positiveInt($input['brandId'], 'brandId');
        }
        if (array_key_exists('categoryId', $input)) {
            $data['category_id'] = positiveInt($input['categoryId'], 'categoryId');
        }
        if (array_key_exists('name', $input)) {
            $data['name'] = optionalString($input, 'name', 160, 'Product name');
        }
        if (array_key_exists('slug', $input)) {
            $slug = optionalString($input, 'slug', 160, 'Web address');
            if ($slug !== null && !validSlug($slug)) {
                validateFields([['field' => 'slug', 'code' => 'INVALID_SLUG', 'message' => 'Use lower-case letters, numbers and single hyphens, for example galaxy-a55.']]);
            }
            $data['slug'] = $slug;
        }
        foreach (['descriptionEn' => 'description_en', 'descriptionSo' => 'description_so'] as $field => $column) {
            if (array_key_exists($field, $input)) {
                $data[$column] = optionalString($input, $field, 5000, 'Description');
            }
        }
        foreach (['warrantySummaryEn' => 'warranty_summary_en', 'warrantySummarySo' => 'warranty_summary_so'] as $field => $column) {
            if (array_key_exists($field, $input)) {
                $data[$column] = optionalString($input, $field, 500, 'Coverage summary');
            }
        }
        if (array_key_exists('specifications', $input)) {
            $data['specifications'] = normalizeSpecifications($input['specifications']);
        }
        if (array_key_exists('releaseYear', $input)) {
            $data['release_year'] = optionalPositiveInt($input['releaseYear'], 'releaseYear', 2100);
            if ($data['release_year'] !== null && $data['release_year'] < 2000) {
                validateFields([['field' => 'releaseYear', 'code' => 'INVALID_VALUE', 'message' => 'Use a year between 2000 and 2100.']]);
            }
        }
        if (array_key_exists('warrantyDays', $input)) {
            $data['warranty_days'] = optionalPositiveInt($input['warrantyDays'], 'warrantyDays', 3650);
        }
        if (array_key_exists('isFeatured', $input)) {
            $data['is_featured'] = boolParam($input['isFeatured'], 'isFeatured') ? 1 : 0;
        }
        if ($creating && !array_key_exists('name', $data)) {
            $data['name'] = null;
        }
        return $data;
    }

    private function variantInput(array $input, bool $creating): array
    {
        $data = [];
        if (array_key_exists('sku', $input)) {
            $data['sku'] = requiredString($input, 'sku', 64, 'Variant SKU');
        }
        if (array_key_exists('condition', $input) || $creating) {
            $condition = $input['condition'] ?? 'new';
            if (!is_string($condition) || !in_array($condition, CATALOG_CONDITIONS, true)) {
                validateFields([['field' => 'condition', 'code' => 'INVALID_VALUE', 'message' => 'Use new, used or refurbished.']]);
            }
            $data['item_condition'] = $condition;
        }
        if (array_key_exists('ramGb', $input)) {
            $data['ram_gb'] = optionalPositiveInt($input['ramGb'], 'ramGb', 1024);
        }
        if (array_key_exists('storageGb', $input)) {
            $data['storage_gb'] = optionalPositiveInt($input['storageGb'], 'storageGb', 16384);
        }
        if (array_key_exists('processor', $input)) {
            $data['processor'] = optionalString($input, 'processor', 120, 'Processor');
        }
        if (array_key_exists('listPrice', $input)) {
            $data['list_cents'] = parseMoneyCents($input['listPrice'], 'listPrice');
        }
        if (array_key_exists('salePrice', $input)) {
            $data['sale_cents'] = parseMoneyCents($input['salePrice'], 'salePrice', false);
        } elseif ($creating) {
            $data['sale_cents'] = null;
        }
        if (array_key_exists('priceIsDemo', $input)) {
            $data['price_is_demo'] = boolParam($input['priceIsDemo'], 'priceIsDemo') ? 1 : 0;
        }
        if (array_key_exists('warrantyDays', $input)) {
            $data['warranty_days'] = optionalPositiveInt($input['warrantyDays'], 'warrantyDays', 3650);
        }
        if (array_key_exists('lowStockThreshold', $input)) {
            $threshold = filter_var($input['lowStockThreshold'], FILTER_VALIDATE_INT);
            if (!is_int($input['lowStockThreshold']) || $threshold === false || $threshold < 0 || $threshold > 1000) {
                validateFields([['field' => 'lowStockThreshold', 'code' => 'INVALID_VALUE', 'message' => 'Use a whole number from 0 to 1000.']]);
            }
            $data['low_stock_threshold'] = $threshold;
        }
        if (array_key_exists('isActive', $input)) {
            $data['is_active'] = boolParam($input['isActive'], 'isActive') ? 1 : 0;
        }
        return $data;
    }

    /** Maps validated variant input to columns (cents become DECIMAL strings). */
    private function variantRow(array $data): array
    {
        $row = [];
        foreach ($data as $key => $value) {
            if ($key === 'list_cents') {
                $row['list_price'] = centsToDecimal((int) $value);
            } elseif ($key === 'sale_cents') {
                $row['sale_price'] = centsToDecimal($value);
            } else {
                $row[$key] = $value;
            }
        }
        return $row;
    }

    private function rejectUnknown(array $input, array $allowed): void
    {
        $unknown = array_values(array_diff(array_keys($input), $allowed));
        if ($unknown !== []) {
            validateFields([['field' => $unknown[0], 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported field: ' . $unknown[0] . '.']]);
        }
    }

    private function slugInput(array $input, string $name, int $maxLength): string
    {
        $slug = isset($input['slug']) && is_string($input['slug']) && trim($input['slug']) !== '' ? trim($input['slug']) : catalogSlug($name, $maxLength);
        if (!validSlug($slug, $maxLength)) {
            validateFields([['field' => 'slug', 'code' => 'INVALID_SLUG', 'message' => 'Use lower-case letters, numbers and single hyphens.']]);
        }
        return $slug;
    }

    private function assertBrandUnique(string $name, string $slug, ?int $exceptId): void
    {
        $statement = $this->pdo->prepare('SELECT id FROM brands WHERE (name = :name OR slug = :slug) AND id <> :id LIMIT 1 FOR UPDATE');
        $statement->execute(['name' => $name, 'slug' => $slug, 'id' => $exceptId ?? 0]);
        if ($statement->fetchColumn() !== false) {
            apiError(409, 'BRAND_EXISTS', 'A brand with this name or web address already exists.');
        }
    }

    private function assertSkuFree(string $sku, ?int $exceptId): void
    {
        $statement = $this->pdo->prepare('SELECT id FROM products WHERE sku = :sku AND id <> :id LIMIT 1 FOR UPDATE');
        $statement->execute(['sku' => $sku, 'id' => $exceptId ?? 0]);
        if ($statement->fetchColumn() !== false) {
            apiError(409, 'SKU_IN_USE', 'Another product already uses this SKU.', [['field' => 'sku', 'code' => 'SKU_IN_USE', 'message' => 'Choose a different SKU.']]);
        }
    }

    private function assertVariantSkuFree(string $sku, ?int $exceptId): void
    {
        $statement = $this->pdo->prepare('SELECT id FROM product_variants WHERE sku = :sku AND id <> :id LIMIT 1 FOR UPDATE');
        $statement->execute(['sku' => $sku, 'id' => $exceptId ?? 0]);
        if ($statement->fetchColumn() !== false) {
            apiError(409, 'SKU_IN_USE', 'Another variant already uses this SKU.', [['field' => 'sku', 'code' => 'SKU_IN_USE', 'message' => 'Choose a different SKU.']]);
        }
    }

    /**
     * Returns $requested when it is free, or (when no slug was given) a free
     * slug made from the name: "galaxy-a55", "galaxy-a55-2", ...
     */
    private function uniqueSlug(?string $requested, string $name, ?int $exceptId): string
    {
        $check = $this->pdo->prepare('SELECT id FROM products WHERE slug = :slug AND id <> :id LIMIT 1 FOR UPDATE');
        if ($requested !== null) {
            $check->execute(['slug' => $requested, 'id' => $exceptId ?? 0]);
            if ($check->fetchColumn() !== false) {
                apiError(409, 'SLUG_IN_USE', 'Another product already uses this web address.', [['field' => 'slug', 'code' => 'SLUG_IN_USE', 'message' => 'Choose a different web address.']]);
            }
            return $requested;
        }
        $base = catalogSlug($name, 150);
        if ($base === '') {
            $base = 'product';
        }
        for ($suffix = 1; $suffix < 1000; $suffix++) {
            $candidate = $suffix === 1 ? $base : $base . '-' . $suffix;
            $check->execute(['slug' => $candidate, 'id' => $exceptId ?? 0]);
            if ($check->fetchColumn() === false) {
                return $candidate;
            }
        }
        apiError(409, 'SLUG_IN_USE', 'Choose a web address for this product.');
    }

    private function lockProduct(int $productId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM products WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $productId]);
        $product = $statement->fetch();
        if (!$product) {
            apiError(404, 'NOT_FOUND', 'The requested product was not found.');
        }
        return $product;
    }

    /** Locks a brand or category row (so it cannot be renamed meanwhile) and returns its name. */
    private function lockReference(string $table, string $nameColumn, int $id, string $field, string $label): string
    {
        $statement = $this->pdo->prepare('SELECT ' . $nameColumn . ' AS name, is_active FROM ' . $table . ' WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        if (!$row) {
            validateFields([['field' => $field, 'code' => 'NOT_FOUND', 'message' => 'The selected ' . $label . ' does not exist.']]);
        }
        if ((int) $row['is_active'] !== 1) {
            validateFields([['field' => $field, 'code' => 'INACTIVE', 'message' => 'The selected ' . $label . ' is not active.']]);
        }
        return (string) $row['name'];
    }

    private function brandById(int $brandId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT b.id, b.name, b.slug, b.is_active, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id) AS product_count
             FROM brands b WHERE b.id = :id'
        );
        $statement->execute(['id' => $brandId]);
        $row = $statement->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'The requested brand was not found.');
        }
        return $this->presentBrand($row);
    }

    private function presentBrand(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'slug' => $row['slug'],
            'isActive' => (int) $row['is_active'] === 1,
            'productCount' => (int) $row['product_count'],
        ];
    }

    /** Per product: active variants, units in stock, low and empty variants, lowest selling price. */
    private function stockSummarySql(): string
    {
        return 'SELECT v.product_id,
                       COUNT(*) AS active_variants,
                       SUM(IFNULL(s.available, 0)) AS available,
                       SUM(IFNULL(s.available, 0) = 0) AS empty_variants,
                       SUM(IFNULL(s.available, 0) > 0 AND IFNULL(s.available, 0) <= v.low_stock_threshold) AS low_variants,
                       MIN(COALESCE(v.sale_price, v.list_price)) AS price_from
                FROM product_variants v
                LEFT JOIN (SELECT variant_id, COUNT(*) AS available FROM product_items
                           WHERE stock_status = \'in_stock\' GROUP BY variant_id) s ON s.variant_id = v.id
                WHERE v.is_active = 1
                GROUP BY v.product_id';
    }

    private function productColumns(): string
    {
        return 'p.id, p.sku, p.brand, p.brand_id, p.model, p.name, p.slug, p.category, p.category_id,
                c.slug AS category_slug, c.name_en AS category_name_en, c.name_so AS category_name_so,
                p.description, p.description_en, p.description_so, p.specifications, p.release_year,
                p.warranty_days, p.warranty_summary_en, p.warranty_summary_so, p.is_published, p.published_at,
                p.is_featured, p.archived_at, p.created_at, p.updated_at,
                st.active_variants, st.available, st.empty_variants, st.low_variants, st.price_from';
    }

    private function presentProduct(array $row, ?array $primaryImage): array
    {
        $activeVariants = (int) ($row['active_variants'] ?? 0);
        $available = (int) ($row['available'] ?? 0);
        $lowVariants = (int) ($row['low_variants'] ?? 0);
        $emptyVariants = (int) ($row['empty_variants'] ?? 0);
        // Product band: out of stock when no active variant has a unit in stock;
        // low stock when a variant that has units is at or below its own
        // low-stock level; otherwise in stock. Sold-out variants next to
        // available ones are reported separately (someVariantsUnavailable), so
        // a well-stocked product is not shown as "low stock".
        $band = $activeVariants === 0 ? 'not_for_sale'
            : ($available === 0 ? 'out_of_stock' : ($lowVariants > 0 ? 'low_stock' : 'in_stock'));
        $status = $row['archived_at'] !== null ? 'archived' : ((int) $row['is_published'] === 1 ? 'published' : 'draft');
        $specifications = $row['specifications'] === null ? null : json_decode((string) $row['specifications'], true);
        return [
            'id' => (int) $row['id'],
            'sku' => $row['sku'],
            'name' => $row['name'] ?? trim($row['brand'] . ' ' . $row['model']),
            'customName' => $row['name'],
            'brand' => $row['brand'],
            'brandId' => $row['brand_id'] === null ? null : (int) $row['brand_id'],
            'model' => $row['model'],
            'category' => $row['category'],
            'categoryId' => $row['category_id'] === null ? null : (int) $row['category_id'],
            'categorySlug' => $row['category_slug'],
            'categoryNameEn' => $row['category_name_en'],
            'categoryNameSo' => $row['category_name_so'],
            'slug' => $row['slug'],
            'description' => $row['description'],
            'descriptionEn' => $row['description_en'],
            'descriptionSo' => $row['description_so'],
            'specifications' => is_array($specifications) ? $specifications : (object) [],
            'releaseYear' => $row['release_year'] === null ? null : (int) $row['release_year'],
            'warrantyDays' => $row['warranty_days'] === null ? null : (int) $row['warranty_days'],
            'warrantySummaryEn' => $row['warranty_summary_en'],
            'warrantySummarySo' => $row['warranty_summary_so'],
            'status' => $status,
            'isPublished' => (int) $row['is_published'] === 1,
            'isFeatured' => (int) $row['is_featured'] === 1,
            'publishedAt' => $row['published_at'],
            'archivedAt' => $row['archived_at'],
            'catalogLinked' => $row['brand_id'] !== null && $row['category_id'] !== null,
            'stock' => [
                'available' => $available,
                'activeVariants' => $activeVariants,
                'lowStockVariants' => $lowVariants,
                'outOfStockVariants' => $emptyVariants,
                'someVariantsUnavailable' => $available > 0 && $emptyVariants > 0,
                'band' => $band,
            ],
            'priceFrom' => $row['price_from'] === null ? null : centsToDecimal(decimalToCents($row['price_from'])),
            'primaryImage' => $primaryImage,
            'createdAt' => $row['created_at'],
            'updatedAt' => $row['updated_at'],
        ];
    }

    /** @return array<int, array> primary image (or first by order) per product id */
    private function primaryImages(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        [$placeholders, $params] = sqlPlaceholders('img_', $productIds);
        $statement = $this->pdo->prepare(
            'SELECT * FROM product_images WHERE product_id IN (' . $placeholders . ')
             ORDER BY product_id, is_primary DESC, sort_order, id'
        );
        $statement->execute($params);
        $images = [];
        foreach ($statement->fetchAll() as $row) {
            $productId = (int) $row['product_id'];
            if (!isset($images[$productId])) {
                $images[$productId] = presentProductImage($row);
            }
        }
        return $images;
    }

    private function productDetail(int $productId, array $user): array
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . $this->productColumns() . ' FROM products p
             LEFT JOIN catalog_categories c ON c.id = p.category_id
             LEFT JOIN (' . $this->stockSummarySql() . ') st ON st.product_id = p.id
             WHERE p.id = :id'
        );
        $statement->execute(['id' => $productId]);
        $row = $statement->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'The requested product was not found.');
        }
        $images = $this->pdo->prepare('SELECT * FROM product_images WHERE product_id = :id ORDER BY is_primary DESC, sort_order, id');
        $images->execute(['id' => $productId]);
        $imageList = array_map('presentProductImage', $images->fetchAll());
        $product = $this->presentProduct($row, $imageList[0] ?? null);
        $product['images'] = $imageList;
        $variants = $this->pdo->prepare('SELECT * FROM product_variants WHERE product_id = :id ORDER BY is_active DESC, item_condition, storage_gb, ram_gb, id');
        $variants->execute(['id' => $productId]);
        $variantRows = $variants->fetchAll();
        $counts = $this->statusCounts(array_map(static fn (array $variant): int => (int) $variant['id'], $variantRows));
        $product['variants'] = array_map(fn (array $variant): array => $this->presentVariant($variant, $counts[(int) $variant['id']] ?? [], $row), $variantRows);
        $untracked = $this->pdo->prepare('SELECT COUNT(*) FROM product_items WHERE product_id = :id AND stock_status IS NULL');
        $untracked->execute(['id' => $productId]);
        $product['untrackedUnits'] = (int) $untracked->fetchColumn();
        $product['permissions'] = [
            'edit' => in_array($user['role'], self::WRITE_ROLES, true),
            'receiveStock' => in_array($user['role'], ['staff', 'manager'], true),
        ];
        return $product;
    }

    /** @return array<int, array<string,int>> unit counts per variant and status */
    private function statusCounts(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        [$placeholders, $params] = sqlPlaceholders('var_', $variantIds);
        $statement = $this->pdo->prepare(
            'SELECT variant_id, stock_status, COUNT(*) AS units FROM product_items
             WHERE variant_id IN (' . $placeholders . ') GROUP BY variant_id, stock_status'
        );
        $statement->execute($params);
        $counts = [];
        foreach ($statement->fetchAll() as $row) {
            $counts[(int) $row['variant_id']][(string) $row['stock_status']] = (int) $row['units'];
        }
        return $counts;
    }

    private function variantById(int $variantId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT v.*, p.warranty_days AS product_warranty_days FROM product_variants v
             JOIN products p ON p.id = v.product_id WHERE v.id = :id'
        );
        $statement->execute(['id' => $variantId]);
        $variant = $statement->fetch();
        if (!$variant) {
            apiError(404, 'NOT_FOUND', 'The requested variant was not found.');
        }
        $counts = $this->statusCounts([$variantId]);
        return $this->presentVariant($variant, $counts[$variantId] ?? [], ['warranty_days' => $variant['product_warranty_days']]);
    }

    private function presentVariant(array $variant, array $counts, array $product): array
    {
        $listCents = (int) decimalToCents($variant['list_price']);
        $saleCents = decimalToCents($variant['sale_price']);
        $discount = catalogDiscount($listCents, $saleCents);
        $available = $counts['in_stock'] ?? 0;
        $byStatus = [];
        foreach (INVENTORY_STATUSES as $status) {
            $byStatus[$status] = $counts[$status] ?? 0;
        }
        $ram = $variant['ram_gb'] === null ? null : (int) $variant['ram_gb'];
        $storage = $variant['storage_gb'] === null ? null : (int) $variant['storage_gb'];
        $warrantyDays = $variant['warranty_days'] === null ? null : (int) $variant['warranty_days'];
        $productWarranty = ($product['warranty_days'] ?? null) === null ? null : (int) $product['warranty_days'];
        return [
            'id' => (int) $variant['id'],
            'productId' => (int) $variant['product_id'],
            'sku' => $variant['sku'],
            'condition' => $variant['item_condition'],
            'ramGb' => $ram,
            'storageGb' => $storage,
            'processor' => $variant['processor'],
            'label' => variantLabel($ram, $storage, (string) $variant['item_condition'], $variant['processor']),
            'listPrice' => centsToDecimal($listCents),
            'salePrice' => centsToDecimal($saleCents),
            'price' => centsToDecimal($discount['priceCents']),
            'discountAmount' => centsToDecimal($discount['discountCents']),
            'discountPercent' => $discount['discountPercent'],
            'priceIsDemo' => (int) $variant['price_is_demo'] === 1,
            'warrantyDays' => $warrantyDays,
            'effectiveWarrantyDays' => $warrantyDays ?? $productWarranty,
            'lowStockThreshold' => (int) $variant['low_stock_threshold'],
            'isActive' => (int) $variant['is_active'] === 1,
            'stock' => [
                'available' => $available,
                'band' => stockBand($available, (int) $variant['low_stock_threshold']),
                'byStatus' => $byStatus,
            ],
            'updatedAt' => $variant['updated_at'],
        ];
    }
}

/** API form of a product_images row (also used by ProductImageController). */
function presentProductImage(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'productId' => (int) $row['product_id'],
        'url' => PRODUCT_IMAGE_URL . '/' . rawurlencode((string) $row['file_name']),
        'thumbUrl' => PRODUCT_IMAGE_URL . '/' . rawurlencode((string) $row['thumb_file_name']),
        'mimeType' => $row['mime_type'],
        'width' => (int) $row['width'],
        'height' => (int) $row['height'],
        'byteSize' => (int) $row['byte_size'],
        'altEn' => $row['alt_en'],
        'altSo' => $row['alt_so'],
        'sortOrder' => (int) $row['sort_order'],
        'isPrimary' => (int) $row['is_primary'] === 1,
        'sourceNote' => $row['source_note'],
        'createdAt' => $row['created_at'],
    ];
}
