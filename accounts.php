<?php
/*
 * Account Management  (admin only)
 *
 *   - List all users: username, email, role, created, updated
 *   - Add:            actions/account_create.php    (admins are the only way accounts get created)
 *   - Edit:           accounts.php?edit=<id> -> actions/account_update.php (email, role)
 *                                             actions/account_password.php (reset password)
 *   - Delete:         actions/account_delete.php
 *
 * Rules (enforced on the server, the page only hides what is not allowed):
 *   - you cannot delete yourself or change your own role
 *   - there is always at least one admin
 *   - a password reset signs that user out everywhere
 *
 * Every action redirects back here with a one-time message in $_SESSION['am_flash'].
 * Shared helpers and rules: includes/account_management.php
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/includes/account_management.php';
require_role('admin');

use App\Services\DatabaseConnection;

$db = DatabaseConnection::getConnectionInstance();
$db->query('SELECT id, username, email, role, created_at, updated_at FROM users ORDER BY role ASC, username ASC');
$users = $db->getFetchResults();

$selfId     = am_self_id();
$adminCount = count(array_filter($users, static fn(array $u): bool => $u['role'] === 'admin'));

$flash = $_SESSION['am_flash'] ?? null;
unset($_SESSION['am_flash']);

$old = $_SESSION['am_old'] ?? [];
unset($_SESSION['am_old']);
$oldValue = static fn(string $key): string => is_string($old[$key] ?? null) ? $old[$key] : '';

// Account being edited (?edit=3)
$editId  = is_string($_GET['edit'] ?? null) && ctype_digit($_GET['edit']) ? (int) $_GET['edit'] : 0;
$editing = null;
foreach ($users as $u) {
    if ((int) $u['id'] === $editId) {
        $editing = $u;
        break;
    }
}

$action  = static fn(string $file): string => $tbEsc($tbBase) . '/actions/' . $file;
$date    = static fn($ts): string => $ts ? date('d M Y H:i', strtotime((string) $ts)) : '-';
$canRole = static fn(array $u): bool => (int) $u['id'] !== $selfId;
$canDel  = static fn(array $u): bool => (int) $u['id'] !== $selfId && !($u['role'] === 'admin' && $adminCount <= 1);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OWN Mart -- Account Management</title>
    <!-- Retro Google Fonts: Space Grotesk (Neo-Retro Grotesque) & Space Mono (Mechanical Monospace / Dot-matrix) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Space+Mono:ital,wght@0,400;0,700;1,400&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="<?= $tbEsc($tbBase) ?>/assets/css/styles.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/styles.css') ?>">
    <link rel="stylesheet" href="<?= $tbEsc($tbBase) ?>/assets/css/accounts.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/accounts.css') ?>">
    <style>body { overflow: auto; }</style>
</head>

<body>
    <?php require __DIR__ . '/includes/topbar.php'; ?>

    <main class="am_main">
        <?php if (is_array($flash)): ?>
            <p class="am_note <?= ($flash['type'] ?? '') === 'ok' ? 'am_note_ok' : 'am_note_error' ?>"
                role="<?= ($flash['type'] ?? '') === 'ok' ? 'status' : 'alert' ?>">
                <?= $tbEsc((string) ($flash['message'] ?? '')) ?>
            </p>
        <?php endif; ?>

        <?php if ($editId > 0 && $editing === null): ?>
            <p class="am_note am_note_error" role="alert">That account was not found.</p>
        <?php endif; ?>

        <?php if ($editing !== null): ?>
            <?php $isSelf = (int) $editing['id'] === $selfId; ?>
            <!-- EDIT ACCOUNT -->
            <section class="am_panel am_panel_edit" id="edit">
                <h2>Edit <?= $tbEsc((string) $editing['username']) ?><?= $isSelf ? ' (you)' : '' ?></h2>

                <form class="am_form" method="post" action="<?= $action('account_update.php') ?>">
                    <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                    <input type="hidden" name="user_id" value="<?= (int) $editing['id'] ?>">
                    <div class="am_field">
                        <label for="edit_email">Email</label>
                        <input type="email" id="edit_email" name="email" maxlength="255" required
                            value="<?= $tbEsc((string) $editing['email']) ?>">
                    </div>
                    <div class="am_field">
                        <label for="edit_role">Role</label>
                        <?php if ($canRole($editing)): ?>
                            <select id="edit_role" name="role" required>
                                <?php foreach (AM_ROLES as $r): ?>
                                    <option value="<?= $r ?>" <?= $editing['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="hidden" name="role" value="<?= $tbEsc((string) $editing['role']) ?>">
                            <div class="am_static"><?= ucfirst($tbEsc((string) $editing['role'])) ?>
                                <span class="am_hint">(you cannot change your own role)</span></div>
                        <?php endif; ?>
                    </div>
                    <div class="am_field am_buttons">
                        <button type="submit" class="am_btn">Save changes</button>
                        <a class="am_btn am_btn_plain" href="<?= $tbEsc($tbBase) ?>/accounts.php">Cancel</a>
                    </div>
                </form>

                <h3 class="am_subheading">Reset password</h3>
                <form class="am_form" method="post" action="<?= $action('account_password.php') ?>" autocomplete="off">
                    <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                    <input type="hidden" name="user_id" value="<?= (int) $editing['id'] ?>">
                    <div class="am_field">
                        <label for="reset_password">New password</label>
                        <input type="password" id="reset_password" name="password" required autocomplete="new-password"
                            minlength="<?= AM_PASSWORD_MIN ?>" maxlength="<?= AM_PASSWORD_MAX ?>">
                    </div>
                    <div class="am_field">
                        <label for="reset_confirm">Repeat new password</label>
                        <input type="password" id="reset_confirm" name="password_confirm" required autocomplete="new-password"
                            minlength="<?= AM_PASSWORD_MIN ?>" maxlength="<?= AM_PASSWORD_MAX ?>">
                    </div>
                    <div class="am_field">
                        <button type="submit" class="am_btn">Set password</button>
                    </div>
                </form>
                <p class="am_hint">
                    <?= $isSelf
                        ? 'Your other sessions (other devices) will be signed out. This one stays signed in.'
                        : 'This signs ' . $tbEsc((string) $editing['username']) . ' out everywhere.' ?>
                    <?= $editing['role'] === 'cashier' ? ' For a kiosk account this password also unlocks the staff menu.' : '' ?>
                </p>
            </section>
        <?php endif; ?>

        <!-- ADD ACCOUNT -->
        <section class="am_panel">
            <h2>Add account</h2>
            <form class="am_form" method="post" action="<?= $action('account_create.php') ?>" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                <div class="am_field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required minlength="3" maxlength="50"
                        pattern="[A-Za-z0-9._\-]{3,50}" title="3 to 50 characters: letters, numbers, dot, dash or underscore"
                        value="<?= $tbEsc($oldValue('username')) ?>">
                </div>
                <div class="am_field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required maxlength="255"
                        value="<?= $tbEsc($oldValue('email')) ?>">
                </div>
                <div class="am_field">
                    <label for="role">Role</label>
                    <select id="role" name="role" required>
                        <option value="cashier" <?= $oldValue('role') !== 'admin' ? 'selected' : '' ?>>Cashier (kiosk)</option>
                        <option value="admin" <?= $oldValue('role') === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                </div>
                <div class="am_field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required autocomplete="new-password"
                        minlength="<?= AM_PASSWORD_MIN ?>" maxlength="<?= AM_PASSWORD_MAX ?>">
                </div>
                <div class="am_field">
                    <label for="password_confirm">Repeat password</label>
                    <input type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password"
                        minlength="<?= AM_PASSWORD_MIN ?>" maxlength="<?= AM_PASSWORD_MAX ?>">
                </div>
                <div class="am_field">
                    <button type="submit" class="am_btn">Add account</button>
                </div>
            </form>
            <p class="am_hint">At least <?= AM_PASSWORD_MIN ?> characters. A cashier account's password also unlocks
                the staff menu on the kiosk, so use a long, random one.</p>
        </section>

        <!-- ACCOUNT LIST -->
        <section class="am_panel">
            <h2>Accounts (<?= count($users) ?>)</h2>
            <div class="am_table_wrap">
                <table class="am_table">
                    <thead>
                        <tr><th>Username</th><th>Email</th><th>Role</th><th>Created</th><th>Updated</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <?php $uid = (int) $u['id']; ?>
                            <tr class="<?= $editing !== null && $uid === (int) $editing['id'] ? 'am_row_active' : '' ?>">
                                <td><?= $tbEsc((string) $u['username']) ?><?= $uid === $selfId ? ' <span class="am_you">you</span>' : '' ?></td>
                                <td><?= $tbEsc((string) $u['email']) ?></td>
                                <td><span class="am_role am_role_<?= $u['role'] === 'admin' ? 'admin' : 'cashier' ?>"><?= $tbEsc((string) $u['role']) ?></span></td>
                                <td><?= $tbEsc($date($u['created_at'] ?? null)) ?></td>
                                <td><?= $tbEsc($date($u['updated_at'] ?? null)) ?></td>
                                <td>
                                    <div class="am_row_actions">
                                        <a class="am_btn am_btn_small am_btn_plain"
                                            href="<?= $tbEsc($tbBase) ?>/accounts.php?edit=<?= $uid ?>#edit">Edit</a>
                                        <form method="post" action="<?= $action('account_delete.php') ?>"
                                            onsubmit="return confirm(<?= $tbEsc((string) json_encode('Delete the account "' . $u['username'] . '"? This cannot be undone.', JSON_HEX_TAG | JSON_HEX_AMP)) ?>);">
                                            <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                                            <input type="hidden" name="user_id" value="<?= $uid ?>">
                                            <button type="submit" class="am_btn am_btn_small am_btn_danger"
                                                <?= $canDel($u) ? '' : 'disabled title="' . ($uid === $selfId ? 'You cannot delete yourself' : 'The last admin cannot be deleted') . '"' ?>>Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script>
        // Convenience only (the server checks again): warn when the two passwords differ
        document.querySelectorAll('input[name="password_confirm"]').forEach((confirmInput) => {
            const form = confirmInput.form;
            const password = form.querySelector('input[name="password"]');
            const check = () => confirmInput.setCustomValidity(
                confirmInput.value && confirmInput.value !== password.value ? 'The two passwords do not match.' : '');
            password.addEventListener('input', check);
            confirmInput.addEventListener('input', check);
        });
    </script>
</body>

</html>
