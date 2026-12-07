# TravelPay Center: multi-gateway payment portal for WordPress

A custom WordPress theme with a bilingual (English / Spanish) payment center built for a travel agency. Travelers pick how they want to pay for a trip deposit or balance, and the portal walks them through the right flow for each method.

> **Portfolio demo.** This repository is a sanitized copy of a project built for a real client. The brand, bank details, phone numbers, emails, QR code and legal documents have been replaced with fictional placeholders, and no credentials are included.

## Features

- **Payment hub** with itinerary number, amount and method selection, plus automatic surcharge calculation per method (credit card, debit, ACH / wire, Zelle).
- **Card payments** through several gateways:
  - Stripe (Payment Intents + Stripe Elements)
  - Clover (hosted iframe tokenization + server-side charge)
  - Converge / Elavon
- **Offline methods** with step-by-step instructions: ACH, wire transfer and bank deposit, and Zelle with QR code.
- **Client agreement step** before payment, with a downloadable PDF.
- **Bilingual UI** driven by JSON language files (`assets/languages/en.json`, `es.json`) and a small translation helper.
- **Bot protection** with Cloudflare Turnstile, verified server-side.
- **Email notifications** for successful, attempted and failed payments, with routing per status and masking of sensitive values.
- **Clean URLs** through custom rewrite rules (`/payments/wire`, `/payments/zelle`, `/payments/client-agreement`).

## Tech stack

WordPress (PHP), the Underscores (`_s`) starter theme, vanilla JavaScript, Sass, the WordPress REST API, Stripe, Clover, Converge, and Cloudflare Turnstile.

## How it is organized

```
functions.php                     Theme setup + portal logic (strings, rewrites, REST routes, notifications)
payment-portal/
  page-payment-center.php         Hub: form, method selection, surcharge logic
  step-stripe.php                 Stripe card flow
  step-clover.php                 Clover card flow
  step-debit.php                  Debit card flow
  step-wire.php                   ACH / wire / bank deposit instructions
  step-zelle.php                  Zelle instructions + QR
  step-client-agreement.php       Client agreement + PDF
  step-thank-you.php              Confirmation and next steps
  assets/languages/{en,es}.json   All UI copy
  assets/css/payment-portal.sass  Styles
  environment.example.php         Example configuration (no real keys)
```

### REST endpoints (`/wp-json/payment-portal/v1/`)

| Route | Purpose |
| --- | --- |
| `create-intent` | Creates a Stripe PaymentIntent |
| `create-clover-charge` | Charges a Clover card token |
| `create-converge-charge` | Processes a Converge transaction |
| `notify-payment-result` | Sends the status email to the agency |

## Running it locally

1. Copy this folder into `wp-content/themes/` of a local WordPress install and activate **TravelPay Demo**.
2. Create a page with the slug `payments` and assign it the **Payment Center Main Hub** template.
3. Go to **Settings → Permalinks** and save, so the rewrite rules are registered.
4. Optional: copy `payment-portal/environment.example.php` to `payment-portal/environment.php` and add your own sandbox keys. Without it, the theme falls back to the example file, so the pages render but real charges will not work.

See `payment-portal/README-environment.md` for every configuration constant.

## Credits

Built by Eleazar ([@eleazarfa](https://github.com/eleazarfa)). Base theme: [Underscores](https://underscores.me/) by Automattic, licensed under GPLv2 or later (see `LICENSE` and `README-underscores.md`).
