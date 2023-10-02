<?php

namespace Trustap\PaymentGateway\Core;

use Exception;
use Trustap\PaymentGateway\Helper\Validator;

class Service
{
    public function __construct($wc_payment_gateway, $controller)
    {
        $this->wc_payment_gateway = $wc_payment_gateway;
        $this->controller = $controller;
        $this->seller_id = $controller->seller_id;

        $mode = $GLOBALS['testmode'] ? 'test' : 'live';
        $this->username = get_option("trustap_{$mode}_username");
        $this->password = get_option("trustap_{$mode}_password");

        add_action(
            'woocommerce_api_trustap_webhook',
            array($this, 'webhook_handler')
        );
    }

    public function webhook_handler()
    {
        $this->handle_cancle_on_actions_page();
        $this->handle_incoming_post_requests();
        $this->handle_incoming_get_requests();
    }

    private function handle_cancle_on_actions_page()
    {
        if (isset($_GET['code']) && $_GET['code'] === 'cancelled') {
            return wp_redirect(wc_get_checkout_url());
        }
    }

    private function handle_incoming_post_requests()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $request_body = file_get_contents('php://input');
            $request_headers = array_change_key_case(
                $this->controller->get_request_headers(),
                CASE_UPPER
            );
            if (empty($request_headers) || empty($request_body)) {
                wc_add_notice(
                    __('Please try again.', 'trustap-payment-gateway'),
                    'error'
                );
                exit();
            }

            $body_webhook = json_decode($request_body);

