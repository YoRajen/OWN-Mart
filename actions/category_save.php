<?php
/*
 * Add a category, or rename one.        POST (Categories panel on products.php)
 *   Add:    csrf, category_code, category_name
 *   Rename: csrf, category_id, category_name
 *
 * The code (2-10 letters, e.g. DR) becomes the prefix of new product ids, so it cannot be changed later.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/product_management.php';

use App\Services\DatabaseConnection;

pm_begin_action();

$categoryId = pm_post_uint('category_id', PHP_INT_MAX);
$isRename   = $categoryId !== null && $categoryId > 0;
$name       = pm_post_name('category_name');
$code       = strtoupper(pm_post_string('category_code'));
$oldName    = null;
$newCategoryId = null;

if ($name === '') {
    pm_fail('Please enter a category name.');
}
if (mb_strlen($name) > PM_CATEGORY_NAME_MAX) {
    pm_fail('The category name can be at most ' . PM_CATEGORY_NAME_MAX . ' characters.');
}
if (!$isRename && !preg_match('/^[A-Z]{2,10}$/', $code)) {
    pm_fail('The category code must be 2 to 10 letters, for example DR.');
}

$db = DatabaseConnection::getConnectionInstance();

try {
    if ($isRename) {
        $db->query('SELECT category_name FROM categories WHERE category_id = :id', ['id' => $categoryId]);
        $rows = $db->getFetchResults();
        if ($rows === []) {
            pm_fail('That category does not exist anymore.');
        }
        $oldName = (string) $rows[0]['category_name'];

        $db->query('UPDATE categories SET category_name = :name WHERE category_id = :id', ['name' => $name, 'id' => $categoryId]);
        $message = "Renamed category \"{$oldName}\" to \"{$name}\".";
    } else {
        $db->query(
            'INSERT INTO categories (category_code, category_name) VALUES (:code, :name)',
            ['code' => $code, 'name' => $name]
        );
        $newCategoryId = $db->getLastInsertId();
        $message = "Added category {$code}: {$name}.";
    }
} catch (\PDOException $e) {
    if (pm_is_duplicate($e)) {
        pm_fail($isRename
            ? "Another category is already called \"{$name}\"."
            : "A category with the code {$code} or the name \"{$name}\" already exists.");
    }
    error_log('Category save failed: ' . $e->getMessage());
    pm_fail('The category could not be saved. Please try again.');
}

activity_log($isRename ? 'category.update' : 'category.create', [
    'entity_type' => 'category',
    'entity_id' => (string) ($categoryId ?? $newCategoryId ?? ''),
    'description' => $isRename ? 'Category renamed.' : 'Category created.',
    'details' => $isRename
        ? ['old_name' => $oldName, 'new_name' => $name]
        : ['code' => $code, 'name' => $name],
]);

pm_done($message);
