<?php

/**
 * Template Name: Payment Center Main Hub
 */

echo '<meta name="robots" content="noindex, nofollow">';

$payment_step = get_query_var('payment_step');
$current_view = isset($_GET['step']) ? sanitize_text_field($_GET['step']) : '';
$show_back_link = (!empty($payment_step) || $current_view === 'thank-you');

$localized_strings = tp_get_payment_portal_strings();

$credit_card_surcharge = defined('TP_SURCHARGE_CREDIT_CARD') ? floatval(TP_SURCHARGE_CREDIT_CARD) : 3.5;
$credit_card_surcharge_display = rtrim(rtrim(number_format($credit_card_surcharge, 2, '.', ''), '0'), '.');

if (!empty($localized_strings['payment_center']['hub']['content']) && is_string($localized_strings['payment_center']['hub']['content'])) {
    $localized_strings['payment_center']['hub']['content'] = str_replace(
        '%s',
        '<strong>' . $credit_card_surcharge_display . '%</strong>',
        $localized_strings['payment_center']['hub']['content']
    );
}

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'tp-payment-portal-styles',
        get_template_directory_uri() . '/payment-portal/assets/css/payment-portal.css',
        array(),
        null
    );
});

get_header();
?>

<div class="payment-center-container">
    <div class="brand-header">
        <h1><?php echo __t_php('payment_center.hub.brand_title', 'TravelPay Payment Center', $localized_strings); ?></h1>
        <p><?php echo __t_php('payment_center.hub.brand_subtitle', 'Demo Travel Agency – Secure Payment Gateway', $localized_strings); ?></p>
    </div>

    <p class="center-back-link" id="payment-center-back-link"<?php echo $show_back_link ? '' : ' style="display:none;"'; ?>>
        <a href="<?php echo home_url('/payments/'); ?>" class="btn-return" id="payment-center-back-link-anchor">
            <?php echo __t_php('payment_center.hub.btn_return', '← Return to Payment Center', $localized_strings); ?>
        </a>
    </p>

    <?php
    if ($current_view === 'thank-you') :
        echo "<script>(function(){try{window.sessionStorage.removeItem('tp_payment_center_form_draft');}catch(e){}})();</script>";
        get_template_part('payment-portal/step', 'thank-you');

    elseif (!empty($payment_step) && in_array($payment_step, ['wire', 'zelle', 'client-agreement'])) :
        get_template_part('payment-portal/step', $payment_step, array('strings' => $localized_strings));

    else :
    ?>
        <div class="payment-grid-layout" id="payment-grid-layout">

            <div class="info-section" id="info-section">
                <?php echo __t_php('payment_center.hub.title', '<h2>Portal de Pagos Seguro</h2>', $localized_strings); ?>
                <?php echo __t_php('payment_center.hub.content', '<p>Welcome to our secure payment portal...</p>', $localized_strings); ?>

                <div class="policy-notice-box">
                    <?php echo __t_php('payment_center.hub.policy_notice', '<strong>Notice:</strong> Please review our policies...', $localized_strings); ?>
                </div>
            </div>

            <div class="checkout-section" id="checkout-section">
                <?php echo __t_php('payment_center.hub.enter_details_title', '<h3 id="form-title">Enter Payment Details</h3>', $localized_strings); ?>
                <?php echo __t_php('payment_center.hub.enter_details_subtitle', '<p>Please enter your payment information...</p>', $localized_strings); ?>

                <?php
                $checkbox_confirm_html = __t_php('payment_center.hub.checkbox_confirm', '<span>I confirm that I have reviewed...</span>', $localized_strings);
                $checkbox_confirm_html = str_replace(
                    'Client Agreement',
                    '<a href="' . esc_url(home_url('/payments/client-agreement/')) . '" target="_blank" rel="noopener noreferrer">Client Agreement</a>',
                    $checkbox_confirm_html
                );
                $checkbox_confirm_html = str_replace(
                    'Acuerdo del Cliente',
                    '<a href="' . esc_url(home_url('/payments/client-agreement/')) . '" target="_blank" rel="noopener noreferrer">Acuerdo del Cliente</a>',
                    $checkbox_confirm_html
                );
                ?>
                <form id="payment-portal-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="first_name"><?php echo __t_php('payment_center.fields.first_name', 'First Name', $localized_strings); ?> *</label>
                            <input type="text" id="first_name" required>
                        </div>
                        <div class="form-group">
                            <label for="last_name"><?php echo __t_php('payment_center.fields.last_name', 'Last Name', $localized_strings); ?> *</label>
                            <input type="text" id="last_name" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email"><?php echo __t_php('payment_center.fields.email', 'Email Address', $localized_strings); ?> *</label>
                        <input type="email" id="email" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="phone"><?php echo __t_php('payment_center.fields.phone', 'Phone Number', $localized_strings); ?> *</label>
                            <input type="tel" id="phone" required>
                        </div>
                        <div class="form-group">
                            <label for="itinerary_number"><?php echo __t_php('payment_center.fields.itinerary', 'Itinerary Number', $localized_strings); ?></label>
                            <input type="text" id="itinerary_number">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="amount"><?php echo __t_php('payment_center.fields.amount', 'Amount to apply toward your trip (USD)', $localized_strings); ?> *</label>
                        <input type="number" id="amount" step="0.01" min="1" required placeholder="0.00">
                    </div>

                    <div class="routing-selectors" id="routing-fields-wrapper">
                        <div class="form-group">
                            <label for="payment_type"><?php echo __t_php('payment_center.fields.payment_type_title', 'What are you paying?', $localized_strings); ?> *</label>
                            <select id="payment_type" required>
                                <option value=""><?php echo __t_php('payment_center.hub.select_option_fallback', 'Select option...', $localized_strings); ?></option>
                                <option value="deposit"><?php echo __t_php('payment_center.fields.payment_type_deposit', 'Trip Deposit', $localized_strings); ?></option>
                                <option value="balance"><?php echo __t_php('payment_center.fields.payment_type_balance', 'Final Balance', $localized_strings); ?></option>
                                <option value="addons"><?php echo __t_php('payment_center.fields.payment_type_services', 'Additional Trip Services', $localized_strings); ?></option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="payment_method"><?php echo __t_php('payment_center.fields.payment_method_title', 'How do you want to pay?', $localized_strings); ?> *</label>
                            <select id="payment_method" required>
                                <option value=""><?php echo __t_php('payment_center.hub.select_method_fallback', 'Select method...', $localized_strings); ?></option>
                                <option value="credit_card"><?php echo __t_php('payment_center.fields.payment_method_card', 'Credit Card', $localized_strings); ?></option>
                                <?php /* <option value="debit_card"><?php echo __t_php('payment_center.fields.payment_method_debit', 'Debit Card', $localized_strings); ?></option> */ ?>
                                <option value="wallets"><?php echo __t_php('payment_center.fields.payment_method_wallets', 'Apple Pay, Google Pay or Link', $localized_strings); ?></option>
                                <option value="zelle"><?php echo __t_php('payment_center.fields.payment_method_zelle', 'Zelle', $localized_strings); ?></option>
                                <option value="ach_bank_transfer"><?php echo __t_php('payment_center.fields.payment_method_ach_bank', 'ACH Bank Transfer', $localized_strings); ?></option>
                                <option value="wire_transfer"><?php echo __t_php('payment_center.fields.payment_method_wire_bank', 'Wire Transfer or Bank Deposit', $localized_strings); ?></option>
                                <option value="bnpl"><?php echo __t_php('payment_center.fields.payment_method_bnpl', 'Monthly Financing - Affirm or Klarna', $localized_strings); ?></option>
                            </select>
                        </div>
                    </div>

                    <div id="payment-summary-wrapper" class="payment-summary-card">
                        <h4 class="payment-summary-card__title"><?php echo __t_php('payment_center.hub.summary_title', 'Payment Summary', $localized_strings); ?></h4>
                        <table class="payment-summary-card__table">
                            <tr>
                                <td><?php echo __t_php('payment_center.hub.summary_applied', 'Amount applied toward trip:', $localized_strings); ?></td>
                                <td class="payment-summary-card__val-applied" id="summary-applied-amount">$0.00</td>
                            </tr>
                            <tr>
                                <td id="summary-fee-label"><?php echo __t_php('payment_center.hub.summary_fee', 'Surcharge:', $localized_strings); ?></td>
                                <td class="payment-summary-card__val-fee" id="summary-fee-amount">$0.00</td>
                            </tr>
                            <tr class="payment-summary-card__total-row">
                                <td><?php echo __t_php('payment_center.hub.summary_total', 'Total Payment:', $localized_strings); ?></td>
                                <td id="summary-total-amount">$0.00</td>
                            </tr>
                        </table>
                    </div>

                    <div class="legal-checkbox-container" id="legal-checkbox-wrapper">
                        <label class="checkbox-label">
                            <input type="checkbox" id="legal_agreement" required>
                            <?php echo $checkbox_confirm_html; ?>
                        </label>
                    </div>

                    <input type="text" id="website_url_hp" class="hp-field" tabindex="-1" autocomplete="off">

                    <div id="stripe-dynamic-holder"></div>

                    <button type="submit" id="main-submit-btn" class="btn-submit">
                        <span id="btn-text"><?php echo __t_php('payment_center.hub.btn_proceed', 'Proceed to Payment', $localized_strings); ?></span>
                    </button>

                    <br/>

                    <div class="captcha-container" id="turnstile-container">
                        <div class="cf-turnstile" data-size="flexible" data-sitekey="<?php echo esc_attr( defined('CF_TURNSTILE_SITE_KEY') ? CF_TURNSTILE_SITE_KEY : '1x00000000000000000000AA' ); ?>" data-callback="ccTurnstileSolved" data-expired-callback="ccTurnstileExpired" data-timeout-callback="ccTurnstileExpired" data-error-callback="ccTurnstileError"></div>
                    </div>

                    <div id="error-message" class="error-banner" style="display: none;"></div>
                </form>
            </div>
        </div>

        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        <script src="https://js.stripe.com/v3/"></script>
        <script src="https://checkout.clover.com/sdk.js"></script>

        <script>
            window.ccPaymentCenterI18n = <?php echo json_encode($localized_strings); ?>;

            window.ccPaymentGatewayRates = {
                credit_card: <?php echo defined('TP_SURCHARGE_CREDIT_CARD') ? TP_SURCHARGE_CREDIT_CARD : 3.5; ?>,
                /* debit_card: <?php echo defined('TP_SURCHARGE_DEBIT_CARD') ? TP_SURCHARGE_DEBIT_CARD : 0.0; ?>, */
                wallets: <?php echo defined('TP_SURCHARGE_CREDIT_CARD') ? TP_SURCHARGE_CREDIT_CARD : 3.5; ?>,
                bnpl: <?php echo defined('TP_SURCHARGE_BNPL') ? TP_SURCHARGE_BNPL : 5.0; ?>,
                ach_bank_transfer: <?php echo defined('TP_SURCHARGE_ACH_WIRE') ? TP_SURCHARGE_ACH_WIRE : 0.0; ?>,
                wire_transfer: <?php echo defined('TP_SURCHARGE_ACH_WIRE') ? TP_SURCHARGE_ACH_WIRE : 0.0; ?>,
                ach_wire: <?php echo defined('TP_SURCHARGE_ACH_WIRE') ? TP_SURCHARGE_ACH_WIRE : 0.0; ?>,
                zelle: <?php echo defined('TP_SURCHARGE_ZELLE') ? TP_SURCHARGE_ZELLE : 0.0; ?>
            };

            function resolveTranslationValue(source, path) {
                const keys = path.split('.');
                let current = source;

                for (const key of keys) {
                    if (current && Object.prototype.hasOwnProperty.call(current, key)) {
                        current = current[key];
                    } else {
                        return undefined;
                    }
                }

                return current;
            }

            window.ccPaymentPortalTranslate = function(path, fallback) {
                if (!window.ccPaymentCenterI18n || !path) return fallback;

                const candidates = [path];
                if (path.startsWith('payment_center.')) {
                    candidates.push(path.replace(/^payment_center\./, ''));
                } else {
                    candidates.push('payment_center.' + path);
                }

                for (const candidate of candidates) {
                    const value = resolveTranslationValue(window.ccPaymentCenterI18n, candidate);
                    if (value !== undefined) {
                        return value;
                    }
                }

                return fallback;
            };

            window.__t = window.ccPaymentPortalTranslate;

            window.ccTogglePaymentCenterBackLink = function(show) {
                const backLink = document.getElementById('payment-center-back-link');
                if (!backLink) return;
                backLink.style.display = show ? '' : 'none';
            };

            window.ccTurnstileSolved = function() {
                window.ccTurnstileReady = true;
                if (typeof window.ccSyncTurnstileButtonState === 'function') {
                    window.ccSyncTurnstileButtonState();
                }
            };

            window.ccTurnstileExpired = function() {
                window.ccTurnstileReady = false;
                if (typeof window.ccSyncTurnstileButtonState === 'function') {
                    window.ccSyncTurnstileButtonState();
                }
            };

            window.ccTurnstileError = function() {
                window.ccTurnstileReady = false;
                if (typeof window.ccSyncTurnstileButtonState === 'function') {
                    window.ccSyncTurnstileButtonState();
                }
            };

            window.ccReturnToPaymentCenter = function() {
                const holder = document.getElementById('stripe-dynamic-holder');
                const grid = document.getElementById('payment-grid-layout');
                const isInlineActive = !!(holder && holder.innerHTML.trim()) || !!(grid && (grid.classList.contains('stripe-active') || grid.classList.contains('clover-active')));

                if (!isInlineActive) {
                    return false;
                }

                window.dispatchEvent(new CustomEvent('cc:gateway-reset'));

                if (holder) holder.innerHTML = '';
                if (grid) {
                    grid.classList.remove('stripe-active');
                    grid.classList.remove('clover-active');
                }

                const infoSection = document.getElementById('info-section');
                const routing = document.getElementById('routing-fields-wrapper');
                const legal = document.getElementById('legal-checkbox-wrapper');
                const turnstile = document.getElementById('turnstile-container');
                const submitBtn = document.getElementById('main-submit-btn');
                const btnText = document.getElementById('btn-text');
                const formTitle = document.getElementById('form-title');
                const errorDiv = document.getElementById('error-message');

                if (infoSection) infoSection.style.display = '';
                if (routing) routing.style.display = '';
                if (legal) legal.style.display = '';
                if (turnstile) turnstile.style.display = '';

                const unlockIds = ['amount', 'first_name', 'last_name', 'email', 'phone', 'itinerary_number', 'payment_type', 'payment_method', 'legal_agreement'];
                unlockIds.forEach(function(id) {
                    const field = document.getElementById(id);
                    if (field) {
                        field.readOnly = false;
                        field.disabled = false;
                    }
                });

                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.style.display = 'block';
                    submitBtn.classList.remove('btn-pay-now');
                }

                if (btnText) {
                    btnText.innerHTML = __t('payment_center.hub.btn_proceed', 'Proceed to Payment');
                }

                if (formTitle) {
                    formTitle.innerHTML = __t('payment_center.hub.enter_details_title', 'Enter Payment Details');
                }

                if (errorDiv) {
                    errorDiv.style.display = 'none';
                    errorDiv.textContent = '';
                }

                if (window.turnstile && typeof window.turnstile.reset === 'function') {
                    setTimeout(function() {
                        try {
                            window.turnstile.reset();
                        } catch (e) {}

                        if (typeof window.ccSyncTurnstileButtonState === 'function') {
                            window.ccSyncTurnstileButtonState();
                        }
                    }, 0);
                }

                if (typeof window.ccSyncTurnstileButtonState === 'function') {
                    window.ccSyncTurnstileButtonState();
                }

                window.ccTogglePaymentCenterBackLink(false);
                window.history.pushState({}, '', window.location.origin + '/payments/');
                return true;
            };

            (function() {
                const form = document.getElementById('payment-portal-form');
                const submitBtn = document.getElementById('main-submit-btn');
                const btnText = document.getElementById('btn-text');
                const errorDiv = document.getElementById('error-message');
                const itineraryInput = document.getElementById('itinerary_number');
                const amountInput = document.getElementById('amount');
                const methodSelect = document.getElementById('payment_method');
                const typeSelect = document.getElementById('payment_type');
                const summaryWrapper = document.getElementById('payment-summary-wrapper');
                const backLinkAnchor = document.getElementById('payment-center-back-link-anchor');
                const draftStorageKey = 'tp_payment_center_form_draft';

                const __t = window.__t || window.ccPaymentPortalTranslate || function(path, fallback) {
                    return fallback;
                };

                function getClientFullName() {
                    const firstName = (document.getElementById('first_name')?.value || '').trim();
                    const lastName = (document.getElementById('last_name')?.value || '').trim();
                    return (firstName + ' ' + lastName).trim();
                }

                function getTurnstileToken() {
                    const turnstileField = form.querySelector('input[name="cf-turnstile-response"]');
                    if (turnstileField && turnstileField.value) {
                        return turnstileField.value;
                    }

                    if (window.turnstile && typeof window.turnstile.getResponse === 'function') {
                        return window.turnstile.getResponse() || '';
                    }

                    return '';
                }

                function isInlineGatewayMode() {
                    const holder = document.getElementById('stripe-dynamic-holder');
                    const grid = document.getElementById('payment-grid-layout');
                    return !!(holder && holder.innerHTML.trim()) || !!(grid && (grid.classList.contains('stripe-active') || grid.classList.contains('clover-active')));
                }

                window.ccSyncTurnstileButtonState = function() {
                    if (!submitBtn || isInlineGatewayMode()) {
                        return;
                    }

                    const hasToken = !!getTurnstileToken();
                    window.ccTurnstileReady = hasToken;
                    submitBtn.disabled = !hasToken;
                };

                function saveDraft() {
                    try {
                        const draft = {
                            first_name: document.getElementById('first_name')?.value || '',
                            last_name: document.getElementById('last_name')?.value || '',
                            email: document.getElementById('email')?.value || '',
                            phone: document.getElementById('phone')?.value || '',
                            itinerary_number: document.getElementById('itinerary_number')?.value || '',
                            amount: document.getElementById('amount')?.value || '',
                            payment_type: document.getElementById('payment_type')?.value || '',
                            payment_method: document.getElementById('payment_method')?.value || '',
                            legal_agreement: !!document.getElementById('legal_agreement')?.checked
                        };
                        window.sessionStorage.setItem(draftStorageKey, JSON.stringify(draft));
                    } catch (err) {}
                }

                function restoreDraft() {
                    try {
                        const raw = window.sessionStorage.getItem(draftStorageKey);
                        if (!raw) return;

                        const draft = JSON.parse(raw);
                        if (!draft || typeof draft !== 'object') return;

                        const map = [
                            ['first_name', 'first_name'],
                            ['last_name', 'last_name'],
                            ['email', 'email'],
                            ['phone', 'phone'],
                            ['itinerary_number', 'itinerary_number'],
                            ['amount', 'amount'],
                            ['payment_type', 'payment_type'],
                            ['payment_method', 'payment_method']
                        ];

                        map.forEach(function(entry) {
                            const key = entry[0];
                            const id = entry[1];
                            const el = document.getElementById(id);
                            if (el && draft[key] !== undefined && draft[key] !== null && draft[key] !== '') {
                                el.value = draft[key];
                            }
                        });

                        const legal = document.getElementById('legal_agreement');
                        if (legal && typeof draft.legal_agreement === 'boolean') {
                            legal.checked = draft.legal_agreement;
                        }
                    } catch (err) {}
                }

                if (itineraryInput) {
                    itineraryInput.addEventListener('input', function() {
                        this.value = this.value.replace(/\D/g, '');
                        saveDraft();
                    });
                }

                function updateCalculations() {
                    const amount = parseFloat(amountInput.value);
                    const method = methodSelect.value;
                    submitBtn.style.display = 'block';

                    if (isNaN(amount) || amount <= 0 || !method) {
                        summaryWrapper.classList.remove('active');
                        btnText.innerHTML = __t('payment_center.hub.btn_proceed', 'Proceed to Payment');
                        return;
                    }

                    let ratePercentage = window.ccPaymentGatewayRates[method] !== undefined ? window.ccPaymentGatewayRates[method] : 0.0;
                    let feeLabelText = __t('payment_center.hub.fee_default_label', 'Payment fee:');

                    if (method === 'credit_card' || method === 'wallets') {
                        feeLabelText = __t('payment_center.hub.fee_card_label', 'Credit Card Surcharge — %rate%%:').replace('%rate%', ratePercentage);
                    }
                    /* else if (method === 'debit_card') {
                        feeLabelText = __t('payment_center.hub.fee_debit_label', 'Debit Card Fee — %rate%%:').replace('%rate%', ratePercentage);
                    } */
                    else if (method === 'bnpl') {
                        feeLabelText = __t('payment_center.hub.fee_bnpl_label', 'Pay Over Time Fee — %rate%%:').replace('%rate%', ratePercentage);
                    }

                    const shouldRoundFee = method === 'credit_card' || method === 'wallets' || method === 'bnpl';
                    let feeAmount = amount * (ratePercentage / 100);
                    if (shouldRoundFee) {
                        feeAmount = Math.round(feeAmount);
                    }

                    let totalPayment = amount + feeAmount;
                    if (shouldRoundFee) {
                        totalPayment = Math.round(totalPayment);
                    }

                    const formatter = new Intl.NumberFormat('en-US', {
                        style: 'currency',
                        currency: 'USD'
                    });

                    document.getElementById('summary-applied-amount').innerText = formatter.format(amount);
                    document.getElementById('summary-fee-label').innerText = feeLabelText;
                    document.getElementById('summary-fee-amount').innerText = formatter.format(feeAmount);
                    document.getElementById('summary-total-amount').innerText = formatter.format(totalPayment);

                    summaryWrapper.classList.add('active');

                    if (method === 'bnpl') {
                        btnText.innerHTML = __t('payment_center.hub.btn_bnpl_amount', 'Continue with Pay Over Time — ') + formatter.format(totalPayment);
                    } else if (method === 'wallets') {
                        btnText.innerHTML = __t('payment_center.hub.btn_proceed_wallet', 'Initialize Wallet Session — ') + formatter.format(totalPayment);
                    } else {
                        btnText.innerHTML = __t('payment_center.hub.btn_proceed_amount', 'Proceed to Payment — ') + formatter.format(totalPayment);
                    }

                    if (typeof window.ccSyncTurnstileButtonState === 'function') {
                        window.ccSyncTurnstileButtonState();
                    }
                }

                if (amountInput) amountInput.addEventListener('input', updateCalculations);
                if (methodSelect) methodSelect.addEventListener('change', updateCalculations);

                const draftFieldIds = ['first_name', 'last_name', 'email', 'phone', 'amount', 'payment_type', 'payment_method', 'legal_agreement'];
                draftFieldIds.forEach(function(id) {
                    const el = document.getElementById(id);
                    if (!el) return;
                    const eventName = (id === 'legal_agreement' || id === 'payment_type' || id === 'payment_method') ? 'change' : 'input';
                    el.addEventListener(eventName, saveDraft);
                });

                if (backLinkAnchor) {
                    backLinkAnchor.addEventListener('click', function(e) {
                        if (typeof window.ccReturnToPaymentCenter === 'function' && window.ccReturnToPaymentCenter()) {
                            e.preventDefault();
                        }
                    });
                }

                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    saveDraft();

                    const turnstileToken = getTurnstileToken();

                    if (!turnstileToken) {
                        if (errorDiv) {
                            errorDiv.style.display = 'block';
                            errorDiv.textContent = __t('payment_center.api.turnstile_required', 'Please complete the security challenge before submitting.');
                        }

                        window.ccTurnstileReady = false;
                        if (typeof window.ccSyncTurnstileButtonState === 'function') {
                            window.ccSyncTurnstileButtonState();
                        }
                        return;
                    }

                    if (errorDiv) {
                        errorDiv.style.display = 'none';
                        errorDiv.textContent = '';
                    }

                    const urlParams = new URLSearchParams(window.location.search);
                    const methodSelected = document.getElementById('payment_method')?.value || urlParams.get('payment_method') || '';
                    const paymentTypeSelected = document.getElementById('payment_type')?.value || urlParams.get('payment_type') || '';

                    if (methodSelected === 'ach_bank_transfer' || methodSelected === 'wire_transfer' || methodSelected === 'ach_wire') {
                        e.preventDefault();
                        const name = encodeURIComponent(getClientFullName());
                        const iti = encodeURIComponent(document.getElementById('itinerary_number')?.value || '');
                        window.location.href = window.location.origin + `/payments/wire/?client_name=${name}&itinerary_number=${iti}`;
                        return;
                    }
                    if (methodSelected === 'zelle') {
                        e.preventDefault();
                        const name = encodeURIComponent(getClientFullName());
                        const iti = encodeURIComponent(document.getElementById('itinerary_number')?.value || '');
                        window.location.href = window.location.origin + `/payments/zelle/?client_name=${name}&itinerary_number=${iti}`;
                        return;
                    }
                    if (typeof window.ccProcessInlineGateway === 'function') {
                        const payload = {
                            amount_applied: document.getElementById('amount')?.value || urlParams.get('amount') || '0',
                            payment_method: methodSelected,
                            payment_type: paymentTypeSelected,
                            first_name: document.getElementById('first_name')?.value || urlParams.get('first_name') || '',
                            last_name: document.getElementById('last_name')?.value || urlParams.get('last_name') || '',
                            client_name: getClientFullName() || urlParams.get('client_name') || '',
                            email: document.getElementById('email')?.value || urlParams.get('email') || '',
                            phone: document.getElementById('phone')?.value || urlParams.get('phone') || '',
                            itinerary_number: itineraryInput?.value || urlParams.get('itinerary_number') || '',
                            turnstile_token: turnstileToken
                        };

                        window.ccProcessInlineGateway(payload, submitBtn, btnText, e, updateCalculations);
                    }
                });

                restoreDraft();
                updateCalculations();
                window.addEventListener('load', updateCalculations);

                document.addEventListener('input', function() {
                    if (typeof window.ccSyncTurnstileButtonState === 'function') {
                        window.ccSyncTurnstileButtonState();
                    }
                });

                setTimeout(function() {
                    if (typeof window.ccSyncTurnstileButtonState === 'function') {
                        window.ccSyncTurnstileButtonState();
                    }
                }, 0);
            })();
        </script>

        <?php /* get_template_part('payment-portal/step', 'debit'); */ ?>
        <?php get_template_part('payment-portal/step', 'stripe'); ?>
        <?php get_template_part('payment-portal/step', 'clover'); ?>
        <?php get_template_part( 'payment-portal/step', 'converge' ); 
        ?>
    <?php endif; ?>
</div>

<?php get_footer(); ?>