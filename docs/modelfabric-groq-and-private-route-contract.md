# ModelFabric Groq Native Admission & Private-Source Route Contract

## Scope
Defines the fail-closed backend contracts for:
- `App\Services\ModelFabric\GroqNativeAdmissionAdapter` (`native-groq-admission-adapter-18122026`)
- `App\Services\ModelFabric\PrivateRouteEligibilityAuditor` (`modelfabric-private-route-recovery-18122026`)
- `App\Services\ModelFabric\ProviderAutoQualifier` (`modelfabric-auto-qualification-18122026`)

## Non-Negotiable Invariants
1. **Zero Paid or Local Fallback**: `fallbackAllowed` is always `false`. When zero verified-zero routes qualify, callers receive `NO_FREE_ROUTE_AVAILABLE`.
2. **Account-Specific Proof Only**: Public pricing pages never qualify a route (`PUBLIC_PRICING_INFERENCE_FORBIDDEN`). Protected account zero-charge proof and verified no-training terms are mandatory.
3. **Single-Use Admission Tickets**: Every Groq ticket is hashed (`sha256`) and consumed once; replays return `TICKET_REPLAY_DETECTED`.
4. **Fresh Consent & Evidence Expiry**: Consent age must stay within `900s`; expired provider evidence triggers automatic revocation (`EVIDENCE_EXPIRED_AUTO_REVOKED`) and renewal alerts within `3600s` of expiry.
5. **Numeric Zero Pricing & Positive Quota**: Both `prompt_price_usd` and `completion_price_usd` must be numeric `0.0` with `remaining_quota > 0`.
