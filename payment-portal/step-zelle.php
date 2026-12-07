<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$localized_data = isset($args['strings']) ? $args['strings'] : array();

$zelle_title   = isset($localized_data['payment_center']['instructions']['zelle']['title']) ? $localized_data['payment_center']['instructions']['zelle']['title'] : '<h2>Zelle Payment Instructions</h2>';
$zelle_content = isset($localized_data['payment_center']['instructions']['zelle']['content']) ? $localized_data['payment_center']['instructions']['zelle']['content'] : '';
$zelle_pdf_label = isset($localized_data['payment_center']['hub']['btn_download_pdf']) ? $localized_data['payment_center']['hub']['btn_download_pdf'] : 'Download PDF';

$dynamic_name = isset($_GET['client_name']) ? sanitize_text_field($_GET['client_name']) : 'Guest';
$dynamic_iti  = isset($_GET['itinerary_number']) ? sanitize_text_field($_GET['itinerary_number']) : '12345';

$qr_filename  = 'zelle-qr.png';
$qr_image_url = get_template_directory_uri() . '/payment-portal/assets/images/' . $qr_filename;

$qr_html_injection = '
<div class="zelle-qr-wrapper payment-center__qr-wrapper">
    <img src="' . esc_url($qr_image_url) . '" alt="TravelPay Demo LLC Zelle QR Code" class="zelle-qr-wrapper__img payment-center__qr" />
</div>';

if ( ! empty( $zelle_content ) ) {
    $zelle_content = str_replace('[Your Itinerary Number]', $dynamic_iti, $zelle_content);
    $zelle_content = str_replace('[Tu Número de Itinerario]', $dynamic_iti, $zelle_content);
    $zelle_content = str_replace('Your Name', $dynamic_name, $zelle_content);
    $zelle_content = str_replace('Tu Nombre', $dynamic_name, $zelle_content);
    
    $zelle_content = str_replace('Smith Family', $dynamic_name, $zelle_content);
    $zelle_content = str_replace('12345', $dynamic_iti, $zelle_content);

    $target_phrase_en = 'not under an individual first and last name.</p>';
    $target_phrase_es = 'no bajo un nombre individual.</p>';

    if ( strpos($zelle_content, $target_phrase_en) !== false ) {
        $zelle_content = str_replace($target_phrase_en, $target_phrase_en . $qr_html_injection, $zelle_content);
    } elseif ( strpos($zelle_content, $target_phrase_es) !== false ) {
        $zelle_content = str_replace($target_phrase_es, $target_phrase_es . $qr_html_injection, $zelle_content);
    }
}
?>

<div class="secure-instructions-card panel-zelle payment-center__instructions-container">
    <?php echo $zelle_title; ?>
    <div class="zelle-unified-content">
        <?php echo $zelle_content; ?>
    </div>
</div>

<div class="pdf-download-container">
    <button type="button" class="btn-pdf-download" id="zelle-download-pdf-btn"><?php echo esc_html( $zelle_pdf_label ); ?></button>
</div>

<script>
(function() {
    const btn = document.getElementById('zelle-download-pdf-btn');
    if (!btn) return;

    function setPrintMode(isPrinting) {
        document.documentElement.classList.toggle('payment-center-printing', isPrinting);
        document.body.classList.toggle('payment-center-printing', isPrinting);
    }

    function exportNativeVectorPdf() {
        setPrintMode(true);
        window.print();
    }

    window.addEventListener('afterprint', function() {
        setPrintMode(false);
    });

    btn.addEventListener('click', function() {
        exportNativeVectorPdf();
    });
})();
</script>