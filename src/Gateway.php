<?php

namespace Trustap\PaymentGateway;

use Trustap\PaymentGateway\Controller\AbstractController;
use Trustap\PaymentGateway\Enumerators\Uri as UriEnumerator;
use WC_Payment_Gateway;
use Exception;
use Trustap\PaymentGateway\Core\Checkout;
use Trustap\PaymentGateway\Core\Service;
use Trustap\PaymentGateway\Core\Settings;
use Trustap\PaymentGateway\Core\Orders;
use Trustap\PaymentGateway\Helper\Validator;

class Gateway extends WC_Payment_Gateway
{
    /** @var string|null */
    public $confirm_handover;
    /** @var int|string|null */
    public $confirm_handover_period;
    /** @var string|null */
    public $enabled;
    /** @var bool */
    public $testmode = false;
    /** @var Settings */
    public $payment_settings;
    /** @var AbstractController */
    public $controller;
    /** @var Checkout */
    public $checkout;
    /** @var string */
    public $action_url;
    /** @var Orders */
    public $orders;
    /** @var Service */
    public $service;
    /** @var bool */
    private static $is_testmode = false;

    public static function is_testmode(): bool
    {
        return self::$is_testmode;
    }

    public function __construct()
    {
        $this->id = 'trustap';
        $this->icon = TRUSTAP_IMAGE_URL . 'supported_cards.png';
        $this->method_title = __('Trustap Payments', 'trustap-payment-gateway');
        $this->method_description = __(
            'Use Trustap as your payment method.',
            'trustap-payment-gateway'
        );
        $this->supports = ['products'];
        $this->title = __(
            "Credit/Debit Card with Buyer Protection",
            'trustap-payment-gateway'
        );
        $this->description = __(
            "Trustap is a trusted third party that securely holds your money
            until your purchase is received.",
            'trustap-payment-gateway'
        );
        $this->confirm_handover = $this->get_option('confirm_handover');
        $this->confirm_handover_period = $this->get_option('confirm_handover_period');
        $this->enabled = $this->get_option('enabled');
        $this->testmode = 'yes' === $this->get_option('testmode');
        self::$is_testmode = $this->testmode;
        $this->payment_settings = new Settings();
        $this->init_form_fields();
        $this->handle_activation();
        $this->init_settings();
        $this->controller = new AbstractController('trustap/v1');
        $this->checkout = new Checkout($this->controller);
        $this->action_url = UriEnumerator::ACTION_PAGE_URL();
        $this->orders = new Orders($this->controller);
        $this->service = new Service($this, $this->controller);

        add_action(
            "woocommerce_update_options_payment_gateways_{$this->id}",
            array($this, 'process_admin_options')
        );
        add_action(
            'ta_delayed_confirm_handover_webhook',
            array($this->service, 'confirm_handover'),
            10,
            2
        );
    }

    function handle_activation()
    {
        if (!$this->get_option('testmode') && !get_option('trustap_live_user_id')) {
            $this->update_option('enabled', false);
        }
    }

    /**
     * WooCommerce Payment Gateway settings form
     */

    public function init_form_fields()
    {
        $this->form_fields = $this->payment_settings::form_fields();
    }

    public function generate_trustap_login_html()
    {
        return $this->payment_settings->login_form();
    }

    /**
     * Description and supported card on checkout page
     */
    public function payment_fields()
    {
        $this->checkout->payment_fields($this->description);
    }

    /*
     * Checkout fields validation
     */
    public function validate_fields()
    {
        $this->checkout->validate_fields();
    }

    function get_billing_details($order_id) {
        $order = wc_get_order($order_id);

        $billing_details = array();

        if ($order) {
            $billing_details['line1'] = $order->get_billing_address_1();
            $billing_details['city'] = $order->get_billing_city();
            $billing_details['state'] = $order->get_billing_state();
            $billing_details['postcode'] = $order->get_billing_postcode();
            $billing_details['name'] = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
            $billing_details['country'] = $order->get_billing_country();
            $billing_details['phone'] = $order->get_billing_phone();
        }

        return $billing_details;
    }


