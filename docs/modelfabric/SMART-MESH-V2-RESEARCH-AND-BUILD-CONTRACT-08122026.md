# KMJ ModelFabric Smart Mesh V2 — Deep Research & Implementation Contract
Research cut: 08122026 IST | Owner rule: verified zero additional inference cost, no local LLM, no approval/CI/signing bypass

STATUS: ENGINEERING SPECIFICATION / NOT A LIVE FEATURE. This document does not authorize credentials, source uploads, provider enrollment, billing, execution, signed release or user impersonation. Integrate small reviewed slices through protected CI and Elite-only signing.

## Decision

Keep KMJ Main Platform's existing ProviderManager, ModelFabricRouter, ModelFabricGateway, native admissions, OpenRouter PKCE connector, encrypted credentials, owner UI, evidence expiry, hard request reservations and CodeBridge agent protocol. Upgrade them into a tenant-scoped central AI control plane, not a competing proxy or a loose catalog of free-model claims. All KMJ products call the same first-party API. The model is picked only from current account-authenticated, terms-compatible, exact-zero eligible routes.

The observable outcome should be: owner can connect a supported provider through one guided wizard; products request a capability rather than a named model; a free eligible route is chosen, with context and tool state intact at every permitted checkpoint; utilization shifts before exhaustion; if all approved free routes disappear, return NO_FREE_ROUTE_AVAILABLE with a bounded retry window and preserve the job. Never silently upgrade to paid, local, promotional-credit, subscription-token replay or another account to evade an upstream limit.

## Baseline already in main — reuse rather than duplicate

- ModelFabricRouter: vetted free route planning, evidence, private no-training and capability checks.
- ModelFabricGateway: bounded 3 attempts, sticky session preference, failover, conservative reservation before dispatch, provider/model cooldown, Groq observed RPD signals and 80% owner daily-cap preference. Existing private coding route is separately native-ticket bound.
- RouteScorer and TaskProfiler: zero-call heuristic selection (model family, complexity, owner priority, low quota, failures); this is not a verified live coding model leaderboard.
- Operator ModelFabric: provider presets, OAuth where supported, price/data evidence workflow, token issuance, safe playground and metadata analytics.
- Native ModelFabric on CodeBridge: strict-free-cloud, exact source scope, no paid/local legacy fallback; token, free admission and source-transfer approval are operator gates, not automated enrollment.
- Recent scoped device-credential / native dispatch PRs are stacked and not automatically present in production.

## 1. Connector Mesh: as many routers as permitted, with one consistent interface

A provider adapter manifest must declare canonical HTTPS origin, official auth type, who owns the credential, credential scopes, provider/model IDs, discovery endpoint, supported chat/tool/JSON/vision capabilities, price dimensions, quota scope and reset semantics, privacy terms, exact provider API schema, region and whether the provider enforces no-overage. All external base URLs are from an administrator-reviewed allowlist; owner-entered arbitrary base URLs are discovery-only pending SSRF and security approval.

Adapter states: DISCOVERABLE -> OWNER_CONNECTED -> CATALOG_VERIFIED -> BILLING_VERIFIED -> DATA_POLICY_VERIFIED -> SOURCE_CONSENTED -> ACTIVE -> COOLDOWN/REVOKED. Discovery and OAuth success NEVER mean usable inference.

High-priority adapter classes:

