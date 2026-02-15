#!/usr/bin/env bash
set -u
set -o pipefail

# Run from Mac. Checks execute on staging via SSH and inside the WP container via docker exec.
STAGE_HOST="${STAGE_HOST:-}"
SITE_URL="${SITE_URL:-https://stage.glassgovernment.org}"
LOCAL_SITE_URL="${LOCAL_SITE_URL:-http://127.0.0.1}"
WP_CONTAINER="${WP_CONTAINER:-wp-stage-wordpress-1}"
CONTAINER_PLUGINS_PATH="${CONTAINER_PLUGINS_PATH:-/var/www/html/wp-content/plugins}"
WP_ROOT="${WP_ROOT:-/var/www/html}"
SSH_TIMEOUT="${SSH_TIMEOUT:-8}"
HTTP_TIMEOUT="${HTTP_TIMEOUT:-15}"
MAP_SHORTCODE_FALLBACK="${MAP_SHORTCODE_FALLBACK:-glass_gov_district_lookup}"
SSH_CONFIG_FILE="${SSH_CONFIG_FILE:-/dev/null}"

ALLOWLIST_TARGETS=("library-core" "glass-government-api" "gg-fullcalendar" "gg-dashboards" "district-maps" "ops")

PASS_COUNT=0
WARN_COUNT=0
FAIL_COUNT=0

usage() {
  cat <<'USAGE'
Usage:
  STAGE_HOST=jade@82.25.90.218 ./ops/smoke.sh

Optional environment:
  SITE_URL=https://stage.glassgovernment.org
  WP_CONTAINER=wp-stage-wordpress-1
  CONTAINER_PLUGINS_PATH=/var/www/html/wp-content/plugins
USAGE
}

pass() {
  PASS_COUNT=$((PASS_COUNT + 1))
  printf "PASS | %s\n" "$1"
}

warn() {
  WARN_COUNT=$((WARN_COUNT + 1))
  printf "WARN | %s\n" "$1"
  if [[ -n "${2:-}" ]]; then
    printf "WARN | detail: %s\n" "$2"
  fi
}

fail() {
  FAIL_COUNT=$((FAIL_COUNT + 1))
  printf "FAIL | %s\n" "$1"
  if [[ -n "${2:-}" ]]; then
    printf "FAIL | repro: %s\n" "$2"
  fi
  if [[ -n "${3:-}" ]]; then
    printf "FAIL | detail: %s\n" "$3"
  fi
}

ssh_run() {
  ssh -F "${SSH_CONFIG_FILE}" -o BatchMode=yes -o ConnectTimeout="${SSH_TIMEOUT}" "${STAGE_HOST}" "$1"
}

docker_run() {
  local inner="$1"
  ssh_run "docker exec ${WP_CONTAINER} sh -lc $(printf '%q' "$inner")"
}

if [[ "${1:-}" == "-h" || "${1:-}" == "--help" ]]; then
  usage
  exit 0
fi

if [[ -z "${STAGE_HOST}" ]]; then
  echo "FAIL | STAGE_HOST is required." >&2
  echo "FAIL | repro: STAGE_HOST=jade@82.25.90.218 ./ops/smoke.sh" >&2
  exit 1
fi

DEBUG_LOG_BASE_BYTES=""
if docker_run "test -f '${WP_ROOT}/wp-content/debug.log'" >/dev/null 2>&1; then
  DEBUG_LOG_BASE_BYTES="$(docker_run "wc -c < '${WP_ROOT}/wp-content/debug.log' | tr -d ' '" 2>/dev/null || true)"
fi

START_DATE="$(date +%Y-%m-%d)"
END_DATE="$(python3 -c 'from datetime import date, timedelta; print((date.today() + timedelta(days=30)).isoformat())' 2>/dev/null || date +%Y-%m-%d)"
EVENTS_URL="${LOCAL_SITE_URL%/}/wp-json/ggfc/v1/events?start=${START_DATE}&end=${END_DATE}"
HOMEPAGE_URL="${LOCAL_SITE_URL%/}/"
PUBLIC_HOMEPAGE_URL="${SITE_URL%/}/"

echo "=== STAGING SMOKE ==="
echo "Host: ${STAGE_HOST}"
echo "Site: ${SITE_URL}"
echo "Container: ${WP_CONTAINER}"
echo ""

