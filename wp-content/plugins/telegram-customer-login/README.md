# Telegram Mini App Customer Login

Standalone WooCommerce plugin that authenticates a visitor from Telegram Mini App `initData`. The server validates Telegram's HMAC, checks that `auth_date` is no more than five minutes old (with 60 seconds of clock skew), rejects replayed signed payloads, creates/retrieves a WooCommerce customer, and issues normal WordPress auth cookies.

## Requirements

- WordPress 6.4 or later
- PHP 7.4 or later with `hash` and JSON support
- WooCommerce 8.0 or later (developed against WooCommerce 11.3.2)
- MariaDB/MySQL with InnoDB support
- `TELEGRAM_BOT_TOKEN` available to the PHP process

The project currently has WooCommerce 11.3.2 installed. No project-root Compose file or PHP CLI was available during development, so adapt the example below to the existing service names and use a PHP/WP-CLI container for tests.

## Install

1. Copy this directory to `wp-content/plugins/telegram-customer-login`.
2. Provide `TELEGRAM_BOT_TOKEN` to the WordPress PHP container as described below.
3. Activate **Telegram Mini App Customer Login** in WordPress Plugins. Activation creates two small InnoDB tables for Telegram account mapping and replay tracking.
4. Open **Settings → Telegram Login** to confirm the token is configured. The token is never saved in WordPress options or displayed.

## Docker Compose token setup

Keep the token in an untracked server-side `.env` file next to `compose.yaml`, restrict its filesystem permissions, and ensure `.env` is excluded from version control. Do not put the token in a browser variable, JavaScript, a REST response, a committed Compose file, or application logs.

```dotenv
# .env on the server only; never commit this file
TELEGRAM_BOT_TOKEN=123456789:replace-with-the-token-from-botfather
```

Pass it to the service running PHP/WordPress (use your actual service name):

```yaml
services:
  wordpress:
    environment:
      TELEGRAM_BOT_TOKEN: ${TELEGRAM_BOT_TOKEN:?Set TELEGRAM_BOT_TOKEN in the server .env}
```

Then recreate/restart that service so PHP-FPM receives the variable. Verify status in **Settings → Telegram Login**; never use `docker compose config` in a shared log or paste its output because interpolation may reveal the token.

## Telegram setup

