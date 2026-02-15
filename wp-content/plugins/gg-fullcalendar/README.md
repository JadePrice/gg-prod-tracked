# GG FullCalendar (Glass Government)

A WordPress plugin wrapper around **FullCalendar 6.1.20 (global build)** with:
- Shortcode renderer with presets
- REST endpoint `/wp-json/ggfc/v1/events` (adapts upstream routes if present; DB fallback)
- Glass Government styling via **CSS variables (tokens)** so your theme can control the look
- Accessibility upgrades: live region, keyboard-activatable events, focus trap + ESC for modal, reduced-motion support

## Install
1. Upload `gg-fullcalendar.zip` in WP Admin → Plugins → Add New → Upload Plugin
2. Activate
3. Add a page with:
   ```
   [gg_fullcalendar preset="month"]
   ```

## Shortcode
`[gg_fullcalendar ...]`

Attributes:
- `preset` (month|list|week|modal|selectable|background)
- `view` (override FullCalendar view)
- `height` (auto|number|string)
- `events_url` (optional override for this instance)
- `aria_label` (for screen readers)
- `locale`, `timezone`, `first_day`, `week_numbers`

Examples:
- `[gg_fullcalendar preset="list" aria_label="Upcoming meetings"]`
- `[gg_fullcalendar preset="week" first_day="1" week_numbers="true"]`

## Events endpoint
`GET /wp-json/ggfc/v1/events?start=YYYY-MM-DD&end=YYYY-MM-DD`

Behavior:
1) Tries to adapt upstream routes (default: `/gg/v1/events`)
2) Falls back to querying `wp_lc_events` (table name/columns are filterable)

### Event field map (filters + styling)
- `extendedProps.source`
  - Set in `includes/class-data-mapper.php` (`normalize_event()` + `normalize_db_row()`).
  - Used in `assets/js/ggfc-init.js` for labels, filtering, and CSS class generation.
  - Observed values on staging: `legistar`, `muckrock`, `data_gov`.
- `extendedProps.jurisdiction`
  - Set in `includes/class-data-mapper.php` (`normalize_event()` + `normalize_db_row()`).
  - Used in `assets/js/ggfc-init.js` for labels and Legistar jurisdiction filtering.
  - Observed values on staging: `madison`, `us:unknown`, `us:federal`.
- Source style classes
  - Built in `assets/js/ggfc-init.js` by `computeEventClasses()` as `ggfc-source-<slug(source)>`.
  - Styled in `assets/css/ggfc-glass.css` and `assets/css/archival-calendar.css` (e.g. `ggfc-source-legistar`, `ggfc-source-muckrock`, `ggfc-source-data-gov`).

### Data flexibility filters
- `ggfc_upstream_routes` → array of upstream REST routes to try
- `ggfc_map_event` → custom mapping from upstream item → FullCalendar event
- `ggfc_normalized_event` → post-process normalized events
- `ggfc_table_name` / `ggfc_date_columns` / `ggfc_title_columns` / `ggfc_source_columns` / `ggfc_url_columns`
- `ggfc_db_rows` / `ggfc_db_event`
- `ggfc_events_permission` → override REST permission behavior

## Styling tokens
Override these CSS variables in your theme (or a global stylesheet):

- `--gg-surface`, `--gg-surface-2`
- `--gg-border`, `--gg-border-strong`
- `--gg-text`, `--gg-text-muted`
- `--gg-focus`
- `--gg-accent-legistar`, `--gg-accent-muckrock`, `--gg-accent-datagov`

Source-based event accents come from CSS classes like:
- `.ggfc-source-legistar`
- `.ggfc-source-muckrock`
- `.ggfc-source-datagov`
