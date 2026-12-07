<?php
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<script>
(function() {
    const stripe = Stripe('<?php echo defined("STRIPE_TEST_PUBLISHABLE_KEY") ? STRIPE_TEST_PUBLISHABLE_KEY : ""; ?>');
    const originalInterceptor = window.ccProcessInlineGateway;
    let elements = null;
    let cardElement = null; 
    let paymentElement = null; 
    let expressCheckoutElement = null;
    let stripeActive = false; 
    let activeClientSecret = null; 
    let activeMethod = null; 
    let activeRequestId = null;

    function resetStripeState() {
        try {
            if (cardElement && typeof cardElement.unmount === 'function') cardElement.unmount();
            if (paymentElement && typeof paymentElement.unmount === 'function') paymentElement.unmount();
            if (expressCheckoutElement && typeof expressCheckoutElement.unmount === 'function') expressCheckoutElement.unmount();
        } catch (e) {}

        cardElement = null;
        paymentElement = null;
        expressCheckoutElement = null;
        elements = null;
        stripeActive = false;
        activeClientSecret = null;
        activeMethod = null;
        activeRequestId = null;
    }

    window.addEventListener('cc:gateway-reset', resetStripeState);

    function getClientFullNameFromFormOrPayload(payload) {
        const firstName = (document.getElementById('first_name')?.value || payload.first_name || '').trim();
        const lastName = (document.getElementById('last_name')?.value || payload.last_name || '').trim();
        const fullName = (firstName + ' ' + lastName).trim();
        return fullName || payload.client_name || '';
    }

    function calculateStripeNotificationTotals(payload) {
        const amountApplied = parseFloat(payload.amount_applied || '0') || 0;
        const rates = window.ccPaymentGatewayRates || {};
        const method = payload.payment_method || '';
        const rate = parseFloat(rates[method] || 0) || 0;
        const shouldRoundFee = method === 'credit_card' || method === 'wallets' || method === 'bnpl';

        let feeAmount = amountApplied * (rate / 100);
        if (shouldRoundFee) {
            feeAmount = Math.round(feeAmount);
        }

        let totalAmount = amountApplied + feeAmount;
        if (shouldRoundFee) {
            totalAmount = Math.round(totalAmount);
        }

        return {
            amountApplied: amountApplied.toFixed(2),
            feePercent: rate.toFixed(2),
            feeAmount: feeAmount.toFixed(2),
            totalAmount: totalAmount.toFixed(2),
        };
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

    function handleTurnstileRenewalRequired(submitBtn, btnText, fallbackResetCallback, message) {
        if (window.turnstile && typeof window.turnstile.reset === 'function') {
            window.turnstile.reset();
        }

        const turnstileContainer = document.getElementById('turnstile-container');
        if (turnstileContainer) {
            turnstileContainer.style.display = '';
        }

        const errDiv = document.getElementById('error-message');
        if (errDiv) {
            errDiv.style.display = 'block';
            errDiv.textContent = message || __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.');
        }

        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.style.display = 'block';
        }

        if (btnText) {
            btnText.innerHTML = __t('payment_center.hub.btn_proceed', 'Proceed to Payment');
        }

        if (typeof fallbackResetCallback === 'function') {
            fallbackResetCallback();
        }
    }

    async function notifyStripeResult(payload, status, message, gatewayResponse) {
        const totals = calculateStripeNotificationTotals(payload);

        try {
            await fetch('/wp-json/payment-portal/v1/notify-payment-result', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    gateway: 'stripe',
                    event: 'payment_result',
                    status: status,
                    request_id: activeRequestId || '',
                    transaction_id: gatewayResponse && gatewayResponse.id ? gatewayResponse.id : '',
                    client_name: getClientFullNameFromFormOrPayload(payload),
                    first_name: payload.first_name || '',
                    last_name: payload.last_name || '',
                    email: payload.email || '',
                    phone: payload.phone || '',
                    itinerary_number: payload.itinerary_number || '',
                    payment_method: payload.payment_method || '',
                    payment_type: payload.payment_type || '',
                    amount_applied: totals.amountApplied,
                    fee_percent: totals.feePercent,
                    fee_amount: totals.feeAmount,
                    total_amount: totals.totalAmount,
                    message: message || '',
                    gateway_response: gatewayResponse || {},
                })
            });
        } catch (e) {}
    }

    window.ccProcessInlineGateway = async function(payload, submitBtn, btnText, event, fallbackResetCallback) {
        if (stripeActive && !document.getElementById('stripe-gate-container')) {
            resetStripeState();
        }

        if (stripeActive && activeClientSecret) {
            submitBtn.disabled = true;
            btnText.innerHTML = __t('payment_workflow.processing', 'Processing secure transaction.');

            if (activeMethod === 'wallets') {
                const errDiv = document.getElementById('error-message');
                if(errDiv) {
                    errDiv.style.display = 'block';
                    errDiv.textContent = __t('payment_workflow.wallet_selection_error', 'Please select one of the payment wallet buttons above.');
                }
                submitBtn.disabled = false;
                btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
                return;
            }

            if (activeMethod === 'credit_card' && cardElement) {
                const { paymentIntent, error } = await stripe.confirmCardPayment(activeClientSecret, {
                    return_url: window.location.origin + '/payments/?step=thank-you',
                    payment_method: {
                        card: cardElement,
                        billing_details: {
                            name: getClientFullNameFromFormOrPayload(payload),
                            email: document.getElementById('email')?.value || '',
                            phone: document.getElementById('phone')?.value || ''
                        }
                    }
                });

                if (error) {
                    await notifyStripeResult(payload, 'failed', error.message, error);
                    handleStripeError(error.message, submitBtn, btnText, fallbackResetCallback);
                } else if (paymentIntent && paymentIntent.status === 'succeeded') {
                    await notifyStripeResult(payload, 'success', 'Stripe payment succeeded.', paymentIntent);
                    window.location.href = window.location.origin + '/payments/?step=thank-you';
                }
            } else if (activeMethod === 'bnpl' && paymentElement) {
                const { error, paymentIntent } = await stripe.confirmPayment({
                    elements,
                    redirect: 'if_required',
                    confirmParams: {
                        return_url: window.location.origin + '/payments/?step=thank-you',
                        billing_details: {
                            name: getClientFullNameFromFormOrPayload(payload),
                            email: document.getElementById('email')?.value || '',
                            phone: document.getElementById('phone')?.value || ''
                        }
                    }
                });

                if (error) {
                    await notifyStripeResult(payload, 'failed', error.message, error);
                    handleStripeError(error.message, submitBtn, btnText, fallbackResetCallback);
                } else if (paymentIntent && paymentIntent.status === 'succeeded') {
                    await notifyStripeResult(payload, 'success', 'Stripe payment succeeded.', paymentIntent);
                    window.location.href = window.location.origin + '/payments/?step=thank-you';
                }
            }
            return;
        }

        const isStripeTarget = (payload.payment_method === 'bnpl') || 
                               (payload.payment_method === 'credit_card' && payload.payment_type === 'addons') || 
                               (payload.payment_method === 'wallets');

        if (isStripeTarget) {
            try {
                const latestTurnstileToken = getLatestTurnstileToken();
                if (!latestTurnstileToken) {
                    handleTurnstileRenewalRequired(
                        submitBtn,
                        btnText,
                        fallbackResetCallback,
                        __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.')
                    );
                    return;
                }

                const initPayload = Object.assign({}, payload, {
                    turnstile_token: latestTurnstileToken
                });

                submitBtn.disabled = true;
                btnText.innerHTML = __t('payment_workflow.initializing', 'Initializing secure connection...');

                const intentResponse = await fetch('/wp-json/payment-portal/v1/create-intent', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(initPayload)
                });

                const intentResult = await intentResponse.json();
                const backendCode = (intentResult && intentResult.code) ? String(intentResult.code) : '';

                if (backendCode === 'turnstile_required' || backendCode === 'turnstile_failed' || backendCode === 'turnstile_verify_error') {
                    handleTurnstileRenewalRequired(
                        submitBtn,
                        btnText,
                        fallbackResetCallback,
                        __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.')
                    );
                    return;
                }

                if ( intentResult.success && intentResult.client_secret ) {
                    
                    activeClientSecret = intentResult.client_secret;
                    activeMethod = payload.payment_method; 
                    activeRequestId = intentResult.request_id || null;
                    
                    const holder = document.getElementById('stripe-dynamic-holder');
                    if (holder) {
                        if (activeMethod === 'credit_card') {
                            holder.innerHTML = `
                                <div id="stripe-gate-container" class="payment-terminal-container">
                                    <h4 id="stripe-terminal-title" class="payment-terminal-container__title"></h4>
                                    <div id="stripe-express-checkout-element"></div> 
                                    <div id="stripe-card-element" class="stripe-custom-input"></div>
                                </div>
                            `;
                            document.getElementById('stripe-terminal-title').innerText = __t('payment_workflow.terminal_title', 'Secure Card Terminal');
                        } else if (activeMethod === 'bnpl') {
                            holder.innerHTML = `
                                <div id="stripe-gate-container" class="payment-terminal-container">
                                    <h4 id="stripe-terminal-title" class="payment-terminal-container__title"></h4>
                                    <div id="stripe-payment-element"></div>
                                </div>
                            `;
                            document.getElementById('stripe-terminal-title').innerText = __t('payment_workflow.bnpl_title', 'Installments Terminal (Klarna / Affirm)');
                        } else if (activeMethod === 'wallets') {
                            holder.innerHTML = `
                                <div id="stripe-gate-container" class="payment-terminal-container">
                                    <h4 id="stripe-terminal-title" class="payment-terminal-container__title"></h4>
                                    <div id="stripe-express-checkout-element"></div>
                                </div>
                            `;
                            document.getElementById('stripe-terminal-title').innerText = __t('payment_workflow.wallet_title', 'Express Wallet Connection (Apple Pay / Google Pay)');
                        }
                    }

                    elements = stripe.elements({ clientSecret: activeClientSecret });

                    if (activeMethod === 'credit_card' || activeMethod === 'wallets') {
                        
                        expressCheckoutElement = elements.create('expressCheckout', {
                            buttonHeight: 44,
                            buttonTheme: { applePay: 'black', googlePay: 'black' }
                        });
                        expressCheckoutElement.mount('#stripe-express-checkout-element');

                        expressCheckoutElement.on('confirm', async (event) => {
                            const { error, paymentIntent } = await stripe.confirmPayment({
                                elements,
                                redirect: 'if_required',
                                confirmParams: {
                                    return_url: window.location.origin + '/payments/?step=thank-you',
                                },
                            });
                            if (error) {
                                await notifyStripeResult(payload, 'failed', error.message, error);
                                handleStripeError(error.message, submitBtn, btnText, fallbackResetCallback);
                            } else if (paymentIntent && paymentIntent.status === 'succeeded') {
                                await notifyStripeResult(payload, 'success', 'Stripe payment succeeded.', paymentIntent);
                                window.location.href = window.location.origin + '/payments/?step=thank-you';
                            }
                        });

                        if (activeMethod === 'credit_card') {
                            cardElement = elements.create('card', {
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
                            cardElement.mount('#stripe-card-element');
                        } else {
                            submitBtn.style.display = 'none';
                        }

                    } else if (activeMethod === 'bnpl') {
                        paymentElement = elements.create('payment', {
                            wallets: { applePay: 'never', googlePay: 'never' }
                        });
                        paymentElement.mount('#stripe-payment-element');
                    }

                    window.history.pushState({}, '', window.location.origin + '/payments/stripe/');
                    if (typeof window.ccTogglePaymentCenterBackLink === 'function') {
                        window.ccTogglePaymentCenterBackLink(true);
                    }

                    if(document.getElementById('info-section')) document.getElementById('info-section').style.display = 'none';
                    if(document.getElementById('payment-grid-layout')) document.getElementById('payment-grid-layout').classList.add('stripe-active');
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
                    
                    stripeActive = true;
                    if (activeMethod !== 'wallets') {
                        submitBtn.disabled = false;
                        submitBtn.classList.add('btn-pay-now');
                        btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
                    }

                } else {
                    throw new Error(intentResult.message || __t('payment_center.api.activation_mismatch', 'Payment activation mismatch.'));
                }
            } catch (err) {
                handleStripeError(err.message || __t('payment_center.api.connection_error', 'Error connecting to the payment service.'), submitBtn, btnText, fallbackResetCallback);
            }
        } else {
            if (typeof originalInterceptor === 'function') {
                originalInterceptor(payload, submitBtn, btnText, event, fallbackResetCallback);
            }
        }
    };

    function handleStripeError(msg, submitBtn, btnText, fallbackResetCallback) {
        const turnstileExpiredMsg = __t('payment_center.api.turnstile_expired', 'Security validation expired. Please complete it again to continue.');
        const walletSelectionMsg = __t('payment_workflow.wallet_selection_error', 'Please select one of the payment wallet buttons above.');
        let safeMsg = __t('payment_center.api.payment_declined', 'Payment declined.');

        if (typeof msg === 'string') {
            if (msg.trim() === turnstileExpiredMsg) {
                safeMsg = turnstileExpiredMsg;
            } else if (msg.trim() === walletSelectionMsg) {
                safeMsg = walletSelectionMsg;
            }
        }

        const errDiv = document.getElementById('error-message');
        if(errDiv) {
            errDiv.style.display = 'block';
            errDiv.textContent = safeMsg;
        }
        submitBtn.disabled = false;
        submitBtn.style.display = 'block';
        btnText.innerHTML = __t('payment_workflow.btn_pay_now', 'Authorize & Pay Now');
        if(typeof fallbackResetCallback === 'function') fallbackResetCallback();
    }
})();
</script>