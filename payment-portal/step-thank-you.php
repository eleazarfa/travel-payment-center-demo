<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$localized_strings = cc_get_payment_portal_strings();
?>

<div class="thank-you-card" id="thank-you-wrapper">
    <?php /*<div class="success-icon">✓</div>*/?>
    
    <?php echo cc_payment_portal_translate('payment_center.payment_workflow.thank_you.title', '<h2>Thank You for Your Payment!</h2>', $localized_strings); ?>
    <?php echo cc_payment_portal_translate('payment_center.payment_workflow.thank_you.subtitle', '<p class="success-subtitle">Your payment information has been securely processed.</p>', $localized_strings); ?>
    
    <div class="thank-you-unified-content">
        <?php echo cc_payment_portal_translate('payment_center.payment_workflow.thank_you.content', '', $localized_strings); ?>
    </div>
    
    <?php /* ?><p class="thank-you-referral-action">
        <a href="#" class="btn-refer" onclick="alert('Referral action triggered.'); return false;">
            <?php echo cc_payment_portal_translate('payment_center.payment_workflow.thank_you.btn_refer', 'Refer a Friend', $localized_strings); ?>
        </a>
    </p>
    </p><?php */ ?>
</div>