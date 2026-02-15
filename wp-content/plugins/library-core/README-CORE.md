# Library Core – Responsibilities

Library Core is responsible for:

1. Defining canonical content types
   - CPTs
   - Taxonomies
   - Required meta fields

2. Providing internal data functions
   - Insert
   - Update
   - Lookup
   - Validation

3. Exposing read-only admin status

Library Core must NOT:
- Import external data directly
- Render front-end output
- Style anything
- Own per-source admin dashboards
