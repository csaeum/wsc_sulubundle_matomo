#!/usr/bin/env bash
# This file is part of WSC Sulu Matomo Bundle.
#
# (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
#
# This source file is subject to the GNU Affero General Public License v3
# that is bundled with this source code in the file LICENSE.
#
# Integration test: real Sulu kernel (prod with SuluHttpCache, dev without), mock Matomo.
#
# Run inside the DDEV web container of a Sulu 3 test project, with the bundle mirrored to
# packages/wsc_sulubundle_matomo (see docs/setup.md):
#
#   ddev exec packages/wsc_sulubundle_matomo/tests/Integration/run.sh
#
# The Sulu project is only read. State lives in var/cache/matomo-test and var/matomo-test-share
# (both removed at the end) and a temp directory.

set -u

BUNDLE_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
export WSC_TEST_PROJECT_DIR="${WSC_TEST_PROJECT_DIR:-/var/www/html}"
HOST="${WSC_TEST_HOST:-sulu-bundles.ddev.site}"
MOCK_PORT=18098
PROD_PORT=18099
DEV_PORT=18100
SITE_ID=42
WORK="$(mktemp -d)"
LOG="$WORK/matomo.log"
PIDS=()
FAILED=0
PASSED=0

cleanup() {
    for pid in "${PIDS[@]}"; do kill "$pid" 2>/dev/null; done
    wait 2>/dev/null
    rm -rf "$WORK" "$WSC_TEST_PROJECT_DIR/var/cache/matomo-test" "$WSC_TEST_PROJECT_DIR/var/matomo-test-share"
}
trap cleanup EXIT

pass() { PASSED=$((PASSED + 1)); echo "  ok   $1"; }
fail() { FAILED=$((FAILED + 1)); echo "  FAIL $1"; }

check() { # check <description> <expected> <actual>
    if [ "$2" = "$3" ]; then pass "$1"; else fail "$1 (expected '$2', got '$3')"; fi
}

