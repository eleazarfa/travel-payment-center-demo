<?php
/**
 * testing functions and definitions
 *
 * @link https://developer.wordpress.org/themes/basics/theme-functions/
 *
 * @package testing
 */

if ( ! defined( '_S_VERSION' ) ) {
    define( '_S_VERSION', '1.0.0' );
}

/**
 * Theme setup.
 */
function testing_setup() {
    load_theme_textdomain( 'testing', get_template_directory() . '/languages' );
    add_theme_support( 'automatic-feed-links' );
    add_theme_support( 'title-tag' );
    add_theme_support( 'post-thumbnails' );

    register_nav_menus( array(
        'menu-1' => esc_html__( 'Primary', 'testing' ),
    ) );

    add_theme_support( 'html5', array(
        'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script',
    ) );
}
add_action( 'after_setup_theme', 'testing_setup' );

/**
 * Return localized payment-portal strings for the active language.
 */
function tp_get_payment_portal_strings( $lang = '' ) {
    if ( empty( $lang ) ) {
        $lang = function_exists( 'pll_current_language' ) ? pll_current_language() : 'en';
    }

    if ( empty( $lang ) ) {
        $lang = 'en';
    }

    $json_path = get_template_directory() . "/payment-portal/assets/languages/{$lang}.json";
    $localized_strings = array();

    if ( file_exists( $json_path ) ) {
        $json_content = file_get_contents( $json_path );
        if ( $json_content !== false ) {
            $decoded = json_decode( $json_content, true );
            if ( is_array( $decoded ) ) {
                $localized_strings = $decoded;
            }
        }
    }

    return $localized_strings;
}

/**
 * Resolve a dot-path translation key from the localized portal JSON.
 */
function tp_payment_portal_translate( $path, $fallback = '', $strings = null ) {
    if ( null === $strings ) {
        $strings = tp_get_payment_portal_strings();
    }

    $keys = explode( '.', $path );
    $current = $strings;

    foreach ( $keys as $key ) {
        if ( ! is_array( $current ) || ! array_key_exists( $key, $current ) ) {
            return $fallback;
        }

        $current = $current[ $key ];
    }

    return $current;
}

/**
 * Backward-compatible alias used by existing templates.
 */
function __t_php( $path, $fallback = '', $strings = null ) {
    return tp_payment_portal_translate( $path, $fallback, $strings );
}

$tp_portal_env_file = get_template_directory() . '/payment-portal/environment.php';
if ( ! file_exists( $tp_portal_env_file ) ) {
    // Fall back to the example config so the demo runs out of the box.
    $tp_portal_env_file = get_template_directory() . '/payment-portal/environment.example.php';
}
require_once $tp_portal_env_file;

if ( ! defined( 'TP_SURCHARGE_DEBIT_CARD' ) ) {
    define( 'TP_SURCHARGE_DEBIT_CARD', 0.0 );
}

// Payment portal query vars.
function tp_payment_portal_query_vars( $vars ) {
    $vars[] = 'payment_step';
    return $vars;
}
add_filter( 'query_vars', 'tp_payment_portal_query_vars' );

function tp_payment_portal_rewrite_rules() {
    add_rewrite_rule('^payments/(wire|zelle|client-agreement)/?', 'index.php?pagename=payments&payment_step=$matches[1]', 'top');
    /* add_rewrite_rule('^payments/(stripe|clover|converge|debit)/?', 'index.php?pagename=payments', 'top'); */
}
add_action( 'init', 'tp_payment_portal_rewrite_rules' );

// Payment portal REST endpoints.
add_action( 'rest_api_init', function () {
    register_rest_route( 'payment-portal/v1', '/create-intent', array(
        'methods'             => 'POST',
        'callback'            => 'tp_create_stripe_payment_intent',
        'permission_callback' => '__return_true',
    ));

    register_rest_route( 'payment-portal/v1', '/create-clover-charge', array(
        'methods'             => 'POST',
        'callback'            => 'tp_handle_clover_charge',
        'permission_callback' => '__return_true',
    ));

    register_rest_route( 'payment-portal/v1', '/create-converge-charge', array(
        'methods' => 'POST', 'callback' => 'tp_handle_converge_charge', 'permission_callback' => '__return_true'
    ));

    /* register_rest_route( 'payment-portal/v1', '/create-debit-charge', array(
        'methods'             => 'POST',
        'callback'            => 'tp_handle_debit_charge',
        'permission_callback' => '__return_true',
    )); */

    register_rest_route( 'payment-portal/v1', '/notify-payment-result', array(
        'methods'             => 'POST',
        'callback'            => 'tp_handle_payment_result_notification',
        'permission_callback' => '__return_true',
    ));
});

function tp_verify_turnstile_request( WP_REST_Request $request, array $params ) {
    $secret_key = defined( 'CF_TURNSTILE_SECRET_KEY' ) ? trim( CF_TURNSTILE_SECRET_KEY ) : '';
    if ( empty( $secret_key ) ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.turnstile_not_configured', 'Security validation is not configured.' );
        return new WP_Error( 'turnstile_not_configured', $msg, array( 'status' => 500 ) );
    }

    $turnstile_token = isset( $params['turnstile_token'] ) ? sanitize_text_field( $params['turnstile_token'] ) : '';
    if ( empty( $turnstile_token ) ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.turnstile_required', 'Please complete the security challenge before submitting.' );
        return new WP_Error( 'turnstile_required', $msg, array( 'status' => 400 ) );
    }

    $forwarded_for = $request->get_header( 'x-forwarded-for' );
    $remote_ip = '';
    if ( ! empty( $forwarded_for ) ) {
        $remote_ip = trim( explode( ',', $forwarded_for )[0] );
    } elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
        $remote_ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
    }

    $verify_response = wp_remote_post( defined( 'CF_TURNSTILE_VERIFY_URL' ) ? CF_TURNSTILE_VERIFY_URL : 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
        'timeout' => 10,
        'body'    => array(
            'secret'   => $secret_key,
            'response' => $turnstile_token,
            'remoteip' => $remote_ip,
        ),
    ));

    if ( is_wp_error( $verify_response ) ) {
        return new WP_Error( 'turnstile_verify_error', $verify_response->get_error_message(), array( 'status' => 500 ) );
    }

    $verify_body = json_decode( wp_remote_retrieve_body( $verify_response ), true );
    $is_valid = is_array( $verify_body ) && ! empty( $verify_body['success'] );

    if ( ! $is_valid ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.turnstile_failed', 'Security validation failed. Please try again.' );
        return new WP_Error( 'turnstile_failed', $msg, array( 'status' => 400 ) );
    }

    return true;
}

function tp_payment_portal_notification_recipient() {
    $configured = defined( 'TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAIL' ) ? sanitize_email( TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAIL ) : '';
    if ( ! empty( $configured ) && is_email( $configured ) ) {
        return $configured;
    }

    $admin_email = sanitize_email( get_option( 'admin_email' ) );
    if ( ! empty( $admin_email ) && is_email( $admin_email ) ) {
        return $admin_email;
    }

    return '';
}

function tp_payment_portal_parse_notification_emails( $configured_list ) {
    $recipients = array();

    if ( is_string( $configured_list ) ) {
        $configured_list = preg_split( '/[,;]+/', $configured_list );
    }

    if ( ! is_array( $configured_list ) ) {
        return $recipients;
    }

    foreach ( $configured_list as $recipient ) {
        $email = sanitize_email( (string) $recipient );
        if ( ! empty( $email ) && is_email( $email ) ) {
            $recipients[] = $email;
        }
    }

    return $recipients;
}

