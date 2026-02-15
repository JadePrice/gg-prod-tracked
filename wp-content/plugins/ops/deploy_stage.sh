#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SRC_BASE="/Users/tessa/PycharmProjects/glass_government/glass_government/wordpress/wp-content/plugins"
DST_BASE_EXPECTED="/srv/wp-stage/html/wp-content/plugins"
DST_BASE="${DST_BASE:-${DST_BASE_EXPECTED}}"
STAGE_HOST="${STAGE_HOST:-}"
WP_CONTAINER="${WP_CONTAINER:-wp-stage-wordpress-1}"
SITE_URL="${SITE_URL:-https://stage.glassgovernment.org}"
DRY_RUN="${DRY_RUN:-0}"
CHECKSUM="${CHECKSUM:-0}"
DEPLOY_PLUGINS="${DEPLOY_PLUGINS:-library-core,glass-government-api,gg-fullcalendar,gg-dashboards,district-maps,ops}"
SSH_TIMEOUT="${SSH_TIMEOUT:-8}"
SMOKE_SCRIPT="${SCRIPT_DIR}/smoke.sh"
SSH_CONFIG_FILE="${SSH_CONFIG_FILE:-/dev/null}"
REPORT_BASE="${REPORT_BASE:-/tmp/gg-stage-deploy-reports}"
RUN_TS="$(date +%Y%m%d_%H%M%S)"
REPORT_DIR="${REPORT_BASE}/${RUN_TS}"

# Explicit allowlist and explicit source->target mapping.
ALLOWLIST=("library-core" "glass-government-api" "gg-fullcalendar" "gg-dashboards" "district-maps" "ops")

usage() {
  cat <<'USAGE'
Usage:
  STAGE_HOST=jade@82.25.90.218 DRY_RUN=1 ./ops/deploy_stage.sh
  STAGE_HOST=jade@82.25.90.218 ./ops/deploy_stage.sh

Optional environment:
  DEPLOY_PLUGINS="library-core,glass-government-api,gg-fullcalendar,gg-dashboards,district-maps,ops"
  CHECKSUM=1      # adds rsync --checksum
  WP_CONTAINER=wp-stage-wordpress-1
  SITE_URL=https://stage.glassgovernment.org
  REPORT_BASE=/tmp/gg-stage-deploy-reports
USAGE
}

log() {
  printf "[%s] %s\n" "$(date +"%Y-%m-%d %H:%M:%S")" "$*"
}

die() {
  log "ERROR: $*"
  exit 1
}

is_truthy() {
  case "$1" in
    1|true|TRUE|yes|YES|on|ON) return 0 ;;
    *) return 1 ;;
  esac
}

trim() {
  local value="$1"
  value="${value#"${value%%[![:space:]]*}"}"
  value="${value%"${value##*[![:space:]]}"}"
  printf "%s" "$value"
}

is_allowlisted() {
  local needle="$1"
  local plugin
  for plugin in "${ALLOWLIST[@]}"; do
    if [[ "$plugin" == "$needle" ]]; then
      return 0
    fi
  done
  return 1
}

target_for_source() {
  case "$1" in
    library-core) printf "library-core" ;;
    glass-government-api) printf "glass-government-api" ;;
    gg-fullcalendar) printf "gg-fullcalendar" ;;
    gg-dashboards) printf "gg-dashboards" ;;
    district-maps) printf "district-maps" ;;
    ops) printf "ops" ;;
    *) return 1 ;;
  esac
}

