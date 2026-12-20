# CodeBridge Customer & Super Admin Surface Audit

- **Scope:** Verified baseline audit on `kmjtechno/kmj-main-platform` `main` (`1d2a2fff`) before adding tenant-scoped ELITE control APIs or panels.
- **Policy:** `ADDITIONAL_COST=ZERO`, `SECURITY_BYPASS=NO`, zero duplicate surfaces, strict tenant isolation.

## 1. Verified Existing Surfaces (Do Not Duplicate)

| Surface | Existing Files / Suites | Verified Guardrails |
| :--- | :--- | :--- |
| Customer & Owner CodeBridge UI | `apps/platform/resources/js/pages/services/codebridge.tsx`, `components/codebridge/control-center-hub.tsx`, `device-control-center.tsx`, `device-policy-display.ts` | Preserves customer theme for shared settings; uses locked `OwnerModuleShell` for verified owners; never invents device registration, heartbeat, or pairing state. |
| Super Admin & Operator Console | `Tests\Feature\PlatformOwnerConsoleTest` | Single-account verified passkey owner gate; legacy operator URL preserved; customer dashboard strictly separated from owner controls. |
| Licensing Hub & Sandbox Control | `Tests\Feature\OwnerLicensingCenterHttpTest`, `Tests\Feature\SandboxLicenseControlCenterTest` | One canonical Licensing Hub in owner sidebar; bounded read filters; cross-tenant license issue/validate/revoke fail closed; revocation requires recent step-up confirmation. |
| Dashboard Truth Regression | `apps/platform/scripts/check-codebridge-dashboard-truth.test.mjs` | Enforces owner confirmation on device controls, no silent pairing changes, accessible filtering, and truthful gateway state. |

## 2. Gap Map for Next Implementation Steps

1. **Tenant-Scoped ELITE Control APIs (`backend`):** Add explicit tenant-scoped policy/quota inspection and bounded device-slot read/control endpoints reusing existing verified organization authorizers (never trusting client-supplied org IDs).
2. **Customer & Super Admin Panels (`panels`):** Extend existing `control-center-hub.tsx` and `device-control-center.tsx` with progressive disclosure for plan limits, offline GitHub fallback cues, and owner-only policy controls—without creating parallel pages.
3. **Verification (`qa`):** Add negative cross-tenant IDOR, plan-limit, offline-GitHub, and step-up confirmation tests alongside existing PHPUnit and Node contract suites.