ssh_check_cmd="echo connected"
if ssh_out="$(ssh_run "${ssh_check_cmd}" 2>&1)"; then
  pass "SSH connectivity"
else
  fail "SSH connectivity" "ssh ${STAGE_HOST} '${ssh_check_cmd}'" "${ssh_out}"
fi

wp_load_cmd="docker exec ${WP_CONTAINER} php -r 'require \"/var/www/html/wp-load.php\"; echo \"OK\\n\";'"
if wp_load_out="$(ssh_run "${wp_load_cmd}" 2>&1)"; then
  if printf "%s\n" "${wp_load_out}" | grep -q "OK"; then
    pass "WP loads in container (wp-load.php)"
  else
    fail "WP loads in container (wp-load.php)" "ssh ${STAGE_HOST} \"${wp_load_cmd}\"" "Expected output to include OK."
  fi
else
  fail "WP loads in container (wp-load.php)" "ssh ${STAGE_HOST} \"${wp_load_cmd}\"" "${wp_load_out}"
fi

for plugin in "${ALLOWLIST_TARGETS[@]}"; do
  plugin_check_cmd="test -d '${CONTAINER_PLUGINS_PATH}/${plugin}'"
  if docker_run "${plugin_check_cmd}" >/dev/null 2>&1; then
    pass "Plugin dir exists: ${plugin}"
  else
    fail "Plugin dir exists: ${plugin}" "ssh ${STAGE_HOST} \"docker exec ${WP_CONTAINER} sh -lc 'ls -la ${CONTAINER_PLUGINS_PATH}'\""
  fi
done

events_body="$(mktemp)"
events_err="$(mktemp)"
events_json_ok="0"
events_status_cmd="curl -sS --max-time ${HTTP_TIMEOUT} -o /dev/null -w '%{http_code}' '${EVENTS_URL}'"
events_body_cmd="curl -sS --max-time ${HTTP_TIMEOUT} '${EVENTS_URL}'"
if events_status="$(docker_run "${events_status_cmd}" 2>"${events_err}")"; then
  if [[ "${events_status}" == "200" ]]; then
    if docker_run "${events_body_cmd}" >"${events_body}" 2>>"${events_err}" && python3 -c 'import json,sys; json.load(open(sys.argv[1], encoding="utf-8"))' "${events_body}" >/dev/null 2>&1; then
      pass "REST /wp-json/ggfc/v1/events returns HTTP 200 + JSON (container-local)"
      events_json_ok="1"
    else
      fail "REST /wp-json/ggfc/v1/events returns JSON (container-local)" "ssh ${STAGE_HOST} \"docker exec ${WP_CONTAINER} sh -lc 'curl -sS ${EVENTS_URL} | python3 -m json.tool'\"" "Response was not valid JSON."
    fi
  else
    fail "REST /wp-json/ggfc/v1/events returns HTTP 200 (container-local)" "ssh ${STAGE_HOST} \"docker exec ${WP_CONTAINER} sh -lc 'curl -i ${EVENTS_URL}'\"" "HTTP status: ${events_status}"
  fi
else
  fail "REST /wp-json/ggfc/v1/events reachable (container-local)" "ssh ${STAGE_HOST} \"docker exec ${WP_CONTAINER} sh -lc 'curl -i ${EVENTS_URL}'\"" "$(cat "${events_err}")"
fi

hash_diag="events endpoint validation failed before hash check"
if [[ "${events_json_ok}" == "1" ]] && hash_diag="$(python3 - "${events_body}" <<'PY'
import json
import sys

path = sys.argv[1]
data = json.load(open(path, encoding="utf-8"))

if not isinstance(data, list):
    print("FIRST_KEYS=(payload not a list)")
    print("FIRST_EXTENDEDPROPS_KEYS=(payload not a list)")
    print("HASH_FOUND=0")
    sys.exit(22)

if len(data) == 0:
    print("FIRST_KEYS=(no items)")
    print("FIRST_EXTENDEDPROPS_KEYS=(no items)")
    print("HASH_FOUND=0")
    sys.exit(23)

first = data[0]
if isinstance(first, dict):
    first_keys = ",".join(sorted(first.keys())) if first else "(empty object)"
    ext = first.get("extendedProps")
    if isinstance(ext, dict):
        ext_keys = ",".join(sorted(ext.keys())) if ext else "(empty object)"
    else:
        ext_keys = "(missing or non-object)"
