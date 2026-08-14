<?php

namespace DSPay\Woocommerce;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WooCommerce Blocks payment method integration for DSPay.
 */
class Block extends AbstractPaymentMethodType
{
    /**
     * @var string Gateway id (must match Gateway::$id).
     */
    protected $name = 'dspay';

    /**
     * @var array Gateway settings.
     */
    private $gateway_settings = array();

    /**
     * @var string Plugin URL.
     */
    private $plugin_url;

    public function initialize()
    {
        $this->plugin_url       = DSPAY_WC_PLUGIN_URL;
        $this->gateway_settings = get_option('woocommerce_dspay_settings', array());
    }

    /**
     * Whether this payment method is active.
     *
     * @return bool
     */
    public function is_active()
    {
        return !empty($this->gateway_settings['enabled']) && 'yes' === $this->gateway_settings['enabled'];
    }

    /**
     * Front-end script registration.
     */
    public function get_payment_method_script_handles()
    {
        wp_register_script(
            'dspay-blocks-checkout',
            $this->plugin_url . 'checkout.js',
            array('wp-hooks', 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-components', 'wp-i18n'),
            DSPAY_WC_VERSION,
            true
        );

        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('dspay-blocks-checkout', 'dspay-woocommerce', DSPAY_WC_PLUGIN_DIR . 'languages');
        }

        return array('dspay-blocks-checkout');
    }

    /**
     * Data passed to the front-end script via wcSettings.
     *
     * @return array
     */
    public function get_payment_method_data()
    {
        return array(
            'title'       => $this->gateway_settings['title'] ?? __('DSPay', 'dspay-woocommerce'),
            'description' => $this->gateway_settings['description'] ?? '',
            'icon'        => esc_url($this->plugin_url . 'src/images/logo.webp'),
            'supports'    => array('products'),
        );
    }
}
