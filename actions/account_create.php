<?php
/*
 * Add a user account.        POST (form on accounts.php, admin only)
 * Fields: csrf, username, email, role, password, password_confirm
 *
 * Accounts are only created here; there is no register page.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/account_management.php';

use App\Services\DatabaseConnection;

am_begin_action();

$username = am_post_string('username');
$email    = am_post_string('email');
$role     = am_post_string('role');
$password = am_post_password('password');
$confirm  = am_post_password('password_confirm');

// Keep what was typed (never the passwords), so the form is not empty after an error
$_SESSION['am_old'] = ['username' => $username, 'email' => $email, 'role' => $role];

$error = am_validate_username($username)
    ?? am_validate_email($email)
    ?? am_validate_role($role)
    ?? am_validate_password($password, $confirm);
if ($error !== null) {
    am_fail($error);
}

$db = DatabaseConnection::getConnectionInstance();

try {
    $db->query(
        'INSERT INTO users (username, password, email, role) VALUES (:username, :password, :email, :role)',
        [
            'username' => $username,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'email'    => $email,
            'role'     => $role,
        ]
    );
    $userId = $db->getLastInsertId();
} catch (\PDOException $e) {
    if (am_is_duplicate($e)) {
        am_fail('That username or email address is already used by another account.');
    }
    error_log('Account create failed: ' . $e->getMessage());
    am_fail('The account could not be created. Please try again.');
}

activity_log('user.create', [
    'entity_type' => 'user',
    'entity_id' => $userId,
    'description' => 'User account created.',
    'details' => [
        'username' => $username,
        'email' => $email,
        'role' => $role,
    ],
]);

unset($_SESSION['am_old']);
am_done("Created {$role} account \"{$username}\".");
