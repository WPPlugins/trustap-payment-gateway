<?php

namespace Trustap\PaymentGateway;

use Trustap\PaymentGateway\Helper\Template;
use Trustap\PaymentGateway\Enumerators\Uri as UriEnumerator;
use WC_Payment_Gateway;
use WC_Product_Factory;
use WP_REST_Response;

class Gateway extends WC_Payment_Gateway
{
    /**
     * Class constructor, more about it in Step 3
     */
    public function __construct()
    {
        add_action( 'init', array($this, 'register_style'));
        $this->id = 'trustap';
        $this->icon = TRUSTAP_IMAGE_URL . 'trustap_logo.svg'; // URL of the icon that will be displayed on checkout page near your gateway name
        $this->has_fields = false; // in case you need a custom credit card form
        $this->method_title = __('Trustap Payments', 'trustap-payment-gateway');
        // will be displayed on the options page
        $this->method_description = __(
            'Use Trustap as your payment method.',
            'trustap-payment-gateway'
        );

        // gateways can support subscriptions, refunds, saved payment methods,
        // but in this tutorial we begin with simple payments
        $this->supports = array(
            'products'
        );
        // Method with all the options fields
        $this->init_form_fields();

        // Load the settings.
        $this->init_settings();
        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');
        $this->enabled = $this->get_option('enabled');
        $this->testmode = 'yes' === $this->get_option('testmode');
        $this->api_key = $this->testmode ?
            get_option('trustap_test_api_key') :
            get_option('trustap_live_api_key');
        $this->username = $this->testmode ?
            get_option('trustap_test_username') :
            get_option('trustap_live_username');
        $this->password = $this->testmode ?
            get_option('trustap_test_password') :
            get_option('trustap_live_password');
        global $testmode;
        $testmode = $this->testmode;
        global $trustap_api_url;
        $trustap_api_url = $this->testmode ? UriEnumerator::API_URL_TEST : UriEnumerator::API_URL_LIVE;
        global $seller_id;
        $seller_id = $this->testmode ?
            get_option('trustap_test_user_id') :
            get_option('trustap_live_user_id');
        //action page url
        global $action_url;
        $action_url = $this->testmode ? UriEnumerator::ACTION_URL_TEST :  UriEnumerator::ACTION_URL_LIVE;
        // This action hook saves the settings
        add_action(
            'woocommerce_update_options_payment_gateways_' . $this->id,
            array($this, 'process_admin_options')
        );

        // We need custom JavaScript to obtain a token
        // add_action( 'wp_enqueue_scripts', array( $this, 'payment_scripts' ) );

        // You can also register a webhook here
        add_action('woocommerce_api_trustap_webhook', array($this, 'webhook_handler'));
        $this->register_order_statuses();
        add_filter('wc_order_statuses', array($this, 'add_order_statuses'));
        add_action('add_meta_boxes', array($this, 'add_meta_box'));
    }

    public function add_meta_box()
    {
        global $post;
        $order = wc_get_order($post->ID);
        // I added 'cod' only for testing purposes
        // This needs to be changed to 'trustap'
        // This part of code handles tracking code
        // box on the orders page
    

        if ($order) {
            if(strpos($order->get_meta('model'), "p2p/") !== false) {
                return;
            }
            if ($order->get_payment_method() === 'trustap') {
                add_meta_box(
                    'trustap-shipping-meta-box',
                    'Trustap Shipment Tracking',
                    array($this, 'meta_box'),
                    'shop_order',
                    'side',
                    'high'
                );
            }
        }
    }

    function register_style()
    {
        wp_register_style(
            'trustap-checkout',
            TRUSTAP_STYLE_URL . 'checkout.css',
            array(),
            '1.0.0'
        );

        wp_register_style(
            'trustap-payment-settings',
            TRUSTAP_STYLE_URL . 'settings.css',
            array(),
            '1.0.0'
        );

        wp_register_script(
            'trustap-payment-settings',
            TRUSTAP_JS_URL . 'settings.js',
            '',
            '1.0.0'
        );

        wp_register_script(
            'trustap-payment-autocomplete',
            TRUSTAP_JS_URL . 'autocomplete.js',
            '',
            '1.0.0'
        );
        wp_enqueue_style('trustap-checkout');
        wp_enqueue_style('trustap-payment-settings');
        wp_enqueue_script('trustap-payment-settings');
        wp_enqueue_script('trustap-payment-autocomplete');
    }