else:
    first_keys = "(first item non-object)"
    ext_keys = "(first item non-object)"

hash_found = False
for item in data:
    if not isinstance(item, dict):
        continue
    raw_hash = item.get("raw_data_hash")
    if isinstance(raw_hash, str) and raw_hash.strip():
        hash_found = True
        break
    ext = item.get("extendedProps")
    if isinstance(ext, dict):
        ext_hash = ext.get("raw_data_hash")
        if isinstance(ext_hash, str) and ext_hash.strip():
            hash_found = True
            break

print(f"FIRST_KEYS={first_keys}")
print(f"FIRST_EXTENDEDPROPS_KEYS={ext_keys}")
print(f"HASH_FOUND={1 if hash_found else 0}")
sys.exit(0 if hash_found else 24)
PY
)"; then
  pass "Hash invariant: events include non-empty raw_data_hash (top-level or extendedProps)"
else
  fail "Hash invariant: events include non-empty raw_data_hash (top-level or extendedProps)" \
    "ssh ${STAGE_HOST} \"docker exec ${WP_CONTAINER} sh -lc 'curl -sS ${EVENTS_URL} | python3 -m json.tool | head -n 120'\"" \
    "${hash_diag}"
  printf "FAIL | next: ssh %s \"docker exec %s grep -RIn 'raw_data_hash' /var/www/html/wp-content/plugins/glass-government-api /var/www/html/wp-content/plugins/library-core\"\n" "${STAGE_HOST}" "${WP_CONTAINER}"
  printf "FAIL | next: ssh %s \"docker exec %s wp --allow-root db query \\\"SELECT event_id, raw_data_hash FROM wp_lc_events ORDER BY id DESC LIMIT 10;\\\"\"\n" "${STAGE_HOST}" "${WP_CONTAINER}"
fi

rm -f "${events_body}" "${events_err}"

calendar_shortcode_php='require "/var/www/html/wp-load.php"; $out = do_shortcode("[gg_fullcalendar preset=\"month\" aria_label=\"Smoke Test\"]"); if (trim($out) === "") { fwrite(STDERR, "empty markup\n"); exit(1); } echo "OK\n";'
calendar_shortcode_cmd="docker exec ${WP_CONTAINER} php -r '${calendar_shortcode_php}'"
if calendar_out="$(ssh_run "${calendar_shortcode_cmd}" 2>&1)"; then
  if printf "%s\n" "${calendar_out}" | grep -q "OK"; then
    pass "Shortcode render: [gg_fullcalendar ...] non-empty"
  else
    fail "Shortcode render: [gg_fullcalendar ...] non-empty" "ssh ${STAGE_HOST} \"${calendar_shortcode_cmd}\"" "Expected output to include OK."
  fi
else
  fail "Shortcode render: [gg_fullcalendar ...] non-empty" "ssh ${STAGE_HOST} \"${calendar_shortcode_cmd}\"" "${calendar_out}"
fi

