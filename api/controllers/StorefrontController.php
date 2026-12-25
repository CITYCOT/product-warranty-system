<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/catalog.php';
require_once __DIR__ . '/../helpers/commerce.php';

/**
 * Public storefront (Lab 06 Phase 6C): no sign-in needed. Only published,
 * non-archived products with an active variant are shown. Answers never
 * contain serial numbers, IMEIs, acquisition costs, supplier references,
 * inventory notes or exact stock counts: availability is a band
 * (in_stock, low_stock, out_of_stock).
 */
final class StorefrontController
{
    private const SORTS = ['featured', 'newest', 'price_asc', 'price_desc', 'name'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** GET /store/settings: public business details, delivery zones and payment options. */
    public function settings(): never
    {
        $settings = storeSettings($this->pdo);
        $categories = catalogEnabled($this->pdo)
            ? $this->pdo->query('SELECT slug, name_en, name_so FROM catalog_categories WHERE is_active = 1 ORDER BY sort_order')->fetchAll()
            : [];
        sendSuccess(200, [
            'storeName' => $settings['store_name'],
            'cityEn' => $settings['store_city_en'],
            'citySo' => $settings['store_city_so'],
            'phone' => $settings['store_phone'],
            'whatsapp' => $settings['store_whatsapp'],
            'email' => $settings['store_email'],
            'addressEn' => $settings['store_address_en'],
            'addressSo' => $settings['store_address_so'],
            'openingHoursEn' => $settings['opening_hours_en'],
            'openingHoursSo' => $settings['opening_hours_so'],
            'warrantyTermsEn' => $settings['warranty_terms_en'],
            'warrantyTermsSo' => $settings['warranty_terms_so'],
            'deliveryNoteEn' => $settings['delivery_note_en'],
            'deliveryNoteSo' => $settings['delivery_note_so'],
            'currency' => 'USD',
            'pickupFee' => '0.00',
            'deliveryZones' => activeDeliveryZones($this->pdo),
            'returnWindowDays' => RETURN_WINDOW_DAYS,
            'reservationHours' => ORDER_RESERVATION_HOURS,
            'demoPayments' => demoPaymentsEnabled(),
            'paymentMethods' => demoPaymentsEnabled() ? DEMO_PAYMENT_METHODS : [],
            'storeReady' => catalogEnabled($this->pdo) && variantsEnabled($this->pdo) && inventoryEnabled($this->pdo),
            'ordersReady' => storefrontEnabled($this->pdo) && ordersEnabled($this->pdo) && salesWarrantyEnabled($this->pdo),
            'categories' => array_map(static fn (array $c): array => ['slug' => $c['slug'], 'nameEn' => $c['name_en'], 'nameSo' => $c['name_so']], $categories),
        ]);
    }

    /** GET /catalog/home: featured phones and laptops, new arrivals, offers and brands. */
    public function home(): never
    {
        requireCatalogSchema($this->pdo);
        reconcileReservations($this->pdo);
        $featuredPhones = $this->productCards($this->selectProductIds(['category' => 'smartphones', 'featured' => true], 'featured', 8));
        $featuredLaptops = $this->productCards($this->selectProductIds(['category' => 'laptops', 'featured' => true], 'featured', 8));
        $newArrivals = $this->productCards($this->selectProductIds([], 'newest', 8));
        $offers = $this->productCards($this->selectProductIds(['onSale' => true], 'featured', 8));
        sendSuccess(200, [
            'featuredSmartphones' => $featuredPhones,
            'featuredLaptops' => $featuredLaptops,
            'newArrivals' => $newArrivals,
            'offers' => $offers,
            'brands' => $this->brandFacets(null),
            'counts' => $this->categoryCounts(),
        ]);
    }

    /** GET /catalog/products: search, filters, sorting and pagination. */
    public function index(): never
    {
        requireCatalogSchema($this->pdo);
        reconcileReservations($this->pdo);
        $filters = $this->filtersFromQuery();
        $sort = $_GET['sort'] ?? 'featured';
        if (!is_string($sort) || !in_array($sort, self::SORTS, true)) {
            validateFields([['field' => 'sort', 'code' => 'INVALID_VALUE', 'message' => 'Use one of: ' . implode(', ', self::SORTS) . '.']]);
        }
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        $perPage = filter_var($_GET['perPage'] ?? 12, FILTER_VALIDATE_INT);
        if ($page === false || $page < 1 || $page > 1000 || $perPage === false || $perPage < 1 || $perPage > 48) {
            validateFields([['field' => 'page', 'code' => 'INVALID_VALUE', 'message' => 'Use page >= 1 and perPage between 1 and 48.']]);
        }
        [$where, $params] = $this->whereClause($filters);
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM products p JOIN catalog_categories c ON c.id = p.category_id JOIN brands b ON b.id = p.brand_id WHERE ' . $where);
        bindAll($count, $params);
        $count->execute();
        $total = (int) $count->fetchColumn();
        $ids = $this->selectProductIds($filters, $sort, $perPage, ($page - 1) * $perPage);
        sendSuccess(200, $this->productCards($ids, $filters), [
            'page' => $page,
            'perPage' => $perPage,
            'total' => $total,
            'pages' => (int) ceil($total / $perPage),
            'facets' => $this->facets($filters['category'] ?? null),
        ]);
    }

    /** GET /catalog/products/{slug}: product page. */
    public function show(string $slug): never
    {
        requireCatalogSchema($this->pdo);
        reconcileReservations($this->pdo);
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.slug, p.name, p.brand, p.model, p.description_en, p.description_so, p.specifications, p.release_year,
                    p.warranty_days, p.warranty_summary_en, p.warranty_summary_so, p.is_featured, p.category_id,
                    c.slug AS category_slug, c.name_en AS category_en, c.name_so AS category_so, b.slug AS brand_slug
             FROM products p JOIN catalog_categories c ON c.id = p.category_id JOIN brands b ON b.id = p.brand_id
             WHERE p.slug = :slug AND p.is_published = 1 AND p.archived_at IS NULL'
        );
        $statement->execute(['slug' => $slug]);
        $product = $statement->fetch();
        if (!$product) {
            apiError(404, 'NOT_FOUND', 'The requested product was not found.');
        }
        $productId = (int) $product['id'];
        $variants = $this->variantRows([$productId]);
        $variantIds = array_map(static fn (array $v): int => (int) $v['id'], $variants);
        $colors = $this->colorBands($variantIds);
        $images = $this->pdo->prepare('SELECT * FROM product_images WHERE product_id = :id ORDER BY is_primary DESC, sort_order, id');
        $images->execute(['id' => $productId]);
        $specifications = $product['specifications'] === null ? [] : (json_decode((string) $product['specifications'], true) ?: []);
        $settings = storeSettings($this->pdo);
        $name = $product['name'] ?? trim($product['brand'] . ' ' . $product['model']);
        $related = $this->selectProductIds(['category' => $product['category_slug'], 'exclude' => $productId, 'preferBrand' => $product['brand_slug']], 'featured', 4);
        sendSuccess(200, [
            'id' => $productId,
            'slug' => $product['slug'],
            'name' => $name,
            'brand' => $product['brand'],
            'brandSlug' => $product['brand_slug'],
            'model' => $product['model'],
            'category' => ['slug' => $product['category_slug'], 'nameEn' => $product['category_en'], 'nameSo' => $product['category_so']],
            'descriptionEn' => $product['description_en'],
            'descriptionSo' => $product['description_so'],
            'specifications' => (object) $specifications,
            'releaseYear' => $product['release_year'] === null ? null : (int) $product['release_year'],
            'warrantyDays' => $product['warranty_days'] === null ? null : (int) $product['warranty_days'],
            'warrantySummaryEn' => $product['warranty_summary_en'] ?? $settings['warranty_terms_en'],
            'warrantySummarySo' => $product['warranty_summary_so'] ?? $settings['warranty_terms_so'],
            'isFeatured' => (int) $product['is_featured'] === 1,
            'images' => array_map(static fn (array $row): array => [
                'url' => PRODUCT_IMAGE_URL . '/' . rawurlencode((string) $row['file_name']),
                'thumbUrl' => PRODUCT_IMAGE_URL . '/' . rawurlencode((string) $row['thumb_file_name']),
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
                'altEn' => $row['alt_en'],
                'altSo' => $row['alt_so'] ?? $row['alt_en'],
                'credit' => $row['source_note'],
            ], $images->fetchAll()),
            'variants' => array_map(fn (array $v): array => $this->presentVariant($v, $colors[(int) $v['id']] ?? []), $variants),
            'whatsappUrl' => whatsappLink($settings['store_whatsapp'], 'Salaan, waxaan xiisaynayaa / Hello, I am interested in: ' . $name . ' (' . APP_PUBLIC_URL . '/web/?page=product&slug=' . $product['slug'] . ')'),
            'related' => $this->productCards($related),
        ]);
    }

