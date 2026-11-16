<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Product photos. Every product has exactly one photo (required).
 *
 * - Files live in uploads/products/ and are served directly by Apache.
 * - The database (products.product_image) stores only the file name.
 * - The file name is generated here (never taken from the upload).
 * - Uploads are validated and re-encoded with GD, which strips metadata and anything that is not pixels.
 * - PLACEHOLDER is a tracked asset (assets/image/) used by the seed data and as a fallback.
 *   It is never deleted.
 */
final class ProductImage
{
    public const PLACEHOLDER = 'product-placeholder.svg';
    public const MAX_BYTES = 2 * 1024 * 1024; // 2 MB per upload
    public const MAX_SOURCE_PIXELS = 6000;    // reject absurdly large source images
    public const MAX_SIDE = 1200;             // stored images are scaled down to this

    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    /** Absolute filesystem path of the upload folder. */
    public static function uploadDir(): string
    {
        return dirname(__DIR__, 2) . '/uploads/products';
    }

    /** True for names this class generates, e.g. "dr001_9f2c41ab07d3.jpg". */
    public static function isStoredName(string $file): bool
    {
        return (bool) preg_match('/^[a-z0-9_-]{1,60}\.(jpg|png|webp)$/', $file);
    }

    /**
     * URL for an <img src>. Falls back to the placeholder when the name is empty, is the
     * placeholder itself, or the file is missing on disk.
     */
    public static function url(?string $file): string
    {
        $base = function_exists('base_path') ? base_path() : '';

        if ($file !== null && self::isStoredName($file) && is_file(self::uploadDir() . '/' . $file)) {
            return $base . '/uploads/products/' . $file;
        }
        return $base . '/assets/image/' . self::PLACEHOLDER;
    }

    /**
     * Validate and save an uploaded photo ($_FILES['product_image']).
     * Returns the generated file name to put in products.product_image.
     *
     * @throws \RuntimeException with a message that is safe to show to the user.
     */
    public static function store(array $upload, string $productId): string
    {
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new \RuntimeException('A product photo is required.');
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new \RuntimeException('The photo is too large (maximum 2 MB).');
        }
        $tmp = (string) ($upload['tmp_name'] ?? '');
        if ($error !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
            throw new \RuntimeException('The photo could not be uploaded. Please try again.');
        }
        if ((int) ($upload['size'] ?? 0) > self::MAX_BYTES || (int) filesize($tmp) > self::MAX_BYTES) {
            throw new \RuntimeException('The photo is too large (maximum 2 MB).');
        }

        // The real type comes from the file content, not from the browser or the extension
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::TYPES[$mime])) {
            throw new \RuntimeException('Only JPG, PNG or WebP photos are allowed.');
        }
        $info = @getimagesize($tmp);
        if ($info === false || $info[0] < 1 || $info[1] < 1
            || $info[0] > self::MAX_SOURCE_PIXELS || $info[1] > self::MAX_SOURCE_PIXELS) {
            throw new \RuntimeException('The photo is not a valid image, or its dimensions are too large.');
        }

        $image = @imagecreatefromstring((string) file_get_contents($tmp));
        if ($image === false) {
            throw new \RuntimeException('The photo could not be read. Try another file.');
        }
        if (imagesx($image) > self::MAX_SIDE || imagesy($image) > self::MAX_SIDE) {
            $scaled = imagescale(
                $image,
                imagesx($image) >= imagesy($image) ? self::MAX_SIDE : -1,
                imagesy($image) >  imagesx($image) ? self::MAX_SIDE : -1
            );
            if ($scaled !== false) {
                $image = $scaled;
            }
        }

        $dir  = self::prepareDir();
        $slug = trim((string) preg_replace('/[^a-z0-9_-]+/', '', strtolower($productId)), '_-');
        $name = ($slug !== '' ? substr($slug, 0, 30) : 'p') . '_' . bin2hex(random_bytes(6)) . '.' . self::TYPES[$mime];
        $path = $dir . '/' . $name;

        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($image, $path, 85),
            'image/webp' => imagewebp($image, $path, 85),
            default      => self::savePng($image, $path),
        };
        if (!$ok) {
            @unlink($path);
            throw new \RuntimeException('The photo could not be saved. Please try again.');
        }
        return $name;
    }

    /**
     * Delete a stored photo. Only files directly inside uploads/products/ with a generated
     * name are removed: never the placeholder, never anything outside the folder.
     * Returns true when a file was removed.
     */
    public static function delete(?string $file): bool
    {
        if ($file === null || $file === self::PLACEHOLDER || !self::isStoredName($file)) {
            return false;
        }
        $dir  = realpath(self::uploadDir());
        $real = realpath(self::uploadDir() . '/' . $file);
        if ($dir === false || $real === false || dirname($real) !== $dir || !is_file($real)) {
            return false;
        }
        return @unlink($real);
    }

    private static function savePng(\GdImage $image, string $path): bool
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        return imagepng($image, $path, 6);
    }

    /** Create the upload folder (and its .htaccess) when missing. */
    private static function prepareDir(): string
    {
        $dir = self::uploadDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('The upload folder could not be created.');
        }
        $htaccess = dirname($dir) . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "<FilesMatch \"\\.(php|phtml|phar|php[0-9]?)\$\">\n    Require all denied\n</FilesMatch>\n");
        }
        if (!is_writable($dir)) {
            throw new \RuntimeException('The upload folder is not writable.');
        }
        return $dir;
    }
}
