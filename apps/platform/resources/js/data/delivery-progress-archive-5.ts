import type { DeliveryMilestone } from './delivery-progress';

export const archivedDeliveryMilestones5: DeliveryMilestone[] = [
    {
        id: 'single-licensing-hub-authsp-role-workflow-unverified-cleanup-20261121',
        title: 'One Licensing Hub — role-scoped AuthSP developer workflow and guarded email cleanup',
        state: 'active',
        detail: 'Source-only owner dashboard consolidation: global license issuance, developer applications, issued trial keys, language SDK configuration and issuer subscriptions are brought into one Owner Licensing Hub. Owner links route to /operator/kslp; ordinary developers retain tenant-limited access. Old unverified-email account deletion is intentionally disabled pending protected backup, real dependency and isolation checks, owner authorization, and release approval. AuthSP reseller, batch lifecycle and production SDK parity are NOT yet complete.',
        evidence:
            'PR #932 source and feature/static tests; exact-head CI pending. Existing standalone Google-dependent workflows are not reintroduced; no DB records, signatures, live licenses or verified customers were changed. No production deployment or cleanup has occurred.',
    },
    {
        id: 'payment-credential-autofill-guard-20261121',
        title: 'Payment credential form no longer accepts browser login autofill',
        state: 'active',
        detail: "Source-only owner console fix: the sandbox credential fields use new-password, password-manager ignore hints and non-login field names so a browser cannot fill the owner's own email and password into the gateway Client ID and Secret fields. No payment, license or live-charging behaviour changed.",
        evidence:
            'Static owner payment UX test asserts the guard; no live browser proof until deployed.',
    },
    {
        id: 'payments-admin-ui-consistency-20261121',
        title: 'Payment Gateway Control aligned with the admin dashboard design system',
        state: 'active',
        detail: 'Source-only UI update: the payments page now uses the shared admin tokens (no private colours), a readiness metric row like the other owner pages, and places the webhook setup directly under the credentials of the selected provider. No payment, license or live-charging behaviour changed.',
        evidence:
            'Static owner UI tests updated to forbid private hex colours on this page; no live visual proof until deployed.',
    },
    {
        id: 'webhook-secret-generator-guided-setup-20261121',
        title: 'Razorpay webhook secret generator and guided setup',
        state: 'active',
        detail: 'Source-only owner console update: the owner can generate a high-entropy Razorpay webhook secret that is stored encrypted, shown once and never audited or kept in the session, and a field-by-field guide matches the Razorpay form (URL, secret, only payment.captured, payment.failed and order.paid). The card refreshes itself until the first signed event proves delivery. Nothing is deployed or proven against Razorpay yet.',
        evidence:
            'Feature tests cover owner-only access, encrypted one-time secret, no audit or session leakage, end-to-end signature verification with the generated secret, regeneration retiring the old secret, and Cashfree rejection.',
    },
    {
        id: 'payment-console-webhook-setup-20261120',
        title: 'Payment console — webhook URL, secret state and delivery proof',
        state: 'active',
        detail: 'Source-only owner console update: each Razorpay/Cashfree card now shows the KMJ-owned webhook receiver URL with copy, the exact provider-dashboard steps, and an evidence-based delivery line. Delivery is reported as proven only when a webhook secret is stored here AND the live receiver has accepted at least one provider-signed event; a stored secret alone, conflict rows or an unsigned request never count. Only counts and a timestamp reach the browser, never payloads or secrets. The stale "do not configure a webhook URL" guidance is replaced by "use only the KMJ URL" now that the receiver is deployed.',
        evidence:
            'Feature tests cover the published URL, no claim with only a secret, proof only with secret plus received event, conflict rows excluded, and no secret leakage; static UI policy tests updated (probe component hash re-pinned for copy-only change, diff reviewed). Exact-head CI is separate. No real Razorpay delivery, merchant onboarding, checkout or live charging is claimed.',
    },
    {
        id: 'razorpay-order-link-webhook-reconcile-20261120',
        title: 'Razorpay sandbox order linkage and webhook-triggered order reconciliation',
        state: 'active',
        detail: 'Source-only: RazorpayCheckoutOrders opens one sandbox Razorpay order per requested commercial order with a server-supplied expected amount and stores the binding in commerce_provider_orders. An operator-run payments:reconcile-razorpay command turns signature-verified inbox events (payment.captured, order.paid) into confirmed orders only when Razorpay server-to-server evidence shows the exact captured, unrefunded payment bound to our provider order with the expected amount and currency. Unlinked, mismatched, other-order and unsettled cases are marked and never confirm; provider outages keep the event for retry. No customer-facing checkout endpoint, no schedule, no entitlement or license grant, sandbox test keys only.',
        evidence:
            'Laravel feature tests with a faked provider cover idempotent order opening, amount conflicts, missing vault, happy-path confirmation with zero entitlements and no reprocessing, unknown order, amount mismatch, payment of another order, provider outage retry and ignored event types. Exact-head CI is separate. New migration (commerce_provider_orders, processing_note) is not yet applied on any host. No real Razorpay call, live key, merchant onboarding, customer checkout or live charging is claimed.',
    },
    {
        id: 'razorpay-payment-evidence-adapter-20261120',
        title: 'Razorpay payment evidence adapter for the commerce reconciler (sandbox)',
        state: 'active',
        detail: 'Source-only RazorpayPaymentAdapter implements the existing PaymentProviderAdapter contract: it asks Razorpay server-to-server for the exact payment with owner-vault sandbox test keys and returns evidence only when the provider affirms that payment id as captured, unrefunded, with an integer positive amount and a currency. Anything else (authorized-only, failed, mismatched id, refunded, malformed reference, provider error, missing vault) fails closed before PaymentReconciler can confirm an order. Confirming an order grants no entitlement or license.',
        evidence:
            'Laravel feature tests with a faked provider cover captured evidence, eight unsettled shapes, provider 500, missing credentials, malformed references never sent, and reconciler confirmation with zero entitlements. Exact-head CI is separate. Not wired to webhooks or checkout; no order-to-provider-order linkage, live keys, real Razorpay call, merchant onboarding or live charging is claimed.',
    },
    {
        id: 'razorpay-owner-vault-revocation-overrides-legacy-secret-20261120',
        title: 'Razorpay webhook — owner revocation overrides legacy environment secret',
        state: 'active',
        detail: 'Legacy webhook signing configuration must not silently reauthorize a revoked or unreadable owner-vault key. When an owner payment-settings row exists, webhook verification trusts only a usable encrypted vault secret. The revoke action atomically creates a blank provider row if none exists so it cannot fall back to the old configuration; existing metadata is preserved. Owner readiness uses the same effective verifier secret, so neither a revoked Razorpay key nor a Cashfree environment-only config falsely claims configured webhook trust. No checkout or live charging is enabled.',
        evidence:
            'Regression covers old configuration fallback before owner enrollment, owner revoke with no previous row, validly signed legacy webhook rejected after revocation, fresh encrypted owner secret reauthorization, corrupted ciphertext rejection, and readiness parity for Razorpay and Cashfree. Source-only pending exact-head CI, owner security review, staging, independent recovery and guarded production approval.',
    },
    {
        id: 'payment-sandbox-credential-control-bytes-20261120',
        title: 'Payment Gateway — reject unsafe sandbox credential characters at write boundary',
        state: 'active',
        detail: 'Owner-only sandbox settings previously allowed ASCII control bytes in Cashfree key IDs, API secrets, and webhook secrets even though subsequent vault readability checks marked them unusable. This source-only change validates all three HTTP inputs and enforces the same character and size limits in the service writer, so invalid secrets are not stored at all. No live payment, provider call, or license activation is added.',
        evidence:
            'HTTP and direct-service regression tests assert bad control-byte input is rejected, no gateway row is created and secret fields are never flashed to the browser. Exact-head CI, protected staging approval, real backup/restore/rollback and guarded owner production release remain separate unverified gates.',
    },
    {
        id: 'payment-webhook-receiver-20261120',
        title: 'Payment webhooks — verified, idempotent receiver (no settlement)',
        state: 'active',
        detail: 'Source-only POST /webhooks/payments/{razorpay|cashfree} verifies the provider HMAC over the exact raw request bytes with the encrypted owner-vault secret, then records a minimal idempotent inbox row (provider, event id, type, order/payment references, payload hash; no raw payload or customer contact data). Bad signature returns 401, missing secret fails closed with 503, non-object or envelope-less signed bodies return 400, identical replays are acknowledged once and the same event id with different signed bytes returns 409 and records a sanitized conflict. Receipt does not mark an order paid, touch entitlements or issue a license; reconciliation and checkout remain separate unbuilt gates.',
        evidence:
            'Laravel feature tests cover valid Razorpay and Cashfree signatures, replay dedupe, tampered body, missing secret, unknown provider, non-JSON body and no license side effects. Exact-head hosted CI, migration on the Elite release, real Razorpay dashboard webhook delivery and merchant onboarding are not yet proven; live charging stays disabled. Follow-up PR #918 guards owner webhook-secret readiness against unreadable vault ciphertext, empty or control-character secret values, with authenticated regression cases. This is a source-only safety fix; provider acknowledgment and release-specific QA remain separate.',
    },
    {
        id: 'main-platform-global-security-headers-20261120',
        title: 'Platform security headers — conservative response-only protection',
        state: 'active',
        detail: 'PR #911 adds a configurable response-only middleware for X-Content-Type-Options nosniff, strict-origin-when-cross-origin referrer policy, same-origin framing controls, base-uri and object-src restrictions, and HTTPS-only HSTS without subdomain preload. Existing controller-set headers take priority and an explicit server configuration flag can disable this middleware. Source-only pending current-head Foundation CI, independent review, approved staging, full backup and rollback evidence, and guarded owner production release; not yet deployed.',
        evidence:
            'PR #911 source includes feature tests and an opt-out guard; original run 44717757441 failed Foundation capability-progress accounting, not a proven HTTP or Laravel test failure. Follow-up global registration patch covers web, API, /up health and unknown API routes, because web-group registration does not cover those surfaces; new feature tests check headers while preserving API Cache-Control. Follow-up exact-head CI and guarded owner production rollout remain separate gates.',
    },
    {
        id: 'codebridge-openrouter-price-filtered-model-discovery-20261116',
        title: 'OpenRouter — price-filtered GET models without admitting paid inference',
        state: 'active',
        detail: 'Draft source-only PR #884 now asks OpenRouter for its documented max_price=0 catalog query instead of downloading the entire paid catalog, while preserving HTTPS DNS pinning, a single GET, response byte cap, the 200-ID cache limit and the exact :free runtime admission requirement. A zero-prompt-price catalog candidate is not itself considered zero-billing authorization. Other provider endpoints are unchanged. Malformed HTTP-200 catalog envelopes fail health rather than reporting success.',
        evidence:
            'Mocked Laravel feature tests check the exact read-only price-filtered URL, no request body, unchanged authenticated header, late free variants, rejected malformed success envelopes and existing OAuth callbacks. Exact-head hosted CI, real owner-authenticated provider recheck and release-specific restore/rollback approvals remain separate. No live mutation or inferred paid-route permission.',
    },
    {
        id: 'codebridge-ai-free-first-catalog-bound-20261116',
        title: 'AI Providers — preserve late OpenRouter free variants within bounded discovery',
        state: 'active',
        detail: 'Draft PR #882 hardens real GET /models catalog handling: the adapter previously cached the first 200 valid model IDs before seeing later free variants. The source-only patch inspects the existing 2 MB capped response and gives OpenRouter :free model IDs priority within the same 200-ID persisted cache limit. Other provider catalog order stays unchanged. Model admission, encrypted credentials, verified-free allowlists, tenant isolation, DNS pinning and paid/unknown-price inference refusal remain enforced.',
        evidence:
            'New mocked Laravel feature regressions include 220 paid IDs ahead of a duplicate late :free variant and a non-OpenRouter 200-entry control. Exact-head CI and release-specific owner acceptance remain separate; 200 discovered / 0 admitted in the existing live release has not been diagnosed from its actual provider response. No production mutation or paid route is claimed.',
    },
    {
        id: 'codebridge-openrouter-pkce-state-bind-20261116',
        title: 'OpenRouter account connection — server-session-bound OAuth state',
        state: 'active',
        detail: 'Source-only OpenRouter PKCE hardening generates an independent random one-time state parameter on each sign-in, holds it with owner, organization, verifier and expiry server-side, and rejects missing, forged, malformed or stale callbacks before any API-key exchange. A denied authorization still fails safely without state. Tests use only a mocked provider, never a real API key.',
        evidence:
            'Draft source patch with Laravel owner/tenant/replay tests. Exact-head CI, authenticated owner OpenRouter consent, independent Google restore, rollback drill and protected owner activation remain separate gates. Live CE6 stays unchanged.',
    },
    {
        id: 'codebridge-ai-only-admitted-free-model-selector-20261115',
        title: 'AI Providers — show only free models that pass current admission policy',
        state: 'active',
        detail: 'Source-only follow-up: the AI Providers dropdown previously offered any discovered model including a paid/unverified model even though the runtime inference guard would later refuse it. The owner model choices and backend default/fallback update validation are now restricted to fresh healthy enabled and verified free-model admission, preventing accidental selection of catalog-only model IDs. Stale or unverified catalog states remain visible as honest blocked guidance, not a connected/ready claim.',
        evidence:
            'Follow-up source draft requires exact-head security tests, PHP/TypeScript, owner source/browser QA and gated production review. Production stays on the previous SHA until a separately verified owner release. OpenRouter consent, pricing and zero-spend policy are not bypassed.',
    },
    {
        id: 'codebridge-ai-provider-oneclick-secure-connect-20261115',
        title: 'AI Providers — safe one-click OpenRouter connection and guided free-only keys',
        state: 'active',
        detail: 'Draft PR #877 introduces the real OpenRouter owner click-through PKCE account authorization, a provider-connect hub with official Groq, Google Gemini, Mistral and Hugging Face key pages, and one-action encrypted Save & Verify using read-only GET /models. Models are selected automatically only when they match an existing verified-free admission rule; paid and unverified models, failed discovery, canceled OAuth and cross-tenant use remain blocked. Other provider consoles require the owner to create and paste their own key; there is no invented third-party OAuth or automated billing activation.',
        evidence:
            'Source-only change; no account-level OAuth sign-in completed and no live deployment claimed. Draft PR #877 has new Laravel OAuth failure and free-model negative tests, guided-key feature tests and owner UI source-contract tests. Exact-head CI, authenticated owner browser OAuth callback, independent URL/network checks and guarded backup-and-release activation remain separate gates.',
    },
    {
        id: 'laravel-security-lock-compatibility-20261114',
        title: 'Laravel security patch and account settings compatibility',
        state: 'active',
        detail: 'The source candidate uses a Composer-generated minimal-change lock for Laravel 13.42.0 and laravel/prompts 0.3.27, correcting the reported Laravel concurrency-output advisory without disabling dependency audits. The authenticated settings landing redirect now handles GET/HEAD only because Laravel 13 added the QUERY verb and current Wayfinder generated method types cannot represent it. Install-features --answers validates JSON strings before parsing. No runtime release or claim of completed owner acceptance is made.',
        evidence:
            'PR #860 exact-head Composer production audit PASS, Laravel + TypeScript PASS and PostgreSQL 18 migration/rollback checks PASS in hosted CI. Remaining exact-head/Foundation checks, staging and production release approval, independently restored backup and live owner acceptance must be verified separately.',
    },
    {
        id: 'omnidesk-issuance-contract-fail-closed',
        title: 'OmniDesk M9 issuance endpoints',
        state: 'blocked',
        detail: 'License issuance and renewal remain disabled.',
        evidence: 'PR #759 tests guarded 503 responses; no signing occurs.',
    },
    {
        id: 'codebridge-workspace-first-message-starts-chat',
        title: 'AI Workspace: typing the first message starts a chat',
        state: 'active',
        detail: 'Owner screenshot of live dee472 showed the AI Workspace composer locked with "Blocked: Start a new chat for this project" even though a project and an admitted free OpenRouter model were selected, so the page looked like it had no way to chat. The composer is now enabled whenever a paired project and an admitted free model are selected; with no open conversation the first message creates a conversation for that project (titled from the message instead of another "New chat") and sends it through the same zero-spend send path. Tenant and project authorization and model admission are unchanged. Source only; production still runs dee472 until a separate guarded release.',
        evidence:
            'Two HTTP feature tests cover the start-and-send path and the refusal of a missing model or another organization. Exact-head hosted CI, owner review and a separate guarded release remain pending; a real free provider answer on the live site is not claimed.',
    },
    {
        id: 'codebridge-expired-approval-orphan',
        title: 'Expired CodeBridge approvals no longer strand a device',
        state: 'active',
        detail: 'Owner screenshot of live cd958 showed a KMJ-elite registration stuck as Approved, Not redeemed although that machine works through its existing enrollment. An approval writes a device credential whose token only lives in the pairing row, and redemption is refused once the five minute code expires, so such a credential can never reach any agent. It still counted toward the device seat limit and made any new pairing for that device fail with CODEBRIDGE_DEVICE_ALREADY_ENROLLED. The directory now reports approval_expired, Control Center and Workspace explain it, and a new owner approved, proof bound pairing replaces the orphan (old activation deactivated, dead grant marked expired) without it holding a seat. Unexpired unredeemed approvals still block and hold the seat. Released to production as main dee472df on 2026-11-07; the owner screenshot afterwards shows the KMJ-elite entry as Approval expired, Never redeemed.',
        evidence:
            'Two HTTP feature tests through the real pairing flow on PostgreSQL CI cover the expired and unexpired paths; PR #816 passed exact-head hosted CI and was merged by the owner. Guarded release receipt: pointer platform-dee472df5253, health 200/200, public browser QA 9/9 PASS. Re-pairing on the live site is not yet exercised.',
    },
    {
        id: 'codebridge-ai-workspace',
        title: 'CodeBridge AI workflow workspace',
        state: 'blocked',
        detail: 'The workspace shows authorized devices, projects and admitted free models, and stores per-project conversations answered by a zero-spend admitted model, with durable inference events, cancel and retry. Malformed conversation ids now return a clean 404, and every unfit provider state is refused with a specific code before any request. Approved named device tool requests (git status, inspect, one configured quality gate) have a durable queue with idempotent enqueue, cancel, expiry and event timeline, but are switched off by default. The opt-in device worker now exists in kmj-codebridge and a CI-only round-trip on a disposable PostgreSQL 18 database shows it claiming, running and reporting all three tools (empty arguments are now sent as a JSON object, and a device may refuse a claimed request before starting it, after that testing exposed both mismatches). No production device has it enabled, and no signed canary, rollback plan, Windows run or owner-enabled flag exists, so no request runs on a real device today. The device job API and enqueue/claim now also reject revoked, expired, not-yet-active or mismatched product licenses independently of the device credential lease. A late device report after claim-lease expiry is now rejected with HTTP 409 and persists a failed job; regression coverage checks both claimed and running states without an intervening poll. This is source-only and does not enable Workspace Jobs. Merged source PR #727 adds one assistant-proposed, strictly allowlisted tool call with explicit user confirmation, tenant-scoped queue, expiry, idempotency and actual device job status. The feature flag remains OFF by default and no production device has been enabled. PR #727 passed 16/16 exact-head hosted checks; production PostgreSQL migration, signed device runtime and owner-authenticated desktop/mobile E2E remain separate unverified release gates. Draft PR #742 additionally shows the device-reported bounded progress, summary or error code for a confirmed request in the chat, as plain text and only to the requesting user; it adds no write or execution path, the feature flag stays OFF, and no live device round-trip is claimed.',
        evidence:
            'Merged source with passing exact-head hosted CI, including a CI-only PostgreSQL 18 round-trip in which the real Linux device worker completed all three named tools. NOT RUN: a live enrolled device, a signed canary, a Windows run, authenticated acceptance against a real free provider, owner QA and guarded production publication. CI evidence is not production readiness, and this entry does not claim a live working chat.',
    },
    {
        id: 'codebridge-single-control-center',
        title: 'One canonical CodeBridge Control Center',
        state: 'active',
        detail: 'The customer Control Center at /services/kmj-codebridge is the only place that offers computer connection, pairing approval and client setup. The owner fleet page now links to it instead of repeating install and pairing actions (its Linux download name had drifted). The header link pointed at a non-existent /services/codebridge route; that legacy path now redirects to the canonical page behind the same sign-in. Deep links such as #codebridge-device-control previously opened the Overview section, where no device controls exist; they now open and scroll to the matching section from a fixed allow-list.',
        evidence:
            'Source-only on a separate UI branch. A new node contract test passes, vp check is clean and a real Chromium run against a synthetic fixture confirmed the device deep link at 390 and 1280 px with no console errors or horizontal overflow. The new HTTP redirect test, exact-head CI, deployment and logged-in owner QA remain pending; production still serves an older release and nothing here changes runtime, Supervisor or device authorization.',
    },
    {
        id: 'codebridge-calibration-private-github-proxy-scope',
        title: 'Calibration Studio private GitHub scope for CodeBridge',
        state: 'active',
        detail: 'Draft PR #854 introduces an exact kmjtechno/KMJ-Calibration-Studio allowlist opt-in for the existing Render GitHub controller. The separate opt-in requires an existing private proxy token and GitHub credential, preserves every existing repository and cannot grant a device, branch write or merge permission. The matching CodeBridge gateway opt-in is proposed in draft PR #882. Both are disabled by default; neither live Render service has been changed or approved for release.',
        evidence:
            'Two scoped Python regression tests cover enabled, disabled and missing-credential cases. Exact-head hosted CI, owner-reviewed Render deployment, separate P520 browser pairing, live private GitHub read and negative scope verification remain pending. The source-only change is not a working live CodeBridge grant.',
    },
    {
        id: 'codebridge-github-authority-proxy',
        title: 'Main Platform authorizes CodeBridge GitHub operations',
        state: 'active',
        detail: 'PR #677 closes the shared GitHub proxy authority gaps from #675. Merge requests are denied; content writes and branch creation require exact repository-scoped operator grants for codebridge/ development branches. Workflow, local-action and common CI entry-point writes are denied. Repository default and protected branch metadata is independently verified before mutation. Duplicate query and body keys are rejected, and only validated query values are forwarded.',
        evidence:
            'Source-only. 26 focused unit/HTTP tests pass locally, including unauthorized write/merge denials and query ambiguity regressions. Exact-head CI and guarded runtime deployment are separate; no production approval or proxy credential configuration is claimed. Claude recovery/readiness work from merged PR #676 is preserved.',
    },
    {
        id: 'prompt-first-catalog-editor',
        title: 'Short description to populated product/service editor',
        state: 'active',
        detail: 'PR #627 makes one public short description the primary input. A bounded structured cloud response infers name, category and offering type and fills copy, features, FAQs and artwork prompts. The saved draft opens the real editor; a blank duplicate create form is hidden. Request receipts make unchanged retries idempotent. Provider 429 responses now drive a shared text-generation countdown; repeated cloud requests pause while explicit offline drafts and manual editing remain available. No automatic inference retry or provider-limit bypass is introduced; this cooldown follow-up remains source-only pending CI and deployment.',
        evidence:
            'PRs #629, #632 and #633 are merged, with the authenticated zero-cost receipt verification from PR #633 staged at 9d15e14. An owner screenshot on 27 October still shows intermittent provider HTTP 404 for the short interactive-wall-projection brief. This follow-up provides a visibly labeled, explicitly selected OFFLINE deterministic template button: no AI inference, no cloud call, no invented capabilities, private planned catalog record only, owner review required. The existing verified-free AI path stays fail-closed for rate, pricing and billing errors. This is source-only until exact-head CI, staging activation and owner editor save/reopen QA pass; no production mutation. Merged PR #636 improves the explicit offline fallback name hint with PHPUnit regression tests. Consolidated PR #668 adds offline label-prefixed and multiline product name parsing, generic heading exclusions, and numeric version preservation (e.g. CineCore 2.1), with 15 PHPUnit regressions against the latest security-patched main. Follow-up PR #670 covers pasted forms with an empty Product name/Name/Title label followed by a separate value line, including CRLF blank spacers, and refuses to treat a Description field as the name; four additional PHPUnit regressions are proposed. This remains source-only pending exact-head CI and logged-in owner Product Studio Save/Reopen QA. Neither this deterministic offline draft nor the cloud AI path is production deployed or owner-accepted.',
    },
    {
        id: 'one-click-ai-product-service',
        title: 'One-click AI product and service drafts',
        state: 'active',
        detail: 'PR #624 adds owner-only AI fill and add: title and public facts become a complete private planned catalog draft. Slug, generated copy, FAQs, artwork prompts and alt text are filled automatically. Existing GEO/SEO gains service identity, visible FAQ structured data and custom-artwork metadata. Publishing and commercial controls stay with the owner.',
        evidence:
            'Test-first PostgreSQL CI reproduced the missing creation route and service metadata. Implementation CI and staging activation remain pending. Image AI is not configured: existing brand artwork is explicitly labeled as a fallback, and original artwork upload is available.',
    },
    {
        id: 'product-free-cloud-quota-feedback',
        title: 'Free cloud quota and explicit owner feedback',
        state: 'blocked',
        detail: 'Staging completed one validated zero-cost unsaved cloud draft, then a real generation request returned HTTP 429 while catalog discovery returned 200. PR #619 preserves the strict free-only gate and reports an explicit rate-limit response with bounded Retry-After instead of a generic unavailable error. It never retries automatically or enables paid fallback.',
        evidence:
            'Owner-provided sanitized diagnostics confirm CLOUD_KEY_PRESENT=YES, CLOUD_CONFIG_ENABLED=YES and provider completion HTTP429. Current account daily-quota versus upstream capacity needs provider metadata confirmation. P520 owner grant exists but gateway registration is still missing; production redemption configuration remains a separate blocker.',
    },
    {
        id: 'product-studio-verified-free-cloud-policy',
        title: 'Cloud-only verified-zero product drafting',
        state: 'active',
        detail: 'PR #617 removes the product studio local LLM dependency and follows ADR-004 cloud-only policy. An official OpenRouter free route requires fresh zero-price catalog evidence, hard zero-price provider caps, bounded requests and a verified-zero response. Paid and unknown-price routes fail closed; manual editing and artwork upload remain available. Existing GEO/SEO is preserved.',
        evidence:
            'The account connection doctor reports P520 missing its current account grant; P720 is intentionally not a dependency. The owner configured a private staging-only cloud key; the fe4045 staging execution verified a complete zero-cost unsaved draft. Production AI configuration remains unchanged.',
    },
    {
        id: 'owner-product-content-artwork-studio',
        title: 'Owner product content and artwork studio',
        state: 'active',
        detail: 'PR #612 extends the guarded product manager with full descriptions, features, FAQs, photo and banner upload, editable generation prompts, explicit unsaved local AI drafts and an Add Product deep link. Existing Main Platform PublicSeo, canonical URLs, sitemap and llms.txt consume the reviewed public catalog; no legacy SEO engine or paid AI fallback is imported.',
        evidence:
            'Acceptance tests first failed for the missing draft/media routes and content persistence. The implementation passed the full PostgreSQL 18 feature suite. Exact-head quality checks, schema-aware staging deployment, local-engine configuration and real owner acceptance remain required. Configured local engines are never presented as verified live connections.',
    },
    {
        id: 'owner-expanded-dashboard-visual-lock',
        title: 'Locked theme for expanded dashboard controls',
        state: 'active',
        detail: 'The actual owner dashboard now scopes its advanced workspace cards and commercial-order surfaces to the locked Command OS palette, borders and compact cards. Hero, Kristi artwork, payment confirmation and license authorization are preserved.',
        evidence:
            'Responsive browser QA now renders the real Operator page rather than only its upper Command OS component. Before the styling fix, expanded-card checks failed at all six widths while other application gates passed. PR #694 introduces a source-only route-name-derived split between the locked /super-admin dashboard and the /operator task-first Command Center, with synthetic browser fixtures and route coverage being repaired. Exact-head CI, deployment and private owner acceptance remain required.',
    },
    {
        id: 'owner-locked-shell-account-developer-brand-contrast',
        title: 'Locked owner shell across account and developer pages',
        state: 'active',
        detail: 'Shared AppLayout selects the locked owner shell only when the server-provided PlatformOwnerAccess result is enabled. Account and developer pages keep their existing forms and authorization. Owner theme tokens are scoped independently of customer appearance. The original KMJ emblem receives a light contrast backplate in a versioned browser favicon without changing its geometry.',
        evidence:
            'Source regression checks cover owner-only layout selection, scoped dark tokens and versioned contrast favicon. Exact-head CI and fresh private owner visual acceptance are required before deployment.',
    },
    {
        id: 'owner-shared-device-controls-workspace',
        title: 'Shared owner workspace and CodeBridge device controls',
        state: 'active',
        detail: 'PR #577 integrates the existing device control center into the guarded owner CodeBridge page and applies the compact locked Command OS presentation to owner modules. Registered device metadata is limited to organizations the owner manages. Active-license checks, password-confirmed disconnect and pending-only project assignment remain authoritative. PR #672 makes GitHub repository metadata optional so local-only project requests can be saved through Main Platform; device grants and filesystem access still require separately approved local setup. This is a source candidate, not a deployed feature. Empty organizations never auto-provision a license, and registration never implies an online agent. Screenshot follow-up routes reconnect actions by the registered device OS: Windows connector, Linux/VPS setup or explicit platform choice. Recovery guidance targets the listed machine and registration ID clues distinguish same-name devices; no grants or connectivity states are changed. PR #768 separates pending VIOSO project requests from registered Calibration device cards, labels requests as NOT connected, removes misleading generic Windows downloads and rejects assigning a historically paired project to a different registered device. All changes are source-only; no real credential, account grant, owner pairing, production release or agent heartbeat has been changed. A new enrollment limiter candidate scopes 10/minute to the validated device ID plus remote IP, while retaining an independent 120/minute IP-wide ceiling and an invalid-ID shared bucket. Readiness and redemption polling additionally use distinct, bounded route-specific throttle buckets, preserving the new-device limiter. This may reduce false 429s for separate P520 projects behind one IP; HTTP origin and Nginx/Laravel proxy evidence must still establish the cause of any production 429. Exact-head CI and runtime deployment remain separate.',
        evidence:
            'HTTP regressions cover tenant exclusion, credential omission, empty-state non-provisioning and expired-license controls. The PostgreSQL release gate passed after implementation. Responsive QA is being expanded to the actual CodeBridge component at six widths with sandboxed Chromium. PR #768 adds Node negative tests for separate pending project cards and PHP regression for cross-device project scope; new CodeBridgeEnrollmentRateLimitTest checks 11 distinct device IDs behind one IP, denial on the eleventh identical-device request and strict invalid-ID throttling. Source checks and protected live runtime acceptance must independently pass. Final exact-head CI, fresh candidate owner review and production deployment remain pending.',
    },
    {
        id: 'p0-owner-default-dashboard-command-os-route',
        title: 'Owner default dashboard to protected Enterprise Command OS',
        state: 'active',
        detail: 'PR #570 changes only the default authenticated /dashboard response for users verified by PlatformOwnerAccess to redirect to the existing named /super-admin Command OS. Customer users and owner-flag accounts without a valid passkey still receive the customer dashboard. The destination retains password confirmation, server-side owner policy, real catalog data and locked styling. This is source integration, not an approved or deployed production change.',
        evidence:
            'PR #570 includes scoped dashboard routing, owner/customer/no-passkey regression assertions and a staging smoke that validates the exact owner redirect then directly exercises the protected /super-admin Inertia surface. Exact-head CI, real authenticated owner visual QA, immutable candidate rebuild, protected release approval and post-cutover verification remain pending.',
    },
    {
        id: 'codebridge-first-party-windows-dashboard-connection',
        title: 'CodeBridge first-party Windows one-click dashboard connector',
        state: 'active',
        detail: 'Candidate Main Platform CodeBridge Dashboard now provides a KMJ-hosted Windows connector download and device-specific reconnect guidance, replacing GitHub website onboarding links. The downloaded CMD pins SHA-256 of a first-party PowerShell bootstrap; its runtime source is pinned to an exact previously green CodeBridge commit, owner folders are preserved and new grants still require browser approval. Local Windows execution, active gateway heartbeat, production rollout and full customer browser acceptance are not yet verified.',
        evidence:
            'Candidate PR #539 adds Windows download routes and SHA verification, a pinned script that validates Git/Node24 and source HEAD, first-party dashboard connect/reconnect buttons, PHP regression tests and dashboard truth checks. Exact-head Main Platform CI and verified production deploy remain release gates; neither registered devices nor first-party download imply the agent is online.',
    },
    {
        id: 'unverified-customer-hygiene-readonly-audit',
        title: 'Pre-release customer database hygiene and IST/UTC operations',
        state: 'active',
        detail: 'An additive, read-only Laravel command inventories non-owner unverified accounts by age and selected linked sessions/passkeys/OAuth records without exposing PII or modifying database state. KMJ-elite system clock is verified Asia/Kolkata with active NTP, while persistent token/payment timestamps deliberately remain UTC. A stopped Windows Time service and guarded Main Platform production release-pointer drift are unresolved.',
        evidence:
            'PR #538 adds kmj:users:audit-unverified and no-write regression coverage. Production DB counts, restorable backup verification, licensing/customer identity reconciliation, actual cleanup, exact-head CI and deployment are not yet verified.',
    },
    {
        id: 'codebridge-public-agent-origin-separation',
        title: 'CodeBridge Home Office pairing gateway repair',
        state: 'active',
        detail: 'Main Platform source now separates the private MCP upstream and public HTTPS agent origin (PR #537), blocks unsafe approval if the public origin is invalid (PR #547), and guides existing-device recovery without silently revoking credentials (PR #548). After a Home Office pairing request started on 24 October, the actual old live release rejected redemption with CODEBRIDGE_GATEWAY_UNAVAILABLE; the owner PC remains gateway offline. A read-only operator origin doctor in PR #549 checks public origin and anonymous 401. PR #560 adds the missing effective enrollment API feature-gate check after the 25 October Home Office pairing reached ENROLLMENT_UNAVAILABLE before a browser code. The 25 October Home Office owner pairing again failed with CODEBRIDGE_GATEWAY_UNAVAILABLE, and CodeBridge reports a device grant but GATEWAY_REGISTRATION_MISSING rather than an online agent. This candidate adds a credential-free protocol-v2 pairing-configuration readiness GET for compatible Windows installers; it is not a deployed public route or proof that a device can redeem its grant. The protected release approval remains mismatched and production activation has not occurred. The latest P0 source patch makes enrollment approval and credential redemption reuse the strict first-party HTTPS APP_URL readiness check; mismatched external/credential-bearing origins fail before credential issuance, and transient configuration drift cannot consume an approved verifier-bound grant. This is source-only; owner pairing and live rollout remain unverified.',
        evidence:
            'Live production pointer still reported platform-8070dad72c55 (old source SHA 8070dad...) with expected guard pointer platform-54142f844c0b and readyToActivate=false. The old deployed code uses services.codebridge_gateway.url for agent redemption, while merged source uses agent_public_url. The Windows enrollment logged PUBLIC_AGENT_AUTH_CHALLENGE=PASS, ENROLLMENT_STAGE=REQUEST_CREATED, then CODEBRIDGE_GATEWAY_UNAVAILABLE; no local persisted credential or authenticated Home Office heartbeat is verified. Source PR #549 adds isolated fake-HTTP doctor regression; draft PR #560 checks CODEBRIDGE_LICENSE_API_ENABLED in effective config and adds fail-closed tests. The 25 October later Windows pairing received an official browser approval URL but redemption failed CODEBRIDGE_GATEWAY_UNAVAILABLE and left GATEWAY_REGISTRATION_MISSING; no private config or authenticated heartbeat is verified. The latest source candidate adds an expiry-only owner-approved repair to the device credential replacement transaction; an old grant with a still-valid credential is never overwritten and no real P720 re-pair or production rollout has occurred. This branch adds CodeBridgeEnrollmentReadinessTest and a no-secret GET readiness endpoint, intentionally guarded by codebridge.enabled and canonical HTTPS public-agent origin. Follow-on draft PR #569 adds a tenant-scoped approved-unredeemed pairing state to the customer device dashboard, distinguishing a stranded server grant from actual device redemption and explaining password-confirmed single-device recovery. The new UI is not deployed and makes no online-connection claim. Its own CI, guarded rollout, password-confirmed reconciliation of only the orphan device and one fresh owner pairing remain pending.',
    },
    {
        id: 'omnidesk-production-licensing-boundary',
        title: 'OmniDesk production licensing boundary',
        state: 'active',
        detail: 'Current main hardens Ed25519 verification-key discovery for OmniDesk, enforces signing-key validity windows, verifies first-activation and domain-separated KMJ-OMNIDESK-RENEW-v1 device proofs across Rust/PHP, keeps the CloudOS signer from issuing OmniDesk leases, and persists durable tenant/entitlement/device/install activation binding with atomic JTI/sequence/server-nonce replay state. The OmniDesk-specific canonical payload issuer stays behind an external signer interface so a KMS/HSM implementation can plug in without exposing private key material. This branch adds a fail-closed private API boundary for tenant-scoped activation status, current-entitlement reads and audited deactivation behind a product-specific OmniDeskApiAuthorizer interface; cross-tenant activation lookups do not disclose the binding and an unbound production authorizer returns SERVER_UNAVAILABLE. Activation issuance/renewal adapters, production auth binding, KMS/HSM signing, live cross-service entitlement acceptance and protected deployment remain release gates.',
        evidence:
            'Main includes public key discovery, cross-language activation/renewal proof vectors, canonical entitlement issuance, durable activation binding and one-time renewal-nonce replay protection. This branch adds API-middleware routes, tenant/IDOR tests, manager-only audited deactivation and deterministic fail-closed validation while deliberately leaving the production authorizer interface unbound. No production private key, purchase enablement, activation/renewal signer endpoint or protected deployment is claimed.',
    },
    {
        id: 'truthful-premium-product-imagery-p0',
        title: 'Product-identity-accurate media and responsive portfolio',
        state: 'active',
        detail: 'PRs #500 and #502 merged product image identity checks, removed unrelated hard-coded artwork aliases, added branded fallbacks and corrected category overlays across responsive layouts. Actual physical product image fidelity still needs authoritative artwork and owner visual acceptance.',
        evidence:
            'PR #500 and #502 each merged following 5/5 exact-head CI workflows including browser UI checks. No new physical product screenshots were approved or published; protected production release and live browser QA remain outstanding.',
    },
    {
        id: 'customer-context-progressive-registration',
        title: 'International customer registration contact and business context',
        state: 'active',
        detail: 'PR #499 merged an additive private customer profile schema and transaction-safe Fortify registration for account type, country, phone, conditional business organization and optional interest. PR #501 merged an owner-only searchable customer directory. Production mail delivery, backup, guarded migration and live onboarding remain unverified.',
        evidence:
            'PR #499 and #501 merged after 7/7 exact-head workflows each, covering isolated PostgreSQL and protected owner HTTP checks. No owner access is granted to customers; deployment, inbox verification and real authenticated production browser QA still require separate evidence.',
    },
    {
        id: 'legacy-desktop-commander-public-retirement',
        title: 'Retire Desktop Commander public catalog surface',
        state: 'active',
        detail: 'KMJ Desktop Commander is being retired from public landing, product details, sitemap and AI discovery, while existing product IDs, issued entitlements, historical orders and compatibility endpoints remain intact. Merged source exclusion, not proof that live public discovery has been removed.',
        evidence:
            'PR #497 merged following exact-head isolated CI; public listing, sitemap and detail exclusion are code-verified. A new protected production deployment and live anonymous QA are still required before declaring the old listing gone from kmjtechno.com.',
    },
    {
        id: 'registration-abuse-protection-p0',
        title: 'Public account registration abuse protection',
        state: 'active',
        detail: 'A code-reviewed candidate applies independent hashed-IP quotas of 6 POST /register attempts per minute and 30 per hour, with 429, route-scope and hourly-negative tests. This is not deployed or proof that any existing account is fraudulent.',
        evidence:
            'Registration throttle integration is under exact-head review; owner-approved deployment, abuse-metric review and customer-safe rate policy acceptance remain pending.',
    },
    {
        id: 'registration-email-delivery-p0',
        title: 'Registration email verification and password reset delivery',
        state: 'active',
        detail: 'Fail-closed public registration, verification resend and password-reset guards are implemented. The existing Brevo free SMTP provider accepted a real owner-authorized test on 21 October 2026, and the owner Gmail inbox received it with SPF, DKIM (aligned kmjtechno.com) and DMARC PASS. Candidate PR #519 adds official-logo HTML and plaintext designs wired to Laravel signed verification/reset notifications. Branded-template inbox rendering, Laravel production credentials, customer end-to-end flow and release promotion remain gated.',
        evidence:
            'SMTP auth PASS and Brevo acceptance PASS from KMJ-elite in October, with owner Gmail SPF/DKIM/DMARC PASS. On 11 November 2026 a new direct Postfix test delivered to owner Gmail with SPF/DKIM/DMARC all PASS and aligned sender; a Main Platform sendmail test arrived with aligned DKIM and a Brevo return-path. Webyne reported PTR fixed for 150.242.200.81. PR #857 makes mail-doctor readiness one consistent snapshot, source-only pending CI. Live Laravel mailer, customer verification link delivery, Brevo new-IP authorization and protected production release remain unverified; older direct-SMTP 550 rejection must not be treated as current after IP/PTR changes.',
    },
    {
        id: 'codebridge-device-project-assignments',
        title: 'CodeBridge device project assignment requests',
        state: 'active',
        detail: 'Tenant-scoped Assign Project forms, durable pending local-setup requests, idempotence, and authorization checks are implemented for registered devices. Requests do not grant a new local root or claim online connectivity; operator-approved agent enrollment, server-side project grants, authenticated live browser acceptance and production deployment remain required.',
        evidence:
            'Candidate PR #456 adds a pending-only migration, customer dashboard UI, tenant-bound request endpoint and feature tests. Exact-head CI, production approval and real agent installation are still release gates; never treat a saved request as executable CodeBridge access.',
    },
];
