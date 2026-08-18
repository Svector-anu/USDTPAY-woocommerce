<?php
/**
 * Plugin Name: DSPay for WooCommerce
 * Plugin URI: https://github.com/gogoup/digital-sheild-pay-php-sdk
 * Description: Accept crypto payments via DigitalShieldPay (DSPay). Customers are redirected to the DSPay cashier to complete payment.
 * Version: 1.0.0
 * Author: DSPay
 * Author URI: https://cashier.ds.pro/
 * License: MIT
 *
 * @package DSPay\Woocommerce
 */

namespace DSPay\Woocommerce;

use DSPay\Api\Client;
use DSPay\Api\Payment;

defined('ABSPATH') || exit;

define('DSPAY_WC_VERSION', '1.0.0');
define('DSPAY_WC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DSPAY_WC_PLUGIN_URL', plugin_dir_url(__FILE__));

// Load the SDK (installed via composer require dspay/api-php-sdk).
$autoload = DSPAY_WC_PLUGIN_DIR . 'vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}

if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')), true)) {
    return;
}

/**
 * Register the gateway with WooCommerce.
 */
add_filter('woocommerce_payment_gateways', function ($plugins) {
    return array_merge([Gateway::class], $plugins);
});

/**
 * Settings quick link.
 */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    $url = admin_url('admin.php?page=wc-settings&tab=checkout&section=dspay');
    return array_merge(['<a href="' . esc_url($url) . '">' . __('Configure', 'dspay-woocommerce') . '</a>'], $links);
});

/**
 * Enqueue admin scripts on the DSPay gateway settings page.
 */
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'woocommerce_page_wc-settings') {
        return;
    }

    $tab     = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';
    $section = isset($_GET['section']) ? sanitize_text_field(wp_unslash($_GET['section'])) : '';

    if ($tab !== 'checkout' || $section !== 'dspay') {
        return;
    }

    $script_url = DSPAY_WC_PLUGIN_URL . 'assets/admin.js';
    $script_path = DSPAY_WC_PLUGIN_DIR . 'assets/admin.js';

    wp_enqueue_script(
        'dspay-admin',
        $script_url,
        array('jquery'),
        filemtime($script_path),
        true
    );

    wp_localize_script(
        'dspay-admin',
        'dspayAdmin',
        array(
            'i18n' => array(
                'copied'    => __('Copied!', 'dspay-woocommerce'),
                'copyFailed' => __('Copy failed. Please copy manually.', 'dspay-woocommerce'),
            ),
        )
    );
});

/**
 * Boot the gateway.
 */
add_action('plugins_loaded', function () {
    if (class_exists(Gateway::class)) {
        new Gateway();
    }
});

/**
 * Declare WooCommerce Blocks (cart/checkout) compatibility.
 */
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

/**
 * Register the Blocks payment method type.
 */
add_action('woocommerce_blocks_loaded', function () {
    if (file_exists(DSPAY_WC_PLUGIN_DIR . 'class-block.php')) {
        require_once DSPAY_WC_PLUGIN_DIR . 'class-block.php';
        add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
            $registry->register(new Block());
        });
    }
});

/**
 * DSPay callback webhook.
 */
