# Reading Room Production Alignment

## Current Stage-Only Behavior
- Child theme assets are validated on stage with `stage_fetch_smoke.sh`.
- Reading Room scope classes (`gg-reading-room`, `has-reading-room-texture`) are active on:
  - home/front page
  - `/reading-room/`
  - `/calendar/`
  - `/data-tools/`
  - `/gg-dashboard/`
- Calendar event detail panel uses Reading Room card styling (`.ggfc-modal-*` rules in child theme).

## What Must Reach Production
- `assets/css/tokens.css`: shared catalog rhythm tokens (`--catalog-*`).
- `assets/css/components.css`: unified card/list/table/meta rules and calendar detail panel styling.
- `functions.php`: stable page-scope `body_class` rules and enqueue version bump.
- `style.css`: matching child theme version string.
- `assets/README_THEME.md`: maintenance notes for no-glass + calendar/card/list usage.

## Risks
- Cache mismatch if `style.css` version and enqueue version drift.
- Calendar plugin CSS can still include legacy glass classes; child theme must remain loaded after plugin styles.
- Page-level class scope depends on slug/body-class detection; new slugs may need to be added.

## Safe Rollout Order
1. Deploy child theme only using allowlist deploy.
2. Confirm child CSS/JS versions in page source (no stale version query strings).
3. Run stage smoke and verify PASS.
4. Keyboard check on stage for `/`, `/calendar/`, `/gg-dashboard/`:
   - skip link first and visible
   - calendar toolbar focus-visible
   - event open/close by keyboard
5. Promote same child-theme commit to production during low-traffic window.
6. Re-run smoke + keyboard checklist on production.

## Quick Rollback
- Re-deploy previous known-good child-theme commit with allowlist deploy only.
- Purge edge/app cache so prior asset versions are served immediately.
