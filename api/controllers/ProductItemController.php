<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/../helpers/business_rules.php';
require_once __DIR__ . '/../helpers/catalog.php';
require_once __DIR__ . '/../helpers/inventory.php';

/*
 * Physical product units (serial number / IMEI).
 *
 * availability:
 *   in_stock               never registered to a warranty and never issued as a replacement
 *   under_warranty         has a warranty that currently provides coverage
 *   previously_registered  had warranties or was issued, none currently active
 * eligibility.warrantyRegistration  no current coverage (a new warranty may still
 *                                   be refused if its dates overlap a later one)
 * eligibility.replacement           in stock (never registered or issued)
 *
 * Phase 6B: units received on the inventory screen also carry a stock status
 * (stockStatus; null for untracked units). A tracked unit can be registered
 * to a warranty only while in_stock, sold or replaced, and issued as a
 * replacement only while in_stock. Units registered here stay untracked.
 */
final class ProductItemController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $productId): never
    {
        $actor = requireRole('staff', 'manager');
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['serialNumber', 'imei']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Only serialNumber and imei are accepted.']]);
        }
        $serial = requireIdentifier($input['serialNumber'] ?? null, 'serialNumber', 100);
        $imei = requireIdentifier($input['imei'] ?? null, 'imei', 15);
        if ($serial === null && $imei === null) {
            validateFields([['field' => 'identifier', 'code' => 'REQUIRED', 'message' => 'Provide a serial number, an IMEI, or both.']]);
        }
        if ($imei !== null) {
            // 15 digits with a valid Luhn check digit (Phase 5C). Serial-number-only units need no IMEI.
            assertValidImei($imei);
        }

        $this->requireProduct($productId);

        $checks = [];
        $params = [];
        if ($serial !== null) {
            $checks[] = 'serial_number = :serial';
            $params['serial'] = $serial;
        }
        if ($imei !== null) {
            $checks[] = 'imei = :imei';
            $params['imei'] = $imei;
            if (inventoryEnabled($this->pdo)) {
                // Phase 6B: an IMEI may not repeat a dual-SIM unit's second IMEI either.
                $checks[] = 'secondary_imei = :imei2';
                $params['imei2'] = $imei;
            }
        }
        $duplicate = $this->pdo->prepare(
            'SELECT id FROM product_items WHERE ' . implode(' OR ', $checks) . ' LIMIT 1'
        );
        $duplicate->execute($params);
        if ($duplicate->fetchColumn()) {
            apiError(409, 'DUPLICATE_IDENTIFIER', 'The serial number or IMEI is already registered.');
        }

        $id = runTransaction($this->pdo, function () use ($productId, $serial, $imei, $actor): int {
            if (inventoryEnabled($this->pdo)) {
                // Same check under locks, so a concurrent registration cannot slip in between.
                assertIdentifiersFree($this->pdo, $serial, $imei, null, null);
            }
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

    /** GET /product-items */
    public function index(): never
    {
        requireRole('staff', 'manager', 'administrator');
        $productId = isset($_GET['productId']) && $_GET['productId'] !== '' ? positiveInt($_GET['productId'], 'productId') : null;
        $this->listItems($productId);
    }

    /** GET /products/{id}/items */
    public function indexForProduct(int $productId): never
    {
        requireRole('staff', 'manager', 'administrator');
        $this->requireProduct($productId);
        $this->listItems($productId);
    }

    /** GET /product-items/{id} */
    public function show(int $itemId): never
    {
        requireRole('staff', 'manager', 'administrator');
        $statement = $this->pdo->prepare('SELECT ' . $this->columns() . ' FROM product_items pi JOIN products p ON p.id = pi.product_id WHERE pi.id = :id');
        $statement->execute(['id' => $itemId]);
        $row = $statement->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'The requested product item was not found.');
        }
        $item = withProductImages($this->pdo, [$this->present($row)])[0];

        $transferred = warrantyTransferredAtSql('w');
        $warranties = $this->pdo->prepare(
            'SELECT w.id, w.customer_id, c.full_name AS customer_name, w.coverage_start, w.expires_on,
                    w.revoked_at, ' . $transferred . ' AS transferred_at
             FROM warranties w JOIN customers c ON c.id = w.customer_id
             WHERE w.product_item_id = :id ORDER BY w.id DESC'
        );
        $warranties->execute(['id' => $itemId]);
        $item['warranties'] = array_map(static fn (array $w): array => [
            'id' => (int) $w['id'],
            'customerId' => (int) $w['customer_id'],
            'customerName' => $w['customer_name'],
            'coverageStart' => $w['coverage_start'],
            'expiresOn' => $w['expires_on'],
            'status' => warrantyStatus($w['expires_on'], $w['revoked_at'], $w['transferred_at']),
        ], $warranties->fetchAll());

        $replacement = $this->pdo->prepare(
            'SELECT id, claim_id FROM replacements WHERE replacement_product_item_id = :id ORDER BY id DESC LIMIT 1'
        );
        $replacement->execute(['id' => $itemId]);
        $issued = $replacement->fetch();
        $item['issuedByReplacement'] = $issued ? ['id' => (int) $issued['id'], 'claimId' => (int) $issued['claim_id']] : null;
        sendSuccess(200, $item);
    }

    private function listItems(?int $productId): never
    {
        $pagination = paginationParams();
        $filters = [];
        $params = [];
        if ($productId !== null) {
            $filters[] = 'pi.product_id = :product_id';
            $params['product_id'] = $productId;
        }
        if (isset($_GET['imei']) && $_GET['imei'] !== '') {
            $imei = (string) $_GET['imei'];
            if (preg_match('/^[0-9]{15}$/D', $imei) !== 1) {
                validateFields([['field' => 'imei', 'code' => 'INVALID_FORMAT', 'message' => 'IMEI must contain exactly 15 digits.']]);
            }
            if (inventoryEnabled($this->pdo)) {
                // Phase 6B: dual-SIM phones are found by either IMEI.
                $filters[] = '(pi.imei = :imei OR pi.secondary_imei = :imei2)';
                $params['imei2'] = $imei;
            } else {
                $filters[] = 'pi.imei = :imei';
            }
            $params['imei'] = $imei;
        }
        if (isset($_GET['serialNumber']) && $_GET['serialNumber'] !== '') {
            $filters[] = 'pi.serial_number = :serial';
            $params['serial'] = requireIdentifier((string) $_GET['serialNumber'], 'serialNumber', 100);
        }
        $search = searchTerm();
        if ($search !== null) {
            $filters[] = '(pi.serial_number LIKE :q_serial OR pi.imei LIKE :q_imei OR p.sku LIKE :q_sku
                           OR p.brand LIKE :q_brand OR p.model LIKE :q_model)';
            foreach (['q_serial', 'q_imei', 'q_sku', 'q_brand', 'q_model'] as $key) {
                $params[$key] = likePattern($search);
            }
        }
        $availability = enumFilter('availability', ['in_stock', 'under_warranty', 'previously_registered', 'eligible_for_warranty']);
        $hasWarranty = 'EXISTS (SELECT 1 FROM warranties aw WHERE aw.product_item_id = pi.id)';
        $issued = 'EXISTS (SELECT 1 FROM replacements ar WHERE ar.replacement_product_item_id = pi.id)';
        $current = 'EXISTS (SELECT 1 FROM warranties cw WHERE cw.product_item_id = pi.id AND ' . warrantyActiveSql('cw') . ')';
        if ($availability === 'in_stock') {
            $filters[] = 'NOT ' . $hasWarranty . ' AND NOT ' . $issued;
        } elseif ($availability === 'under_warranty') {
            $filters[] = $current;
        } elseif ($availability === 'previously_registered') {
            $filters[] = '(' . $hasWarranty . ' OR ' . $issued . ') AND NOT ' . $current;
        } elseif ($availability === 'eligible_for_warranty') {
            $filters[] = 'NOT ' . $current;
            if (inventoryEnabled($this->pdo)) {
                $filters[] = "(pi.stock_status IS NULL OR pi.stock_status IN ('" . implode("', '", INVENTORY_WARRANTY_STATUSES) . "'))";
            }
        }
        $where = $filters === [] ? '' : ' WHERE ' . implode(' AND ', $filters);
        $from = ' FROM product_items pi JOIN products p ON p.id = pi.product_id';
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*)' . $from . $where,
            'SELECT ' . $this->columns() . $from . $where . ' ORDER BY pi.id DESC',
            $params,
            $pagination
        );
        sendSuccess(200, withProductImages($this->pdo, array_map([$this, 'present'], $rows)), paginationMeta($pagination, $total));
    }

    private function columns(): string
    {
        return 'pi.id, pi.product_id, p.sku, p.brand, p.model, p.category, pi.serial_number, pi.imei, pi.created_at,
                (SELECT COUNT(*) FROM warranties aw WHERE aw.product_item_id = pi.id) AS warranty_count,
                (SELECT cw.id FROM warranties cw WHERE cw.product_item_id = pi.id AND ' . warrantyActiveSql('cw') . '
                 ORDER BY cw.id DESC LIMIT 1) AS current_warranty_id,
                EXISTS (SELECT 1 FROM replacements ar WHERE ar.replacement_product_item_id = pi.id) AS issued_as_replacement'
            . (inventoryEnabled($this->pdo) ? ', pi.stock_status, pi.secondary_imei, pi.color, pi.variant_id' : '');
    }

    private function present(array $row): array
    {
        $hasWarranty = (int) $row['warranty_count'] > 0;
        $issued = (int) $row['issued_as_replacement'] === 1;
        $current = $row['current_warranty_id'] === null ? null : (int) $row['current_warranty_id'];
        $availability = $current !== null ? 'under_warranty'
            : (($hasWarranty || $issued) ? 'previously_registered' : 'in_stock');
        $stockStatus = $row['stock_status'] ?? null;
        $warrantyEligible = $current === null && ($stockStatus === null || in_array($stockStatus, INVENTORY_WARRANTY_STATUSES, true));
        $replacementEligible = !$hasWarranty && !$issued && ($stockStatus === null || $stockStatus === 'in_stock');
        return [
            'id' => (int) $row['id'],
            'productId' => (int) $row['product_id'],
            'sku' => $row['sku'],
            'brand' => $row['brand'],
            'model' => $row['model'],
            'category' => $row['category'],
            'serialNumber' => $row['serial_number'],
            'imei' => $row['imei'],
            'createdAt' => $row['created_at'],
            'availability' => $availability,
            'currentWarrantyId' => $current,
            'issuedAsReplacement' => $issued,
            'eligibility' => [
                'warrantyRegistration' => $warrantyEligible,
                'replacement' => $replacementEligible,
            ],
            // Phase 6B inventory (null for units registered before inventory tracking).
            'stockStatus' => $stockStatus,
            'secondaryImei' => $row['secondary_imei'] ?? null,
            'color' => $row['color'] ?? null,
            'variantId' => isset($row['variant_id']) ? (int) $row['variant_id'] : null,
        ];
    }

    private function requireProduct(int $productId): void
    {
        $product = $this->pdo->prepare('SELECT id FROM products WHERE id = :id');
        $product->execute(['id' => $productId]);
        if (!$product->fetchColumn()) {
            apiError(404, 'NOT_FOUND', 'The requested product was not found.');
        }
    }
}