    function meta_box()
    {
        global $post;
        $order = wc_get_order($post->ID);
        $orderStatus = $order->get_status();

        $shipping_carriers = $this->get_request('supported_carriers/', []);
        $shipping_carriers = json_decode($shipping_carriers['body'], true);
        $shipping_carriers = array_merge($shipping_carriers, [[
            'code' => 'other',
            'name' => 'Other'
        ]
        ]);
        $template = new Template();
        if ($orderStatus === 'shipped') {
            $args = [
                'icon' => TRUSTAP_IMAGE_URL . 'truck-fast-solid.svg',
                'img_alt' => __('Delivery truck', 'trustap-payment-gateway'),
                'message' => __(
                    '
          The order is shipped successfully. The order status will change
          into "Delivered" when the order is being delivered.',
                    'trustap-payment-gateway'
                )
            ];
            echo $template->render('/settings', 'ShippingDetailsMessage', $args);
        } elseif ($orderStatus === 'completed') {
            $args = [
                'icon' => TRUSTAP_IMAGE_URL . 'rounded_checkmark_icon.svg',
                'img_alt' => __('Checkmark icon', 'trustap-payment-gateway'),
                'message' => __(
                    '
          This order is delivered successfully.',
                    'trustap-payment-gateway'
                )
            ];
            echo $template->render('/settings', 'ShippingDetailsMessage', $args);
        } else {
            $args = [
                'shipping_carriers' => $shipping_carriers,
                'save_tracking_details_url' => get_rest_url() . 'trustap/v1/save-tracking-details'
            ];
            echo $template->render('/settings', 'ShippingDetailsForm', $args);
        }
    }

    function register_order_statuses()
    {
        $order_statuses = [
            'wc-shipped' => [
                'label' => 'Shipped',
                'public' => true,
                'show_in_admin_status_list' => true,
                'show_in_admin_all_list'    => true,
                'exclude_from_search'       => false
            ],
            'wc-delivered' => [
                'label' => 'Delivered',
                'public' => true,
                'show_in_admin_status_list' => true,
                'show_in_admin_all_list'    => true,
                'exclude_from_search'       => false
            ]
        ];

        foreach ($order_statuses as $key => $status) {
            register_post_status($key, $status);
        };
    }

    function add_order_statuses($order_statuses)
    {
        $new_order_statuses = array();
        // add new order status after Completed
        foreach ($order_statuses as $key => $status) {
            $new_order_statuses[$key] = $status;
            if ('wc-completed' === $key) {
                $new_order_statuses['wc-shipped'] = __('Shipped', 'trustap');
                $new_order_statuses['wc-delivered'] = __('Delivered', 'trustap');
            }
        }
        return $new_order_statuses;
    }

    /**
     * Plugin options
     */
    public function init_form_fields()
    {
        $this->form_fields = array(
            'enabled' => array(
                'title'       => __('Enable/Disable', 'trustap-payment-gateway'),
                'label'       => __('Enable Trustap Payments', 'trustap-payment-gateway'),
                'type'        => 'checkbox',
                'description' => '',
                'default'     => 'no'
            ),
            'title' => array(
                'title'       => __('Title', 'trustap-payment-gateway'),
                'type'        => 'text',
                'description' => __('This controls the title which the user sees during checkout.', 'trustap-payment-gateway'),
                'default'     => __('Credit Card', 'trustap-payment-gateway'),
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __('Description', 'trustap-payment-gateway'),
                'type'        => 'textarea',
                'description' => __('This controls the description which the user sees during checkout.', 'trustap-payment-gateway'),
                'default'     => __("Pay with your debit/credit card via Trustap's secure payment gateway.", 'trustap-payment-gateway'),
            ),
            'testmode' => array(
                'title'       => __('Test mode', 'trustap-payment-gateway'),
                'label'       => __('Enable Test Mode', 'trustap-payment-gateway'),
                'type'        => 'checkbox',
                'description' => __('Place the payment gateway in test mode using test API keys.', 'trustap-payment-gateway'),
                'default'     => 'yes',
                'desc_tip'    => true,
            ),
            'trustap_login' => array(
                'type'        => 'trustap_login',
            )
        );
    }

