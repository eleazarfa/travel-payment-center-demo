<?php
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<script>
(function() {
    let cloverInstance = null;
    let cloverElements = null;
    let numElement = null;
    let dateElement = null;
    let cvvElement = null;
    let postalElement = null; 
    let cloverActive = false; 
    let globalPayload = null;
    const __t = window.__t || window.ccPaymentPortalTranslate || function(path, fallback) { return fallback; };

    function resetCloverState() {
        try {
            if (numElement && typeof numElement.unmount === 'function') numElement.unmount();
            if (dateElement && typeof dateElement.unmount === 'function') dateElement.unmount();
            if (cvvElement && typeof cvvElement.unmount === 'function') cvvElement.unmount();
            if (postalElement && typeof postalElement.unmount === 'function') postalElement.unmount();
        } catch (e) {}

        cloverInstance = null;
        cloverElements = null;
        numElement = null;
        dateElement = null;
        cvvElement = null;
        postalElement = null;
        cloverActive = false;
        globalPayload = null;
    }

    window.addEventListener('cc:gateway-reset', resetCloverState);

    function getClientFullNameFromPayload(payload) {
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

        showCloverError(message || __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.'));

        if (submitBtn) {
            submitBtn.disabled = false;
        }

        if (btnText) {
            btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
        }
    }

    const originalInterceptor = window.ccProcessInlineGateway;
    
    window.ccProcessInlineGateway = async function(payload, submitBtn, btnText, event, fallbackResetCallback) {
        if (cloverActive && !document.getElementById('clover-gate-container')) {
            resetCloverState();
        }

        if (cloverActive && numElement && cloverInstance) {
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

            cloverInstance.createToken().then(async function(result) {
                if (result.errors) {
                    let firstKey = Object.keys(result.errors)[0];
                    let errMsg = result.errors[firstKey] || __t('payment_center.api.card_verification_failed', 'Card verification failed.');
                    showCloverError(errMsg);
                    submitBtn.disabled = false;
                    btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
                    return;
                }

                if (!result.token) {
                    showCloverError(__t('payment_center.api.secure_card_token_error', 'Could not generate a secure card token.'));
                    submitBtn.disabled = false;
                    btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
                    return;
                }

                try {
                    const chargeCall = await fetch('/wp-json/payment-portal/v1/create-clover-charge', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            clover_token: result.token,
                            amount_applied: globalPayload.amount_applied,
                            payment_type: globalPayload.payment_type,
                            itinerary_number: globalPayload.itinerary_number,
                            client_name: getClientFullNameFromPayload(globalPayload),
                            email: globalPayload.email,
                            phone: globalPayload.phone,
                            turnstile_token: latestTurnstileToken
                        })
                    });

                    const chargeResult = await chargeCall.json();

                    if (chargeResult.success) {
                        window.location.href = window.location.origin + '/payments/?step=thank-you';
                    } else {
                        const backendCode = (chargeResult && chargeResult.code) ? String(chargeResult.code) : '';
                        if (backendCode === 'turnstile_required' || backendCode === 'turnstile_failed' || backendCode === 'turnstile_verify_error') {
                            handleTurnstileRenewalRequired(
                                __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.'),
                                submitBtn,
                                btnText
                            );
                            return;
                        }

                        showCloverError(chargeResult.message || __t('payment_center.api.transaction_declined', 'Transaction declined.'));
                        submitBtn.disabled = false;
                        btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
                    }
                } catch (err) {
                    showCloverError(__t('payment_center.api.server_connectivity_error', 'Server connectivity error.'));
                    submitBtn.disabled = false;
                    btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
                }
            }).catch(function(sdkError) {
                showCloverError(__t('payment_center.api.tokenization_error', 'Card tokenization failed. Please check your card details.'));
                submitBtn.disabled = false;
                btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
            });
            return;
        }

        if (payload.payment_method === 'credit_card' && payload.payment_type === 'deposit') {
            
            if (typeof Clover === 'undefined') {
                showCloverError(__t('payment_center.api.sdk_load_error', 'The secure card terminal could not be loaded. Please check your connection.'));
                return;
            }

            submitBtn.disabled = true;
            btnText.innerHTML = __t('payment_workflow.initializing', 'Initializing secure connection...');
            globalPayload = payload;

            const holder = document.getElementById('stripe-dynamic-holder');
            if (holder) {
                holder.innerHTML = `
                    <div id="clover-gate-container" class="payment-terminal-container">
                        <h4 id="clover-terminal-title" class="payment-terminal-container__title"></h4>
                        
                        <div class="form-group">
                            <label id="clover-card-num-label"></label>
                            <div id="clover-number-field" class="clover-custom-input"></div>
                        </div>

                        <div class="payment-terminal-grid">
                            <div class="form-group">
                                <label id="clover-card-date-label"></label>
                                <div id="clover-date-field" class="clover-custom-input"></div>
                            </div>
                            <div class="form-group">
                                <label id="clover-card-cvv-label"></label>
                                <div id="clover-cvv-field" class="clover-custom-input"></div>
                            </div>
                            <div class="form-group">
                                <label id="clover-card-postal-label"></label>
                                <div id="clover-postal-field" class="clover-custom-input"></div>
                            </div>
                        </div>
                    </div>
                `;

                document.getElementById('clover-terminal-title').innerText = __t('payment_workflow.terminal_title', 'Secure Card Terminal');
                document.getElementById('clover-card-num-label').innerText = __t('payment_center.fields.card_number', 'Card Number *');
                document.getElementById('clover-card-date-label').innerText = __t('payment_center.fields.expiration_date', 'Expiration Date *');
                document.getElementById('clover-card-cvv-label').innerText = __t('payment_center.fields.cvv', 'CVC / CVV *');
                document.getElementById('clover-card-postal-label').innerText = __t('payment_center.fields.zip_code', 'Zip Code *');

                const fields = document.querySelectorAll('.clover-custom-input');
                fields.forEach(field => {
                    field.addEventListener('click', () => {
                        fields.forEach(f => f.classList.remove('is-focused'));
                        field.classList.add('is-focused');
                    });
                });
            }

            try {
                cloverInstance = new Clover('<?php echo defined("CLOVER_PUBLIC_KEY") ? CLOVER_PUBLIC_KEY : ""; ?>'); 
                cloverElements = cloverInstance.elements();
                
                const elementStyles = {
                    body: {
                        fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
                        fontSize: '15px',
                        color: '#1e293b'
                    },
                    input: {
                        fontSize: '15px',
                        color: '#1e293b',
                        placeholder: { color: '#94a3b8' }
                    },
                    invalid: { color: '#dc2626' }
                };

                numElement    = cloverElements.create('CARD_NUMBER', elementStyles);
                dateElement   = cloverElements.create('CARD_DATE', elementStyles);
                cvvElement    = cloverElements.create('CARD_CVV', elementStyles);
                postalElement = cloverElements.create('CARD_POSTAL_CODE', elementStyles);
                
                numElement.mount('#clover-number-field');
                dateElement.mount('#clover-date-field');
                cvvElement.mount('#clover-cvv-field');
                postalElement.mount('#clover-postal-field');
                
                window.history.pushState({}, '', window.location.origin + '/payments/clover/');
                if (typeof window.ccTogglePaymentCenterBackLink === 'function') {
                    window.ccTogglePaymentCenterBackLink(true);
                }
                
                if(document.getElementById('info-section')) document.getElementById('info-section').style.display = 'none'; 
                if(document.getElementById('payment-grid-layout')) document.getElementById('payment-grid-layout').classList.add('clover-active');
                if(document.getElementById('form-title')) {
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
                
                cloverActive = true;
                submitBtn.disabled = false;
                submitBtn.classList.add('btn-pay-now');
                btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');

            } catch(e) {
                showCloverError(__t('payment_center.api.connection_init_error', 'Could not initialize the secure payment session.'));
                submitBtn.disabled = false;
                if(typeof fallbackResetCallback === 'function') fallbackResetCallback();
            }

        } else {
            if (typeof originalInterceptor === 'function') {
                originalInterceptor(payload, submitBtn, btnText, event, fallbackResetCallback);
            }
        }
    };

    function showCloverError(msg) {
        const errDiv = document.getElementById('error-message');
        if(!errDiv) return;

        const turnstileExpiredMsg = __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.');
        const safeMsg = (typeof msg === 'string' && msg.trim() === turnstileExpiredMsg)
            ? turnstileExpiredMsg
            : __t('payment_center.api.payment_declined', 'Payment declined.');

        errDiv.style.display = 'block';
        errDiv.textContent = safeMsg;
    }
})();
</script>