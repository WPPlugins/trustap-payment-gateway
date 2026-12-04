<?php

namespace Trustap\PaymentGateway;

use Jumbojett\OpenIDConnectClient;

/**
 * OIDC client that records every login it starts.
 *
 * Only an administrator can start a login, so a callback is accepted only
 * when its state belongs to a login recorded here. A state works once and
 * expires with its transient.
 */
class OidcClient extends OpenIDConnectClient
{
    const PENDING_LOGIN_LIFETIME = 1800;

    /**
     * @var string
     */
    private $environment;

    public function setEnvironment($environment)
    {
        $this->environment = $environment;
    }

    protected function setState($state)
    {
        set_transient(
            self::pendingLoginKey($state),
            $this->environment,
            self::PENDING_LOGIN_LIFETIME
        );

        return parent::setState($state);
    }

    /**
     * Uses up the pending login for the given state.
     *
     * @return bool Whether the state belongs to a login started for the environment.
     */
    public static function claimPendingLogin($state, $environment)
    {
        if (!is_string($state) || $state === '') {
            return false;
        }

        $key = self::pendingLoginKey($state);
        $pending_environment = get_transient($key);
        delete_transient($key);

        return $pending_environment === $environment;
    }

    private static function pendingLoginKey($state)
    {
        return 'trustap_oidc_login_' . hash('sha256', $state);
    }
}