function tp_payment_portal_notification_recipients( $status = '' ) {
    $recipients = array();
    $normalized_status = strtoupper( sanitize_text_field( (string) $status ) );

    if ( 'SUCCESS' === $normalized_status && defined( 'TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_SUCCESS' ) ) {
        $recipients = tp_payment_portal_parse_notification_emails( TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_SUCCESS );
    } elseif ( 'ATTEMPT' === $normalized_status ) {
        if ( defined( 'TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT' ) ) {
            $recipients = tp_payment_portal_parse_notification_emails( TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT );
        }

        if ( empty( $recipients ) && defined( 'TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT_FAILED' ) ) {
            $recipients = tp_payment_portal_parse_notification_emails( TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT_FAILED );
        }
    } elseif ( 'FAILED' === $normalized_status ) {
        if ( defined( 'TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_FAILED' ) ) {
            $recipients = tp_payment_portal_parse_notification_emails( TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_FAILED );
        }

        if ( empty( $recipients ) && defined( 'TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT_FAILED' ) ) {
            $recipients = tp_payment_portal_parse_notification_emails( TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT_FAILED );
        }
    }

    if ( empty( $recipients ) && defined( 'TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS' ) ) {
        $recipients = tp_payment_portal_parse_notification_emails( TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS );
    }

    if ( empty( $recipients ) ) {
        $legacy_recipient = tp_payment_portal_notification_recipient();
        if ( ! empty( $legacy_recipient ) ) {
            $recipients[] = $legacy_recipient;
        }
    }

    $recipients = array_values( array_unique( $recipients ) );

    if ( empty( $recipients ) ) {
        $admin_email = sanitize_email( get_option( 'admin_email' ) );
        if ( ! empty( $admin_email ) && is_email( $admin_email ) ) {
            $recipients[] = $admin_email;
        }
    }

    return $recipients;
}

function tp_payment_portal_format_notification_value( $value ) {
    if ( is_array( $value ) || is_object( $value ) ) {
        return wp_json_encode( $value, JSON_UNESCAPED_SLASHES );
    }

    if ( '' === $value || null === $value ) {
        return '-';
    }

    return (string) $value;
}

function tp_payment_portal_build_notification_html( $subject, array $detail_rows, $payload_json, $gateway_response_json ) {
    $rows_html = '';

    foreach ( $detail_rows as $label => $value ) {
        $rows_html .= '<tr>';
        $rows_html .= '<td style="padding:8px 10px;border-bottom:1px solid #e5e7eb;font-weight:600;color:#0f172a;width:220px;">' . esc_html( (string) $label ) . '</td>';
        $rows_html .= '<td style="padding:8px 10px;border-bottom:1px solid #e5e7eb;color:#334155;">' . esc_html( tp_payment_portal_format_notification_value( $value ) ) . '</td>';
        $rows_html .= '</tr>';
    }

    $payload_json = empty( $payload_json ) ? '{}' : $payload_json;
    $gateway_response_json = empty( $gateway_response_json ) ? '{}' : $gateway_response_json;

    $html  = '<div style="font-family:Arial,Helvetica,sans-serif;background:#f8fafc;padding:24px;color:#0f172a;">';
    $html .= '<div style="max-width:900px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">';
    $html .= '<div style="padding:18px 20px;background:#0f172a;color:#ffffff;">';
    $html .= '<h2 style="margin:0;font-size:18px;line-height:1.3;">' . esc_html( $subject ) . '</h2>';
    $html .= '</div>';
    $html .= '<div style="padding:20px;">';
    $html .= '<h3 style="margin:0 0 10px 0;font-size:15px;color:#0f172a;">Payment Summary</h3>';
    $html .= '<table style="width:100%;border-collapse:collapse;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;">' . $rows_html . '</table>';
    $html .= '<h3 style="margin:20px 0 10px 0;font-size:15px;color:#0f172a;">Payload (sanitized)</h3>';
    $html .= '<pre style="margin:0;background:#0b1220;color:#d1d5db;padding:12px;border-radius:8px;white-space:pre-wrap;word-break:break-word;font-size:12px;line-height:1.45;">' . esc_html( $payload_json ) . '</pre>';
    $html .= '<h3 style="margin:20px 0 10px 0;font-size:15px;color:#0f172a;">Gateway Response (sanitized)</h3>';
    $html .= '<pre style="margin:0;background:#0b1220;color:#d1d5db;padding:12px;border-radius:8px;white-space:pre-wrap;word-break:break-word;font-size:12px;line-height:1.45;">' . esc_html( $gateway_response_json ) . '</pre>';
    $html .= '</div>';
    $html .= '</div>';
    $html .= '</div>';

    return $html;
}

function tp_payment_portal_mask_value( $value, $visible_tail = 4 ) {
    $value = (string) $value;
    $length = strlen( $value );

    if ( $length <= 0 ) {
        return '';
    }

    if ( $length <= $visible_tail ) {
        return str_repeat( '*', $length );
    }

    return str_repeat( '*', $length - $visible_tail ) . substr( $value, -$visible_tail );
}

function tp_payment_portal_sanitize_notification_payload( $data ) {
    if ( is_object( $data ) ) {
        $data = (array) $data;
    }

    if ( ! is_array( $data ) ) {
        return $data;
    }

    $sanitized = array();

    foreach ( $data as $key => $value ) {
        $normalized_key = strtolower( (string) $key );

        if ( is_array( $value ) || is_object( $value ) ) {
            $sanitized[ $key ] = tp_payment_portal_sanitize_notification_payload( $value );
            continue;
        }

        if ( in_array( $normalized_key, array( 'card_cvv', 'ssl_cvv2cvc2', 'ssl_pin' ), true ) ) {
            $sanitized[ $key ] = '[redacted]';
            continue;
        }

        if ( in_array( $normalized_key, array( 'card_number', 'ssl_card_number' ), true ) ) {
            $sanitized[ $key ] = tp_payment_portal_mask_value( $value, 4 );
            continue;
        }

        if ( in_array( $normalized_key, array( 'clover_token', 'turnstile_token', 'payment_method_id', 'client_secret' ), true ) ) {
            $sanitized[ $key ] = tp_payment_portal_mask_value( $value, 6 );
            continue;
        }

        $sanitized[ $key ] = $value;
    }

    return $sanitized;
}

function tp_payment_portal_detect_client_ip() {
    $headers = array(
        isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) : '',
        isset( $_SERVER['HTTP_TRUE_CLIENT_IP'] ) ? wp_unslash( $_SERVER['HTTP_TRUE_CLIENT_IP'] ) : '',
        isset( $_SERVER['HTTP_X_REAL_IP'] ) ? wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) : '',
        isset( $_SERVER['HTTP_CLIENT_IP'] ) ? wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) : '',
        isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) : '',
        isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '',
    );

    foreach ( $headers as $header ) {
        if ( empty( $header ) ) {
            continue;
        }

        foreach ( explode( ',', $header ) as $part ) {
            $candidate = trim( sanitize_text_field( $part ) );
            if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
                return $candidate;
            }
        }
    }

    return '';
}

function tp_payment_portal_format_subject_value( $value ) {
    $value = trim( (string) $value );
    if ( '' === $value ) {
        return '';
    }

    $value = str_replace( '_', ' ', $value );
    $value = preg_replace( '/\s+/', ' ', $value );

    return ucwords( strtolower( $value ) );
}

