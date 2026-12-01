<?php
/*
 * Delete a user account.        POST (accounts.php, admin only)
 * Fields: csrf, user_id
 *
 * You cannot delete yourself, and the last admin cannot be deleted.
 * Their "keep me signed in" tokens go with them (ON DELETE CASCADE), their entries in activity_logs
 * stay with user_id = NULL and the username snapshot (ON DELETE SET NULL), and open sessions end on
 * their next request (bootstrap.php refresh_session_user()).
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/account_management.php';

use App\Services\DatabaseConnection;

am_begin_action();

$userId = am_post_user_id();
if ($userId < 1) {
    am_fail('Unknown account.');
}
if ($userId === am_self_id()) {
    am_fail('You cannot delete your own account.');
}

$db  = DatabaseConnection::getConnectionInstance();
$pdo = DatabaseConnection::getConnection();

try {
    $pdo->beginTransaction();

    $admins = am_lock_admins($db);
    $target = am_lock_user($db, $userId);
    if ($target === null) {
        throw new RuntimeException('That account was already deleted.');
    }
    if ($target['role'] === 'admin' && $admins <= 1) {
        throw new RuntimeException('This is the last admin account, so it cannot be deleted.');
    }

    $db->query('DELETE FROM users WHERE id = :id', ['id' => $userId]);

    $pdo->commit();
} catch (\PDOException $e) {
    am_rollback($pdo);
    error_log('Account delete failed: ' . $e->getMessage());
    am_fail('The account could not be deleted. Please try again.');
} catch (\RuntimeException $e) {
    am_rollback($pdo);
    am_fail($e->getMessage());
}

activity_log('user.delete', [
    'entity_type' => 'user',
    'entity_id' => (string) $target['id'],
    'description' => 'User account deleted.',
    'details' => [
        'username' => $target['username'],
        'role' => $target['role'],
    ],
]);

am_done("Deleted account \"{$target['username']}\".");