1. OpenRouter: existing authorization-code PKCE connector. Accept only current exact zero priced models (for coding use explicit free suffix and current account free-model admission). Official free variants have account-shared RPM/RPD limits; a different free model does not reset the shared account counter. The OpenRouter free router is not permitted for private coding unless the selected exact underlying route is independently attestable.
2. Google Gemini Developer API: owner API-key/project path for free-tier eligible models. Project-bound quota/cost/privacy checks. Google OAuth for Google identity or other Google APIs is not evidence of Gemini inference entitlement.
3. Groq: documented per-model RPM/RPD/TPM/TPD and rate headers. Interpret remaining requests as daily and remaining tokens as per minute for the official API host. Preserve the provider organization-wide ceiling where applicable.
4. Mistral/SambaNova/Cloudflare Workers AI: discovery first; activate only exact account/plan and model with no-charge entitlement, official terms and conservative counters (Cloudflare Workers AI uses neurons rather than requests).
5. Additional discovery-only connectors: Cohere, Cerebras, Z.AI, Qwen Cloud, NVIDIA NIM, SiliconFlow, ModelScope, Kilo, OVHcloud, LLM7 and other verified OpenAI-compatible public endpoints. Promos and trials do not establish continuing free access.
6. Hugging Face Inference Providers: OAuth may connect an identity, but its current official pricing says FREE accounts receive no included inference credits. Treat as discovery-only under zero-additional-cost policy until actual no-charge contract exists.
7. LiteLLM, Portkey, Cloudflare AI Gateway and Vercel AI Gateway: OPTIONAL enterprise relay adapters, not extra free inference providers. These relays may reach paid models or charge for usage; block unknown model routes, automatic provider fallback and unconstrained BYOK. Self-hosting must use existing authorized infrastructure without additional cost, or remain off.
8. GitHub Models inference: retired 30072026; remove from active discovery candidates, retain historical records only.
9. Subscription OAuth / CLI session tokens (Claude, ChatGPT, Gemini CLI, Copilot): never scrape or replay to unofficial inference backends. Support only provider-published delegated inference scopes and terms, with separate explicit owner approvals.

Catalog growth is not equivalent to free inference capacity. Never auto-create provider accounts, rotate keys/accounts/IPs to evade limits, auto-enable billable settings, or import untrusted model descriptions as price facts.

## 2. One-click connection UX

Owner dashboard flow: Provider Gallery -> Choose integration -> Connect securely -> Auto Discover -> Zero-cost and privacy evidence -> Scope & consent -> Validate -> Enable for approved products. Show one meaningful button per step and a visible reason if blocked. No credentials in URL, browser localStorage, Git, CodeBridge stdout or support logs.

AUTH TYPES:
- provider OAuth2 authorization code + PKCE (S256): e.g., existing OpenRouter flow. Exact redirect allowlist, state, nonce, issuer/authorization-server validation, expiry, revocation and encrypted server-side key/token custody.
- provider API key: open official provider account page; paste once into server-only protected form, encrypted at rest; minimal-scope validation GET; never falsely label it OAuth.
- GitHub App: preferred to broad user OAuth for repository read-only source access, short-lived installation token, explicit per-repo scope and independent private-source consent. GitHub identity login does not authorize inference.
- Google OIDC: optional user sign-in to KMJ, separate from Gemini Developer API key/Cloud project billing approval.
- KMJ products: first-party service credentials/mTLS or scoped short-lived ModelFabric tokens; tenant/device/project/audience binding and per-product revoke.

Avoid password collection, browser-cookie sharing, subscription token reuse, arbitrary redirects, silent access expansion and unbounded refresh-token sharing. A human owner must initiate/approve provider auth and private source transfer.

Suggested provider card: logo, auth method, discovered model count, independently VERIFIED FREE/UNVERIFIED status, free headroom (only where actually attested), privacy eligibility, coding/tool/JSON support, last refresh, cooldown, one Connect/Manage action. Never display a fake success badge.

## 3. Quota Radar + predictive preflight

Keep a per-provider-account, per-model and per-organization multidimensional ledger. Relevant constraints: RPM, RPD, TPM, TPD, tokens input/output if split, concurrency, separate media units, daily owner cap, hard provider spend=no-overage and provider cooldown. Shared account limits must be applied across all models and all KMJ products; local per-device counters are not enough.

A single atomic reservation must consume conservative request and maximum token estimates across ALL applicable scopes before outbound. Track internal concurrent jobs, ambiguous responses, external account usage if an authenticated endpoint supplies it, provider error headers, and monotonic cooldown timestamps. Persist idempotent attempt IDs; do not replay an uncertain non-idempotent request or a partly streamed tool call.

Forecast headroom per dimension as remaining minus max(planned request upper-bound, recent p95 burst, outstanding reservations). At <=20% known safe headroom, prefer another already-admitted model BEFORE upstream 429. Only a verified provider reset timestamp or conservative rolling-window expiration re-enables it; unknown reset is UNKNOWN, never an invented count. Reconcile actual token use after a completed provider receipt; do not refund ambiguous attempts.

Avoid cross-tenant quota inference, account-splitting evasion, unbounded retries and per-model fallback that ignores an account-shared OpenRouter cap. 402/403/429 have different meanings: billing/authorization failures must fail closed, not be treated as a generic transient 503.

