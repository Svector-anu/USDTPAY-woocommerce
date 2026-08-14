<?php

namespace DSPay\Woocommerce;

use WC_Order;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Map DSPay callback statuses to WooCommerce order statuses.
 */
class PaymentStatus
{
    /**
     * DSPay status (lowercased) => WooCommerce mapping.
     *
     * @var array
     */
    const MAP = array(
        // paid
        'paid'        => 'paid',
        'success'     => 'paid',
        'complete'    => 'paid',
        'completed'   => 'paid',
        'pay'         => 'paid',
        'payed'       => 'paid',
        'finished'    => 'paid',
        'done'        => 'paid',
        'process'     => 'paid',
        'processing'  => 'paid',
        // failed
        'fail'        => 'failed',
        'failed'      => 'failed',
        'error'       => 'failed',
        'expired'     => 'failed',
        'closed'      => 'cancelled',
        'cancel'      => 'cancelled',
        'cancelled'   => 'cancelled',
        'canceled'    => 'cancelled',
        'declined'    => 'failed',
        // refunded
        'refunded'    => 'refunded',
        'refund'      => 'refunded',
        // pending
        'pending'     => 'pending',
        'waiting'     => 'pending',
        'wait'        => 'pending',
        'new'         => 'pending',
        'created'     => 'pending',
        'hold'        => 'pending',
        'onhold'      => 'pending',
        'review'      => 'pending',
    );

    /**
     * @param string $status
     * @return string|null
     */
    public static function map($status)
    {
        $status = strtolower(trim((string) $status));
        return self::MAP[$status] ?? null;
    }

    /**
     * Whether every item in the order is both virtual and downloadable.
     *
     * @param WC_Order $order
     * @return bool
     */
    public static function all_items_downloadable_and_virtual(WC_Order $order)
    {
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product || !($product->is_virtual() && $product->is_downloadable())) {
                return false;
            }
        }
        return true;
    }
}
