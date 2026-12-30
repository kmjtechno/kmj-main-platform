# ModelFabric v2 — Intelligent Zero-Spend Router Roadmap

> **Status:** Active Implementation (PR #1791 merged + Kristi 13-tier pool & Feature tests in progress)
> **Updated:** 30122026 IST
> **Hard Invariants:** `$0` verified-free spend (`FreePolicy` default-deny, OpenRouter `allow_fallbacks: false` + `max_price: {0,0,0,0}` + exact-zero receipt), `EndpointGuard` `CURLOPT_RESOLVE` anti-SSRF, strict `PRIVATE_NO_TRAIN` vs `PUBLIC_MAY_TRAIN` isolation, single 32 GB CPU-only `KMJ-elite` VPS.

---

## Sprint 1 — Zero-Overhead Hot-Path, Smart Daily/Monthly Quota Shift & 10-Router Connect Hub

- [x] **Eliminate N+1 `AiModelEvidence` queries** in `ModelFabricRouter::plan()` via single-query `preloadEvidence()`.
- [x] **Fix Groq rate-limit regexes** in `OpenAiCompatibleAdapter` (`x-ratelimit-limit-requests`, `x-ratelimit-reset-requests`) so per-model daily RPD headers parse cleanly.
- [x] **Smart ranking in `ModelFabricAutoSelector`** — rank admitted free models by `ModelCatalog` tier and coding capability instead of alphabetical `$free[0]`.
- [x] **Include daily/monthly-limited `$0` free models with proactive 80% shift-before-exhaustion** in `ModelFabricPresetRules`:
  - Added `sambanova` preset + expanded 2026 free-tier model patterns (`gpt-oss-*`, `qwen3*`, `llama-4-*`, `gemini-3.5-flash*`, `gemini-3.8-flash*`, `gemma-4-*`, `codestral-*`, `devstral-*`, `Meta-Llama-3.3-*`, `DeepSeek-*`).
  - Auto-seeds conservative `default_daily_cap` / `default_monthly_cap` (only when `null`, never overwriting owner caps) so `ModelFabricOwnerQuota` shifts traffic at **80%** before hitting any hard provider limit.
- [x] **Expand Connect Hub to 10 verified free-tier quick-connect routers** (`ai-provider-connect-hub.tsx`): `openrouter`, `kilo-free`, `huggingface`, `groq`, `gemini`, `mistral`, `sambanova`, `nvidia`, `cohere`, `cerebras` with `1-Click OAuth`, `1-Click No-Key`, and `Auto-Free Key` badges.

## Sprint 2 — Proactive Headroom Scoring & UTF-8 / Hinglish Task Profiling

- [x] **UTF-8 & Hinglish `TaskProfiler`** — upgraded `strlen()` to `mb_strlen(..., 'UTF-8')` and added Hinglish/technical intent signals (`fix karo`, `bug fix`, `full audit`, `pura system`, `roadmap`, `controller`, `endpoint`, `laravel`, `typescript`) at 0ms / 0 LLM tokens.
- [x] **Smooth `headroom_pct` scoring in `RouteScorer`** — bonuses (`+2` at `>=50%`, `+1` at `>=25%`) and smooth penalties (`-4` at `<20%`, `-6` at `<10%`) wired from `ModelFabricGateway::routeHeadroomPct()` across observed provider headers + owner daily/monthly caps so traffic shifts gradually BEFORE exhaustion.

## Sprint 3 — Struggle Escalation, Zero-Token Response Cache & Degraded Telemetry

- [x] **Sticky-session Struggle Escalation** in `ModelFabricGateway` — immediately drops `modelfabric:sticky:...` pin when a pinned route fails so sessions never stay stuck on a failing/throttled model.
- [x] **Opt-in Exact SHA-256 Zero-Token Response Cache** (`$allowResponseCache`, 120s TTL) for short-turn public chat (`<= 3` messages), strictly bypassed for private, strict-coding, structured, and tool-call traffic.
- [x] **`ModelFabricGateway::isDegraded()`** helper exposing hysteresis-guarded degraded state for Kristi AI and health monitors.

## Sprint 4 — Verification & Ecosystem Rollout

- [x] **Unit & Feature test coverage**: `OpenAiCompatibleAdapterRateLimitTest`, `ModelFabricV2IntelligenceTest`, `ModelFabricV2GatewayTest`, and `KristiAdminControlCenterTest`.
- [x] **Delivery progress milestone** recorded in `apps/platform/resources/js/data/delivery-progress.ts`.
- [x] **Expose per-provider `headroom_pct`, proactive `Near cap (shifting)` status, degraded health, & 13-tier router pool on `/operator/kristi`** (synced with Kristi AI v4.6).
- [ ] **Future follow-ups**:
  - Wire `$allowResponseCache: true` for public FAQ / OmniDesk non-private endpoints after staging telemetry review.
  - Add PostgreSQL `pgvector` semantic cache for high-volume public support queries if needed.
