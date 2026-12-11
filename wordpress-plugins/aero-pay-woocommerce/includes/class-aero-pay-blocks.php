<?php

if (!defined('ABSPATH')) {
    exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Hace visible la pasarela en el checkout por bloques (el predeterminado de
 * WooCommerce). El cobro lo sigue haciendo WC_Gateway_Aero_Pay::process_payment().
 */
class Aero_Pay_Blocks extends AbstractPaymentMethodType
{
    protected $name = 'aero_pay';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_aero_pay_settings', []);
    }

    public function is_active()
    {
        $gateways = WC()->payment_gateways()->payment_gateways();

        return isset($gateways['aero_pay']) && $gateways['aero_pay']->is_available();
    }

    public function get_payment_method_script_handles()
    {
        wp_register_script(
            'aero-pay-blocks',
            AERO_PAY_WC_URL . 'assets/js/aero-pay-blocks.js',
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'],
            AERO_PAY_WC_VERSION,
            true
        );

        return ['aero-pay-blocks'];
    }

    public function get_payment_method_data()
    {
        return [
            'title'       => $this->get_setting('title'),
            'description' => $this->get_setting('description'),
        ];
    }
}
