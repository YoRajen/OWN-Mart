<?php
/*
 * Add product (with its REQUIRED photo)        POST, multipart/form-data
 *
 * Planned flow:
 *   1. require_once __DIR__ . '/../bootstrap.php'; require_staff();  POST only; csrf_valid()
 *   2. Validate: name (1-150 chars), price >= 0, stock >= 0 (whole numbers), category exists,
 *      a photo was sent (REQUIRED). On any error: flash message + redirect back (no half-saved data).
 *   3. Start a transaction and generate the product id from the category code (e.g. DR004),
 *      locking the category's products so two requests cannot get the same id.
 *   4. $file = ProductImage::store($_FILES['product_image'], $productId);
 *        - checks size, real MIME type and dimensions, re-encodes the image, returns a generated file name
 *        - throws RuntimeException with a user-safe message ("A product photo is required.", ...)
 *   5. INSERT INTO products (product_id, product_name, product_price, product_stock, product_image, category_id)
 *      If the INSERT (or the commit) fails: ProductImage::delete($file) so no orphan file is left behind.
 *   6. Log the event in activity_logs (product.create) once ActivityLogger exists.
 *   7. $_SESSION['pm_flash'] = ['type' => 'ok', 'message' => '...']; redirect('products.php');  (PRG)
 */
