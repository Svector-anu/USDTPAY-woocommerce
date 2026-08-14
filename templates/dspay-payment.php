<?php
/**
 * DSPay payment waiting page.
 *
 * - Shows order info and auto-opens the DSPay cashier in an iframe overlay.
 * - After iframe is closed, starts polling order payment status every 2 seconds.
 * - On success, redirects to WooCommerce order-received page.
 * - Provides a cancel button to abort the payment.
 */

defined('ABSPATH') || exit;

$order_id = intval(get_query_var('dspay_pay'));
$order    = wc_get_order($order_id);

if (!$order) {
    wp_die(__('Order not found.', 'dspay-woocommerce'));
}

// --- Authorization ---
$current_user_id = get_current_user_id();
$order_customer  = $order->get_customer_id();
$is_admin        = current_user_can('manage_options');
$order_key       = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';

if (!$is_admin && $current_user_id && $current_user_id !== (int) $order_customer) {
    wp_die(__('You do not have permission to view this order.', 'dspay-woocommerce'));
}

if (!$is_admin && !$current_user_id && $order_key !== $order->get_order_key()) {
    wp_die(__('Invalid order key.', 'dspay-woocommerce'));
}

// --- If already paid, redirect immediately ---
if ($order->is_paid()) {
    wp_safe_redirect($order->get_checkout_order_received_url());
    exit;
}

// --- If cancelled, show message ---
if ($order->has_status('cancelled')) {
    get_header();
    echo '<div class="dspay-payment-wrapper">';
    echo '<div class="dspay-payment-card dspay-payment-card--cancelled">';
    echo '<p>' . esc_html__('This order has been cancelled.', 'dspay-woocommerce') . '</p>';
    echo '<p><a href="' . esc_url(wc_get_cart_url()) . '" class="dspay-btn">' . esc_html__('Return to Cart', 'dspay-woocommerce') . '</a></p>';
    echo '</div></div>';
    get_footer();
    exit;
}

// --- Gather display data ---
$fiat_amount    = wc_price($order->get_total(), array('currency' => $order->get_currency()));
$token_amount   = $order->get_meta('_dspay_token_amount') ?: '-';
$exchange_rate  = $order->get_meta('_dspay_exchange_rate') ?: '-';
$cashier_url    = $order->get_meta('_dspay_cashier_url') ?: '';

get_header();
?>

<div class="dspay-payment-wrapper">
    <div class="dspay-payment-card">
        <h2 class="dspay-payment-title"><?php echo esc_html__('Awaiting Payment', 'dspay-woocommerce'); ?></h2>

        <table class="dspay-payment-info">
            <tr>
                <th><?php echo esc_html__('Order', 'dspay-woocommerce'); ?></th>
                <td>#<?php echo esc_html($order_id); ?></td>
            </tr>
            <tr>
                <th><?php echo esc_html__('Amount', 'dspay-woocommerce'); ?></th>
                <td><?php echo $fiat_amount; // phpcs:ignore WordPress.Security.EscapeOutput -- wc_price returns safe HTML ?></td>
            </tr>
            <tr>
                <th><?php echo esc_html__('Exchange Rate', 'dspay-woocommerce'); ?></th>
                <td>1 <?php echo esc_html($order->get_currency()); ?> = <?php echo esc_html($exchange_rate); ?> Token</td>
            </tr>
            <tr class="dspay-payment-token-row">
                <th><?php echo esc_html__('Token Amount', 'dspay-woocommerce'); ?></th>
                <td><span class="dspay-token-amount"><?php echo esc_html($token_amount); ?></span></td>
            </tr>
            <tr>
                <th><?php echo esc_html__('Status', 'dspay-woocommerce'); ?></th>
                <td>
                    <span class="dspay-status-indicator" id="dspay-status">
                        <span class="dspay-spinner"></span>
                        <?php echo esc_html__('Waiting for payment...', 'dspay-woocommerce'); ?>
                    </span>
                </td>
            </tr>
        </table>

        <div class="dspay-payment-actions">
            <button type="button" class="dspay-btn dspay-btn-cancel" id="dspay-cancel-btn">
                <?php echo esc_html__('Cancel Payment', 'dspay-woocommerce'); ?>
            </button>
        </div>
    </div>
</div>

<?php if ($cashier_url): ?>
<!-- DSPay Cashier iframe overlay -->
<div class="dspay-overlay" id="dspay-overlay">
    <div class="dspay-overlay-inner">
        <div class="dspay-overlay-header">
            <span><?php echo esc_html__('DSPay Cashier', 'dspay-woocommerce'); ?></span>
            <button type="button" class="dspay-overlay-close" id="dspay-overlay-close" aria-label="<?php echo esc_attr__('Close', 'dspay-woocommerce'); ?>">&times;</button>
        </div>
        <iframe
            id="dspay-iframe"
            src="<?php echo esc_url($cashier_url); ?>"
            sandbox="allow-scripts allow-same-origin allow-forms allow-top-navigation"
            allow="payment"
            referrerpolicy="no-referrer"
            title="<?php echo esc_attr__('DSPay Cashier', 'dspay-woocommerce'); ?>">
        </iframe>
    </div>
</div>
<?php endif; ?>

<?php
get_footer();
