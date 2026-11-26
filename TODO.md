# TODO

Legend: `[x]` done, `[ ]` to do.

## 1. Fix before anything else

These are bugs in the existing backend that break login, "remember me" or the cashier screen.

- [x] `DatabaseConnection`: replace `$this->connection` / `$this->instance` with `self::$connection` / `self::$instance`
      (`query()`, `getLastInsertId()`, `__destruct()`)
- [x] `TokenCredential`: give `$tokenData` a default (`private ?array $tokenData = null;`)
- [x] `TokenCredential::isTokenValid()`: wrap `array_filter` in `array_values()` before reading `$result[0]`
- [x] `Authentication`: rewrite `checkTokenAuthentication()` (uses undefined `$_SESSION['token']`,
      and logs in a ghost user if the account was deleted) and use `getConnectionInstance()` in the constructor
- [x] `BaseModel::__serialize()` must return `array`
- [x] `LoadEnv::fromFile()` must accept a file path, and skip lines without `=`
- [x] `index.php`: sort categories by `category_id`, not `id`
- [x] Add the `role` column to `users` (`ALTER TABLE ...`, see README)
- [x] Create the first admin account (see README, step 4)
- [x] Existing database: run the `CREATE TABLE IF NOT EXISTS activity_logs` statement from the README

## 2. Done

- [x] Autoloader (`autoload.php`)
- [x] SQL schema and sample data
- [x] `do_checkout.php` converted to PDO and `DatabaseConnection`
- [x] Login page, logout, session bootstrap, CSRF, login lockout
- [x] Absolute redirects and rejection of `/page.php/extra` URLs
- [x] Role-aware top bar (`includes/topbar.php`)
- [x] Placeholder pages: `accounts.php`, `dashboard.php`, `products.php`, `logs.php`
- [x] `activity_logs` table in the schema (append-only audit log)
- [x] Log Management link in the admin top bar
- [x] README rewritten
- [x] Product photos groundwork: required `products.product_image` column, `App/Services/ProductImage.php`
      (store, delete, url), shared placeholder image, `uploads/.htaccess`
- [x] Order screen shows the photo on every product card (`assets/css/product_image.css`)
- [x] `products.php` skeleton with the add form (photo required) and the product list
- [x] `index.php`: category buttons now loop over the rows (`$catResult`), and script.js and CSS links use `$tbBase`
- [x] Self-service mode: `home.php`, always-signed-in cashier session, password required to log out,
      staff password gate (`staff_gate.php`) for Dashboard and Product Management, idle reset (`assets/kiosk.js`),
      30 minute idle timeout for admins

## 3. Wire up the top bar and access control

- [ ] Include `includes/topbar.php` in `index.php` (replace the old `.top_bar` block) and remove the old logout form if you added one
- [ ] `index.php`: `require_login();` at the top (kiosk accounts land here from `home.php`)
- [ ] `actions/do_checkout.php`: `require_login(true);`
- [ ] Decide what an admin sees at `index.php` (admins land on `accounts.php`; the top bar offers them no cashier link)
- [ ] `script.js`: after a successful checkout go to `home.php?thanks=1` instead of `location.reload()`
- [ ] `accounts.php` and `logs.php`: `require_role('admin');`
- [ ] `dashboard.php` and `products.php`: `require_staff();`
      (done for `products.php` and its actions via `pm_require_access()`: kiosk needs the staff unlock, other accounts must be admin;
      decide whether admins should keep access)
- [ ] Move `cashier_system.sql` into `database/` (then change the path in README again)
- [ ] Add `uploads/*` and `!uploads/.htaccess` to `.gitignore`
- [ ] Existing database: run the `product_image` `ALTER TABLE` statements from the README

## 4. Self-service (kiosk) mode

Done: see section 2. Still to do:

- [ ] Replace `alert()` in `script.js` with on-screen messages (alerts block the kiosk and look unfinished)
- [ ] Payment step: checkout currently only deducts stock (cash call, QRIS or card; payment status per sale)
- [ ] Order number and receipt (screen, and printer if available), also shown on the thank-you screen
- [ ] "Call staff" button on the home and order screens, with a help request visible to staff
- [ ] Log exit attempts in `activity_logs` (`staff.unlock`, `staff.denied`, `logout.denied`, `logout`)
- [ ] Decide who may release a kiosk: the cashier account's own password (now), or a separate supervisor / admin password
- [ ] Rate-limit the staff password per account and IP in the database, not only per session
- [ ] Barcode scanner support on the order screen
- [ ] Large touch targets and accessibility pass (contrast, font size, keyboard focus)
- [ ] Language switch (for example Indonesian / English)
- [ ] Mark out-of-stock items clearly and block adding more than the available stock
- [ ] One cashier account per terminal (e.g. `kiosk1`, `kiosk2`) so sales and logs show which terminal was used
- [ ] Lock down the terminal itself (Windows assigned access / kiosk browser, block shortcuts and other tabs)
- [ ] Optional: heartbeat that shows an "out of service" screen when the server is unreachable

