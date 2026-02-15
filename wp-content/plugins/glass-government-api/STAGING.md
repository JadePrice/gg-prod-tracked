# Staging Workflow

This document covers the recommended staging workflow for the Glass Government API WordPress plugin.

## Quick Sync
From the plugin root:

```
./scripts/sync-staging.sh --set-base-url http://127.0.0.1:8000/
```

If the backend requires auth:

```
./scripts/sync-staging.sh --set-base-url http://127.0.0.1:8000/ --set-token "<BEARER_TOKEN>"
```

## What the Script Does
The sync script:
- Checks SSH connectivity.
- Creates a timestamped backup of the VPS plugin folder.
- Runs `rsync` with `--delete` to keep staging in lockstep.
- Writes `wp-content/glass-government-api-config.php` if you provide overrides.
- Writes a detailed log file under `logs/`.
- Excludes the local `logs/` directory from the sync, so logs stay local.

## Log Files
Logs are created at:

`logs/sync-staging-YYYYMMDD-HHMMSS.log`

Each run includes timestamps, rsync output, and verification steps.

## Staging Config File
Overrides live outside the plugin so updates do not overwrite them:

`wp-content/glass-government-api-config.php`

Example:
```
<?php
if (!defined("GG_API_GENERIC_BASE_URL")) {
    define("GG_API_GENERIC_BASE_URL", "http://127.0.0.1:8000/");
}
if (!defined("GG_API_GENERIC_BEARER_TOKEN")) {
    define("GG_API_GENERIC_BEARER_TOKEN", "your_token_here");
}
```

## Backend Alignment Notes
The plugin uses `GET` requests only. Recommended endpoints for staging:
- `/health` (no auth)
- `/status` (if exposed without auth)
- Any read-only API routes exposed by the backend

If the backend requires Bearer auth for reads, set `GG_API_GENERIC_BEARER_TOKEN`.
