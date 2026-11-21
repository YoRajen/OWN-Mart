<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_login();

$tbBase = base_path();
$tbEsc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment - OWN Mart</title>
    <!-- Retro Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Space+Mono:ital,wght@0,400;0,700;1,400&display=swap"
        rel="stylesheet">
    <link rel="stylesheet"
        href="<?= $tbEsc($tbBase) ?>/assets/css/styles.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/styles.css') ?>">
    <link rel="stylesheet"
        href="<?= $tbEsc($tbBase) ?>/assets/css/payment.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/payment.css') ?>">
</head>

<body>
    <?php require __DIR__ . '/includes/topbar.php'; ?>

    <main class="payment_main">
        <div class="payment_wrapper">
            <!-- Header bar -->
            <div class="payment_header">
                <div class="payment_header_title_group">
                    <span class="payment_terminal_badge">POS TERMINAL</span>
                    <h1 class="payment_header_title">Payment Checkout</h1>
                </div>
                <div class="payment_order_date" id="payment_current_date"></div>
            </div>

            <!-- Two-Column Checkout View -->
            <div class="payment_body" id="payment_content" style="display: none;">
                <!-- Left: Order Summary / Compact List -->
                <section class="payment_summary_panel">
                    <div class="panel_heading">
                        <span class="panel_title">Order Items</span>
                        <span class="item_count_pill" id="summary_item_count">0 items</span>
                    </div>

                    <div class="compact_table_container">
                        <table class="compact_cart_table">
                            <thead>
                                <tr>
                                    <th style="width: 48%;">Item</th>
                                    <th style="width: 14%; text-align: center;">Qty</th>
                                    <th style="width: 18%;" class="text_right">Price</th>
                                    <th style="width: 20%;" class="text_right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody id="payment_items_tbody">
                                <!-- Populated dynamically by JavaScript -->
                            </tbody>
                        </table>
                    </div>

                    <div class="payment_totals_card">
                        <div class="totals_row">
                            <span>Subtotal Items</span>
                            <span id="summary_subtotal_amount">Rp0</span>
                        </div>
                        <div class="totals_row">
                            <span>Tax / Fee</span>
                            <span>Rp0</span>
                        </div>
                        <div class="totals_row grand_total">
                            <span class="grand_total_label">TOTAL DUE</span>
                            <span class="grand_total_amount" id="grand_total_amount">Rp0</span>
                        </div>
                    </div>
                </section>

                <!-- Right: Payment Method & Execution -->
                <section class="payment_method_panel">
                    <div>
                        <div class="panel_heading">
                            <span class="panel_title">Payment Method</span>
                        </div>

                        <div class="method_selection_group">
                            <div class="payment_method_card selected">
                                <div class="method_card_header">
                                    <div class="qris_logo_badge">
                                        <img src="assets/image/QRIS.svg" alt="QRIS">
                                    </div>
                                    <span class="method_status_tag">SELECTED</span>
                                </div>
                                <div class="method_card_body">
                                    <h3>Quick Response Code Indonesian Standard</h3>
                                    <p>GoPay, OVO, ShopeePay, Dana, BCA, etc.</p>
                                </div>
                            </div>
                        </div>

                        <div class="payment_notice_box">
                            <span class="notice_icon">[i]</span>
                            <div class="notice_text">
                                Direct checkout mode is enabled. Click <strong>CHECKOUT NOW</strong> to process items
                                and update store stock.
                            </div>
                        </div>
                    </div>

                    <div class="payment_actions">
                        <button type="button" class="btn_pay_confirm" id="btn_checkout" onclick="confirmCheckout()">
                            CHECKOUT NOW
                        </button>
                        <a href="index.php" class="btn_back_to_cart">
                            &larr; BACK TO ORDER
                        </a>
                    </div>
                </section>
            </div>

            <!-- Empty State (Shown if cart has no items) -->
            <div class="payment_empty_state" id="payment_empty" style="display: none;">
                <div class="empty_state_icon">&#128722;</div>
                <h2 class="empty_state_title">YOUR CART IS EMPTY</h2>
                <p class="empty_state_text">There are no items to pay for. Please choose products from the order catalog
                    first.</p>
                <a href="index.php" class="btn_start_order">START ORDER</a>
            </div>
        </div>
    </main>

    <script>
        // Converts numbers to Indonesian Rupiah currency format
        function formatRupiah(number) {
            return 'Rp' + new Intl.NumberFormat('id-ID').format(number);
        }

        // Retrieves cart from localStorage
        function getCartItems() {
            try {
                const raw = localStorage.getItem('pos_cart');
                if (!raw) return [];
                const parsed = JSON.parse(raw);
                return Object.values(parsed);
            } catch (e) {
                console.error('Error loading cart from storage:', e);
                return [];
            }
        }

        // Renders the compact cart items list and summary totals
        function renderPaymentPage() {
            const items = getCartItems();
            const contentEl = document.getElementById('payment_content');
            const emptyEl = document.getElementById('payment_empty');
            const tbody = document.getElementById('payment_items_tbody');
            const itemCountEl = document.getElementById('summary_item_count');
            const subtotalEl = document.getElementById('summary_subtotal_amount');
            const totalDueEl = document.getElementById('grand_total_amount');

            if (items.length === 0) {
                contentEl.style.display = 'none';
                emptyEl.style.display = 'flex';
                return;
            }

            contentEl.style.display = 'grid';
            emptyEl.style.display = 'none';
            tbody.innerHTML = '';

            let grandTotal = 0;
            let totalQty = 0;

            items.forEach(item => {
                const price = Number(item.price) || 0;
                const qty = Number(item.qty) || 0;
                const subtotal = price * qty;

                grandTotal += subtotal;
                totalQty += qty;

                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="item_name_cell">${escapeHtml(item.name || 'Product')}</td>
                    <td style="text-align: center;"><span class="item_qty_badge">x${qty}</span></td>
                    <td class="mono_cell text_right">${formatRupiah(price)}</td>
                    <td class="mono_cell text_right" style="font-weight: 700;">${formatRupiah(subtotal)}</td>
                `;
                tbody.appendChild(tr);
            });

            itemCountEl.textContent = `${totalQty} ${totalQty === 1 ? 'item' : 'items'}`;
            subtotalEl.textContent = formatRupiah(grandTotal);
            totalDueEl.textContent = formatRupiah(grandTotal);
        }

        // Escapes HTML for safety
        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        // Executes checkout via actions/do_checkout.php
        async function confirmCheckout() {
            const items = getCartItems();
            if (items.length === 0) {
                alert('Cart is empty! Please add products before checking out.');
                window.location.href = 'index.php';
                return;
            }

            const btn = document.getElementById('btn_checkout');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'CHECKOUTING...';
            }

            try {
                const response = await fetch('actions/do_checkout.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ items: items })
                });

                const result = await response.json();

                if (result.success) {
                    // Empty the cart from localStorage
                    try {
                        localStorage.removeItem('pos_cart');
                    } catch (e) { }

                    // Redirect back to home with thanks banner
                    window.location.href = 'home.php?thanks=1';
                } else {
                    alert('Checkout failed: ' + (result.message || 'Unknown error occurred.'));
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = 'CHECKOUT NOW';
                    }
                }
            } catch (err) {
                console.error('Error during checkout:', err);
                alert('An unexpected network or server error occurred. Please try again.');
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = 'CHECKOUT NOW';
                }
            }
        }

        // Updates date display in header
        function updateDate() {
            const dateEl = document.getElementById('payment_current_date');
            if (!dateEl) return;
            const now = new Date();
            dateEl.textContent = now.toLocaleDateString('en-GB', {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
                year: 'numeric'
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            updateDate();
            renderPaymentPage();
        });

        // Kiosk restrictions & fullscreen
        (() => {
            const fullscreen = document.fullscreenElement || document.webkitFullscreenElement || document.mozFullScreenElement || document.msFullscreenElement;
            if (!fullscreen) {
                const docEl = document.documentElement;
                if (docEl.requestFullscreen) {
                    docEl.requestFullscreen().catch(() => { });
                } else if (docEl.webkitRequestFullscreen) {
                    docEl.webkitRequestFullscreen();
                } else if (docEl.mozRequestFullScreen) {
                    docEl.mozRequestFullScreen();
                } else if (docEl.msRequestFullscreen) {
                    docEl.msRequestFullscreen();
                }
            }

            // Disable right-click context menu
            document.addEventListener('contextmenu', event => event.preventDefault());

            // Block F12, DevTools, Ctrl+U, Ctrl+P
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
</body>

</html>