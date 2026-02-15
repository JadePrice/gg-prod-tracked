Kadence Child - Glass Government (Accessible Glassmorphism)
==========================================================

Install
1) Upload the ZIP via WordPress Admin:
   Appearance → Themes → Add New → Upload Theme → Choose the ZIP → Install → Activate

2) Or install manually:
   - Unzip into wp-content/themes/
   - Activate in Appearance → Themes

How to use (editor)
- Add these classes in any block's "Additional CSS class(es)":
  - gg-glass          → frosted panel (tinted + optional blur)
  - gg-text-surface   → stable readable text surface inside glass
  - gg-scrim          → dark overlay for image/video heroes (prevents contrast collapse)
  - gg-glass-buttons  → makes buttons inside a container use glass styling

Kadence header (optional)
- If you enable Kadence Transparent Header, you can add the class below to the header element via a hook/template:
  - gg-glass-header
Then the header inner area becomes frosted glass.

Notes
- This theme intentionally avoids global body/background changes to keep Kadence layouts stable.
- Blur is applied only when supported; contrast is maintained via a tint layer even without blur.
