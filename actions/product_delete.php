<?php
/*
 * Delete a product and remove its photo file.        POST (delete button on products.php)
 * Fields: csrf, product_id
 *
 * The row is deleted in a transaction; the photo file is removed only AFTER the commit.
 * A failed file removal is logged and never undoes the delete (an orphan file can be cleaned up later).
 *
 * Note: once sales history exists (sale_items, see TODO.md section 8), a product that was ever sold
 * should be archived (is_active = 0) instead of deleted, and keep its photo for old receipts.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/product_management.php';

use App\Services\DatabaseConnection;
use App\Services\ProductImage;

pm_begin_action();

$productId = pm_post_product_id();
if ($productId === '') {
    pm_fail('Unknown product.');
}

$db  = DatabaseConnection::getConnectionInstance();
$pdo = DatabaseConnection::getConnection();

try {
    $pdo->beginTransaction();

    $db->query(
        'SELECT product_name, product_image FROM products WHERE product_id = :id FOR UPDATE',
        ['id' => $productId]
    );
    $rows = $db->getFetchResults();
    if ($rows === []) {
        throw new RuntimeException("Product {$productId} was already deleted.");
    }
    $name = (string) $rows[0]['product_name'];
    $file = (string) $rows[0]['product_image'];

    $db->query('DELETE FROM products WHERE product_id = :id', ['id' => $productId]);

    $pdo->commit();
} catch (\PDOException $e) {
    pm_rollback($pdo);
    error_log('Product delete failed: ' . $e->getMessage());
    pm_fail('The product could not be deleted. Please try again.');
} catch (\RuntimeException $e) {
    pm_rollback($pdo);
    pm_fail($e->getMessage());
}

// After the commit. ProductImage::delete() never touches the shared placeholder or anything outside uploads/products/
if (ProductImage::isStoredName($file) && !ProductImage::delete($file)) {
    error_log("Product delete: photo '{$file}' of {$productId} could not be removed.");
}

activity_log('product.delete', [
    'entity_type' => 'product',
    'entity_id' => $productId,
    'description' => 'Product deleted.',
    'details' => ['name' => $name, 'image' => $file],
]);

pm_done("Deleted {$productId}: {$name}.");
