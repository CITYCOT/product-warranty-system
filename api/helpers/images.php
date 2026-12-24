<?php
declare(strict_types=1);

require_once __DIR__ . '/response.php';
require_once __DIR__ . '/validation.php';

/*
 * Product image processing (Lab 06 Phase 6B), with PHP's bundled GD library.
 *
 * An upload is never stored as sent. It is checked by its content (fileinfo
 * and getimagesize must agree on JPEG, PNG or WebP), its size and its pixel
 * area (before decoding, so a crafted image cannot exhaust memory), then
 * decoded and re-encoded into two new files - a large image (at most 1200 px
 * on the longest side) and a thumbnail (400 px) - as WebP, or JPEG where GD
 * has no WebP support. Re-encoding drops metadata (camera, location) and any
 * data appended to the image. Files get random names with a fixed extension
 * in PRODUCT_IMAGE_DIR; nothing a client sends becomes part of a path.
 */

const PRODUCT_IMAGE_LARGE = 1200;
const PRODUCT_IMAGE_THUMB = 400;
const PRODUCT_IMAGE_MIN_SIDE = 200;
const PRODUCT_IMAGE_MAX_SIDE = 8000;
const PRODUCT_IMAGE_NAME_PATTERN = '/^[a-f0-9]{32}(?:-thumb)?\.(?:webp|jpg)$/D';

function imageProcessingAvailable(): bool
{
    return extension_loaded('gd') && function_exists('imagecreatetruecolor') && function_exists('getimagesize');
}

function imageWebpOutput(): bool
{
    if (!function_exists('imagewebp') || !function_exists('gd_info')) {
        return false;
    }
    $info = gd_info();
    return !empty($info['WebP Support']);
}

/**
 * Validates one entry of $_FILES and returns its temporary path. Errors use
 * the codes the web app translates.
 */
function acceptedUploadPath(mixed $file): string
{
    if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
        validateFields([['field' => 'image', 'code' => 'REQUIRED', 'message' => 'Choose one image file.']]);
    }
    $error = (int) $file['error'];
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        apiError(413, 'IMAGE_TOO_LARGE', 'The image is larger than the server accepts.', [
            ['field' => 'image', 'code' => 'IMAGE_TOO_LARGE', 'message' => 'Use an image of at most ' . intdiv(PRODUCT_IMAGE_MAX_BYTES, 1048576) . ' MB.'],
        ]);
    }
    if ($error === UPLOAD_ERR_NO_FILE) {
        validateFields([['field' => 'image', 'code' => 'REQUIRED', 'message' => 'Choose one image file.']]);
    }
    if ($error !== UPLOAD_ERR_OK) {
        apiError(422, 'UPLOAD_FAILED', 'The image could not be received. Try again.', [
            ['field' => 'image', 'code' => 'UPLOAD_FAILED', 'message' => 'The upload was interrupted.'],
        ]);
    }
    $path = (string) ($file['tmp_name'] ?? '');
    // is_uploaded_file() rejects any path that did not come from this request's upload.
    if ($path === '' || !is_uploaded_file($path)) {
        apiError(422, 'UPLOAD_FAILED', 'The image could not be received. Try again.');
    }
    $size = filesize($path);
    if ($size === false || $size > PRODUCT_IMAGE_MAX_BYTES) {
        apiError(413, 'IMAGE_TOO_LARGE', 'The image is too large.', [
            ['field' => 'image', 'code' => 'IMAGE_TOO_LARGE', 'message' => 'Use an image of at most ' . intdiv(PRODUCT_IMAGE_MAX_BYTES, 1048576) . ' MB.'],
        ]);
    }
    return $path;
}

/**
 * Checks the content of an image file. Returns [width, height, IMAGETYPE_*].
 * Usable on any local path (tests call it directly).
 */
function inspectImageFile(string $path): array
{
    $unsupported = static fn (): never => apiError(415, 'UNSUPPORTED_IMAGE_TYPE', 'Only JPEG, PNG and WebP images are accepted.', [
        ['field' => 'image', 'code' => 'UNSUPPORTED_IMAGE_TYPE', 'message' => 'Use a JPEG, PNG or WebP photo.'],
    ]);
    $mime = null;
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo === false ? null : finfo_file($finfo, $path);
    }
    $info = @getimagesize($path);
    if ($info === false || !isset($info[0], $info[1], $info[2])) {
        $unsupported();
    }
    $types = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
    $type = (int) $info[2];
    if (!isset($types[$type]) || ($mime !== null && $mime !== $types[$type])) {
        $unsupported();
    }
    [$width, $height] = [(int) $info[0], (int) $info[1]];
    if ($width < PRODUCT_IMAGE_MIN_SIDE || $height < PRODUCT_IMAGE_MIN_SIDE) {
        validateFields([['field' => 'image', 'code' => 'IMAGE_TOO_SMALL', 'message' => 'Use an image of at least ' . PRODUCT_IMAGE_MIN_SIDE . ' x ' . PRODUCT_IMAGE_MIN_SIDE . ' pixels.']]);
    }
    if ($width > PRODUCT_IMAGE_MAX_SIDE || $height > PRODUCT_IMAGE_MAX_SIDE || $width * $height > PRODUCT_IMAGE_MAX_PIXELS) {
        validateFields([['field' => 'image', 'code' => 'IMAGE_DIMENSIONS_TOO_LARGE', 'message' => 'The picture has too many pixels. Reduce it to about 4000 x 4000 pixels or fewer.']]);
    }
    return [$width, $height, $type];
}