1. Create or select a bot with [@BotFather](https://t.me/BotFather). Keep the token private and set it only as the server environment variable.
2. In BotFather, configure the Mini App and set its URL to the HTTPS storefront URL, such as `https://shop.example.com/`. Telegram requires a publicly reachable HTTPS URL; a Cloudflare Tunnel URL can provide this if it routes to the WordPress service.
3. Open the Mini App from the bot/menu button. The plugin loads Telegram's official WebApp SDK, detects a WebApp with non-empty `initData`, and posts that signed data to the same-origin WordPress REST endpoint. It does not accept Telegram identity fields sent separately by the browser.
4. Keep the visitor on the same hostname while moving between Mini App and checkout so the WordPress auth cookie remains available. For Cloudflare Tunnel, ensure HTTPS is preserved and WordPress recognizes the external HTTPS request for secure cookies.

## Customer and checkout behavior

- Telegram ID is the sole account lookup key; email is never used to link an existing customer.
- New accounts receive the WooCommerce `customer` role. As Telegram does not provide a verified email here, a non-deliverable `@users.invalid` address is used until the customer enters a real billing email at checkout.
- The plugin clears that placeholder from the classic WooCommerce checkout email field and makes the email field required. WooCommerce's normal billing phone and shipping address fields remain available according to store checkout settings.
- Normal WordPress login remains available outside Telegram. The plugin does not add login restrictions to regular visitors.

### Login & Register Customizer compatibility

When Login & Register Customizer is active, newly created Telegram customers trigger its `xoo_el_created_customer` integration hook. Its configured first/last-name merge can then populate WooCommerce billing and shipping name fields. The profile form reads these names from the standard WordPress user profile, which Telegram account creation fills. Telegram does not provide email, phone number, or shipping address, so customers must enter those through the profile or checkout forms.

## Tests

Tests use the WordPress PHPUnit test suite; integration tests require WooCommerce active. Install the standard WordPress test library and PHPUnit in a disposable test database/environment, then run:

```sh
phpunit -c phpunit.xml.dist wp-content/plugins/telegram-customer-login/tests
```

The suite covers valid/tampered HMAC, expired and future `auth_date`, duplicate query keys, malformed user data, customer creation, replay rejection, and refusal to link by email. Also perform a manual test with a Telegram test bot: open the Mini App as a new user, verify a customer is created once and logged in, reopen and navigate to checkout, enter email/phone/shipping details, and verify normal wp-admin login still works outside Telegram. Check the plugin status page with the token unset and set. Do not run tests against the live store database.

## Security notes

- `initData` is a short-lived bearer credential. Do not log it, include it in analytics, or pass it to third parties.
- The endpoint is public by design; Telegram HMAC validation, timestamp checks, and unique one-time-use records provide authentication and replay protection.
- Replay records are retained for at least 30 days; schedule periodic deletion of rows older than 30 days if the store has sustained Mini App traffic: `DELETE FROM wp_tmc_init_data_uses WHERE used_at < UTC_TIMESTAMP() - INTERVAL 30 DAY` (replace `wp_` with the site's table prefix).
- Never automatically associate a Telegram identity with an existing account by an email from Telegram.

## Telegram phone sharing at checkout

Enable the normal WooCommerce billing phone field in ThemeHigh Checkout Field Editor. On Classic Checkout the button appears next to that field. On Block Checkout it uses the WooCommerce address store and appears next to the billing phone (or the shipping phone when the addresses are shared). It is available to Telegram-linked customers inside the Mini App on supported Telegram clients. Manual entry remains available.

The phone number is requested through Telegram's native contact consent prompt. The bot receives a private contact message. WordPress accepts it only with a valid Telegram webhook secret, matching sender, private chat and contact user IDs, and a recent pending request belonging to the mapped customer. The plugin saves the phone using the WooCommerce customer API.

### Webhook setup

* The WordPress PHP container must have `TELEGRAM_BOT_TOKEN`. The plugin derives a site-specific secret using that token and the WordPress auth salt. Optionally pass a separate `TELEGRAM_WEBHOOK_SECRET` in the container environment (1–256 ASCII letters, numbers, underscores or hyphens). Keep it private and stable. If using a separate secret, inject it via the Docker Compose environment as for the bot token.
* Ensure Telegram can reach the site's HTTPS REST URL through Cloudflare Tunnel. From the server, after installing the plugin, run the following command (adjust the container name).

```sh
docker exec wordpress-app php -r 'require "/var/www/html/wp-load.php"; echo TMC_Phone::setup_webhook(), PHP_EOL;'
```

This registers the contact endpoint only when the bot has no webhook. If it already uses another webhook, the existing integration must forward contact updates to the WordPress REST endpoint `/wp-json/telegram-customer-login/v1/contact-webhook` with the correct `X-Telegram-Bot-Api-Secret-Token` header. Configure a shared, separate environment secret in that case. Do not switch a bot that uses getUpdates polling to a webhook without coordinating with its handler. If you change the secret or rotate the token, coordinate updating the Telegram webhook secret as well.

### Testing

Run the security and frontend contract tests from the plugin directory.

```sh
php tests/phone-contract.php
node tests/phone-browser.cjs
```

For an isolated WordPress/MariaDB integration test using local Docker images, pass the absolute plugin and WooCommerce directories. The script creates a private test network and database and removes them when finished.

```sh
sh tests/run-wordpress-isolated.sh /path/to/telegram-customer-login /path/to/woocommerce
```

Then in a Telegram test Mini App, open checkout, click **Share Telegram Phone Number**, approve the native dialog and confirm that the billing phone is populated and persists in the customer profile. Test declining and manual entry, a different Telegram user's contact, a contact sent without a pending request, and both Classic and Block Checkout.

## Telegram profile and Cambodia address fields

The verified Telegram first and last names fill empty core profile, billing and shipping name fields. Existing customer edits are preserved. The signed HTTPS profile-photo URL is used as the WordPress avatar when Telegram provides it, and removed when Telegram no longer provides a photo. The customizer's explicitly uploaded avatar has priority. Reopening the Mini App with fresh signed data refreshes these details.

For Cambodian addresses, WooCommerce offers the 24 provinces and Phnom Penh using ISO 3166-2 codes. The checkout restores the province field when ThemeHigh has disabled it. Town/city suggestions include provincial centres and selected major towns, while the normal text field accepts any location. The province/city list applies at checkout and when editing a WooCommerce address. Sources: [Cambodia Gazetteer](https://db.ncdd.gov.kh/gazetteer/view/index.castle), [PCGN Cambodia factfile](https://assets.publishing.service.gov.uk/media/6a33d3aec6e94f095f3efa35/Cambodia_Toponymic_Factfile.pdf).

## Checkout feature switches

Open WooCommerce → Checkout Form → Billing Fields. The Telegram Mini App & Cambodia panel lets the store administrator switch name copying, the phone-sharing button, city suggestions, and Telegram avatars on or off. Save the panel separately using **Save Telegram settings**. The normal ThemeHigh field table controls field visibility (including Province / Capital, Town / City, and Phone). Saved customer details are retained when a feature is disabled.

When ThemeHigh disables the Country / Region selector, checkout retains an invisible, required country field using the WooCommerce store country, provided it is allowed for billing or shipping. An enabled selector keeps its normal behavior. This supplies the address country needed by payment, tax and shipping validation without displaying a country selector.
