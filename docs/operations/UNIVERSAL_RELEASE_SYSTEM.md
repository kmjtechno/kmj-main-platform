# KMJ Universal Release System (`KMJ-elite`)

This is the **single authoritative release runbook** for `kmjtechno/kmj-main-platform` on `KMJ-elite`.

> **Deprecated (DO NOT USE):** Old manual `gh api -X PATCH .../staging-approved` + `kmj-one-click-release` command chains are retired for Main Platform releases. Always use the universal prep script + CodeBridge Supervisor activation below.

## Step 1 — One-Command Fail-Closed Prep (`KMJ-elite` root shell)

Run the universal preparation script (from `kmjtechno/kmj-codebridge` PR #1811) with the exact merged 40-character `main` commit SHA and the currently live `platform-<12hex>` release:

```bash
python3 /srv/kmj-codebridge-dev/kmj-codebridge/scripts/production/owner_main_platform_release_prep.py \
  --sha <40-char-main-SHA> \
  --live <current-platform-12hex> \
  --apply --attest-backup --attest-rollback
```

What this step verifies and prepares (without moving `/home/kmjprod/current`):

1. Builds or reuses the immutable candidate release for exact `--sha`.
2. Symlinks `apps/platform/storage` to `/home/kmjprod/shared/storage`.
3. Materializes the private runtime `.env` (`NGINX_PRIVATE_ENV=DENIED`).
4. Runs the pre-deploy local backup witness + disposable PostgreSQL restore check.
5. Writes the protected production approval manifest bound to exact `--sha` and `--live`.

Wait for both markers before activating:

```text
PREP_APPROVAL=APPLIED_READY_FOR_SUPERVISOR
MAIN_PLATFORM_RELEASE_PREP=PASS
```

## Step 2 — Guarded Production Cutover (KMJ CodeBridge Supervisor)

1. Confirm readiness via `supervisor_main_platform_production_status`:
   - `device`: `kmj-elite-main-platform`
   - `project`: `kmj-main-platform`
   - Verify `readyToActivate: true` and `activationBlockers: []`.
2. Trigger `supervisor_main_platform_production_activate` with:
   - `approvedSha`: `<40-char-main-SHA>`
   - `expectedCurrentRelease`: `<current-platform-12hex>`
   - `confirmation`: `"ACTIVATE_APPROVED_PRODUCTION_RELEASE"`
3. Verify post-cutover health:
   - `supervisor_main_platform_production_status` → `currentRelease` matches `platform-<first12>`, `nginxActive: true`, `phpFpmActive: true`, `releaseUnit.result: "success"`.
   - `supervisor_elite_server_diagnostics` → `failedUnitsCount: 0`, `productionContinuity.ready: true`, `storageIsSharedSymlink: true`.
   - `supervisor_main_platform_health_unit_receipt` → `unitInvocationPass: true`, `healthPassMarkerInOwnInvocation: true`.

## Step 3 — Optional Post-Release Sync (ModelFabric updates)

If the release updated ModelFabric routing, presets, or UI, either click **Sync & auto-admit all** on `/operator/modelfabric` or run:

```bash
sudo -u kmjprod /usr/bin/php8.4 /home/kmjprod/current/apps/platform/artisan modelfabric:refresh
```