    /*
     * We're processing the payments here
     */
    public function process_payment($order_id)
    {
        $order = wc_get_order($order_id);

        if (!WC()->session->get('trustap_buyer_id')) {
            $data = [
                'email' => $order->get_billing_email(),
                'first_name' => $order->get_billing_first_name(),
                'last_name' => $order->get_billing_last_name(),
                'country_code' => $order->get_billing_country(),
                'tos_acceptance' => [
                    'unix_timestamp' => time(),
                    'ip' => $order->get_customer_ip_address()
                ]
            ];
            $response = $this->controller->post_request('guest_users', '', $data);
            $body = json_decode($response['body'], true);
            WC()->session->set('trustap_buyer_id', Validator::sanitize_string($body['id']));
        }

        $items = WC()->cart->get_cart();
        $product_names = array();
        $product_type = array();
        foreach ($items as $item => $values) {
            $product = $values['data'];
            $product_names[] = $product->get_name();
            $product_ID = $product->get_id();

            if ($product->is_virtual() || $product->is_downloadable()) {
                array_push($product_type, "virtual");
            } else {
                array_push($product_type, "physical");
            }
        }
        $shippable = !empty(WC()->shipping->packages);

        if ($order->get_total() * 100 < 100) {
            wc_add_notice(
                __(
                    "In order to use Trustap Payment Gateway, total price of the order has to be larger than 1.00 " .
                    get_woocommerce_currency(),
                    'trustap-payment-gateway'
                ),
                'error'
            );
            return;
        }

        $model = "";
        if (in_array("virtual", $product_type) && in_array("physical", $product_type)) {
            wc_add_notice(
                __(
                    "We currently don't support different types of products in cart.
                    Please select only digital products and continue or choose only products
                    which will get delivered to you by post.",
                    'trustap-payment-gateway'
                ),
                'error'
            );
            return;
        } elseif (in_array("physical", $product_type) || $shippable === true) {
            $model = "physical";
        } elseif (in_array("virtual", $product_type) && $shippable === false) {
            $model = "virtual";
        }

        $allproductname = implode(", ", $product_names);

        $data = array(
            'price' => ($order->get_total()) * 100,
            'currency' => strtolower(get_woocommerce_currency())
        );

        try {
            $response = $this->controller->get_request('p2p/charge', $data);
            $body = json_decode($response['body'], true);
            $charge = $body;
        } catch (Exception $error) {
            wc_add_notice($error);
            return;
        }

        $data = [
            'buyer_id' => Validator::sanitize_string(
                WC()->session->get('trustap_buyer_id')
            ),
            'creator_role' => 'seller',
            'description' => 'Order ID ' . $order_id . ': ' . $allproductname,
            'currency' => Validator::sanitize_string(
                $charge['currency']
            ),
            'charge_calculator_version' => Validator::sanitize_integer(
                $charge['charge_calculator_version']
            ),
            'charge_seller' => Validator::sanitize_integer(
                $charge['charge_seller']
            ),
            'seller_id' => $this->controller->seller_id,
            'deposit_price' => Validator::sanitize_integer($charge['price']),
            'deposit_charge' => Validator::sanitize_integer($charge['charge']),
            'remainder_skipped' => true,
            'contains_shipping' => $model === "physical"
        ];
        if (count($items) == 1) {
            $first_item = reset($items);
            $image_id = $first_item['data']->get_image_id();
            $image_url = wp_get_attachment_image_url($image_id, 'full') ?: null;
            if ($image_url) {
                $data['image_url'] = Validator::sanitize_url($image_url);
            }
        }
        $endpoint = 'p2p/me/transactions/create_with_guest_user';

        try {
            $response = $this->controller->post_request(
                $endpoint,
                $this->controller->seller_id,
                $data);
            $body = json_decode($response['body'], true);
            $transaction = $body;
            if (
                $order->meta_exists('trustap_transaction_ID') &&
                $order->get_status() !== 'payment'
            ) {
                return;
            } else {
                $order->update_meta_data(
                    'trustap_transaction_ID',
                    Validator::sanitize_integer($transaction['id'])
                );
            }

            $order->update_meta_data('model', $model);
            $orderID = $order->get_id();

            $order->save();

            $action_token = wp_generate_password(32, false);
            WC()->session->set('trustap_token', $action_token);
            $billing_details = $this->get_billing_details($orderID);
            if ($model === 'physical') {
                $this->service->send_shipping_details($order_id);
            }
            $state = "token={$action_token}:tx_type=p2p:order_id={$orderID}:name={$billing_details['name']}:line1={$billing_details['line1']}:city={$billing_details['city']}:state={$billing_details['state']}:postcode={$billing_details['postcode']}:country={$billing_details['country']}";

            $state = base64_encode($state);

            return array(
                'result' => 'success',
                'redirect' =>
                    $this->action_url .
                    'f2f/transactions/' .
                    Validator::sanitize_integer($transaction['id']) .
                    '/pay_deposit?redirect_uri=' .
                    get_home_url() .
                    '/wc-api/trustap_webhook&state=' .
                    $state
            );
        } catch (Exception $error) {
            wc_add_notice($error);
            return;
        }
    }
}
