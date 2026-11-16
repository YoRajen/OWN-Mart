<?php
/*
 * Product Management  (cashier accounts, after the staff password)
 *
 * SKELETON: the page shows real data, but the add and delete actions are still placeholders
 * (actions/product_create.php and actions/product_delete.php contain only comments).
 *
 * Every product has a REQUIRED photo:
 *   - Add: the form cannot be submitted without a photo (the server checks it again).
 *     JPG, PNG or WebP, 2 MB at most. App\Services\ProductImage::store() validates it,
 *     re-encodes it and returns a generated file name for products.product_image.
 *   - Delete: the product row is removed, then its photo file in uploads/products/ is removed too
 *     (App\Services\ProductImage::delete(); the shared placeholder is never deleted).
 *   - Edit (later): a new photo replaces the old one, and the old file is removed after the update.
 *
 * Planned:
 *   - Guard: require_staff();   (a cashier account must unlock the staff menu with its password first;
 *                              admins are sent to their own pages)
 *   - Categories
 *       * Default categories come from the seed data (Drinks, Food, Snacks)
 *       * Add a new category (code + name), rename; block deleting a category that still has products
 *   - Products
 *       * List grouped by category: photo, id, name, price, stock
 *       * Add product (name, price, stock, category, photo); the id is generated from the category code
 *       * Edit product, change photo, delete product (and its photo)
 *       * Adjust stock (restock)
 *   - Page layout: include includes/topbar.php after <body>
 */
require_once __DIR__ . '/bootstrap.php';
if (!is_kiosk()){
    require_role('admin');
} else {
    require_staff();
}

use App\Models\Categories;
use App\Models\Products;
use App\Services\DatabaseConnection;
use App\Services\ProductImage;

$db        = DatabaseConnection::getConnectionInstance();
$catRows   = (new Categories($db))->getCachedCategories();
$prodRows  = (new Products($db))->getCachedProducts();

// One-time message from the action scripts: ['type' => 'ok'|'error', 'message' => '...']
$flash = $_SESSION['pm_flash'] ?? null;
unset($_SESSION['pm_flash']);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OWN Cashier -- Product Management</title>
    <!-- Retro Google Fonts: Space Grotesk (Neo-Retro Grotesque) & Space Mono (Mechanical Monospace / Dot-matrix) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Space+Mono:ital,wght@0,400;0,700;1,400&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="<?= $tbEsc($tbBase) ?>/assets/css/styles.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/styles.css') ?>">
    <link rel="stylesheet" href="<?= $tbEsc($tbBase) ?>/assets/css/product_image.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/product_image.css') ?>">
    <style>body { overflow: auto; }</style>
</head>

<body>
    <?php require __DIR__ . '/includes/topbar.php'; ?>

    <main class="pm_main">
        <p class="pm_note">Skeleton: adding and deleting products is not implemented yet (see TODO.md, section 7).</p>

        <?php if ($flash !== null): ?>
            <p class="pm_note" role="status"><?= $tbEsc((string) ($flash['message'] ?? '')) ?></p>
        <?php endif; ?>

        <!-- ADD PRODUCT -->
        <section class="pm_panel">
            <h2>Add product</h2>
            <form class="pm_form" id="add_product_form" method="post" enctype="multipart/form-data"
                action="<?= $tbEsc($tbBase) ?>/actions/product_create.php" novalidate>
                <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">

                <div class="pm_field">
                    <label for="product_name">Name</label>
                    <input type="text" id="product_name" name="product_name" maxlength="150" required>
                </div>
                <div class="pm_field">
                    <label for="product_price">Price (Rp)</label>
                    <input type="number" id="product_price" name="product_price" min="0" step="100" required>
                </div>
                <div class="pm_field">
                    <label for="product_stock">Stock</label>
                    <input type="number" id="product_stock" name="product_stock" min="0" step="1" required>
                </div>
                <div class="pm_field">
                    <label for="category_id">Category</label>
                    <select id="category_id" name="category_id" required>
                        <option value="" disabled selected>Choose a category</option>
                        <?php foreach ($catRows as $cat): ?>
                            <option value="<?= (int) $cat['category_id'] ?>"><?= $tbEsc((string) $cat['category_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Photo is REQUIRED -->
                <div class="pm_field pm_photo_field">
                    <img class="pm_photo_preview" id="photo_preview" alt="Photo preview"
                        src="<?= $tbEsc(ProductImage::url(null)) ?>">
                    <div>
                        <label for="product_image">Photo (required)</label>
                        <input type="file" id="product_image" name="product_image" required
                            accept="image/jpeg,image/png,image/webp">
                        <div class="pm_hint">JPG, PNG or WebP, up to 2 MB. Landscape (4:3) photos look best.</div>
                        <div class="pm_error" id="photo_error" role="alert"></div>
                    </div>
                </div>

                <div class="pm_field">
                    <button type="submit" class="pm_btn">Add product</button>
                </div>
            </form>
        </section>

        <!-- PRODUCT LIST -->
        <section class="pm_panel">
            <h2>Products</h2>
            <div class="pm_table_wrap">
                <table class="pm_table">
                    <thead>
                        <tr>
                            <th>Photo</th><th>ID</th><th>Name</th><th>Category</th><th>Price</th><th>Stock</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($prodRows) === 0): ?>
                            <tr><td colspan="7">No products yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($prodRows as $p): ?>
                            <tr>
                                <td>
                                    <img class="pm_thumb" width="64" height="48" loading="lazy"
                                        src="<?= $tbEsc(ProductImage::url($p['product_image'] ?? null)) ?>"
                                        alt="<?= $tbEsc((string) $p['product_name']) ?>">
                                </td>
                                <td><?= $tbEsc((string) $p['product_id']) ?></td>
                                <td><?= $tbEsc((string) $p['product_name']) ?></td>
                                <td><?= $tbEsc((string) ($p['category_name'] ?? '-')) ?></td>
                                <td>Rp<?= number_format((float) $p['product_price'], 0, ',', '.') ?></td>
                                <td><?= (int) $p['product_stock'] ?></td>
                                <td>
                                    <!-- Edit: planned -->
                                    <form method="post" action="<?= $tbEsc($tbBase) ?>/actions/product_delete.php"
                                        onsubmit="return confirm('Delete this product and its photo? This cannot be undone.');">
                                        <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                                        <input type="hidden" name="product_id" value="<?= $tbEsc((string) $p['product_id']) ?>">
                                        <button type="submit" class="pm_btn pm_btn_danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script>
        // Client-side convenience only; the server checks the photo again (type, size, content).
        (() => {
            const form = document.getElementById('add_product_form');
            const input = document.getElementById('product_image');
            const preview = document.getElementById('photo_preview');
            const error = document.getElementById('photo_error');
            const original = preview.src;
            const MAX = 2 * 1024 * 1024;
            const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

            function check() {
                const file = input.files[0];
                if (!file) { return 'Please choose a product photo.'; }
                if (!TYPES.includes(file.type)) { return 'Only JPG, PNG or WebP photos are allowed.'; }
                if (file.size > MAX) { return 'The photo is too large (maximum 2 MB).'; }
                return '';
            }

            input.addEventListener('change', () => {
                error.textContent = check();
                const file = input.files[0];
                preview.src = (file && !error.textContent) ? URL.createObjectURL(file) : original;
            });

            form.addEventListener('submit', (event) => {
                error.textContent = check();
                if (error.textContent || !form.checkValidity()) {
                    event.preventDefault();
                    form.reportValidity();
                }
            });
        })();
    </script>
</body>

</html>
