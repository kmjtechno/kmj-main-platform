# KMJ CodeBridge — Internal Owner/Admin Plan

**Status:** implementation in PR #322; **not** a live entitlement until the
Main Platform release gates, deployment, authenticated owner activation, and
signed agent renewal have been verified.

## Purpose and authority

This is a non-billable internal engineering entitlement for a verified KMJ
Platform Owner operating their own organization. It is **not** a public
Professional/Business plan, a free customer upgrade, a ChatGPT subscription,
or an authorization to bypass CodeBridge's project security.

KMJ Main Platform is the sole plan/license issuer. A CodeBridge gateway/agent
must accept only valid signed, product/tenant/device-bound leases. No agent
creates or signs its own owner license.

## Limits and behavior

| Capability | Internal Owner/Admin |
| --- | --- |
| Catalog code | `codebridge.owner` |
| License plan | `owner` |
| Billing | Internal, non-billable; no checkout or auto-charge |
| Devices | Signed ceiling 2,147,483,647; actual enrollment remains bounded by valid credentials, storage, security controls and operational capacity |
| Concurrent jobs | 16 maximum, subject to CPU/RAM/disk and queue policy |
| Project access | Only individually authorized project roots; no unrestricted host access |
| Execution | Explicitly approved gates/command profiles |
| File changes | Scoped, hash-guarded and audited |
| Job management | Persistent IDs, queue, cancellation, bounded logs, safe recovery |
| Autopilot | Task DAG and checkpoints; does not itself grant shell privileges |
| AI model usage | External provider quotas and charges are separate |
| Validity | Preserve existing license expiry; lease renewal remains mandatory |

**Do not advertise the signed device ceiling or 16 concurrent jobs as active until the
production signed entitlement and gateway policy have been verified.** The
current Community agent reports one effective concurrent job. A larger
entitlement does not guarantee faster execution under resource pressure.
The device ceiling is an entitlement upper bound, not a practical deployment target or permission to create unbounded registrations.

## Owner Plan P0/P1 capability contract (16 December 2026)

The protected Owner Plan page now contains the following **requested
engineering acceptance requirements**. Authenticated owner renewal now
also signs the exact twelve IDs in the optional Ed25519-covered
`owner_capabilities` manifest, **only** when the existing root-bound owner
tenant/license policy admits `owner_unlimited=true`. Ordinary customer
leases cannot include this owner-only field. The KSLP v1 baseline feature
list remains exactly `read`, `write`, `execute` for compatibility.
The internal Owner policy stays non-billable
with a 16-slot legacy signed ceiling, and the owner requirement is to
demonstrate **at least four independent concurrent jobs**.

| Priority | Owner capability | Live acceptance |
| --- | --- | --- |
| P0 | Autonomous AI coding | Real exact-head code patch, build, failure repair and passing tests |
| P0 | Four parallel jobs | Four independent live leases: coding, Windows build, Qt QA and GitHub CI |
| P0 | Windows desktop automation | Approved foreground Qt window interaction and three resolutions |
| P0 | Windows Supervisor | PID/SID/binary identity, reconnect, safe restart and rollback |
| P0 | GitHub autonomous workflow | Branch, repair, current-head CI and independent protected approval |
| P0 | Safe PowerShell 7 | Project-scoped approved PowerShell/CMake/MSBuild/CTest profiles |
| P0 | Isolated Git worktrees | Four safe clean lanes without touching owner or Studio checkout |
| P1 | Visual UI regression | Approved reference-to-native screenshot evidence |
| P1 | Camera/projector QA | Actual optical measurements and consented idle rig |
| P1 | Automatic error repair | Bounded isolated repair and independent retest |
| P1 | Signed Windows updater | Trusted Ed25519 artifact, process handoff and proven rollback |
| P1 | Mission Control/fleet | Device-scoped signed rollout receipts, leases and recovery |

**Critical separation:** the Main Platform's catalog page is the owner's
requirements control center, **not** a device installation receipt. A device
must authenticate and receive the existing owner-bound signed license, then
pass each feature's project permission, Windows foreground consent, zero-cost
model admission, resource, exact-source, CI, independent review and
hardware consent gates. No new paid cloud services, unscoped shell, root
bypass, fabricated measurements or forced Studio restart are authorized
by the requirements catalog. The page intentionally reports every device
feature as **Not verified** until independent live evidence is available.

## Owner activation

1. Platform Owner signs into Main Platform with a verified account, a
   registered passkey and recent password confirmation.
2. Owner opens `/operator/codebridge/owner-plan` and sees only licenses of
   organizations they own.
3. Owner enters `UPGRADE_CODEBRIDGE_OWNER` and activates the desired
   active `KMJ_CODEBRIDGE` license.
4. A database transaction verifies license status and tenant binding,
   preserves activation and expiry, increments the license sequence and
   appends an auditable plan-change event.
5. Repeated activation is idempotent. No branch push, CI job or login event
   silently upgrades an account.
6. Verify new signed lease, per-device binding, effective job capacity,
   reconnect and renewal after activation.

## Required release gates

- GitHub-hosted CI for Main Platform and CodeBridge licensing runs to
  completion and passes on the exact PR head.
- No self-hosted runner is needed and no CI push is permitted to mutate the
  production license database.
- Deploy via Main Platform's guarded release process, confirm catalog sync
  and owner-only route availability, then perform explicit owner activation.
- Test tenant isolation, expired/revoked licenses, idempotent upgrades,
  policy-conflict denial, audit evidence and existing customer plan stability.
- Validate signing key custody, renewal, revocation and account-wide device
  enforcement; fail closed on invalid claims.
- Follow-up: configure the Main Platform CodeBridge agent with the signed
  renewal adapter, then measure safe parallel job throughput.
- Follow-up: durable journal archival and idempotency tombstones for 24/7
  workloads (CodeBridge issue #186).

## Current blockers

- GitHub-hosted Main Platform workflows currently report failed jobs with
  no executed steps (tracked by Main Platform issue #333); do not merge or
  deploy on the assumption that tests passed.
- The existing Main Platform `platform` quality gate reports `vp: not
  found` in its current VPS checkout. The `fast` gate passes. Dependency
  bootstrap must be performed through an approved CodeBridge profile.
- The Main Platform device agent still runs an older CodeBridge runtime;
  update it through a verified, rollback-safe route before relying on new
  Job Manager capabilities.

**Operational rule:** use KMJ CodeBridge and GitHub as the development
control plane, not a separate Desktop Commander backend.
