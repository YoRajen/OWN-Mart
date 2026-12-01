<?php

declare(strict_types=1);

/*
 * Shared helpers for Account Management: accounts.php and actions/account_*.php (admin only).
 *
 * Include it after bootstrap.php:
 *   require_once __DIR__ . '/../bootstrap.php';
 *   require_once __DIR__ . '/../includes/account_management.php';
 *
 * Rules enforced by the actions:
 *   - only admins can manage accounts
 *   - you cannot delete yourself or change your own role (so you cannot lock yourself out)
 *   - there is always at least one admin left
 *   - passwords are stored with password_hash() only; a reset signs that user out everywhere
 */

use App\Services\DatabaseConnection;

const AM_ROLES = ['admin', 'cashier'];
const AM_PASSWORD_MIN = 10;   // also the key to the kiosk's staff menu, so not too short
const AM_PASSWORD_MAX = 72;   // bcrypt ignores everything after 72 bytes

// ---------------------------------------------------------------------
// Request handling
// ---------------------------------------------------------------------

/** Guard for every account action: admin only, POST only, CSRF token. */
function am_begin_action(): void
{
    require_role('admin');

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Method Not Allowed');
    }

    $token = $_POST['csrf'] ?? null;
    if (!csrf_valid(is_string($token) ? $token : null)) {
        am_fail('Your session has expired. Please try again.');
    }
}

/** One-time message shown by accounts.php. $type is 'ok' or 'error'. */
function am_flash(string $type, string $message): void
{
    $_SESSION['am_flash'] = ['type' => $type, 'message' => $message];
}

function am_fail(string $message, string $back = 'accounts.php'): never
{
    am_flash('error', $message);
    redirect($back);
}

function am_done(string $message): never
{
    am_flash('ok', $message);
    redirect('accounts.php');
}

function am_rollback(?\PDO $pdo): void
{
    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

/** True for a duplicate-key error (username or email already used). */
function am_is_duplicate(\PDOException $e): bool
{
    return (int) ($e->errorInfo[1] ?? 0) === 1062;
}

/** Id of the admin doing the request. */
function am_self_id(): int
{
    return (int) (current_user()['id'] ?? 0);
}

// ---------------------------------------------------------------------
// Input and validation
// ---------------------------------------------------------------------

function am_post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Passwords are taken exactly as typed (no trimming). */
function am_post_password(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

function am_post_user_id(): int
{
    $value = am_post_string('user_id');
    return preg_match('/^\d{1,10}$/', $value) ? (int) $value : 0;
}

function am_validate_username(string $username): ?string
{
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        return 'The username must be 3 to 50 characters: letters, numbers, dot, dash or underscore.';
    }
    return null;
}

function am_validate_email(string $email): ?string
{
    if ($email === '' || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return 'Please enter a valid email address.';
    }
    return null;
}

function am_validate_role(string $role): ?string
{
    return in_array($role, AM_ROLES, true) ? null : 'Please choose a role.';
}

function am_validate_password(string $password, string $confirm): ?string
{
    if (strlen($password) < AM_PASSWORD_MIN) {
        return 'The password must be at least ' . AM_PASSWORD_MIN . ' characters.';
    }
    if (strlen($password) > AM_PASSWORD_MAX) {
        return 'The password can be at most ' . AM_PASSWORD_MAX . ' characters.';
    }
    if (str_contains($password, "\0")) {
        return 'The password contains a character that is not allowed.';
    }
    if (!hash_equals($password, $confirm)) {
        return 'The two passwords do not match.';
    }
    return null;
}

// ---------------------------------------------------------------------
// Database helpers (call inside a transaction)
// ---------------------------------------------------------------------

/**
 * Lock all admin rows and return how many admins there are. Two requests that could each remove
 * an admin (demote or delete) wait for each other here, so the last admin can never disappear.
 */
function am_lock_admins(DatabaseConnection $db): int
{
    $db->query("SELECT id FROM users WHERE role = 'admin' FOR UPDATE");
    return count($db->getFetchResults());
}

/** Lock one user row and return it (without the password hash), or null when it does not exist. */
function am_lock_user(DatabaseConnection $db, int $id): ?array
{
    $db->query('SELECT id, username, email, role FROM users WHERE id = :id FOR UPDATE', ['id' => $id]);
    return $db->getFetchResults()[0] ?? null;
}
