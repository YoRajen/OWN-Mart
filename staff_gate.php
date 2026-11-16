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
    redirect(home_page());
}

if (($_POST['action'] ?? 'unlock') === 'lock') {
    unset($_SESSION['staff_until']);
    redirect('home.php');
}

$error = gate_check((string) ($_POST['password'] ?? ''));
if ($error !== null) {
    $_SESSION['gate_flash'] = $error;
    redirect($return);
}

$_SESSION['staff_until'] = time() + STAFF_UNLOCK_SECONDS;
redirect('dashboard.php');
