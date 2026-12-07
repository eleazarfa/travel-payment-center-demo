<?php 
if ( ! defined( 'ABSPATH' ) ) exit; 

$localized_strings = tp_get_payment_portal_strings();
?>

<div class="secure-instructions-card panel-agreement">
    <?php echo tp_payment_portal_translate('payment_center.agreement.title', '<h2>Client Agreement, Payment & Cancellation Policies</h2>', $localized_strings); ?>
    
    <div class="payment-center__content-block">
        <?php echo tp_payment_portal_translate('payment_center.agreement.content', '<p>Before submitting payment, please review your itinerary...</p>', $localized_strings); ?>
    </div>
    
    <div class="pdf-download-container">
        <a href="<?php echo esc_url(get_template_directory_uri() . '/payment-portal/assets/docs/Sample_Client_Agreement.pdf'); ?>" 
           class="btn-pdf-download" 
           target="_blank" 
           rel="noopener noreferrer">
            <?php echo tp_payment_portal_translate('payment_center.agreement.link_text', '[View / Download Full Client Agreement PDF]', $localized_strings); ?>
        </a>
    </div>
</div>