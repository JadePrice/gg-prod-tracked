# Glass Government API (WordPress Plugin)

A production-ready WordPress plugin that pulls civic data from multiple upstream sources, caches responses, and refreshes page regions via AJAX.

## Installation
1. Copy the `glass-government-api/` folder into your WordPress `wp-content/plugins/` directory.
2. Activate **Glass Government API** in the WordPress admin.
3. Configure settings under **Settings → Glass Government API**.

## Staging Configuration (Overrides)
You can override defaults without editing the plugin by creating a file at:

`wp-content/glass-government-api-config.php`

Example (FastAPI backend on the VPS):
```
<?php
if (!defined("GG_API_GENERIC_BASE_URL")) {
    define("GG_API_GENERIC_BASE_URL", "http://127.0.0.1:8000/");
}
if (!defined("GG_API_GENERIC_BEARER_TOKEN")) {
    define("GG_API_GENERIC_BEARER_TOKEN", "your_token_here");
}
```

Supported override keys:
- `GG_API_GENERIC_BASE_URL`
- `GG_API_GENERIC_BEARER_TOKEN` (alias: `GG_API_GENERIC_TOKEN`)
- `GG_API_LEGISTAR_BASE_URL`
- `GG_API_LEGISTAR_CLIENT_SLUG`
- `GG_API_LEGISTAR_TOKEN`
- `GG_API_DATAGOV_BASE_URL`
- `GG_API_DATAGOV_USE_GSA_WRAPPER`
- `GG_API_DATAGOV_GSA_BASE_URL`
- `GG_API_DATAGOV_API_KEY`
- `GG_API_MUCKROCK_BASE_URL`
- `GG_API_MUCKROCK_TOKEN`
- `GG_API_DEFAULT_REFRESH`
- `GG_API_DEFAULT_TTL`
- `GG_API_MAX_CACHE_BYTES`

Note: The plugin currently uses `GET` requests only. Use endpoints like `/health` or other read-only routes on the backend.

## Staging Sync Script
Use the script below to sync the local plugin to the VPS staging site over SSH:

```
./scripts/sync-staging.sh --set-base-url http://127.0.0.1:8000/ --set-token "<TOKEN>"
```

The script:
- Creates a timestamped backup on the VPS.
- Runs `rsync` with `--delete` for a clean sync.
- Writes the staging config file if `--set-base-url` or `--set-token` is provided.
- Logs everything to `logs/sync-staging-YYYYMMDD-HHMMSS.log`.
- Excludes the local `logs/` folder from the sync so logs stay local.

Run with `--help` for full options.

## Shortcode
```
[glass_api source="generic" endpoint="health" display="json" refresh="120" hash="" ttl="120" params="" headers="" client="" ]
```

### Adapter Examples
- **Generic (Glass Government backend)**
```
[glass_api source="generic" endpoint="health" display="json"]
```

- **Legistar** (requires client slug)
```
[glass_api source="legistar" endpoint="bodies" client="Seattle" display="table"]
```

- **Data.gov (CKAN Action API)**
```
[glass_api source="datagov" endpoint="action/package_search" params="q=climate" display="json"]
```

- **MuckRock (v2 default)**
```
[glass_api source="muckrock" endpoint="requests" display="table"]
```

## Notes
- **Legistar client slug is required.** The base URL pattern is `https://webapi.legistar.com/v1/{Client}/...`.
- **Data.gov CKAN Action API** uses `https://catalog.data.gov/api/3/action/<action_name>`.
  - `action/package_list` is disabled on Data.gov; use `action/package_search` for testing.
- **MuckRock** defaults to `https://www.muckrock.com/api_v2/` and is configurable.
- Optional **api.data.gov** wrapper is supported (base `https://api.gsa.gov/technology/datagov/v3/`) using `x-api-key` (DEMO_KEY allowed).

## Security Notes
- AJAX requests use a nonce.
- All shortcode and AJAX attributes are sanitized server-side.
- Output is escaped before rendering.
- Headers are allow-listed (e.g., `Accept`, `User-Agent`, `x-api-key`, `Authorization`).

## Manual Test Plan
1. **Data.gov**
   - Shortcode: `[glass_api source="datagov" endpoint="action/package_search" params="q=water" display="json"]`
2. **Legistar**
   - Shortcode: `[glass_api source="legistar" endpoint="bodies" client="<ClientSlug>" display="table"]`
3. **MuckRock**
   - Shortcode: `[glass_api source="muckrock" endpoint="requests" display="table"]`
4. **Generic**
   - Shortcode: `[glass_api source="generic" endpoint="health" display="json"]`

## Cron Scaffolding
- Custom interval: `five_minutes` (300s)
- Option: `gg_api_enable_cron` (off by default)
- Event: `gg_api_refresh`
- Cron endpoints list option: `gg_api_endpoints` (JSON array of `{source, endpoint, params, ttl, display}`)
- Logs: `wp-content/uploads/gg-api/cron.log`
