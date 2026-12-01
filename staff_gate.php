<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/*
 * Password gate for kiosk (cashier) accounts.
 *   action=unlock (default): password required, opens the staff menu for STAFF_UNLOCK_SECONDS
 *   action=lock            : closes the staff menu again, no password needed
 * Logging out has its own endpoint (logout.php), which also asks for the password.
 */

require_login();

$return = safe_return((string) ($_POST['return'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid($_POST['csrf'] ?? null) || !is_kiosk()) {
    if (current_user() !== null) {
        activity_log('staff.denied', [
            'level' => 'warning',
            'description' => 'Staff menu access was denied.',
            'details' => ['reason' => 'invalid_request'],
        ]);
    }
    redirect(home_page());
}

if (($_POST['action'] ?? 'unlock') === 'lock') {
    unset($_SESSION['staff_until']);
    redirect('home.php');
}

$error = gate_check((string) ($_POST['password'] ?? ''));
if ($error !== null) {
    activity_log('staff.denied', [
        'level' => 'warning',
        'description' => 'Staff menu access was denied by the password gate.',
        'details' => ['reason' => 'password_rejected'],
    ]);
    $_SESSION['gate_flash'] = $error;
    redirect($return);
}

$_SESSION['staff_until'] = time() + STAFF_UNLOCK_SECONDS;
activity_log('staff.unlock', [
    'description' => 'Kiosk staff menu was unlocked.',
    'details' => ['duration_seconds' => STAFF_UNLOCK_SECONDS],
]);
redirect('dashboard.php');