check_runtime_guardrails() {
  local dev_pattern
  local ingestion_cat
  local ingestion_hits
  local stage_vhost_dump
  local stage_hits
  dev_pattern='/home/jade/src|/srv/dev'

  ingestion_cat="$(ssh -F "${SSH_CONFIG_FILE}" -o BatchMode=yes -o ConnectTimeout="${SSH_TIMEOUT}" "${STAGE_HOST}" "systemctl cat gg-ingestion.service 2>/dev/null" || true)"
  [[ -n "${ingestion_cat}" ]] || die "Could not read gg-ingestion.service on ${STAGE_HOST}."
  ingestion_hits="$(printf "%s\n" "${ingestion_cat}" | grep -nE "${dev_pattern}" || true)"
  if [[ -n "${ingestion_hits}" ]]; then
    printf "%s\n" "${ingestion_hits}" | sed 's/^/OFFENDING | gg-ingestion.service | /'
    die "Refusing deploy: gg-ingestion.service references dev path(s). Repoint service to /srv/gg-python/current first."
  fi

  stage_vhost_dump="$(ssh -F "${SSH_CONFIG_FILE}" -o BatchMode=yes -o ConnectTimeout="${SSH_TIMEOUT}" "${STAGE_HOST}" "sudo nginx -T 2>&1 | awk 'BEGIN{show=0} /^# configuration file /{show = (\$0 ~ /stage\\.glassgovernment\\.org/)} show{print}'" || true)"
  [[ -n "${stage_vhost_dump}" ]] || die "Could not read stage nginx vhost from nginx -T on ${STAGE_HOST}."
  stage_hits="$(printf "%s\n" "${stage_vhost_dump}" | grep -nE "${dev_pattern}" || true)"
  if [[ -n "${stage_hits}" ]]; then
    printf "%s\n" "${stage_hits}" | sed 's/^/OFFENDING | stage nginx vhost | /'
    die "Refusing deploy: stage nginx vhost references dev path(s). Repoint nginx root/proxy target first."
  fi
}

print_rollback_hint() {
  cat <<EOF
ROLLBACK_HINT: Deploy failed. Re-sync a known-good commit/tag to staging.
Example:
  git -C "${SRC_BASE}" checkout <known-good-commit>
  STAGE_HOST="${STAGE_HOST}" ./ops/deploy_stage.sh
EOF
}

trap 'print_rollback_hint' ERR

if [[ "${1:-}" == "-h" || "${1:-}" == "--help" ]]; then
  usage
  exit 0
fi