## 5. Account Management (admin)

- [ ] List users (username, email, role, created, updated)
- [ ] Add user (hash the password server-side, validate username/email uniqueness)
- [ ] Edit email and role, reset password
- [ ] Deactivate or delete user; protect against deleting or demoting yourself and the last admin
- [ ] Optional: `is_active` column so accounts can be disabled without deleting history
- [ ] Optional: force password change on first login

## 6. Log Management (admin)

- [x] `activity_logs` table and placeholder `logs.php`
- [ ] `App/Services/ActivityLogger.php`: one `log()` method that fills in user, IP and user agent automatically
- [ ] `App/Models/ActivityLogs.php`: reading and filtering for the page
- [ ] Log these events: login success, failure and lockout; logout; user create, edit, role change, delete and
      password reset; product and category create, edit and delete; stock adjustment; checkout and its failures
      (such as insufficient stock); access denied (403)
- [ ] Never log passwords, tokens or other secrets; keep `details` to old/new values and IDs
- [ ] Logging must never break a request: wrap it in try/catch and fall back to `error_log()`
- [ ] `logs.php`: `require_role('admin')`, paginated table, filters (date range, user, level, action, entity),
      detail view of the JSON `details`
- [ ] Export the filtered result to CSV
- [ ] Retention: purge entries older than N days (scheduled task or admin button); no other deletes
- [ ] Use the log for login rate limiting (count recent `login.failed` per username and IP)

## 7. Product Management

Every product has a required photo: `products.product_image` holds the file name, the file is in `uploads/products/`.

- [x] Photo groundwork: column, `ProductImage` service (`store`, `delete`, `url`), placeholder, `uploads/.htaccess`
- [x] Order screen shows the photo on each card
- [x] `products.php` skeleton: add form (photo required, preview, client-side checks), product list with thumbnails, delete button
- [x] `actions/product_create.php`: validate, generate the id from the category code, `ProductImage::store()`,
      insert in a transaction; delete the stored file if the insert fails
- [x] `actions/product_delete.php`: delete the row in a transaction, then `ProductImage::delete()` after the commit
      (a failed file removal is logged, never undoes the delete)
- [x] Edit a product, including replacing its photo (save the new file first, remove the old one after the update succeeds)
- [ ] Do not hard-delete a product that has sales history: archive it (`is_active`) and keep its photo
- [ ] Orphan cleanup: admin button or script that lists and removes files in `uploads/products/` that no product uses
- [x] Flash messages and redirects after add and delete (`$_SESSION['pm_flash']`, already shown by `products.php`)
- [ ] Apply the EXIF orientation before re-encoding (phone photos can come out sideways, because EXIF is stripped)
- [ ] Photo extras: crop to 4:3, smaller thumbnails for the product list, WebP output
- [x] List products grouped by category
- [x] Restock (adjust stock) with validation
- [x] Categories: keep the defaults, add new ones, rename, block deleting non-empty categories
- [x] Server-side validation (price >= 0, stock >= 0, unique product id)

## 8. Dashboard

- [ ] Record sales: new `sales` and `sale_items` tables, written inside the checkout transaction
      (checkout currently only deducts stock, so there is no history to report on)
- [ ] Store the price at time of sale in `sale_items` (prices change later)
- [ ] Metrics: today's revenue, transactions, items sold, low stock, best sellers, revenue per day and per category
- [ ] Date range filter

## 9. Roles and permissions (when needed)

- [ ] Keep the single `users.role` column while there are only two roles
- [ ] If rules grow, add `App/Services/Authorization.php` (role to permission map) and
      `require_permission('products.manage')`, instead of many `require_role()` calls

## 10. Security and hardening

- [ ] Store a hash of the remember-me token (`sha256`), not the token itself; one token per device instead of one per user
- [ ] Set `Secure` / `HttpOnly` / `SameSite` on the remember-me cookies
- [ ] Rate-limit logins per username and IP in the database (the current lock is per session only)
- [ ] CSRF token on `do_checkout.php` and all future POST endpoints
- [ ] Remove `db.php` once nothing requires it
- [ ] Run Apache with `AcceptPathInfo Off` (optional; the app already rejects path info)
- [ ] Use a dedicated MySQL user instead of `root` with an empty password
- [ ] Uploads: confirm Apache honours `uploads/.htaccess` (`AllowOverride All`) by opening a test `.php` file placed there;
      it must answer 403
- [ ] Uploads: keep `upload_max_filesize` and `post_max_size` in `php.ini` at 2M or more
- [x] CSRF tokens and `require_staff()` on the upload and delete endpoints

## 11. Quality

- [ ] Query users by username/id in SQL instead of loading every row into the cache
- [ ] Return consistent types from PDO (ids compared with `===`), or cast explicitly
- [ ] Basic tests for checkout (insufficient stock, duplicate items, rollback)
- [ ] Receipt printing / transaction history
- [ ] Translate or localise UI text if needed
