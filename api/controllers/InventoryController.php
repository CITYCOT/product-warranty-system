<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/schema.php';
require_once __DIR__ . '/../helpers/catalog.php';
require_once __DIR__ . '/../helpers/business_rules.php';
require_once __DIR__ . '/../helpers/inventory.php';
require_once __DIR__ . '/../middleware/roles.php';

/*
 * Serialized inventory (Lab 06 Phase 6B). Each physical device is one row in
 * product_items with a variant and a stock status; available stock is the
 * number of units in_stock, never a stored counter.
 *
 * Permissions:
 *   staff        receive units, edit their details, make the everyday manual
 *                status changes (in stock, unavailable, damaged, under repair)
 *   manager      everything staff can do, plus acquisition costs, moving a unit
 *                to another variant of the same product (re-grading) and
 *                deciding what happens to returned units
 *   administrator  read-only (Decision 1: no operational changes)
 *   customer     no access
 * Older units registered before inventory tracking ("untracked": no variant,
 * no status) are listed for managers and administrators; only a manager links
 * one to a variant, with explicit confirmation and a reason. A unit with
 * warranty history is linked as sold (or as replaced when it was issued as a
 * warranty replacement), never as available stock.
 * reserved, sold, replaced and returned are set only by store workflows.
 */
final class InventoryController
{
    private const READ_ROLES = ['staff', 'manager', 'administrator'];
    private const WRITE_ROLES = ['staff', 'manager'];
    private const DETAIL_FIELDS = ['color', 'acquiredOn', 'acquisitionSource', 'acquisitionCost', 'supplierReference', 'notes'];
    private const LEGACY_READ_ROLES = ['manager', 'administrator'];
    /** Statuses a manager may choose for an older unit without any warranty or replacement history. */
    private const LEGACY_CHOOSABLE_STATUSES = ['in_stock', 'unavailable', 'damaged', 'under_repair'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** GET /inventory/summary */
    public function summary(): never
    {
        requireRole(...self::READ_ROLES);
        requireCatalogSchema($this->pdo);
        $counts = array_fill_keys(INVENTORY_STATUSES, 0);
        foreach ($this->pdo->query('SELECT stock_status, COUNT(*) AS units FROM product_items WHERE stock_status IS NOT NULL GROUP BY stock_status')->fetchAll() as $row) {
            $counts[(string) $row['stock_status']] = (int) $row['units'];
        }
        $low = $this->pdo->query(
            'SELECT * FROM (
                SELECT v.id, v.sku, v.item_condition, v.ram_gb, v.storage_gb, v.processor, v.low_stock_threshold,
                       p.id AS product_id, COALESCE(p.name, CONCAT(p.brand, \' \', p.model)) AS product_name, p.category,
                       (SELECT COUNT(*) FROM product_items pi WHERE pi.variant_id = v.id AND pi.stock_status = \'in_stock\') AS available
                FROM product_variants v JOIN products p ON p.id = v.product_id
                WHERE v.is_active = 1 AND p.archived_at IS NULL
             ) stock
             WHERE stock.available <= stock.low_stock_threshold
             ORDER BY stock.available ASC, stock.product_name ASC, stock.id ASC
             LIMIT 25'
        )->fetchAll();
        $untracked = (int) $this->pdo->query('SELECT COUNT(*) FROM product_items WHERE stock_status IS NULL')->fetchColumn();
        sendSuccess(200, [
            'byStatus' => $counts,
            'trackedUnits' => array_sum($counts),
            'available' => $counts['in_stock'],
            'untrackedUnits' => $untracked,
            'lowStock' => array_map(static fn (array $row): array => [
                'variantId' => (int) $row['id'],
                'sku' => $row['sku'],
                'label' => variantLabel(
                    $row['ram_gb'] === null ? null : (int) $row['ram_gb'],
                    $row['storage_gb'] === null ? null : (int) $row['storage_gb'],
                    (string) $row['item_condition'],
                    $row['processor']
                ),
                'productId' => (int) $row['product_id'],
                'productName' => $row['product_name'],
                'category' => $row['category'],
                'available' => (int) $row['available'],
                'lowStockThreshold' => (int) $row['low_stock_threshold'],
                'band' => stockBand((int) $row['available'], (int) $row['low_stock_threshold']),
            ], $low),
        ]);
    }

    /** GET /inventory/units */
    public function index(): never
    {
        $user = requireRole(...self::READ_ROLES);
        requireCatalogSchema($this->pdo);
        $pagination = paginationParams();
        $filters = ['pi.stock_status IS NOT NULL'];
        $params = [];
        foreach (['productId' => 'pi.product_id', 'variantId' => 'pi.variant_id'] as $param => $column) {
            if (isset($_GET[$param]) && $_GET[$param] !== '') {
                $filters[] = $column . ' = :' . $param;
                $params[$param] = positiveInt($_GET[$param], $param);
            }
        }
        $status = enumFilter('status', INVENTORY_STATUSES);
        if ($status !== null) {
            $filters[] = 'pi.stock_status = :status';
            $params['status'] = $status;
        }
        $condition = enumFilter('condition', CATALOG_CONDITIONS);
        if ($condition !== null) {
            $filters[] = 'v.item_condition = :condition';
            $params['condition'] = $condition;
        }
        $search = searchTerm();
        if ($search !== null) {
            $filters[] = '(pi.serial_number LIKE :q_serial OR pi.imei LIKE :q_imei OR pi.secondary_imei LIKE :q_imei2
                           OR pi.color LIKE :q_color OR v.sku LIKE :q_vsku OR p.sku LIKE :q_sku OR p.model LIKE :q_model OR p.brand LIKE :q_brand)';
            foreach (['q_serial', 'q_imei', 'q_imei2', 'q_color', 'q_vsku', 'q_sku', 'q_model', 'q_brand'] as $key) {
                $params[$key] = likePattern($search);
            }
        }
        $where = ' WHERE ' . implode(' AND ', $filters);
        $from = ' FROM product_items pi JOIN products p ON p.id = pi.product_id JOIN product_variants v ON v.id = pi.variant_id';
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*)' . $from . $where,
            'SELECT ' . $this->unitColumns() . $from . $where . ' ORDER BY pi.id DESC',
            $params,
            $pagination
        );
        $showCost = $this->canSeeCost($user);
        sendSuccess(200, array_map(fn (array $row): array => $this->presentUnit($row, $showCost), $rows), paginationMeta($pagination, $total));
    }

