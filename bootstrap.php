<?php

declare(strict_types=1);

use App\Services\Authentication;
use App\Services\DatabaseConnection;

require_once __DIR__ . '/autoload.php';

// Reject URLs like /login.php/anything (Apache's PATH_INFO). They break relative
// links and redirects, and are never needed by this app.
if (!empty($_SERVER['PATH_INFO'])) {
    http_response_code(404);
    exit('Not found');
}

// ---------------------------------------------------------------------
// Settings
// ---------------------------------------------------------------------
const KIOSK_SESSION_SECONDS = 31536000; // cashier (self-service) accounts stay signed in until staff log out
const STAFF_IDLE_TIMEOUT = 1800;     // admins are signed out after 30 minutes without activity
const STAFF_UNLOCK_SECONDS = 600;      // staff menu on a kiosk locks again after 10 minutes
const GATE_MAX_FAILS = 5;        // wrong staff passwords before a temporary lock
const GATE_LOCK_SECONDS = 60;

$tbBase = base_path();
$tbEsc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

// ---------------------------------------------------------------------
// Session
// ---------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    // Own session folder + long server-side lifetime, so a kiosk session is neither
    // purged by PHP's garbage collector nor by other apps sharing C:\xampp\tmp.
    $storageDir = __DIR__ . '/storage';
    $sessionDir = $storageDir . '/sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0775, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        if (!is_file($storageDir . '/.htaccess')) {
            @file_put_contents($storageDir . '/.htaccess', "Require all denied\n"); // never serve session files
        }
        session_save_path($sessionDir);
    }
    ini_set('session.gc_maxlifetime', (string) KIOSK_SESSION_SECONDS);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

DatabaseConnection::initialize();

// ---------------------------------------------------------------------
// URLs and redirects
// ---------------------------------------------------------------------

/** URL path of the project folder, e.g. "/OWN-Cashier-Sytem" (empty if at web root). */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $root = str_replace('\\', '/', (string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')));
    $dir = str_replace('\\', '/', __DIR__); // bootstrap.php lives in the project root

    if ($root !== '' && stripos($dir, $root) === 0) {
        $base = rtrim(substr($dir, strlen($root)), '/');
    } else {
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    }
    return $base;
}

/** Redirect to a project-relative path such as "login.php" using an absolute URL path. */
function redirect(string $path): never
{
    header('Location: ' . base_path() . '/' . ltrim($path, '/'));
    exit;
}

/** Pages we may send people back to after the staff password gate. */
function safe_return(string $page): string
{
    $page = basename($page);
    return in_array($page, ['home.php', 'index.php', 'dashboard.php', 'products.php', 'payment.php'], true) ? $page : 'home.php';
}

// ---------------------------------------------------------------------
// Users and roles
// ---------------------------------------------------------------------

/** The Authentication service bound to the shared DB connection. */
function auth(): Authentication
{
    return new Authentication(DatabaseConnection::getConnectionInstance());
}

/** The logged-in user (without password), or null. */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Record an audit event without allowing logging failures to affect the request.
 *
 * @param array<string, mixed> $event
 */
function activity_log(string $action, array $event = []): bool
{
    try {
        return (new \App\Services\ActivityLogger())->log($action, $event);
    } catch (Throwable $exception) {
        try {
            error_log('Activity log failure [' . substr($action, 0, 50) . ']: ' . get_class($exception));
        } catch (Throwable) {
            // Logging is best-effort; do not interrupt the request.
        }
        return false;
    }
}

/** Cashier accounts run the self-service kiosk: always signed in, password needed to leave. */
function is_kiosk(): bool
{
    return (current_user()['role'] ?? '') === 'cashier';
}

/** Landing page after login, and target of the brand link. */
function home_page(): string
{
    return (current_user()['role'] ?? '') === 'admin' ? 'accounts.php' : 'home.php';
}

/** CSRF token for forms (created on first use). */
function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_valid(?string $token): bool
{
    return is_string($token) && hash_equals(csrf_token(), $token);
}

/**
 * Restore the session from the "remember me" cookie if needed.
 * Returns true when a user is logged in afterwards.
 */
function is_logged_in(): bool
{
    return current_user() !== null || auth()->checkTokenAuthentication();
}

/**
 * Guard for pages and endpoints. Pages redirect to login.php,
 * JSON endpoints ($json = true) answer with HTTP 401.
 */
function require_login(bool $json = false): void
{
    if (is_logged_in()) {
        return;
    }
    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
        exit;
    }
    redirect('login.php');
}