    public function generate_trustap_login_html()
    {
        $template = new Template();
        $args = array(
            'oidc_login_uri' => UriEnumerator::OIDC_LOGIN(),
            'logout_uri'     => UriEnumerator::OIDC_LOGOUT() . wp_create_nonce('wp_rest'),
            'title'          => __('Test Trustap Key', 'trustap-payment-gateway'),
            'is_logged_id'   => $this->is_trustap_seller_linked(),
            'icons'          => [
                'info'      => TRUSTAP_IMAGE_URL . 'circle-info-solid.svg',
                'checkmark' => TRUSTAP_IMAGE_URL . 'rounded_checkmark_icon.svg'
            ]
        );
        return $template->render('/settings', 'TrustapKeyForm', $args);
    }

    /**
     * You will need it if you want your custom credit card form
     */
    public function payment_fields()
    {
        $args = [
            'supported_cards' => TRUSTAP_IMAGE_URL . 'supported_cards.png',
            'description'     => $this->description
        ];
        $template = new Template();
        echo $template->render('/checkout', 'Description', $args);
    }

    // TODO remove if not used
    private function is_trustap_seller_linked()
    {
        return [
            "test" => get_option('trustap_test_user_id'),
            "live" => get_option('trustap_live_user_id')
        ];
    }

    private function trustap_tos_accepted()
    {
        return $_POST['tos_checkbox'] && $_POST['payment_method'] === 'trustap';
    }

    /*
     * Fields validation
     */
    public function validate_fields()
    {
        if (empty($_POST['billing_first_name'])) {
            wc_add_notice(__('First name is required!', 'trustap-payment-gateway'), 'error');
            return false;
        }
        if (empty($_POST['billing_last_name'])) {
            wc_add_notice(__('Last name is required!', 'trustap-payment-gateway'), 'error');
            return false;
        }
        if (empty($_POST['billing_email'])) {
            wc_add_notice(__('Email is required!', 'trustap-payment-gateway'), 'error');
            return false;
        }
        if (!$this->trustap_tos_accepted()) {
            wc_add_notice(
                __(
                '<strong>Please accept Trustap Terms of Use</strong>',
                'trustap-payment-gateway'
                ),
                'error'
            );
        }

        /* dont need this probably */
        // email
        // first name
        // lastname
        // tox acceptance {
        //      unix time_stamp
        //    ip
        // }
        $time = time();
        $ip = $this->sanitizeTextString($_SERVER['REMOTE_ADDR']);
        $data = [
            'email' => $this->validateAndSanitizeEmail($_POST['billing_email']),
            'first_name' => $this->sanitizeTextString($_POST['billing_first_name']),
            'last_name' => $this->sanitizeTextString($_POST['billing_last_name']),
            'tos_acceptance' => [
                'unix_timestamp' => $time,
                'ip' => $ip
            ]
        ];

        $response = $this->post_request('guest_users', '', $data);
        if (!is_wp_error($response)) {
            $body = json_decode($response['body'], true);
            $_SESSION['buyer_id'] = $this->sanitizeTextString($body['id']);
            return true;
        } else {
            wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
        }
    }