## 4. Intelligent model selection without another paid inference call

First hard filters: owner consent, exact account and provider no-charge entitlement, zero price in EVERY applicable dimension, correct data retention/region, private-source approval, capability (tools/structured output/vision/coding), context-window and max-output fit, live health, quota headroom, circuit status and no-overage contract. Filtering must precede preference/scoring and sticky sessions.

Then score eligible models for task kind and empirical success using deterministic no-call features:
- task family: chat, explanation, refactor, bug fix, multi-file coding, static analysis, test generation, tool execution, vision, structured data
- language/tool capabilities, long-context reliability, observed solved-task PASS, p95 latency, structured output correctness, quota forecast, already-cached prompt affinity, explicit owner priority.
- use name-heuristic tiers only as a fallback prior; shrink or remove weak-model guesses as KMJ measurements accumulate.
- maintain per-project benchmark and phase-level history, never use provider marketing leaderboard alone.

Proposed objective: maximize independently passed task quality, with all price, privacy, capacity and policy constraints HARD. Failure to find a feasible model results in explicit no free route, not downgrade of safety.

Release v1 as rules, not an extra classifier LLM. v2 opt-in shadow bandit after enough audited trials, and allow immediate owner rollback to deterministic rules.

## 5. Context continuity = durable task checkpoints, not blind stream replay

Create an encrypted tenant/project/task-scoped canonical task ledger for every product, with:
- session ID, sequence and exact owner scope; immutable user turns and normalized messages
- source HEAD and file hashes, selected private file scope, requirements, acceptance tests, open decisions, tool IDs/results and side-effect receipts
- current phase, intermediate verified artifacts, unresolved failures and next safe step
- deterministic compact summary with source references and checksums, plus full source-linked archive for reconstruction
- actual model/provider attempt IDs, token reservations and outcome uncertainty state.

At turn boundaries, select next model using the COMPLETE canonical context that fits its verified input budget. Reserve output and tools space. If context will not fit, partition into source-linked retrieval plus a deterministic state pack with explicit 'requires owner review' for irreducible context; never silently truncate high-priority constraints or reveal another project's data. Test that required facts survive model switches and long histories.

Fail over BEFORE any output is exposed, or between committed tool/turn boundaries. If a stream already emitted content, tool arguments, structured JSON or side effects, NEVER blindly issue the same request to another model. Mark uncertain, stop/resume at an explicit checkpoint, deduplicate tool writes with idempotency keys, and require independent state readback. Plain-text prefill continuation is optional only if the target explicitly supports it and byte-for-byte/semantic safeguards are proven.

No auto-context shrink that drops consent, data classification, tool outputs or owner hard caps. Maintain an independent, cheap context-size estimator with conservative headroom, exact model window metadata and abort-on-unknown policy.

## 6. Shared KMJ API, isolation and availability

One first-party /api/modelfabric/v1 route, service-to-service auth, tenant/product/device scoped policies and stable OpenAI-compatible request/response semantics for KMJ Main Platform, CodeBridge, Calibration Studio, OmniDesk, Mail Engine, CineCore, CloudOS, future apps. Route adapters live on Elite; no paid local LLM. Each project can choose profile 'coding', 'realtime', 'reasoning', 'structured', 'vision' but not silently relax account billing/data policy.

Expose read-only endpoints for catalog/eligibility, quota forecast, route explanation and health; separately consent-gated write endpoints for connect, approve, revoke and a bounded dry-run/probe. Required reason codes: NO_FREE_ROUTE_AVAILABLE, OWNER_CONSENT_REQUIRED, NO_PRIVATE_SOURCE_EVIDENCE, ACCOUNT_QUOTA_UNVERIFIED, CONTEXT_TOO_LARGE, TOOL_CAPABILITY_MISMATCH, PROVIDER_COOLDOWN and PROVIDER_BILLING_UNVERIFIED.

Metadata-only dashboards: last 24h p50/p95 latency, per-model verified task pass rate, 429/5xx rate, predicted minute/day headroom, route switches with reason, lost-context tests, 0-charge receipt/uncertain charges, owner action needed. Never log raw prompts or credentials. All timestamps displayed IST ddmmyyyy, preserve canonical UTC storage.

## 7. Test and acceptance contract

