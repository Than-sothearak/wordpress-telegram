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
