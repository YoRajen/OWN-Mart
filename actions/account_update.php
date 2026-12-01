<?php
/*
 * Edit a user's email and role.        POST (edit form on accounts.php, admin only)
 * Fields: csrf, user_id, email, role
 *
 * You cannot change your own role, and the last admin cannot be demoted.
 * The change applies to that user's open sessions on their next request (bootstrap.php refresh_session_user()).
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/account_management.php';

use App\Services\DatabaseConnection;

am_begin_action();

$userId = am_post_user_id();
$email  = am_post_string('email');
$role   = am_post_string('role');

if ($userId < 1) {
    am_fail('Unknown account.');
}
$back = 'accounts.php?edit=' . $userId;

$error = am_validate_email($email) ?? am_validate_role($role);
if ($error !== null) {
    am_fail($error, $back);
}

$db  = DatabaseConnection::getConnectionInstance();
$pdo = DatabaseConnection::getConnection();

try {
    $pdo->beginTransaction();

    $admins = am_lock_admins($db); // first, so every role change locks in the same order
    $target = am_lock_user($db, $userId);
    if ($target === null) {
        throw new RuntimeException('That account does not exist anymore.');
    }

    if ($role !== $target['role']) {
        if ($userId === am_self_id()) {
            throw new RuntimeException('You cannot change your own role. Ask another admin.');
        }
        if ($target['role'] === 'admin' && $admins <= 1) {
            throw new RuntimeException('This is the last admin account, so it cannot be changed to cashier.');
        }
    }

    $db->query('UPDATE users SET email = :email, role = :role WHERE id = :id', ['email' => $email, 'role' => $role, 'id' => $userId]);

    $pdo->commit();
} catch (\PDOException $e) { // before RuntimeException: PDOException extends it
    am_rollback($pdo);
    if (am_is_duplicate($e)) {
        am_fail('That email address is already used by another account.', $back);
    }
    error_log('Account update failed: ' . $e->getMessage());
    am_fail('The changes could not be saved. Please try again.', $back);
} catch (\RuntimeException $e) {
    am_rollback($pdo);
    am_fail($e->getMessage(), $back);
}

$oldValues = [
    'email' => $target['email'],
    'role' => $target['role'],
];
$newValues = [
    'email' => $email,
    'role' => $role,
];

activity_log('user.update', [
    'entity_type' => 'user',
    'entity_id' => (string) $target['id'],
    'description' => 'User account updated.',
    'details' => [
        'username' => $target['username'],
        'old' => $oldValues,
        'new' => $newValues,
    ],
]);

if ($oldValues['role'] !== $newValues['role']) {
    activity_log('user.role_change', [
        'entity_type' => 'user',
        'entity_id' => (string) $target['id'],
        'description' => 'User role changed.',
        'details' => [
            'username' => $target['username'],
            'old_role' => $oldValues['role'],
            'new_role' => $newValues['role'],
        ],
    ]);
}

am_done("Saved changes to \"{$target['username']}\".");