function dspay_handle_webhook(\WP_REST_Request $request)
{
    $logger = wc_get_logger();
    $log_context = array('source' => 'dspay-webhook');

    // Log incoming request
    $logger->info('=== DSPay Webhook Received ===', $log_context);
    $logger->info('Headers: ' . wp_json_encode($request->get_headers()), $log_context);
    $logger->info('Raw body: ' . $request->get_body(), $log_context);

    $gateway_settings = get_option('woocommerce_dspay_settings', array());
    $merchantNo = $gateway_settings['merchant_no'] ?? '';
    $apiSecret  = $gateway_settings['api_secret'] ?? '';

    if (empty($merchantNo) || empty($apiSecret)) {
        $logger->warning('Webhook rejected: gateway not configured', $log_context);
        return dspay_webhook_response(false, 'gateway not configured');
    }

    $rawBody   = $request->get_body();
    $signature = $request->get_header('X-DSPay-Signature');

    if ($rawBody === false || $signature === null) {
        $logger->warning('Webhook rejected: missing body or signature', $log_context);
        return dspay_webhook_response(false, 'missing body or signature');
    }

    try {
        $payment = Client::payment($merchantNo, $apiSecret);
        if (!$payment->verifyCallback((string) $rawBody, (string) $signature)) {
            $logger->warning('Webhook rejected: invalid signature', $log_context);
            return dspay_webhook_response(false, 'invalid signature');
        }
    } catch (\Exception $e) {
        $logger->error('Webhook verify exception: ' . $e->getMessage(), $log_context);
        return dspay_webhook_response(false, 'verify error: ' . $e->getMessage());
    }

    $data = json_decode((string) $rawBody, true);
    if (!is_array($data)) {
        $logger->warning('Webhook rejected: invalid json, body=' . $rawBody, $log_context);
        return dspay_webhook_response(false, 'invalid json');
    }
    $logger->info('Parsed data: ' . wp_json_encode($data), $log_context);

    // Resolve the WooCommerce order id (outOrderNo is the merchant reference we sent).
    $orderId = null;
    foreach (array('outOrderNo', 'out_order_no', 'orderNo', 'orderId', 'order_id') as $key) {
        if (isset($data[$key]) && $data[$key] !== '') {
            $orderId = $data[$key];
            break;
        }
    }

    if ($orderId === null) {
        return dspay_webhook_response(false, 'missing order reference');
    }

    $order = wc_get_order($orderId);
    if (!$order) {
        return dspay_webhook_response(false, 'order not found: ' . $orderId);
    }

    // Resolve the payment status.
    $status = null;
    foreach (array('status', 'eventType', 'payStatus', 'orderStatus', 'state') as $key) {
        if (isset($data[$key]) && $data[$key] !== '') {
            $status = strtolower((string) $data[$key]);
            break;
        }
    }

    if ($status === null) {
        return dspay_webhook_response(false, 'status missing');
    }

    $mapped = PaymentStatus::map($status);
    if ($mapped === null) {
        return dspay_webhook_response(false, 'unknown status: ' . $status);
    }

    // Record on-chain / settlement details for reconciliation.
    $note = sprintf(
        'DSPay callback: eventType=%s, status=%s',
        isset($data['eventType']) ? $data['eventType'] : (isset($data['status']) ? $data['status'] : ''),
        isset($data['status']) ? $data['status'] : (isset($data['eventType']) ? $data['eventType'] : '')
    );
    if (!empty($data['txHash'])) {
        $note .= ', txHash=' . $data['txHash'];
    }
    if (!empty($data['tokenSymbol'])) {
        $note .= ', token=' . $data['tokenSymbol'];
    }
    if (!empty($data['networkId'])) {
        $note .= ', network=' . $data['networkId'];
    }
    if (!empty($data['actualReceivedAmount'])) {
        $note .= ', received=' . $data['actualReceivedAmount'];
    }
    if (!empty($data['payAmount'])) {
        $note .= ', payAmount=' . $data['payAmount'];
    }
    if (!empty($data['refundAmount'])) {
        $note .= ', refund=' . $data['refundAmount'];
    }
    if (!empty($data['refundTxHash'])) {
        $note .= ', refundTxHash=' . $data['refundTxHash'];
    }
    if (!empty($data['orderNo'])) {
        $order->update_meta_data('_dspay_order_no', $data['orderNo']);
    }
    $order->add_order_note($note);

    // Avoid double-processing.
    if ($order->get_meta('_dspay_webhook_received') === $mapped) {
        $order->save();
        return dspay_webhook_response(true, 'already processed');
    }
    $order->update_meta_data('_dspay_webhook_received', $mapped);

    switch ($mapped) {
        case 'paid':
            if (!$order->is_paid()) {
                // Reconcile against the amount recorded at order creation
                // (Gateway::process_payment) before trusting a signed "paid"
                // status — a validly-signed callback alone doesn't guarantee
                // the full amount was received.
                $expectedAmount = $order->get_meta('_dspay_token_amount');
                $reportedAmount = $data['actualReceivedAmount'] ?? $data['payAmount'] ?? null;
                $shortfall = ($expectedAmount !== '' && $reportedAmount !== null)
                    ? (float) $expectedAmount - (float) $reportedAmount
                    : 0;

                if ($shortfall > 0.01) {
                    $order->add_order_note(sprintf(
                        __('DSPay callback reported paid, but received amount (%s) is short of the expected %s. Held for manual review, not auto-completed.', 'dspay-woocommerce'),
                        $reportedAmount,
                        $expectedAmount
                    ));
                    if (!$order->has_status('on-hold')) {
                        $order->update_status('on-hold');
                    }
                    $logger->warning(sprintf(
                        'Webhook: underpayment detected, expected=%s received=%s, order held for review',
                        $expectedAmount,
                        $reportedAmount
                    ), $log_context);
                } else {
                    $order->payment_complete();
                    if (PaymentStatus::all_items_downloadable_and_virtual($order)) {
                        $order->update_status('completed');
                    }
                }
            }
            break;
        case 'failed':
            if (!$order->has_status('failed')) {
                $order->update_status('failed', __('DSPay payment failed.', 'dspay-woocommerce'));
            }
            break;
        case 'refunded':
            if (!$order->has_status('refunded')) {
                $order->update_status('refunded', __('DSPay payment refunded.', 'dspay-woocommerce'));
            }
            break;
        case 'cancelled':
            if (!$order->has_status('cancelled')) {
                $order->update_status('cancelled', __('DSPay order closed.', 'dspay-woocommerce'));
            }
            break;
        default:
            if ($order->has_status('pending')) {
                $order->add_order_note(__('DSPay callback: status ' . $status, 'dspay-woocommerce'));
            }
            break;
    }

    $order->save();
    $logger->info(sprintf('Webhook processed: orderId=%s, status=%s, mapped=%s', $orderId, $status, $mapped), $log_context);
    return dspay_webhook_response(true, 'ok');
}

