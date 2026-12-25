<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/commerce.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/AccountController.php';

/*
 * Store administration (Lab 06 Phase 6C-6D).
 *
 *   GET/PUT  /admin/store-settings          administrator
 *   GET      /admin/delivery-zones          administrator, manager
 *   POST     /admin/delivery-zones          administrator
 *   PATCH    /admin/delivery-zones/{id}     administrator
 *   GET      /account-link-reviews          manager, administrator (read)
 *   POST     /account-link-reviews/{id}/decision   manager
 */
final class StoreAdminController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function settings(): never
    {
        requireRole('administrator');
        requireSchemaFeature(storefrontEnabled($this->pdo), '011_storefront_customers.sql', 'Store settings');
        $stored = [];
        foreach ($this->pdo->query('SELECT setting_key, setting_value, updated_at FROM store_settings')->fetchAll() as $row) {
            $stored[$row['setting_key']] = $row;
        }
        $settings = [];
        foreach (STORE_SETTING_RULES as $key => $rule) {
            $settings[] = [
                'key' => $key,
                'value' => array_key_exists($key, $stored) ? $stored[$key]['setting_value'] : STORE_SETTING_DEFAULTS[$key],
                'isDefault' => !array_key_exists($key, $stored),
                'maxLength' => $rule['max'],
                'updatedAt' => isset($stored[$key]) ? isoUtc($stored[$key]['updated_at']) : null,
            ];
        }
        sendSuccess(200, $settings, ['demoPayments' => demoPaymentsEnabled(), 'returnWindowDays' => RETURN_WINDOW_DAYS, 'reservationHours' => ORDER_RESERVATION_HOURS]);
    }

    /** PUT /admin/store-settings {settings: {key: value|null}}: null restores the default. */
    public function updateSettings(): never
    {
        $user = requireRole('administrator');
        requireSchemaFeature(storefrontEnabled($this->pdo), '011_storefront_customers.sql', 'Store settings');
        $input = readJsonBody();
        $values = $input['settings'] ?? null;
        if (is_object($values)) {
            $values = get_object_vars($values);
        }
        if (array_keys($input) !== ['settings'] || !is_array($values) || $values === [] || array_is_list($values)) {
            validateFields([['field' => 'settings', 'code' => 'INVALID_VALUE', 'message' => 'Provide settings as an object of key: value.']]);
        }
        $clean = [];
        foreach ($values as $key => $value) {
            $rule = STORE_SETTING_RULES[$key] ?? null;
            if ($rule === null) {
                validateFields([['field' => 'settings.' . $key, 'code' => 'UNKNOWN_SETTING', 'message' => 'Unknown setting.']]);
            }
            if ($value === null || (is_string($value) && trim($value) === '')) {
                $clean[$key] = null;
                continue;
            }
            if (!is_string($value) || mb_strlen(trim($value)) > $rule['max']) {
                validateFields([['field' => 'settings.' . $key, 'code' => 'INVALID_VALUE', 'message' => 'Text of at most ' . $rule['max'] . ' characters.']]);
            }
            $value = trim($value);
            if (!empty($rule['phone']) && normalizePhone($value) === null) {
                validateFields([['field' => 'settings.' . $key, 'code' => 'INVALID_PHONE', 'message' => 'Enter a phone number with 7 to 15 digits, including the country code.']]);
            }
            if (!empty($rule['email']) && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                validateFields([['field' => 'settings.' . $key, 'code' => 'INVALID_EMAIL', 'message' => 'Enter a valid email address.']]);
            }
            $clean[$key] = $value;
        }
        runTransaction($this->pdo, function () use ($clean, $user): void {
            $upsert = $this->pdo->prepare(
                'INSERT INTO store_settings (setting_key, setting_value, updated_by) VALUES (:k, :v, :u)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
            );
            $delete = $this->pdo->prepare('DELETE FROM store_settings WHERE setting_key = :k');
            foreach ($clean as $key => $value) {
                if ($value === null) {
                    $delete->execute(['k' => $key]);
                } else {
                    $upsert->execute(['k' => $key, 'v' => $value, 'u' => (int) $user['id']]);
                }
            }
            writeAudit($this->pdo, (int) $user['id'], 'store.settings_updated', 'store_settings', null, ['keys' => array_keys($clean)]);
        });
        $this->settings();
    }

    public function zones(): never
    {
        requireRole('administrator', 'manager');
        requireSchemaFeature(storefrontEnabled($this->pdo), '011_storefront_customers.sql', 'Delivery zones');
        $rows = $this->pdo->query(
            'SELECT z.*, (SELECT COUNT(*) FROM orders o WHERE o.delivery_zone_id = z.id) AS orders FROM delivery_zones z ORDER BY z.sort_order, z.name_en'
        )->fetchAll();
        sendSuccess(200, array_map([$this, 'presentZone'], $rows));
    }

    public function createZone(): never
    {
        $user = requireRole('administrator');
        requireSchemaFeature(storefrontEnabled($this->pdo), '011_storefront_customers.sql', 'Delivery zones');
        $data = $this->zoneInput(readJsonBody(), true);
        $id = runTransaction($this->pdo, function () use ($data, $user): int {
            $columns = array_keys($data);
            $this->pdo->prepare('INSERT INTO delivery_zones (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($data);
            $id = (int) $this->pdo->lastInsertId();
            writeAudit($this->pdo, (int) $user['id'], 'store.delivery_zone_created', 'delivery_zone', $id, ['fee' => $data['fee']]);
            return $id;
        });
        $this->showZone($id, 201);
    }

    public function updateZone(int $zoneId): never
    {
        $user = requireRole('administrator');
        requireSchemaFeature(storefrontEnabled($this->pdo), '011_storefront_customers.sql', 'Delivery zones');
        $data = $this->zoneInput(readJsonBody(), false, $zoneId);
        runTransaction($this->pdo, function () use ($zoneId, $data, $user): void {
            $lock = $this->pdo->prepare('SELECT id, fee FROM delivery_zones WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $zoneId]);
            $old = $lock->fetch();
            if (!$old) {
                apiError(404, 'NOT_FOUND', 'The requested delivery zone was not found.');
            }
            if ($data !== []) {
                $sets = implode(', ', array_map(static fn (string $c): string => $c . ' = :' . $c, array_keys($data)));
                $this->pdo->prepare('UPDATE delivery_zones SET ' . $sets . ' WHERE id = :id')->execute($data + ['id' => $zoneId]);
            }
            writeAudit($this->pdo, (int) $user['id'], 'store.delivery_zone_updated', 'delivery_zone', $zoneId, ['fields' => array_keys($data), 'oldFee' => $old['fee']]);
        });
        $this->showZone($zoneId, 200);
    }

    public function linkReviews(): never
    {
        requireRole('manager', 'administrator');
        requireCommerceSchema($this->pdo);
        $status = enumFilter('status', ['pending', 'approved', 'rejected']) ?? 'pending';
        $statement = $this->pdo->prepare(
            'SELECT r.*, u.full_name AS account_name, u.email AS account_email, c.full_name AS store_name, c.email AS store_email, c.phone AS store_phone,
                    c.user_id AS store_user_id, o.order_number, d.full_name AS decided_by_name
             FROM account_link_reviews r JOIN users u ON u.id = r.user_id JOIN customers c ON c.id = r.customer_id
             LEFT JOIN orders o ON o.id = r.order_id LEFT JOIN users d ON d.id = r.decided_by WHERE r.status = :s ORDER BY r.created_at DESC LIMIT 100'
        );
        $statement->execute(['s' => $status]);
        sendSuccess(200, array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'reason' => $r['reason'],
            'status' => $r['status'],
            'account' => ['userId' => (int) $r['user_id'], 'name' => $r['account_name'], 'email' => $r['account_email']],
            'storeCustomer' => ['id' => (int) $r['customer_id'], 'name' => $r['store_name'], 'email' => $r['store_email'], 'phone' => $r['store_phone'],
                'linkedToAnotherAccount' => $r['store_user_id'] !== null && (int) $r['store_user_id'] !== (int) $r['user_id']],
            'orderNumber' => $r['order_number'],
            'decidedBy' => $r['decided_by_name'],
            'decisionNote' => $r['decision_note'],
            'createdAt' => isoUtc($r['created_at']),
        ], $statement->fetchAll()));
    }

    /** POST /account-link-reviews/{id}/decision {decision, note}: approving links the store purchases to the account. */
    public function decideLinkReview(int $reviewId): never
    {
        $user = requireRole('manager');
        requireCommerceSchema($this->pdo);
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['decision', 'note']) !== [] || !in_array($input['decision'] ?? null, ['approve', 'reject'], true)) {
            validateFields([['field' => 'decision', 'code' => 'INVALID_VALUE', 'message' => 'Provide decision (approve or reject) and a note.']]);
        }
        $note = requiredString($input, 'note', 255, 'A note on how the identity was checked');
        runTransaction($this->pdo, function () use ($reviewId, $input, $note, $user): void {
            $lock = $this->pdo->prepare('SELECT * FROM account_link_reviews WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $reviewId]);
            $review = $lock->fetch();
            if (!$review) {
                apiError(404, 'NOT_FOUND', 'The requested review was not found.');
            }
            if ($review['status'] !== 'pending') {
                apiError(409, 'INVALID_STATE', 'This review was already decided.');
            }
            $approve = $input['decision'] === 'approve';
            if ($approve) {
                $store = $this->pdo->prepare('SELECT user_id, merged_into_customer_id FROM customers WHERE id = :id FOR UPDATE');
                $store->execute(['id' => (int) $review['customer_id']]);
                $storeRow = $store->fetch();
                if ($storeRow['merged_into_customer_id'] !== null || ($storeRow['user_id'] !== null && (int) $storeRow['user_id'] !== (int) $review['user_id'])) {
                    apiError(409, 'CANNOT_APPROVE', 'This store record already belongs to another online account. It cannot be moved here.');
                }
                $own = customerProfileId($this->pdo, (int) $review['user_id']);
                if ($own === null) {
                    $this->pdo->prepare('UPDATE customers SET user_id = :u WHERE id = :c AND user_id IS NULL')->execute(['u' => (int) $review['user_id'], 'c' => (int) $review['customer_id']]);
                } elseif ($own !== (int) $review['customer_id']) {
                    mergeCustomerInto($this->pdo, (int) $review['customer_id'], $own, (int) $user['id'], 'manager_review_' . $reviewId);
                }
            }
            $this->pdo->prepare('UPDATE account_link_reviews SET status = :s, decided_by = :u, decided_at = UTC_TIMESTAMP(), decision_note = :n WHERE id = :id')
                ->execute(['s' => $approve ? 'approved' : 'rejected', 'u' => (int) $user['id'], 'n' => $note, 'id' => $reviewId]);
            writeAudit($this->pdo, (int) $user['id'], $approve ? 'purchase_link.review_approved' : 'purchase_link.review_rejected', 'account_link_review', $reviewId);
            notify($this->pdo, personalRecipient((int) $review['user_id']), $approve ? 'account_link.approved' : 'account_link.rejected', 'order',
                'link-review:' . $reviewId . ':decided', 'account_link_review', $reviewId, ['decision' => $approve ? 'approved' : 'rejected']);
        });
        sendSuccess(200, ['id' => $reviewId, 'decision' => $input['decision'] === 'approve' ? 'approved' : 'rejected']);
    }

    private function zoneInput(array $input, bool $creating, ?int $zoneId = null): array
    {
        $allowed = ['nameEn', 'nameSo', 'fee', 'isActive', 'isDemo', 'sortOrder'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Use nameEn, nameSo, fee, isActive, isDemo and sortOrder.']]);
        }
        $data = [];
        if ($creating || array_key_exists('nameEn', $input)) {
            $data['name_en'] = requiredString($input, 'nameEn', 80, 'English name');
        }
        if ($creating || array_key_exists('nameSo', $input)) {
            $data['name_so'] = requiredString($input, 'nameSo', 80, 'Somali name');
        }
        if ($creating || array_key_exists('fee', $input)) {
            $fee = parseMoneyCents($input['fee'] ?? null, 'fee', true, true);
            if ($fee > 100000) {
                validateFields([['field' => 'fee', 'code' => 'PRICE_TOO_HIGH', 'message' => 'A delivery fee may not exceed 1000.00.']]);
            }
            $data['fee'] = centsToDecimal($fee);
        }
        if (array_key_exists('isActive', $input)) {
            $data['is_active'] = boolParam($input['isActive'], 'isActive') ? 1 : 0;
        }
        if (array_key_exists('isDemo', $input)) {
            $data['is_demo'] = boolParam($input['isDemo'], 'isDemo') ? 1 : 0;
        }
        if (array_key_exists('sortOrder', $input)) {
            $sort = filter_var($input['sortOrder'], FILTER_VALIDATE_INT);
            if ($sort === false || $sort < 0 || $sort > 1000) {
                validateFields([['field' => 'sortOrder', 'code' => 'INVALID_VALUE', 'message' => 'Use a number from 0 to 1000.']]);
            }
            $data['sort_order'] = $sort;
        }
        if (isset($data['name_en'])) {
            $dup = $this->pdo->prepare('SELECT id FROM delivery_zones WHERE name_en = :n');
            $dup->execute(['n' => $data['name_en']]);
            $existing = $dup->fetchColumn();
            if ($existing !== false && ($creating || (int) $existing !== $zoneId)) {
                apiError(409, 'DUPLICATE_ZONE', 'A delivery zone with this name already exists.');
            }
        }
        return $data;
    }

    private function showZone(int $zoneId, int $status): never
    {
        $statement = $this->pdo->prepare('SELECT z.*, (SELECT COUNT(*) FROM orders o WHERE o.delivery_zone_id = z.id) AS orders FROM delivery_zones z WHERE z.id = :id');
        $statement->execute(['id' => $zoneId]);
        sendSuccess($status, $this->presentZone($statement->fetch()));
    }

    private function presentZone(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'nameEn' => $row['name_en'],
            'nameSo' => $row['name_so'],
            'fee' => centsToDecimal(decimalToCents($row['fee'])),
            'isActive' => (int) $row['is_active'] === 1,
            'isDemo' => (int) $row['is_demo'] === 1,
            'sortOrder' => (int) $row['sort_order'],
            'orders' => (int) $row['orders'],
            'updatedAt' => isoUtc($row['updated_at']),
        ];
    }
}
