# KMJ Autonomous Cloud IDE — Main Platform authority contract

Status: source integration candidate; not a production activation or licence issuance receipt.
Product repository: `kmjtechno/kmj-autonomous-cloud-ide`.
Product slug: `kmj-autonomous-cloud-ide` (distinct from CodeBridge).
License capability: `ide.autonomous.access`.
Owner authorities: KMJ Licensing Hub (KSLP) and KMJ ModelFabric.

## Licensing (single authority)

- `KmjProductCatalog::syncAll()` registers the IDE as a **sandbox** product with licensing management enabled but public purchase disabled.
- `ProductLicenseProfileRegistry` grants `ide.autonomous.access` **only** for an active, product-bound entitlement. Sandbox status is not production entitlement.
- Public verification-key discovery is product-scoped: `GET /api/v1/licensing/autonomous-ide/keys`, `product_id=KMJ_AUTONOMOUS_CLOUD_IDE`, contract version `kmj.autonomous-ide.license.v1`. Generic KSLP or another KMJ product's signing keys do **not** authorize this IDE. Initially an empty keyset is an honest production block, not an implicit grant.
- A Windows IDE must never trust a UI flag, an environment variable, GitHub account access, or an unsigned local file as licence proof. Production activation requires a Main Platform-issued KSLP lease, Ed25519 signature validation with product-scoped trust, device binding, expiry, revocation, and anti-replay protections.
- Never reuse OmniDesk/CodeBridge entitlements or production signing keys to grant IDE access. Owner privileges must derive from an explicit KSLP owner entitlement, not a client-side "unlimited" toggle.
- No new licence issuer, billing system, payment provider, or signing private key is added by this slice. No production key is generated automatically.

## Generative AI (single authority)

- ModelFabric remains the cloud provider/model and zero-cost routing authority. The IDE must not keep a competing, independently billed production provider roster.
- Existing Main Platform API: `GET /api/modelfabric/v1/models` and `POST /api/modelfabric/v1/chat/completions` on `https://kmjtechno.com`.
- The IDE's coding token must be organization-scoped and have `private_source` capability; normal general-chat tokens do not authorize private repository upload.
- Coding calls require `X-ModelFabric-Policy: strict-free-cloud` and a **fresh, single-use, exact-body native admission ticket** obtained from the models endpoint with `X-ModelFabric-Request-Digest`. The digest covers the canonical HTTPS chat URL, bearer token and exact POST bytes. Without valid admission the server rejects the request.
- Endpoint selection, quota, cooldown, failover, price evidence and model selection remain server-side. Clients use the logical `modelfabric-auto` alias; never hardcode upstream provider model IDs as authoritative.
- Never send private source automatically on startup, discovery, or after licence rejection. Require explicit user/workspace authorization before private source leaves the device.
- Strict-free means verified cloud $0 with no paid fallback and no local generative model. `NO_FREE_ROUTE_AVAILABLE`, token expiry, permission denial and unavailable Main Platform must fail closed; deterministic non-AI editor work stays usable where the entitlement permits.

## Release acceptance (all mandatory, evidence-based)

1. A Main Platform product catalog sync is proven idempotent and the IDE product entitlement is tested against other product entitlements.
2. Production-signer-bound KSLP activation/renewal/revocation tests prove device-scoped authorization and offline verification; no unsigned fallback.
3. An IDE-owned, OS-protected token provisioning/rotation path is implemented. No token in Git, logs, renderer, browser URL or telemetry.
4. Exact-head Windows package launches, editor/terminal operate, signed core starts, and the licensed/blocked states are verified.
5. Authorized, consented coding route proves native admission and actual ModelFabric completion. Paid, unknown-cost, promotional, expired, quota-drained, and no-consent routes fail closed.
6. Windows clean clone resolves all required Git LFS objects, tests are green, and release artifact hashes/signature verification plus rollback receipts are recorded.
7. Owner-approved staged activation occurs on KMJ-elite. A PR, draft, local test, or registered sandbox product is not equivalent to production activation.
