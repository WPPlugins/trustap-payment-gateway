<?php

namespace Trustap\PaymentGateway\Controller;

use Trustap\PaymentGateway\Controller\AbstractController;
use Trustap\PaymentGateway\Helper\Validator;

class Heartbeat extends AbstractController
{
    /**
     * @var string
     */
    public $namespace;

    /**
     * @var string
     */
    public $plugin_version;

    /**
     * @var Gateway
     */
    protected $gateway;

    public function __construct($namespace, $plugin_version, $gateway)
    {
        parent::__construct($namespace);

        $this->plugin_version = $plugin_version;
        $this->gateway = $gateway;
    }
    public function register_routes()
    {
        register_rest_route($this->namespace, '/heartbeat', array(
            'methods' => 'GET',
            'callback'  => array($this, 'heartbeat'),
            'permission_callback' => '__return_true'
        ));
    }

    public function heartbeat()
    {
        global $wp_version;
        $params = [
            'version' => Validator::sanitize_string($this->plugin_version),
            'server' => Validator::sanitize_url($_SERVER['SERVER_NAME']),
            'php' => Validator::sanitize_string(phpversion()),
            'wordpress' => Validator::sanitize_string($wp_version),
            'woocommerce' => Validator::sanitize_string(get_option('woocommerce_version'))
        ];
        $confirm_handover = $this->gateway->get_option('confirm_handover');
        $params['confirm_handover_type'] = Validator::sanitize_string($confirm_handover);
        if ($confirm_handover === 'semi-automatically') {
            $params['confirm_handover_period_hours'] = Validator::sanitize_string($this->gateway->get_option('confirm_handover_period', 'n/a'));
        }
        wp_send_json($params, 200);
    }
}
