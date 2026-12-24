# OmniDesk Windows evaluation review · 24 December 2026

## Scope

Website PR #1726. Distribution stays on [GitHub Latest](https://github.com/kmjtechno/kmj-omnidesk-releases/releases/latest). No installer, updater, license issuance, billing or checkout changes.

GitHub release 495657409 for v1.0.1 lists the unsigned Windows setup (2,886,281 bytes), SHA256SUMS.txt and latest.json. The GitHub EXE asset digest matches the release notes (696f1d998db399980e167fb0126eaf0029f3c8d38cd85fb4ad235681c29d09e4). This is a metadata check. No executable was run or independently hashed. There is no verified source-to-binary mapping. Publisher and two-PC acceptance remain pending per the release.

The desktop main revision 71fb5b76ed50 differs from V7 9504ecbfb72a6b12b65c45226f79cee148b2a646. Reviewed apps/omnidesk-tauri at V7. tauri.conf.json reports 1.0.1. Of 49 commands registered in src-tauri/src/main.rs, 48 names occur in ui/app.js. The exception is refresh_devices. Name matches do not establish runtime behavior.

## Source and acceptance

Source references below are command names unless specified. The page includes one manual check per area. Use only isolated consenting devices with synthetic data. Record the installer digest and both Windows versions with results.

| Area | Source reference | Two-PC result |
| --- | --- | --- |
| Remote control | respond_host_consent, send_key_event, send_pointer_button | Pending |
| Invites | share_whatsapp_invite, pair_with_code | Pending |
| Networking | discover_lan_peers, connect_remote, ManagedRelay | Pending |
| Access | rotate_password, set_allow_remote_control | Pending |
| Files | pick_and_send_files, send_file_paths | Pending |
| Clipboard | send_clipboard_text, pull_remote_clipboard | Pending |
| Displays | select_monitor | Pending |
| Quality | set_stream_quality | Pending |
| Output audio | set_remote_audio, no verified voice calling | Pending |
| Capture | ui/app.js MediaRecorder WebM | Pending |
| Text | send_chat_message | Pending |
| Unattended | set_unattended_access | Pending |
| Wake | send_wake_on_lan | Pending |
| Peers | add_trusted_peer, remove_trusted_peer, no verified central admin | Pending |
| Commands | set_remote_cmd_enabled, send_remote_cmd | Pending |
| Service | windows_service_status | Pending |
| Logs | export_logs, clear_sessions | Pending |
| License | activate_license, renew_license, deactivate_license | Pending |
| Updates | check_app_update, install_app_update, updater.rs RELEASES_API_URL | Pending |

## Prices and permissions

Use resources/pricing/published-prices.json version 2026-11-27.1 and the existing priceLines formatter. Personal is free. Solo costs INR 149 monthly or 1,490 annually. Professional has only a monthly amount of INR 299. Team is INR 399 monthly or 3,990 annually per user, minimum three (1,197 or 11,970 respectively). GST applies separately. These are planned prices only.

OmniDeskLicenseContract and OmniDeskEntitlementIssuer validate signed plans. V7 licensing_hub.rs labels Professional as Solo / Pro and Business as Team / Business. These labels do not establish an independent paid mapping. Business and Enterprise have no public price. Trial and OEM are outside the retail price list. No automatic conversion, checkout, trial length, renewal policy or service level is advertised.

Personal defaults come from personal_free(). The matrix uses entitlements_for_plan() before individual overrides. Signed caps and limits can differ. The frame rate ceiling is a profile setting. It is not measured throughput.

## Comparison sources and QA

Review the per-cell links and date in omni-guide.tsx when changing a comparison. The [AnyDesk Solo](https://anydesk.com/en/pricing), [TeamViewer Classic Business](https://www.teamviewer.com/en-us/global/support/knowledge-base/teamviewer-classic/licensing/purchase/licenses-overview/) and [RustDesk Individual](https://rustdesk.com/pricing/) examples describe different licensing models. Product documentation can cover other editions. Missing evidence is labelled unverified.

Run node --test scripts/check-product-page.test.mjs scripts/check-published-prices.test.mjs scripts/check-public-discovery.test.mjs from apps/platform. In a local Chromium fixture using the product page, catalog artwork and styles with sample Inertia props and header/footer placeholders, test 320, 390, 768 and 1440 px. Check for overflow, reduced motion, keyboard disclosure controls, three comparison filters, monthly and annual totals for three and four seats, no checkout, FAQ parity and JSON-LD. Also exercise missing pricing, an on-sale product and a separate product slug. Repeat against the integrated deployment.

Before promotion verify owner review, exact commit checks, protected baseline, backup and rollback evidence and exact revision approval. After activation confirm the live revision, server HTML, download target, metadata and responsive layouts. Keep the previous release available for guarded rollback.
