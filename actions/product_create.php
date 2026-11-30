<?php
/*
 * Add a product with its REQUIRED photo.        POST, multipart/form-data (form on products.php)
 * Fields: csrf, product_name, product_price, product_stock, category_id, product_image (file)
 *
 * The id is generated from the category code (DR001, DR002, ...). The photo is validated and
 * re-encoded by ProductImage::store(); if saving the row fails, the stored photo is removed again.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/product_management.php';

use App\Services\DatabaseConnection;
use App\Services\ProductImage;

pm_begin_action();

$name       = pm_post_name('product_name');
$price      = pm_post_uint('product_price', PM_MAX_PRICE);
$stock      = pm_post_uint('product_stock', PM_MAX_STOCK);
$categoryId = pm_post_uint('category_id', PHP_INT_MAX);
$photo      = pm_uploaded_photo();

// Keep what was typed, so the form is not empty after an error (the photo has to be chosen again)
$_SESSION['pm_old'] = [
    'product_name'  => $name,
    'product_price' => pm_post_string('product_price'),
    'product_stock' => pm_post_string('product_stock'),
    'category_id'   => pm_post_string('category_id'),
];

$error = pm_validate_product($name, $price, $categoryId);
if ($error === null && $stock === null) {
    $error = 'The stock must be a whole number from 0 to ' . number_format(PM_MAX_STOCK, 0, ',', '.') . '.';
}
if ($error === null && $photo === null) {
    $error = 'A product photo is required.';
}
if ($error !== null) {
    pm_fail($error);
}

$db        = DatabaseConnection::getConnectionInstance();
$pdo       = DatabaseConnection::getConnection();
$file      = null;
$productId = '';

try {
    $pdo->beginTransaction();

    $code      = pm_lock_category($db, $categoryId);
    $productId = pm_next_product_id($db, $code);
    $file      = ProductImage::store($photo, $productId); // throws RuntimeException with a user-safe message

    $db->query(
        'INSERT INTO products (product_id, product_name, product_price, product_stock, product_image, category_id)
         VALUES (:id, :name, :price, :stock, :image, :category)',
        [
            'id'       => $productId,
            'name'     => $name,
            'price'    => $price,
            'stock'    => $stock,
            'image'    => $file,
            'category' => $categoryId,
        ]
    );

    $pdo->commit();
} catch (\PDOException $e) { // before RuntimeException: PDOException extends it, and its message is not for users
    pm_rollback($pdo, $file);
    error_log('Product create failed: ' . $e->getMessage());
    pm_fail('The product could not be saved. Please try again.');
} catch (\RuntimeException $e) {
    pm_rollback($pdo, $file);
    pm_fail($e->getMessage());
} catch (\Throwable $e) {
    pm_rollback($pdo, $file);
    error_log('Product create failed: ' . $e->getMessage());
    pm_fail('The product could not be saved. Please try again.');
}

activity_log('product.create', [
    'entity_type' => 'product',
    'entity_id' => $productId,
    'description' => 'Product created.',
    'details' => [
        'name' => $name,
        'price' => $price,
        'stock' => $stock,
        'category_id' => $categoryId,
        'image' => $file,
    ],
]);

unset($_SESSION['pm_old']);
pm_done("Added {$productId}: {$name}.");
