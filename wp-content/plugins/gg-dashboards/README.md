# GG Dashboards

Accessible, shortcode-first public dashboards built on stored Library Core data.

## Included shortcodes

### Legistar upcoming meetings
```
[gg_dashboard_legistar limit="10" heading="Legistar Upcoming Meetings" cache_ttl="300" state="WI" jurisdiction="" details_mode="calendar" show_fields="basic"]
```
- `details_mode`: `calendar` (default) or `none`
- `show_fields`: `basic` (default) or `expanded`

### MuckRock requests older than N days
```
[gg_dashboard_muckrock limit="25" older_than_days="20" heading="MuckRock Requests Older Than N Days" cache_ttl="300" state="WI" jurisdiction=""]
```
- Uses truthful "older than N days" framing by default.
- `Overdue` is only shown when a canonical due date exists and is already past.

### Data.gov dataset freshness
```
[gg_dashboard_datagov limit="25" fresh_days="30" stale_days="180" heading="Data.gov Dataset Freshness" cache_ttl="600" state="WI" jurisdiction="" curated="0" require_resources="1" max_rows="25"]
```
- `curated`: `1` reads allowlist IDs from `ggd_datagov_curated_ids` option.
- `require_resources`: `1` (default) filters out rows with zero resources.
- `max_rows`: optional output cap (defaults to `limit`).

## Notes
- Data source is the existing `lc_events` table (`$wpdb->prefix . 'lc_events'`).
- Per-source schema map controls columns and renderers:
  - Legistar: supports `basic`/`expanded` column sets.
  - MuckRock: no misleading due-date column; age and last-updated fields are primary.
  - Data.gov: supports curated mode and resource-required filtering.
- Mostly empty columns are automatically hidden per source (`empty_hide_threshold = 0.8`).
- Hash transparency is strict by default:
  - `GG_DASHBOARDS_STRICT_HASH` defaults to `true`.
  - Only canonical stored hash fields are displayed (`raw_data_hash` or explicitly stored equivalent hash fields in normalized metadata/record).
  - If no canonical hash exists, dashboards show `hash_missing`.
  - We do not fabricate hashes from re-serialized payloads to avoid implying provenance that was never recorded.
- No schema or endpoint changes are required for v1.

## Example snippets
```
[gg_dashboard_muckrock limit="25" older_than_days="20" state="WI"]
[gg_dashboard_datagov limit="25" fresh_days="30" stale_days="180" state="WI" curated="0" require_resources="1"]
[gg_dashboard_datagov limit="25" state="WI" curated="1"]
[gg_dashboard_legistar limit="10" state="WI" show_fields="expanded" details_mode="calendar"]
```
