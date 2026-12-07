<?php
/**
 * Example configuration for the payment portal.
 *
 * Copy this file to environment.php (git-ignored) and replace the
 * placeholder values with your own sandbox or production credentials.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'CC_PAYMENT_PORTAL_ENV' ) ) {
	define( 'CC_PAYMENT_PORTAL_ENV', 'sandbox' ); // 'sandbox' | 'production'
}
$cc_is_prod = ( 'production' === CC_PAYMENT_PORTAL_ENV );

// Notifications.
define( 'CC_PAYMENT_PORTAL_NOTIFICATIONS_EMAIL', 'payments@example.com' );
define( 'CC_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS', array( 'payments@example.com' ) );
define( 'CC_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_SUCCESS', array() );
define( 'CC_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT', array() );
define( 'CC_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_FAILED', array() );
define( 'CC_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT_FAILED', array() );

// Stripe.
define( 'STRIPE_TEST_PUBLISHABLE_KEY', 'pk_test_your_key_here' );
define( 'STRIPE_TEST_SECRET_KEY', 'sk_test_your_key_here' );

// Converge (Elavon).
define( 'CONVERGE_MERCHANT_ID', 'your-merchant-id' );
define( 'CONVERGE_USER_ID', 'your-user-id' );
define( 'CONVERGE_TERMINAL_PIN', 'your-terminal-pin' );
define( 'URL_CONVERGE_PROCESS', $cc_is_prod
	? 'https://api.convergepay.com/VirtualMerchant/process.do'
	: 'https://api.demo.convergepay.com/VirtualMerchantDemo/process.do' );

// Clover.
define( 'CLOVER_PUBLIC_KEY', 'your-clover-public-key' );
define( 'CLOVER_ACCESS_TOKEN', 'your-clover-access-token' );
define( 'CLOVER_MERCHANT_ID', 'your-clover-merchant-id' );
define( 'CC_CLOVER_CHARGES_URL', $cc_is_prod
	? 'https://scl.clover.com/v1/charges'
	: 'https://scl-sandbox.dev.clover.com/v1/charges' );

// Cloudflare Turnstile (these are Cloudflare's public "always passes" test keys).
define( 'CF_TURNSTILE_SITE_KEY', '1x00000000000000000000AA' );
define( 'CF_TURNSTILE_SECRET_KEY', '1x0000000000000000000000000000000AA' );
define( 'CF_TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify' );

// Surcharges (decimal, e.g. 0.035 = 3.5%).
define( 'CC_SURCHARGE_CREDIT_CARD', 0.035 );
define( 'CC_SURCHARGE_DEBIT_CARD', 0.0 );
define( 'CC_SURCHARGE_BNPL', 0.035 );
define( 'CC_SURCHARGE_ACH_WIRE', 0.0 );
define( 'CC_SURCHARGE_ZELLE', 0.0 );

// Internal URLs.
define( 'CC_PAYMENT_PORTAL_ORIGIN_URL', home_url( '/payments/' ) );
define( 'CC_STRIPE_PAYMENT_INTENTS_URL', 'https://api.stripe.com/v1/payment_intents' );
define( 'CC_ANET_ENDPOINT_URL', $cc_is_prod
	? 'https://api.authorize.net/xml/v1/request.api'
	: 'https://apitest.authorize.net/xml/v1/request.api' );
