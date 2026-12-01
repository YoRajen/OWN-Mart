<?php
/*
 * Adjust stock: add (restock) or subtract (damaged, expired, counted wrong).     POST (products.php)
 * Fields: csrf, product_id, stock_change (e.g. 24 or -3)
 *
 * The change is applied to the current stock inside a transaction with the row locked,
 * so it adds up correctly with checkouts happening at the same time. Stock never goes below 0.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/product_management.php';

use App\Services\DatabaseConnection;

pm_begin_action();

$productId = pm_post_product_id();
$change    = pm_post_int('stock_change', PM_MAX_STOCK);

if ($productId === '') {
    pm_fail('Unknown product.');
}
if ($change === null || $change === 0) {
    pm_fail('Enter how many items to add (e.g. 24) or remove (e.g. -3).');
}

$db  = DatabaseConnection::getConnectionInstance();
$pdo = DatabaseConnection::getConnection();

try {
    $pdo->beginTransaction();

    $db->query(
        'SELECT product_name, product_stock FROM products WHERE product_id = :id FOR UPDATE',
        ['id' => $productId]
    );
    $rows = $db->getFetchResults();
    if ($rows === []) {
        throw new RuntimeException("Product {$productId} does not exist anymore.");
    }

    $name     = (string) $rows[0]['product_name'];
    $current  = (int) $rows[0]['product_stock'];
    $newStock = $current + $change;

    if ($newStock < 0) {
        throw new RuntimeException("{$name} has only {$current} in stock, so you cannot remove " . abs($change) . '.');
    }
    if ($newStock > PM_MAX_STOCK) {
        throw new RuntimeException('Stock can be at most ' . number_format(PM_MAX_STOCK, 0, ',', '.') . '.');
    }

    // Computed in PHP: product_stock is UNSIGNED, so "product_stock + -3" in SQL can fail
    $db->query('UPDATE products SET product_stock = :stock WHERE product_id = :id', ['stock' => $newStock, 'id' => $productId]);

    $pdo->commit();
} catch (\PDOException $e) {
    pm_rollback($pdo);
    error_log('Stock adjustment failed: ' . $e->getMessage());
    pm_fail('The stock could not be changed. Please try again.');
} catch (\RuntimeException $e) {
    pm_rollback($pdo);
    pm_fail($e->getMessage());
}

activity_log('product.stock', [
    'entity_type' => 'product',
    'entity_id' => $productId,
    'description' => 'Product stock adjusted.',
    'details' => [
        'old_stock' => $current,
        'change' => $change,
        'new_stock' => $newStock,
    ],
]);

$verb = $change > 0 ? 'Added ' . $change : 'Removed ' . abs($change);
pm_done("{$verb} {$name} ({$productId}). Stock is now {$newStock}.");
