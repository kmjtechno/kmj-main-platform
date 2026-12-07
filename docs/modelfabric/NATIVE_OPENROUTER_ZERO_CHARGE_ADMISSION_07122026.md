# Native ModelFabric OpenRouter zero-charge admission — 07122026

## Scope

This is a source-only correctness fix for the existing first-party
`https://kmjtechno.com/api/modelfabric/v1/` API. It does **not** enroll
a provider, create a third-party account/key, enable a device/pilot, send source,
change a protected deployment, or attest zero actual charges.

OpenRouter's documented authenticated `GET /api/v1/key` response can have
`is_free_tier: false` **and** a positive provider-reported
`free_model_daily_requests.{limit,used,remaining}`. Account tier labels
therefore cannot alone deny an exact zero-priced `:free` model.
For this narrowly scoped release, a **boolean** tier value is accepted.

All other strict checks remain unchanged:
- Exact pinned HTTPS OpenRouter origin and validated DNS/endpoint guard.
- Non-management, non-provisioning key.
- Explicit zero values for every account usage/BYOK counter; this is a
  deliberately conservative zero-additional-cost owner policy.
- Current authenticated provider-reported positive and consistent daily
  free-model quota (never an estimated quota or public-plan assumption).
- Exact `vendor/model:free` ID in a unique current model catalog row; every
  reported pricing dimension, including request/extra modalities, is zero.
- Router's current private-source `no-training-documented` evidence,
  provider health, owner token consent, daily caps and exact-route ticket.
- No local, paid, BYOK or implicit fallback.

The separate native device exchange/one-shot pilot remains disabled unless
the protected signed owner enrollment has been independently approved.
No provider pricing or data-handling assertion may be created from these tests.

## Owner-side activation prerequisites (outside this PR)

1. In the authenticated ModelFabric operator panel, add a *dedicated* OpenRouter
   account API key through encrypted server-side provider settings, not chat or Git.
   Require a genuine zero-spend account state and positive live free-model
   quota via authenticated `/key`. If any fact is unavailable, fail closed.
2. Discover the exact `:free` model with provider-reported **all-zero**
   current prices, then independently approve current no-training terms for
   the exact model (not just a suffix) and record time-limited owner evidence.
3. Independently review source recipe, exact prompt/body hash and signed
   device/tenant/project consent. Use existing default-off short-lived
   credential exchange and one-shot native dispatch. Never paste tokens.
4. Run isolated zero-charge admission and one lease-bound coding pilot,
   independent QA, signer verification and rollback. Verify actual provider
   generation zero-cost receipt before calling any workflow fully operational.

Documentation: https://openrouter.ai/docs/api-reference/limits

## Per-generation zero-cost acceptance

For native coding (not just structured-output playground drafts), a completed
provider reply now requires an **actual exact-zero cost witness** before the
result is returned. Provider-reported `usage.cost=0` is accepted; otherwise
the existing pinned, bounded `GET /api/v1/generation?id=...` readback must
show both `total_cost=0` and `is_byok=false`. Unknown cost, malformed ID,
rejected receipt, underflow-shaped nonzero price or lost authorization is FAIL.
The lookup is read-only; it never makes a second model inference.

Upstream may already have processed a request before a nonzero amount is
reported. This guard cannot undo an unexpected provider charge; therefore
pre-dispatch all-zero catalog/pricing and quota admission remain mandatory.
This update prevents *false success* and allows independent anomaly review,
not a promise of money-back or confirmed live billing until real owner
provider evidence is obtained.

Main Platform's native device pilot controller intentionally continues to
report `billing_verified: false`: an isolated successful receipt is not a
reconciled account invoice. No artificial zero-cost claims are introduced.
