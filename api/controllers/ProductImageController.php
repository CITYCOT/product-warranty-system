<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../helpers/schema.php';
require_once __DIR__ . '/../helpers/images.php';
require_once __DIR__ . '/../middleware/roles.php';
require_once __DIR__ . '/CatalogController.php';

/*
 * Product gallery (Lab 06 Phase 6B). Managers and administrators upload,
 * describe, order, replace and remove images; staff see them read-only in
 * the catalog. Uploads are multipart/form-data POST requests (the CSRF header
 * is still required); everything else is JSON.
 *
 * The first image of a product becomes its primary image. Removing the
 * primary image promotes the next one in the gallery order.
 */
final class ProductImageController
{
    private const WRITE_ROLES = ['manager', 'administrator'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** POST /catalog-admin/products/{id}/images (multipart: image, altEn, altSo, sourceNote, makePrimary) */
    public function upload(int $productId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        assertRequestBodyWithinLimit();
        $fields = $this->formFields();
        $this->requireProductForImages($productId, false);
        $path = acceptedUploadPath($_FILES['image'] ?? null);
        $stored = storeProductImage($path);
        try {
            $id = runTransaction($this->pdo, function () use ($productId, $fields, $stored, $actor): int {
                $product = $this->requireProductForImages($productId, true);
                $count = (int) $product['image_count'];
                if ($count >= PRODUCT_IMAGES_PER_PRODUCT) {
                    apiError(409, 'IMAGE_LIMIT_REACHED', 'A product can have at most ' . PRODUCT_IMAGES_PER_PRODUCT . ' images. Remove one first.');
                }
                $primary = $count === 0 || $fields['makePrimary'];
                if ($primary) {
                    $this->pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = :id')->execute(['id' => $productId]);
                }
                $order = $this->pdo->prepare('SELECT IFNULL(MAX(sort_order), -1) + 1 FROM product_images WHERE product_id = :id');
                $order->execute(['id' => $productId]);
                $this->pdo->prepare(
                    'INSERT INTO product_images
                     (product_id, file_name, thumb_file_name, mime_type, width, height, byte_size, alt_en, alt_so,
                      sort_order, is_primary, source_note, uploaded_by)
                     VALUES (:product, :file, :thumb, :mime, :width, :height, :bytes, :alt_en, :alt_so,
                             :sort_order, :primary, :source, :uploader)'
                )->execute([
                    'product' => $productId,
                    'file' => $stored['fileName'],
                    'thumb' => $stored['thumbFileName'],
                    'mime' => $stored['mimeType'],
                    'width' => $stored['width'],
                    'height' => $stored['height'],
                    'bytes' => $stored['byteSize'],
                    'alt_en' => $fields['altEn'],
                    'alt_so' => $fields['altSo'],
                    'sort_order' => min(65535, (int) $order->fetchColumn()),
                    'primary' => $primary ? 1 : 0,
                    'source' => $fields['sourceNote'],
                    'uploader' => (int) $actor['id'],
                ]);
                $id = (int) $this->pdo->lastInsertId();
                $this->touchProduct($productId);
                writeAudit($this->pdo, (int) $actor['id'], 'catalog.image_uploaded', 'product_image', $id, ['productId' => $productId, 'mimeType' => $stored['mimeType']]);
                return $id;
            });
        } catch (Throwable $exception) {
            // The database refused the image: remove the files written for it.
            deleteProductImageFiles($stored['fileName'], $stored['thumbFileName']);
            throw $exception;
        }
        sendSuccess(201, $this->imageById($id));
    }

    /** POST /catalog-admin/images/{id}/file (multipart: image) - replaces the picture, keeps text and position. */
    public function replaceFile(int $imageId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        assertRequestBodyWithinLimit();
        $this->imageById($imageId);
        $path = acceptedUploadPath($_FILES['image'] ?? null);
        $stored = storeProductImage($path);
        try {
            $old = runTransaction($this->pdo, function () use ($imageId, $stored, $actor): array {
                $image = $this->lockImage($imageId);
                $this->pdo->prepare(
                    'UPDATE product_images SET file_name = :file, thumb_file_name = :thumb, mime_type = :mime,
                            width = :width, height = :height, byte_size = :bytes WHERE id = :id'
                )->execute([
                    'file' => $stored['fileName'],
                    'thumb' => $stored['thumbFileName'],
                    'mime' => $stored['mimeType'],
                    'width' => $stored['width'],
                    'height' => $stored['height'],
                    'bytes' => $stored['byteSize'],
                    'id' => $imageId,
                ]);
                $this->touchProduct((int) $image['product_id']);
                writeAudit($this->pdo, (int) $actor['id'], 'catalog.image_replaced', 'product_image', $imageId, ['productId' => (int) $image['product_id']]);
                return $image;
            });
        } catch (Throwable $exception) {
            deleteProductImageFiles($stored['fileName'], $stored['thumbFileName']);
            throw $exception;
        }
        deleteProductImageFiles((string) $old['file_name'], (string) $old['thumb_file_name']);
        sendSuccess(200, $this->imageById($imageId));
    }

    /** PATCH /catalog-admin/images/{id} (JSON: altEn, altSo, sourceNote, isPrimary) */
    public function update(int $imageId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        $unknown = array_diff(array_keys($input), ['altEn', 'altSo', 'sourceNote', 'isPrimary']);
        if ($unknown !== [] || $input === []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Provide altEn, altSo, sourceNote or isPrimary.']]);
        }
        $data = [];
        if (array_key_exists('altEn', $input)) {
            $data['alt_en'] = $this->altText($input, 'altEn', true);
        }
        if (array_key_exists('altSo', $input)) {
            $data['alt_so'] = $this->altText($input, 'altSo', false);
        }
        if (array_key_exists('sourceNote', $input)) {
            $data['source_note'] = optionalString($input, 'sourceNote', 255, 'Source note');
        }
        $makePrimary = array_key_exists('isPrimary', $input) ? boolParam($input['isPrimary'], 'isPrimary') : null;
        if ($makePrimary === false) {
            validateFields([['field' => 'isPrimary', 'code' => 'INVALID_VALUE', 'message' => 'Choose another image as primary instead.']]);
        }
        runTransaction($this->pdo, function () use ($imageId, $data, $makePrimary, $actor, $input): void {
            $image = $this->lockImage($imageId);
            if ($makePrimary === true) {
                $this->pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = :id')->execute(['id' => $image['product_id']]);
                $data['is_primary'] = 1;
            }
            if ($data !== []) {
                $assignments = array_map(static fn (string $column): string => $column . ' = :' . $column, array_keys($data));
                $this->pdo->prepare('UPDATE product_images SET ' . implode(', ', $assignments) . ' WHERE id = :id')->execute($data + ['id' => $imageId]);
            }
            $this->touchProduct((int) $image['product_id']);
            writeAudit($this->pdo, (int) $actor['id'], 'catalog.image_updated', 'product_image', $imageId, ['fields' => array_keys($input)]);
        });
        sendSuccess(200, $this->imageById($imageId));
    }

    /** PUT /catalog-admin/products/{id}/images/order (JSON: imageIds, every image of the product once) */
    public function reorder(int $productId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $input = readJsonBody();
        if (array_keys($input) !== ['imageIds'] || !is_array($input['imageIds']) || !array_is_list($input['imageIds'])) {
            validateFields([['field' => 'imageIds', 'code' => 'INVALID_VALUE', 'message' => 'Send imageIds: the product image ids in the new order.']]);
        }
        $ids = [];
        foreach ($input['imageIds'] as $value) {
            if (!is_int($value) || $value < 1) {
                validateFields([['field' => 'imageIds', 'code' => 'INVALID_VALUE', 'message' => 'Image ids must be positive whole numbers.']]);
            }
            $ids[] = $value;
        }
        runTransaction($this->pdo, function () use ($productId, $ids, $actor): void {
            $this->requireProductForImages($productId, true);
            $current = $this->pdo->prepare('SELECT id FROM product_images WHERE product_id = :id FOR UPDATE');
            $current->execute(['id' => $productId]);
            $existing = array_map('intval', $current->fetchAll(PDO::FETCH_COLUMN));
            $sortedExisting = $existing;
            $sortedRequested = $ids;
            sort($sortedExisting);
            sort($sortedRequested);
            if ($sortedExisting !== $sortedRequested) {
                validateFields([['field' => 'imageIds', 'code' => 'IMAGE_SET_MISMATCH', 'message' => 'List every image of this product exactly once.']]);
            }
            $update = $this->pdo->prepare('UPDATE product_images SET sort_order = :sort_order WHERE id = :id AND product_id = :product');
            foreach ($ids as $position => $id) {
                $update->execute(['sort_order' => $position, 'id' => $id, 'product' => $productId]);
            }
            $this->touchProduct($productId);
            writeAudit($this->pdo, (int) $actor['id'], 'catalog.images_reordered', 'product', $productId, ['imageIds' => $ids]);
        });
        $list = $this->pdo->prepare('SELECT * FROM product_images WHERE product_id = :id ORDER BY sort_order, id');
        $list->execute(['id' => $productId]);
        sendSuccess(200, array_map('presentProductImage', $list->fetchAll()));
    }

    /** DELETE /catalog-admin/images/{id} */
    public function delete(int $imageId): never
    {
        $actor = requireRole(...self::WRITE_ROLES);
        requireCatalogSchema($this->pdo);
        $image = runTransaction($this->pdo, function () use ($imageId, $actor): array {
            $image = $this->lockImage($imageId);
            $this->pdo->prepare('DELETE FROM product_images WHERE id = :id')->execute(['id' => $imageId]);
            if ((int) $image['is_primary'] === 1) {
                $next = $this->pdo->prepare('SELECT id FROM product_images WHERE product_id = :id ORDER BY sort_order, id LIMIT 1 FOR UPDATE');
                $next->execute(['id' => $image['product_id']]);
                $nextId = $next->fetchColumn();
                if ($nextId !== false) {
                    $this->pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE id = :id')->execute(['id' => $nextId]);
                }
            }
            $this->touchProduct((int) $image['product_id']);
            writeAudit($this->pdo, (int) $actor['id'], 'catalog.image_removed', 'product_image', $imageId, ['productId' => (int) $image['product_id']]);
            return $image;
        });
        // Files are removed only after the record is gone, so a failed request never leaves a broken image.
        deleteProductImageFiles((string) $image['file_name'], (string) $image['thumb_file_name']);
        sendNoContent();
    }

    /** @return array{altEn:string, altSo:?string, sourceNote:?string, makePrimary:bool} */
    private function formFields(): array
    {
        $post = $_POST;
        $unknown = array_diff(array_keys($post), ['altEn', 'altSo', 'sourceNote', 'makePrimary']);
        if ($unknown !== []) {
            validateFields([['field' => 'body', 'code' => 'INVALID_FIELDS', 'message' => 'Unsupported image field.']]);
        }
        $makePrimary = (string) ($post['makePrimary'] ?? '0');
        if (!in_array($makePrimary, ['0', '1', 'true', 'false'], true)) {
            validateFields([['field' => 'makePrimary', 'code' => 'INVALID_VALUE', 'message' => 'makePrimary must be 1 or 0.']]);
        }
        return [
            'altEn' => $this->altText($post, 'altEn', true),
            'altSo' => $this->altText($post, 'altSo', false),
            'sourceNote' => optionalString($post, 'sourceNote', 255, 'Source note'),
            'makePrimary' => in_array($makePrimary, ['1', 'true'], true),
        ];
    }

    private function altText(array $input, string $field, bool $required): ?string
    {
        $value = $required ? requiredString($input, $field, 200, 'Image description') : optionalString($input, $field, 200, 'Image description');
        if ($value !== null && mb_strlen($value, 'UTF-8') < 3) {
            validateFields([['field' => $field, 'code' => 'INVALID_VALUE', 'message' => 'Describe what the image shows, for example "Front and back in blue".']]);
        }
        return $value;
    }

    private function requireProductForImages(int $productId, bool $lock): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.archived_at, (SELECT COUNT(*) FROM product_images i WHERE i.product_id = p.id) AS image_count
             FROM products p WHERE p.id = :id' . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->execute(['id' => $productId]);
        $product = $statement->fetch();
        if (!$product) {
            apiError(404, 'NOT_FOUND', 'The requested product was not found.');
        }
        if ($product['archived_at'] !== null) {
            apiError(409, 'PRODUCT_ARCHIVED', 'Restore the product before changing its images.');
        }
        return $product;
    }

    private function lockImage(int $imageId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM product_images WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $imageId]);
        $image = $statement->fetch();
        if (!$image) {
            apiError(404, 'NOT_FOUND', 'The requested image was not found.');
        }
        return $image;
    }

    private function imageById(int $imageId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM product_images WHERE id = :id');
        $statement->execute(['id' => $imageId]);
        $image = $statement->fetch();
        if (!$image) {
            apiError(404, 'NOT_FOUND', 'The requested image was not found.');
        }
        return presentProductImage($image);
    }

    private function touchProduct(int $productId): void
    {
        $this->pdo->prepare('UPDATE products SET updated_at = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => $productId]);
    }
}
