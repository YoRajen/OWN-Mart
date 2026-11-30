<?php
/*
 * Product Management  (cashier accounts after the staff password, and admins)
 *
 * Products
 *   - Add:    actions/product_create.php   (photo REQUIRED; id generated from the category code, e.g. DR004)
 *   - Edit:   products.php?edit=<id> -> actions/product_update.php   (name, price, category, optional new photo)
 *   - Stock:  actions/product_stock.php    (add or remove items; stock never goes below 0)
 *   - Delete: actions/product_delete.php   (also removes the photo file)
 * Categories
 *   - Add / rename: actions/category_save.php   (the code is fixed once created: it is the id prefix)
 *   - Delete:       actions/category_delete.php (only when the category has no products)
 *
 * Photos: JPG, PNG or WebP, 2 MB at most. App\Services\ProductImage validates and re-encodes them,
 * stores them in uploads/products/ and puts only the generated file name in products.product_image.
 *
 * Every action redirects back here with a one-time message in $_SESSION['pm_flash'].
 * Shared helpers and limits: includes/product_management.php
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/product_management.php';
pm_require_access();

use App\Models\Categories;
use App\Models\Products;
use App\Services\DatabaseConnection;
use App\Services\ProductImage;

$db       = DatabaseConnection::getConnectionInstance();
$catRows  = (new Categories($db))->getCachedCategories();
$prodRows = (new Products($db))->getCachedProducts();

// One-time message from the action scripts: ['type' => 'ok'|'error', 'message' => '...']
$flash = $_SESSION['pm_flash'] ?? null;
unset($_SESSION['pm_flash']);

// What was typed in the add form before a failed submit
$old = $_SESSION['pm_old'] ?? [];
unset($_SESSION['pm_old']);
$oldValue = static fn(string $key): string => is_string($old[$key] ?? null) ? $old[$key] : '';

// Product being edited (?edit=DR001)
$editId  = is_string($_GET['edit'] ?? null) ? $_GET['edit'] : '';
$editing = null;
foreach ($prodRows as $p) {
    if ($editId !== '' && (string) $p['product_id'] === $editId) {
        $editing = $p;
        break;
    }
}

// Products grouped by category, in category order; products without a (known) category come last
$groups = [];
foreach ($catRows as $cat) {
    $groups[(int) $cat['category_id']] = ['name' => (string) $cat['category_name'], 'products' => []];
}
$uncategorised = [];
foreach ($prodRows as $p) {
    $cid = (int) ($p['category_id'] ?? 0);
    if (isset($groups[$cid])) {
        $groups[$cid]['products'][] = $p;
    } else {
        $uncategorised[] = $p;
    }
}
if ($uncategorised !== []) {
    $groups[0] = ['name' => 'No category', 'products' => $uncategorised];
}

$rupiah = static fn($amount): string => 'Rp' . number_format((float) $amount, 0, ',', '.');
$action = static fn(string $file): string => $tbEsc($tbBase) . '/actions/' . $file;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OWN Mart -- Product Management</title>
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
        <?php if (is_array($flash)): ?>
            <p class="pm_note <?= ($flash['type'] ?? '') === 'ok' ? 'pm_note_ok' : 'pm_note_error' ?>"
                role="<?= ($flash['type'] ?? '') === 'ok' ? 'status' : 'alert' ?>">
                <?= $tbEsc((string) ($flash['message'] ?? '')) ?>
            </p>
        <?php endif; ?>

        <?php if ($editId !== '' && $editing === null): ?>
            <p class="pm_note pm_note_error" role="alert">Product <?= $tbEsc($editId) ?> was not found.</p>
        <?php endif; ?>

        <?php if ($editing !== null): ?>
            <!-- EDIT PRODUCT -->
            <section class="pm_panel pm_panel_edit" id="edit">
                <h2>Edit <?= $tbEsc((string) $editing['product_id']) ?></h2>
                <form class="pm_form" method="post" enctype="multipart/form-data" data-photo-form
                    action="<?= $action('product_update.php') ?>" novalidate>
                    <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                    <input type="hidden" name="product_id" value="<?= $tbEsc((string) $editing['product_id']) ?>">

                    <div class="pm_field">
                        <label for="edit_name">Name</label>
                        <input type="text" id="edit_name" name="product_name" maxlength="<?= PM_NAME_MAX ?>" required
                            value="<?= $tbEsc((string) $editing['product_name']) ?>">
                    </div>
                    <div class="pm_field">
                        <label for="edit_price">Price (Rp)</label>
                        <input type="number" id="edit_price" name="product_price" min="0" max="<?= PM_MAX_PRICE ?>" step="1" required
                            value="<?= (int) round((float) $editing['product_price']) ?>">
                    </div>
                    <div class="pm_field">
                        <label for="edit_category">Category</label>
                        <select id="edit_category" name="category_id" required>
                            <?php if (!isset($groups[(int) ($editing['category_id'] ?? 0)]) || (int) ($editing['category_id'] ?? 0) === 0): ?>
                                <option value="" disabled selected>Choose a category</option>
                            <?php endif; ?>
                            <?php foreach ($catRows as $cat): ?>
                                <option value="<?= (int) $cat['category_id'] ?>"
                                    <?= (int) $cat['category_id'] === (int) ($editing['category_id'] ?? 0) ? 'selected' : '' ?>>
                                    <?= $tbEsc((string) $cat['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="pm_field">
                        <span class="pm_label">Stock</span>
                        <div class="pm_static"><?= (int) $editing['product_stock'] ?> <span class="pm_hint">(change it in the list below)</span></div>
                    </div>

                    <div class="pm_field pm_photo_field">
                        <img class="pm_photo_preview" data-photo-preview alt="Current photo"
                            src="<?= $tbEsc(ProductImage::url($editing['product_image'] ?? null)) ?>">
                        <div>
                            <label for="edit_image">New photo (optional)</label>
                            <input type="file" id="edit_image" name="product_image" data-photo-input
                                accept="image/jpeg,image/png,image/webp">
                            <div class="pm_hint">Leave empty to keep the current photo. JPG, PNG or WebP, up to 2 MB.</div>
                            <div class="pm_error" data-photo-error role="alert"></div>
                        </div>
                    </div>

                    <div class="pm_field pm_buttons">
                        <button type="submit" class="pm_btn">Save changes</button>
                        <a class="pm_btn pm_btn_plain" href="<?= $tbEsc($tbBase) ?>/products.php">Cancel</a>
                    </div>
                </form>
            </section>
        <?php endif; ?>

        <!-- ADD PRODUCT -->
        <section class="pm_panel">
            <h2>Add product</h2>
            <?php if ($catRows === []): ?>
                <p class="pm_hint">Add a category first (see Categories below).</p>
            <?php endif; ?>
            <form class="pm_form" id="add_product_form" method="post" enctype="multipart/form-data" data-photo-form
                action="<?= $action('product_create.php') ?>" novalidate>
                <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">

                <div class="pm_field">
                    <label for="product_name">Name</label>
                    <input type="text" id="product_name" name="product_name" maxlength="<?= PM_NAME_MAX ?>" required
                        value="<?= $tbEsc($oldValue('product_name')) ?>">
                </div>
                <div class="pm_field">
                    <label for="product_price">Price (Rp)</label>
                    <input type="number" id="product_price" name="product_price" min="0" max="<?= PM_MAX_PRICE ?>" step="1" required
                        value="<?= $tbEsc($oldValue('product_price')) ?>">
                </div>
                <div class="pm_field">
                    <label for="product_stock">Stock</label>
                    <input type="number" id="product_stock" name="product_stock" min="0" max="<?= PM_MAX_STOCK ?>" step="1" required
                        value="<?= $tbEsc($oldValue('product_stock')) ?>">
                </div>
                <div class="pm_field">
                    <label for="category_id">Category</label>
                    <select id="category_id" name="category_id" required>
                        <option value="" disabled <?= $oldValue('category_id') === '' ? 'selected' : '' ?>>Choose a category</option>
                        <?php foreach ($catRows as $cat): ?>
                            <option value="<?= (int) $cat['category_id'] ?>"
                                <?= $oldValue('category_id') === (string) $cat['category_id'] ? 'selected' : '' ?>>
                                <?= $tbEsc((string) $cat['category_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Photo is REQUIRED -->
                <div class="pm_field pm_photo_field">
                    <img class="pm_photo_preview" data-photo-preview alt="Photo preview"
                        src="<?= $tbEsc(ProductImage::url(null)) ?>">
                    <div>
                        <label for="product_image">Photo (required)</label>
                        <input type="file" id="product_image" name="product_image" required data-photo-input
                            accept="image/jpeg,image/png,image/webp">
                        <div class="pm_hint">JPG, PNG or WebP, up to 2 MB. Landscape (4:3) photos look best.</div>
                        <div class="pm_error" data-photo-error role="alert"></div>
                    </div>
                </div>

                <div class="pm_field">
                    <button type="submit" class="pm_btn">Add product</button>
                </div>
            </form>
        </section>

        <!-- PRODUCT LIST, grouped by category -->
        <section class="pm_panel">
            <h2>Products (<?= count($prodRows) ?>)</h2>
            <div class="pm_table_wrap">
                <table class="pm_table">
                    <thead>
                        <tr>
                            <th>Photo</th><th>ID</th><th>Name</th><th>Price</th><th>Stock</th><th>Add / remove stock</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($prodRows === []): ?>
                            <tr><td colspan="7">No products yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($groups as $group): ?>
                            <?php if ($group['products'] === []) { continue; } ?>
                            <tr class="pm_group_row">
                                <th colspan="7"><?= $tbEsc($group['name']) ?> (<?= count($group['products']) ?>)</th>
                            </tr>
                            <?php foreach ($group['products'] as $p): ?>
                                <?php $pid = (string) $p['product_id']; ?>
                                <tr class="<?= $editing !== null && $pid === (string) $editing['product_id'] ? 'pm_row_active' : '' ?>">
                                    <td>
                                        <img class="pm_thumb" width="64" height="48" loading="lazy"
                                            src="<?= $tbEsc(ProductImage::url($p['product_image'] ?? null)) ?>"
                                            alt="<?= $tbEsc((string) $p['product_name']) ?>">
                                    </td>
                                    <td><?= $tbEsc($pid) ?></td>
                                    <td><?= $tbEsc((string) $p['product_name']) ?></td>
                                    <td><?= $rupiah($p['product_price']) ?></td>
                                    <td class="<?= (int) $p['product_stock'] === 0 ? 'pm_out' : '' ?>"><?= (int) $p['product_stock'] ?></td>
                                    <td>
                                        <form class="pm_inline" method="post" action="<?= $action('product_stock.php') ?>">
                                            <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                                            <input type="hidden" name="product_id" value="<?= $tbEsc($pid) ?>">
                                            <input type="number" name="stock_change" step="1" required placeholder="+24 / -3"
                                                min="<?= -PM_MAX_STOCK ?>" max="<?= PM_MAX_STOCK ?>"
                                                aria-label="Add or remove stock for <?= $tbEsc((string) $p['product_name']) ?>">
                                            <button type="submit" class="pm_btn pm_btn_small">Apply</button>
                                        </form>
                                    </td>
                                    <td>
                                        <div class="pm_row_actions">
                                            <a class="pm_btn pm_btn_small pm_btn_plain"
                                                href="<?= $tbEsc($tbBase) ?>/products.php?edit=<?= $tbEsc(rawurlencode($pid)) ?>#edit">Edit</a>
                                            <form method="post" action="<?= $action('product_delete.php') ?>"
                                                onsubmit="return confirm(<?= $tbEsc((string) json_encode("Delete {$pid} and its photo? This cannot be undone.", JSON_HEX_TAG | JSON_HEX_AMP)) ?>);">
                                                <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                                                <input type="hidden" name="product_id" value="<?= $tbEsc($pid) ?>">
                                                <button type="submit" class="pm_btn pm_btn_small pm_btn_danger">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- CATEGORIES -->
        <section class="pm_panel">
            <h2>Categories</h2>
            <div class="pm_table_wrap">
                <table class="pm_table">
                    <thead>
                        <tr><th>Code</th><th>Name</th><th>Products</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php if ($catRows === []): ?>
                            <tr><td colspan="4">No categories yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($catRows as $cat): ?>
                            <?php
                            $cid   = (int) $cat['category_id'];
                            $count = count($groups[$cid]['products'] ?? []);
                            ?>
                            <tr>
                                <td><?= $tbEsc((string) $cat['category_code']) ?></td>
                                <td>
                                    <form class="pm_inline" method="post" action="<?= $action('category_save.php') ?>">
                                        <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                                        <input type="hidden" name="category_id" value="<?= $cid ?>">
                                        <input type="text" name="category_name" maxlength="<?= PM_CATEGORY_NAME_MAX ?>" required
                                            value="<?= $tbEsc((string) $cat['category_name']) ?>"
                                            aria-label="Name of category <?= $tbEsc((string) $cat['category_code']) ?>">
                                        <button type="submit" class="pm_btn pm_btn_small pm_btn_plain">Rename</button>
                                    </form>
                                </td>
                                <td><?= $count ?></td>
                                <td>
                                    <form method="post" action="<?= $action('category_delete.php') ?>"
                                        onsubmit="return confirm('Delete this category?');">
                                        <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                                        <input type="hidden" name="category_id" value="<?= $cid ?>">
                                        <button type="submit" class="pm_btn pm_btn_small pm_btn_danger"
                                            <?= $count > 0 ? 'disabled title="Only empty categories can be deleted"' : '' ?>>Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <h3 class="pm_subheading">Add category</h3>
            <form class="pm_form" method="post" action="<?= $action('category_save.php') ?>">
                <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                <div class="pm_field">
                    <label for="category_code">Code (id prefix)</label>
                    <input type="text" id="category_code" name="category_code" required minlength="2" maxlength="10"
                        pattern="[A-Za-z]{2,10}" placeholder="e.g. BV" title="2 to 10 letters">
                </div>
                <div class="pm_field">
                    <label for="category_name">Name</label>
                    <input type="text" id="category_name" name="category_name" required maxlength="<?= PM_CATEGORY_NAME_MAX ?>"
                        placeholder="e.g. Beverages">
                </div>
                <div class="pm_field">
                    <button type="submit" class="pm_btn">Add category</button>
                </div>
            </form>
            <p class="pm_hint">The code becomes the start of new product ids (BV001, BV002, ...) and cannot be changed later.</p>
        </section>
    </main>

    <script>
        // Client-side convenience only; the server checks the photo again (type, size, content).
        document.querySelectorAll('form[data-photo-form]').forEach((form) => {
            const input = form.querySelector('[data-photo-input]');
            const preview = form.querySelector('[data-photo-preview]');
            const error = form.querySelector('[data-photo-error]');
            const original = preview.src;
            const MAX = 2 * 1024 * 1024;
            const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

            function check() {
                const file = input.files[0];
                if (!file) { return input.required ? 'Please choose a product photo.' : ''; }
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
        });
    </script>
</body>

</html>
