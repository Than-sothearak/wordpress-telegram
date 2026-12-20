# Telegram Notification for WooCommerce

Separate plugin using the existing Telegram Mini App login bot and customer Telegram IDs. Activate WooCommerce and Telegram Mini App Customer Login first. The existing `TELEGRAM_BOT_TOKEN` environment variable is reused without storing or displaying it.

Open **WooCommerce → Telegram Notification**. All WooCommerce order status events and the order-received event are enabled by default. Customer and admin delivery can each be switched off. Add admin chat IDs manually or generate a one-time pairing code and send the command to the bot from your personal chat or store group. For groups, add the bot and send `/connect@YourBotUsername CODE` if privacy mode is enabled. Generate a separate code for each chat. Refresh the settings page after pairing and use **Send test notification** to verify delivery.

Telegram can only deliver to a customer who has started the bot or granted it permission to send messages; linked customers who need permission can use the **Enable Telegram order notifications** button at checkout or on My Account. Order messages include the store name, order number and date, status, product names, quantities, prices, subtotal, total, payment method, and billing address. They contain no store or order links. Delivery uses WooCommerce Action Scheduler, retries transient failures, and records completed deliveries so retries skip destinations that already received that event. Repeated genuine status transitions generate new notifications. No webhook is replaced; pairing listens to the existing secret-authenticated contact webhook.

See WooCommerce → Status → Scheduled Actions for background tasks in the `telegram-notification` group. A customer who blocks the bot cannot receive Telegram notifications.

## Development tests

Run `php tests/notification-contract.php` for event, destination and pairing contract checks. Run `node --check assets/write-access.js` for frontend syntax. The Docker integration runner uses an isolated MariaDB database and local WordPress image. Pass absolute paths to the existing login plugin (including its isolated test installer), WooCommerce, and this plugin:

```sh
sh tests/run-wordpress-isolated.sh /path/to/telegram-customer-login /path/to/woocommerce /path/to/telegram-notification
```

Tests create disposable orders and assert queued events and webhook pairing without sending Telegram messages.

If WordPress runs in an Apache Docker container behind Cloudflare Tunnel and public loopback requests time out, enable **Use local WordPress cron** in the notification settings. WP-Cron requests then use the container's local HTTP address with the original site Host and forwarded HTTPS header. This restores scheduled actions without changing WordPress core or the public site URL.


## WooCommerce email content

For statuses with a corresponding WooCommerce email, the plugin renders the native plain-text email template using the configured email heading, translated text, order details, and additional content. Telegram displays the result with compact headings and separators. Website/order URLs and placeholder Telegram emails are removed. Statuses without a corresponding email and unusually long emails use the compact order summary.

When local cron is enabled, a new order notification also starts the Action Scheduler asynchronous runner through the local container after checkout saves the order, so delivery does not depend on another page visit. Scheduled cron remains the fallback for retries.
