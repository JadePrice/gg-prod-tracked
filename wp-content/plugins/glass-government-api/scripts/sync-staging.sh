#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"

HOST="${GG_API_SSH_HOST:-debian-vps}"
REMOTE_ROOT="${GG_API_REMOTE_ROOT:-/home/jade/src/PycharmProjects}"
REMOTE_PLUGIN_DIR="${GG_API_REMOTE_PLUGIN_DIR:-${REMOTE_ROOT}/gg_frontend_staging/wp-content/plugins/glass-government-api}"
REMOTE_CONFIG_PATH="${GG_API_REMOTE_CONFIG_PATH:-${REMOTE_ROOT}/gg_frontend_staging/wp-content/glass-government-api-config.php}"

LOG_DIR="${GG_API_LOG_DIR:-${PLUGIN_ROOT}/logs}"
DRY_RUN="0"
NO_BACKUP="0"
SET_BASE_URL="${GG_API_STAGE_BASE_URL:-}"
SET_BEARER_TOKEN="${GG_API_STAGE_BEARER_TOKEN:-}"

usage() {
  cat <<'USAGE'
Usage: sync-staging.sh [options]

Syncs the local glass-government-api plugin to VPS staging via SSH/rsync.
Creates a timestamped backup on the VPS before overwriting (unless disabled).

Options:
  --host <host>           SSH host alias (default: debian-vps)
  --remote-root <path>    VPS repo root (default: /home/jade/src/PycharmProjects)
  --remote-plugin <path>  VPS plugin path (default: <remote-root>/gg_frontend_staging/wp-content/plugins/glass-government-api)
  --remote-config <path>  VPS config path (default: <remote-root>/gg_frontend_staging/wp-content/glass-government-api-config.php)
  --set-base-url <url>    Write GG_API_GENERIC_BASE_URL to the VPS config file
  --set-token <token>     Write GG_API_GENERIC_BEARER_TOKEN to the VPS config file
  --no-backup             Skip the VPS backup step
  --dry-run               Print rsync changes without copying
  --log-dir <path>        Log directory (default: <plugin-root>/logs)
  -h, --help              Show this help

Environment:
  GG_API_SSH_HOST, GG_API_REMOTE_ROOT, GG_API_REMOTE_PLUGIN_DIR,
  GG_API_REMOTE_CONFIG_PATH, GG_API_STAGE_BASE_URL, GG_API_STAGE_BEARER_TOKEN,
  GG_API_LOG_DIR
USAGE
}

log() {
  printf "[%s] %s\n" "$(date +"%Y-%m-%d %H:%M:%S")" "$*"
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --host) HOST="$2"; shift 2;;
    --remote-root) REMOTE_ROOT="$2"; shift 2;;
    --remote-plugin) REMOTE_PLUGIN_DIR="$2"; shift 2;;
    --remote-config) REMOTE_CONFIG_PATH="$2"; shift 2;;
    --set-base-url) SET_BASE_URL="$2"; shift 2;;
    --set-token) SET_BEARER_TOKEN="$2"; shift 2;;
    --no-backup) NO_BACKUP="1"; shift;;
    --dry-run) DRY_RUN="1"; shift;;
    --log-dir) LOG_DIR="$2"; shift 2;;
    -h|--help) usage; exit 0;;
    *) echo "Unknown option: $1" >&2; usage; exit 1;;
  esac
done

mkdir -p "${LOG_DIR}"
LOG_FILE="${LOG_DIR}/sync-staging-$(date +%Y%m%d-%H%M%S).log"
exec > >(tee -a "${LOG_FILE}") 2>&1

log "Starting staging sync"
log "Host: ${HOST}"
log "Remote root: ${REMOTE_ROOT}"
log "Remote plugin dir: ${REMOTE_PLUGIN_DIR}"
log "Remote config: ${REMOTE_CONFIG_PATH}"
log "Plugin root: ${PLUGIN_ROOT}"
log "Dry run: ${DRY_RUN}"
log "Backup enabled: $([[ "${NO_BACKUP}" == "1" ]] && echo "no" || echo "yes")"

log "Checking SSH connectivity..."
ssh -o BatchMode=yes -o ConnectTimeout=5 "${HOST}" "echo ok" >/dev/null
log "SSH OK"

if [[ "${NO_BACKUP}" != "1" ]]; then
  TS="$(date +%Y%m%d-%H%M%S)"
  REMOTE_BACKUP="${REMOTE_PLUGIN_DIR}.backup-${TS}"
  log "Creating backup: ${REMOTE_BACKUP}"
  ssh -o ConnectTimeout=5 "${HOST}" "cp -R \"${REMOTE_PLUGIN_DIR}\" \"${REMOTE_BACKUP}\""
  log "Backup created"
fi

RSYNC_FLAGS=(-a --delete --exclude='.DS_Store' --exclude='logs/' -e ssh)
if [[ "${DRY_RUN}" == "1" ]]; then
  RSYNC_FLAGS+=(--dry-run --itemize-changes)
fi

log "Running rsync..."
rsync "${RSYNC_FLAGS[@]}" "${PLUGIN_ROOT}/" "${HOST}:${REMOTE_PLUGIN_DIR}/"
log "Rsync complete"

if [[ -n "${SET_BASE_URL}" || -n "${SET_BEARER_TOKEN}" ]]; then
  log "Writing staging config overrides"
  CONFIG_LINES=(
    "<?php"
    "// Staging overrides for Glass Government API plugin."
  )
  if [[ -n "${SET_BASE_URL}" ]]; then
    CONFIG_LINES+=("if (!defined(\"GG_API_GENERIC_BASE_URL\")) {")
    CONFIG_LINES+=("    define(\"GG_API_GENERIC_BASE_URL\", \"${SET_BASE_URL}\");")
    CONFIG_LINES+=("}")
  fi
  if [[ -n "${SET_BEARER_TOKEN}" ]]; then
    CONFIG_LINES+=("if (!defined(\"GG_API_GENERIC_BEARER_TOKEN\")) {")
    CONFIG_LINES+=("    define(\"GG_API_GENERIC_BEARER_TOKEN\", \"${SET_BEARER_TOKEN}\");")
    CONFIG_LINES+=("}")
  fi

  SSH_CMD="printf '%s\\n' ${CONFIG_LINES[@]/#/'\"'} ${CONFIG_LINES[@]/%/'\"'} > \"${REMOTE_CONFIG_PATH}\""
  ssh -o ConnectTimeout=5 "${HOST}" "${SSH_CMD}"
  log "Config updated"
else
  log "No config overrides requested"
fi

log "Verifying remote plugin entrypoint"
ssh -o ConnectTimeout=5 "${HOST}" "test -f \"${REMOTE_PLUGIN_DIR}/glass-government-api.php\""
log "Verification OK"
log "Done. Log saved to ${LOG_FILE}"
