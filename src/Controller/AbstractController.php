<?php

namespace Trustap\PaymentGateway\Controller;

use Trustap\PaymentGateway\Enumerators\Uri as UriEnumerator;

class AbstractController
{
    /**
     * @var string
     */
    public $namespace;

    public function __construct($namespace)
    {
        $this->namespace = $namespace;
        $this->trustap_api_url = UriEnumerator::API_URL();

        // Get instance of Trustap Payment Gateway to have access to settings
        $trustap_gateway = WC()->payment_gateways->payment_gateways()['trustap'];
        $testmode = $trustap_gateway->testmode;
        $this->api_key = $testmode ?
            $trustap_gateway->settings['test_api_key'] :
            $trustap_gateway->settings['api_key'];
    }

    public function get_request($endpoint, $data)
    {
        $args = array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Basic ' . base64_encode($this->api_key . ':' . '')
            )
        );
        $url = $this->trustap_api_url . $endpoint . '?';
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
        $url = $this->trustap_api_url . $endpoint;
        $args = array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Basic ' . base64_encode($this->api_key . ':' . ''),
                'Trustap-User' => $user_id
            ),
            'body' => json_encode($data)
        );
        error_log(print_r($url, true));
        $result = wp_remote_post($url, $args);
        return $result;
    }
}
