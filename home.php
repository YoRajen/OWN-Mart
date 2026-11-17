<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

require_login();
if (!is_kiosk()) {
    redirect(home_page()); // admins have their own pages
}

$thanks = isset($_GET['thanks']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome - OWN Cashier</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/styles.css?v=<?= time(); ?>">
    <style>
        body { overflow: auto; }
        .home_main { min-height: calc(100vh - 90px); display: grid; place-items: center; padding: 24px; }
        .home_card { width: 100%; max-width: 760px; text-align: center; background: var(--color-white); border: var(--retro-border-thick); box-shadow: var(--retro-shadow-lg); padding: 36px 28px; }
        .home_card h1 { margin: 0; font: 700 clamp(34px, 6vw, 56px) var(--font-heading); }
        .home_card .sub { margin: 8px 0 28px; font: 400 16px var(--font-mono); }
        .home_thanks { margin: 0 0 24px; padding: 14px; font: 700 16px var(--font-mono); background: #d9f5d0; border: var(--retro-border); }
        .home_steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 14px; margin-bottom: 30px; }
        .home_step { padding: 16px 12px; background: var(--color-chassis); border: var(--retro-border); font: 400 14px var(--font-mono); }
        .home_step b { display: block; margin-bottom: 6px; font: 700 28px var(--font-heading); color: var(--color-orange); }
        .home_start { display: inline-block; padding: 20px 48px; font: 700 clamp(20px, 4vw, 28px) var(--font-heading); text-transform: uppercase; text-decoration: none; color: var(--color-black); background: var(--color-orange); border: var(--retro-border-thick); box-shadow: var(--retro-shadow); }
        .home_start:active { transform: translate(3px, 3px); box-shadow: none; }
        .home_help { margin: 24px 0 0; font: 400 13px var(--font-mono); }
    </style>
</head>

<body>
    <?php require __DIR__ . '/includes/topbar.php'; ?>

    <main class="home_main">
        <section class="home_card">
            <h1>Welcome!</h1>
            <p class="sub">Self-service checkout</p>

            <?php if ($thanks): ?>
                <p class="home_thanks" role="status">Thank you! Your order is complete.</p>
                <script>try { localStorage.removeItem('pos_cart'); } catch(e) {}</script>
            <?php endif; ?>

            <div class="home_steps">
                <div class="home_step"><b>1</b>Pick your items</div>
                <div class="home_step"><b>2</b>Review your cart</div>
                <div class="home_step"><b>3</b>Pay and collect</div>
            </div>

            <a class="home_start" href="index.php">Start order</a>
            <p class="home_help">Need help? Please ask a staff member.</p>
        </section>
    </main>
</body>
<script>
    (()=>{
        // 1. Enable Fullscreen.
        const fullscreen = document.fullscreenElement || document.webkitFullscreenElement || document.mozFullScreenElement || document.msFullscreenElement;
        if (!fullscreen) {
            const docEl = document.documentElement;
            if (docEl.requestFullscreen) {
                docEl.requestFullscreen();
            } else if (docEl.webkitRequestFullscreen) {
                docEl.webkitRequestFullscreen();
            } else if (docEl.mozRequestFullScreen) {
                docEl.mozRequestFullScreen();
            } else if (docEl.msRequestFullscreen) {
                docEl.msRequestFullscreen();
            }
        }
        // 2. Disable right-click context menu
        document.addEventListener('contextmenu', event => event.preventDefault());

        // 3. Block F12, Ctrl+Shift+I (DevTools), Ctrl+U (View Source), and Ctrl+P (Print)
        document.addEventListener('keydown', event => {
            if (
                event.key === 'F12' ||
                (event.ctrlKey && event.shiftKey && ['I', 'J', 'C'].includes(event.key.toUpperCase())) ||
                (event.ctrlKey && ['U', 'P', 'S'].includes(event.key.toUpperCase()))
            ) {
                event.preventDefault();
            }
        });
    })();
</script>
</html>
