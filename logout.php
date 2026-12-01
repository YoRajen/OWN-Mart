<?php

declare(strict_types=1);

use App\Models\TokenCredential;
use App\Services\DatabaseConnection;

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid($_POST['csrf'] ?? null)) {
    $user = current_user();

    // Cashier (self-service) accounts need their password to log out
    if ($user !== null && is_kiosk()) {
        $error = gate_check((string) ($_POST['password'] ?? ''));
        if ($error !== null) {
            activity_log('logout.denied', [
                'level' => 'warning',
                'description' => 'Kiosk logout was denied by the password gate.',
                'details' => ['reason' => 'password_rejected'],
            ]);
            $_SESSION['gate_flash'] = $error;
            redirect(safe_return((string) ($_POST['return'] ?? '')));
        }
    }

    // Remove the remember-me token (and cookies) if one is in use
    if ($user !== null && isset($_COOKIE['token'])) {
        (new TokenCredential(DatabaseConnection::getConnectionInstance()))->deleteToken((int) $user['id']);
    }

    if ($user !== null) {
        activity_log('logout', [
            'description' => 'User signed out.',
        ]);
    }

    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    session_destroy();
}

redirect('login.php');
