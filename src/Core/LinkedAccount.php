<?php

namespace Trustap\PaymentGateway\Core;

use Trustap\PaymentGateway\Enumerators\Uri as UriEnumerator;

/**
 * Asks an administrator to confirm that the linked Trustap accounts belong
 * to the shop.
 *
 * Earlier versions let anyone change the linked account, so an account that
 * was linked before the update stays unconfirmed until an administrator has
 * looked at it or has logged in again.
 */
class LinkedAccount
{
    const CONFIRM_ACTION = 'trustap_confirm_linked_account';

    /**
     * The account that receives the payouts: its email address, or its
     * Trustap user ID when no address is stored. Empty when not linked.
     */
    public static function account_label($environment)
    {
        $user_id = get_option("trustap_{$environment}_user_id");
        if (!$user_id) {
            return '';
        }

        $email = get_option("trustap_{$environment}_email");
        return $email ? $email : $user_id;
    }

    public static function mark_confirmed($environment)
    {
        update_option(
            "trustap_{$environment}_account_confirmed",
            array('user' => get_current_user_id(), 'time' => time())
        );
    }

    public static function unmark_confirmed($environment)
    {
        delete_option("trustap_{$environment}_account_confirmed");
    }

    /**
     * @return array Account labels of the linked, unconfirmed accounts by environment.
     */
    private static function unconfirmed_accounts()
    {
        $accounts = array();
        foreach (array('live', 'test') as $environment) {
            $label = self::account_label($environment);
            if ($label && !get_option("trustap_{$environment}_account_confirmed")) {
                $accounts[$environment] = $label;
            }
        }
        return $accounts;
    }

    public static function confirmation_notice()
    {
        if (!current_user_can('administrator')) {
            return;
        }

        $accounts = self::unconfirmed_accounts();
        if (!$accounts) {
            return;
        }

        $environment_names = array(
            'live' => __('Live account', 'trustap-payment-gateway'),
            'test' => __('Test account', 'trustap-payment-gateway'),
        );
        $confirm_url = wp_nonce_url(
            admin_url('admin-post.php?action=' . self::CONFIRM_ACTION),
            self::CONFIRM_ACTION
        );
        $settings_url = admin_url(UriEnumerator::PAYMENT_GATEWAY_SETTINGS);
        $repair_steps = __(
            'If you do not recognise it, open the Trustap settings, log out, enter your Trustap key again and log in.',
            'trustap-payment-gateway'
        );
        ?>
        <div class="notice notice-warning">
            <p>
                <strong>
                    <?php echo esc_html__(
                        'Trustap security update: please check the Trustap account linked to this shop.',
                        'trustap-payment-gateway'
                    ) ?>
                </strong>
            </p>
            <p>
                <?php echo esc_html__(
                    'Payouts for your Trustap orders go to this account:',
                    'trustap-payment-gateway'
                ) ?>
            </p>
            <ul>
                <?php foreach ($accounts as $environment => $label) { ?>
                    <li>
                        <?php echo esc_html($environment_names[$environment]) ?>:
                        <strong><?php echo esc_html($label) ?></strong>
                    </li>
                <?php } ?>
            </ul>
            <p>
                <?php echo esc_html($repair_steps) ?>
            </p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url($confirm_url) ?>">
                    <?php echo esc_html__('This is my account', 'trustap-payment-gateway') ?>
                </a>
                <a class="button" href="<?php echo esc_url($settings_url) ?>">
                    <?php echo esc_html__('Open Trustap settings', 'trustap-payment-gateway') ?>
                </a>
            </p>
        </div>
        <?php
    }

    public static function confirm()
    {
        if (!current_user_can('administrator')) {
            wp_die(
                esc_html__('You are not allowed to do this.', 'trustap-payment-gateway'),
                403
            );
        }
        check_admin_referer(self::CONFIRM_ACTION);

        foreach (array_keys(self::unconfirmed_accounts()) as $environment) {
            self::mark_confirmed($environment);
        }

        $referer = wp_get_referer();
        wp_safe_redirect(
            $referer ? $referer : admin_url(UriEnumerator::PAYMENT_GATEWAY_SETTINGS)
        );
        exit;
    }
}
