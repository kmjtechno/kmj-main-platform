# Kristi Phase 4 Governed Operating Kernel Specification (ADR-005)

## Core Services
- `App\Services\Kristi\KristiGovernedKernel`: Enforces risk-tier gating, single-use scoped `ApprovalTokenLedger`, independent verification checks, immutable `auditEntries()`, and fail-closed `selectVerifiedZeroRoute()`.
- `App\Services\Kristi\KristiCapabilityCatalog`: Canonical Phase 4 capability allowlist across Fleet, Commerce/Revenue, Engineering, Release, and Infrastructure domains.

## Risk Tier Matrix
| Tier | Execution Mode | Requirements |
| --- | --- | --- |
| `tier_a_reversible_autonomous` | `execute` | Registered capability, owner-authenticated |
| `tier_b_guarded_internal` | `execute` | Registered capability + independent verification passed |
| `tier_c_approval_gated` | `execute` | Scoped non-expired single-use WebAuthn passkey token + independent verification |
| `tier_d_diagnose_only` | `diagnose_only` | Never executes mutations even with an approval token |

## Zero-Cost Routing Policy
All Kristi AI dispatches route strictly through verified-zero ModelFabric routes. If none are healthy with positive quota, execution fails closed with `NO_FREE_ROUTE_AVAILABLE` and `paidFallbackAllowed: false`.
