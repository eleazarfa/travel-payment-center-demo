# Local environment.php

This folder expects a local `environment.php` file at `payment-portal/environment.php`.

Git behavior:
- `environment.php` is intentionally ignored by git.
- The file should remain only in each developer's local environment.
- If the file was previously tracked, run `git rm --cached payment-portal/environment.php` once to stop tracking it without deleting the local copy.

How to recreate it:
1. Create a file named `environment.php` inside this `payment-portal` folder.
2. Start with the standard PHP guard:

```php
<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
```

3. Define the runtime mode:

```php
if ( ! defined( 'TP_PAYMENT_PORTAL_ENV' ) ) {
    define( 'TP_PAYMENT_PORTAL_ENV', 'production' );
}
```

4. Add the local credentials and settings required by the payment portal. The current file typically contains:
- Notification settings:
  - `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS` (array or comma-separated string)
  - `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_SUCCESS` (array or comma-separated string)
  - `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT` (array or comma-separated string)
  - `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_FAILED` (array or comma-separated string)
  - `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT_FAILED` (array or comma-separated string)
  - `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAIL`
- Converge credentials:
  - `CONVERGE_MERCHANT_ID`
  - `CONVERGE_USER_ID`
  - `CONVERGE_TERMINAL_PIN`
- Stripe credentials:
  - `STRIPE_TEST_PUBLISHABLE_KEY`
  - `STRIPE_TEST_SECRET_KEY`
- Cloudflare Turnstile settings:
  - `CF_TURNSTILE_SITE_KEY`
  - `CF_TURNSTILE_SECRET_KEY`
  - `CF_TURNSTILE_VERIFY_URL`
- Clover settings:
  - `CLOVER_PUBLIC_KEY`
  - `CLOVER_ACCESS_TOKEN`
  - `CLOVER_MERCHANT_ID`
- Portal fee settings:
  - `TP_SURCHARGE_CREDIT_CARD`
  - `TP_SURCHARGE_DEBIT_CARD`
  - `TP_SURCHARGE_BNPL`
  - `TP_SURCHARGE_ACH_WIRE`
  - `TP_SURCHARGE_ZELLE`
- Internal URLs:
  - `TP_PAYMENT_PORTAL_ORIGIN_URL`
  - `TP_STRIPE_PAYMENT_INTENTS_URL`
- Derived endpoint URLs:
  - `TP_CLOVER_CHARGES_URL`
  - `TP_ANET_ENDPOINT_URL`
  - `URL_CONVERGE_PROCESS`

5. Use `TP_PAYMENT_PORTAL_ENV` to switch between sandbox and production values where needed. The current `environment.php` derives these values from the runtime mode:
- `CF_TURNSTILE_SITE_KEY`
- `CF_TURNSTILE_SECRET_KEY`
- `TP_CLOVER_CHARGES_URL`
- `TP_ANET_ENDPOINT_URL`
- `URL_CONVERGE_PROCESS`

6. The current file does not define standalone Authorize.Net API login or transaction key constants. Only `TP_ANET_ENDPOINT_URL` is currently derived for internal use.

Recommended local workflow:
- Keep your real keys only in `environment.php`.
- Do not commit that file.
- Share only non-sensitive setup guidance through this README.

Notification recipients behavior:
- If status is `success` and `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_SUCCESS` is defined, that list is used.
- If status is `attempt` and `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT` is defined, that list is used.
- If status is `failed` and `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_FAILED` is defined, that list is used.
- For `attempt` or `failed`, if the specific list is empty, `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS_ATTEMPT_FAILED` is used.
- If no status-specific list is available, `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAILS` is used.
- If the list is missing or empty, the system falls back to `TP_PAYMENT_PORTAL_NOTIFICATIONS_EMAIL`.
- If neither is valid, it falls back to the WordPress admin email.
