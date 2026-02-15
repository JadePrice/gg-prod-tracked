# Staging Deploy and Smoke Gate

Canonical plugin source root:
`/Users/tessa/PycharmProjects/glass_government/glass_government/wordpress/wp-content/plugins`

Canonical ops scripts directory:
`/Users/tessa/PycharmProjects/glass_government/glass_government/wordpress/wp-content/plugins/ops`

This workflow is repo-first. Staging is a deterministic deploy target, not a development surface.

## Scripts

- `ops/deploy_stage.sh`: sync allowlisted plugins to staging with pre-apply drift reports + smoke gate.
- `ops/smoke.sh`: run staging smoke checks over SSH + `docker exec` (includes hash invariant check).

## Usage (from canonical plugin root)

Dry-run deploy preview:

```bash
cd /Users/tessa/PycharmProjects/glass_government/glass_government/wordpress/wp-content/plugins
STAGE_HOST=jade@82.25.90.218 DRY_RUN=1 ./ops/deploy_stage.sh
```

Real deploy + smoke gate:

```bash
cd /Users/tessa/PycharmProjects/glass_government/glass_government/wordpress/wp-content/plugins
STAGE_HOST=jade@82.25.90.218 ./ops/deploy_stage.sh
```

Run smoke only:

```bash
cd /Users/tessa/PycharmProjects/glass_government/glass_government/wordpress/wp-content/plugins
STAGE_HOST=jade@82.25.90.218 ./ops/smoke.sh
```

Optional drift certainty with checksums:

```bash
STAGE_HOST=jade@82.25.90.218 DRY_RUN=1 CHECKSUM=1 ./ops/deploy_stage.sh
```

Optional report location:

```bash
STAGE_HOST=jade@82.25.90.218 REPORT_BASE=/tmp/gg-stage-deploy-reports DRY_RUN=1 ./ops/deploy_stage.sh
```

## Deploy behavior

- Explicit allowlist + explicit source-to-target mapping only:
  - `library-core`
  - `glass-government-api`
  - `gg-fullcalendar`
  - `gg-dashboards`
  - `district-maps`
  - `ops`
- Pre-apply drift report is always generated with `rsync -ani --delete --itemize-changes` for each plugin and saved under `REPORT_BASE/<timestamp>/preapply_<src>_to_<dst>.txt`.
- If not dry-run, apply sync runs as `rsync -a --delete --itemize-changes` and saves logs under `REPORT_BASE/<timestamp>/apply_<src>_to_<dst>.txt`.
- Hard deploy refusal guardrails:
  - `systemctl cat gg-ingestion.service` must not contain `/home/jade/src` or `/srv/dev`.
  - `sudo nginx -T` stage vhost config must not contain `/home/jade/src` or `/srv/dev`.
- If not dry-run, deploy runs `ops/smoke.sh` and exits non-zero on any smoke FAIL.

## No Drift Policy

- Canonical source is the local repo.
- Staging VPS is deploy target only.
- Do not hotfix on VPS. If an emergency VPS edit happens, backport to repo immediately or revert.

Drift detection:

- `DRY_RUN=1 ./ops/deploy_stage.sh` to preview itemized differences.
- Add `CHECKSUM=1` to validate based on file content checksums.
- Use `REPORT_BASE=<path>` to keep timestamped drift snapshots for audit/rollback context.

## Permissions Standard (no 777)

Use `www-data` group ownership, setgid directories, and group-write permissions.

```bash
sudo usermod -aG www-data jade
sudo chgrp -R www-data /srv/wp-stage/html/wp-content/plugins/<plugin>
sudo find /srv/wp-stage/html/wp-content/plugins/<plugin> -type d -exec chmod 2775 {} \;
sudo find /srv/wp-stage/html/wp-content/plugins/<plugin> -type f -exec chmod 664 {} \;
```

Do not use `chmod 777`.
