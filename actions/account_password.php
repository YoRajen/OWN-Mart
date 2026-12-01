<?php
/*
 * Reset a user's password.        POST (edit form on accounts.php, admin only)
 * Fields: csrf, user_id, password, password_confirm
 *
 * The user is signed out everywhere: their "keep me signed in" tokens are deleted, and open sessions
 * end on their next request (bootstrap.php refresh_session_user()). Resetting your own password keeps
 * your current session signed in.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/account_management.php';

use App\Services\DatabaseConnection;

am_begin_action();

$userId   = am_post_user_id();
$password = am_post_password('password');
$confirm  = am_post_password('password_confirm');

if ($userId < 1) {
    am_fail('Unknown account.');
}
$back = 'accounts.php?edit=' . $userId;

$error = am_validate_password($password, $confirm);
if ($error !== null) {
    am_fail($error, $back);
}

$db   = DatabaseConnection::getConnectionInstance();
$pdo  = DatabaseConnection::getConnection();
$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $pdo->beginTransaction();

    $target = am_lock_user($db, $userId);
    if ($target === null) {
        throw new RuntimeException('That account does not exist anymore.');
    }

    $db->query('UPDATE users SET password = :password WHERE id = :id', ['password' => $hash, 'id' => $userId]);
    $db->query('DELETE FROM token_credentials WHERE user_id = :id', ['id' => $userId]);

    $pdo->commit();
} catch (\PDOException $e) {
    am_rollback($pdo);
    error_log('Password reset failed: ' . $e->getMessage());
    am_fail('The password could not be changed. Please try again.', $back);
} catch (\RuntimeException $e) {
    am_rollback($pdo);
    am_fail($e->getMessage(), $back);
}

// Your own reset: move this session to the new password, so you are not signed out yourself
if ($userId === am_self_id()) {
    $_SESSION['user']['pw_stamp'] = substr(hash('sha256', $hash), 0, 16);
    session_regenerate_id(true);
}

activity_log('user.password_reset', [
    'entity_type' => 'user',
    'entity_id' => (string) $target['id'],
    'description' => 'User password reset.',
    'details' => ['username' => $target['username']],
]);

am_done("Changed the password of \"{$target['username']}\". They have been signed out everywhere.");
