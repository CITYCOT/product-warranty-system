<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../helpers/schema.php';
require_once __DIR__ . '/../helpers/mailer.php';
require_once __DIR__ . '/../helpers/email_templates.php';
require_once __DIR__ . '/../helpers/notifications.php';
require_once __DIR__ . '/../helpers/commerce.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/PasswordRecoveryController.php';

/*
 * Customer accounts on the online store (Lab 06 Phase 6D).
 *
 *   POST /auth/register                 public: creates a CUSTOMER account only
 *   POST /auth/verify-email             public: confirms the email address
 *   POST /me/email-verification         signed in: sends a new confirmation link
 *   /me/addresses, /me/wishlist, /me/cart, /me/devices, /me/purchase-links
 *
 * Registration never reveals whether an email address already has an
 * account: every accepted request gets the same 202 answer, the password is
 * hashed in both cases (similar timing) and the email work happens after the
 * response. A known address receives a notice instead of a second account.
 * Confirmation links carry 32 random bytes in the URL fragment; only the
 * SHA-256 hash is stored, links expire and are single use.
 */
final class AccountController
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function register(): never
    {
        requireJsonContentType();
        requireSchemaFeature(storefrontEnabled($this->pdo), '011_storefront_customers.sql', 'Customer registration');
        $configError = mailConfigurationError();
        if ($configError !== null) {
            error_log('[Dammaanad API ' . requestId() . '] Registration unavailable: ' . $configError);
            apiError(503, 'REGISTRATION_UNAVAILABLE', 'Registration is not available right now. Visit the store or try again later.');
        }
        $input = readJsonBody();
        $allowed = ['fullName', 'email', 'phone', 'password', 'passwordConfirm', 'language'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            // A role, roleId or any other field is refused: public sign-up only creates customers.
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide fullName, email, phone, password, passwordConfirm and language only.']]);
        }
        $errors = [];
        $fullName = is_string($input['fullName'] ?? null) ? trim($input['fullName']) : '';
        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 160) {
            $errors[] = ['field' => 'fullName', 'code' => 'INVALID_VALUE', 'message' => 'Enter your full name (2 to 160 characters).'];
        }
        $emailValue = $input['email'] ?? null;
        $email = is_string($emailValue) ? strtolower(trim($emailValue)) : '';
        if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = ['field' => 'email', 'code' => 'INVALID_EMAIL', 'message' => 'Enter a valid email address.'];
        }
        $phone = normalizePhone($input['phone'] ?? null);
        if ($phone === null) {
            $errors[] = ['field' => 'phone', 'code' => 'INVALID_PHONE', 'message' => 'Enter a phone number with 7 to 15 digits.'];
        }
        $password = $input['password'] ?? null;
        $errors = array_merge($errors, passwordPolicyErrors($password, $email, 'password'));
        if (!is_string($input['passwordConfirm'] ?? null) || !is_string($password) || !hash_equals($password, $input['passwordConfirm'])) {
            $errors[] = ['field' => 'passwordConfirm', 'code' => 'PASSWORD_MISMATCH', 'message' => 'The two passwords do not match.'];
        }
        if ($errors !== []) {
            validateFields($errors);
        }
        $language = ($input['language'] ?? 'so') === 'en' ? 'en' : 'so';
        $ip = clientIp();
        if ($ip !== null && countRecentAudit($this->pdo, 'auth.register_requested', ['ip_address' => $ip], 60) >= REGISTRATION_MAX_PER_IP) {
            throttleError('REGISTRATION_THROTTLED', 'Too many registrations from this network. Try again later.', 60);
        }
        // Hash first in every case, so a known address does not answer faster.
        $hash = password_hash((string) $password, PASSWORD_DEFAULT);
        writeAudit($this->pdo, null, 'auth.register_requested', 'user', null);
        $existing = $this->pdo->prepare('SELECT id, full_name, email, preferred_language FROM users WHERE email = :email LIMIT 1');
        $existing->execute(['email' => $email]);
        $known = $existing->fetch() ?: null;
        $newUser = null;
        if ($known === null) {
            try {
                $newUser = runTransaction($this->pdo, function () use ($fullName, $email, $phone, $hash, $language): array {
                    $role = $this->pdo->query("SELECT id FROM roles WHERE name = 'customer'")->fetchColumn();
                    if ($role === false) {
                        throw new RuntimeException('Customer role missing.');
                    }
                    $this->pdo->prepare(
                        'INSERT INTO users (role_id, full_name, email, password_hash, is_active, preferred_language, self_registered_at)
                         VALUES (:role, :name, :email, :hash, 1, :language, UTC_TIMESTAMP())'
                    )->execute(['role' => (int) $role, 'name' => $fullName, 'email' => $email, 'hash' => $hash, 'language' => $language]);
                    $userId = (int) $this->pdo->lastInsertId();
                    $this->pdo->prepare('INSERT INTO customers (user_id, full_name, phone, email) VALUES (:user, :name, :phone, :email)')
                        ->execute(['user' => $userId, 'name' => $fullName, 'phone' => $phone, 'email' => $email]);
                    $customerId = (int) $this->pdo->lastInsertId();
                    writeAudit($this->pdo, $userId, 'auth.registered', 'user', $userId, ['customerId' => $customerId]);
                    return ['id' => $userId, 'full_name' => $fullName, 'email' => $email];
                });
            } catch (PDOException $exception) {
                if (!conflictFrom($exception)) {
                    throw $exception;
                }
                $existing->execute(['email' => $email]);
                $known = $existing->fetch() ?: null; // registered meanwhile: treat as known
            }
        }
        finishResponse(202, ['data' => [
            'accepted' => true,
            'message' => 'Check your email. If this address can be used, we have sent a link to confirm it. Then sign in.',
            'expiresInHours' => EMAIL_VERIFICATION_TTL_HOURS,
        ]]);
        if ($newUser !== null) {
            $this->sendVerification($newUser, $language, $ip);
        } elseif ($known !== null) {
            $this->sendAccountExistsNotice($known);
        }
        exit;
    }

    public function verifyEmail(): never
    {
        requireJsonContentType();
        requireSchemaFeature(storefrontEnabled($this->pdo), '011_storefront_customers.sql', 'Email confirmation');
        $ip = clientIp();
        if ($ip !== null && countRecentAudit($this->pdo, 'auth.email_verification_failed', ['ip_address' => $ip], 60) >= 20) {
            throttleError('RATE_LIMITED', 'Too many attempts. Try again later.', 60);
        }
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['token']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide token only.']]);
        }
        $token = $input['token'] ?? null;
        $result = null;
        if (is_string($token) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) === 1) {
            $result = runTransaction($this->pdo, function () use ($token): ?array {
                $find = $this->pdo->prepare(
                    'SELECT t.id, t.user_id, u.email_verified_at FROM email_verification_tokens t JOIN users u ON u.id = t.user_id
                     WHERE t.token_hash = :hash AND t.used_at IS NULL AND t.invalidated_at IS NULL AND t.expires_at > UTC_TIMESTAMP() AND u.is_active = 1
                     FOR UPDATE'
                );
                $find->execute(['hash' => hash('sha256', $token)]);
                $row = $find->fetch();
                if (!$row) {
                    return null;
                }
                $this->pdo->prepare('UPDATE email_verification_tokens SET used_at = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => (int) $row['id']]);
                $this->pdo->prepare('UPDATE email_verification_tokens SET invalidated_at = UTC_TIMESTAMP() WHERE user_id = :user AND used_at IS NULL AND invalidated_at IS NULL')
                    ->execute(['user' => (int) $row['user_id']]);
                $this->pdo->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, UTC_TIMESTAMP()) WHERE id = :id')->execute(['id' => (int) $row['user_id']]);
                writeAudit($this->pdo, (int) $row['user_id'], 'auth.email_verified', 'user', (int) $row['user_id']);
                return ['userId' => (int) $row['user_id']];
            });
        }
        if ($result === null) {
            writeAudit($this->pdo, null, 'auth.email_verification_failed', 'user', null);
            apiError(410, 'VERIFICATION_LINK_INVALID', 'This confirmation link is invalid, already used or expired. Sign in to request a new one.');
        }
        sendSuccess(200, ['emailVerified' => true]);
    }

    /** POST /me/email-verification: a new confirmation link for the signed-in account. */
    public function resendVerification(): never
    {
        $user = requireRole('customer');
        requireSchemaFeature(storefrontEnabled($this->pdo), '011_storefront_customers.sql', 'Email confirmation');
        $userId = (int) $user['id'];
        $row = $this->pdo->prepare('SELECT id, full_name, email, email_verified_at, preferred_language FROM users WHERE id = :id');
        $row->execute(['id' => $userId]);
        $account = $row->fetch();
        if ($account['email_verified_at'] !== null) {
            apiError(409, 'ALREADY_VERIFIED', 'Your email address is already confirmed.');
        }
        if (countRecentAudit($this->pdo, 'auth.email_verification_sent', ['entity_type' => 'user', 'entity_id' => $userId], 60) >= 3) {
            throttleError('RATE_LIMITED', 'A confirmation link was sent recently. Check your email or try again later.', 60);
        }
        $sent = $this->sendVerification($account, $account['preferred_language'] === 'en' ? 'en' : 'so', clientIp());
        if (!$sent) {
            apiError(503, 'EMAIL_UNAVAILABLE', 'The confirmation email could not be sent. Try again later.');
        }
        sendSuccess(202, ['sent' => true, 'email' => maskEmail((string) $account['email']), 'expiresInHours' => EMAIL_VERIFICATION_TTL_HOURS]);
    }

    // ------------------------------------------------------------------ addresses

    public function addresses(): never
    {
        $customerId = $this->customerId();
        $statement = $this->pdo->prepare(
            'SELECT a.*, z.name_en AS zone_en, z.name_so AS zone_so, z.is_active AS zone_active FROM customer_addresses a
             LEFT JOIN delivery_zones z ON z.id = a.delivery_zone_id WHERE a.customer_id = :customer ORDER BY a.is_default DESC, a.id'
        );
        $statement->execute(['customer' => $customerId]);
        sendSuccess(200, array_map([$this, 'presentAddress'], $statement->fetchAll()));
    }

    public function createAddress(): never
    {
        $customerId = $this->customerId();
        $data = $this->addressInput(readJsonBody(), true);
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = :c');
        $count->execute(['c' => $customerId]);
        if ((int) $count->fetchColumn() >= 10) {
            apiError(409, 'ADDRESS_LIMIT', 'You can save up to 10 addresses.');
        }
        $id = runTransaction($this->pdo, function () use ($customerId, $data): int {
            if (!empty($data['is_default'])) {
                $this->pdo->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = :c')->execute(['c' => $customerId]);
            }
            $columns = array_keys($data);
            $this->pdo->prepare('INSERT INTO customer_addresses (customer_id, ' . implode(', ', $columns) . ') VALUES (:customer_id, :' . implode(', :', $columns) . ')')
                ->execute(['customer_id' => $customerId] + $data);
            return (int) $this->pdo->lastInsertId();
        });
        $this->showAddress($customerId, $id, 201);
    }

    public function updateAddress(int $addressId): never
    {
        $customerId = $this->customerId();
        $this->ownedAddress($customerId, $addressId);
        $data = $this->addressInput(readJsonBody(), false);
        runTransaction($this->pdo, function () use ($customerId, $addressId, $data): void {
            if (!empty($data['is_default'])) {
                $this->pdo->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = :c')->execute(['c' => $customerId]);
            }
            if ($data !== []) {
                $sets = implode(', ', array_map(static fn (string $c): string => $c . ' = :' . $c, array_keys($data)));
                $this->pdo->prepare('UPDATE customer_addresses SET ' . $sets . ' WHERE id = :id AND customer_id = :customer_id')
                    ->execute($data + ['id' => $addressId, 'customer_id' => $customerId]);
            }
        });
        $this->showAddress($customerId, $addressId, 200);
    }

    public function deleteAddress(int $addressId): never
    {
        $customerId = $this->customerId();
        $this->ownedAddress($customerId, $addressId);
        $this->pdo->prepare('DELETE FROM customer_addresses WHERE id = :id AND customer_id = :c')->execute(['id' => $addressId, 'c' => $customerId]);
        sendNoContent();
    }

    // ------------------------------------------------------------------ wishlist

    public function wishlist(): never
    {
        $customerId = $this->customerId();
        $statement = $this->pdo->prepare(
            'SELECT w.product_id, w.created_at, p.slug, p.name, p.brand, p.model, p.is_published, p.archived_at FROM wishlist_items w
             JOIN products p ON p.id = w.product_id WHERE w.customer_id = :c ORDER BY w.created_at DESC'
        );
        $statement->execute(['c' => $customerId]);
        $rows = $statement->fetchAll();
        $thumbs = productThumbnails($this->pdo, array_column($rows, 'product_id'));
        sendSuccess(200, array_map(static fn (array $r): array => [
            'productId' => (int) $r['product_id'],
            'slug' => $r['slug'],
            'name' => $r['name'] ?? trim($r['brand'] . ' ' . $r['model']),
            'available' => (int) $r['is_published'] === 1 && $r['archived_at'] === null,
            'image' => $thumbs[(int) $r['product_id']] ?? null,
            'addedAt' => $r['created_at'],
        ], $rows));
    }

    public function addToWishlist(int $productId): never
    {
        $customerId = $this->customerId();
        $this->publishedProduct($productId);
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM wishlist_items WHERE customer_id = :c');
        $count->execute(['c' => $customerId]);
        if ((int) $count->fetchColumn() >= 100) {
            apiError(409, 'WISHLIST_LIMIT', 'Your wishlist can hold up to 100 products.');
        }
        $this->pdo->prepare('INSERT IGNORE INTO wishlist_items (customer_id, product_id) VALUES (:c, :p)')->execute(['c' => $customerId, 'p' => $productId]);
        sendSuccess(200, ['productId' => $productId, 'saved' => true]);
    }

    public function removeFromWishlist(int $productId): never
    {
        $customerId = $this->customerId();
        $this->pdo->prepare('DELETE FROM wishlist_items WHERE customer_id = :c AND product_id = :p')->execute(['c' => $customerId, 'p' => $productId]);
        sendNoContent();
    }

    /** POST /me/wishlist/merge {productIds}: adds a guest wishlist after sign-in. */
    public function mergeWishlist(): never
    {
        $customerId = $this->customerId();
        $input = readJsonBody();
        $ids = $input['productIds'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || count($ids) > 100 || array_diff(array_keys($input), ['productIds']) !== []) {
            validateFields([['field' => 'productIds', 'code' => 'INVALID_VALUE', 'message' => 'Provide a list of at most 100 product ids.']]);
        }
        $added = 0;
        $insert = $this->pdo->prepare(
            'INSERT IGNORE INTO wishlist_items (customer_id, product_id)
             SELECT :c, p.id FROM products p WHERE p.id = :p AND p.is_published = 1 AND p.archived_at IS NULL'
        );
        foreach (array_unique(array_map(static fn ($id): int => (int) filter_var($id, FILTER_VALIDATE_INT), $ids)) as $id) {
            if ($id > 0) {
                $insert->execute(['c' => $customerId, 'p' => $id]);
                $added += $insert->rowCount();
            }
        }
        sendSuccess(200, ['added' => $added]);
    }

    // ------------------------------------------------------------------ cart

    public function cart(): never
    {
        $customerId = $this->customerId();
        reconcileReservations($this->pdo);
        sendSuccess(200, $this->cartPayload($customerId, $_GET['fulfilment'] ?? 'pickup', $_GET['deliveryZoneId'] ?? null));
    }

    /** POST /me/cart/items {variantId, color?, quantity}: adds to an existing line or creates one. */
    public function addCartItem(): never
    {
        $customerId = $this->customerId();
        $input = readJsonBody();
        [$line] = normalizeCartLines([$input], 'item');
        runTransaction($this->pdo, function () use ($customerId, $line): void {
            $cartId = $this->cartId($customerId);
            $this->assertCartLineSellable($line['variantId']);
            $this->pdo->prepare(
                'INSERT INTO cart_items (cart_id, variant_id, color, quantity, price_seen) VALUES (:cart, :variant, :color, :qty, :price)
                 ON DUPLICATE KEY UPDATE quantity = LEAST(' . CART_MAX_QUANTITY . ', quantity + VALUES(quantity))'
            )->execute(['cart' => $cartId, 'variant' => $line['variantId'], 'color' => $line['color'], 'qty' => $line['quantity'], 'price' => $this->currentPrice($line['variantId'])]);
            $this->assertCartSize($cartId);
        });
        sendSuccess(200, $this->cartPayload($customerId));
    }

    public function updateCartItem(int $itemId): never
    {
        $customerId = $this->customerId();
        $input = readJsonBody();
        $keys = array_keys($input);
        if ($keys === [] || array_diff($keys, ['quantity', 'acceptPrice']) !== [] || (array_key_exists('acceptPrice', $input) && $input['acceptPrice'] !== true)) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide quantity and/or acceptPrice: true.']]);
        }
        $this->assertCartItemOwned($customerId, $itemId);
        if (array_key_exists('quantity', $input)) {
            $quantity = positiveInt($input['quantity'], 'quantity', CART_MAX_QUANTITY);
            $statement = $this->pdo->prepare('UPDATE cart_items ci JOIN carts c ON c.id = ci.cart_id SET ci.quantity = :q WHERE ci.id = :id AND c.customer_id = :customer');
            $statement->execute(['q' => $quantity, 'id' => $itemId, 'customer' => $customerId]);
        }
        if (($input['acceptPrice'] ?? false) === true) {
            // The customer has seen the current price: it becomes the price they agreed to.
            $variant = $this->pdo->prepare('SELECT ci.variant_id FROM cart_items ci WHERE ci.id = :id');
            $variant->execute(['id' => $itemId]);
            $current = $this->currentPrice((int) $variant->fetchColumn());
            if ($current === null) {
                apiError(409, 'UNAVAILABLE', 'This product is no longer for sale; remove it from your cart.');
            }
            $this->pdo->prepare('UPDATE cart_items SET price_seen = :price WHERE id = :id')->execute(['price' => $current, 'id' => $itemId]);
        }
        sendSuccess(200, $this->cartPayload($customerId));
    }

    public function deleteCartItem(int $itemId): never
    {
        $customerId = $this->customerId();
        $this->assertCartItemOwned($customerId, $itemId);
        $this->pdo->prepare('DELETE ci FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE ci.id = :id AND c.customer_id = :customer')
            ->execute(['id' => $itemId, 'customer' => $customerId]);
        sendSuccess(200, $this->cartPayload($customerId));
    }

    /** POST /me/cart/merge {lines}: merges a guest cart after sign-in (quantities add up, capped at 10). */
    public function mergeCart(): never
    {
        $customerId = $this->customerId();
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['lines']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide lines only.']]);
        }
        $lines = normalizeCartLines($input['lines'] ?? []);
        $skipped = 0;
        runTransaction($this->pdo, function () use ($customerId, $lines, &$skipped): void {
            $cartId = $this->cartId($customerId);
            $insert = $this->pdo->prepare(
                'INSERT INTO cart_items (cart_id, variant_id, color, quantity, price_seen) VALUES (:cart, :variant, :color, :qty, :price)
                 ON DUPLICATE KEY UPDATE quantity = LEAST(' . CART_MAX_QUANTITY . ', quantity + VALUES(quantity))'
            );
            foreach ($lines as $line) {
                $price = $this->currentPrice($line['variantId']);
                if ($price === null) {
                    $skipped++;
                    continue;
                }
                $insert->execute(['cart' => $cartId, 'variant' => $line['variantId'], 'color' => $line['color'], 'qty' => $line['quantity'], 'price' => $price]);
            }
            $this->assertCartSize($cartId);
        });
        sendSuccess(200, $this->cartPayload($customerId) + ['skippedUnavailable' => $skipped]);
    }

    // ------------------------------------------------------------------ devices and warranties

    /** GET /me/devices: the customer's products with warranty progress. */
    public function devices(): never
    {
        $customerId = $this->customerId();
        $sales = salesWarrantyEnabled($this->pdo);
        $statement = $this->pdo->prepare(
            'SELECT w.id, w.coverage_start, w.expires_on, w.coverage_duration_days, w.purchase_date, w.revoked_at, w.receipt_reference,
                    ' . warrantyTransferredAtSql('w') . ' AS transferred_at, ' . (warrantyTransferEnabled($this->pdo) ? 'w.transferred_from_warranty_id' : 'NULL') . ' AS transferred_from,
                    ' . ($sales ? 'w.sale_price, w.sale_discount, w.handover_date, w.terms_en, w.terms_so' : 'NULL AS sale_price, NULL AS sale_discount, NULL AS handover_date, NULL AS terms_en, NULL AS terms_so') . ',
                    p.id AS product_id, p.name, p.brand, p.model, p.slug, pi.color,
                    (SELECT nw.id FROM warranties nw WHERE ' . (warrantyTransferEnabled($this->pdo) ? 'nw.transferred_from_warranty_id = w.id' : '0 = 1') . ' LIMIT 1) AS transferred_to,
                    (SELECT COUNT(*) FROM claims cl WHERE cl.warranty_id = w.id AND cl.status IN (\'' . implode("', '", openClaimStatuses()) . '\')) AS open_claims
             FROM warranties w JOIN product_items pi ON pi.id = w.product_item_id JOIN products p ON p.id = pi.product_id
             WHERE w.customer_id = :customer ORDER BY w.coverage_start DESC, w.id DESC'
        );
        $statement->execute(['customer' => $customerId]);
        $rows = $statement->fetchAll();
        $thumbs = productThumbnails($this->pdo, array_column($rows, 'product_id'));
        $today = businessToday();
        $devices = [];
        foreach ($rows as $row) {
            $progress = warrantyProgress((string) $row['coverage_start'], (string) $row['expires_on'], (int) $row['coverage_duration_days'], $row['revoked_at'], $row['transferred_at'], $today);
            $devices[] = [
                'warrantyId' => (int) $row['id'],
                'productId' => (int) $row['product_id'],
                'slug' => $row['slug'],
                'name' => $row['name'] ?? trim($row['brand'] . ' ' . $row['model']),
                'brand' => $row['brand'],
                'model' => $row['model'],
                'color' => $row['color'],
                'image' => $thumbs[(int) $row['product_id']] ?? null,
                'pricePaid' => $row['sale_price'],
                'discount' => $row['sale_discount'],
                'purchaseDate' => $row['purchase_date'],
                'handoverDate' => $row['handover_date'],
                'coverageStart' => $row['coverage_start'],
                'expiresOn' => $row['expires_on'],
                'receiptReference' => $row['receipt_reference'],
                'termsEn' => $row['terms_en'],
                'termsSo' => $row['terms_so'],
                'replacesWarrantyId' => $row['transferred_from'] === null ? null : (int) $row['transferred_from'],
                'replacedByWarrantyId' => $row['transferred_to'] === null ? null : (int) $row['transferred_to'],
                'openClaims' => (int) $row['open_claims'],
                'canClaim' => in_array($progress['status'], ['active', 'expiring'], true) && (int) $row['open_claims'] === 0,
            ] + $progress;
        }
        sendSuccess(200, $devices, ['today' => $today, 'expiringWithinDays' => WARRANTY_EXPIRING_DAYS]);
    }

    // ------------------------------------------------------------------ purchase linking

    /**
     * POST /me/purchase-links {code}: attaches an in-store purchase to this
     * account. Needs a confirmed email, a valid single-use code and a matching
     * confirmed contact (the in-store record's email equals the account's
     * confirmed email). Anything else goes to a manager for review; a phone
     * number, receipt number, email or IMEI alone never links records.
     */
    public function linkPurchase(): never
    {
        $user = requireRole('customer');
        requireCommerceSchema($this->pdo);
        $userId = (int) $user['id'];
        $ip = clientIp();
        if (countRecentAudit($this->pdo, 'purchase_link.failed', ['actor_user_id' => $userId], 60) >= 5
            || ($ip !== null && countRecentAudit($this->pdo, 'purchase_link.failed', ['ip_address' => $ip], 60) >= 20)) {
            throttleError('RATE_LIMITED', 'Too many attempts. Try again in an hour or ask the store for help.', 60);
        }
        $account = $this->pdo->prepare('SELECT email, email_verified_at FROM users WHERE id = :id');
        $account->execute(['id' => $userId]);
        $accountRow = $account->fetch();
        if ($accountRow['email_verified_at'] === null) {
            apiError(403, 'EMAIL_NOT_VERIFIED', 'Confirm your email address before linking a store purchase.');
        }
        $input = readJsonBody();
        if (array_diff(array_keys($input), ['code']) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide code only.']]);
        }
        $normalized = normalizePurchaseLinkCode($input['code'] ?? null);
        $ownCustomerId = customerProfileId($this->pdo, $userId);
        $outcome = runTransaction($this->pdo, function () use ($normalized, $userId, $ownCustomerId, $accountRow): array {
            $code = false;
            if ($normalized !== null) {
                $find = $this->pdo->prepare(
                    'SELECT k.*, c.user_id AS customer_user_id, c.email AS customer_email, c.merged_into_customer_id
                     FROM purchase_link_codes k JOIN customers c ON c.id = k.customer_id WHERE k.code_hash = :hash FOR UPDATE'
                );
                $find->execute(['hash' => purchaseLinkCodeHash($normalized)]);
                $code = $find->fetch();
            }
            if (!$code || $code['used_at'] !== null || $code['revoked_at'] !== null || (int) $code['failed_attempts'] >= 5) {
                return ['result' => 'invalid'];
            }
            $expired = $this->pdo->prepare('SELECT :t <= UTC_TIMESTAMP()');
            $expired->execute(['t' => $code['expires_at']]);
            if ((int) $expired->fetchColumn() === 1) {
                return ['result' => 'invalid'];
            }
            $storeCustomerId = (int) $code['customer_id'];
            if ($code['customer_user_id'] !== null && (int) $code['customer_user_id'] === $userId) {
                $this->consumeCode((int) $code['id'], $userId);
                return ['result' => 'already_linked'];
            }
            $reason = null;
            if ($code['customer_user_id'] !== null) {
                $reason = 'customer_already_linked';
            } elseif (strtolower((string) $code['customer_email']) !== strtolower((string) $accountRow['email'])) {
                $reason = 'contact_mismatch';
            } elseif ($ownCustomerId !== null && customerHasPurchases($this->pdo, $ownCustomerId)) {
                $reason = 'account_has_purchases';
            }
            $this->consumeCode((int) $code['id'], $userId);
            if ($reason !== null) {
                $existing = $this->pdo->prepare("SELECT id FROM account_link_reviews WHERE customer_id = :c AND user_id = :u AND status = 'pending'");
                $existing->execute(['c' => $storeCustomerId, 'u' => $userId]);
                $reviewId = $existing->fetchColumn();
                if ($reviewId === false) {
                    $this->pdo->prepare(
                        'INSERT INTO account_link_reviews (user_id, customer_id, order_id, link_code_id, reason) VALUES (:u, :c, :o, :k, :r)'
                    )->execute(['u' => $userId, 'c' => $storeCustomerId, 'o' => (int) $code['order_id'], 'k' => (int) $code['id'], 'r' => $reason]);
                    $reviewId = (int) $this->pdo->lastInsertId();
                    notify($this->pdo, usersWithRole($this->pdo, 'manager'), 'account_link.review_requested', 'order', 'link-review:' . $reviewId, 'account_link_review', (int) $reviewId, ['reason' => $reason]);
                }
                writeAudit($this->pdo, $userId, 'purchase_link.review_requested', 'account_link_review', (int) $reviewId, ['reason' => $reason]);
                return ['result' => 'review', 'reviewId' => (int) $reviewId];
            }
            // Same verified email and no conflicting history: link.
            if ($ownCustomerId === null) {
                $this->pdo->prepare('UPDATE customers SET user_id = :u WHERE id = :c AND user_id IS NULL')->execute(['u' => $userId, 'c' => $storeCustomerId]);
            } else {
                mergeCustomerInto($this->pdo, $storeCustomerId, $ownCustomerId, $userId, 'link_code_verified_email');
            }
            writeAudit($this->pdo, $userId, 'purchase_link.linked', 'order', (int) $code['order_id']);
            return ['result' => 'linked', 'orderId' => (int) $code['order_id']];
        });
        if ($outcome['result'] === 'invalid') {
            if ($normalized !== null) {
                $this->pdo->prepare('UPDATE purchase_link_codes SET failed_attempts = failed_attempts + 1 WHERE code_hash = :hash AND used_at IS NULL')
                    ->execute(['hash' => purchaseLinkCodeHash($normalized)]);
            }
            writeAudit($this->pdo, $userId, 'purchase_link.failed', 'user', $userId);
            apiError(422, 'LINK_CODE_INVALID', 'This code is not valid. Check it on your receipt, or ask the store for a new one.');
        }
        sendSuccess($outcome['result'] === 'review' ? 202 : 200, $outcome);
    }

    // ------------------------------------------------------------------ helpers

    /** The signed-in customer's customer record id (customers only). */
    private function customerId(): int
    {
        $user = requireRole('customer');
        requireSchemaFeature(storefrontEnabled($this->pdo) && ordersEnabled($this->pdo), '011 and 012', 'Online shopping');
        $customerId = customerProfileId($this->pdo, (int) $user['id']);
        if ($customerId === null) {
            apiError(409, 'CUSTOMER_PROFILE_REQUIRED', 'Your account has no customer profile yet. Ask the store to complete it.');
        }
        return $customerId;
    }

    private function consumeCode(int $codeId, int $userId): void
    {
        $this->pdo->prepare('UPDATE purchase_link_codes SET used_at = UTC_TIMESTAMP(), used_by_user_id = :u WHERE id = :id AND used_at IS NULL')
            ->execute(['u' => $userId, 'id' => $codeId]);
    }

    private function cartId(int $customerId): int
    {
        $this->pdo->prepare('INSERT IGNORE INTO carts (customer_id) VALUES (:c)')->execute(['c' => $customerId]);
        $statement = $this->pdo->prepare('SELECT id FROM carts WHERE customer_id = :c FOR UPDATE');
        $statement->execute(['c' => $customerId]);
        return (int) $statement->fetchColumn();
    }

    private function assertCartSize(int $cartId): void
    {
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM cart_items WHERE cart_id = :c');
        $count->execute(['c' => $cartId]);
        if ((int) $count->fetchColumn() > CART_MAX_LINES) {
            apiError(409, 'CART_FULL', 'Your cart can hold at most ' . CART_MAX_LINES . ' different items.');
        }
    }

    private function assertCartItemOwned(int $customerId, int $itemId): void
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE ci.id = :id AND c.customer_id = :customer');
        $statement->execute(['id' => $itemId, 'customer' => $customerId]);
        if (!$statement->fetchColumn()) {
            apiError(404, 'NOT_FOUND', 'The requested cart item was not found.');
        }
    }

    private function assertCartLineSellable(int $variantId): void
    {
        if ($this->currentPrice($variantId) === null) {
            apiError(409, 'UNAVAILABLE', 'This product is not available.');
        }
    }

    /** Current selling price of a sellable variant ("499.00"), or null. */
    private function currentPrice(int $variantId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(v.sale_price, v.list_price) FROM product_variants v JOIN products p ON p.id = v.product_id
             WHERE v.id = :id AND v.is_active = 1 AND p.is_published = 1 AND p.archived_at IS NULL'
        );
        $statement->execute(['id' => $variantId]);
        $price = $statement->fetchColumn();
        return $price === false ? null : centsToDecimal(decimalToCents((string) $price));
    }

    /** Server cart with a fresh quote (prices and stock re-checked on every read). */
    private function cartPayload(int $customerId, mixed $fulfilment = 'pickup', mixed $zoneId = null): array
    {
        $statement = $this->pdo->prepare(
            'SELECT ci.id, ci.variant_id, ci.color, ci.quantity, ci.price_seen FROM cart_items ci JOIN carts c ON c.id = ci.cart_id
             WHERE c.customer_id = :c ORDER BY ci.created_at, ci.id'
        );
        $statement->execute(['c' => $customerId]);
        $rows = $statement->fetchAll();
        $lines = array_map(static fn (array $r): array => [
            'variantId' => (int) $r['variant_id'],
            'color' => (string) $r['color'],
            'quantity' => (int) $r['quantity'],
            'priceSeen' => decimalToCents($r['price_seen']),
        ], $rows);
        $quote = quoteCartLines($this->pdo, $lines);
        foreach ($quote['lines'] as $index => &$line) {
            $line['cartItemId'] = (int) $rows[$index]['id'];
        }
        unset($line);
        $delivery = ['fee' => 0, 'zoneId' => null, 'zoneName' => null];
        if ($fulfilment === 'delivery' && $zoneId !== null && $zoneId !== '') {
            $delivery = deliveryCharge($this->pdo, 'delivery', $zoneId);
        }
        return quotePayload($quote, $delivery);
    }

    private function addressInput(array $input, bool $creating): array
    {
        $allowed = ['label', 'recipientName', 'phone', 'deliveryZoneId', 'addressLine', 'directions', 'isDefault'];
        if (array_diff(array_keys($input), $allowed) !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported address field.']]);
        }
        $data = [];
        if ($creating || array_key_exists('label', $input)) {
            $data['label'] = optionalString($input, 'label', 60, 'label');
        }
        if ($creating || array_key_exists('recipientName', $input)) {
            $data['recipient_name'] = requiredString($input, 'recipientName', 160, 'Recipient name');
        }
        if ($creating || array_key_exists('phone', $input)) {
            $phone = normalizePhone($input['phone'] ?? null);
            if ($phone === null) {
                validateFields([['field' => 'phone', 'code' => 'INVALID_PHONE', 'message' => 'Enter a phone number with 7 to 15 digits.']]);
            }
            $data['phone'] = $phone;
        }
        if ($creating || array_key_exists('addressLine', $input)) {
            $data['address_line'] = requiredString($input, 'addressLine', 255, 'Address');
        }
        if ($creating || array_key_exists('directions', $input)) {
            $data['directions'] = optionalString($input, 'directions', 255, 'directions');
        }
        if ($creating || array_key_exists('deliveryZoneId', $input)) {
            $zone = $input['deliveryZoneId'] ?? null;
            if ($zone !== null) {
                $zone = positiveInt($zone, 'deliveryZoneId');
                $check = $this->pdo->prepare('SELECT 1 FROM delivery_zones WHERE id = :id AND is_active = 1');
                $check->execute(['id' => $zone]);
                if (!$check->fetchColumn()) {
                    validateFields([['field' => 'deliveryZoneId', 'code' => 'DELIVERY_ZONE_UNKNOWN', 'message' => 'Choose a neighbourhood we deliver to.']]);
                }
            }
            $data['delivery_zone_id'] = $zone;
        }
        if (array_key_exists('isDefault', $input)) {
            $data['is_default'] = boolParam($input['isDefault'], 'isDefault') ? 1 : 0;
        }
        return $data;
    }

    private function ownedAddress(int $customerId, int $addressId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM customer_addresses WHERE id = :id AND customer_id = :c');
        $statement->execute(['id' => $addressId, 'c' => $customerId]);
        $row = $statement->fetch();
        if (!$row) {
            apiError(404, 'NOT_FOUND', 'The requested address was not found.');
        }
        return $row;
    }

    private function showAddress(int $customerId, int $addressId, int $status): never
    {
        $statement = $this->pdo->prepare(
            'SELECT a.*, z.name_en AS zone_en, z.name_so AS zone_so, z.is_active AS zone_active FROM customer_addresses a
             LEFT JOIN delivery_zones z ON z.id = a.delivery_zone_id WHERE a.id = :id AND a.customer_id = :c'
        );
        $statement->execute(['id' => $addressId, 'c' => $customerId]);
        sendSuccess($status, $this->presentAddress($statement->fetch()));
    }

    private function presentAddress(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'label' => $row['label'],
            'recipientName' => $row['recipient_name'],
            'phone' => $row['phone'],
            'deliveryZoneId' => $row['delivery_zone_id'] === null ? null : (int) $row['delivery_zone_id'],
            'deliveryZoneEn' => $row['zone_en'],
            'deliveryZoneSo' => $row['zone_so'],
            'deliveryZoneActive' => $row['zone_active'] === null ? null : (int) $row['zone_active'] === 1,
            'addressLine' => $row['address_line'],
            'directions' => $row['directions'],
            'isDefault' => (int) $row['is_default'] === 1,
        ];
    }

    private function publishedProduct(int $productId): void
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM products WHERE id = :id AND is_published = 1 AND archived_at IS NULL');
        $statement->execute(['id' => $productId]);
        if (!$statement->fetchColumn()) {
            apiError(404, 'NOT_FOUND', 'The requested product was not found.');
        }
    }

    /** Creates a confirmation token and sends the email at once (no usable link is stored). */
    private function sendVerification(array $user, string $language, ?string $ip): bool
    {
        $userId = (int) $user['id'];
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        try {
            $tokenId = runTransaction($this->pdo, function () use ($userId, $token, $ip): int {
                $this->pdo->prepare('UPDATE email_verification_tokens SET invalidated_at = UTC_TIMESTAMP() WHERE user_id = :u AND used_at IS NULL AND invalidated_at IS NULL')
                    ->execute(['u' => $userId]);
                $this->pdo->prepare(
                    'INSERT INTO email_verification_tokens (user_id, token_hash, created_at, expires_at, requested_ip)
                     VALUES (:u, :hash, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL :hours HOUR, :ip)'
                )->execute(['u' => $userId, 'hash' => hash('sha256', $token), 'hours' => EMAIL_VERIFICATION_TTL_HOURS, 'ip' => $ip]);
                writeAudit($this->pdo, null, 'auth.email_verification_sent', 'user', $userId);
                return (int) $this->pdo->lastInsertId();
            });
            // RC2: the address is not confirmed yet and the name is whatever the registrant typed,
            // so this email greets without the name and has no display name: the registration form
            // cannot be used to send chosen text from the store's mailbox to someone else.
            $rendered = renderEmail('account_verification', $language, [
                'name' => '',
                'link' => APP_PUBLIC_URL . '/web/?page=verify-email#token=' . $token,
                'hours' => EMAIL_VERIFICATION_TTL_HOURS,
            ]);
            $this->deliverOnce(['full_name' => ''] + $user, $language, 'account_verification', 'verify:' . $tokenId, $rendered);
            return true;
        } catch (Throwable $exception) {
            error_log('[Dammaanad API ' . requestId() . '] Verification email failed: ' . get_class($exception));
            return false;
        }
    }

    private function sendAccountExistsNotice(array $user): void
    {
        try {
            if (countRecentAudit($this->pdo, 'auth.account_exists_notice', ['entity_type' => 'user', 'entity_id' => (int) $user['id']], 60) >= 2) {
                return;
            }
            writeAudit($this->pdo, null, 'auth.account_exists_notice', 'user', (int) $user['id']);
            $language = $user['preferred_language'] === 'en' ? 'en' : 'so';
            $rendered = renderEmail('account_exists', $language, ['name' => $user['full_name'], 'link' => appLink('page=forgot-password')]);
            $this->deliverOnce($user, $language, 'account_exists', 'exists:' . (int) $user['id'] . ':' . gmdate('YmdHis'), $rendered);
        } catch (Throwable $exception) {
            error_log('[Dammaanad API ' . requestId() . '] Account notice failed: ' . get_class($exception));
        }
    }

    /** Sends now and keeps only a delivery record (without the body) in the outbox. */
    private function deliverOnce(array $user, string $language, string $template, string $eventKey, array $rendered): void
    {
        $status = 'sent';
        $error = null;
        $messageId = mailMessageId($eventKey);
        try {
            deliverMail(new MailMessage((string) $user['email'], (string) $user['full_name'], $rendered['subject'], $rendered['html'], $rendered['text'], $messageId, $language));
        } catch (MailDeliveryException $exception) {
            $status = 'failed';
            $error = safeMailError($exception->getMessage());
        }
        if (notificationsEnabled($this->pdo)) {
            $this->pdo->prepare(
                'INSERT IGNORE INTO email_outbox (event_key, user_id, recipient_email, template, language, subject, body_html, body_text, status, attempts, last_error, message_id, created_at, sent_at)
                 VALUES (:event_key, :user, :email, :template, :language, :subject, NULL, NULL, :status, 1, :error, :message_id, UTC_TIMESTAMP(), ' . ($status === 'sent' ? 'UTC_TIMESTAMP()' : 'NULL') . ')'
            )->execute(['event_key' => $eventKey, 'user' => (int) $user['id'], 'email' => $user['email'], 'template' => $template, 'language' => $language,
                'subject' => $rendered['subject'], 'status' => $status, 'error' => $error, 'message_id' => $messageId]);
        }
        if ($status !== 'sent') {
            throw new RuntimeException('Mail delivery failed.');
        }
    }
}

/** Phone number with 7-15 digits (optional leading +, spaces, dashes, brackets), stored as typed but trimmed. */
function normalizePhone(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $value = trim($value);
    if (preg_match('/^\+?[0-9 ()\-]{7,24}$/D', $value) !== 1) {
        return null;
    }
    $digits = strlen(preg_replace('/\D/', '', $value) ?? '');
    return $digits >= 7 && $digits <= 15 ? $value : null;
}
