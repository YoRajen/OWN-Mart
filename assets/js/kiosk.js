/*
 * Self-service idle reset (order screen only; loaded by includes/topbar.php for cashier accounts).
 * After data-idle seconds without touch, click or key press, a "Still there?" prompt appears.
 * If nobody answers within data-warn seconds, the customer is sent back to the home screen,
 * which also discards the unfinished cart (it only lives in the page's memory).
 */
(() => {
    const el = document.currentScript;
    const IDLE = (parseInt(el.dataset.idle, 10) || 90) * 1000;
    const WARN = parseInt(el.dataset.warn, 10) || 15;
    const HOME = el.dataset.home || 'home.php';

    let idleTimer = null;
    let countTimer = null;
    let overlay = null;

    function goHome() {
        window.location.replace(HOME);
    }

    function buildOverlay() {
        const wrap = document.createElement('div');
        wrap.setAttribute('role', 'alertdialog');
        wrap.style.cssText = 'position:fixed;inset:0;z-index:9999;display:grid;place-items:center;background:rgba(0,0,0,.65);';
        wrap.innerHTML =
            '<div style="background:#fff;border:4px solid #000;box-shadow:8px 8px 0 #000;padding:28px;max-width:360px;text-align:center;font-family:var(--font-mono,monospace);">' +
            '<h2 style="margin:0 0 8px;font-family:var(--font-heading,sans-serif);font-size:26px;">Still there?</h2>' +
            '<p style="margin:0 0 18px;">Your order will be cleared in <strong data-left></strong> seconds.</p>' +
            '<button type="button" data-stay style="padding:14px 22px;font:700 16px var(--font-heading,sans-serif);text-transform:uppercase;background:var(--color-orange,#fe7f2d);border:4px solid #000;box-shadow:4px 4px 0 #000;cursor:pointer;">I\'m still here</button>' +
            '</div>';
        return wrap;
    }

    function showWarning() {
        overlay = buildOverlay();
        document.body.appendChild(overlay);

        let left = WARN;
        const label = overlay.querySelector('[data-left]');
        label.textContent = left;

        countTimer = setInterval(() => {
            left--;
            if (left <= 0) {
                clearInterval(countTimer);
                goHome();
            } else {
                label.textContent = left;
            }
        }, 1000);

        overlay.querySelector('[data-stay]').addEventListener('click', dismiss);
    }

    function dismiss() {
        clearInterval(countTimer);
        if (overlay) {
            overlay.remove();
            overlay = null;
        }
        reset();
    }

    function reset() {
        if (overlay) {
            return; // while the prompt is open only its button counts
        }
        clearTimeout(idleTimer);
        idleTimer = setTimeout(showWarning, IDLE);
    }

    ['pointerdown', 'keydown', 'touchstart', 'wheel'].forEach((evt) =>
        window.addEventListener(evt, reset, { passive: true })
    );
    reset();
})();
