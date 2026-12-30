# KMJ ModelFabric v2 — Zero-Spend Intelligent Router Roadmap

**Status:** Active Engineering Roadmap (Sprint 1 implemented on 30122026)  
**Scope:** Unified zero-spend (`$0`) AI routing across all 8 KMJ TECHNO products (Kristi AI, KMJ CodeBridge, KMJ Mail Engine, Main Platform, KMJ CloudOS, KMJ OmniDesk, Calibration Studio, KMJ CineCore) on CPU-only `KMJ-elite`.

---

## Core Architectural Invariants (Non-Negotiable)

1. **Zero Paid Spend:** Preserve `FreePolicy` default-deny admission, OpenRouter `allow_fallbacks: false` + `max_price: {0,0,0,0}` + exact-zero receipt checks, `EndpointGuard` `CURLOPT_RESOLVE` SSRF defense, and `NativeCodingAdmissionTicket` single-use locks.
2. **Strict Privacy Lanes:** Never route `PRIVATE_NO_TRAIN` workloads (private KMJ source code, internal logs, customer mail) to `PUBLIC_MAY_TRAIN` providers (Google AI Studio unpaid tier, Mistral Free, NVIDIA NIM trial).
3. **Daily & Monthly Limited Free Models — Smart Proactive Shift:** Include verified `$0` models that carry daily (RPD/TPD) or monthly free quotas (Groq, SambaNova, Cohere, Gemini, Mistral, OpenRouter `:free`, Cloudflare Workers AI) by auto-seeding conservative soft caps so `ModelFabricOwnerQuota` triggers `near = true` at **80%** (or 5-minute burst projection) and `sinkNearQuota()` shifts traffic to the next healthy provider/model **before** exhaustion.
4. **Maximum One-Click Connect Coverage:** Surface all supported 1-click OAuth (OpenRouter, Hugging Face), zero-key 1-click (Kilo Gateway, AI Horde), and 1-click guided-key + auto-rule providers in the ModelFabric Connect Hub.

---

## Four-Sprint Implementation Plan

### Sprint 1 — Live Hotfixes, Proactive Daily/Monthly Quota Shift & Expanded 1-Click Hub (Days 1–3)
- [x] Fix double-escaped PCRE regexes in `OpenAiCompatibleAdapter.php` (`x-ratelimit-limit-requests` and `dailyResetSeconds()`) so Groq daily quota radar learns live limits.
- [x] Eliminate N+1 `AiModelEvidence` queries in `ModelFabricRouter::plan()` via single-query organization preload.
- [x] Upgrade `ModelFabricAutoSelector` to rank admitted free models by `ModelCatalog` tier & coding capability instead of alphabetical `$free[0]`.
- [x] Expand `ModelFabricPresetRules` with `sambanova`, newer 2026 daily/monthly-capped free model patterns (`gpt-oss-*`, `qwen3*`, `llama-4-*`, `gemini-3.5-flash*`, `gemini-3.8-flash*`, `gemma-4-*`, `codestral-*`, `devstral-*`), and auto-seeded default daily/monthly soft caps (never overwriting owner-configured caps) for proactive 80% shift-before-exhaustion.
- [x] Expand `ai-provider-connect-hub.tsx` quick-connect roster from 4 to all 10 verified free-tier routers with clear 1-click OAuth, keyless, and auto-free-rule flows.

### Sprint 2 — True Pass-Through SSE, 3-Layer CPU Cache & Embeddings (Days 4–7)
- [ ] Replace buffered 48-char fake SSE in `ModelFabricApiController::sse()` with true pass-through `StreamedResponse` chunk streaming for sub-second Kristi AI TTFT.
- [ ] Add Cloudflare Workers AI (`10,000 Neurons/day`, No-Train) custom-account adapter and `/modelfabric/v1/embeddings` endpoint (`bge-m3` / `embeddinggemma-2`).
- [ ] Deploy 3-layer CPU cache on `KMJ-elite` (Exact SHA-256 -> Postgres `pg_trgm`/FTS -> CPU ONNX FastEmbed `bge-small-en-v1.5` + `pgvector`, cosine >= 0.94, skipping tool calls and >3-turn chats).
- [ ] Allow non-strict public failover to continue on `response_too_large` when larger-output routes exist.

### Sprint 3 — Adaptive Bandit Scorer, Multilingual Profiler & 8-Product QoS Lanes (Weeks 2–3)
- [ ] Upgrade `TaskProfiler` from raw byte `strlen()` + English regexes to UTF-8 `mb_strlen()` + Hinglish/Hindi lexical intent classification.
- [ ] Replace static 24h integer scores in `RouteScorer` with online EWMA success + remaining quota headroom + normalized TTFT + UCB exploration bandit.
- [ ] Wire `DegradationTracker::isDegraded()` into `ModelFabricGateway` to reserve 40% No-Train headroom for P0 interactive apps (Kristi AI, CodeBridge) and shed/defer P2 batch traffic (Mail Engine, Calibration Studio) during provider storms.
- [ ] Enforce scoped product headers (`x-kmj-app`, `x-kmj-qos`, `x-kmj-privacy`) across all 8 KMJ TECHNO products.

### Sprint 4 — Allowlisted Tool Calling, Struggle Escalation & Live Telemetry (Week 4)
- [ ] Enable allowlisted `tools` and `response_format: json_schema` on `/modelfabric/v1/chat/completions` wired through `ToolCallRescue`.
- [ ] Implement `x-session-id` sticky routing with automatic **struggle escalation** (upgrade Tier 1 -> Tier 2 on retry, parse failure, or user correction).
- [ ] Add deferred hedging (>1,800 ms TTFT) exclusively for P0 Kristi AI voice when >=2 `PRIVATE_NO_TRAIN` providers hold >30% headroom.
- [ ] Expose live quota headroom, cache hit ratio, and per-product QoS telemetry in `/operator/modelfabric`.
