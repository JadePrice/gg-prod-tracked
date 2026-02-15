# GG Library Child Theme Notes

## No-Glass Rule
- Do not add backdrop filter effects, translucent "glass panel" UI, or frosted overlays.
- Keep surfaces paper-based and high contrast.

## Token Overview
- Defined in `assets/css/tokens.css`.
- Core archival tokens:
  - `--paper-0`: page background
  - `--paper-1`: card/module background
  - `--ink-0`: primary text
  - `--ink-1`: muted text
  - `--rule`: shared divider/border color
  - `--accent-forest`, `--accent-slate`, `--accent-brick`
  - `--focus-ring`: keyboard focus outline
- Catalog rhythm tokens (used across cards, lists, tables, calendar details):
  - `--catalog-rule-width`, `--catalog-rule-strong`
  - `--catalog-radius`
  - `--catalog-space-1` through `--catalog-space-5`
  - `--catalog-link-offset`
  - `--catalog-hover-bg`
- Accessibility hooks:
  - `@media (prefers-contrast: more)` increases contrast and disables texture hooks
  - `@media (prefers-reduced-motion: reduce)` removes transitions/animations

## Card Variants (`.lc-library-card`)
- Base style is the plain archival index card.
- Variants:
  - `.lc-card--ledger` (or `[data-card-variant="ledger"]`): yellow ruled ledger slip
  - `.lc-card--index` (or `[data-card-variant="index"]`): plain index card
- Long-title handling:
  - Titles and metadata use `overflow-wrap: anywhere` to avoid overflow on small widths.
- Ledger readability note:
  - `lc-card--ledger` uses ruled-line offsets so row text sits on ledger baselines (old yellow slip look) without lowering contrast.
- Metadata:
  - Hash/meta labels and values use monospace styles from theme tokens.

## Optional Texture/Vignette Hook
- Disabled by default.
- Texture class is now added by child-theme `body_class` logic only on Reading Room surfaces:
  - front page/home
  - `reading-room`
  - `calendar`
  - `data-tools`
  - `gg-dashboard`
- Form-heavy routes are excluded when known form plugin body classes are present.
- This hook auto-disables when users prefer higher contrast.

## Reading Room Scope Classes
- `gg-reading-room`: shared page rhythm and divider styles for Reading Room surfaces.
- `has-reading-room-texture`: subtle paper grain/vignette enablement class for the same scope.

## List/Table Classes
- `.gg-record-list`
  - Use on `ul`/`ol` to render catalog-style rows with shared rule separators.
- `.gg-record-meta`
  - Monospace metadata helper for hashes, IDs, and update labels.
- `.gg-record-table`
  - Use on `table` for archival header row, rule separators, and readable wrapping.
- `.gg-empty-state`
  - Calm plain-language empty result box.
- Canonical page application:
  - Child theme auto-applies `.gg-record-list` and `.gg-record-table` on `reading-room` (preferred) and `gg-dashboard` (fallback when reading-room is absent).

## Calendar Styling Notes
- Calendar skin lives in `assets/css/components.css` under `.gg-fullcalendar`.
- Uses shared tokens (`--paper-*`, `--ink-*`, `--rule`, `--focus-ring`) for consistency.
- Focus outlines are enforced for toolbar controls, view switches, prev/next/today buttons, and events using `:focus-visible`.
- Event titles and times use shared type scale and wrap behavior for mobile readability.
- Event detail panel:
  - `.ggfc-modal-*` styles in `components.css` align calendar detail cards to Reading Room tokens and link/focus behavior.