[[ -n "$STAGE_HOST" ]] || die "STAGE_HOST is required and has no default."
[[ -n "$DST_BASE" ]] || die "DST_BASE cannot be empty."
[[ "$DST_BASE" != "/" ]] || die "DST_BASE cannot be '/'."
[[ "$DST_BASE" == "$DST_BASE_EXPECTED" ]] || die "DST_BASE must be exactly '${DST_BASE_EXPECTED}'."
[[ -d "$SRC_BASE" ]] || die "SRC_BASE does not exist: ${SRC_BASE}"
[[ ${#ALLOWLIST[@]} -gt 0 ]] || die "Allowlist is empty."
[[ -x "$SMOKE_SCRIPT" || -f "$SMOKE_SCRIPT" ]] || die "Smoke script is missing: ${SMOKE_SCRIPT}"
mkdir -p "${REPORT_DIR}" || die "Could not create report directory: ${REPORT_DIR}"

IFS=',' read -r -a requested_plugins <<< "$DEPLOY_PLUGINS"
selected_plugins=()
for raw_plugin in "${requested_plugins[@]}"; do
  plugin="$(trim "$raw_plugin")"
  [[ -z "$plugin" ]] && continue
  is_allowlisted "$plugin" || die "Plugin '${plugin}' is not in the explicit allowlist."
  target_for_source "$plugin" >/dev/null || die "No explicit source->target mapping for '${plugin}'."
  [[ -d "${SRC_BASE}/${plugin}" ]] || die "Source plugin directory missing: ${SRC_BASE}/${plugin}"
  selected_plugins+=("$plugin")
done
[[ ${#selected_plugins[@]} -gt 0 ]] || die "No plugins selected to deploy."

ssh -F "${SSH_CONFIG_FILE}" -o BatchMode=yes -o ConnectTimeout="${SSH_TIMEOUT}" "${STAGE_HOST}" "test -d '${DST_BASE}'" \
  || die "Cannot access '${DST_BASE}' on '${STAGE_HOST}'."

if is_truthy "$DRY_RUN"; then
  DRY_RUN="1"
else
  DRY_RUN="0"
fi

if is_truthy "$CHECKSUM"; then
  CHECKSUM="1"
else
  CHECKSUM="0"
fi

log "SRC_BASE=${SRC_BASE}"
log "DST_BASE=${DST_BASE}"
log "STAGE_HOST=${STAGE_HOST}"
log "DEPLOY_PLUGINS=$(IFS=','; printf "%s" "${selected_plugins[*]}")"
log "DRY_RUN=${DRY_RUN}"
log "CHECKSUM=${CHECKSUM}"
log "REPORT_DIR=${REPORT_DIR}"

check_runtime_guardrails

# Staging plugin dirs are commonly owned by www-data; ignore perms/owner/group metadata.
DRIFT_FLAGS=(-ani --omit-dir-times --no-perms --no-owner --no-group --delete --itemize-changes --exclude='.DS_Store' --exclude='.git')
APPLY_FLAGS=(-a --omit-dir-times --no-perms --no-owner --no-group --delete --itemize-changes --exclude='.DS_Store' --exclude='.git')
if [[ "$CHECKSUM" == "1" ]]; then
  DRIFT_FLAGS+=(--checksum)
  APPLY_FLAGS+=(--checksum)
fi

summary_lines=()
total_preapply_itemized=0
total_apply_itemized=0

for source_slug in "${selected_plugins[@]}"; do
  target_slug="$(target_for_source "${source_slug}")"
  src_dir="${SRC_BASE}/${source_slug}/"
  dst_dir="${DST_BASE}/${target_slug}/"
  drift_log="${REPORT_DIR}/preapply_${source_slug}_to_${target_slug}.txt"

  log "DRIFT (pre-apply) ${source_slug} -> ${target_slug}"
  rsync "${DRIFT_FLAGS[@]}" -e "ssh -F ${SSH_CONFIG_FILE} -o BatchMode=yes -o ConnectTimeout=${SSH_TIMEOUT}" "${src_dir}" "${STAGE_HOST}:${dst_dir}" | tee "${drift_log}"

  preapply_lines="$(grep -E '^[<>ch\.\*]' "${drift_log}" || true)"
  preapply_count="$(printf "%s\n" "${preapply_lines}" | sed '/^$/d' | wc -l | tr -d ' ')"
  total_preapply_itemized=$((total_preapply_itemized + preapply_count))

  if [[ -n "${preapply_lines}" ]]; then
    printf "%s\n" "${preapply_lines}" | sed 's/^/PREAPPLY | /'
  else
    printf "PREAPPLY | (no changes)\n"
  fi

  if [[ "$DRY_RUN" == "1" ]]; then
    summary_lines+=("SUMMARY | ${source_slug} -> ${target_slug} | preapply_changes=${preapply_count} | apply_changes=skipped(dry-run)")
    continue
  fi

  apply_log="${REPORT_DIR}/apply_${source_slug}_to_${target_slug}.txt"
  log "SYNC (apply) ${source_slug} -> ${target_slug}"
  rsync "${APPLY_FLAGS[@]}" -e "ssh -F ${SSH_CONFIG_FILE} -o BatchMode=yes -o ConnectTimeout=${SSH_TIMEOUT}" "${src_dir}" "${STAGE_HOST}:${dst_dir}" | tee "${apply_log}"

  apply_lines="$(grep -E '^[<>ch\.\*]' "${apply_log}" || true)"
  apply_count="$(printf "%s\n" "${apply_lines}" | sed '/^$/d' | wc -l | tr -d ' ')"
  total_apply_itemized=$((total_apply_itemized + apply_count))
  summary_lines+=("SUMMARY | ${source_slug} -> ${target_slug} | preapply_changes=${preapply_count} | apply_changes=${apply_count}")
done

printf "\n=== DEPLOY SUMMARY ===\n"
for line in "${summary_lines[@]}"; do
  printf "%s\n" "$line"
done
printf "SUMMARY | total_preapply_changes=%s\n" "${total_preapply_itemized}"
if [[ "$DRY_RUN" == "1" ]]; then
  printf "SUMMARY | total_apply_changes=skipped(dry-run)\n"
else
  printf "SUMMARY | total_apply_changes=%s\n" "${total_apply_itemized}"
fi

if [[ "$DRY_RUN" == "1" ]]; then
  log "DRY_RUN=1 set. Apply + smoke gate skipped."
  exit 0
fi

log "Running smoke gate: ${SMOKE_SCRIPT}"
STAGE_HOST="${STAGE_HOST}" \
WP_CONTAINER="${WP_CONTAINER}" \
SITE_URL="${SITE_URL}" \
CONTAINER_PLUGINS_PATH="/var/www/html/wp-content/plugins" \
"${SMOKE_SCRIPT}"

log "Deploy completed successfully."