/** Guard by role, e.g. require_role('admin'). Roles live in users.role. */
function require_role(string ...$roles): void
{
    require_login();
    if (!in_array(current_user()['role'] ?? '', $roles, true)) {
        activity_log('access.denied', [
            'level' => 'warning',
            'description' => 'Authenticated user was denied access to a restricted page.',
            'details' => [
                'path' => basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')),
                'required_roles' => $roles,
            ],
        ]);
        http_response_code(403);
        exit('403 Forbidden');
    }
}

// ---------------------------------------------------------------------
// Self-service: staff menu and password gate
// ---------------------------------------------------------------------

/** True while a kiosk's staff menu (Dashboard, Product Management) is unlocked. */
function staff_unlocked(): bool
{
    return is_kiosk() && ($_SESSION['staff_until'] ?? 0) > time();
}

/**
 * Guard for staff pages (dashboard.php, products.php).
 * A kiosk must unlock them with its password first; admins have their own pages.
 */
function require_staff(): void
{
    require_login();
    if (!is_kiosk()) {
        redirect(home_page());
    }
    if (!staff_unlocked()) {
        redirect('home.php');
    }
}

/**
 * Check the logged-in account's password (used to unlock the staff menu or to log out).
 * Returns null when the password is right, otherwise an error message.
 */
function gate_check(string $password): ?string
{
    $wait = max(0, (int) ($_SESSION['gate_lock_until'] ?? 0) - time());
    if ($wait > 0) {
        return "Too many attempts. Try again in {$wait} seconds.";
    }
    if ($password === '') {
        return 'Please enter the password.';
    }

    $user = current_user();
    $hash = '';
    if ($user !== null) {
        $db = DatabaseConnection::getConnectionInstance();
        $db->query('SELECT password FROM users WHERE id = :id', ['id' => (int) $user['id']]);
        $rows = $db->getFetchResults();
        $hash = (string) ($rows[0]['password'] ?? '');
    }

    if ($hash !== '' && password_verify($password, $hash)) {
        unset($_SESSION['gate_fails'], $_SESSION['gate_lock_until']);
        return null;
    }

    $_SESSION['gate_fails'] = ($_SESSION['gate_fails'] ?? 0) + 1;
    if ($_SESSION['gate_fails'] >= GATE_MAX_FAILS) {
        $_SESSION['gate_lock_until'] = time() + GATE_LOCK_SECONDS;
        $_SESSION['gate_fails'] = 0;
    }
    usleep(300000); // slow down guessing
    return 'Wrong password.';
}

// ---------------------------------------------------------------------
// Session lifetime
// ---------------------------------------------------------------------

/** Re-send the session cookie with a long expiry (sliding), so the kiosk stays signed in. */
function persist_session_cookie(): void
{
    if (headers_sent() || session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $p = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
        'expires' => time() + KIOSK_SESSION_SECONDS,
        'path' => $p['path'],
        'domain' => $p['domain'],
        'secure' => $p['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Admins are signed out after STAFF_IDLE_TIMEOUT seconds of inactivity. Kiosks never time out. */
function enforce_idle_timeout(): void
{
    if (current_user() === null || is_kiosk()) {
        return;
    }
    $last = (int) ($_SESSION['last_activity'] ?? time());
    if (time() - $last > STAFF_IDLE_TIMEOUT) {
        unset($_SESSION['user'], $_SESSION['last_activity'], $_SESSION['staff_until']);
        return; // protected pages will redirect to login.php
    }
    $_SESSION['last_activity'] = time();
}

/**
 * Keep the signed-in user in step with the database (accounts are edited in accounts.php):
 *   - a deleted account is signed out on its next request
 *   - a changed role or email takes effect on the next request
 *   - after a password reset, sessions that were signed in with the old password are signed out
 */
function refresh_session_user(): void
{
    $user = current_user();
    if ($user === null || !isset($user['id'])) {
        return;
    }

    $db = DatabaseConnection::getConnectionInstance();
    $db->query(
        'SELECT id, username, email, role, password, created_at, updated_at FROM users WHERE id = :id',
        ['id' => (int) $user['id']]
    );
    $row = $db->getFetchResults()[0] ?? null;

    // Short fingerprint of the password hash (the hash itself never goes into the session).
    // A fresh login has no fingerprint yet, so it takes the current one as its baseline.
    $stamp = $row !== null ? substr(hash('sha256', (string) $row['password']), 0, 16) : '';
    $known = is_string($user['pw_stamp'] ?? null) ? $user['pw_stamp'] : $stamp;

    if ($row === null || !hash_equals($known, $stamp)) {
        unset($_SESSION['user'], $_SESSION['staff_until'], $_SESSION['last_activity']);
        return; // protected pages will redirect to login.php
    }

    $row['password'] = null;
    $row['pw_stamp'] = $stamp;
    $_SESSION['user'] = $row;
}

refresh_session_user();
enforce_idle_timeout();
if (is_kiosk()) {
    persist_session_cookie();
}
