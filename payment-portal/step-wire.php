<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$localized_data = isset($args['strings']) ? $args['strings'] : array();

$wire_title   = isset($localized_data['payment_center']['instructions']['ach_wire']['title']) ? $localized_data['payment_center']['instructions']['ach_wire']['title'] : '<h2>ACH, Wire Transfer & Bank Deposit Instructions</h2>';
$wire_content = isset($localized_data['payment_center']['instructions']['ach_wire']['content']) ? $localized_data['payment_center']['instructions']['ach_wire']['content'] : '';
$wire_pdf_label = isset($localized_data['payment_center']['hub']['btn_download_pdf']) ? $localized_data['payment_center']['hub']['btn_download_pdf'] : 'Download PDF';

$dynamic_name = isset($_GET['client_name']) ? sanitize_text_field($_GET['client_name']) : 'Guest';
$dynamic_iti  = isset($_GET['itinerary_number']) ? sanitize_text_field($_GET['itinerary_number']) : '12345';

if ( ! empty( $wire_content ) ) {
    $wire_content = str_replace('[Your Itinerary Number]', $dynamic_iti, $wire_content);
    $wire_content = str_replace('[Tu Número de Itinerario]', $dynamic_iti, $wire_content);
    $wire_content = str_replace('Your Name', $dynamic_name, $wire_content);
    $wire_content = str_replace('Tu Nombre', $dynamic_name, $wire_content);
    
    $wire_content = str_replace('Your Name — Itinerary #[Your Itinerary Number]', "{$dynamic_name} — Itinerary #{$dynamic_iti}", $wire_content);
    $wire_content = str_replace('Tu Nombre — Itinerary #[Tu Número de Itinerario]', "{$dynamic_name} — Itinerary #{$dynamic_iti}", $wire_content);
}
?>

<div class="secure-instructions-card panel-wire payment-center__instructions-container">
    <?php echo $wire_title; ?>
    <div class="wire-unified-content">
        <?php echo $wire_content; ?>
    </div>
</div>

<div class="pdf-download-container">
    <button type="button" class="btn-pdf-download" id="wire-download-pdf-btn"><?php echo esc_html( $wire_pdf_label ); ?></button>
</div>

<script>
(function() {
    const btn = document.getElementById('wire-download-pdf-btn');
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