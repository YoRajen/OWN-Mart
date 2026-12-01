<?php
/*
 * Edit a product, optionally replacing its photo.     POST, multipart/form-data (edit form on products.php)
 * Fields: csrf, product_id, product_name, product_price, category_id, product_image (file, optional)
 *
 * The id never changes, also not when the category changes (old receipts and carts keep working).
 * Stock is not edited here: use actions/product_stock.php, which adds or subtracts, so a sale that
 * happens while the form is open is not overwritten.
 *
 * A new photo is saved first; the old file is removed only after the update is committed.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/product_management.php';

use App\Services\DatabaseConnection;
use App\Services\ProductImage;

pm_begin_action();

$productId  = pm_post_product_id();
$name       = pm_post_name('product_name');
$price      = pm_post_uint('product_price', PM_MAX_PRICE);
$categoryId = pm_post_uint('category_id', PHP_INT_MAX);
$photo      = pm_uploaded_photo(); // null: keep the current photo

if ($productId === '') {
    pm_fail('Unknown product.');
}
$back = 'products.php?edit=' . rawurlencode($productId);

$error = pm_validate_product($name, $price, $categoryId);
if ($error !== null) {
    pm_fail($error, $back);
}

$db      = DatabaseConnection::getConnectionInstance();
$pdo     = DatabaseConnection::getConnection();
$newFile = null;
$oldFile = null;

try {
    $pdo->beginTransaction();

    $db->query(
        'SELECT product_name, product_price, product_image, category_id FROM products WHERE product_id = :id FOR UPDATE',
        ['id' => $productId]
    );
    $rows = $db->getFetchResults();
    if ($rows === []) {
        pm_rollback($pdo);
        pm_fail("Product {$productId} does not exist anymore.");
    }
    $oldValues = [
        'name' => (string) $rows[0]['product_name'],
        'price' => $rows[0]['product_price'],
        'category_id' => $rows[0]['category_id'],
    ];
    $oldFile = (string) $rows[0]['product_image'];

    pm_lock_category($db, $categoryId); // the category must still exist

    $params = [
        'id'       => $productId,
        'name'     => $name,
        'price'    => $price,
        'category' => $categoryId,
    ];
    $setImage = '';
    if ($photo !== null) {
        $newFile = ProductImage::store($photo, $productId);
        $params['image'] = $newFile;
        $setImage = ', product_image = :image';
    }

    $db->query(
        "UPDATE products
         SET product_name = :name, product_price = :price, category_id = :category{$setImage}
         WHERE product_id = :id",
        $params
    );

    $pdo->commit();
} catch (\PDOException $e) {
    pm_rollback($pdo, $newFile);
    error_log('Product update failed: ' . $e->getMessage());
    pm_fail('The changes could not be saved. Please try again.', $back);
} catch (\RuntimeException $e) {
    pm_rollback($pdo, $newFile);
    pm_fail($e->getMessage(), $back);
} catch (\Throwable $e) {
    pm_rollback($pdo, $newFile);
    error_log('Product update failed: ' . $e->getMessage());
    pm_fail('The changes could not be saved. Please try again.', $back);
}

// After the commit: remove the replaced photo. A failure only leaves an orphan file, it never undoes the update.
if ($newFile !== null && ProductImage::isStoredName($oldFile) && !ProductImage::delete($oldFile)) {
    error_log("Product update: old photo '{$oldFile}' of {$productId} could not be removed.");
}

activity_log('product.update', [
    'entity_type' => 'product',
    'entity_id' => $productId,
    'description' => 'Product updated.',
    'details' => [
        'old' => $oldValues,
        'new' => [
            'name' => $name,
            'price' => $price,
            'category_id' => $categoryId,
            'image' => $newFile ?? $oldFile,
        ],
    ],
]);

pm_done("Saved changes to {$productId}: {$name}.");