function tp_payment_portal_build_notification_subject( $status, $gateway, $event, array $context = array() ) {
    $status = strtoupper( sanitize_text_field( (string) $status ) );
    $gateway = strtoupper( sanitize_text_field( (string) $gateway ) );
    $event = strtoupper( sanitize_text_field( (string) $event ) );

    $client_name = isset( $context['client_name'] ) ? trim( sanitize_text_field( (string) $context['client_name'] ) ) : '';
    $itinerary = isset( $context['itinerary_number'] ) ? trim( sanitize_text_field( (string) $context['itinerary_number'] ) ) : '';
    $payment_method = isset( $context['payment_method'] ) ? trim( sanitize_text_field( (string) $context['payment_method'] ) ) : '';
    $payment_type = isset( $context['payment_type'] ) ? trim( sanitize_text_field( (string) $context['payment_type'] ) ) : '';
    $transaction_id = isset( $context['transaction_id'] ) ? trim( sanitize_text_field( (string) $context['transaction_id'] ) ) : '';
    $fee_amount = isset( $context['fee_amount'] ) ? trim( (string) $context['fee_amount'] ) : '';
    $amount_applied = isset( $context['amount_applied'] ) ? trim( (string) $context['amount_applied'] ) : '';

    $payment_method_label = '';
    if ( '' !== $payment_method ) {
        switch ( strtolower( $payment_method ) ) {
            case 'debit_card':
                $payment_method_label = 'DEBIT';
                break;
            case 'credit_card':
                $payment_method_label = 'CREDIT';
                break;
            case 'wallets':
                $payment_method_label = 'WALLETS';
                break;
            case 'bnpl':
                $payment_method_label = 'BNPL';
                break;
            default:
                $payment_method_label = strtoupper( $payment_method );
        }
    }

    $payment_type_label = '';
    if ( '' !== $payment_type ) {
        $payment_type_label = tp_payment_portal_format_subject_value( $payment_type );
    }

    $amount_label = '';
    if ( '' !== $amount_applied ) {
        $numeric_amount = floatval( $amount_applied );
        if ( is_numeric( $amount_applied ) && $numeric_amount >= 0 ) {
            $amount_label = '$' . number_format( $numeric_amount, 0, '.', ',' );
        } else {
            $amount_label = $amount_applied;
        }
    }

    $fee_label = '';
    if ( '' !== $fee_amount ) {
        $numeric_fee = floatval( $fee_amount );
        if ( is_numeric( $fee_amount ) && $numeric_fee >= 0 ) {
            $fee_label = '$' . number_format( $numeric_fee, 0, '.', ',' );
        } else {
            $fee_label = $fee_amount;
        }
    }

    $subject_parts = array();

    if ( '' !== $client_name ) {
        $subject_parts[] = $client_name;
    }

    if ( '' !== $itinerary ) {
        $subject_parts[] = 'Itinerary ' . $itinerary;
    }

    if ( '' !== $payment_method_label ) {
        $subject_parts[] = $payment_method_label;
    }

    if ( '' !== $amount_label ) {
        $subject_parts[] = $amount_label;
    }

    if ( '' !== $payment_type_label ) {
        $subject_parts[] = $payment_type_label;
    }

    if ( '' !== $gateway ) {
        $subject_parts[] = $gateway;
    }

    if ( '' !== $fee_label ) {
        $subject_parts[] = 'Fee ' . $fee_label;
    }

    if ( '' !== $transaction_id ) {
        $subject_parts[] = $transaction_id;
    }

    if ( empty( $subject_parts ) ) {
        $subject = '[Payment Portal] [' . $status . '] [' . $gateway . '] ' . $event;
        if ( ! empty( $itinerary ) ) {
            $subject .= ' Itinerary ' . $itinerary;
        }

        return $subject;
    }

    return implode( ' ', $subject_parts );
}

