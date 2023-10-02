<?php

namespace Trustap\PaymentGateway;

require_once __DIR__ . '/vendor/autoload.php';

use Trustap\PaymentGateway\Controller\Settings;
use Trustap\PaymentGateway\Gateway;

session_start();

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/*
 * Plugin Name: Trustap - WooCommerce Payment Gateway
 * Plugin URI: https://www.trustap.com/
 * Description: Take credit card payments on your store using Trustap.
 * Author: Trustap Ltd
 * Author URI: https://www.trustap.com/
 * Version: 1.0.0
 */
 /*
 * This action hook registers our PHP class as a WooCommerce payment gateway
 */

define('TRUSTAP_IMAGE_URL', plugins_url('', __FILE__) . '/assets/img/');
define('TRUSTAP_STYLE_URL', plugins_url('', __FILE__) . '/assets/style/');
define('TRUSTAP_JS_URL', plugins_url('', __FILE__) . '/assets/js/');
define('TRUSTAP_TEMPLATE_PATH', __DIR__ . '/src/view/');


add_filter('woocommerce_payment_gateways', 'Trustap\PaymentGateway\trustap_add_gateway_class');
function trustap_add_gateway_class($gateways)
{
    $gateways[] = 'Trustap\PaymentGateway\Gateway'; // your class name is here
    return $gateways;
}

/*
 * The class itself, please note that it is inside plugins_loaded action hook
 */
add_action('plugins_loaded', 'Trustap\PaymentGateway\trustap_init_gateway_class');

function trustap_register_settings_route()
{
    $controller = new Settings('trustap/v1');
    $controller->register_routes();
}


add_action('rest_api_init', 'Trustap\PaymentGateway\trustap_register_settings_route');

function trustap_init_gateway_class()
{
    new Gateway();
}