/** Folder for product images, created on first use (never inside a path chosen by a client). */
function productImageDirectory(): string
{
    $directory = PRODUCT_IMAGE_DIR;
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        error_log('[Dammaanad API] Product image folder could not be created.');
        apiError(500, 'IMAGE_STORAGE_UNAVAILABLE', 'Images cannot be stored at the moment.');
    }
    if (!is_writable($directory)) {
        error_log('[Dammaanad API] Product image folder is not writable.');
        apiError(500, 'IMAGE_STORAGE_UNAVAILABLE', 'Images cannot be stored at the moment.');
    }
    return $directory;
}

/**
 * Decodes, resizes and writes the large image and the thumbnail.
 * @return array{fileName:string, thumbFileName:string, mimeType:string, width:int, height:int, byteSize:int}
 */
function storeProductImage(string $sourcePath): array
{
    if (!imageProcessingAvailable()) {
        apiError(503, 'IMAGE_PROCESSING_UNAVAILABLE', 'Image uploads need the PHP GD extension, which is not enabled on this server.');
    }
    [$width, $height, $type] = inspectImageFile($sourcePath);
    $source = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
        IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
        default => false,
    };
    if ($source === false) {
        validateFields([['field' => 'image', 'code' => 'IMAGE_UNREADABLE', 'message' => 'The image could not be read. Save it again as JPEG, PNG or WebP.']]);
    }
    $source = orientedImage($source, $sourcePath, $type);
    [$width, $height] = [imagesx($source), imagesy($source)];
    $webp = imageWebpOutput();
    $directory = productImageDirectory();
    $base = bin2hex(random_bytes(16));
    $extension = $webp ? 'webp' : 'jpg';
    $names = ['large' => $base . '.' . $extension, 'thumb' => $base . '-thumb.' . $extension];
    $written = [];
    try {
        $largeSize = null;
        foreach (['large' => PRODUCT_IMAGE_LARGE, 'thumb' => PRODUCT_IMAGE_THUMB] as $kind => $limit) {
            $scale = min(1, $limit / max($width, $height));
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));
            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            if ($webp) {
                imagealphablending($canvas, false);
                imagesavealpha($canvas, true);
                imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 255, 255, 255, 127));
            } else {
                // JPEG has no transparency: transparent areas become white.
                imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            }
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
            $target = $directory . DIRECTORY_SEPARATOR . $names[$kind];
            $temporary = $target . '.part';
            $ok = $webp ? imagewebp($canvas, $temporary, 82) : imagejpeg($canvas, $temporary, 85);
            imagedestroy($canvas);
            if (!$ok || !@rename($temporary, $target)) {
                @unlink($temporary);
                throw new RuntimeException('Image could not be written.');
            }
            $written[] = $target;
            if ($kind === 'large') {
                $largeSize = [$targetWidth, $targetHeight, (int) filesize($target)];
            }
        }
    } catch (Throwable $exception) {
        foreach ($written as $file) {
            @unlink($file);
        }
        imagedestroy($source);
        error_log('[Dammaanad API] Product image could not be written: ' . get_class($exception));
        apiError(500, 'IMAGE_STORAGE_UNAVAILABLE', 'Images cannot be stored at the moment.');
    }
    imagedestroy($source);
    return [
        'fileName' => $names['large'],
        'thumbFileName' => $names['thumb'],
        'mimeType' => $webp ? 'image/webp' : 'image/jpeg',
        'width' => $largeSize[0],
        'height' => $largeSize[1],
        'byteSize' => $largeSize[2],
    ];
}

/** Applies the EXIF orientation of a JPEG photo when the exif extension is available. */
function orientedImage(GdImage $image, string $path, int $type): GdImage
{
    if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
        return $image;
    }
    $exif = @exif_read_data($path);
    $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    $angle = match ($orientation) {
        3 => 180,
        6 => -90,
        8 => 90,
        default => 0,
    };
    if ($angle === 0) {
        return $image;
    }
    $rotated = imagerotate($image, $angle, 0);
    if ($rotated === false) {
        return $image;
    }
    imagedestroy($image);
    return $rotated;
}

/** Removes stored image files by their recorded names; anything else is ignored. */
function deleteProductImageFiles(string ...$names): void
{
    $directory = realpath(PRODUCT_IMAGE_DIR);
    if ($directory === false) {
        return;
    }
    foreach ($names as $name) {
        if (preg_match(PRODUCT_IMAGE_NAME_PATTERN, $name) !== 1) {
            continue;
        }
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        if (is_file($path) && !@unlink($path)) {
            error_log('[Dammaanad API] A removed product image file could not be deleted.');
        }
    }
}

/** 413 for bodies the server dropped because they exceed post_max_size (PHP then leaves $_FILES empty). */
function assertRequestBodyWithinLimit(): void
{
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $limit = iniBytes((string) ini_get('post_max_size'));
    if ($limit > 0 && $length > $limit) {
        apiError(413, 'IMAGE_TOO_LARGE', 'The image is larger than the server accepts.', [
            ['field' => 'image', 'code' => 'IMAGE_TOO_LARGE', 'message' => 'Use an image of at most ' . intdiv(PRODUCT_IMAGE_MAX_BYTES, 1048576) . ' MB.'],
        ]);
    }
}

function iniBytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }
    $number = (int) $value;
    return match (strtolower(substr($value, -1))) {
        'g' => $number * 1073741824,
        'm' => $number * 1048576,
        'k' => $number * 1024,
        default => $number,
    };
}