            if (strpos($body_webhook->code, 'p2p') !== false) {
                return $this->p2p_webhook();
            } else {
                return $this->online_webhook();
            }
        }
    }

    private function handle_incoming_get_requests()
    {
        if (
            isset($_GET['trustap_status']) &&
            isset($_GET['code']) &&
            isset($_GET['state'])
        ) {
            $state = Validator::sanitize_string($_GET['state']);
            $state = base64_decode($state);
            $state = explode(':', $state);
            $type = explode('=', $state[1]);
            if (
                $_GET['trustap_status'] !== 'ok' ||
                ($_GET['code'] !== 'processing' && $_GET['code'] !== 'paid')
            ) {
                exit();
            }
            if (!isset($_GET['tx_id'])) {
                exit();
            }
            if ($type[1] === "p2p") {
                return $this->p2p_webhook();
            } else {
                $this->online_webhook();
            }
        }
    }

    private function preformat_incoming_post_request()
    {
        $request_body = file_get_contents('php://input');

        if (
            $this->username !== $_SERVER['PHP_AUTH_USER'] ||
            $this->password !== $_SERVER['PHP_AUTH_PW']
        ) {
            wc_add_notice(
                __('Please try again.', 'trustap-payment-gateway'),
                'error'
            );
            return;
        }

        return json_decode($request_body);
    }

    private function get_transaction($type, $transaction_id)
    {
        $prefix = '';
        if ($type === 'p2p') {
            $prefix = 'p2p';
        }

        try {
            $response = $this->controller->get_request(
                "{$prefix}/transactions/{$transaction_id}",
                ''
            );
        } catch (Exception $error) {
            wc_add_notice($error);
            return false;
        }

        $body = json_decode($response['body'], true);
        return $body;
    }

    private function is_deposit_paid($transaction_id)
    {
        $transaction = $this->get_transaction('p2p', $transaction_id);
        if (!$transaction['deposit_paid']) {
            wc_add_notice(
                __('Please try again.', 'trustap-payment-gateway'),
                'error'
            );
            return false;
        }
        return true;
    }

    private function delivery_handler()
    {
        $body_webhook = $this->preformat_incoming_post_request();
        if ($body_webhook->code === "basic_tx.delivered") {
            $transaction_id = Validator::sanitize_string(
                $body_webhook->target_id
            );

            try {
                $response = $this->controller->get_request(
                    "transactions/{$transaction_id}",
                    ''
                );
            } catch (Exception $error) {
                wc_add_notice($error);
            }

            $body = json_decode($response['body'], true);
            if (!$body['delivered']) {
                wc_add_notice(
                    __('Please try again.', 'trustap-payment-gateway'),
                    'error'
                );
                return;
            }

            $order_id = $this->get_order_by_transaction_id($transaction_id);
            $order = wc_get_order($order_id);
            $order->update_status('completed');
        }
    }

    private function accept_deposit($transaction_id, $order)
    {
        try {
            $this->controller->post_request(
                "p2p/transactions/{$transaction_id}/accept_deposit",
                $this->seller_id,
                ''
            );
        } catch (Exception $exception) {
            $order->add_order_note(
                __('Accept deposit manually.', 'trustap-payment-gateway'),
                false
            );
            return wp_redirect($this->wc_payment_gateway->get_return_url($order));
        }
    }

    private function handle_handover_confirmation($transaction_id, $order)
    {
        if ($this->wc_payment_gateway->confirm_handover === 'manually') {
            $order->update_status('handoverpending');
        } else {
            $this->confirm_handover($transaction_id, $order);
        }
    }

    public function confirm_handover($transaction_id, $order)
    {
        try {
            $this->controller->post_request(
                "p2p/transactions/{$transaction_id}/confirm_handover",
                $this->seller_id,
                ''
            );
        } catch (Exception $exception) {
            $order->add_order_note(
                __('Confirm handover manually.', 'trustap-payment-gateway'),
                false
            );
            return wp_redirect($this->wc_payment_gateway->get_return_url($order));
        }
    }

    private function handle_refund($tx_type)
    {
        $body_webhook = $this->preformat_incoming_post_request();
        if (
            $body_webhook->code === "p2p_tx.funds_refunded" ||
            $body_webhook->code === "basic_tx.deposit_refunded"
        ) {
            $transaction_id = Validator::sanitize_string(
                $body_webhook->target_id
            );

            $body = $this->get_transaction($tx_type, $transaction_id);
            if ($body['released_to_seller']) {
                return;
            }

            $order_id = $this->get_order_by_transaction_id($transaction_id);
            $order = wc_get_order($order_id);
            $order->update_status('refunded');
        }
    }

    private function cancel_order($transaction_id)
    {
        global $woocommerce;
        $order_id = $this->get_order_by_transaction_id($transaction_id);
        $order = wc_get_order($order_id);
        $order->update_status('cancelled');
    }

    private function is_paid($transaction_id)
    {
        $transaction = $this->get_transaction('online', $transaction_id);

        if (!$transaction['paid']) {
            wc_add_notice(
                __('Please try again.', 'trustap-payment-gateway'),
                'error'
            );
            return false;
        }

        return true;
    }

    public function p2p_webhook()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $transaction_id = (int) Validator::sanitize_string($_GET['tx_id']);
            if (!$this->is_deposit_paid($transaction_id)) {
                exit();
            }

            global $woocommerce;
            $order_id = $this->get_order_by_transaction_id($transaction_id);
            $order = wc_get_order($order_id);
            $order->payment_complete();
            $order->add_order_note(
                __('Paid and confirmed', 'trustap-payment-gateway'),
                true
            );
            $woocommerce->cart->empty_cart();
            $this->accept_deposit($transaction_id, $order);
            $this->handle_handover_confirmation($transaction_id, $order);

            return wp_redirect($this->wc_payment_gateway->get_return_url($order));
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

            $body_webhook = $this->preformat_incoming_post_request();

            $this->handle_refund('p2p');

            if (
                $body_webhook->code !== "p2p_tx.deposit_paid" &&
                $body_webhook->code !== "p2p_tx.cancelled" &&
                $body_webhook->code !== "p2p_tx.buyer_handover_confirmed" &&
                $body_webhook->code !== "p2p_tx.seller_handover_confirmed"
            ) {
                wc_add_notice(
                    __('Please try again.', 'trustap-payment-gateway'),
                    'error'
                );
                exit();
            }

            $transaction_id = Validator::sanitize_string(
                $body_webhook->target_id
            );

            if ($body_webhook->code === "p2p_tx.cancelled") {
                $this->cancel_order($transaction_id);
                exit();
            }

            if (!$this->is_deposit_paid($transaction_id)) {
                exit();
            }

            global $woocommerce;
            $order_id = $this->get_order_by_transaction_id($transaction_id);
            $order = wc_get_order($order_id);

            if ($body_webhook->code === "p2p_tx.deposit_paid") {
                $order->payment_complete();
                $order->add_order_note(
                    __('Paid and confirmed', 'trustap-payment-gateway'),
                    true
                );
            }

            if (
                $body_webhook->code === "p2p_tx.buyer_handover_confirmed" ||
                $body_webhook->code === "p2p_tx.seller_handover_confirmed"
            ) {
                $order->update_status('handoverconfirmed');
                exit();
            }

            $this->accept_deposit($transaction_id, $order);
            $this->handle_handover_confirmation($transaction_id, $order);

            status_header(200);
        }
    }

    public function online_webhook()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {

            $transaction_id = (int) Validator::sanitize_string($_GET['tx_id']);
            if (!$this->is_paid($transaction_id)) {
                exit();
            }

            global $woocommerce;
            $order_id = $this->get_order_by_transaction_id($transaction_id);
            $order = wc_get_order($order_id);
            $order->payment_complete();
            $woocommerce->cart->empty_cart();
            return wp_redirect($this->wc_payment_gateway->get_return_url($order));
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $body_webhook = $this->preformat_incoming_post_request();

            if (
                $body_webhook->code !== "basic_tx.paid" &&
                $body_webhook->code !== "basic_tx.delivered" &&
                $body_webhook->code !== "basic_tx.funds_released" &&
                $body_webhook->code !== "basic_tx.cancelled" &&
                $body_webhook->code !== "basic_tx.deposit_refunded"
            ) {
                wc_add_notice(
                    __('Please try again.', 'trustap-payment-gateway'),
                    'error'
                );
                exit();
            }

            $this->handle_refund('online');
            $this->delivery_handler();

            $transaction_id = Validator::sanitize_string($body_webhook->target_id);

            if ($body_webhook->code === "basic_tx.cancelled") {
                $this->cancel_order($transaction_id);
                exit();
            }

            if (!$this->is_paid($transaction_id)) {
                exit();
            }

            global $woocommerce;
            $order_id = $this->get_order_by_transaction_id($transaction_id);
            $order = wc_get_order($order_id);
            $order->payment_complete();
        }
        status_header(200);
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
}
