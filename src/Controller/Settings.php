<?php

namespace Trustap\PaymentGateway\Controller;

use Exception;
use WP_Error;
use Trustap\PaymentGateway\OpenIDConnect;
use Trustap\PaymentGateway\Enumerators\Uri as UriEnumerator;
use Trustap\PaymentGateway\Controller\AbstractController;
use Trustap\PaymentGateway\Helper\Validator;

class Settings extends AbstractController
{
    public function register_routes()
    {
        register_rest_route($this->namespace, '/oidc-test-login', array(
            array(
                'methods' => 'POST',
                'callback' => array($this, 'saveTestCredentials'),
                'permission_callback' => array($this, 'check_administrator'),
            ),
            array(
                'methods' => 'GET',
                'callback' => array($this, 'oidcAuthenticateTest'),
                'permission_callback' => array($this, 'check_oidc_login'),
            ),
        ));

        register_rest_route($this->namespace, '/oidc-live-login', array(
            array(
                'methods' => 'POST',
                'callback' => array($this, 'saveLiveCredentials'),
                'permission_callback' => array($this, 'check_administrator'),
            ),
            array(
                'methods' => 'GET',
                'callback' => array($this, 'oidcAuthenticateLive'),
                'permission_callback' => array($this, 'check_oidc_login'),
            ),
        ));

        register_rest_route($this->namespace, '/oidc-logout', array(
            'methods' => 'GET',
            'callback' => array($this, 'oidcLogout'),
            'permission_callback' => array($this, 'check_administrator'),
        ));
    }

    public function check_administrator()
    {
        return current_user_can('administrator');
    }

    /**
     * Only an administrator can start a login. The provider's redirect back
     * arrives without a REST nonce, so the callback stays public and is
     * checked against the logins started here in `handleOidcFlow()`.
     */
    public function check_oidc_login()
    {
        return OpenIDConnect::isCallback() || $this->check_administrator();
    }

    /**
     * Saves the Trustap test key before the login is started.
     *
     * @param WP_REST_Request $request Current request.
     */
    public function saveTestCredentials($request)
    {
        return $this->decodeAndSaveCredentials(
            $request->get_param('trustap_credentials'),
            'test'
        );
    }

    /**
     * Saves the Trustap live key before the login is started.
     *
     * @param WP_REST_Request $request Current request.
     */
    public function saveLiveCredentials($request)
    {
        return $this->decodeAndSaveCredentials(
            $request->get_param('trustap_credentials'),
            'live'
        );
    }

    /**
     * Starts an OIDC authentication, or completes it when the provider
     * redirects back.
     *
     * @param WP_REST_Request $request Current request.
     */
    public function oidcAuthenticateTest($request)
    {
        return $this->handleOidcFlow('test');
    }

    /**
     * Starts an OIDC authentication, or completes it when the provider
     * redirects back.
     *
     * @param WP_REST_Request $request Current request.
     */
    public function oidcAuthenticateLive($request)
    {
        return $this->handleOidcFlow('live');
    }

    public function decodeAndSaveCredentials($base64_credentials, $environment)
    {
        $credentials = is_string($base64_credentials) ?
            json_decode(base64_decode(sanitize_textarea_field($base64_credentials))) :
            null;

        if (!self::areValidCredentials($credentials)) {
            return new WP_Error(
                'trustap_invalid_credentials',
                __('The Trustap key is not valid.', 'trustap-payment-gateway'),
                array('status' => 400)
            );
        }

        self::saveCredentials($credentials, $environment);

        return rest_ensure_response(array('data' => 'success'));
    }

    public function handleOidcFlow($environment)
    {
        $oidc = new OpenIDConnect($environment);

        if (OpenIDConnect::isCallback() && !$oidc->claimLogin()) {
            return new WP_Error(
                'trustap_oidc_invalid_state',
                __(
                    'This login was not started from the Trustap settings or it has expired.',
                    'trustap-payment-gateway'
                ),
                array('status' => 403)
            );
        }

        try {
            $oidc->logIn("basic_tx:offline_create_join basic_tx:offline_track p2p_tx:offline_create_join p2p_tx:offline_accept_deposit p2p_tx:offline_confirm_handover");
        } catch (Exception $e) {
            return new WP_Error(
                'trustap_oidc_login_failed',
                __(
                    'The Trustap login failed. Please try again from the Trustap settings.',
                    'trustap-payment-gateway'
                ),
                array('status' => 400)
            );
        }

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
        $environment = $request->get_param('environment');
        $environment = Validator::sanitize_string($environment);

        $oidc = new OpenIDConnect($environment);
        $oidc->logOut($environment);
    }

    private static function areValidCredentials($credentials)
    {
        if (!is_object($credentials)) {
            return false;
        }

        $fields = array('Username', 'Password', 'apiKey', 'clientID', 'clientSecret');
        foreach ($fields as $field) {
            if (!isset($credentials->$field) || !is_string($credentials->$field)) {
                return false;
            }
        }

        return true;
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
