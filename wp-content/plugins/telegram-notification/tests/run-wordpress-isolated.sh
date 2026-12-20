#!/bin/sh
set -eu
plugin_dir="$1"
woo_dir="$2"
notification_dir="$3"
network="tmc-test-$$"
db="tmc-db-$$"
cleanup() {
  docker rm -fv "$db" >/dev/null 2>&1 || true
  docker network rm "$network" >/dev/null 2>&1 || true
}
trap cleanup EXIT
docker network create --internal "$network" >/dev/null
docker run -d --name "$db" --network "$network" -e MARIADB_ROOT_PASSWORD=isolated-test-only -e MARIADB_DATABASE=wordpress -e MARIADB_USER=wordpress -e MARIADB_PASSWORD=isolated-test-only mariadb:11.4 >/dev/null
i=0
until docker exec "$db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; do
  i=$((i+1))
  [ "$i" -lt 30 ] || exit 1
  sleep 1
done
docker run --rm --network "$network" --mount "type=bind,src=$plugin_dir,dst=/plugin,readonly" --mount "type=bind,src=$woo_dir,dst=/woo,readonly" --mount "type=bind,src=$notification_dir,dst=/notification,readonly" -e TMC_DISPOSABLE_TEST=1 -e TELEGRAM_BOT_TOKEN=123:test-only -e TELEGRAM_WEBHOOK_SECRET=isolated-test-secret -e TEST_DB_HOST="$db" --entrypoint sh wordpress:php8.3-apache -c '
set -eu
cp -a /usr/src/wordpress /tmp/tmc-wp
ln -s /plugin /tmp/tmc-wp/wp-content/plugins/telegram-customer-login
ln -s /woo /tmp/tmc-wp/wp-content/plugins/woocommerce
ln -s /notification /tmp/tmc-wp/wp-content/plugins/telegram-notification
cat > /tmp/tmc-wp/wp-config.php <<EOF
<?php
define("DB_NAME", "wordpress");
define("DB_USER", "wordpress");
define("DB_PASSWORD", "isolated-test-only");
define("DB_HOST", getenv("TEST_DB_HOST"));
define("DB_CHARSET", "utf8mb4");
define("DB_COLLATE", "");
define("WP_HOME", "https://example.invalid");
define("WP_SITEURL", "https://example.invalid");
define("DISABLE_WP_CRON", true);
define("WP_HTTP_BLOCK_EXTERNAL", true);
\$table_prefix = "wp_";
if (!defined("ABSPATH")) define("ABSPATH", __DIR__ . "/");
require ABSPATH . "wp-settings.php";
EOF
php /plugin/tests/phone-wordpress.php
php /notification/tests/wordpress-flow.php
php /notification/tests/wordpress-orders.php
'
