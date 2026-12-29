#!/usr/bin/env bash
# Payment tests on this computer: a stand-in for Razorpay, a FRESH database, no real money or keys.
#   MYSQL_HOST=127.0.0.1 MYSQL_PORT=3306 MYSQL_DATABASE=auricity_pay_test MYSQL_USER=... MYSQL_PASSWORD=... scripts/payments-test.sh
set -u
cd "$(dirname "$0")/.."
export AURICITY_ADMIN_PIN=123456 RAZORPAY_KEY_SECRET=mock_key_secret_1 RAZORPAY_WEBHOOK_SECRET=mock_hook_secret_1 RAZORPAY_API_BASE=http://127.0.0.1:18099 PHP_CLI_SERVER_WORKERS=8
export UPLOAD_DIR=$(mktemp -d) AURICITY_MCP_KEY=mock_connector_key_for_local_tests_0001
pids=(); trap 'kill "${pids[@]}" 2>/dev/null; rm -rf "$UPLOAD_DIR"' EXIT
python3 scripts/mock-razorpay.py 18099 "$RAZORPAY_KEY_SECRET" & pids+=($!)
RAZORPAY_KEY_ID=rzp_live_mock00000001 php -d opcache.enable_cli=0 -S 127.0.0.1:18081 scripts/php-dev-router.php 2>/tmp/pay-live.log & pids+=($!)
RAZORPAY_KEY_ID=rzp_test_mock00000001 php -d opcache.enable_cli=0 -S 127.0.0.1:18082 scripts/php-dev-router.php 2>/tmp/pay-test.log & pids+=($!)
sleep 1.5
python3 scripts/payments-test.py http://127.0.0.1:18081 http://127.0.0.1:18082 http://127.0.0.1:18099 "$AURICITY_ADMIN_PIN" "$RAZORPAY_KEY_SECRET" "$RAZORPAY_WEBHOOK_SECRET" "$AURICITY_MCP_KEY"
