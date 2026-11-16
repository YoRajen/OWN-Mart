<?php
/*
 * Delete product and remove its photo file       POST
 *
 * Planned flow:
 *   1. require_once __DIR__ . '/../bootstrap.php'; require_staff();  POST only; csrf_valid()
 *   2. Start a transaction:
 *        SELECT product_image FROM products WHERE product_id = :id FOR UPDATE
 *      Unknown id -> flash error and redirect.
 *   3. Once sales history exists (sale_items): do not hard-delete a product that was ever sold.
 *      Archive it instead (is_active = 0, hidden from the order screen) and keep its photo for old receipts.
 *   4. DELETE FROM products WHERE product_id = :id; COMMIT.
 *   5. AFTER the commit: ProductImage::delete($file)
 *        - removes uploads/products/<file> only; the shared placeholder and any name outside the
 *          upload folder are never touched
 *        - a failed unlink must not undo the delete: write it to error_log / activity_logs
 *          (an orphan file can be cleaned up later)
 *   6. Log the event in activity_logs (product.delete, with the id and file name).
 *   7. $_SESSION['pm_flash'] = ['type' => 'ok', 'message' => '...']; redirect('products.php');  (PRG)
 */
