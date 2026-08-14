/**
 * DSPay payment waiting page frontend logic.
 *
 * - Auto-opens the DSPay cashier iframe on load.
 * - Polling starts ONLY after the iframe is closed.
 * - Polls every 2s to check if the order has been paid.
 * - On success, redirects to WooCommerce order-received page.
 * - Cancel button sends AJAX to cancel the order.
 */
(function ($, config) {
    'use strict';

    var polling      = null;
    var started      = false;
    var cancelling   = false;

    var $overlay   = $('#dspay-overlay');
    var $closeBtn  = $('#dspay-overlay-close');
    var $cancelBtn = $('#dspay-cancel-btn');
    var $statusEl  = $('#dspay-status');
    var $iframe    = $('#dspay-iframe');

    // --- Open cashier overlay on load ---
    if ($overlay.length) {
        openCashier();
    }

    // --- Overlay close button ---
    $closeBtn.on('click', function () {
        closeCashier();
    });

    // --- Cancel button ---
    $cancelBtn.on('click', function () {
        if (cancelling) return;
        if (!confirm(config.i18n.cancelConfirm)) return;
        cancelPayment();
    });

    /**
     * Open the cashier overlay.
     */
    function openCashier() {
        $overlay.addClass('dspay-overlay--open');
    }

    /**
     * Close the cashier overlay and start polling (first close only).
     */
    function closeCashier() {
        $overlay.removeClass('dspay-overlay--open');

        if (!started) {
            started = true;
            startPolling();
        }
    }

    /**
     * Start polling order payment status every 2 seconds.
     */
    function startPolling() {
        var waiting = config.i18n.waiting || 'Waiting for payment...';
        $statusEl.html('<span class="dspay-spinner"></span> ' + waiting);

        polling = setInterval(function () {
            $.ajax({
                url: config.ajax_url,
                method: 'POST',
                dataType: 'json',
                data: {
                    action: 'dspay_check_order_status',
                    _ajax_nonce: config.check_nonce,
                    order_id: config.order_id
                },
                success: function (resp) {
                    if (resp.success && resp.data && resp.data.paid) {
                        stopPolling();
                        var paidMsg = config.i18n.paidRedirect || 'Payment received! Redirecting...';
                        $statusEl.html(
                            '<span class="dspay-status-ok">&#10003;</span> ' + paidMsg
                        );
                        setTimeout(function () {
                            window.location.href = resp.data.order_received_url || config.order_received_url;
                        }, 800);
                    }
                }
            });
        }, 2000);
    }

    /**
     * Stop polling.
     */
    function stopPolling() {
        if (polling) {
            clearInterval(polling);
            polling = null;
        }
    }

    /**
     * Cancel the payment via AJAX.
     */
    function cancelPayment() {
        cancelling = true;
        stopPolling();
        $cancelBtn.prop('disabled', true).text(config.i18n.cancelling);
        $statusEl.text(config.i18n.cancelling);

        $.ajax({
            url: config.ajax_url,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'dspay_cancel_payment',
                _ajax_nonce: config.cancel_nonce,
                order_id: config.order_id
            },
            success: function (resp) {
                if (resp.success) {
                    window.location.href = resp.data.cart_url || config.cart_url;
                } else {
                    var btnLabel = config.i18n.cancelBtn || 'Cancel Payment';
                    $cancelBtn.prop('disabled', false).text(btnLabel);
                    var errMsg = (resp.data && resp.data.message) ? resp.data.message : 'Error';
                    $statusEl.html(
                        '<span class="dspay-status-err">&#10007;</span> ' + errMsg
                    );
                    cancelling = false;
                }
            },
            error: function () {
                var btnLabel = config.i18n.cancelBtn || 'Cancel Payment';
                $cancelBtn.prop('disabled', false).text(btnLabel);
                cancelling = false;
            }
        });
    }

})(jQuery, window.DSPAY_PAY || {});
