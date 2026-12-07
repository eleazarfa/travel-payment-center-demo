<?php
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<script>
(function() {
    const stripe = Stripe('<?php echo defined("STRIPE_TEST_PUBLISHABLE_KEY") ? STRIPE_TEST_PUBLISHABLE_KEY : ""; ?>');
    const originalInterceptor = window.ccProcessInlineGateway;

    let debitElements = null;
    let debitCardElement = null;
    let debitActive = false;
    let debitPayload = null;

    function resetDebitState() {
        try {
            if (debitCardElement && typeof debitCardElement.unmount === 'function') debitCardElement.unmount();
        } catch (e) {}

        debitCardElement = null;
        debitElements = null;
        debitActive = false;
        debitPayload = null;
    }

    window.addEventListener('cc:gateway-reset', resetDebitState);

    function getClientFullName(payload) {
        const firstName = (document.getElementById('first_name')?.value || payload.first_name || '').trim();
        const lastName = (document.getElementById('last_name')?.value || payload.last_name || '').trim();
        const fullName = (firstName + ' ' + lastName).trim();
        return fullName || payload.client_name || '';
    }

    function getLatestTurnstileToken() {
        const form = document.getElementById('payment-portal-form');
        const turnstileField = form ? form.querySelector('input[name="cf-turnstile-response"]') : null;

        if (turnstileField && turnstileField.value) {
            return turnstileField.value;
        }

        if (window.turnstile && typeof window.turnstile.getResponse === 'function') {
            return window.turnstile.getResponse() || '';
        }

        return '';
    }

    function handleTurnstileRenewalRequired(message, submitBtn, btnText) {
        if (window.turnstile && typeof window.turnstile.reset === 'function') {
            window.turnstile.reset();
        }

        const turnstileContainer = document.getElementById('turnstile-container');
        if (turnstileContainer) {
            turnstileContainer.style.display = '';
        }

        showDebitError(message || __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.'));

        if (submitBtn) {
            submitBtn.disabled = false;
        }

        if (btnText) {
            btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
        }
    }

    function mountDebitForm() {
        const holder = document.getElementById('stripe-dynamic-holder');
        if (!holder) return;

        holder.innerHTML = `
            <div id="stripe-gate-container" class="payment-terminal-container">
                <h4 id="debit-terminal-title" class="payment-terminal-container__title"></h4>
                <div id="stripe-card-element" class="stripe-custom-input"></div>
                <div id="debit-error-message" class="error-banner" style="display:none;"></div>
            </div>
        `;

        const terminalTitle = document.getElementById('debit-terminal-title');
        if (terminalTitle) {
            terminalTitle.innerText = __t('payment_center.debit.terminal_title', 'Secure Debit Card Terminal');
        }

        debitElements = stripe.elements();
        debitCardElement = debitElements.create('card', {
            hidePostalCode: true,
            style: {
                base: {
                    color: '#1e293b',
                    fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
                    fontSize: '15px',
                    lineHeight: '40px',
                    '::placeholder': { color: '#94a3b8' },
                },
                invalid: { color: '#dc2626' }
            }
        });

        debitCardElement.mount('#stripe-card-element');
    }

    function showDebitView() {
        window.history.pushState({}, '', window.location.origin + '/payments/debit/');
        if (typeof window.ccTogglePaymentCenterBackLink === 'function') {
            window.ccTogglePaymentCenterBackLink(true);
        }

        if (document.getElementById('info-section')) document.getElementById('info-section').style.display = 'none';
        if (document.getElementById('payment-grid-layout')) document.getElementById('payment-grid-layout').classList.add('stripe-active');
        if (document.getElementById('form-title')) {
            document.getElementById('form-title').innerHTML = __t('payment_workflow.authorize_title', 'Authorize Transaction');
        }

        document.getElementById('routing-fields-wrapper').style.display = 'none';
        document.getElementById('legal-checkbox-wrapper').style.display = 'none';
        document.getElementById('turnstile-container').style.display = 'none';

        const lockIds = ['amount', 'first_name', 'last_name', 'email', 'phone', 'itinerary_number', 'payment_type', 'payment_method', 'legal_agreement'];
        lockIds.forEach(function(id) {
            const field = document.getElementById(id);
            if (!field) return;
            field.readOnly = true;
            field.disabled = true;
        });
    }

    function showDebitError(message) {
        const errDiv = document.getElementById('debit-error-message') || document.getElementById('error-message');
        if (!errDiv) return;

        errDiv.style.display = 'block';
        errDiv.textContent = message || __t('payment_center.api.declined', 'Transaction declined.');
    }

    function resolveDebitErrorMessage(code, fallbackMessage) {
        const normalizedCode = (code || '').toString().toLowerCase();

        if (normalizedCode === 'debit_credit_not_allowed') {
            return __t('payment_center.api.debit_credit_not_allowed', 'This card is credit. Please go back and select Credit Card payment method.');
        }

        if (normalizedCode === 'debit_invalid_funding') {
            return __t('payment_center.api.debit_invalid_funding', 'Only debit cards are accepted for this payment option.');
        }

        if (normalizedCode === 'debit_payment_not_completed') {
            return __t('payment_center.api.debit_payment_not_completed', 'Debit payment could not be completed.');
        }

        if (normalizedCode === 'turnstile_required' || normalizedCode === 'turnstile_failed' || normalizedCode === 'turnstile_verify_error') {
            return __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.');
        }

        if (typeof fallbackMessage === 'string' && fallbackMessage.trim()) {
            return fallbackMessage;
        }

        return __t('payment_center.api.debit_payment_not_completed', 'Debit payment could not be completed.');
    }

    async function submitDebitCharge(submitBtn, btnText) {
        const latestTurnstileToken = getLatestTurnstileToken();
        if (!latestTurnstileToken) {
            handleTurnstileRenewalRequired(
                __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.'),
                submitBtn,
                btnText
            );
            return;
        }

        submitBtn.disabled = true;
        btnText.innerHTML = __t('payment_workflow.processing', 'Processing secure transaction.');

        try {
            const paymentMethodResult = await stripe.createPaymentMethod({
                type: 'card',
                card: debitCardElement,
                billing_details: {
                    name: getClientFullName(debitPayload),
                    email: debitPayload.email || '',
                    phone: debitPayload.phone || ''
                }
            });

            if (paymentMethodResult.error || !paymentMethodResult.paymentMethod) {
                throw new Error(__t('payment_center.api.card_verification_failed', 'Card verification failed.'));
            }

            const chargeResponse = await fetch('/wp-json/payment-portal/v1/create-debit-charge', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    amount_applied: debitPayload.amount_applied,
                    itinerary_number: debitPayload.itinerary_number,
                    first_name: debitPayload.first_name,
                    last_name: debitPayload.last_name,
                    client_name: debitPayload.client_name,
                    email: debitPayload.email,
                    phone: debitPayload.phone,
                    turnstile_token: latestTurnstileToken,
                    payment_method_id: paymentMethodResult.paymentMethod.id
                })
            });

            const chargeResult = await chargeResponse.json();
            const backendCode = (chargeResult && chargeResult.code) ? String(chargeResult.code) : '';
            if (backendCode === 'turnstile_required' || backendCode === 'turnstile_failed' || backendCode === 'turnstile_verify_error') {
                handleTurnstileRenewalRequired(
                    __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.'),
                    submitBtn,
                    btnText
                );
                return;
            }

            if (!chargeResponse.ok || !chargeResult.success) {
                throw new Error(resolveDebitErrorMessage(backendCode, chargeResult.message));
            }

            window.location.href = window.location.origin + '/payments/?step=thank-you';
        } catch (error) {
            showDebitError(error.message);
            submitBtn.disabled = false;
            btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
        }
    }

    window.ccProcessInlineGateway = async function(payload, submitBtn, btnText, event, fallbackResetCallback) {
        if (debitActive && !document.getElementById('stripe-gate-container')) {
            resetDebitState();
        }

        const isDebitTarget = payload.payment_method === 'debit_card';

        if (debitActive && isDebitTarget) {
            if (event && typeof event.preventDefault === 'function') event.preventDefault();
            await submitDebitCharge(submitBtn, btnText);
            return;
        }

        if (!isDebitTarget) {
            if (typeof originalInterceptor === 'function') {
                originalInterceptor(payload, submitBtn, btnText, event, fallbackResetCallback);
            }
            return;
        }

        if (event && typeof event.preventDefault === 'function') event.preventDefault();

        debitPayload = payload;
        submitBtn.disabled = true;
        btnText.innerHTML = __t('payment_workflow.initializing', 'Initializing secure connection...');

        try {
            mountDebitForm();
            showDebitView();

            debitActive = true;
            submitBtn.disabled = false;
            submitBtn.classList.add('btn-pay-now');
            btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
        } catch (error) {
            showDebitError(error.message || __t('payment_center.api.connection_init_error', 'Could not initialize the secure payment session.'));
            submitBtn.disabled = false;
            if (typeof fallbackResetCallback === 'function') fallbackResetCallback();
        }
    };
})();
</script>