    /*
     * We're processing the payments here
     */
    public function process_payment($order_id)
    {
        // Not sure if we need $product here.
        global $woocommerce, $product;
        // we need it to get any order detailes
        $order = wc_get_order($order_id);


        $items = $woocommerce->cart->get_cart();
        $product_names = array();
        $payment_method = array();
        foreach ($items as $item => $values) {
            $_product = $values['data']->post;
            $product_names[] = $_product->post_title;
            $product_ID = $_product->ID;
            $_pf = new WC_Product_Factory();
            $product_single = $_pf->get_product($product_ID)->get_data();

            //Check if the product is a virtual or downloadable then set it to f2f model.
            if ($product_single['virtual'] === true || $product_single['downloadable'] === true) {
                array_push($payment_method, "f2f");
            } else {
                array_push($payment_method, "online");
            }
        }
        //TODO: We need to test if local pick up is handled by this.
        // So far it seems this is the only way to check if there are any shipping methods and if
        // the item is actually going to be shipped by using those methods.
        $shippable = !empty(WC()->shipping->packages);

        if (in_array("online", $payment_method) && in_array("f2f", $payment_method)) {
            wc_add_notice(
                __(
                    "We currently don't support different types of products in cart.
                    Please select only digital products and continue or choose only products
                    which will get delivered to you by post.", 'trustap-payment-gateway'
                ),
                'error'
            );
        } elseif (in_array("online", $payment_method) || $shippable === true) {
            // In the future we will move away from this method and use different url's.
            // Online.
            $GLOBALS['model'] = "";
        } elseif (in_array("f2f", $payment_method) && $shippable === false) {
            // F2F.
            $GLOBALS['model'] = "p2p/";
        }

        $allproductname = implode(", ", $product_names);

        $data = array(
            'price' => ($order->get_total()) * 100,
            'currency' => strtolower(get_woocommerce_currency())
        );
        $response = $this->get_request($GLOBALS['model'] . 'charge', $data);

        if (!is_wp_error($response)) {
            $body = json_decode($response['body'], true);
            $_SESSION['charge'] = $body;
        } else {
            wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
        }
        if ($GLOBALS['model'] === 'p2p/') {
            $data = [
                'role' => 'seller',
                'description' => $allproductname,
                'currency' => $this->sanitizeTextString($_SESSION['charge']['currency']),
                'deposit_price' => (int)$this->sanitizeTextInt($_SESSION['charge']['price']),
                'deposit_charge' => (int)$this->sanitizeTextInt($_SESSION['charge']['charge']),
                'charge_calculator_version' => (int)$this->sanitizeTextInt($_SESSION['charge']['charge_calculator_version']),
                'skip_remainder' => true
            ];
        } else {
            $data = [
                'role' => 'seller',
                'description' => $allproductname,
                'currency' => $this->sanitizeTextString($_SESSION['charge']['currency']),
                'price' => (int)$this->sanitizeTextInt($_SESSION['charge']['price']),
                'charge' => (int)$this->sanitizeTextInt($_SESSION['charge']['charge']),
                'charge_calculator_version' => (int)$this->sanitizeTextInt($_SESSION['charge']['charge_calculator_version'])
            ];
        }

        $seller_id = $GLOBALS['seller_id'];
        $response = $this->post_request($GLOBALS['model'] . 'me/single_use_listings/create', $seller_id, $data);

        if (!is_wp_error($response)) {
            $body = json_decode($response['body'], true);
            $_SESSION['listing'] = $body;
        } else {
            wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
        }
        $data = [
            'buyer_id' => $this->sanitizeTextString($_SESSION['buyer_id'])
        ];
        $endpoint = $GLOBALS['model'] . 'single_use_listings/' . $this->sanitizeTextString($_SESSION['listing']['id']) . '/create_transaction_with_guest_buyer';
        $response = $this->post_request($endpoint, $_SESSION['buyer_id'], '');
        if (!is_wp_error($response)) {
            $body = json_decode($response['body'], true);
            $_SESSION['transaction'] = $body;
            if ($order->meta_exists('trustap_transaction_ID' && $order->get_status !== 'payment')) {
                return;
            } else {
                $order->update_meta_data('trustap_transaction_ID', (int)$this->sanitizeTextInt($_SESSION['transaction']['id']));
            }
            $order->update_meta_data('model', $GLOBALS['model']);
            $endpoint = 'transactions/' . (int)$this->sanitizeTextInt($_SESSION['transaction']['id']) . '/accept_listing_transaction';
            $response = $this->post_request($endpoint, $seller_id, '');
            $orderID = $order->id;

            $order->save();

            //Set up the token here then pass it via state.
            $action_token = md5(uniqid(mt_rand(), true));
            $_SESSION['token'] = $action_token;

            $action_url = $GLOBALS['action_url'];

            if ($GLOBALS['model'] === 'p2p/') {
                $state = 'token=' . $action_token . ':tx_type=p2p:order_id=' . $orderID;
                $state = base64_encode($state);

                return array(
                    'result' => 'success',
                    'redirect' => 
                        $action_url .
                        'f2f/transactions/' .
                        (int)$this->sanitizeTextInt($_SESSION['transaction']['id']) .
                        '/pay_deposit?redirect_uri=' .
                        get_home_url() .
                        '/wc-api/trustap_webhook&state=' .
                        $state
                );
            } else {
                $state = 'token=' . $action_token . ':tx_type=online:order_id=' . $orderID;
                $state = base64_encode($state);
                return array(
                    'result' => 'success',
                    'redirect' => 
                        $action_url .
                        'online/transactions/' .
                        (int)$this->sanitizeTextInt($_SESSION['transaction']['id']) .
                        '/guest_pay?redirect_uri=' .
                        get_home_url() .
                        '/wc-api/trustap_webhook&state=' .
                        $state
                );
            }
        } else {
            wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
        }
    }

