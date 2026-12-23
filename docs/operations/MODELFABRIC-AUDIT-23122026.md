# ModelFabric routing and operator audit

23 December 2026 · KMJ TECHNO · engineering review

## Decision

Keep the gateway native. Use account-aware selection before dispatch. Never infer free eligibility from a catalog listing, a model name alone or an available API key. Keep local inference and paid fallback outside Kristi. If every eligible option is blocked, surface the reason and retain the task. A sent private prompt must not be silently replayed.

## Evidence and scope

Inspected the Main Platform router, gateway, native admission, throttle, auto-selector, discovery command, provider directory, owner console, usage ledger and tests. Reviewed Kristi and CodeBridge receipts separately. This was a source and bounded runtime audit, without access to private provider dashboards, raw billing data or credentials.

At 12:01:21 IST on 23 December, the Kristi probe returned 429. The provider-account check reported 50 remaining. The read-only correlation window showed one rate-limited GLM attempt and the recent throttle marker. That is evidence of provider-path pressure, not proof of which quota dimension triggered it. The second discovery entry was ScaleDown Toolcall, which cannot generate an ordinary coding answer. The original single coding job was still queued at the audit. No private probe, new grant or extra account was created.

## What exists and what changes

| Area | Finding | Change or follow-up |
| --- | --- | --- |
| Inventory | 25 preset records including retired GitHub and custom HTTPS. 24 visible types. 8 allowlist types, OpenRouter suffix, Kilo catalog and 14 visible types without free inference. | Review eligibility separately from connectivity. Filter discovery-only types and offer shortcuts for OpenRouter, Kilo, Groq and Gemini. |
| Refresh | Console scheduler calls modelfabric:refresh every six hours for enabled connections. It checks catalogs, applies active rules and reconciles admitted choices. | Keep operations idempotent. The code schedule does not establish a live scheduler heartbeat. Add last successful refresh reporting in a next release. |
| Owner limits | Rolling hour and UTC day/month count all attempts, including failures. Daily and monthly windows can differ from vendor clocks. | The existing 80% soft threshold remains. For caps of 10 or more, estimate two five-minute windows from recent reservations, with at least three observations. Prefer another route when projected demand consumes remaining headroom. Hard enforcement remains at reservation. |
| Request sizing | A fixed 2,048 token threshold can miss large requests. | Use the larger of 2,048 and the conservative message byte envelope plus response reserve. This is advisory and can overestimate multilingual prompts. No truncation. |
| User experience | Catalog eligibility, account admission and successful worker execution are separate facts. | One overview separates chat and private coding. Show owner caps, usage, provider observations, actions and unknowns explicitly. No automatic prompt on page load. |
| Private coding | The native ticket issuer currently accepts OpenRouter only. A healthy chat account does not extend private capacity. | A second private adapter requires documented no-training, appropriate retention, zero billing exposure, live quota evidence and one-use binding before it may handle source. |
| Reliability | Keys or connections can share one provider project. A second key does not create capacity. | Next priority is a shared quota pool keyed by a verified organization/project identity rather than connection ID. Keep separate minute, day, rolling, monthly and token windows. Never turn an unknown balance into a zero or unlimited balance. |

### Example

For an owner monthly cap of 100, 60 attempts used and 20 in the last five minutes, forecast demand is 40. Prefer an otherwise eligible alternative now. With only two recent attempts, keep normal ordering until a real pressure signal or 80% usage. At the cap, never send. A single admissible route can still be throttled. For a task with a bound native ticket, a new preference applies to future tickets only.

## Provider priorities and primary sources

| Provider | Automated input | Safe connection decision |
| --- | --- | --- |
| [OpenRouter](https://openrouter.ai/docs/api_reference/limits) | Account and model evidence, response limits and reset timestamps | First coding option. Strict pricing, exact model, no collection, ZDR and a fresh single-use ticket. [ScaleDown Toolcall](https://openrouter.ai/scaledown/toolcall:free) is tool-only. [GLM 5.3 free](https://openrouter.ai/z-ai/glm-5.3:free) lists retirement for 7 January 2027. Recheck the catalog before relying on it. |
| [Groq](https://console.groq.com/docs/rate-limits) | Response headers distinguish daily requests from minute tokens. Limits are shared at organization level. | Prioritize for public chat after key and account eligibility. Never convert remaining tokens into a monthly request count. |
| [Google Gemini](https://ai.google.dev/gemini-api/docs/rate-limits) | Project RPM, TPM and daily reset at midnight Pacific | Review [unpaid data handling](https://ai.google.dev/gemini-api/terms) and pricing. Keep private code out of unverified tiers. |
| [Cerebras](https://inference-docs.cerebras.ai/support/rate-limits) | Minute, hourly and daily request and token policies | Verify the account and model. Keep uncached token limits distinct from total tokens. |
| [Cohere](https://docs.cohere.com/docs/rate-limits) | Trial monthly allowance and per-endpoint limits | Evaluation only until commercial rights and account terms are verified. |
| [Cloudflare Workers AI](https://developers.cloudflare.com/workers-ai/platform/pricing/) | Daily neuron allocation | Candidate for a future adapter. Require Workers Free verification. Paid plans can incur overage. Neurons are not token counts. |
| [Hugging Face](https://huggingface.co/docs/inference-providers/pricing) | Plan-specific credits and organization billing | OAuth alone is insufficient. A credit balance has to be backed by a hard spend stop. Do not use as a strict private fallback. |

## Engineering references

- [LiteLLM Router](https://docs.litellm.ai/docs/routing) and [source](https://github.com/BerriAI/litellm) inform shared quota state, cooldowns and usage-aware selection. Retain KMJ policy enforcement.
- [Portkey Gateway](https://github.com/Portkey-AI/gateway) is a comparison for conditional routing and failure policies. Never fail over an ambiguous private dispatch automatically.
- [models.dev](https://github.com/anomalyco/models.dev) is useful for catalog discovery. Treat metadata as an untrusted suggestion. Re-verify prices, capabilities and endpoint identity with the provider.
- No third-party gateway or catalog code was imported. Direct Google Search access was unavailable. Provider documentation, GitHub and web search were used.

## Release checks

Local checks covered the budget boundaries, request-size changes and desktop/mobile component behavior with synthetic data. Two Laravel integration cases cover early switching and preservation of a previously selected route only when it still fits. The release still requires repository CI, owner-controlled deployment and live proof. Check a tiny public fixture first, then verify the single original coding job in isolation. Keep provider secrets, private prompts and raw errors out of monitoring.