/**
 * Build a webhook REST response.
 *
 * @param bool   $success
 * @param string $message
 * @return \WP_REST_Response
 */
function dspay_webhook_response($success, $message)
{
    $code = $success ? 'SUCCESS' : 'FAIL';
    return new \WP_REST_Response(
        array('code' => $code, 'message' => $message),
        $success ? 200 : 400
    );
}

add_action('rest_api_init', function () {
    register_rest_route('dspay-webhook', '/v1/notify', array(
        'methods'             => 'POST',
        'permission_callback' => '__return_true',
        'callback'            => __NAMESPACE__ . '\\dspay_handle_webhook',
    ));
});

// ---------------------------------------------------------------------------
// Payment waiting page: rewrite rule, query var, template include
// ---------------------------------------------------------------------------

add_action('init', function () {
    add_rewrite_rule(
        'dspay-pay/([0-9]+)/?$',
        'index.php?dspay_pay=$matches[1]',
        'top'
    );
});

add_filter('query_vars', function ($vars) {
    $vars[] = 'dspay_pay';
    return $vars;
});

add_filter('template_include', function ($template) {
    $order_id = intval(get_query_var('dspay_pay'));
    if ($order_id > 0) {
        $custom = DSPAY_WC_PLUGIN_DIR . 'templates/dspay-payment.php';
        if (file_exists($custom)) {
            add_filter('body_class', function ($classes) {
                $classes[] = 'dspay-payment-page';
                return $classes;
            });
            return $custom;
        }
    }
    return $template;
}, 99);

// ---------------------------------------------------------------------------
// Enqueue payment page CSS + JS
// ---------------------------------------------------------------------------

