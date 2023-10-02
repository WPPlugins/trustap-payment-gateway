<?php

namespace Trustap\PaymentGateway\Controller;

use Trustap\PaymentGateway\OpenIDConnect;
use Trustap\PaymentGateway\Enumerators\Uri as UriEnumerator;
use Trustap\PaymentGateway\Controller\AbstractController;
use WP_Error;

class Settings extends AbstractController
{
    public function register_routes()
    {
        register_rest_route($this->namespace, '/oidc-login', array(
            'methods' => 'GET, POST',
            'callback'  => array($this, 'oidcAuthenticate'),
            'permission_callback' => '__return_true'
        ));

        register_rest_route($this->namespace, '/oidc-logout', array(
            'methods' => 'GET',
            'callback' => array($this, 'oidcLogout'),
            'permission_callback' => '__return_true'
        ));

        register_rest_route($this->namespace, '/save-tracking-details', array(
            'methods' => 'POST',
            'callback' => array($this, 'saveTrackingDetails'),
            'permission_callback' => '__return_true'
        ));
    }

    /**
     * Handles OIDC Authentication
     *
     * @param WP_REST_Request $request Current request.
     */
    public function oidcAuthenticate($request)
    {
        // Decode base 64 and save to database
        if (
            $request->get_param('trustap_credentials') &&
            $request->get_param('environment')
        ) {
            $credentials = $request->get_param('trustap_credentials');
            $credentials = is_string($credentials) ? json_decode(base64_decode(sanitize_textarea_field($credentials))) : exit;

            $environment = $request->get_param('environment');
            $environment = is_string($environment) ? sanitize_textarea_field($environment) : exit;

            $this->saveCredentials($credentials, $environment);
            $_SESSION['login_status'] = [
                'environment' => $environment
            ];
            wp_send_json(['data' => 'success'], 200);
            return;
        }

        // OIDC Flow
        $environment = is_string($_SESSION['login_status']['environment']) ? sanitize_textarea_field($_SESSION['login_status']['environment']) : exit;
        $oidc = new OpenIDConnect($environment);
        $oidc->logIn("basic_ls:offline_create p2p_ls:offline_create basic_ls:offline_accept_listing basic_tx:offline_track p2p_tx:offline_accept_deposit p2p_tx:offline_confirm_handover");
        $settings_uri =
            admin_url() .
            UriEnumerator::PAYMENT_GATEWAY_SETTINGS;

        if (wp_redirect($settings_uri)) {
            exit;
        }
    }

    /**
     * Handles OIDC Logout
     *
     * @param WP_REST_Request $request Current request.
     */
    public static function oidcLogout($request)
    {
        if (!current_user_can('administrator')) {
            throw new \Exception(__(
                'Only an administrator can do this action',
                'trustap-payment-gateway'
            ));
        }

        $environment = $request->get_param('environment');
        $environment = is_string($environment) ? sanitize_textarea_field($environment) : exit;
        
        $oidc = new OpenIDConnect($environment);
        $oidc->logOut($environment);
    }

    public function saveTrackingDetails($request)
    {
        $carrier = $request->get_param('carrier');
        $carrier = is_string($carrier) ? sanitize_textarea_field($carrier) : exit;

        $tracking_code = $request->get_param('trackingCode');
        $tracking_code = is_string($tracking_code) ? sanitize_textarea_field($tracking_code) : exit;

        if ($carrier === "other") {
            $carrier = sanitize_textarea_field(
                $request->get_param('otherCarrier')
            );
        }

        $data = [
            'tracking_code' => $tracking_code,
            'carrier' => $carrier
        ];

        $order_id = $request->get_param('orderId');
        $order_id = is_string($order_id) ? sanitize_textarea_field($order_id) : exit;

        $order = wc_get_order($order_id);
        $transaction_id = $order->get_meta('trustap_transaction_ID');

        $response = $this->post_request(
            "transactions/{$transaction_id}/track",
            $GLOBALS['seller_id'],
            $data
        );
        if (!is_wp_error($response)) {
            $order->update_status('shipped');
            wp_send_json($response, 200);
        }
    }

    public static function saveCredentials($credentials, $environment)
    {
        $provider_url = $environment === 'test' ?
            UriEnumerator::SSO_PROVIDER_TEST :
            UriEnumerator::SSO_PROVIDER_LIVE;
        update_option("trustap_{$environment}_username", $credentials->Username);
        update_option("trustap_{$environment}_password", $credentials->Password);
        update_option("trustap_{$environment}_api_key", $credentials->apiKey);
        update_option("trustap_{$environment}_client_id", $credentials->clientID);
        update_option("trustap_{$environment}_client_secret", $credentials->clientSecret);
        update_option("trustap_{$environment}_provider_url", $provider_url);
    }
}
