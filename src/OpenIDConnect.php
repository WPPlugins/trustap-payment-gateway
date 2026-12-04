<?php

namespace Trustap\PaymentGateway;

use Exception;
use Jumbojett\OpenIDConnectClient;
use Trustap\PaymentGateway\Core\LinkedAccount;
use Trustap\PaymentGateway\Enumerators\Uri as UriEnumerator;
use Trustap\PaymentGateway\Helper\Validator;

class OpenIDConnect
{
    /**
     * @var string
     */
    private $environment;

    public function __construct($environment)
    {
        $this->setEnvironment($environment);
    }

    public function logIn($grants): void
    {
        $provider_url  = $this->getProviderUrl();
        $environment   = $this->getEnvironment();
        $client_id     = get_option("trustap_{$environment}_client_id");
        $client_secret = get_option("trustap_{$environment}_client_secret");
        $redirect_url  = $environment === "test" ?
            UriEnumerator::OIDC_TEST_LOGIN() :
            UriEnumerator::OIDC_LIVE_LOGIN();

        $oidc = new OidcClient($provider_url, $client_id, $client_secret);
        $oidc->setEnvironment($environment);
        $oidc->providerConfigParam(
            array(
                'token_endpoint' => $provider_url . '/protocol/openid-connect/token'
            )
        );
        $oidc->addScope($grants);
        $oidc->setRedirectURL($redirect_url);
        $oidc->authenticate();

        $user = $oidc->getVerifiedClaims();

        update_option(
            "trustap_{$environment}_user_id",
            Validator::sanitize_string($user->sub)
        );
        update_option(
            "trustap_{$environment}_email",
            Validator::email_address($user->email)
        );
        update_option(
            "trustap_{$environment}_id_token",
            Validator::sanitize_string($oidc->getIdToken())
        );
        LinkedAccount::mark_confirmed($environment);
    }

    /**
     * Whether the provider is redirecting back after a login.
     *
     * Reads the same parameters as the OIDC library: without them
     * `authenticate()` starts a new login.
     */
    public static function isCallback(): bool
    {
        return isset($_REQUEST['code']) || isset($_REQUEST['error']);
    }

    /**
     * Whether the callback belongs to a login that was started on this site.
     * A login can be claimed once.
     */
    public function claimLogin(): bool
    {
        $state = isset($_REQUEST['state']) ? $_REQUEST['state'] : null;

        return OidcClient::claimPendingLogin($state, $this->getEnvironment());
    }

    public function logOut($environment): void
    {
        $provider_url  = get_option("trustap_{$environment}_provider_url");
        $client_id     = get_option("trustap_{$environment}_client_id");
        $client_secret = get_option("trustap_{$environment}_client_secret");
        $id_token      = get_option("trustap_{$environment}_id_token");

        delete_option("trustap_{$environment}_provider_url");
        delete_option("trustap_{$environment}_user_id");
        delete_option("trustap_{$environment}_client_id");
        delete_option("trustap_{$environment}_client_secret");
        delete_option("trustap_{$environment}_email");
        delete_option("trustap_{$environment}_id_token");
        LinkedAccount::unmark_confirmed($environment);

        $settings_uri =
            admin_url() .
            UriEnumerator::PAYMENT_GATEWAY_SETTINGS .
            '&successful_logout=true';

        // Make sure to redirect if session ended
        try {
            $oidc = new OpenIDConnectClient(
                $provider_url,
                $client_id,
                $client_secret
            );
            $oidc->signOut($id_token, $settings_uri);
        } catch (Exception $e) {
            if (wp_redirect($settings_uri)) {
                exit;
            }
        }
    }

    private function setEnvironment($environment)
    {
        $this->environment = $environment;
    }

    private function getEnvironment()
    {
        return $this->environment;
    }

    private function getProviderUrl(): string
    {
        $environment = $this->getEnvironment();
        return $environment === 'test' ?
            UriEnumerator::SSO_PROVIDER_TEST :
            UriEnumerator::SSO_PROVIDER_LIVE;
    }
}