    /*
     * In case you need a webhook, like PayPal IPN etc
     */
    public function webhook_handler()
    {
        if (isset($_GET['code']) && $_GET['code'] === 'cancelled') {
            return wp_redirect(wc_get_checkout_url());
        }
        // Handle canceling order.
        // We need both POST method check and a redirect.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $request_body    = file_get_contents('php://input');
            $request_headers = array_change_key_case($this->get_request_headers(), CASE_UPPER);
            if (empty($request_headers)) {
                exit();
            }
            if (empty($request_body)) {
                exit();
            }
            $body_webhook = json_decode($request_body);
            if (strpos($body_webhook->code, 'p2p') !== false) {
                return $this->p2p_webhook();
            } else {
                return $this->online_webhook();
            }
        } else {
            // This is for redirect.
            if (isset($_GET['trustap_status']) && isset($_GET['code']) && isset($_GET['state'])) {
                $state = $this->sanitizeTextString($_GET['state']);
                // TODO: Validate the token here.
                $state = base64_decode($state);
                $state = explode(':', $state);
                $type = explode('=', $state[1]);
                if ($_GET['trustap_status'] === 'ok' && ($_GET['code'] === 'processing' || $_GET['code'] === 'paid')) {
                    if (isset($_GET['tx_id'])) {
                        if ($type[1] === "p2p") {
                                return $this->p2p_webhook();
                        } else {
                            $this->online_webhook();
                        }
                    }
                }
            }
        }
    }

    public function p2p_webhook()
    {
        $this->handle_p2p_webhook();
    }

    public function handle_p2p_webhook()
    {
        // Validation through redirect
        if (isset($_GET['trustap_status']) && isset($_GET['code'])) {
            if ($_GET['code'] === 'cancelled') {
                return wp_redirect(wc_get_checkout_url());
            }

            if ($_GET['trustap_status'] !== 'ok' || ($_GET['code'] !== 'processing' && $_GET['code'] !== 'paid')) {
                // TODO Handle.
                return;
            }

            if (!isset($_GET['tx_id'])) {
                wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
                return;
            }

            $transaction_id = (int)$this->sanitizeTextString($_GET['tx_id']);
            $response = $this->get_request('p2p/transactions/' . $transaction_id, '');
            if (is_wp_error($response)) {
                wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
                return;
            }

            $body = json_decode($response['body'], true);
            if (!$body['deposit_paid']) {
                wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
                return;
            }

            global $woocommerce;
            $order_id = $this->get_order_by_transaction_id($transaction_id);
            $order = wc_get_order($order_id);
            $order->payment_complete();
            $woocommerce->cart->empty_cart();
            $response = $this->post_request('p2p/transactions/' . $transaction_id . '/accept_deposit', $GLOBALS['seller_id'], '');
            if (is_wp_error($response)) {
                $order->add_order_note(__('Accept deposit manually.', 'trustap-payment-gateway'), false);
                return wp_redirect($this->get_return_url($order));
            }

            $response = $this->post_request('p2p/transactions/' . $transaction_id . '/confirm_handover', $GLOBALS['seller_id'], '');
            if (is_wp_error($response)) {
                $order->add_order_note(__('Confirm handover manually.', 'trustap-payment-gateway'), false);
                return wp_redirect($this->get_return_url($order));
            }

            return wp_redirect($this->get_return_url($order));
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $request_body    = file_get_contents('php://input');
            $request_headers = array_change_key_case($this->get_request_headers(), CASE_UPPER);

            if (empty($request_headers) || empty($request_body)) {
                // TODO Handle.
                exit();
            }

            if ($this->username !== $_SERVER['PHP_AUTH_USER'] || $this->password !== $_SERVER['PHP_AUTH_PW']) {
                // TODO Handle.
                return;
            }

            $body_webhook = json_decode($request_body);
            // Handling fund release.
            if ($body_webhook->code === "p2p_tx.funds_released") {
                $transaction_id = (int)$this->sanitizeTextInt($body_webhook->target_id);
                $response = $this->get_request('p2p/transactions/' . $transaction_id, '');
                if (is_wp_error($response)) {
                    // TODO Handle.
                    return;
                }

                $body = json_decode($response['body'], true);
                if ($body['released_to_seller'] === false) {
                    global $woocommerce;
                    $order_id = $this->get_order_by_transaction_id($transaction_id);
                    $order = wc_get_order($order_id);
                    $order->update_status('refunded');
                } elseif ($body_webhook->code === "p2p_tx.deposit_paid") {
                    $transaction_id = (int)$this->sanitizeTextInt($body_webhook->target_id);
                    $response = $this->get_request('p2p/transactions/' . $transaction_id, '');
                    if (is_wp_error($response)) {
                        wc_add_notice('Please try again.', 'error');
                        return;
                    }

                    $body = json_decode($response['body'], true);
                    if ($body['deposit_paid']) {
                        global $woocommerce;
                        $order_id = $this->get_order_by_transaction_id($transaction_id);
                        $order = wc_get_order($order_id);
                        $order->payment_complete();
                        $response = $this->post_request('p2p/transactions/' . $transaction_id . '/accept_deposit', $GLOBALS['seller_id'], '');
                        if (is_wp_error($response)) {
                            $order->add_order_note('Accept deposit manually.', false);
                            return;
                        }

                        $response =  $this->post_request('p2p/transactions/' . $transaction_id . '/confirm_handover', $GLOBALS['seller_id'], '');
                        if (is_wp_error($response)) {
                            $order->add_order_note('Confirm handover manually.', false);
                            return;
                        }

                        $order->add_order_note('Paid and confirmed', true);
                        /* Success */
                        update_option('webhook_debug', $_POST);
                        status_header(200);
                    } else {
                        wc_add_notice('Please try again.', 'error');
                    }
                }
            }
        }
    }

    public function online_webhook()
    {
        $this->handle_online_webhook();
    }

    public function handle_online_webhook()
    {
        // Validation through redirect
        if (isset($_GET['trustap_status']) && isset($_GET['code'])) {
            if ($_GET['code'] === 'cancelled') {
                return wp_redirect(wc_get_checkout_url());
            }

            if ($_GET['trustap_status'] !== 'ok' || ($_GET['code'] !== 'processing' && $_GET['code'] !== 'paid')) {
                // TODO Handle.
                return;
            }

            if (!isset($_GET['tx_id'])) {
                wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
                return;
            }

            $transaction_id = (int)$this->sanitizeTextString($_GET['tx_id']);
            $response = $this->get_request('transactions/' . $transaction_id, '');
            if (is_wp_error($response)) {
                wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
                return;
            }

            $body = json_decode($response['body'], true);
            if (!$body['paid']) {
                wc_add_notice(__('Please try again.', 'trustap-payment-gateway'), 'error');
                return;
            }

            global $woocommerce;
            $order_id = $this->get_order_by_transaction_id($transaction_id);
            $order = wc_get_order($order_id);
            $order->payment_complete();
            $woocommerce->cart->empty_cart();
            return wp_redirect($this->get_return_url($order));
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Validation through api
            $request_body    = file_get_contents('php://input');
            $request_headers = array_change_key_case($this->get_request_headers(), CASE_UPPER);
            if (empty($request_headers) || empty($request_body)) {
                exit();
            }

            if ($this->username !== $_SERVER['PHP_AUTH_USER'] || $this->password !== $_SERVER['PHP_AUTH_PW']) {
                // TODO Handle.
                return;
            }

            $body_webhook = json_decode($request_body);

            if ($body_webhook->code === "basic_tx.funds_released") {
                $transaction_id = (int)$this->sanitizeTextInt($body_webhook->target_id);
                $response = $this->get_request('transactions/' . $transaction_id, '');
                if (is_wp_error($response)) {
                    // TODO Handle.
                    return;
                }

                $body = json_decode($response['body'], true);
                if ($body['released_to_seller'] ) {
                    // TODO Handle.
                    return;
                }

                global $woocommerce;
                $order_id = $this->get_order_by_transaction_id($transaction_id);
                $order = wc_get_order($order_id);
                $order->update_status('refunded');
            } elseif ($body_webhook->code === "basic_tx.paid") {
                $transaction_id = (int)$this->sanitizeTextInt($body_webhook->target_id);
                $response = $this->get_request('transactions/' . $transaction_id, '');

                if (is_wp_error($response)) {
                    // TODO Handle.
                    return;
                }

                $body = json_decode($response['body'], true);
                if (!$body['paid']) {
                    wc_add_notice('Please try again.', 'error');
                    return;
                }

                global $woocommerce;
                $order_id = $this->get_order_by_transaction_id($transaction_id);
                $order = wc_get_order($order_id);
                $order->payment_complete();
            } elseif ($body_webhook->code === "basic_tx.delivered") {
                $transaction_id = (int)$this->sanitizeTextInt($body_webhook->target_id);
                $response = $this->get_request('transactions/' . $transaction_id, '');
                if (is_wp_error($response)) {
                    // TODO Handle.
                    return;
                }

                $body = json_decode($response['body'], true);
                if (!$body['delivered']) {
                    wc_add_notice('Please try again.', 'error');
                    return;
                }

                global $woocommerce;
                $order_id = $this->get_order_by_transaction_id($transaction_id);
                $order = wc_get_order($order_id);
                $order->update_status('completed');
            } else {
                wc_add_notice('Please try again.', 'error');
            }
        }
        update_option('webhook_debug', $_POST);
        status_header(200);
    }

    public function get_request($endpoint, $data)
    {
        $args = array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Basic ' . base64_encode($this->api_key . ':' . '')
            )
        );
        $url = $GLOBALS['trustap_api_url'] . $endpoint . '?';
        if ($data) {
            $data_length = count($data);
            $i = 0;
            foreach ($data as $key => $value) {
                $i++;
                $url .= $key . '=' . $value;
                if ($i != $data_length) {
                    $url .=  '&';
                }
            }
        }
        $result = wp_remote_get($url, $args);
        return $result;
    }

    public function post_request($endpoint, $user_id, $data)
    {
        $url = $GLOBALS['trustap_api_url'] . $endpoint;
        $args = array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Basic ' . base64_encode($this->api_key . ':' . ''),
                'Trustap-User' => $user_id
            ),
            'body' => json_encode($data)
        );
        $result = wp_remote_post($url, $args);
        return $result;
    }

    public function consoleLogMe($output)
    {
        $js_code = 'console.log(' . json_encode($output, JSON_HEX_TAG) .  ');';
        return '<script>' . $js_code . '</script>';
    }

    public static function get_order_by_transaction_id($transaction_id)
    {
        global $wpdb;

        $order_id = $wpdb->get_var(
            $wpdb->prepare(
                "
                    SELECT DISTINCT ID FROM
                    $wpdb->posts as posts
                    LEFT JOIN $wpdb->postmeta as meta
                        ON posts.ID = meta.post_id
                        WHERE meta.meta_value = %s
                        AND meta.meta_key = %s
                ",
                $transaction_id,
                'trustap_transaction_ID'
                )
            );

        if (empty($order_id)) {
            return false;
        }

        return wc_get_order($order_id);
    }
    public function get_request_headers()
    {
        if (function_exists('getallheaders')) {
            return getallheaders();
        }

        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if ('HTTP_' === substr($name, 0, 5)) {
                $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
            }
        }

        return $headers;
    }

    // TODO: Move this to helper file and separate concerns
    public function sanitizeTextString($value) {
        return is_string($value) ? sanitize_textarea_field($value) : exit;
    }
    public function sanitizeTextInt($value) {
        return is_int($value) ? sanitize_textarea_field($value) : exit;
    }
    public function validateAndSanitizeEmail($value) {
        return is_email($value) ? sanitize_email($value) : exit;
    }
}