wait_for_port() {
    for _ in $(seq 1 50); do
        (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null && return 0
        sleep 0.2
    done
    echo "port $1 did not open"; exit 2
}

start_mock() { # start_mock [delay-seconds]
    MOCK_MATOMO_LOG="$LOG" MOCK_MATOMO_DELAY="${1:-0}" \
        php -S "127.0.0.1:$MOCK_PORT" "$BUNDLE_DIR/tests/Integration/mock-matomo.php" >"$WORK/mock.out" 2>&1 &
    MOCK_PID=$!
    PIDS+=("$MOCK_PID")
    wait_for_port "$MOCK_PORT"
}

stop_mock() { kill "$MOCK_PID" 2>/dev/null; wait "$MOCK_PID" 2>/dev/null; }

start_app() { # start_app <env> <debug> <port> <log> [timeout]
    APP_ENV="$1" APP_DEBUG="$2" APP_SHARE_DIR=var/matomo-test-share \
    WSC_MATOMO_AI_ENABLED=1 WSC_MATOMO_AI_SOURCE=sulu-test WSC_MATOMO_AI_TIMEOUT="${5:-2}" \
    WSC_TEST_MATOMO_URL="http://127.0.0.1:$MOCK_PORT" WSC_TEST_SITE_ID="$SITE_ID" \
        php -S "127.0.0.1:$3" "$BUNDLE_DIR/tests/Integration/public/index.php" >"$4" 2>&1 &
    PIDS+=("$!")
    APP_PID=$!
    wait_for_port "$3"
}

stop_app() { kill "$APP_PID" 2>/dev/null; wait "$APP_PID" 2>/dev/null; }

reqs() { # number of requests the mock received (waits briefly for the deferred send)
    sleep "${1:-0.7}"
    [ -f "$LOG" ] && wc -l <"$LOG" | tr -d ' ' || echo 0
}

field() { # field <line-number> <body-field>
    php -r '$l = file($argv[1])[(int) $argv[2] - 1] ?? "{}"; $d = json_decode($l, true); echo $d["body"][$argv[3]] ?? ($d[$argv[3]] ?? "");' "$LOG" "$1" "$2"
}

BOT_CHATGPT='Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot'
BROWSER='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36'
GOOGLEBOT='Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'

get() { # get <port> <path> <user-agent> [extra curl args] -> prints "status" and writes headers to $WORK/headers
    local port="$1" path="$2" ua="$3"
    shift 3
    curl -s -o /dev/null -D "$WORK/headers" -w '%{http_code}' -H "Host: $HOST" -A "$ua" "$@" "http://127.0.0.1:$port$path"
}

header() { grep -i "^$1:" "$WORK/headers" | head -1 | tr -d '\r' | cut -d' ' -f2-; }

no_internal_headers() { # $1 = description
    if grep -qi '^X-WSC-Matomo' "$WORK/headers"; then fail "$1: internal header leaked"; else pass "$1: no internal header in response"; fi
}

rm -rf "$WSC_TEST_PROJECT_DIR/var/cache/matomo-test" "$WSC_TEST_PROJECT_DIR/var/matomo-test-share"
: >"$LOG"

echo "== prod: SuluHttpCache (APP_ENV=prod, APP_DEBUG=1 for the X-Cache header)"
start_mock
start_app prod 1 "$PROD_PORT" "$WORK/app-prod.out"

status="$(get "$PROD_PORT" / "$BOT_CHATGPT")"
check "bot first request (cache MISS): status" 200 "$status"
check "bot first request: X-Cache" MISS "$(header X-Cache)"
no_internal_headers "MISS"
check "bot first request: exactly 1 matomo request" 1 "$(reqs)"
check "  idsite" "$SITE_ID" "$(field 1 idsite)"
check "  rec" 1 "$(field 1 rec)"
check "  recMode" 1 "$(field 1 recMode)"
check "  ua" "$BOT_CHATGPT" "$(field 1 ua)"
check "  url" "http://$HOST/" "$(field 1 url)"
check "  http_status" 200 "$(field 1 http_status)"
check "  source" sulu-test "$(field 1 source)"
check "  endpoint path" /matomo.php "$(field 1 path)"
check "  method" POST "$(field 1 method)"

status="$(get "$PROD_PORT" / "$BOT_CHATGPT")"
check "bot second request (cache HIT): status" 200 "$status"
check "bot second request: X-Cache" HIT "$(header X-Cache)"
no_internal_headers "HIT"
check "bot second request: exactly 1 more matomo request" 2 "$(reqs)"
check "  HIT idsite (target survived the cache)" "$SITE_ID" "$(field 2 idsite)"
check "  HIT url" "http://$HOST/" "$(field 2 url)"

get "$PROD_PORT" / "$BROWSER" >/dev/null
check "browser (HIT): X-Cache" HIT "$(header X-Cache)"
no_internal_headers "browser"
get "$PROD_PORT" / "$GOOGLEBOT" >/dev/null
no_internal_headers "googlebot"
check "browser and googlebot: no new request" 2 "$(reqs)"

status="$(get "$PROD_PORT" /admin/ "$BOT_CHATGPT")"
check "admin path with bot UA: no new request" 2 "$(reqs)"
get "$PROD_PORT" / "$BOT_CHATGPT" -X POST -d x=1 >/dev/null
check "POST with bot UA: no new request" 2 "$(reqs)"
get "$PROD_PORT" / "$BOT_CHATGPT" -H 'X-Requested-With: XMLHttpRequest' >/dev/null
check "XHR with bot UA: no new request" 2 "$(reqs)"
get "$PROD_PORT" / "$BOT_CHATGPT" -H 'Accept: application/json' >/dev/null
check "JSON Accept with bot UA: no new request" 2 "$(reqs)"

status="$(get "$PROD_PORT" /gibt-es-nicht "$BOT_CHATGPT")"
check "unknown page: status" 404 "$status"
check "unknown page: tracked once" 3 "$(reqs)"
check "  http_status 404" 404 "$(field 3 http_status)"

for ua in 'Claude-User/1.0' 'Perplexity-User/1.0'; do
    get "$PROD_PORT" / "Mozilla/5.0 (compatible; $ua)" >/dev/null
done
check "other chatbots (Claude-User, Perplexity-User) tracked" 5 "$(reqs)"

echo "== prod: Matomo down"
stop_mock
status="$(get "$PROD_PORT" /nicht-da-1 "$BOT_CHATGPT" -w '%{http_code} %{time_total}')"
echo "  status/time: $status"
check "matomo down: response still 200/404 (not 5xx)" 404 "${status:0:3}"
sleep 1
if grep -q 'wsc/sulu-matomo-bundle' "$WORK/app-prod.out"; then pass "matomo down: failure logged"; else fail "matomo down: failure not logged"; fi
stop_app

echo "== prod: slow Matomo (5s) with timeout 1s"
start_mock 5
start_app prod 1 "$PROD_PORT" "$WORK/app-prod2.out" 1
get "$PROD_PORT" / "$BROWSER" >/dev/null # warm up the container ...
get "$PROD_PORT" /warmup-404 "$BROWSER" >/dev/null # ... and the error page (Twig compile would skew the timing)
# Uncached URLs, so the kernel runs (cache MISS). The built-in server is single threaded and, without a
# Content-Length header (404 page), only closes the connection when the script ends. Hence: time to the first byte
# for the 404 page, total time for a 200 page (has Content-Length). Under PHP-FPM, Response::send() uses
# fastcgi_finish_request() and the client is released before the deferred send.
read -r status first_byte < <(curl -s -o /dev/null -w '%{http_code} %{time_starttransfer}\n' -H "Host: $HOST" -A "$BOT_CHATGPT" "http://127.0.0.1:$PROD_PORT/nicht-da-2")
check "slow matomo: bot still gets its answer (404 page)" 404 "$status"
if php -r 'exit((float) $argv[1] < 1.0 ? 0 : 1);' "$first_byte"; then pass "slow matomo: 404 page starts in ${first_byte}s (< 1s)"; else fail "slow matomo delayed the first byte (${first_byte}s)"; fi
sleep 1.5 # the server is busy with the deferred send of the previous request
read -r status total < <(curl -s -o /dev/null -w '%{http_code} %{time_total}\n' -H "Host: $HOST" -A "$BOT_CHATGPT" "http://127.0.0.1:$PROD_PORT/?slow=1")
check "slow matomo: bot still gets its answer (200 page)" 200 "$status"
if php -r 'exit((float) $argv[1] < 1.0 ? 0 : 1);' "$total"; then pass "slow matomo: 200 page completes in ${total}s (< 1s)"; else fail "slow matomo delayed the 200 page (${total}s)"; fi
sleep 2.5
if grep -q 'wsc/sulu-matomo-bundle.*not reachable' "$WORK/app-prod2.out"; then pass "slow matomo: timeout (1s) logged, request aborted"; else fail "slow matomo: no timeout entry in log"; fi
stop_app
stop_mock

echo "== dev: no HTTP cache, kernel listener only"
: >"$LOG"
start_mock
start_app dev 1 "$DEV_PORT" "$WORK/app-dev.out"

status="$(get "$DEV_PORT" / "$BOT_CHATGPT")"
check "dev bot request: status" 200 "$status"
no_internal_headers "dev"
check "dev bot request: exactly 1 matomo request" 1 "$(reqs 1.2)"
check "  idsite" "$SITE_ID" "$(field 1 idsite)"
check "  url" "http://$HOST/" "$(field 1 url)"
check "  http_status" 200 "$(field 1 http_status)"
get "$DEV_PORT" / "$BOT_CHATGPT" >/dev/null
check "dev second request: 1 more (no cache)" 2 "$(reqs 1.2)"
get "$DEV_PORT" / "$BROWSER" >/dev/null
get "$DEV_PORT" / "$GOOGLEBOT" >/dev/null
get "$DEV_PORT" /admin/ "$BOT_CHATGPT" >/dev/null
get "$DEV_PORT" / "$BOT_CHATGPT" -X POST -d x=1 >/dev/null
get "$DEV_PORT" / "$BOT_CHATGPT" -H 'X-Requested-With: XMLHttpRequest' >/dev/null
check "dev negatives (browser, googlebot, admin, POST, XHR): no new request" 2 "$(reqs 1.2)"
stop_app
stop_mock

echo
echo "passed: $PASSED, failed: $FAILED"
[ "$FAILED" -eq 0 ]
