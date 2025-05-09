<?php

defined('ABSPATH') || exit;

do_action(wp_enqueue_script('trustap-accept-complaint'));

?>
<script>
     const apiUrl = "<?php echo esc_url($accept_complaint_url); ?>";
     const nonce = "<?php echo esc_html($nonce); ?>";
</script>
<div class="trustap-accept-complaint">
    <p>
        <?php echo esc_html__("If you wish to accept the complaint, click the button below.", "trustap-payment-gateway"); ?>
    </p>
    <button class="trustap-button-primary" type="button" id="accept-complaint-button">
        <?php echo esc_html__("Refund Buyer", "trustap-payment-gateway"); ?>
    </button>
</div>
<div id="response_message"></div>

<!-- Modal -->
<div id="confirmation-modal" class="trustap-modal">
    <div class="trustap-modal-content">
        <p>
            <?php echo esc_html__("This action will trigger a refund to the buyer. Are you sure you want to proceed?", "trustap-payment-gateway"); ?>
        </p>
        <button type="button" id="confirm-yes" class="trustap-button-primary"><?php echo esc_html__("Yes", "trustap-payment-gateway"); ?></button>
        <button type="button" id="confirm-no" class="trustap-button-secondary"><?php echo esc_html__("No", "trustap-payment-gateway"); ?></button>
    </div>
</div>
