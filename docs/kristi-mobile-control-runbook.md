# Kristi Mobile Control Plane Runbook (Phase 4)

Owner-only, zero-additional-cost mobile coordination surface for KMJ TECHNO.

## 1. Security & Governance Boundaries

- **Owner Authentication**: Protected by `auth`, `verified`, `password.confirm`, and `PlatformOwnerAccess`.
- **Risk Tiers (ADR-005 / ADR-009)**:
  - Tier A/B: Reversible reads and guarded internal operations.
  - Tier C/D: Releases, billing, and high-risk actions require explicit WebAuthn/Passkey confirmation (`KristiPasskeyConfirmSheet`) and server-side policy verification (`/api/v1/owner/kristi/evaluate`).
- **Fail-Closed Defaults**: Unrecognized Hinglish/English commands, unknown `kmj://kristi/*` deep links, and missing WebAuthn support always fail closed.

## 2. Mobile PWA & Native Shell

- **Manifest**: `/manifest.webmanifest` (`display: standalone`, `start_url: /operator`).
- **Service Worker**: `/kristi-mobile-sw.js` (same-origin `/` push notification routing only).
- **Native Android TWA / iOS WebView**: Versioned contract `2026-12-20.v1` in `kristi-native-bridge.ts`, backed by `/api/v1/owner/kristi/bootstrap` and `/api/v1/owner/kristi/evaluate`.

## 3. Core Mobile Surfaces

- `KristiMobileCommandShell`: Unified live owner shell with quick commands and manual sync (zero background polling).
- `KristiFleetHealthCard`: 8-project CodeBridge queue, slot capacity, and staging/production release pointers.
- `KristiLicensingPulseCard`: KSLP active licenses, devices, expiring counts, and signer readiness.
- `KristiPushAlertCard`: Browser Notification permission and per-category alert toggles.
- `KristiOfflineQueueBanner` + `KristiMobileNavDock`: Offline queue visibility and thumb-friendly 44px mobile navigation.