    /** GET /inventory/units/{id} */
    public function show(int $itemId, int $status = 200): never
    {
        $user = requireRole(...self::READ_ROLES);
        requireCatalogSchema($this->pdo);
        $unit = $this->unitById($itemId, $this->canSeeCost($user));
        $events = $this->pdo->prepare(
            'SELECT e.id, e.event_type, e.from_status, e.to_status, e.reason, e.details, e.created_at, u.full_name AS actor_name
             FROM inventory_events e LEFT JOIN users u ON u.id = e.actor_user_id
             WHERE e.product_item_id = :id ORDER BY e.id DESC LIMIT 100'
        );
        $events->execute(['id' => $itemId]);
        $unit['history'] = array_map(static function (array $row): array {
            $details = $row['details'] === null ? null : json_decode((string) $row['details'], true);
            return [
                'id' => (int) $row['id'],
                'type' => $row['event_type'],
                'fromStatus' => $row['from_status'],
                'toStatus' => $row['to_status'],
                'reason' => $row['reason'],
                'fields' => is_array($details) && isset($details['fields']) && is_array($details['fields']) ? array_values($details['fields']) : [],
                'warrantyId' => is_array($details) && isset($details['warrantyId']) ? (int) $details['warrantyId'] : null,
                'basis' => is_array($details) && isset($details['basis']) && is_string($details['basis']) ? $details['basis'] : null,
                'actorName' => $row['actor_name'],
                'createdAt' => $row['created_at'],
            ];
        }, $events->fetchAll());
        $current = $this->pdo->prepare(
            'SELECT cw.id FROM warranties cw WHERE cw.product_item_id = :id AND ' . warrantyActiveSql('cw') . ' ORDER BY cw.id DESC LIMIT 1'
        );
        $current->execute(['id' => $itemId]);
        $warrantyId = $current->fetchColumn();
        $unit['currentWarrantyId'] = $warrantyId === false ? null : (int) $warrantyId;
        $unit['returnedFaulty'] = $this->returnedFaulty($itemId);
        $unit['allowedTransitions'] = $this->allowedTransitions((string) $unit['stockStatus'], $user, $unit['currentWarrantyId'] !== null, $unit['returnedFaulty']);
        sendSuccess($status, $unit);
    }