add_action('wp_enqueue_scripts', function () {
    $order_id = intval(get_query_var('dspay_pay'));
    if ($order_id <= 0) {
        return;
    }

    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }

    $css_url  = DSPAY_WC_PLUGIN_URL . 'assets/dspay-payment.css';
    $css_path = DSPAY_WC_PLUGIN_DIR . 'assets/dspay-payment.css';
    $js_url   = DSPAY_WC_PLUGIN_URL . 'assets/dspay-payment.js';
    $js_path  = DSPAY_WC_PLUGIN_DIR . 'assets/dspay-payment.js';

    wp_enqueue_style(
        'dspay-payment',
        $css_url,
        array(),
        file_exists($css_path) ? filemtime($css_path) : DSPAY_WC_VERSION
    );

    wp_enqueue_script(
        'dspay-payment',
        $js_url,
        array('jquery'),
        file_exists($js_path) ? filemtime($js_path) : DSPAY_WC_VERSION,
        true
    );

    wp_localize_script('dspay-payment', 'DSPAY_PAY', array(
        'ajax_url'           => admin_url('admin-ajax.php'),
        'order_id'           => $order_id,
        'check_nonce'        => wp_create_nonce('dspay_check_status'),
        'cancel_nonce'       => wp_create_nonce('dspay_cancel_payment'),
        'order_received_url' => $order->get_checkout_order_received_url(),
        'cart_url'           => wc_get_cart_url(),
        'i18n'               => array(
            'waiting'          => __('Waiting for payment...', 'dspay-woocommerce'),
            'paidRedirect'     => __('Payment received! Redirecting...', 'dspay-woocommerce'),
            'cancelConfirm'    => __('Are you sure you want to cancel this payment?', 'dspay-woocommerce'),
            'cancelling'       => __('Cancelling...', 'dspay-woocommerce'),
            'cancelBtn'        => __('Cancel Payment', 'dspay-woocommerce'),
        ),
    ));
});

// ---------------------------------------------------------------------------
// AJAX: Check order payment status
// ---------------------------------------------------------------------------

add_action('wp_ajax_dspay_check_order_status', function () {
    check_ajax_referer('dspay_check_status');

    $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
    $order    = wc_get_order($order_id);

    if (!$order) {
        wp_send_json_error(array('message' => __('Order not found.', 'dspay-woocommerce')));
    }

    $is_paid = $order->is_paid();

    wp_send_json_success(array(
        'paid'               => $is_paid,
        'status'             => $order->get_status(),
        'order_received_url' => $order->get_checkout_order_received_url(),
    ));
});

add_action('wp_ajax_nopriv_dspay_check_order_status', function () {
    check_ajax_referer('dspay_check_status');

    $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
    $order    = wc_get_order($order_id);

    if (!$order) {
        wp_send_json_error(array('message' => __('Order not found.', 'dspay-woocommerce')));
    }

    $is_paid = $order->is_paid();

    wp_send_json_success(array(
        'paid'               => $is_paid,
        'status'             => $order->get_status(),
        'order_received_url' => $order->get_checkout_order_received_url(),
    ));
});

// ---------------------------------------------------------------------------
// AJAX: Cancel payment
// ---------------------------------------------------------------------------

add_action('wp_ajax_dspay_cancel_payment', function () {
    check_ajax_referer('dspay_cancel_payment');

    $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
    $order    = wc_get_order($order_id);

    if (!$order) {
        wp_send_json_error(array('message' => __('Order not found.', 'dspay-woocommerce')));
    }

    // Only allow cancelling orders that are not yet paid.
    if ($order->is_paid()) {
        wp_send_json_error(array('message' => __('Order is already paid.', 'dspay-woocommerce')));
    }

    $order->update_status('cancelled', __('Payment cancelled by customer.', 'dspay-woocommerce'));

    wp_send_json_success(array(
        'cart_url' => wc_get_cart_url(),
    ));
});

add_action('wp_ajax_nopriv_dspay_cancel_payment', function () {
    check_ajax_referer('dspay_cancel_payment');

    $order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
    $order    = wc_get_order($order_id);

    if (!$order) {
        wp_send_json_error(array('message' => __('Order not found.', 'dspay-woocommerce')));
    }

    if ($order->is_paid()) {
        wp_send_json_error(array('message' => __('Order is already paid.', 'dspay-woocommerce')));
    }

    $order->update_status('cancelled', __('Payment cancelled by customer.', 'dspay-woocommerce'));

    wp_send_json_success(array(
        'cart_url' => wc_get_cart_url(),
    ));
});

// ---------------------------------------------------------------------------
// Flush rewrite rules on plugin activation
// ---------------------------------------------------------------------------

register_activation_hook(__FILE__, function () {
    // Register the rewrite rule first so flush knows about it.
    add_rewrite_rule(
        'dspay-pay/([0-9]+)/?$',
        'index.php?dspay_pay=$matches[1]',
        'top'
    );

    // Flush to apply.
    flush_rewrite_rules();
});