function tp_payment_portal_send_notification( $gateway, $event, $status, array $context = array() ) {
    $gateway = strtoupper( sanitize_text_field( (string) $gateway ) );
    $event   = strtoupper( sanitize_text_field( (string) $event ) );
    $status  = strtoupper( sanitize_text_field( (string) $status ) );

    $recipients = tp_payment_portal_notification_recipients( $status );
    if ( empty( $recipients ) ) {
        return false;
    }

    $payload = isset( $context['payload'] ) ? tp_payment_portal_sanitize_notification_payload( $context['payload'] ) : array();
    $gateway_response = isset( $context['gateway_response'] ) ? tp_payment_portal_sanitize_notification_payload( $context['gateway_response'] ) : array();

    $itinerary = isset( $context['itinerary_number'] ) ? sanitize_text_field( (string) $context['itinerary_number'] ) : '';
    $subject = tp_payment_portal_build_notification_subject( $status, $gateway, $event, array(
        'client_name'      => isset( $context['client_name'] ) ? sanitize_text_field( (string) $context['client_name'] ) : '',
        'itinerary_number' => $itinerary,
        'payment_method'   => isset( $context['payment_method'] ) ? sanitize_text_field( (string) $context['payment_method'] ) : '',
        'payment_type'     => isset( $context['payment_type'] ) ? sanitize_text_field( (string) $context['payment_type'] ) : '',
        'amount_applied'   => isset( $context['amount_applied'] ) ? (string) $context['amount_applied'] : '',
        'fee_amount'       => isset( $context['fee_amount'] ) ? (string) $context['fee_amount'] : '',
        'transaction_id'   => isset( $context['transaction_id'] ) ? sanitize_text_field( (string) $context['transaction_id'] ) : '',
    ) );

    $detail_rows = array(
        'Environment'      => defined( 'TP_PAYMENT_PORTAL_ENV' ) ? TP_PAYMENT_PORTAL_ENV : 'unknown',
        'Gateway'          => $gateway,
        'Event'            => $event,
        'Status'           => $status,
        'Request ID'       => isset( $context['request_id'] ) ? sanitize_text_field( (string) $context['request_id'] ) : wp_generate_uuid4(),
        'Timestamp (UTC)'  => gmdate( 'Y-m-d H:i:s' ),
        'Client IP'        => tp_payment_portal_detect_client_ip(),
        'User Agent'       => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
        'Client Name'      => isset( $context['client_name'] ) ? sanitize_text_field( (string) $context['client_name'] ) : '',
        'Email'            => isset( $context['email'] ) ? sanitize_email( $context['email'] ) : '',
        'Phone'            => isset( $context['phone'] ) ? sanitize_text_field( (string) $context['phone'] ) : '',
        'Itinerary Number' => $itinerary,
        'Payment Method'   => isset( $context['payment_method'] ) ? sanitize_text_field( (string) $context['payment_method'] ) : '',
        'Payment Type'     => isset( $context['payment_type'] ) ? sanitize_text_field( (string) $context['payment_type'] ) : '',
        'Amount Applied'   => isset( $context['amount_applied'] ) ? (string) $context['amount_applied'] : '',
        'Fee Percent'      => isset( $context['fee_percent'] ) ? (string) $context['fee_percent'] : '',
        'Fee Amount'       => isset( $context['fee_amount'] ) ? (string) $context['fee_amount'] : '',
        'Total Amount'     => isset( $context['total_amount'] ) ? (string) $context['total_amount'] : '',
        'Transaction ID'   => isset( $context['transaction_id'] ) ? sanitize_text_field( (string) $context['transaction_id'] ) : '',
        'Message'          => isset( $context['message'] ) ? sanitize_text_field( (string) $context['message'] ) : '',
    );

    $payload_json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
    $gateway_response_json = wp_json_encode( $gateway_response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
    $html_message = tp_payment_portal_build_notification_html( $subject, $detail_rows, $payload_json, $gateway_response_json );

    return wp_mail(
        $recipients,
        $subject,
        $html_message,
        array( 'Content-Type: text/html; charset=UTF-8' )
    );
}

function tp_handle_payment_result_notification( WP_REST_Request $request ) {
    $params = $request->get_json_params();

    $gateway = isset( $params['gateway'] ) ? sanitize_text_field( $params['gateway'] ) : 'stripe';
    $event = isset( $params['event'] ) ? sanitize_text_field( $params['event'] ) : 'payment_result';
    $status = isset( $params['status'] ) ? sanitize_text_field( $params['status'] ) : 'unknown';

    tp_payment_portal_send_notification( $gateway, $event, $status, array(
        'request_id'       => isset( $params['request_id'] ) ? sanitize_text_field( $params['request_id'] ) : wp_generate_uuid4(),
        'payload'          => $params,
        'gateway_response' => isset( $params['gateway_response'] ) ? $params['gateway_response'] : array(),
        'transaction_id'   => isset( $params['transaction_id'] ) ? sanitize_text_field( $params['transaction_id'] ) : '',
        'client_name'      => isset( $params['client_name'] ) ? sanitize_text_field( $params['client_name'] ) : '',
        'email'            => isset( $params['email'] ) ? sanitize_email( $params['email'] ) : '',
        'phone'            => isset( $params['phone'] ) ? sanitize_text_field( $params['phone'] ) : '',
        'itinerary_number' => isset( $params['itinerary_number'] ) ? sanitize_text_field( $params['itinerary_number'] ) : '',
        'payment_method'   => isset( $params['payment_method'] ) ? sanitize_text_field( $params['payment_method'] ) : '',
        'payment_type'     => isset( $params['payment_type'] ) ? sanitize_text_field( $params['payment_type'] ) : '',
        'amount_applied'   => isset( $params['amount_applied'] ) ? (string) $params['amount_applied'] : '',
        'fee_percent'      => isset( $params['fee_percent'] ) ? (string) $params['fee_percent'] : '',
        'fee_amount'       => isset( $params['fee_amount'] ) ? (string) $params['fee_amount'] : '',
        'total_amount'     => isset( $params['total_amount'] ) ? (string) $params['total_amount'] : '',
        'message'          => isset( $params['message'] ) ? sanitize_text_field( $params['message'] ) : '',
    ) );

    return rest_ensure_response( array( 'success' => true ) );
}

function tp_create_stripe_payment_intent( WP_REST_Request $request ) {
    $params = $request->get_json_params();
    $request_id = wp_generate_uuid4();

    tp_payment_portal_send_notification( 'stripe', 'intent_attempt', 'attempt', array(
        'request_id'       => $request_id,
        'payload'          => $params,
        'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
        'email'            => isset( $params['email'] ) ? $params['email'] : '',
        'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
        'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
        'payment_method'   => isset( $params['payment_method'] ) ? $params['payment_method'] : '',
        'payment_type'     => isset( $params['payment_type'] ) ? $params['payment_type'] : '',
    ) );

    $turnstile_verification = tp_verify_turnstile_request( $request, $params );
    if ( is_wp_error( $turnstile_verification ) ) {
        tp_payment_portal_send_notification( 'stripe', 'intent_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => array( 'code' => $turnstile_verification->get_error_code() ),
            'message'          => $turnstile_verification->get_error_message(),
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => isset( $params['payment_method'] ) ? $params['payment_method'] : '',
            'payment_type'     => isset( $params['payment_type'] ) ? $params['payment_type'] : '',
        ) );
        return $turnstile_verification;
    }

    $amount_applied = floatval( $params['amount_applied'] );
    $payment_method = sanitize_text_field( $params['payment_method'] ); 
    $payment_type   = sanitize_text_field( $params['payment_type'] );
    
    if ( $amount_applied <= 0 ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.invalid_amount', 'Amount must be greater than zero.' );
        tp_payment_portal_send_notification( 'stripe', 'intent_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $msg,
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => $payment_method,
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
        ) );
        return new WP_Error( 'invalid_amount', $msg, array( 'status' => 400 ) );
    }

    $rate_percentage = 0.0;
    $processor_destination = 'Stripe Core Gateway';
    $payment_types_allowed = array( 'card' );

    if ( $payment_method === 'credit_card' || $payment_method === 'wallets' ) {
        $rate_percentage = floatval( TP_SURCHARGE_CREDIT_CARD );
        $processor_destination = 'Stripe Credit Card/Express Wallet Processing';
        $payment_types_allowed = array( 'card' ); // Stripe Elements wallets require card payment method type.
    } elseif ( $payment_method === 'bnpl' ) {
        $rate_percentage = floatval( TP_SURCHARGE_BNPL );
        $processor_destination = 'Stripe Affirm/Klarna BNPL API';
        $payment_types_allowed = array( 'klarna', 'affirm' );
    }

    $fee_amount    = round( $amount_applied * ( $rate_percentage / 100 ) );
    $total_payment = round( $amount_applied + $fee_amount );
    $stripe_amount_cents = intval( round( $total_payment * 100 ) );

    $secret_key = defined('STRIPE_TEST_SECRET_KEY') ? STRIPE_TEST_SECRET_KEY : '';
    if ( empty( $secret_key ) ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.missing_key', 'Stripe key not found.' );
        tp_payment_portal_send_notification( 'stripe', 'intent_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $msg,
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => $payment_method,
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
        return new WP_Error( 'missing_key', $msg, array( 'status' => 500 ) );
    }

    $url = TP_STRIPE_PAYMENT_INTENTS_URL;

    $payment_method_label = 'Card Payment';
    if ( $payment_method === 'credit_card' ) {
        $payment_method_label = 'Credit Card Payment';
    } elseif ( $payment_method === 'wallets' ) {
        $payment_method_label = 'Apple Pay, Google Pay or Link Payment';
    } elseif ( $payment_method === 'bnpl' ) {
        $payment_method_label = 'Monthly Financing Payment';
    }

    $payment_type_label = 'Trip Payment';
    if ( $payment_type === 'deposit' ) {
        $payment_type_label = 'Trip Deposit';
    } elseif ( $payment_type === 'balance' ) {
        $payment_type_label = 'Final Balance';
    } elseif ( $payment_type === 'addons' ) {
        $payment_type_label = 'Additional Services';
    }

    $intent_description = $payment_method_label . ' - ' . $payment_type_label . ' - Itinerary: ' . sanitize_text_field( $params['itinerary_number'] );

    // Build request payload.
    $body = array(
        'amount'               => $stripe_amount_cents,
        'currency'             => 'usd',
        'payment_method_types' => $payment_types_allowed,
        'description'          => $intent_description,
        'metadata'             => array(
            'amount_applied_toward_trip' => number_format($amount_applied, 2, '.', ''),
            'fee_percentage_applied'     => $rate_percentage . '%',
            'fee_amount_charged'         => number_format($fee_amount, 2, '.', ''),
            'total_payment_amount'       => number_format($total_payment, 2, '.', ''),
            'payment_method_selected'    => $payment_method,
            'payment_class'              => $payment_type,
            'processor_destination'      => $processor_destination,
            'itinerary_number'           => sanitize_text_field($params['itinerary_number']),
            'client_name'                => sanitize_text_field($params['client_name'])
        )
    );

    if ( ! empty( $params['email'] ) ) {
        $body['receipt_email'] = sanitize_email( $params['email'] );
    }

    // Convert associative payload to URL-encoded query string.
    $query_string = http_build_query( $body );
    
    // Stripe expects array syntax with [] instead of numeric indexes.
    $query_string = preg_replace('/%5B\d+%5D/', '%5B%5D', $query_string);

    $response = wp_remote_post( $url, array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $secret_key,
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ),
        'body' => $query_string,
    ));

    if ( is_wp_error( $response ) ) {
        tp_payment_portal_send_notification( 'stripe', 'intent_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $response->get_error_message(),
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => $payment_method,
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
        return new WP_Error( 'stripe_error', $response->get_error_message(), array( 'status' => 500 ) );
    }

    $response_body = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( isset( $response_body['error'] ) ) {
        tp_payment_portal_send_notification( 'stripe', 'intent_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => $response_body,
            'message'          => $response_body['error']['message'],
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => $payment_method,
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
        return new WP_Error( 'stripe_api_error', $response_body['error']['message'], array( 'status' => 400 ) );
    }

    tp_payment_portal_send_notification( 'stripe', 'intent_created', 'success', array(
        'request_id'       => $request_id,
        'payload'          => $params,
        'gateway_response' => $response_body,
        'transaction_id'   => isset( $response_body['id'] ) ? $response_body['id'] : '',
        'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
        'email'            => isset( $params['email'] ) ? $params['email'] : '',
        'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
        'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
        'payment_method'   => $payment_method,
        'payment_type'     => $payment_type,
        'amount_applied'   => $amount_applied,
        'fee_percent'      => $rate_percentage,
        'fee_amount'       => $fee_amount,
        'total_amount'     => $total_payment,
    ) );

    return rest_ensure_response( array(
        'success'       => true,
        'client_secret' => $response_body['client_secret'],
        'request_id'    => $request_id,
    ));
}

function tp_handle_debit_charge( WP_REST_Request $request ) {
    $params = $request->get_json_params();
    $request_id = wp_generate_uuid4();

    tp_payment_portal_send_notification( 'debit', 'charge_attempt', 'attempt', array(
        'request_id'       => $request_id,
        'payload'          => $params,
        'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
        'email'            => isset( $params['email'] ) ? $params['email'] : '',
        'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
        'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
        'payment_method'   => 'debit_card',
        'payment_type'     => isset( $params['payment_type'] ) ? $params['payment_type'] : '',
    ) );

    $turnstile_verification = tp_verify_turnstile_request( $request, $params );
    if ( is_wp_error( $turnstile_verification ) ) {
        tp_payment_portal_send_notification( 'debit', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => array( 'code' => $turnstile_verification->get_error_code() ),
            'message'          => $turnstile_verification->get_error_message(),
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'debit_card',
            'payment_type'     => isset( $params['payment_type'] ) ? $params['payment_type'] : '',
        ) );
        return $turnstile_verification;
    }

    $amount_applied     = floatval( $params['amount_applied'] );
    $payment_method_id  = isset( $params['payment_method_id'] ) ? sanitize_text_field( $params['payment_method_id'] ) : '';
    $first_name_raw     = isset( $params['first_name'] ) ? sanitize_text_field( $params['first_name'] ) : '';
    $last_name_raw      = isset( $params['last_name'] ) ? sanitize_text_field( $params['last_name'] ) : '';
    $client_name_raw    = isset( $params['client_name'] ) ? sanitize_text_field( $params['client_name'] ) : '';
    $itinerary_number   = isset( $params['itinerary_number'] ) ? sanitize_text_field( $params['itinerary_number'] ) : '';
    $email              = isset( $params['email'] ) ? sanitize_email( $params['email'] ) : '';

    if ( $amount_applied <= 0 || empty( $payment_method_id ) ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.invalid_payload', 'Missing payment token parameters.' );
        tp_payment_portal_send_notification( 'debit', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $msg,
            'client_name'      => $client_name_raw,
            'email'            => $email,
            'itinerary_number' => $itinerary_number,
            'payment_method'   => 'debit_card',
            'amount_applied'   => $amount_applied,
        ) );
        return new WP_Error( 'invalid_payload', $msg, array( 'status' => 400 ) );
    }

    $first_name = trim( $first_name_raw );
    $last_name  = trim( $last_name_raw );

    if ( ( empty( $first_name ) || empty( $last_name ) ) && ! empty( $client_name_raw ) ) {
        $name_parts = preg_split( '/\s+/', trim( $client_name_raw ) );
        if ( empty( $first_name ) && ! empty( $name_parts[0] ) ) {
            $first_name = $name_parts[0];
        }
        if ( empty( $last_name ) && count( $name_parts ) > 1 ) {
            $last_name = implode( ' ', array_slice( $name_parts, 1 ) );
        }
    }

    $client_full_name = trim( $first_name . ' ' . $last_name );

    $secret_key = defined( 'STRIPE_TEST_SECRET_KEY' ) ? STRIPE_TEST_SECRET_KEY : '';
    if ( empty( $secret_key ) ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.missing_key', 'Stripe key not found.' );
        tp_payment_portal_send_notification( 'debit', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $msg,
            'client_name'      => $client_full_name,
            'email'            => $email,
            'itinerary_number' => $itinerary_number,
            'payment_method'   => 'debit_card',
            'amount_applied'   => $amount_applied,
        ) );
        return new WP_Error( 'missing_key', $msg, array( 'status' => 500 ) );
    }

    $payment_method_url = 'https://api.stripe.com/v1/payment_methods/' . rawurlencode( $payment_method_id );
    $payment_method_response = wp_remote_get( $payment_method_url, array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $secret_key,
        ),
        'timeout' => 20,
    ) );

    if ( is_wp_error( $payment_method_response ) ) {
        tp_payment_portal_send_notification( 'debit', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $payment_method_response->get_error_message(),
            'client_name'      => $client_full_name,
            'email'            => $email,
            'itinerary_number' => $itinerary_number,
            'payment_method'   => 'debit_card',
            'amount_applied'   => $amount_applied,
        ) );
        return new WP_Error( 'stripe_error', $payment_method_response->get_error_message(), array( 'status' => 500 ) );
    }

    $payment_method_body = json_decode( wp_remote_retrieve_body( $payment_method_response ), true );
    if ( isset( $payment_method_body['error']['message'] ) ) {
        tp_payment_portal_send_notification( 'debit', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => $payment_method_body,
            'message'          => sanitize_text_field( $payment_method_body['error']['message'] ),
            'client_name'      => $client_full_name,
            'email'            => $email,
            'itinerary_number' => $itinerary_number,
            'payment_method'   => 'debit_card',
            'amount_applied'   => $amount_applied,
        ) );
        return new WP_Error( 'stripe_api_error', sanitize_text_field( $payment_method_body['error']['message'] ), array( 'status' => 400 ) );
    }

    $card_funding = isset( $payment_method_body['card']['funding'] ) ? strtolower( sanitize_text_field( $payment_method_body['card']['funding'] ) ) : 'unknown';

    if ( $card_funding === 'credit' ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.debit_credit_not_allowed', 'This card is credit. Please go back and select Credit Card payment method.' );
        tp_payment_portal_send_notification( 'debit', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => array( 'card_funding' => $card_funding ),
            'message'          => $msg,
            'client_name'      => $client_full_name,
            'email'            => $email,
            'itinerary_number' => $itinerary_number,
            'payment_method'   => 'debit_card',
            'amount_applied'   => $amount_applied,
        ) );
        return new WP_Error( 'debit_credit_not_allowed', $msg, array( 'status' => 400 ) );
    }

    if ( $card_funding === 'prepaid' || $card_funding === 'unknown' || $card_funding !== 'debit' ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.debit_invalid_funding', 'Only debit cards are accepted for this payment option.' );
        tp_payment_portal_send_notification( 'debit', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => array( 'card_funding' => $card_funding ),
            'message'          => $msg,
            'client_name'      => $client_full_name,
            'email'            => $email,
            'itinerary_number' => $itinerary_number,
            'payment_method'   => 'debit_card',
            'amount_applied'   => $amount_applied,
        ) );
        return new WP_Error( 'debit_invalid_funding', $msg, array( 'status' => 400 ) );
    }

    $rate_percentage = floatval( TP_SURCHARGE_DEBIT_CARD );
    $fee_amount      = $amount_applied * ( $rate_percentage / 100 );
    $total_payment   = round( $amount_applied + $fee_amount, 2 );
    $amount_cents    = intval( round( $total_payment * 100 ) );

    $intent_url = TP_STRIPE_PAYMENT_INTENTS_URL;
    $intent_body = array(
        'amount'         => $amount_cents,
        'currency'       => 'usd',
        'confirm'        => 'true',
        'payment_method' => $payment_method_id,
        'payment_method_types' => array( 'card' ),
        'description'    => 'Debit Card Payment - Itinerary: ' . $itinerary_number,
        'metadata'       => array(
            'amount_applied_toward_trip' => number_format( $amount_applied, 2, '.', '' ),
            'fee_percentage_applied'     => $rate_percentage . '%',
            'fee_amount_charged'         => number_format( $fee_amount, 2, '.', '' ),
            'total_payment_amount'       => number_format( $total_payment, 2, '.', '' ),
            'payment_method_selected'    => 'debit_card',
            'processor_destination'      => 'Stripe Debit Card Processing',
            'itinerary_number'           => $itinerary_number,
            'client_name'                => $client_full_name,
        ),
    );

    if ( ! empty( $email ) ) {
        $intent_body['receipt_email'] = $email;
    }

    $intent_query = http_build_query( $intent_body );
    $intent_query = preg_replace( '/%5B\d+%5D/', '%5B%5D', $intent_query );

    $intent_response = wp_remote_post( $intent_url, array(
        'headers' => array(
            'Authorization' => 'Bearer ' . $secret_key,
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ),
        'body'    => $intent_query,
        'timeout' => 25,
    ) );

    if ( is_wp_error( $intent_response ) ) {
        tp_payment_portal_send_notification( 'debit', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $intent_response->get_error_message(),
            'client_name'      => $client_full_name,
            'email'            => $email,
            'itinerary_number' => $itinerary_number,
            'payment_method'   => 'debit_card',
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
        return new WP_Error( 'stripe_error', $intent_response->get_error_message(), array( 'status' => 500 ) );
    }

    $intent_response_body = json_decode( wp_remote_retrieve_body( $intent_response ), true );
    if ( isset( $intent_response_body['error']['message'] ) ) {
        tp_payment_portal_send_notification( 'debit', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => $intent_response_body,
            'message'          => sanitize_text_field( $intent_response_body['error']['message'] ),
            'client_name'      => $client_full_name,
            'email'            => $email,
            'itinerary_number' => $itinerary_number,
            'payment_method'   => 'debit_card',
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
        return new WP_Error( 'stripe_api_error', sanitize_text_field( $intent_response_body['error']['message'] ), array( 'status' => 400 ) );
    }

    $intent_status = isset( $intent_response_body['status'] ) ? sanitize_text_field( $intent_response_body['status'] ) : '';
    if ( $intent_status !== 'succeeded' ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.debit_payment_not_completed', 'Debit payment could not be completed.' );
        tp_payment_portal_send_notification( 'debit', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => $intent_response_body,
            'message'          => $msg,
            'client_name'      => $client_full_name,
            'email'            => $email,
            'itinerary_number' => $itinerary_number,
            'payment_method'   => 'debit_card',
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
        return new WP_Error( 'debit_payment_not_completed', $msg, array( 'status' => 400 ) );
    }

    tp_payment_portal_send_notification( 'debit', 'charge_result', 'success', array(
        'request_id'       => $request_id,
        'payload'          => $params,
        'gateway_response' => $intent_response_body,
        'transaction_id'   => isset( $intent_response_body['id'] ) ? sanitize_text_field( $intent_response_body['id'] ) : '',
        'client_name'      => $client_full_name,
        'email'            => $email,
        'itinerary_number' => $itinerary_number,
        'payment_method'   => 'debit_card',
        'amount_applied'   => $amount_applied,
        'fee_percent'      => $rate_percentage,
        'fee_amount'       => $fee_amount,
        'total_amount'     => $total_payment,
    ) );

    return rest_ensure_response( array(
        'success'        => true,
        'payment_intent' => isset( $intent_response_body['id'] ) ? sanitize_text_field( $intent_response_body['id'] ) : '',
    ) );
}

function tp_handle_clover_charge( WP_REST_Request $request ) {
    $params = $request->get_json_params();
    $request_id = wp_generate_uuid4();

    tp_payment_portal_send_notification( 'clover', 'charge_attempt', 'attempt', array(
        'request_id'       => $request_id,
        'payload'          => $params,
        'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
        'email'            => isset( $params['email'] ) ? $params['email'] : '',
        'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
        'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
        'payment_method'   => 'credit_card',
        'payment_type'     => isset( $params['payment_type'] ) ? $params['payment_type'] : '',
    ) );

    $turnstile_verification = tp_verify_turnstile_request( $request, $params );
    if ( is_wp_error( $turnstile_verification ) ) {
        tp_payment_portal_send_notification( 'clover', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => array( 'code' => $turnstile_verification->get_error_code() ),
            'message'          => $turnstile_verification->get_error_message(),
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => isset( $params['payment_type'] ) ? $params['payment_type'] : '',
        ) );
        return $turnstile_verification;
    }

    $amount_applied = floatval( $params['amount_applied'] );
    $clover_token   = sanitize_text_field( $params['clover_token'] ); 
    $payment_type   = isset( $params['payment_type'] ) ? sanitize_text_field( $params['payment_type'] ) : 'deposit';
    $client_email   = '';

    if ( ! empty( $params['client_email'] ) ) {
        $client_email = sanitize_email( $params['client_email'] );
    } elseif ( ! empty( $params['email'] ) ) {
        $client_email = sanitize_email( $params['email'] );
    }

    if ( $amount_applied <= 0 || empty( $clover_token ) ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.missing_card_token', 'Missing card token or transaction amount.' );
        tp_payment_portal_send_notification( 'clover', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $msg,
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
        ) );
        return new WP_Error( 'invalid_data', $msg, array( 'status' => 400 ) );
    }

    $rate_percentage = floatval( TP_SURCHARGE_CREDIT_CARD );
    $fee_amount      = round( $amount_applied * ( $rate_percentage / 100 ) );
    $total_payment   = round( $amount_applied + $fee_amount );
    $amount_in_cents = intval( round( $total_payment * 100 ) );

    $url = TP_CLOVER_CHARGES_URL;

    $payment_type_label = 'Trip Deposit';
    if ( $payment_type === 'balance' ) {
        $payment_type_label = 'Final Balance';
    } elseif ( $payment_type === 'addons' ) {
        $payment_type_label = 'Additional Services';
    }

    $clover_description = 'Credit Card Payment - ' . $payment_type_label . ' - Itinerary: ' . sanitize_text_field( $params['itinerary_number'] );
    
    $body = array(
        'amount'      => $amount_in_cents,
        'currency'    => 'usd',
        'source'      => $clover_token, 
        'description' => $clover_description,
        'metadata'    => array(
            'amount_applied_toward_trip' => number_format($amount_applied, 2, '.', ''),
            'fee_percentage_applied'     => $rate_percentage . '%',
            'fee_amount_charged'         => number_format($fee_amount, 2, '.', ''),
            'total_payment_amount'       => number_format($total_payment, 2, '.', ''),
            'payment_method_selected'    => 'credit_card',
            'payment_class'              => 'trip_deposit',
            'processor_destination'      => 'Clover / Wells Fargo',
            'itinerary_number'           => sanitize_text_field( $params['itinerary_number'] ),
            'client_name'                => sanitize_text_field( $params['client_name'] )
        )
    );

    if ( ! empty( $client_email ) ) {
        $body['receipt_email'] = $client_email;
    }

    $response = wp_remote_post( $url, array(
        'headers' => array(
            'Authorization' => 'Bearer ' . CLOVER_ACCESS_TOKEN,
            'Content-Type'  => 'application/json',
        ),
        'body' => json_encode($body)
    ));

    if ( is_wp_error( $response ) ) {
        tp_payment_portal_send_notification( 'clover', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $response->get_error_message(),
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
        return new WP_Error( 'clover_error', $response->get_error_message(), array( 'status' => 500 ) );
    }

    $response_code = wp_remote_retrieve_response_code( $response );
    $response_body = json_decode( wp_remote_retrieve_body( $response ), true );

    // Capture gateway failure details when Clover does not return success.
    if ( $response_code !== 200 && $response_code !== 201 ) {
        $error_msg = 'Transaction declined by Wells Fargo Gateway (Status ' . $response_code . ').';
        
        if ( isset( $response_body['error']['message'] ) ) {
            $error_msg = $response_body['error']['message'];
        } elseif ( isset( $response_body['message'] ) ) {
            $error_msg = $response_body['message'];
        }
        
        tp_payment_portal_send_notification( 'clover', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => $response_body,
            'message'          => $error_msg,
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
        return new WP_Error( 'clover_api_error', $error_msg, array( 'status' => 400 ) );
    }

    if ( ! isset( $response_body['id'] ) || empty( $response_body['id'] ) ) {
        $msg = tp_payment_portal_translate( 'payment_center.api.payment_session_failed', 'Secure payment session could not be completed.' );
        tp_payment_portal_send_notification( 'clover', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => $response_body,
            'message'          => $msg,
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
        return new WP_Error( 'clover_missing_id', $msg, array( 'status' => 500 ) );
    }

    tp_payment_portal_send_notification( 'clover', 'charge_result', 'success', array(
        'request_id'       => $request_id,
        'payload'          => $params,
        'gateway_response' => $response_body,
        'transaction_id'   => $response_body['id'],
        'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
        'email'            => isset( $params['email'] ) ? $params['email'] : '',
        'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
        'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
        'payment_method'   => 'credit_card',
        'payment_type'     => $payment_type,
        'amount_applied'   => $amount_applied,
        'fee_percent'      => $rate_percentage,
        'fee_amount'       => $fee_amount,
        'total_amount'     => $total_payment,
    ) );

    return rest_ensure_response( array(
        'success'   => true,
        'charge_id' => $response_body['id']
    ));
}

function tp_handle_converge_charge( WP_REST_Request $request ) {
	$params = $request->get_json_params();
    $request_id = wp_generate_uuid4();

    tp_payment_portal_send_notification( 'converge', 'charge_attempt', 'attempt', array(
        'request_id'       => $request_id,
        'payload'          => $params,
        'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
        'email'            => isset( $params['email'] ) ? $params['email'] : '',
        'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
        'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
        'payment_method'   => 'credit_card',
        'payment_type'     => isset( $params['payment_type'] ) ? $params['payment_type'] : '',
    ) );

	$turnstile_verification = tp_verify_turnstile_request( $request, $params );
	if ( is_wp_error( $turnstile_verification ) ) {
        tp_payment_portal_send_notification( 'converge', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => array( 'code' => $turnstile_verification->get_error_code() ),
            'message'          => $turnstile_verification->get_error_message(),
            'client_name'      => isset( $params['client_name'] ) ? $params['client_name'] : '',
            'email'            => isset( $params['email'] ) ? $params['email'] : '',
            'phone'            => isset( $params['phone'] ) ? $params['phone'] : '',
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => isset( $params['payment_type'] ) ? $params['payment_type'] : '',
        ) );
		return $turnstile_verification;
	}

    $amount_applied  = floatval( $params['amount'] );
    $payment_type    = isset( $params['payment_type'] ) ? sanitize_text_field( $params['payment_type'] ) : '';
    $first_name_raw  = isset( $params['first_name'] ) ? sanitize_text_field( $params['first_name'] ) : '';
    $last_name_raw   = isset( $params['last_name'] ) ? sanitize_text_field( $params['last_name'] ) : '';
    $client_name_raw = isset( $params['client_name'] ) ? sanitize_text_field( $params['client_name'] ) : '';
    $email           = isset( $params['email'] ) ? sanitize_email( $params['email'] ) : '';
    $phone           = isset( $params['phone'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( $params['phone'] ) ) : '';
	$card_number     = isset( $params['card_number'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( $params['card_number'] ) ) : '';
	$card_exp_date   = isset( $params['card_exp_date'] ) ? sanitize_text_field( $params['card_exp_date'] ) : '';
    $billing_address = isset( $params['billing_address'] ) ? substr( sanitize_text_field( $params['billing_address'] ), 0, 30 ) : '';
	$billing_zip     = isset( $params['billing_zip'] ) ? substr( preg_replace( '/[^a-z0-9\- ]/i', '', sanitize_text_field( $params['billing_zip'] ) ), 0, 9 ) : '';
	$card_cvv        = isset( $params['card_cvv'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( $params['card_cvv'] ) ) : '';
    $cardholder_ip   = '127.0.0.1';

    $ip_header_values = array(
        isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) : '',
        isset( $_SERVER['HTTP_TRUE_CLIENT_IP'] ) ? wp_unslash( $_SERVER['HTTP_TRUE_CLIENT_IP'] ) : '',
        isset( $_SERVER['HTTP_X_REAL_IP'] ) ? wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) : '',
        isset( $_SERVER['HTTP_CLIENT_IP'] ) ? wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) : '',
        isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) : '',
        isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '',
    );

    $candidate_ips = array();
    foreach ( $ip_header_values as $header_value ) {
        if ( empty( $header_value ) ) {
            continue;
        }

        foreach ( explode( ',', $header_value ) as $ip_part ) {
            $candidate = trim( sanitize_text_field( $ip_part ) );
            if ( ! empty( $candidate ) ) {
                $candidate_ips[] = $candidate;
            }
        }
    }

    foreach ( $candidate_ips as $candidate_ip ) {
        if ( filter_var( $candidate_ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
            $cardholder_ip = $candidate_ip;
            break;
        }
    }

    if ( $cardholder_ip === '127.0.0.1' ) {
        foreach ( $candidate_ips as $candidate_ip ) {
            if ( filter_var( $candidate_ip, FILTER_VALIDATE_IP ) && ! in_array( $candidate_ip, array( '127.0.0.1', '::1' ), true ) ) {
                $cardholder_ip = $candidate_ip;
                break;
            }
        }
    }

    $first_name = trim( $first_name_raw );
    $last_name  = trim( $last_name_raw );

    if ( ( empty( $first_name ) || empty( $last_name ) ) && ! empty( $client_name_raw ) ) {
        $name_parts = preg_split( '/\s+/', trim( $client_name_raw ) );

        if ( empty( $first_name ) && ! empty( $name_parts[0] ) ) {
            $first_name = $name_parts[0];
        }

        if ( empty( $last_name ) && ! empty( $name_parts ) && count( $name_parts ) > 1 ) {
            $last_name = implode( ' ', array_slice( $name_parts, 1 ) );
        }
    }

    $first_name = substr( $first_name, 0, 30 );
    $last_name  = substr( $last_name, 0, 30 );

        if ( $amount_applied <= 0 || empty( $email ) || empty( $phone ) || empty( $card_number ) || empty( $card_exp_date ) || empty( $billing_address ) || empty( $billing_zip ) || empty( $card_cvv ) ) {
		$msg = tp_payment_portal_translate( 'payment_center.api.invalid_payload', 'Missing payment card parameters.' );
            tp_payment_portal_send_notification( 'converge', 'charge_attempt', 'failed', array(
                'request_id'       => $request_id,
                'payload'          => $params,
                'message'          => $msg,
                'client_name'      => $client_name_raw,
                'email'            => $email,
                'phone'            => $phone,
                'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
                'payment_method'   => 'credit_card',
                'payment_type'     => $payment_type,
                'amount_applied'   => $amount_applied,
            ) );
		return new WP_Error( 'invalid_payload', $msg, array( 'status' => 400 ) );
	}

    $payment_type_label = 'Trip Payment';
    if ( $payment_type === 'deposit' ) {
        $payment_type_label = 'Trip Deposit';
    } elseif ( $payment_type === 'balance' ) {
        $payment_type_label = 'Final Balance';
    } elseif ( $payment_type === 'addons' ) {
        $payment_type_label = 'Additional Services';
    }

    $converge_description = 'Credit Card Payment - ' . $payment_type_label;

	// Converge expects card expiration in MMYY format (4 digits).
	$exp_digits = preg_replace( '/\D+/', '', $card_exp_date );
	if ( strlen( $exp_digits ) === 6 ) {
		// Converts 122026 -> 1226
		$exp_digits = substr( $exp_digits, 0, 2 ) . substr( $exp_digits, -2 );
	} elseif ( strlen( $exp_digits ) === 3 ) {
		$exp_digits = '0' . $exp_digits;
	}

	if ( strlen( $exp_digits ) !== 4 ) {
		$msg = tp_payment_portal_translate( 'payment_center.api.invalid_payload', 'Invalid card expiration date.' );
        tp_payment_portal_send_notification( 'converge', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $msg,
            'client_name'      => $client_name_raw,
            'email'            => $email,
            'phone'            => $phone,
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
        ) );
		return new WP_Error( 'invalid_expiration', $msg, array( 'status' => 400 ) );
	}

	$rate_percentage = floatval( TP_SURCHARGE_CREDIT_CARD );
    $fee_amount      = round( $amount_applied * ( $rate_percentage / 100 ) );
    $total_payment   = round( $amount_applied + $fee_amount );

	$merchant_id  = defined( 'CONVERGE_MERCHANT_ID' ) ? trim( CONVERGE_MERCHANT_ID ) : '';
	$user_id      = defined( 'CONVERGE_USER_ID' ) ? trim( CONVERGE_USER_ID ) : '';
	$terminal_pin = defined( 'CONVERGE_TERMINAL_PIN' ) ? trim( CONVERGE_TERMINAL_PIN ) : '';
	$process_url  = defined( 'URL_CONVERGE_PROCESS' ) ? URL_CONVERGE_PROCESS : '';

	if ( empty( $merchant_id ) || empty( $user_id ) || empty( $terminal_pin ) || empty( $process_url ) ) {
		$msg = tp_payment_portal_translate( 'payment_center.api.missing_key', 'Converge credentials are not configured.' );
        tp_payment_portal_send_notification( 'converge', 'charge_attempt', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $msg,
            'client_name'      => $client_name_raw,
            'email'            => $email,
            'phone'            => $phone,
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
		return new WP_Error( 'missing_key', $msg, array( 'status' => 500 ) );
	}

	// Payload built strictly for Converge Traditional API
	$body = array(
		'ssl_merchant_id'       => $merchant_id,
		'ssl_user_id'           => $user_id,
		'ssl_pin'               => $terminal_pin,
		'ssl_transaction_type'  => 'ccsale',
		'ssl_show_form'         => 'false',
		'ssl_result_format'     => 'ASCII',
        'ssl_account_data'      => 'WEB_PAYMENT',
        'ssl_approval_code'     => '',
        'ssl_start_date'        => '',
        'ssl_billing_cycle'     => '',
        'ssl_next_payment_date' => '',
        'ssl_last_payment_date' => '',
        'ssl_number_of_payments'=> '1',
		'ssl_amount'            => number_format( $total_payment, 2, '.', '' ),
        'ssl_description'       => $converge_description,
        'ssl_first_name'        => $first_name,
        'ssl_last_name'         => $last_name,
        'ssl_email'             => $email,
        'ssl_phone'             => $phone,
        'ssl_cardholder_ip'     => substr( $cardholder_ip, 0, 45 ),
		'ssl_card_number'       => $card_number,
		'ssl_exp_date'          => $exp_digits,
		'ssl_avs_address'       => $billing_address,
		'ssl_avs_zip'           => $billing_zip,
        'ssl_cvv2cvc2'          => $card_cvv,
        'ssl_cvv2cvc2_indicator'=> '1',
	);

	$response = wp_remote_post(
		$process_url,
		array(
			'headers' => array(
				'Content-Type' => 'application/x-www-form-urlencoded',
			),
			'body'    => http_build_query( $body ),
			'timeout' => 25,
		)
	);

	if ( is_wp_error( $response ) ) {
        tp_payment_portal_send_notification( 'converge', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'message'          => $response->get_error_message(),
            'client_name'      => $client_name_raw,
            'email'            => $email,
            'phone'            => $phone,
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
		return new WP_Error( 'converge_charge_err', $response->get_error_message(), array( 'status' => 500 ) );
	}

	$response_code = wp_remote_retrieve_response_code( $response );
	$response_raw  = trim( wp_remote_retrieve_body( $response ) );

	$response_body = array();
    $normalized_response = preg_replace( '/[\r\n]+/', '&', $response_raw );
    parse_str( $normalized_response, $response_body );

	if ( $response_code < 200 || $response_code >= 300 ) {
		$msg = tp_payment_portal_translate( 'payment_center.api.session_error', 'Could not reach the payment gateway.' );
        tp_payment_portal_send_notification( 'converge', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => $response_body,
            'message'          => $msg,
            'client_name'      => $client_name_raw,
            'email'            => $email,
            'phone'            => $phone,
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );
		return new WP_Error( 'converge_http_error', $msg, array( 'status' => 502 ) );
	}

	$result_code = isset( $response_body['ssl_result'] ) ? trim( (string) $response_body['ssl_result'] ) : '';
	$is_success  = $result_code === '0';

	if ( ! $is_success ) {
		$error_code = isset( $response_body['errorCode'] ) ? sanitize_text_field( $response_body['errorCode'] ) : '';
		$error_msg  = isset( $response_body['errorMessage'] ) ? sanitize_text_field( $response_body['errorMessage'] ) : '';
		$result_msg = isset( $response_body['ssl_result_message'] ) ? sanitize_text_field( $response_body['ssl_result_message'] ) : '';

		$decline_msg = ! empty( $result_msg ) ? $result_msg : ( ! empty( $error_msg ) ? $error_msg : tp_payment_portal_translate( 'payment_center.api.declined', 'Transaction declined.' ) );

        tp_payment_portal_send_notification( 'converge', 'charge_result', 'failed', array(
            'request_id'       => $request_id,
            'payload'          => $params,
            'gateway_response' => $response_body,
            'message'          => $decline_msg,
            'client_name'      => $client_name_raw,
            'email'            => $email,
            'phone'            => $phone,
            'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
            'payment_method'   => 'credit_card',
            'payment_type'     => $payment_type,
            'amount_applied'   => $amount_applied,
            'fee_percent'      => $rate_percentage,
            'fee_amount'       => $fee_amount,
            'total_amount'     => $total_payment,
        ) );

		return rest_ensure_response(
			array(
				'success'               => false,
				'message'               => $decline_msg,
				'debug_error_code'      => $error_code,
				'debug_error_message'   => $error_msg,
				'debug_result_message'  => $result_msg,
				'raw_gateway_response' => $response_raw,
			)
		);
	}

    tp_payment_portal_send_notification( 'converge', 'charge_result', 'success', array(
        'request_id'       => $request_id,
        'payload'          => $params,
        'gateway_response' => $response_body,
        'transaction_id'   => isset( $response_body['ssl_txn_id'] ) ? sanitize_text_field( $response_body['ssl_txn_id'] ) : '',
        'client_name'      => $client_name_raw,
        'email'            => $email,
        'phone'            => $phone,
        'itinerary_number' => isset( $params['itinerary_number'] ) ? $params['itinerary_number'] : '',
        'payment_method'   => 'credit_card',
        'payment_type'     => $payment_type,
        'amount_applied'   => $amount_applied,
        'fee_percent'      => $rate_percentage,
        'fee_amount'       => $fee_amount,
        'total_amount'     => $total_payment,
    ) );
	return rest_ensure_response(
		array(
			'success'       => true,
			'transactionId' => isset( $response_body['ssl_txn_id'] ) ? sanitize_text_field( $response_body['ssl_txn_id'] ) : '',
		)
	);
}