    /** POST /inventory/units */
    public function create(): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        $allowed = array_merge(['variantId', 'serialNumber', 'imei', 'secondaryImei'], self::DETAIL_FIELDS);
        $unknown = array_values(array_diff(array_keys($input), $allowed));
        if ($unknown !== []) {
            validateFields([['field' => $unknown[0], 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported field: ' . $unknown[0] . '.']]);
        }
        $variantId = positiveInt($input['variantId'] ?? null, 'variantId');
        $serial = requireIdentifier($input['serialNumber'] ?? null, 'serialNumber', 100);
        $imei = requireIdentifier($input['imei'] ?? null, 'imei', 15);
        $secondary = requireIdentifier($input['secondaryImei'] ?? null, 'secondaryImei', 15);
        if ($serial === null && $imei === null) {
            validateFields([['field' => 'identifier', 'code' => 'REQUIRED', 'message' => 'Provide a serial number, an IMEI, or both.']]);
        }
        if ($imei !== null) {
            assertValidImei($imei);
        }
        if ($secondary !== null) {
            if ($imei === null) {
                validateFields([['field' => 'secondaryImei', 'code' => 'PRIMARY_IMEI_REQUIRED', 'message' => 'Enter the first IMEI before the second one.']]);
            }
            assertValidImei($secondary, 'secondaryImei');
            if ($secondary === $imei) {
                validateFields([['field' => 'secondaryImei', 'code' => 'SAME_AS_PRIMARY', 'message' => 'The second IMEI must differ from the first one.']]);
            }
        }
        $details = $this->detailInput($input, $actor);
        $id = runTransaction($this->pdo, function () use ($variantId, $serial, $imei, $secondary, $details, $actor): int {
            $variant = $this->pdo->prepare(
                'SELECT v.id, v.product_id, v.is_active, p.archived_at FROM product_variants v
                 JOIN products p ON p.id = v.product_id WHERE v.id = :id FOR UPDATE'
            );
            $variant->execute(['id' => $variantId]);
            $row = $variant->fetch();
            if (!$row) {
                validateFields([['field' => 'variantId', 'code' => 'NOT_FOUND', 'message' => 'The selected variant does not exist.']]);
            }
            if ((int) $row['is_active'] !== 1) {
                apiError(409, 'VARIANT_INACTIVE', 'This variant is inactive. Activate it before receiving stock.');
            }
            if ($row['archived_at'] !== null) {
                apiError(409, 'PRODUCT_ARCHIVED', 'This product is archived. Restore it before receiving stock.');
            }
            assertIdentifiersFree($this->pdo, $serial, $imei, $secondary, null);
            $columns = ['product_id' => (int) $row['product_id'], 'variant_id' => $variantId, 'serial_number' => $serial, 'imei' => $imei,
                'secondary_imei' => $secondary, 'stock_status' => 'in_stock'] + $details;
            $names = array_keys($columns);
            $this->pdo->prepare(
                'INSERT INTO product_items (' . implode(', ', $names) . ', status_changed_at) VALUES (:' . implode(', :', $names) . ', UTC_TIMESTAMP())'
            )->execute($columns);
            $id = (int) $this->pdo->lastInsertId();
            recordInventoryEvent($this->pdo, $id, 'received', null, 'in_stock', null, (int) $actor['id']);
            writeAudit($this->pdo, (int) $actor['id'], 'inventory.unit_received', 'product_item', $id, ['variantId' => $variantId]);
            return $id;
        });
        $this->show($id, 201);
    }

    /** PATCH /inventory/units/{id} */
    public function update(int $itemId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        $allowed = array_merge(['variantId'], self::DETAIL_FIELDS);
        $unknown = array_values(array_diff(array_keys($input), $allowed));
        if ($unknown !== [] || $input === []) {
            // Identifiers are not editable here: a wrong serial number or IMEI is
            // corrected by marking the unit unavailable and receiving it again.
            validateFields([['field' => $unknown[0] ?? 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Editable fields: variantId, ' . implode(', ', self::DETAIL_FIELDS) . '.']]);
        }
        $details = $this->detailInput($input, $actor);
        $newVariant = array_key_exists('variantId', $input) ? positiveInt($input['variantId'], 'variantId') : null;
        if ($newVariant !== null && $actor['role'] !== 'manager') {
            apiError(403, 'MANAGER_REQUIRED', 'Only a manager can move a unit to another variant.');
        }
        runTransaction($this->pdo, function () use ($itemId, $details, $newVariant, $actor, $input): void {
            $unit = $this->lockTrackedUnit($itemId);
            if ($newVariant !== null && $newVariant !== (int) $unit['variant_id']) {
                if (in_array($unit['stock_status'], ['reserved', 'sold', 'replaced'], true)) {
                    apiError(409, 'UNIT_NOT_IN_STORE', 'Only units that are in the store can be moved to another variant.');
                }
                $variant = $this->pdo->prepare('SELECT product_id, is_active FROM product_variants WHERE id = :id FOR UPDATE');
                $variant->execute(['id' => $newVariant]);
                $row = $variant->fetch();
                if (!$row || (int) $row['product_id'] !== (int) $unit['product_id']) {
                    validateFields([['field' => 'variantId', 'code' => 'VARIANT_MISMATCH', 'message' => 'Choose a variant of the same product.']]);
                }
                if ((int) $row['is_active'] !== 1) {
                    apiError(409, 'VARIANT_INACTIVE', 'The selected variant is inactive.');
                }
                $details['variant_id'] = $newVariant;
            }
            if ($details === []) {
                return;
            }
            $assignments = array_map(static fn (string $column): string => $column . ' = :' . $column, array_keys($details));
            $this->pdo->prepare('UPDATE product_items SET ' . implode(', ', $assignments) . ' WHERE id = :id')->execute($details + ['id' => $itemId]);
            $fields = array_keys($input);
            recordInventoryEvent($this->pdo, $itemId, 'details_updated', null, null, null, (int) $actor['id'], ['fields' => $fields]);
            writeAudit($this->pdo, (int) $actor['id'], 'inventory.unit_updated', 'product_item', $itemId, ['fields' => $fields]);
        });
        $this->show($itemId);
    }

    /** POST /inventory/units/{id}/status (JSON: status, reason) */
    public function changeStatus(int $itemId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['status', 'reason']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Send status and reason.']]);
        }
        $to = $input['status'] ?? null;
        if (!is_string($to) || !in_array($to, INVENTORY_STATUSES, true)) {
            validateFields([['field' => 'status', 'code' => 'INVALID_VALUE', 'message' => 'Use one of: ' . implode(', ', INVENTORY_STATUSES) . '.']]);
        }
        $reason = requiredString($input, 'reason', 255, 'Reason');
        if (mb_strlen($reason, 'UTF-8') < 3) {
            validateFields([['field' => 'reason', 'code' => 'INVALID_VALUE', 'message' => 'Explain the change in a few words.']]);
        }
        runTransaction($this->pdo, function () use ($itemId, $to, $reason, $actor): void {
            $unit = $this->lockTrackedUnit($itemId);
            $from = (string) $unit['stock_status'];
            if ($from === $to) {
                apiError(409, 'STATUS_UNCHANGED', 'The unit already has this status.');
            }
            if (!inventoryManualTransitionAllowed($from, $to)) {
                apiError(409, 'INVALID_TRANSITION', 'This status change is not allowed here.', [[
                    'field' => 'status',
                    'code' => 'INVALID_TRANSITION',
                    'message' => in_array($to, ['reserved', 'sold', 'replaced', 'returned'], true)
                        ? 'Sales, replacements and returns set this status themselves.'
                        : 'Allowed from ' . $from . ': ' . (implode(', ', INVENTORY_MANUAL_TRANSITIONS[$from] ?? []) ?: 'none') . '.',
                ]]);
            }
            if (inventoryTransitionRequiresManager($from, $to) && $actor['role'] !== 'manager') {
                apiError(403, 'MANAGER_REQUIRED', 'Only a manager decides what happens to a returned unit.');
            }
            if ($to === 'in_stock' && $actor['role'] !== 'manager' && $this->returnedFaulty($itemId)) {
                apiError(403, 'MANAGER_REQUIRED', 'This unit came back from a customer as damaged or faulty. Only a manager can put it back on sale.');
            }
            if ($to === 'in_stock') {
                $active = $this->pdo->prepare('SELECT id FROM warranties cw WHERE cw.product_item_id = :id AND ' . warrantyActiveSql('cw') . ' LIMIT 1 FOR UPDATE');
                $active->execute(['id' => $itemId]);
                if ($active->fetchColumn() !== false) {
                    apiError(409, 'UNIT_UNDER_WARRANTY', 'This unit has an active warranty and cannot be sold again as stock.');
                }
            }
            changeInventoryStatus($this->pdo, $itemId, $from, $to, 'status_changed', $reason, (int) $actor['id']);
            writeAudit($this->pdo, (int) $actor['id'], 'inventory.unit_status_changed', 'product_item', $itemId, ['from' => $from, 'to' => $to]);
        });
        $this->show($itemId);
    }

    /** GET /inventory/legacy-units: older units without a variant or status. */
    public function legacyIndex(): never
    {
        requireRole(...self::LEGACY_READ_ROLES);
        requireCatalogSchema($this->pdo);
        $pagination = paginationParams();
        $filters = ['pi.variant_id IS NULL', 'pi.stock_status IS NULL'];
        $params = [];
        $search = searchTerm();
        if ($search !== null) {
            $filters[] = '(pi.serial_number LIKE :q_serial OR pi.imei LIKE :q_imei OR p.sku LIKE :q_sku OR p.model LIKE :q_model OR p.brand LIKE :q_brand)';
            foreach (['q_serial', 'q_imei', 'q_sku', 'q_model', 'q_brand'] as $key) {
                $params[$key] = likePattern($search);
            }
        }
        $from = ' FROM product_items pi JOIN products p ON p.id = pi.product_id';
        $where = ' WHERE ' . implode(' AND ', $filters);
        [$rows, $total] = paginatedQuery(
            $this->pdo,
            'SELECT COUNT(*)' . $from . $where,
            'SELECT ' . $this->legacyColumns() . $from . $where . ' ORDER BY pi.id',
            $params,
            $pagination
        );
        sendSuccess(200, array_map(fn (array $row): array => $this->presentLegacy($row), $rows), paginationMeta($pagination, $total));
    }

    /** GET /inventory/legacy-units/{id}: one older unit, its history summary and the variants it may join. */
    public function legacyShow(int $itemId): never
    {
        requireRole(...self::LEGACY_READ_ROLES);
        requireCatalogSchema($this->pdo);
        $statement = $this->pdo->prepare(
            'SELECT ' . $this->legacyColumns() . ' FROM product_items pi JOIN products p ON p.id = pi.product_id
             WHERE pi.id = :id AND pi.variant_id IS NULL AND pi.stock_status IS NULL'
        );
        $statement->execute(['id' => $itemId]);
        $row = $statement->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'No untracked unit with this number was found (it may already be linked).');
        }
        $unit = $this->presentLegacy($row);
        $variants = $this->pdo->prepare(
            'SELECT id, sku, item_condition, ram_gb, storage_gb, processor FROM product_variants
             WHERE product_id = :product AND is_active = 1 ORDER BY id'
        );
        $variants->execute(['product' => $unit['productId']]);
        $unit['variants'] = array_map(static fn (array $variant): array => [
            'id' => (int) $variant['id'],
            'sku' => $variant['sku'],
            'condition' => $variant['item_condition'],
            'label' => variantLabel(
                $variant['ram_gb'] === null ? null : (int) $variant['ram_gb'],
                $variant['storage_gb'] === null ? null : (int) $variant['storage_gb'],
                (string) $variant['item_condition'],
                $variant['processor']
            ),
        ], $variants->fetchAll());
        sendSuccess(200, $unit);
    }

    /**
     * POST /inventory/legacy-units/{id}/link (JSON: variantId, status, reason, confirm)
     * Manager only. The starting status comes from the unit's history, checked
     * under locks: issued as a finalized warranty replacement -> replaced; any
     * warranty (active, expired, revoked or transferred) -> sold. Only a unit
     * without such history may be given one of the everyday statuses, chosen
     * by the manager. Warranties, claims, repairs and replacements are not
     * changed. Records an inventory event and an audit entry.
     */
    public function linkLegacy(int $itemId): never
    {
        $actor = requireRole('manager');
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['variantId', 'status', 'reason', 'confirm']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Send variantId, status, reason and confirm.']]);
        }
        $variantId = positiveInt($input['variantId'] ?? null, 'variantId');
        $requested = $input['status'] ?? null;
        if ($requested !== null && (!is_string($requested) || !in_array($requested, INVENTORY_STATUSES, true))) {
            validateFields([['field' => 'status', 'code' => 'INVALID_VALUE', 'message' => 'Use one of: ' . implode(', ', INVENTORY_STATUSES) . '.']]);
        }
        $reason = requiredString($input, 'reason', 255, 'Reason');
        if (mb_strlen($reason, 'UTF-8') < 3) {
            validateFields([['field' => 'reason', 'code' => 'INVALID_VALUE', 'message' => 'Explain the change in a few words.']]);
        }
        if (($input['confirm'] ?? null) !== true) {
            validateFields([['field' => 'confirm', 'code' => 'CONFIRMATION_REQUIRED', 'message' => 'Confirm that you have checked the unit and its history.']]);
        }
        runTransaction($this->pdo, function () use ($itemId, $variantId, $requested, $reason, $actor): void {
            $unit = $this->pdo->prepare('SELECT id, product_id, variant_id, stock_status FROM product_items WHERE id = :id FOR UPDATE');
            $unit->execute(['id' => $itemId]);
            $row = $unit->fetch();
            if (!$row) {
                apiError(404, 'NOT_FOUND', 'The requested unit was not found.');
            }
            if ($row['variant_id'] !== null || $row['stock_status'] !== null) {
                apiError(409, 'UNIT_ALREADY_TRACKED', 'This unit is already linked to a variant.');
            }
            $variant = $this->pdo->prepare('SELECT product_id, is_active FROM product_variants WHERE id = :id FOR UPDATE');
            $variant->execute(['id' => $variantId]);
            $variantRow = $variant->fetch();
            if (!$variantRow || (int) $variantRow['product_id'] !== (int) $row['product_id']) {
                validateFields([['field' => 'variantId', 'code' => 'VARIANT_MISMATCH', 'message' => 'Choose a variant of the same product.']]);
            }
            if ((int) $variantRow['is_active'] !== 1) {
                apiError(409, 'VARIANT_INACTIVE', 'This variant is not active.');
            }
            [$fixed, $basis] = $this->legacyHistory($itemId, true);
            if ($fixed !== null) {
                if ($requested !== null && $requested !== $fixed) {
                    apiError(409, 'LEGACY_STATUS_FIXED', 'This unit has warranty history, so its status comes from that history.', [[
                        'field' => 'status',
                        'code' => 'LEGACY_STATUS_FIXED',
                        'message' => 'This unit can only be linked as ' . $fixed . '.',
                    ]]);
                }
                $to = $fixed;
            } else {
                if ($requested === null) {
                    validateFields([['field' => 'status', 'code' => 'REQUIRED', 'message' => 'Choose the unit\'s current status.']]);
                }
                if (!in_array($requested, self::LEGACY_CHOOSABLE_STATUSES, true)) {
                    validateFields([['field' => 'status', 'code' => 'INVALID_VALUE', 'message' => 'Use one of: ' . implode(', ', self::LEGACY_CHOOSABLE_STATUSES) . '.']]);
                }
                $to = $requested;
            }
            $update = $this->pdo->prepare(
                'UPDATE product_items SET variant_id = :variant, stock_status = :status, status_changed_at = UTC_TIMESTAMP()
                 WHERE id = :id AND variant_id IS NULL AND stock_status IS NULL'
            );
            $update->execute(['variant' => $variantId, 'status' => $to, 'id' => $itemId]);
            if ($update->rowCount() !== 1) {
                apiError(409, 'UNIT_ALREADY_TRACKED', 'This unit is already linked to a variant.');
            }
            recordInventoryEvent($this->pdo, $itemId, 'legacy_linked', null, $to, $reason, (int) $actor['id'], ['variantId' => $variantId, 'basis' => $basis]);
            writeAudit($this->pdo, (int) $actor['id'], 'inventory.legacy_unit_linked', 'product_item', $itemId, ['variantId' => $variantId, 'status' => $to, 'basis' => $basis]);
        });
        $this->show($itemId);
    }

    /* -------------------------------------------------------------- helpers */

    /**
     * [fixed status or null, basis] from an older unit's history. With $lock the
     * rows are read with locks (inside the linking transaction).
     */
    private function legacyHistory(int $itemId, bool $lock): array
    {
        $suffix = $lock ? ' LOCK IN SHARE MODE' : '';
        $issued = $this->pdo->prepare("SELECT COUNT(*) FROM replacements WHERE replacement_product_item_id = :id AND status = 'finalized'" . $suffix);
        $issued->execute(['id' => $itemId]);
        if ((int) $issued->fetchColumn() > 0) {
            return ['replaced', 'issued_as_replacement'];
        }
        $warranties = $this->pdo->prepare('SELECT COUNT(*) FROM warranties WHERE product_item_id = :id' . $suffix);
        $warranties->execute(['id' => $itemId]);
        if ((int) $warranties->fetchColumn() > 0) {
            return ['sold', 'warranty_history'];
        }
        return [null, 'no_history'];
    }

    private function legacyColumns(): string
    {
        return 'pi.id, pi.product_id, pi.serial_number, pi.imei, pi.created_at,
                p.sku AS product_sku, p.brand, p.model, COALESCE(p.name, CONCAT(p.brand, \' \', p.model)) AS product_name,
                (SELECT COUNT(*) FROM warranties w WHERE w.product_item_id = pi.id) AS warranty_count,
                (SELECT COUNT(*) FROM warranties w WHERE w.product_item_id = pi.id AND ' . warrantyActiveSql('w') . ') AS active_warranty_count,
                (SELECT COUNT(*) FROM replacements r WHERE r.replacement_product_item_id = pi.id AND r.status = \'finalized\') AS issued_count,
                (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = pi.product_id AND v.is_active = 1) AS active_variants';
    }

    private function presentLegacy(array $row): array
    {
        $issued = (int) $row['issued_count'] > 0;
        $warrantyCount = (int) $row['warranty_count'];
        [$fixed, $basis] = $issued ? ['replaced', 'issued_as_replacement'] : ($warrantyCount > 0 ? ['sold', 'warranty_history'] : [null, 'no_history']);
        return [
            'id' => (int) $row['id'],
            'productId' => (int) $row['product_id'],
            'productName' => $row['product_name'],
            'productSku' => $row['product_sku'],
            'brand' => $row['brand'],
            'model' => $row['model'],
            'serialNumber' => $row['serial_number'],
            'imei' => $row['imei'],
            'createdAt' => $row['created_at'],
            // Counts only: no customer is identified here.
            'warrantyCount' => $warrantyCount,
            'activeWarrantyCount' => (int) $row['active_warranty_count'],
            'issuedAsReplacement' => $issued,
            'activeVariants' => (int) $row['active_variants'],
            'linkBasis' => $basis,
            'linkStatus' => $fixed,
            'allowedStatuses' => $fixed !== null ? [$fixed] : self::LEGACY_CHOOSABLE_STATUSES,
        ];
    }

    private function detailInput(array $input, array $actor): array
    {
        $data = [];
        if (array_key_exists('color', $input)) {
            $data['color'] = optionalString($input, 'color', 40, 'Colour');
        }
        if (array_key_exists('acquiredOn', $input)) {
            $data['acquired_on'] = validDate($input['acquiredOn'], 'acquiredOn', false);
            if ($data['acquired_on'] !== null && $data['acquired_on'] > businessToday()) {
                validateFields([['field' => 'acquiredOn', 'code' => 'DATE_IN_FUTURE', 'message' => 'The acquisition date cannot be in the future.']]);
            }
        }
        if (array_key_exists('acquisitionSource', $input)) {
            $source = $input['acquisitionSource'];
            if ($source !== null && (!is_string($source) || !in_array($source, INVENTORY_ACQUISITION_SOURCES, true))) {
                validateFields([['field' => 'acquisitionSource', 'code' => 'INVALID_VALUE', 'message' => 'Use one of: ' . implode(', ', INVENTORY_ACQUISITION_SOURCES) . '.']]);
            }
            $data['acquisition_source'] = $source;
        }
        if (array_key_exists('acquisitionCost', $input)) {
            if ($actor['role'] !== 'manager') {
                apiError(403, 'MANAGER_REQUIRED', 'Only a manager records acquisition costs.');
            }
            $data['acquisition_cost'] = centsToDecimal(parseMoneyCents($input['acquisitionCost'], 'acquisitionCost', false, true));
        }
        if (array_key_exists('supplierReference', $input)) {
            $data['supplier_reference'] = optionalString($input, 'supplierReference', 100, 'Supplier reference');
        }
        if (array_key_exists('notes', $input)) {
            $data['notes'] = optionalString($input, 'notes', 500, 'Notes');
        }
        return $data;
    }

    private function canSeeCost(array $user): bool
    {
        return in_array($user['role'], ['manager', 'administrator'], true);
    }

    private function lockTrackedUnit(int $itemId): array
    {
        $statement = $this->pdo->prepare('SELECT id, product_id, variant_id, stock_status FROM product_items WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $itemId]);
        $unit = $statement->fetch();
        if (!$unit) {
            apiError(404, 'NOT_FOUND', 'The requested unit was not found.');
        }
        if ($unit['stock_status'] === null) {
            apiError(409, 'UNIT_NOT_TRACKED', 'This unit was registered before inventory tracking and has no stock status.');
        }
        return $unit;
    }

    /** Statuses this user may choose next for a unit (for the status menu). */
    private function allowedTransitions(string $from, array $user, bool $underWarranty, bool $returnedFaulty = false): array
    {
        if (!in_array($user['role'], self::WRITE_ROLES, true)) {
            return [];
        }
        if (inventoryTransitionRequiresManager($from, '') && $user['role'] !== 'manager') {
            return [];
        }
        return array_values(array_filter(
            INVENTORY_MANUAL_TRANSITIONS[$from] ?? [],
            static fn (string $to): bool => !($to === 'in_stock' && ($underWarranty || ($returnedFaulty && $user['role'] !== 'manager')))
        ));
    }

    /**
     * True when the unit's last customer return was inspected as damaged or
     * faulty and it has not been sold since: putting it back on sale (by any
     * route, such as damaged -> unavailable -> in stock) is a manager decision.
     */
    private function returnedFaulty(int $itemId): bool
    {
        if (!returnsEnabled($this->pdo)) {
            return false;
        }
        $last = $this->pdo->prepare(
            "SELECT r.inspection_result FROM return_requests r JOIN order_item_units u ON u.id = r.order_item_unit_id
             WHERE u.product_item_id = :id AND r.inspection_result IS NOT NULL
               AND NOT EXISTS (SELECT 1 FROM order_item_units later WHERE later.product_item_id = u.product_item_id AND later.id > u.id)
             ORDER BY r.id DESC LIMIT 1"
        );
        $last->execute(['id' => $itemId]);
        return in_array($last->fetchColumn(), ['damaged', 'faulty'], true);
    }

    private function unitColumns(): string
    {
        return 'pi.id, pi.product_id, pi.variant_id, pi.serial_number, pi.imei, pi.secondary_imei, pi.color, pi.stock_status,
                pi.acquired_on, pi.acquisition_source, pi.acquisition_cost, pi.supplier_reference, pi.notes,
                pi.status_changed_at, pi.created_at,
                p.sku AS product_sku, p.brand, p.model, p.category, COALESCE(p.name, CONCAT(p.brand, \' \', p.model)) AS product_name,
                v.sku AS variant_sku, v.item_condition, v.ram_gb, v.storage_gb, v.processor';
    }

    private function unitById(int $itemId, bool $showCost): array
    {
        $statement = $this->pdo->prepare(
            'SELECT ' . $this->unitColumns() . ' FROM product_items pi
             JOIN products p ON p.id = pi.product_id
             JOIN product_variants v ON v.id = pi.variant_id
             WHERE pi.id = :id AND pi.stock_status IS NOT NULL'
        );
        $statement->execute(['id' => $itemId]);
        $row = $statement->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'The requested inventory unit was not found.');
        }
        return $this->presentUnit($row, $showCost);
    }

    private function presentUnit(array $row, bool $showCost): array
    {
        $ram = $row['ram_gb'] === null ? null : (int) $row['ram_gb'];
        $storage = $row['storage_gb'] === null ? null : (int) $row['storage_gb'];
        return [
            'id' => (int) $row['id'],
            'productId' => (int) $row['product_id'],
            'productName' => $row['product_name'],
            'productSku' => $row['product_sku'],
            'brand' => $row['brand'],
            'model' => $row['model'],
            'category' => $row['category'],
            'variantId' => (int) $row['variant_id'],
            'variantSku' => $row['variant_sku'],
            'variantLabel' => variantLabel($ram, $storage, (string) $row['item_condition'], $row['processor']),
            'condition' => $row['item_condition'],
            'serialNumber' => $row['serial_number'],
            'imei' => $row['imei'],
            'secondaryImei' => $row['secondary_imei'],
            'color' => $row['color'],
            'stockStatus' => $row['stock_status'],
            'acquiredOn' => $row['acquired_on'],
            'acquisitionSource' => $row['acquisition_source'],
            // Internal cost: managers and administrators only.
            'acquisitionCost' => $showCost && $row['acquisition_cost'] !== null ? centsToDecimal(decimalToCents($row['acquisition_cost'])) : null,
            'supplierReference' => $row['supplier_reference'],
            'notes' => $row['notes'],
            'statusChangedAt' => $row['status_changed_at'],
            'createdAt' => $row['created_at'],
        ];
    }
}
