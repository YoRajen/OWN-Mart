<?php
/**
 * Shared top bar.
 *
 * Include it right after <body> on every page behind the login:
 *     <?php require __DIR__ . '/includes/topbar.php'; ?>
 * bootstrap.php must be loaded first.
 *
 *   admin                      -> Account Management, Log Management, Log out
 *   cashier (self-service)     -> Home, Order, and a "Staff" button.
 *                                 The Staff button asks for the account's password, to
 *                                 either unlock the staff menu (Dashboard, Product Management)
 *                                 for a few minutes, or to log out.
 *
 * The brand ("OWN Cashier") links to the role's home page (home_page() in bootstrap.php).
 * On index.php, kiosk accounts also get assets/kiosk.js (idle reset back to the home screen).
 */

require_once __DIR__ . '/../bootstrap.php';

$tbUser = current_user();
if ($tbUser === null) {
    return; // guests get no top bar
}

$tbIsAdmin = ($tbUser['role'] ?? '') === 'admin';
$tbIsKiosk = is_kiosk();
$tbUnlocked = staff_unlocked();
$tbCurrent = basename($_SERVER['SCRIPT_NAME'] ?? '');
$tbBase = base_path();
$tbEsc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

if ($tbIsAdmin) {
    $tbNav = [
        ['label' => 'Account Management', 'file' => 'accounts.php'],
        ['label' => 'Log Management', 'file' => 'logs.php'],
        ['label' => 'Product Management', 'file' => 'products.php']
    ];
} else {
    $tbNav = [
        ['label' => 'Home', 'file' => 'home.php'],
        ['label' => 'Order', 'file' => 'index.php'],
    ];
    if ($tbUnlocked) {
        $tbNav[] = ['label' => 'Dashboard', 'file' => 'dashboard.php'];
        $tbNav[] = ['label' => 'Product Management', 'file' => 'products.php'];
    }
}

// One-time message from the password gate (wrong password, too many attempts)
$tbFlash = $_SESSION['gate_flash'] ?? null;
unset($_SESSION['gate_flash']);

$tbLeft = $tbUnlocked ? max(0, (int) $_SESSION['staff_until'] - time()) : 0;
?>
<link rel="stylesheet"
    href="<?= $tbEsc($tbBase) ?>/assets/css/topbar.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/topbar.css') ?>">

<header class="top_bar top_bar_nav">
    <div class="brand_container">
        <a class="title brand_link" href="<?= $tbEsc($tbBase . '/' . home_page()) ?>">OWN Cashier</a>
    </div>

    <nav class="topbar_nav" aria-label="Main navigation">
        <?php foreach ($tbNav as $item): ?>
            <a class="nav_link<?= $tbCurrent === $item['file'] ? ' is_current' : '' ?>"
                href="<?= $tbEsc($tbBase . '/' . $item['file']) ?>" <?= $tbCurrent === $item['file'] ? 'aria-current="page"' : '' ?>>
                <?= $tbEsc($item['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="topbar_right">
        <div class="clock_display">
            <span class="date_time" id="date_time"></span>
        </div>

        <?php if ($tbIsKiosk): ?>
            <?php if ($tbUnlocked): ?>
                <span class="topbar_timer" id="staff_timer" data-left="<?= $tbLeft ?>"></span>
                <form class="topbar_logout" method="post" action="<?= $tbEsc($tbBase) ?>/staff_gate.php">
                    <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                    <input type="hidden" name="action" value="lock">
                    <button type="submit" class="nav_link nav_button">Lock</button>
                </form>
            <?php endif; ?>
            <button type="button" class="nav_link nav_button" id="staff_open">Staff</button>
        <?php else: ?>
            <div class="topbar_user">
                <span class="topbar_name">
                    <?= $tbEsc((string) ($tbUser['username'] ?? '')) ?>
                </span>
                <span class="topbar_role">
                    <?= $tbEsc((string) ($tbUser['role'] ?? 'user')) ?>
                </span>
            </div>
            <form class="topbar_logout" method="post" action="<?= $tbEsc($tbBase) ?>/logout.php">
                <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
                <button type="submit" class="nav_link nav_button">Log out</button>
            </form>
        <?php endif; ?>
    </div>
</header>

<?php if ($tbIsKiosk): ?>
    <dialog id="staff_dialog" class="staff_dialog">
        <form method="post" action="<?= $tbEsc($tbBase) ?>/staff_gate.php" autocomplete="off">
            <h2>Staff access</h2>
            <p>Enter this account's password to open the staff menu or to log out.</p>

            <?php if ($tbFlash !== null): ?>
                <div class="staff_error" role="alert">
                    <?= $tbEsc((string) $tbFlash) ?>
                </div>
            <?php endif; ?>

            <input type="hidden" name="csrf" value="<?= $tbEsc(csrf_token()) ?>">
            <input type="hidden" name="return" value="<?= $tbEsc($tbCurrent) ?>">
            <input type="password" name="password" class="staff_input" placeholder="Password"
                autocomplete="current-password" required>

            <div class="staff_actions">
                <button type="submit" class="nav_link nav_button">Staff menu</button>
                <button type="submit" class="nav_link nav_button nav_danger"
                    formaction="<?= $tbEsc($tbBase) ?>/logout.php">Log out</button>
                <button type="button" class="nav_link nav_button" id="staff_cancel">Cancel</button>
            </div>
        </form>
    </dialog>

    <script>
        (() => {
            const dlg = document.getElementById('staff_dialog');
            const open = () => { dlg.showModal(); dlg.querySelector('.staff_input').focus(); };

            document.getElementById('staff_open').addEventListener('click', open);
            document.getElementById('staff_cancel').addEventListener('click', () => dlg.close());
                            <?php if ($tbFlash !== null): ?> open(); <?php endif; ?>

            const timer = document.getElementById('staff_timer');
            if (timer) {
                let left = parseInt(timer.dataset.left, 10) || 0;
                const render = () => {
                    const m = String(Math.floor(left / 60)).padStart(2, '0');
                    const s = String(left % 60).padStart(2, '0');
                    timer.textContent = 'Staff mode ' + m + ':' + s;
                };
                render();
                setInterval(() => {
                    left--;
                    if (left <= 0) { window.location.href = <?= json_encode($tbBase . '/home.php') ?>; }
                    else { render(); }
                }, 1000);
            }
        })();
    </script>

    <?php if (in_array($tbCurrent, ['index.php', 'payment.php'], true)): ?>
        <script src="<?= $tbEsc($tbBase) ?>/assets/js/kiosk.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/kiosk.js') ?>"
            data-idle="90" data-warn="15" data-home="<?= $tbEsc($tbBase . '/home.php') ?>" defer></script>
    <?php endif; ?>
<?php endif; ?>