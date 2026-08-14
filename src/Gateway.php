<?php

namespace DSPay\Woocommerce;

use DSPay\Api\Client;
use DSPay\Api\Payment;
use DSPay\Api\RequestBuilderException;
use WC_Payment_Gateway;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WooCommerce payment gateway for DSPay.
 *
 * Standard cashier-redirect flow: process_payment() signs the order locally
 * via the bundled SDK and returns the cashier URL; the customer is redirected
 * to https://cashier.ds.pro/ to pay. DSPay then POSTs a signed callback to the
 * dspay-webhook/v1/notify REST route.
 */
class Gateway extends WC_Payment_Gateway
{
    /**
     * @var Payment
     */
    public $payment;

    /**
     * @var string
     */
    public $merchant_no;

    /**
     * @var string
     */
    public $api_secret;

    /**
     * @var string
     */
    public $exchange_rate;

    public function __construct()
    {
        $this->id           = 'dspay';
        $this->icon         = DSPAY_WC_PLUGIN_URL . 'src/images/logo.webp';
        $this->has_fields   = false;
        $this->method_title       = __('DSPay', 'dspay-woocommerce');
        $this->method_description = __('Redirect customers to the DSPay cashier to complete payment.', 'dspay-woocommerce');
        $this->supports           = array('products');

        $this->init_form_fields();
        $this->init_settings();

        $this->title       = $this->get_option('title');
        $this->description = $this->get_option('description');
        $this->enabled     = $this->get_option('enabled');
        $this->merchant_no = $this->get_option('merchant_no');
        $this->api_secret     = $this->get_option('api_secret');
        $this->exchange_rate = $this->get_option('exchange_rate', '1');

        if (!empty($this->merchant_no) && !empty($this->api_secret)) {
            $this->payment = Client::payment($this->merchant_no, $this->api_secret);
        }

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
    }

    /**
     * Admin configuration fields.
     */
    public function init_form_fields()
    {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => __('Enable/Disable', 'dspay-woocommerce'),
                'type'    => 'checkbox',
                'label'   => __('Enable DSPay', 'dspay-woocommerce'),
                'default' => 'no',
            ),
            'title' => array(
                'title'       => __('Title', 'dspay-woocommerce'),
                'type'        => 'text',
                'description' => __('Payment method title shown to the customer at checkout.', 'dspay-woocommerce'),
                'default'     => __('DSPay', 'dspay-woocommerce'),
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __('Description', 'dspay-woocommerce'),
                'type'        => 'textarea',
                'description' => __('Payment method description shown to the customer at checkout.', 'dspay-woocommerce'),
                'default'     => __('Pay securely via DSPay.', 'dspay-woocommerce'),
                'desc_tip'    => true,
            ),
            'merchant_no' => array(
                'title'       => __('Merchant No', 'dspay-woocommerce'),
                'type'        => 'text',
                'description' => __('Your DSPay merchant number (merchantNo).', 'dspay-woocommerce'),
                'default'     => '',
                'desc_tip'    => true,
            ),
            'api_secret' => array(
                'title'       => __('API Secret', 'dspay-woocommerce'),
                'type'        => 'password',
                'description' => __('Your DSPay API secret (apiSecret).', 'dspay-woocommerce'),
                'default'     => '',
                'desc_tip'    => true,
            ),
            'exchange_rate' => array(
                'title'       => __('Exchange Rate', 'dspay-woocommerce'),
                'type'        => 'text',
                'description' => __('Token = Order Amount / Exchange Rate. Example: set "7" → 7 USD pays 1 token; set "1" (default) → 1:1.', 'dspay-woocommerce'),
                'default'     => '1',
                'desc_tip'    => true,
            ),
            'callback_url' => array(
                'title'       => __('Callback URL', 'dspay-woocommerce'),
                'type'        => 'callback_url',
                'description' => __('Configure this URL in your DSPay merchant dashboard to receive payment callbacks.', 'dspay-woocommerce'),
            ),
        );
    }

    /**
     * Render the callback URL custom field inside the standard WooCommerce settings table.
     *
     * @param string $key
     * @param array  $field
     */
    public function generate_callback_url_html($key, $field)
    {
        $callback_url = rest_url('dspay-webhook/v1/notify');
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label><?php echo esc_html($field['title']); ?></label>
            </th>
            <td class="forminp">
                <fieldset>
                    <input type="text"
                           id="dspay_callback_url"
                           value="<?php echo esc_url($callback_url); ?>"
                           readonly
                           style="width:100%;max-width:480px;"
                           onfocus="this.select();" />
                    <button type="button"
                            class="button dspay-copy-callback"
                            data-target="dspay_callback_url">
                        <?php echo esc_html__('Copy', 'dspay-woocommerce'); ?>
                    </button>
                    <p class="description"><?php echo esc_html($field['description']); ?></p>
                </fieldset>
            </td>
        </tr>
        <?php
    }

    /**
     * Process the payment and return a redirect to the DSPay cashier.
     *
     * @param int $order_id
     * @return array
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);

        if (!$order) {
            return array('result' => 'failure', 'messages' => __('Order not found.', 'dspay-woocommerce'));
        }

        if (empty($this->merchant_no) || empty($this->api_secret)) {
            wc_add_notice(__('DSPay is not configured.', 'dspay-woocommerce'), 'error');
            return array('result' => 'failure');
        }

        $order->update_status('pending', __('Awaiting DSPay payment.', 'dspay-woocommerce'));

        $amount        = wc_format_decimal($order->get_total(), 2, true);
        $exchange_rate = (float) $this->get_option('exchange_rate', '1');
        if ($exchange_rate <= 0) {
            $exchange_rate = 1;
        }
        $token_amount  = wc_format_decimal($amount / $exchange_rate, 2, true);

        $data = array(
            'payAmount'            => $token_amount,
            'outOrderNo'           => (string) $order_id,
            'productPrice'         => $token_amount,
            'productPriceCurrency' => $order->get_currency(),
            'productId'            => 'WC-ORDER-' . $order_id,
        );

        try {
            $url = $this->payment->createOrder($data);
        } catch (RequestBuilderException $e) {
            $order->add_order_note(__('DSPay error: ', 'dspay-woocommerce') . $e->getMessage());
            $order->update_status('failed', __('DSPay order creation failed.', 'dspay-woocommerce'));
            wc_add_notice(__('Could not initiate payment. Please try again.', 'dspay-woocommerce'), 'error');
            return array('result' => 'failure');
        } catch (\Exception $e) {
            $order->add_order_note(__('DSPay error: ', 'dspay-woocommerce') . $e->getMessage());
            $order->update_status('failed', __('DSPay order creation failed.', 'dspay-woocommerce'));
            wc_add_notice(__('Could not initiate payment. Please try again.', 'dspay-woocommerce'), 'error');
            return array('result' => 'failure');
        }

        // Store payment details for the waiting page.
        $order->update_meta_data('_dspay_token_amount', $token_amount);
        $order->update_meta_data('_dspay_exchange_rate', $exchange_rate);
        $order->update_meta_data('_dspay_cashier_url', $url);
        $order->save();

        $redirect_url = home_url('/dspay-pay/' . $order_id . '/?key=' . $order->get_order_key());

        return array(
            'result'   => 'success',
            'redirect' => $redirect_url,
        );
    }
}