    /** POST /catalog/quote: prices, availability and totals for a guest cart (nothing is stored). */
    public function quote(): never
    {
        requireCatalogSchema($this->pdo);
        reconcileReservations($this->pdo);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['lines', 'fulfilment', 'deliveryZoneId']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Use lines, fulfilment and deliveryZoneId.']]);
        }
        $lines = normalizeCartLines($input['lines'] ?? []);
        $quote = quoteCartLines($this->pdo, $lines);
        $fulfilment = $input['fulfilment'] ?? 'pickup';
        $delivery = ['fee' => 0, 'zoneId' => null, 'zoneName' => null];
        if ($fulfilment === 'delivery' && ($input['deliveryZoneId'] ?? null) === null) {
            $quote['issues'][] = ['variantId' => null, 'code' => 'DELIVERY_ZONE_REQUIRED'];
            $quote['orderable'] = false;
        } elseif (is_string($fulfilment)) {
            if (!storefrontEnabled($this->pdo) && $fulfilment === 'delivery') {
                apiError(503, 'MIGRATION_REQUIRED', 'Delivery needs database migration 011.');
            }
            $delivery = deliveryCharge($this->pdo, $fulfilment, $input['deliveryZoneId'] ?? null);
        } else {
            validateFields([['field' => 'fulfilment', 'code' => 'INVALID_VALUE', 'message' => 'Choose store pickup or delivery.']]);
        }
        sendSuccess(200, quotePayload($quote, $delivery));
    }

    // -------------------------------------------------------------------

    private function filtersFromQuery(): array
    {
        $filters = [];
        $category = $_GET['category'] ?? null;
        if ($category !== null && $category !== '') {
            if (!is_string($category) || !validSlug($category, 60)) {
                validateFields([['field' => 'category', 'code' => 'INVALID_VALUE', 'message' => 'Unknown category.']]);
            }
            $filters['category'] = $category;
        }
        $brands = $this->listParam('brand', 20, static fn (string $v): bool => validSlug($v, 100));
        if ($brands !== []) {
            $filters['brands'] = $brands;
        }
        $q = searchTerm('q');
        if ($q !== null) {
            $filters['q'] = $q;
        }
        foreach (['minPrice' => 'min', 'maxPrice' => 'max'] as $param => $key) {
            if (isset($_GET[$param]) && $_GET[$param] !== '') {
                $filters[$key] = parseMoneyCents($_GET[$param], $param, false, true);
            }
        }
        foreach (['ram' => 'ram', 'storage' => 'storage'] as $param => $key) {
            $values = $this->listParam($param, 10, static fn (string $v): bool => preg_match('/^\d{1,5}$/D', $v) === 1);
            if ($values !== []) {
                $filters[$key] = array_map('intval', $values);
            }
        }
        $conditions = $this->listParam('condition', 3, static fn (string $v): bool => in_array($v, CATALOG_CONDITIONS, true));
        if ($conditions !== []) {
            $filters['conditions'] = $conditions;
        }
        if (isset($_GET['warranty']) && $_GET['warranty'] !== '') {
            $filters['warranty'] = positiveInt($_GET['warranty'], 'warranty', 3650);
        }
        if (($_GET['inStock'] ?? '') === '1') {
            $filters['inStock'] = true;
        }
        if (($_GET['onSale'] ?? '') === '1') {
            $filters['onSale'] = true;
        }
        $ids = $this->listParam('ids', 48, static fn (string $v): bool => preg_match('/^\d{1,18}$/D', $v) === 1);
        if ($ids !== []) {
            $filters['ids'] = array_map('intval', $ids);
        }
        return $filters;
    }

    /** Comma-separated list parameter, each value checked. */
    private function listParam(string $name, int $max, callable $valid): array
    {
        $raw = $_GET[$name] ?? null;
        if ($raw === null || $raw === '') {
            return [];
        }
        if (!is_string($raw)) {
            validateFields([['field' => $name, 'code' => 'INVALID_VALUE', 'message' => 'Invalid ' . $name . ' filter.']]);
        }
        $values = array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)), static fn (string $v): bool => $v !== '')));
        if (count($values) > $max) {
            validateFields([['field' => $name, 'code' => 'INVALID_VALUE', 'message' => 'Too many ' . $name . ' values.']]);
        }
        foreach ($values as $value) {
            if (!$valid($value)) {
                validateFields([['field' => $name, 'code' => 'INVALID_VALUE', 'message' => 'Invalid ' . $name . ' value.']]);
            }
        }
        return $values;
    }

    /**
     * Conditions on a product's active variants. Each use gets its own
     * parameter names (native prepared statements cannot reuse a name).
     */
    private function variantCondition(array $filters, string $suffix, array &$params): string
    {
        $sql = 'v' . $suffix . '.product_id = p.id AND v' . $suffix . '.is_active = 1';
        $alias = 'v' . $suffix;
        foreach (['ram' => 'ram_gb', 'storage' => 'storage_gb'] as $key => $column) {
            if (!empty($filters[$key])) {
                [$in, $values] = sqlPlaceholders($key . $suffix . '_', $filters[$key]);
                $sql .= ' AND ' . $alias . '.' . $column . ' IN (' . $in . ')';
                $params += $values;
            }
        }
        if (!empty($filters['conditions'])) {
            [$in, $values] = sqlPlaceholders('cond' . $suffix . '_', $filters['conditions']);
            $sql .= ' AND ' . $alias . '.item_condition IN (' . $in . ')';
            $params += $values;
        }
        if (isset($filters['min'])) {
            $sql .= ' AND COALESCE(' . $alias . '.sale_price, ' . $alias . '.list_price) >= :min' . $suffix;
            $params['min' . $suffix] = centsToDecimal($filters['min']);
        }
        if (isset($filters['max'])) {
            $sql .= ' AND COALESCE(' . $alias . '.sale_price, ' . $alias . '.list_price) <= :max' . $suffix;
            $params['max' . $suffix] = centsToDecimal($filters['max']);
        }
        if (isset($filters['warranty'])) {
            $sql .= ' AND COALESCE(' . $alias . '.warranty_days, p.warranty_days, 0) >= :warranty' . $suffix;
            $params['warranty' . $suffix] = $filters['warranty'];
        }
        if (!empty($filters['onSale'])) {
            $sql .= ' AND ' . $alias . '.sale_price IS NOT NULL';
        }
        if (!empty($filters['inStock'])) {
            $sql .= " AND EXISTS (SELECT 1 FROM product_items pi{$suffix} WHERE pi{$suffix}.variant_id = {$alias}.id AND pi{$suffix}.stock_status = 'in_stock')";
        }
        return $sql;
    }

    /** @return array{0:string, 1:array} */
    private function whereClause(array $filters): array
    {
        $params = [];
        $where = ['p.is_published = 1', 'p.archived_at IS NULL', 'EXISTS (SELECT 1 FROM product_variants va WHERE ' . $this->variantCondition($filters, 'a', $params) . ')'];
        if (isset($filters['category'])) {
            $where[] = 'c.slug = :category';
            $params['category'] = $filters['category'];
        }
        if (!empty($filters['brands'])) {
            [$in, $values] = sqlPlaceholders('brand_', $filters['brands']);
            $where[] = 'b.slug IN (' . $in . ')';
            $params += $values;
        }
        if (!empty($filters['ids'])) {
            [$in, $values] = sqlPlaceholders('id_', $filters['ids']);
            $where[] = 'p.id IN (' . $in . ')';
            $params += $values;
        }
        if (isset($filters['exclude'])) {
            $where[] = 'p.id <> :exclude';
            $params['exclude'] = (int) $filters['exclude'];
        }
        if (!empty($filters['featured'])) {
            $where[] = 'p.is_featured = 1';
        }
        if (isset($filters['q'])) {
            $where[] = '(p.name LIKE :q1 OR p.brand LIKE :q2 OR p.model LIKE :q3 OR c.name_en LIKE :q4 OR c.name_so LIKE :q5)';
            foreach (['q1', 'q2', 'q3', 'q4', 'q5'] as $key) {
                $params[$key] = likePattern($filters['q']);
            }
        }
        return [implode(' AND ', $where), $params];
    }

    /** @return list<int> */
    private function selectProductIds(array $filters, string $sort, int $limit, int $offset = 0): array
    {
        [$where, $params] = $this->whereClause($filters);
        $priceSql = '(SELECT MIN(COALESCE(vb.sale_price, vb.list_price)) FROM product_variants vb WHERE ' . $this->variantCondition($filters, 'b', $params) . ')';
        $order = match ($sort) {
            'newest' => 'p.published_at DESC, p.release_year DESC, p.id DESC',
            'price_asc' => 'price_from ASC, p.id',
            'price_desc' => 'price_from DESC, p.id',
            'name' => 'p.name ASC, p.id',
            default => 'p.is_featured DESC, p.published_at DESC, p.id DESC',
        };
        if (isset($filters['preferBrand'])) {
            $order = '(b.slug = :prefer_brand) DESC, ' . $order;
            $params['prefer_brand'] = $filters['preferBrand'];
        }
        $statement = $this->pdo->prepare(
            'SELECT p.id, ' . $priceSql . ' AS price_from FROM products p JOIN catalog_categories c ON c.id = p.category_id JOIN brands b ON b.id = p.brand_id
             WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT :limit OFFSET :offset'
        );
        bindAll($statement, $params);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Active variants of products with their free unit count (internal) and effective warranty. */
    private function variantRows(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        [$in, $params] = sqlPlaceholders('pid', $productIds);
        $statement = $this->pdo->prepare(
            "SELECT v.id, v.product_id, v.sku, v.item_condition, v.ram_gb, v.storage_gb, v.processor, v.list_price, v.sale_price,
                    COALESCE(v.warranty_days, p.warranty_days) AS warranty_days, v.low_stock_threshold,
                    (SELECT COUNT(*) FROM product_items pi WHERE pi.variant_id = v.id AND pi.stock_status = 'in_stock') AS available
             FROM product_variants v JOIN products p ON p.id = v.product_id
             WHERE v.product_id IN (" . $in . ') AND v.is_active = 1
             ORDER BY v.product_id, FIELD(v.item_condition, \'new\', \'refurbished\', \'used\'), v.ram_gb, v.storage_gb, v.id'
        );
        $statement->execute($params);
        return $statement->fetchAll();
    }

    /** In-stock colours per variant with a band each. @return array<int, list<array>> */
    private function colorBands(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        [$in, $params] = sqlPlaceholders('vid', $variantIds);
        $statement = $this->pdo->prepare(
            "SELECT pi.variant_id, pi.color, COUNT(*) AS available, v.low_stock_threshold FROM product_items pi JOIN product_variants v ON v.id = pi.variant_id
             WHERE pi.variant_id IN (" . $in . ") AND pi.stock_status = 'in_stock' AND pi.color IS NOT NULL AND pi.color <> ''
             GROUP BY pi.variant_id, pi.color, v.low_stock_threshold ORDER BY pi.color"
        );
        $statement->execute($params);
        $bands = [];
        foreach ($statement->fetchAll() as $row) {
            $bands[(int) $row['variant_id']][] = ['name' => $row['color'], 'stockBand' => stockBand((int) $row['available'], (int) $row['low_stock_threshold'])];
        }
        return $bands;
    }

    private function presentVariant(array $v, array $colors): array
    {
        $list = (int) decimalToCents($v['list_price']);
        $price = catalogDiscount($list, decimalToCents($v['sale_price']));
        return [
            'id' => (int) $v['id'],
            'sku' => $v['sku'],
            'condition' => $v['item_condition'],
            'ramGb' => $v['ram_gb'] === null ? null : (int) $v['ram_gb'],
            'storageGb' => $v['storage_gb'] === null ? null : (int) $v['storage_gb'],
            'processor' => $v['processor'],
            'label' => variantLabel($v['ram_gb'] === null ? null : (int) $v['ram_gb'], $v['storage_gb'] === null ? null : (int) $v['storage_gb'], (string) $v['item_condition'], $v['processor']),
            'listPrice' => centsToDecimal($list),
            'price' => centsToDecimal($price['priceCents']),
            'discountPercent' => $price['discountPercent'],
            'warrantyDays' => $v['warranty_days'] === null ? null : (int) $v['warranty_days'],
            'stockBand' => stockBand((int) $v['available'], (int) $v['low_stock_threshold']),
            'colors' => $colors,
        ];
    }

    /** Listing cards in the order of $ids. */
    private function productCards(array $ids, array $filters = []): array
    {
        if ($ids === []) {
            return [];
        }
        [$in, $params] = sqlPlaceholders('card', $ids);
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.slug, p.name, p.brand, p.model, p.is_featured, p.release_year, c.slug AS category_slug, b.slug AS brand_slug
             FROM products p JOIN catalog_categories c ON c.id = p.category_id JOIN brands b ON b.id = p.brand_id WHERE p.id IN (' . $in . ')'
        );
        $statement->execute($params);
        $products = array_column($statement->fetchAll(), null, 'id');
        $variants = [];
        foreach ($this->variantRows($ids) as $row) {
            $variants[(int) $row['product_id']][] = $row;
        }
        $images = [];
        $imageQuery = $this->pdo->prepare('SELECT product_id, file_name, thumb_file_name, alt_en, alt_so FROM product_images WHERE product_id IN (' . $in . ') ORDER BY product_id, is_primary DESC, sort_order, id');
        $imageQuery->execute($params);
        foreach ($imageQuery->fetchAll() as $row) {
            $images[(int) $row['product_id']] ??= $row;
        }
        $cards = [];
        foreach ($ids as $id) {
            $product = $products[$id] ?? null;
            if ($product === null) {
                continue;
            }
            $rows = $variants[$id] ?? [];
            $best = null;
            $available = 0;
            $threshold = 0;
            $maxDiscount = 0;
            $conditions = [];
            $warranty = [];
            foreach ($rows as $row) {
                $list = (int) decimalToCents($row['list_price']);
                $price = catalogDiscount($list, decimalToCents($row['sale_price']));
                if ($best === null || $price['priceCents'] < $best['price']) {
                    $best = ['price' => $price['priceCents'], 'list' => $list, 'variantId' => (int) $row['id']];
                }
                $maxDiscount = max($maxDiscount, $price['discountPercent']);
                $available += (int) $row['available'];
                $threshold = max($threshold, (int) $row['low_stock_threshold']);
                $conditions[$row['item_condition']] = true;
                if ($row['warranty_days'] !== null) {
                    $warranty[] = (int) $row['warranty_days'];
                }
            }
            $image = $images[$id] ?? null;
            $cards[] = [
                'id' => (int) $id,
                'slug' => $product['slug'],
                'name' => $product['name'] ?? trim($product['brand'] . ' ' . $product['model']),
                'brand' => $product['brand'],
                'brandSlug' => $product['brand_slug'],
                'category' => $product['category_slug'],
                'isFeatured' => (int) $product['is_featured'] === 1,
                'releaseYear' => $product['release_year'] === null ? null : (int) $product['release_year'],
                'priceFrom' => $best === null ? null : centsToDecimal($best['price']),
                'listPrice' => $best === null || $best['list'] === $best['price'] ? null : centsToDecimal($best['list']),
                'maxDiscountPercent' => $maxDiscount,
                'defaultVariantId' => $best['variantId'] ?? null,
                'variantCount' => count($rows),
                'conditions' => array_keys($conditions),
                'warrantyDays' => $warranty === [] ? null : max($warranty),
                'stockBand' => stockBand($available, max(1, $threshold)),
                'image' => $image === null ? null : [
                    'url' => PRODUCT_IMAGE_URL . '/' . rawurlencode((string) $image['file_name']),
                    'thumbUrl' => PRODUCT_IMAGE_URL . '/' . rawurlencode((string) $image['thumb_file_name']),
                    'altEn' => $image['alt_en'],
                    'altSo' => $image['alt_so'] ?? $image['alt_en'],
                ],
            ];
        }
        return $cards;
    }

    private function brandFacets(?string $category): array
    {
        $sql = 'SELECT b.slug, b.name, COUNT(DISTINCT p.id) AS products FROM products p JOIN brands b ON b.id = p.brand_id JOIN catalog_categories c ON c.id = p.category_id
                WHERE p.is_published = 1 AND p.archived_at IS NULL AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1)'
            . ($category !== null ? ' AND c.slug = :category' : '') . ' GROUP BY b.slug, b.name ORDER BY b.name';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($category !== null ? ['category' => $category] : []);
        return array_map(static fn (array $r): array => ['slug' => $r['slug'], 'name' => $r['name'], 'products' => (int) $r['products']], $statement->fetchAll());
    }

    private function categoryCounts(): array
    {
        $rows = $this->pdo->query(
            'SELECT c.slug, COUNT(DISTINCT p.id) AS products FROM products p JOIN catalog_categories c ON c.id = p.category_id
             WHERE p.is_published = 1 AND p.archived_at IS NULL AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1)
             GROUP BY c.slug'
        )->fetchAll();
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['slug']] = (int) $row['products'];
        }
        return $counts;
    }

    private function facets(?string $category): array
    {
        $params = [];
        $categorySql = '';
        if ($category !== null) {
            $categorySql = ' AND c.slug = :category';
            $params['category'] = $category;
        }
        $base = ' FROM product_variants v JOIN products p ON p.id = v.product_id JOIN catalog_categories c ON c.id = p.category_id
                  WHERE v.is_active = 1 AND p.is_published = 1 AND p.archived_at IS NULL' . $categorySql;
        $run = function (string $select) use ($base, $params): array {
            $statement = $this->pdo->prepare($select . $base);
            $statement->execute($params);
            return $statement->fetchAll();
        };
        $ram = array_map('intval', array_column($run('SELECT DISTINCT v.ram_gb AS value'), 'value'));
        $storage = array_map('intval', array_column($run('SELECT DISTINCT v.storage_gb AS value'), 'value'));
        $warranty = array_map('intval', array_column($run('SELECT DISTINCT COALESCE(v.warranty_days, p.warranty_days) AS value'), 'value'));
        $bounds = $run('SELECT MIN(COALESCE(v.sale_price, v.list_price)) AS low, MAX(COALESCE(v.sale_price, v.list_price)) AS high')[0] ?? ['low' => null, 'high' => null];
        $clean = static function (array $values): array {
            $values = array_values(array_unique(array_filter($values, static fn (int $v): bool => $v > 0)));
            sort($values);
            return $values;
        };
        return [
            'brands' => $this->brandFacets($category),
            'ram' => $clean($ram),
            'storage' => $clean($storage),
            'warrantyDays' => $clean($warranty),
            'conditions' => array_values(array_intersect(CATALOG_CONDITIONS, array_column($run('SELECT DISTINCT v.item_condition AS value'), 'value'))),
            'priceMin' => $bounds['low'] === null ? null : centsToDecimal(decimalToCents($bounds['low'])),
            'priceMax' => $bounds['high'] === null ? null : centsToDecimal(decimalToCents($bounds['high'])),
        ];
    }
}
