<?php

namespace Trustap\PaymentGateway\Blocks;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class TrustapPaymentMethod extends AbstractPaymentMethodType
{
    protected $name = 'trustap';

    public function initialize()
    {
        $this->settings = get_option('woocommerce_trustap_settings', []);
    }

    public function is_active()
    {
        return !empty($this->settings['enabled']) && $this->settings['enabled'] === 'yes';
    }

    public function get_payment_method_script_handles()
    {
        $plugin_dir = dirname(__DIR__, 2);
        $asset_file = include $plugin_dir . '/assets/js/blocks/trustap-blocks.asset.php';

        wp_register_script(
            'trustap-blocks',
            plugins_url('assets/js/blocks/trustap-blocks.js', $plugin_dir . '/trustap-gateway.php'),
            $asset_file['dependencies'],
            $asset_file['version'],
            true
        );

        return ['trustap-blocks'];
    }

    public function get_payment_method_data()
    {
        return [
            'title' => __('Credit/Debit Card with Buyer Protection', 'trustap-payment-gateway'),
            'description' => __(
                'Trustap is a trusted third party that securely holds your money until your purchase is received.',
                'trustap-payment-gateway'
            ),
            'icon' => TRUSTAP_IMAGE_URL . 'supported_cards.png',
            'tos_url' => 'https://www.trustap.com/terms',
            'supports' => ['products'],
        ];
    }
}
