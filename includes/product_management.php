<?php

declare(strict_types=1);

/*
 * Shared helpers for Product Management: products.php and the action scripts
 * actions/product_*.php and actions/category_*.php.
 *
 * Include it after bootstrap.php:
 *   require_once __DIR__ . '/../bootstrap.php';
 *   require_once __DIR__ . '/../includes/product_management.php';
 */

use App\Services\DatabaseConnection;
use App\Services\ProductImage;

const PM_MAX_PRICE = 1000000000;  // Rp 1.000.000.000; products.product_price is DECIMAL(12,2)
const PM_MAX_STOCK = 1000000;     // per product, and per single stock adjustment
const PM_NAME_MAX = 150;          // products.product_name VARCHAR(150)
const PM_CATEGORY_NAME_MAX = 100; // categories.category_name VARCHAR(100)

// ---------------------------------------------------------------------
// Access and request handling
// ---------------------------------------------------------------------

/**
 * Same rule as products.php: a cashier (kiosk) account needs the staff password unlock,
 * every other account must be an admin.
 */
function pm_require_access(): void
{
    if (is_kiosk()) {
        require_staff();
    } else {
        require_role('admin');
    }
}

/** Guard for every action script: access check, POST only, CSRF token. */
function pm_begin_action(): void
{
    pm_require_access();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Method Not Allowed');
    }

    // A request larger than post_max_size arrives with empty $_POST and $_FILES
    if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        pm_fail('The upload is too large. A photo can be at most 2 MB.');
    }

    $token = $_POST['csrf'] ?? null;
    if (!csrf_valid(is_string($token) ? $token : null)) {
        pm_fail('Your session has expired. Please try again.');
    }
}

/** One-time message shown by products.php. $type is 'ok' or 'error'. */
function pm_flash(string $type, string $message): void
{
    $_SESSION['pm_flash'] = ['type' => $type, 'message' => $message];
}

/** Show an error on products.php (or $back) and stop. */
function pm_fail(string $message, string $back = 'products.php'): never
{
    pm_flash('error', $message);
    redirect($back);
}

/** Show a success message on products.php and stop (Post/Redirect/Get). */
function pm_done(string $message): never
{
    pm_flash('ok', $message);
    redirect('products.php');
}

/** Roll back an open transaction and remove a photo stored during it. */
function pm_rollback(?\PDO $pdo, ?string $storedFile = null): void
{
    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($storedFile !== null) {
        ProductImage::delete($storedFile);
    }
}

/** True for a duplicate-key error (UNIQUE or PRIMARY KEY). */
function pm_is_duplicate(\PDOException $e): bool
{
    return (int) ($e->errorInfo[1] ?? 0) === 1062;
}

// ---------------------------------------------------------------------
// Input
// ---------------------------------------------------------------------

/** A trimmed string field, or '' when missing or not a string. */
function pm_post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** A display name: whitespace collapsed to single spaces. */
function pm_post_name(string $key): string
{
    return (string) preg_replace('/\s+/u', ' ', pm_post_string($key));
}

/** A whole number 0..$max, or null when the field is empty or invalid. */
function pm_post_uint(string $key, int $max): ?int
{
    $value = pm_post_string($key);
    if (!preg_match('/^\d{1,10}$/', $value)) {
        return null;
    }
    $number = (int) $value;
    return $number <= $max ? $number : null;
}

/** A whole number that may be negative (-$max..$max), or null when invalid. */
function pm_post_int(string $key, int $max): ?int
{
    $value = pm_post_string($key);
    if (!preg_match('/^[+-]?\d{1,10}$/', $value)) {
        return null;
    }
    $number = (int) $value;
    return abs($number) <= $max ? $number : null;
}

/** A product id from the form (the ids look like DR001). */
function pm_post_product_id(): string
{
    $id = pm_post_string('product_id');
    return preg_match('/^[A-Za-z0-9_-]{1,20}$/', $id) ? $id : '';
}

/**
 * The uploaded photo field, or null when no file was chosen.
 * Anything malformed (e.g. product_image[] arrays) is passed on as an upload error.
 */
function pm_uploaded_photo(): ?array
{
    $file = $_FILES['product_image'] ?? null;
    if (!is_array($file) || !isset($file['error'])) {
        return null;
    }
    if (!is_int($file['error'])) {
        return ['error' => UPLOAD_ERR_CANT_WRITE]; // reported by ProductImage::store() as a failed upload
    }
    return $file['error'] === UPLOAD_ERR_NO_FILE ? null : $file;
}

/** Validation shared by "add" and "edit". Returns an error message, or null when valid. */
function pm_validate_product(string $name, ?int $price, ?int $categoryId): ?string
{
    if ($name === '') {
        return 'Please enter a product name.';
    }
    if (mb_strlen($name) > PM_NAME_MAX) {
        return 'The product name can be at most ' . PM_NAME_MAX . ' characters.';
    }
    if ($price === null) {
        return 'The price must be a whole number of rupiah, at most Rp' . number_format(PM_MAX_PRICE, 0, ',', '.') . '.';
    }
    if ($categoryId === null || $categoryId < 1) {
        return 'Please choose a category.';
    }
    return null;
}

// ---------------------------------------------------------------------
// Database helpers (call inside a transaction)
// ---------------------------------------------------------------------

/**
 * Lock a category row and return its code. Locking it makes concurrent "add product" requests for the
 * same category wait for each other, so they cannot generate the same product id.
 *
 * @throws RuntimeException when the category does not exist.
 */
function pm_lock_category(DatabaseConnection $db, int $categoryId): string
{
    $db->query('SELECT category_code FROM categories WHERE category_id = :id FOR UPDATE', ['id' => $categoryId]);
    $rows = $db->getFetchResults();
    if ($rows === []) {
        throw new RuntimeException('That category does not exist anymore. Please choose another one.');
    }
    return (string) $rows[0]['category_code'];
}

/** Next free id for a category code: DR001, DR002, ... (the highest existing number + 1). */
function pm_next_product_id(DatabaseConnection $db, string $code): string
{
    $db->query(
        'SELECT product_id FROM products WHERE product_id LIKE :prefix',
        ['prefix' => addcslashes($code, '%_\\') . '%']
    );

    $highest = 0;
    $pattern = '/^' . preg_quote($code, '/') . '(\d+)$/i';
    foreach ($db->getFetchResults() as $row) {
        if (preg_match($pattern, (string) $row['product_id'], $match)) {
            $highest = max($highest, (int) $match[1]);
        }
    }

    $id = $code . str_pad((string) ($highest + 1), 3, '0', STR_PAD_LEFT);
    if (strlen($id) > 20) {
        throw new RuntimeException('This category has run out of product ids.');
    }
    return $id;
}
