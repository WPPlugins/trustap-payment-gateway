<?php

namespace Trustap\PaymentGateway;

require_once __DIR__ . '/vendor/autoload.php';

use Trustap\PaymentGateway\PluginInitializer;


if (! defined('ABSPATH')) {
    exit;
}

/* 
 * When updating this value, don't forget to update the value in the DocBlock
 */
$version = "1.8.1";

/*
 * Plugin Name: Trustap - WooCommerce Payment Gateway
 * Plugin URI: https://www.trustap.com/
 * Description: Take credit card payments on your store using Trustap.
 * Author: Trustap Ltd
 * Author URI: https://www.trustap.com/
 * Version: 1.8.1
 */

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

new PluginInitializer($version);