- 0 enabled models -> NO_FREE_ROUTE_AVAILABLE, zero outbound calls, no paid/local fallback.
- A provider with exactly zero model price but unknown account no-overage -> DENY; free label/PKCE login alone never admits.
- OpenRouter shared 50 RPD / 20 RPM is enforced account-wide across different free models; reserve before send and count ambiguous errors.
- Groq per-model remaining requests/tokens parse precisely; provider-wide rate signals supersede model signals; 429 Retry-After and reset honored.
- Concurrent products cannot oversubscribe shared capacity; crash/resume does not reuse a consumed reservation or replay paid/sensitive side effects.
- At 80% quota, an eligible alternate is preferred while preserving requirements; exhausted pool pauses with honest reason.
- 'Free' cannot be implemented by hiding provider usage or setting a local $0 counter; require signed/independent current provider invoice or native request-bound zero-cost receipt.
- Turn-to-turn model change replays exact mandatory constraints, source commit, tool receipts and explicit consent, including a long coding conversation; cross-project/tenant leakage is rejected.
- Stream interrupted after tool output is never automatically re-executed; duplicate tool calls/charges prevented.
- For coding evaluate real repo issue fixes and independent tests: solved-task rate, compile/test PASS, regression risk, latency p95, tokens per solved task, context handoff fidelity and 429 recovery. Include negative tests for prompt injection, data leakage and hostile provider response.
- OAuth tests: PKCE/state/issuer/redirect, stale/cancelled/revoked grants, cross-account key swap, no token in logs.
- UI tests: single-step setup, keyboard/mobile accessibility, explanations in Hindi/English, masked secrets, explicit 0-cost evidence, consistent errors, no fake working status.
- Shadow-release to existing staging only after review and exact HEAD CI; owner approval, signed Elite release, live authenticated receipts and rollback before marking any capability LIVE.

## Priority delivery slices (no blanket promises)

P0a: Read-only provider/account quota-admission dashboard and shared scope ledger with exact price/privacy expiry. Never generate on discovery.
P0b: Connect Wizard: reuse OpenRouter PKCE; guided Gemini/Groq keys; connected/free/blocked status clearly distinct; keep all other routers discover-only.
P0c: Quota Radar and deterministic task selector: integrate existing RouteScorer/ModelFabricGateway without weakening current hard filters; add simulation and exhaustive tests.
P0d: Canonical Context Checkpoint + context-window fit + safe at-turn failover; preserve source/approval and idempotent side effects.
P0e: Native ModelFabric coding single end-to-end verified-free route: owner enroll, source consent, real admission, lease-bound patch, independent QA and restart recovery. Until then all automation is blocked.
P1: Provider manifest ecosystem, one-click dynamic catalog suggestions, safe adapter sandbox, per-project benchmark and limited adaptive shadow routing.
P1: Consolidated cross-product product profiles and ModelFabric Control Center visualization; no false promises of unlimited quotas.

Owner action is unavoidable only for external account creation, provider OAuth consent or API keys, official billing no-overage verification, private-source approval and protected production activation. All other steps should be one-click after those prerequisites are genuine.

## Grounded references (verified research 08122026)

- https://openrouter.ai/collections/free-models
- https://openrouter.ai/docs/api/api-reference/o-auth/create-auth-keys-code
- https://openrouter.ai/docs/api/api-reference/o-auth/exchange-auth-code-for-api-key
- https://ai.google.dev/gemini-api/docs/pricing
- https://aistudio.google.com/docs/rate-limits
- https://console.groq.com/docs/rate-limits
- https://developers.cloudflare.com/ai-gateway/reference/pricing/
- https://huggingface.co/docs/inference-providers/pricing
- https://docs.github.com/en/github-models
- https://docs.litellm.ai/docs/routing
- https://docs.litellm.ai/docs/router/learn/reliability
- https://docs.litellm.ai/docs/proxy/auto_routing
- https://github.com/BerriAI/litellm
- https://github.com/Portkey-AI/gateway
- https://github.com/vercel/ai
- https://github.com/lm-sys/RouteLLM
- https://github.com/promptfoo/promptfoo
- https://www.swebench.com/
- https://oauth.net/2/oauth-best-practice/
- https://docs.github.com/en/apps/creating-github-apps/about-creating-github-apps/best-practices-for-creating-a-github-app

Current official account-specific provider data always outranks this date-stamped snapshot. License, ToS and data-policy review required before importing any third-party code or exposing private source.
