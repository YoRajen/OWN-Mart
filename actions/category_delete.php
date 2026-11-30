<?php
/*
 * Delete an EMPTY category.        POST (Categories panel on products.php)
 * Fields: csrf, category_id
 *
 * A category that still has products cannot be deleted (move or delete the products first).
 * The category row is locked, so a product cannot be added to it while it is being deleted.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/product_management.php';

use App\Services\DatabaseConnection;

pm_begin_action();

$categoryId = pm_post_uint('category_id', PHP_INT_MAX);
if ($categoryId === null || $categoryId < 1) {
    pm_fail('Unknown category.');
}

$db  = DatabaseConnection::getConnectionInstance();
$pdo = DatabaseConnection::getConnection();

try {
    $pdo->beginTransaction();

    $db->query('SELECT category_name FROM categories WHERE category_id = :id FOR UPDATE', ['id' => $categoryId]);
    $rows = $db->getFetchResults();
    if ($rows === []) {
        throw new RuntimeException('That category was already deleted.');
    }
    $name = (string) $rows[0]['category_name'];

    $db->query('SELECT COUNT(*) AS n FROM products WHERE category_id = :id', ['id' => $categoryId]);
    $count = (int) ($db->getFetchResults()[0]['n'] ?? 0);
    if ($count > 0) {
        throw new RuntimeException("\"{$name}\" still has {$count} product(s). Move or delete them first.");
    }

    $db->query('DELETE FROM categories WHERE category_id = :id', ['id' => $categoryId]);

    $pdo->commit();
} catch (\PDOException $e) {
    pm_rollback($pdo);
    error_log('Category delete failed: ' . $e->getMessage());
    pm_fail('The category could not be deleted. Please try again.');
} catch (\RuntimeException $e) {
    pm_rollback($pdo);
    pm_fail($e->getMessage());
}

activity_log('category.delete', [
    'entity_type' => 'category',
    'entity_id' => (string) $categoryId,
    'description' => 'Category deleted.',
    'details' => ['name' => $name],
]);

pm_done("Deleted category \"{$name}\".");
