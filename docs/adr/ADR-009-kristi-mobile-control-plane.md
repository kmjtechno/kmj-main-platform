# ADR-009: Kristi Mobile Control Plane and Owner Coordination Contract

Status: Proposed (Owner Priority — Phase 4)
Date: 2026-12-20
Depends on: ADR-004 (Cloud AI Policy), ADR-005 (Kristi Governance), ADR-008 (Identity & Access Platform)

## Context
KMJ TECHNO operates multiple repositories (`kmj-main-platform`, `kmj-codebridge`, `kmj-mail-engine`, `kmj-cloudos`, `kmj-omnidesk`, `kmj-calibration-studio`, `kmj-cinecore`) and a live commercial authority on `KMJ-elite`. The owner requires maximum day-to-day operational control, live coordination, and high-risk approvals directly from mobile with Kristi—without adding paid infrastructure or weakening ADR-005 security boundaries.

## Decision
Kristi Mobile Control is delivered in two progressive layers sharing one versioned owner API contract (`/api/v1/owner/kristi/*`):

1. **Layer 1 (Immediate, Zero Extra Cost): Installable Mobile-First PWA**
   - Built inside Owner Command OS with responsive mobile shell, web app manifest, service worker, and Web Push notifications.
   - Installable directly on Android and iOS home screens with no app-store fee or separate paid backend.
   - Reuses existing owner session + WebAuthn/Passkey re-authentication (ADR-008).

2. **Layer 2 (Future Native Wrapper): Android / iOS Client**
   - Consumes the exact same `/api/v1/owner/kristi/*` JSON + SSE contract without duplicating policy, auth, or business logic.

## Mobile Coordination Capabilities
- **Bilingual Kristi Thread (Hinglish / English)**: Conversational command and status channel backed strictly by ModelFabric verified-zero routes (`NO_FREE_ROUTE_AVAILABLE` fail-closed; zero paid or local-LLM fallback per ADR-004).
- **1-Tap Tier C / Tier D Approval Cards (ADR-005)**:
  - Tier A (reversible) & Tier B (guarded internal): Kristi executes autonomously under policy + audit and posts concise evidence cards to mobile.
  - Tier C (public releases, payment/pricing toggles, commercial mutations): Kristi prepares exact SHA, diff summary, and CI/QA evidence, then pauses for a WebAuthn/Passkey-signed mobile approval token.
  - Tier D (destructive / critical): Diagnose and stage only; requires explicit owner break-glass outside single-tap chat.
- **Live Mobile Control Surfaces**:
  - Revenue & Checkout readiness (orders, Razorpay/Cashfree webhook & settlement health, refund alerts).
  - Licensing Hub (Ed25519 signer health, active devices, revocations).
  - Staging & Production release pointers and backup/health status.
  - CodeBridge fleet queue (ready tasks, blocked PRs, CI failures).
- **Push Alerts**: Web Push notifications for Tier C approval requests, CI failures, payment webhook conflicts, and server health anomalies.

## Core Backend Modules (`apps/platform/app/Services/Kristi/`)
- `CapabilityRegistry` & `ToolRegistry`: Explicit allowlist of Kristi-callable actions with risk tier metadata.
- `RiskTierClassifier` & `PolicyGate`: Deterministic ADR-005 enforcement before any execution.
- `ApprovalTokenLedger`: Single-use, short-TTL, SHA-bound owner approval tokens tied to Passkey/WebAuthn assertion.
- `AuditLedger`: Immutable actor, intent, tier, tool, inputs hash, verification result, and rollback reference.

## Security & Cost Invariants
- `ADDITIONAL_COST=ZERO`: No paid push relays, paid AI fallbacks, or paid third-party orchestration.
- `SECURITY_BYPASS=NO`: Mobile approvals never bypass CI, branch protection, or exact-SHA staging/production gates.
- Owner-only access: Customer accounts receive `403` on all `/api/v1/owner/kristi/*` endpoints.