detect_shortcode_cmd="grep -RhoE \"add_shortcode[[:space:]]*\\([[:space:]]*['\\\"][^'\\\"]+['\\\"]\" '${CONTAINER_PLUGINS_PATH}/district-maps' 2>/dev/null | head -n 1"
map_shortcode_raw="$(docker_run "${detect_shortcode_cmd}" 2>/dev/null || true)"
map_shortcode="$(printf "%s\n" "${map_shortcode_raw}" | sed -E "s/.*add_shortcode[[:space:]]*\\([[:space:]]*['\"]([^'\"]+)['\"].*/\\1/" | head -n 1)"
if [[ -z "${map_shortcode}" ]]; then
  map_shortcode="${MAP_SHORTCODE_FALLBACK}"
  warn "Map shortcode detection returned empty. Using fallback shortcode '${map_shortcode}'."
else
  pass "Map shortcode detected: [${map_shortcode}]"
fi

map_shortcode_php="require \"${WP_ROOT}/wp-load.php\"; \$tag = \"[${map_shortcode}]\"; \$out = do_shortcode(\$tag); if (trim(\$out) === \"\" || trim(\$out) === \$tag) { fwrite(STDERR, \"shortcode did not render\\n\"); exit(1); } echo \"OK\\n\";"
map_shortcode_cmd="docker exec ${WP_CONTAINER} php -r '${map_shortcode_php}'"
if map_out="$(ssh_run "${map_shortcode_cmd}" 2>&1)"; then
  if printf "%s\n" "${map_out}" | grep -q "OK"; then
    pass "Shortcode render: [${map_shortcode}] non-empty"
  else
    fail "Shortcode render: [${map_shortcode}] non-empty" "ssh ${STAGE_HOST} \"${map_shortcode_cmd}\"" "Expected output to include OK."
  fi
else
  fail "Shortcode render: [${map_shortcode}] non-empty" "ssh ${STAGE_HOST} \"${map_shortcode_cmd}\"" "${map_out}"
fi

if docker_run "test -f '${WP_ROOT}/wp-content/debug.log'" >/dev/null 2>&1; then
  if [[ "${DEBUG_LOG_BASE_BYTES}" =~ ^[0-9]+$ ]]; then
    fatal_scan_cmd="tail -c +$((DEBUG_LOG_BASE_BYTES + 1)) '${WP_ROOT}/wp-content/debug.log' | grep -n 'Fatal error' || true"
  else
    fatal_scan_cmd="tail -n 1200 '${WP_ROOT}/wp-content/debug.log' | grep -n 'Fatal error' || true"
  fi
  fatal_lines="$(docker_run "${fatal_scan_cmd}" 2>/dev/null || true)"
  if [[ -n "${fatal_lines}" ]]; then
    fail "debug.log recent Fatal error scan" "ssh ${STAGE_HOST} \"docker exec ${WP_CONTAINER} sh -lc '${fatal_scan_cmd}'\"" "${fatal_lines}"
  else
    pass "debug.log recent Fatal error scan (clean)"
  fi
else
  warn "debug.log missing; fatal scan skipped." "ssh ${STAGE_HOST} \"docker exec ${WP_CONTAINER} sh -lc 'ls -la ${WP_ROOT}/wp-content'\""
fi

home_err="$(mktemp)"
home_status_cmd="curl -sS --max-time ${HTTP_TIMEOUT} -o /dev/null -w '%{http_code}' '${HOMEPAGE_URL}'"
if home_status="$(docker_run "${home_status_cmd}" 2>"${home_err}")"; then
  if [[ "${home_status}" == "200" ]]; then
    pass "HTTP sanity: homepage returns 200 (container-local)"
  elif [[ "${home_status}" == "301" || "${home_status}" == "302" ]]; then
    pass "HTTP sanity: homepage redirect is healthy (container-local HTTP ${home_status})"
  else
    fail "HTTP sanity: homepage returns 200 or expected redirect (container-local)" "ssh ${STAGE_HOST} \"docker exec ${WP_CONTAINER} sh -lc 'curl -i ${HOMEPAGE_URL}'\"" "HTTP status: ${home_status}"
  fi
else
  fail "HTTP sanity: homepage reachable (container-local)" "ssh ${STAGE_HOST} \"docker exec ${WP_CONTAINER} sh -lc 'curl -i ${HOMEPAGE_URL}'\"" "$(cat "${home_err}")"
fi
rm -f "${home_err}"

public_home_err="$(mktemp)"
public_home_status_cmd="curl -sS --max-time ${HTTP_TIMEOUT} -o /dev/null -w '%{http_code}' '${PUBLIC_HOMEPAGE_URL}'"
if public_home_status="$(ssh_run "${public_home_status_cmd}" 2>"${public_home_err}")"; then
  if [[ "${public_home_status}" == "200" ]]; then
    pass "HTTP sanity: public homepage returns 200"
  else
    warn "HTTP sanity: public homepage returned ${public_home_status} (optional check)." "ssh ${STAGE_HOST} \"curl -i '${PUBLIC_HOMEPAGE_URL}'\""
  fi
else
  warn "HTTP sanity: public homepage check failed (optional check)." "$(cat "${public_home_err}")"
fi
rm -f "${public_home_err}"

echo ""
echo "=== SMOKE SUMMARY ==="
echo "PASS: ${PASS_COUNT}"
echo "WARN: ${WARN_COUNT}"
echo "FAIL: ${FAIL_COUNT}"

if [[ "${FAIL_COUNT}" -gt 0 ]]; then
  exit 1
fi
exit 0
