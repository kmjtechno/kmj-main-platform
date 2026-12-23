export type DeliveryState = 'verified' | 'active' | 'blocked' | 'queued';

export type DeliveryMilestone = {
    id: string;
    title: string;
    state: DeliveryState;
    detail: string;
    evidence?: string;
};

export const deliveryMilestones: DeliveryMilestone[] = [
    {
        id: 'modelfabric-usage-guidance-20261223',
        title: 'ModelFabric usage forecasts and provider overview',
        state: 'active',
        detail: 'Routing considers five-minute bursts and estimated token demand. The overview separates chat and private coding, owner caps and observed provider balances.',
        evidence: 'ModelFabricLimitsTest and isolated responsive checks',
    },
    {
        id: 'modelfabric-openrouter-cooldown-20261223',
        title: 'ModelFabric free coding route recovery',
        state: 'active',
        detail: 'New coding tickets prefer eligible routes without a recent 429. Provider cooldowns accept GMT retry dates and retain the later deadline when failures arrive out of order. Live generation is pending.',
        evidence: 'PR #1709 and OpenRouterThrottleTest',
    },
    {
        id: 'mail-jmap-throttle-20261222',
        title: 'KMJ Mailbox: native JMAP inbox focus and throttle fix',
        state: 'active',
        detail: 'Raises owner JMAP throttle to 30/min, surfaces 429 feedback, formats IST DDMMYYYY timestamps, and hides legacy External Inbox.',
        evidence: 'PR #1703',
    },
    {
        id: 'mail-jmap-throttle-and-ist-timestamps-20261222',
        title: 'KMJ Mailbox: native JMAP inbox focus, throttle tuning, 429 feedback, and IST timestamps',
        state: 'active',
        detail: 'Raises owner JMAP inbox and mail-engine connection check throttle from 4/min to 30/min, surfaces clear HTTP 429 rate-limit feedback, formats native JMAP timestamps in DDMMYYYY HH:mm:ss IST, and hides the legacy External Inbox panel when the native JMAP owner inbox is enabled.',
        evidence:
            'PR #1703: apps/platform/routes/workforce-mail.php, apps/platform/resources/js/components/jmap-owner-inbox.tsx, and apps/platform/resources/js/pages/mail-center.tsx.',
    },
    {
        id: 'omnidesk-desktop-link-proof-20261222',
        title: 'OmniDesk consent and proof-bound desktop link',
        state: 'active',
        detail: 'Source adds explicit browser consent, PKCE S256, hashed short-lived single-use grants and original device proof before atomic signed lease issuance. Desktop link stays disabled by default.',
        evidence:
            'OmniDeskPrivateApiTest adds consent, PKCE, revoked access, invalid proof and replay cases. Exact CI, client compatibility, secure renewal, independent review and production acceptance pending.',
    },
    {
        id: 'omnidesk-owner-kslp-onboarding-20261222',
        title: 'OmniDesk governed owner licensing and onboarding',
        state: 'active',
        detail: 'Source candidate fixes required policy code and permits password-confirmed owner issuance only for an eligible organization with an existing unambiguous entitlement. No automatic paid grant or native authentication bypass.',
        evidence:
            'PR #1693: KslpManagedSigningKeysTest covers onboarding idempotency and DB-backed activation/renewal from owner issue. Exact-head CI, independent review, native desktop authentication and guarded live acceptance pending.',
    },
    {
        id: 'sales-enquiries-20261220',
        title: 'Project enquiries and owner sales desk',
        state: 'active',
        detail: 'Sales intake is live. Command OS navigation, private estimate editing and stale update warnings are in review.',
        evidence: 'PR #1689 and SalesEnquiryTest',
    },
    {
        id: 'catalog-discovery-20261220',
        title: 'Product discovery and buyer guidance',
        state: 'active',
        detail: 'Product discovery is live. Project guides, product-specific design previews and buyer questions are in review.',
        evidence: 'PRs #1536 and #1689, ProductDiscoveryContentTest',
    },
    {
        id: 'w3-20261220',
        title: 'Wave 3 ELITE Policy & Mail Reason',
        state: 'active',
        detail: 'Tenant ELITE policy and safe mail transport reason services.',
        evidence: '#1498',
    },
    {
        id: 'w2-20261220',
        title: 'Wave 2 Phase 4',
        state: 'active',
        detail: 'ModelFabric + Kristi kernel.',
        evidence: '#1489-#1492',
    },
    {
        id: 'feat/groq-native-admission-adapter-20261220',
        title: 'groq-native-admission-adapter',
        state: 'active',
        detail: 'Phase 4 backend and unit tests.',
        evidence: 'feat/groq-native-admission-adapter-20261220',
    },
    {
        id: 'kristi-mobile-control-api-20261220',
        title: 'Kristi Mobile Control API',
        state: 'active',
        detail: 'Owner-gated Kristi mobile bootstrap and policy evaluate API.',
        evidence: 'PR #1464 KristiMobileControlController + test.',
    },
    {
        id: 'kristi-phase4-policy-gate-20261220',
        title: 'Kristi Phase 4 policy gate and capability registry',
        state: 'active',
        detail: 'ADR-005/ADR-009 risk tier policy gate, capability allowlist and unit tests.',
        evidence: 'PR #1462 Services/Kristi + KristiPolicyGateTest.',
    },
    {
        id: 'codebridge-product-policy-binding-20261215',
        title: 'CodeBridge: bind enrollment and renewal to product policy',
        state: 'active',
        detail: 'SOURCE ONLY: active plans must belong to the licensing-enabled CodeBridge product; the internal owner plan requires its canonical product and internal pricing model. Existing active legacy non-owner policy remains supported.',
        evidence:
            'Product identity, disabled licensing and owner policy negative regressions added. Exact CI, independent review, existing broker read privileges and signed staging renewal remain required before deployment.',
    },
    {
        id: 'published-pricebook-validation-20261215',
        title: 'Commerce: validate shared published plan snapshots',
        state: 'active',
        detail: 'SOURCE ONLY: malformed offers, duplicate plan names, invalid prices and quantities, and mixed quote and fixed-price plans fail closed. Request replay, quote approval and payment confirmation require unique tenant-bound evidence; ambiguous or missing request evidence is rejected. CodeBridge hosted seat allocation rejects refund evidence and bounds assignment expiry by the order entitlement. Approved list prices and checkout-disabled policy remain unchanged.',
        evidence:
            'PR #1453 adds shared pricing, corrupted request, quote and acceptance ledger regressions, and CodeBridge seat refund and term-bound regressions. Exact-head CI, independent review and commercial acceptance remain required. No payment, license issuance or production activation is claimed.',
    },
    {
        id: 'kslp-db-managed-signing-keys-20261218',
        title: 'KSLP: owner-managed DB-backed Ed25519 signing keys & one-click product setup',
        state: 'active',
        detail: 'SOURCE ONLY: super-admin Licensing Hub (/operator/kslp) can generate, publish, and rotate encrypted Ed25519 signing keys per product in PostgreSQL (never returning private keys or requiring .env overrides) and enable product licensing with default plan rows. Public GET /api/v1/licensing/keys serves active and retiring public keys scoped to the requested product.',
        evidence:
            'Main Platform PR #1460 adds the encrypted_private_key column, kslp_product_plans table, DatabaseProductSigner fallback, owner-gated routes with recent password confirmation, Signing Keys UI panel, and PostgreSQL feature tests. Exact-head CI, independent review, and protected deployment remain required.',
    },
    {
        id: 'codebridge-owner-signed-capability-contract-20261216',
        title: 'CodeBridge: verified-owner twelve-feature signed capability contract',
        state: 'active',
        detail: 'SOURCE ONLY: the internal non-billable Owner Plan records seven P0 and five P1 requirements in its protected owner dashboard. Only independently authenticated owner-bound device renewal may carry all twelve canonical capability IDs in an optional signed claim, with the existing sixteen-slot compatibility ceiling and per-device read/write/execute permissions unchanged. This metadata does not start workers, expand a one-slot running agent, grant privileged PowerShell, cloud coding, desktop foreground or camera access.',
        evidence:
            'Main Platform PR #1458 and paired CodeBridge agent PR #1688 add exact signed issuer/verifier manifests, strict owner-only binding and negative tests. Dependency audit fixes the existing phpdotenv v5.7.0 advisory with the pinned v5.8.1 release without bypass. Independent exact-head CI, authorized reviewer, signed deployment/renewal, four simultaneous real jobs and device/hardware receipts remain required. Calibration Studio offline Python regression 54 tests plus 49 subtests and CTest 3/3 passed without touching owner files or hardware.',
    },
    {
        id: 'mail-locked-globe-directory-parity-20261214',
        title: 'KMJ Mail: locked globe identity and truthful team metric',
        state: 'active',
        detail: 'SOURCE ONLY: restore the owner-approved K motif inside the red dotted globe without changing the real KMJ logo. Team recipients metric explicitly identifies the authorized limited directory entries, not an invented organization-wide population. Existing data, AI consent, mailbox access, and public delivery gates are unchanged.',
        evidence:
            'Static and synthetic browser regressions added. Exact-head CI, independent review, owner visual comparison and protected deployment remain required. No fictional quota, mail count, provider connection or rendered AI content.',
    },
    {
        id: 'mail-native-starred-query-20261214',
        title: 'KMJ Mail: authenticated native Starred readback',
        state: 'active',
        detail: 'SOURCE ONLY: existing Starred folder uses the fixed JMAP $flagged query across the authenticated personal account. Server-only message selection, live flagged keyword and nonempty mailbox membership are revalidated on plain-text preview; unflagged results fail closed. No native star mutations, external send, HTML or attachment fetch.',
        evidence:
            'Dependent source branch adds allowlist, query, same-account preview and negative unit/browser coverage. Independent review, exact-head combined CI and live authenticated host readback are required.',
    },
    {
        id: 'mail-native-plain-preview-20261214',
        title: 'KMJ Mail: bounded native message preview',
        state: 'active',
        detail: 'SOURCE ONLY: owner-confirmed preview re-queries the current authenticated folder and verifies the selected page index, exact message identity and current membership. Only bounded plain text is returned; HTML, attachments, provider credentials and native writes are excluded.',
        evidence:
            'Unit and endpoint regressions cover foreign accounts, moved messages, stale selection and safe text projection. The existing reading pane now renders explicit native previews as text; synthetic browser coverage checks remote markup remains inert. Exact-head CI, review and real native acceptance remain required.',
    },
    {
        id: 'mail-native-folder-readback-20261214',
        title: 'KMJ Mail: account-bound native folder readback',
        state: 'active',
        detail: 'SOURCE ONLY: existing confirmed owner mailbox navigation requests allowlisted folder roles, resolved from the authenticated JMAP account. Explicit loading, request cancellation, folder response binding and read-only summaries preserve separate legacy records. No native writes or automatic mail delivery.',
        evidence:
            'PR #1448 adds role and account isolation regressions and synthetic browser Inbox/Sent checks. Actual native folder availability, custom archive, message bodies, exact-head CI, independent review and protected staging remain required.',
    },
    {
        id: 'modelfabric-native-account-headroom-20261212',
        title: 'ModelFabric: preemptive native coding account quota headroom',
        state: 'active',
        detail: 'SOURCE ONLY: rank independently admitted connections by fresh account quota, prefer an alternative at 80 percent use and stop issuing new native tickets when the final 5 percent remains. Shared model quotas are not independent budgets. Existing hourly, daily and monthly owner caps, exact source binding and zero-price privacy gates remain mandatory.',
        evidence:
            'Regression covers final quota reserve and selection of an eligible connection with more headroom before binding the request ticket. Exact-head CI, independent review and live eligible route proof remain required. No new account, paid inference, private-source transfer or production activation is claimed.',
    },
    {
        id: 'modelfabric-native-zdr-preflight-20261212',
        title: 'ModelFabric: fresh zero-retention native admission',
        state: 'active',
        detail: 'SOURCE ONLY: native OpenRouter preflight requests a zero-price and ZDR-filtered catalog before ticket issuance or structured dispatch. Exact pricing, quota, owner consent and independent dispatch restrictions remain mandatory.',
        evidence:
            'PR #1445 adds a regression denying a free model absent from the ZDR-filtered catalog. Owner read-only diagnostics found ten zero-price discovered models but no matching free ZDR endpoints. Fresh exact-head CI and independent review remain required; no live coding, provider inference or production activation is claimed.',
    },
    {
        id: 'modelfabric-exact-openrouter-evidence-20261212',
        title: 'ModelFabric: exact OpenRouter secure coding evidence',
        state: 'active',
        detail: 'SOURCE ONLY: individually attest discovered OpenRouter :free models through the owner UI. Paid models, aliases, credits and wildcard or bulk approvals remain blocked. Real account pricing, quota, no-training evidence and source consent remain independent gates.',
        evidence:
            'PR #1443 adds positive and negative route-planning regression coverage, preserves exact provider origin checks, and updates CommonMark to a security-fixed patch release. CI, independent review, protected staging and signed production rollout remain required; no live inference or billing verification is claimed.',
    },
    {
        id: 'cloudos-paid-evidence-sequence-20261209',
        title: 'Commerce: exact ordered paid-term ledger evidence',
        state: 'active',
        detail: 'SOURCE ONLY: qualification requires exactly four correctly ordered, same-organization request, quote, acceptance and confirmation events; extra, foreign or cancellation evidence fails closed.',
        evidence:
            'Consolidated PR #1440 adds sequence tampering regression coverage and corrects the missing-evidence test membership fixture and frontend formatting findings. Actual term issuance, provider settlement and native activation remain gated.',
    },
    {
        id: 'canonical-purchase-fulfillment-policy-20261209',
        title: 'Commerce: consistent canonical purchase and fulfillment policy',
        state: 'active',
        detail: 'SOURCE ONLY: new purchase requests and the Purchase Center use the same canonical product capability and owner licensing controls as fulfillment. Existing exact order replay and owner-managed noncanonical products remain supported. Read-only owner readiness distinguishes active policy counts from eligible capabilities.',
        evidence:
            'Consolidated PR #1440 adds wrong-policy, disabled-licensing, exact replay and owner readiness regression coverage. No price change, checkout enablement, payment or signed issuance. Combined CI and owner review remain required.',
    },
    {
        id: 'cloudos-canonical-plan-signer-binding-20261209',
        title: 'KSLP: bind CloudOS signed lease features to canonical product plans',
        state: 'active',
        detail: 'SOURCE ONLY: resolve CloudOS plan features through the active canonical CloudOS product, reject unknown plans and delegated issuer references. A foreign or inactive product cannot supply features for a CloudOS signed lease.',
        evidence:
            'Consolidated PR #1440 adds negative signer-call regression coverage and canonicalizes synthetic fixtures. Existing owner issuance and wire format are unchanged; exact-head CI, order-linked paid fulfillment and native client acceptance remain required.',
    },
    {
        id: 'cloudos-paid-term-owner-review-20261209',
        title: 'CloudOS: owner-only accepted-order paid term review',
        state: 'active',
        detail: 'SOURCE ONLY: existing protected quote workspace shows a read-only calendar illustration anchored to recorded payment confirmation. Unsupported product, invalid evidence or refund suppresses the illustration. Published term orders remain blocked from legacy permanent grants.',
        evidence:
            'Consolidated PR #1440 adds a linked owner review surface, IST display, tenant authorization and negative refund tests. Actual term commencement, transactional issuance, renewal and native acceptance remain unverified; no access or license is issued.',
    },
    {
        id: 'manual-revenue-refund-reconciliation-20261209',
        title: 'Commerce: consistent recorded manual gross, refunds and net evidence',
        state: 'active',
        detail: 'SOURCE ONLY: aggregate manual confirmed INR orders at order grain, exclude gateway sandbox and other currencies, distinguish recorded refunds and net before fees from settlement. Inconsistent historical refund rows suppress net and prevent refund recording, replay, access revocation and fulfillment; the dashboard exposes a dedicated review-required state. No live charging, payout or entitlement issuance.',
        evidence:
            'Consolidated revenue operations branch includes Laravel regressions for multiple refunds, sandbox/currency exclusion and corrupted ledger fail-closed behavior across recording, fulfillment, sandbox handoff and revocation. Exact-head CI, owner review and real accounting reconciliation remain required.',
    },
    {
        id: 'omnidesk-protected-lease-m9-20261208',
        title: 'OmniDesk M9: guarded, product-scoped signed activation and renewal',
        state: 'active',
        detail: 'SOURCE ONLY, DEFAULT DENY: the consolidated revenue candidate ports the transactional OmniDesk activation and one-time lease renewal service from PR #1425. The client-facing API still returns ISSUANCE_NOT_CONFIGURED until verified tenant authorization and a separately owner-provisioned protected Ed25519 signer are present. The signing key must be OmniDesk scoped, active and time-bounded.',
        evidence:
            'Seven exact source and test blobs from reviewed #1425, with unchanged base files independently matched against current main, are integrated alongside the refund replay correction in #1437. Combined exact-head CI and fresh review, independent DB lock and seat policy review, protected signer provisioning, PHP-to-Rust vector, two physical Windows peers, staging and Elite-only release remain required. No production issuance or new release is claimed.',
    },
    {
        id: 'refund-record-replay-integrity-20261209',
        title: 'Commerce: bind refund replay to the original recorded evidence',
        state: 'active',
        detail: 'SOURCE ONLY: refund recording rejects altered reason, provider reference or actor on request-key reuse, and duplicate non-null external refund references for the same order under its existing transaction lock. Exact retries remain idempotent. No provider refund, settlement or entitlement change.',
        evidence:
            'PR #1437 adds two feature regressions. Previous source head passed nine checks including Laravel and PostgreSQL; the delivery-progress gate required this milestone. Fresh exact-head CI and owner review are required. Cross-order reference identity and atomic paid fulfillment remain unverified.',
    },
    {
        id: 'kmj-native-mail-platform-handoff-20261209',
        title: 'KMJ Mail: default-off native SMTP with owner and receipt-gated handoff',
        state: 'active',
        detail: 'SOURCE ONLY: the Main Platform has a separate owner-gated KMJ native SMTPS transport for mail.kmjtechno.com:465. Both registration and owner/staff external mail require explicit activation and independent recipient-delivery evidence. Existing Postfix and Brevo profiles remain isolated; old queued submissions are never rerouted automatically. Native public listeners are NOT active.',
        evidence:
            'PR #1441 consolidates exact owner and registration native SMTPS readiness through a single shared server-side profile, refusing fallback wrappers and TLS/host overrides. The first exact-head CI run is BLOCKED by pre-existing Laravel 13.44.1 Composer security advisories (patched >=13.45.0) and missing delivery-progress evidence; this milestone addresses the latter only. Fresh CI, independently reviewed Composer lock update, independent approval, Elite native TLS, external recipient receipts and guarded Platform release remain required. Existing public mail services and DNS remain untouched.',
    },
    {
        id: 'cloudos-paid-order-evidence-20261208',
        title: 'CloudOS licensing: qualify exact paid order terms',
        state: 'active',
        detail: 'SOURCE ONLY: read-only qualification checks organization, product capability, manual payment evidence, exact approved and accepted quote, confirmation ledger, refund absence and proposed term start. No license or entitlement is issued.',
        evidence:
            'PR #1431 prior head 94764f37 passed Laravel and PostgreSQL checks; foundation requires this delivery milestone. Fresh exact-head CI, independent review, transactional issuance and authenticated native acceptance remain required.',
    },
    {
        id: 'integrated-quote-consent-payment-20261208',
        title: 'Commerce: enforce exact customer consent before payment confirmation',
        state: 'active',
        detail: 'SOURCE ONLY: combined quote acceptance and manual payment confirmation share the immutable ledger. Quoted orders require the requester acceptance matching exact approved totals; historical confirmed retries and unquoted manual orders remain compatible. Owner quote workspace shows acceptance status.',
        evidence:
            'Integrated regression uses actual customer acceptance route and actual domain acceptance for sandbox checkout instead of synthetic ledger insertion. Combined CI, independent review and real provider evidence remain required.',
    },
    {
        id: 'order-scoped-full-refund-revocation-20261208',
        title: 'Licensing: revoke only the fully refunded order entitlement',
        state: 'active',
        detail: 'SOURCE ONLY: explicit revocation requires a full recorded refund in the order currency and exact order-linked entitlement. Other orders and trials remain unchanged; unlinked legacy access requires review. Revocation and audit share a transaction. Fully refunded orders cannot issue new access through the owner fulfillment route.',
        evidence:
            'Regression covers partial refunds, other paid orders, trial preservation, legacy ambiguity and idempotency. UI offers exact linked full-refund action only. CI and owner review pending; no refund money movement or signed offline lease revocation.',
    },
    {
        id: 'canonical-product-entitlement-policy-binding-20261208',
        title: 'Licensing: resolve canonical native capability before fulfillment',
        state: 'active',
        detail: 'SOURCE ONLY: resolve the existing product license profile and matching active policy. Canonical products require active available catalog state and enabled licensing; unsupported canonical paths remain blocked. Legacy owner-managed manual products retain their existing policy selection.',
        evidence:
            'Owner fulfillment and readiness use the same resolver. Published billing-period orders are explicitly blocked from legacy permanent grants pending term-aware support. License handoff requires exact order-linked entitlement. Regressions cover wrong policy, disabled licensing and monthly order. Fresh CI and owner review required; no native activation or new signing authority.',
    },
    {
        id: 'sandbox-production-revenue-isolation-20261208',
        title: 'Commerce: isolate gateway sandbox evidence from production fulfillment',
        state: 'active',
        detail: 'SOURCE ONLY: current manual production fulfillment and recorded revenue exclude provider-linked orders and Razorpay/Cashfree references. Sandbox confirmation history stays intact. Gateway settlement must gain explicit live authority before being counted or used for access.',
        evidence:
            'Owner dashboard labels blocked evidence, excludes it from revenue chart and KPI, and rejects access handoff. Customer confirmation/receipt mail and product outbox ingress also refuse sandbox evidence. Regression authored; fresh CI and owner review required. No existing entitlements are revoked.',
    },
    {
        id: 'webhook-verifier-revision-20261208',
        title: 'Payments: current secret must have its own signed webhook evidence',
        state: 'active',
        detail: 'SOURCE ONLY: record the exact verifier revision when an authenticated webhook arrives. Historical events remain visible but cannot prove readiness after rotation. Duplicate historical events do not refresh the revision. Legacy environment proof uses a keyed digest; no secret is exposed.',
        evidence:
            'Reversible schema migration, receiver and readiness checks, secret rotation regression. Fresh exact CI and staging migration verification required; no settlement or license issuance.',
    },
    {
        id: 'sandbox-capture-reader-20261208',
        title: 'Payments: read-only sandbox capture evidence',
        state: 'active',
        detail: 'SOURCE ONLY: strict sandbox readback matches provider payment and order references, amount, INR currency and captured state. Existing Razorpay checkout/reconciler remains authoritative; this reader grants no payment confirmation, settlement or access.',
        evidence:
            'Mock provider regression authored. Cashfree refund/dispute checks, integration with existing binding and live evidence remain required. Exact CI and owner review pending.',
    },
    {
        id: 'razorpay-accepted-quote-binding-20261208',
        title: 'Payments: bind existing Razorpay sandbox order to accepted quote',
        state: 'active',
        detail: 'SOURCE ONLY: existing durable Razorpay order reservation checks the immutable INR quote, exact total and requester acceptance before remote creation and again before linking. Legacy unquoted internal sandbox path remains unchanged.',
        evidence:
            'Mock provider regression rejects unaccepted or changed amounts before network I/O. Customer acceptance PR, exact CI, owner review and real sandbox verification remain required.',
    },
    {
        id: 'cloudos-paid-term-contract-20261208',
        title: 'Licensing: bounded CloudOS paid billing term calculation',
        state: 'active',
        detail: 'SOURCE ONLY: calculate a proposed calendar monthly or annual CloudOS term from exact plan and quote facts, clamped month-end in IST. Reject unsupported quantities and periods. No entitlement or license mutation.',
        evidence:
            'Unit regressions cover month-end, leap year, quote mismatch and unsupported terms. Effective start, paid authorization and native signing integration remain gated; CI and owner review required.',
    },
    {
        id: 'published-pricebook-provenance-20261208',
        title: 'Commerce: preserve exact published pricebook provenance',
        state: 'active',
        detail: 'SOURCE ONLY: purchase intent records the published pricebook version and SHA-256 of the exact source bytes alongside the immutable server-computed plan terms. Existing prices and historical order ledgers are unchanged.',
        evidence:
            'Regression covers version and digest capture, legacy retry without invented provenance, and exact replay after purchase control is disabled. Authorized history retains product name; new requests stay blocked. No version change can silently rewrite an existing request. Fresh CI and owner review required.',
    },
    {
        id: 'customer-order-quote-acceptance-20261208',
        title: 'Commerce: customer accepts exact approved quote',
        state: 'active',
        detail: 'SOURCE ONLY: authenticated requester can review the immutable approved INR quote and explicitly accept its exact total. Organization authorization, order state and replay are checked; no charge or activation occurs.',
        evidence:
            'Dedicated customer quote page, order-history link, tenant-scoped endpoints and ledger acceptance regression. Fresh CI, owner review and provider settlement integration remain required.',
    },
    {
        id: 'owner-order-quote-workspace-20261208',
        title: 'Commerce: guided owner quote workflow',
        state: 'active',
        detail: 'SOURCE ONLY: protected order-specific quote page reads the request and approved quote, locks published plan subtotal, lets the owner supply tax and approve final INR total. New published-plan payment confirmation requires an approved quote; legacy manual requests retain their prior workflow.',
        evidence:
            'Order payment controls link to quote workspace; regression rejects unquoted plan payment. Fresh CI, owner review, browser verification and real gateway reconciliation required.',
    },
    {
        id: 'customer-owner-plan-workflow-20261208',
        title: 'Commerce: guided customer plan and owner order readback',
        state: 'active',
        detail: 'SOURCE ONLY: customer may select a published plan, supported billing period and quantity or request a manual quote. Owner commercial orders display the immutable requested plan and pre-GST list subtotal from the request ledger. Neither view confirms a tax invoice, payment or entitlement.',
        evidence:
            'PR #1417 adds customer form, protected owner order projection and source regression on merged server-side plan validation. Fresh exact-head CI, owner review and real browser verification remain required.',
    },
    {
        id: 'server-published-plan-selection-20261208',
        title: 'Commerce: immutable server-priced purchase plan selection',
        state: 'active',
        detail: 'SOURCE ONLY: optional purchase plan, billing period and quantity are validated against the owner-approved pricebook and stored in the request ledger with the INR subtotal before GST. Changing the selection on an existing request key fails closed. This is not a payment quote, tax invoice, capture or license grant.',
        evidence:
            'New service, authenticated purchase route, immutable ledger replay check and regression for client-supplied price tampering and invalid plan or period. Exact-head CI, customer UI and protected staging QA remain required.',
    },
    {
        id: 'owner-purchase-control-enforcement-20261208',
        title: 'Commerce: enforce owner purchase controls on customer requests',
        state: 'active',
        detail: 'SOURCE ONLY: Purchase Center and new order requests require an active, available product with purchase control enabled and an active entitlement policy. A transaction locks the product during order creation. Existing orders and prices are preserved. No live payment is enabled.',
        evidence:
            'Regression covers disabling purchases and retirement after a valid request, preserving existing order history. Exact-head CI, review and staging verification remain required.',
    },
    {
        id: 'owner-approved-immutable-order-quote-20261208',
        title: 'Commerce: immutable owner-approved quote and exact payment total',
        state: 'active',
        detail: 'SOURCE ONLY: protected owner endpoint records an immutable INR subtotal and explicitly supplied tax amount for an existing requested order. Published plan subtotal must match stored request facts. Once approved, confirmation must match quote currency and total. Legacy unquoted orders remain compatible.',
        evidence:
            'Owner authorization, subtotal mismatch, replay, tax mutation, payment amount and currency mismatch regression authored. Exact-head CI, owner quote UI and live provider reconciliation remain required. No real charge or entitlement is created by quote approval.',
    },
    {
        id: 'payment-probe-credential-binding-20261208',
        title: 'Payments: sandbox connection proof follows current credentials',
        state: 'active',
        detail: 'SOURCE ONLY: sandbox order probe evidence is bound to the exact encrypted API key pair used for the provider request. Replaced or revoked keys and legacy unbound proof no longer satisfy current connection readiness. No payment capture, settlement, license or live charging is enabled.',
        evidence:
            'PR #1412 adds credential revision binding and regression coverage for metadata-only saves, rotation and revocation. Exact-head CI and independent review remain required, followed by protected staging and an actual new sandbox probe.',
    },
    {
        id: 'modelfabric-safe-auto-free-admission-20261208',
        title: 'ModelFabric: automatic free-model discovery, route selection and revocation protection',
        state: 'active',
        detail: 'SOURCE ONLY: scheduled authenticated read-only model discovery reapplies current owner-attested narrow free-model family rules and chooses a default/shortlist only among currently admitted zero-price routes. The gateway continues to consider all eligible models, not just five UI fallbacks. Explicit owner revocation, stale/expired evidence, disabled providers, credentials and paid/unknown-price tiers cannot be silently auto-enabled. No OAuth consent, new provider credentials, account billing attestation or private-source permission is invented.',
        evidence:
            'PR candidate adds ModelFabricAutoSelector with selected/default preservation, revoked :free precedence at both planning and dispatch, read-only refresh and one-click connection hooks, provider UX and PostgreSQL tests. Exact-head CI, independent review, owner provider authorization, protected staging and Elite-only signed production release still required. No provider inference or production activation is claimed.',
    },
    {
        id: 'modelfabric-multi-window-quota-20261210',
        title: 'ModelFabric: hourly and monthly preemptive quota switching',
        state: 'active',
        detail: 'SOURCE ONLY: owner-set rolling hourly, UTC daily and UTC monthly attempt caps are checked before dispatch and again under the existing reservation lock. At 80% prefer another eligible route; at 100% skip the exhausted route. Public conversation fallback preserves the original message array; native coding chooses before binding its one-shot ticket. Local caps do not establish provider quota, no-training evidence or zero-charge authority.',
        evidence:
            'PR #1408 adds the migration, quota policy, owner controls and regressions for sticky-session switching, intact context, failed reservations, rollover, owner authorization and old-client compatibility. Full exact-head CI, dependency audit, independent review, approved migration and actual Elite runtime proof remain required.',
    },
    {
        id: 'modelfabric-smartmesh-quota-context-20261208',
        title: 'ModelFabric: safe quota forecasting and context-preserving free-model failover',
        state: 'active',
        detail: 'SOURCE ONLY: the existing verified-free ModelFabric gateway receives an advisory per-model/account quota pressure radar, preemptive preference for already admitted alternate routes, explicit reviewed context-window size checks and a no-replay fence for ambiguous incomplete output. Operator provider cards show provider-observed pressure without claiming account credits. Existing zero-price, consent and bounded reservation gates are unchanged.',
        evidence:
            'PR #1409 adds isolated quota/context services, unit and Laravel integration regressions for unknown quota, owner daily cap, genuine daily header reset, 80% rotation, no context truncation, rejected oversize and incomplete response no-replay. Exact-head CI and independent review remain pending, then protected staging and Elite-only signed production verification; no new provider or worker is connected and no private source sent.',
    },
    {
        id: 'omnidesk-relay-discovery-admin-20261208',
        title: 'OmniDesk managed relay discovery: owner configuration',
        state: 'active',
        detail: 'SOURCE ONLY, DEFAULT OFF: draft PR #1407 adds versioned, anonymous GET /api/v1/omnidesk/settings compatible with the Windows client, persistent owner-gated relay URL/enable/lite settings and Super Admin navigation. Main Platform only publishes reviewed, KMJ-owned WSS endpoints and never handles session signaling, remote inputs, media or peer traffic.',
        evidence:
            'Draft PR #1407 pending exact-head CI, independent owner/security review, PostgreSQL migration rehearsal, protected staging and production promotion. No relay endpoint was enabled, public HTTP verified, physical two-PC WAN session accepted or signed OmniDesk installer released. Existing OmniDesk licensing stays separate and fail-closed.',
    },
    {
        id: 'elite-release-prepare-status-stable-read-20261207',
        title: 'ELITE release prepare: stable owner-visible broker status readback',
        state: 'active',
        detail: 'SOURCE ONLY: the existing owner Ops release prepare status reader rejects linked, multi-link, group/world-writable, special or replaced report files and validates the same bounded inode before and after read. This changes no release intent, approval, protected root broker or deployment authority.',
        evidence:
            'Draft PR #1404 adds file-identity and permissions checks plus HTTP/source regressions for regular status, symlink, hardlink, world-writable report, special FIFO and readback recovery. Exact-head CI and independent review are required. Old Elite LIVE release is unchanged; no staging, offsite restore or signed release is claimed.',
    },
    {
        id: 'login-remember-checkbox-hit-target-20261207',
        title: 'Login: accessible Remember me hit target with preserved locked visual',
        state: 'active',
        detail: 'SOURCE ONLY: the 16px rendered Remember me checkbox remains visually centered while its actual Radix button receives a 24px hit area and retains its label, checked semantics, and keyboard focus order.',
        evidence:
            'Observed anonymous live Chrome semantic QA at desktop/tablet/mobile found one 16px native button on /login while 9/9 routes stayed healthy. Issue #1400 and this candidate regression cover the 16px checkbox found in source. Exact-head CI, authenticated browser verification, independent review and protected production release remain pending; existing live release is unchanged.',
    },
    {
        id: 'elite-release-intent-conflict-feedback-20261207',
        title: 'Elite release control: safe conflict and already-live feedback',
        state: 'active',
        detail: 'SOURCE ONLY: Inertia release intent conflicts return inline reconciliation feedback; non-Inertia HTTP 409 behavior, create-only inbox, owner authorization and root release gates remain unchanged. Already-live state is distinguished from a queued request.',
        evidence:
            'PR #1398 adds duplicate, stale, already-live and prepare conflict regressions. Exact-head CI, independent review and separately protected deployment of this fix remain required. The existing production release 3a4b96c3ed01 was independently observed live; this change is not deployed.',
    },
    {
        id: 'mail-legacy-source-snapshot-20261207',
        title: 'KMJ Mail: exact owner-scoped legacy migration snapshot',
        state: 'active',
        detail: 'SOURCE ONLY: a bounded local snapshot captures encrypted originals with verified MIME digest, publication links and native owner copies in PostgreSQL repeatable-read read-only isolation. Other users are represented only by aggregate counts.',
        evidence:
            'PR #1391 test-first regression for exact MIME, wrong owner, corrupt bytes and cross-owner projection. Reviewed root-local export driver, exact CI, immutable backup, exclusive migration lease and actual native import remain required. No live mail export or public cutover is claimed.',
    },
    {
        id: 'modelfabric-native-device-one-shot-pilot-20261206',
        title: 'ModelFabric: exact owner-reviewed native device pilot',
        state: 'active',
        detail: 'SOURCE ONLY: one default-off device dispatch route accepts only the exact reviewed request bytes bound to the tenant, device, project and approved revision. A durable consent fence denies duplicate dispatch, and the provider adapter revalidates current consent after native quota and price preflight.',
        evidence:
            'Regression covers an exact synthetic payload, changed body, disabled pilot, wrong credential, repeated dispatch after credential renewal, provider quota uncertainty and revocation during provider recheck. Fresh CI, independent review, signed client integration and authorized runtime proof remain required; no live source transfer or billing proof is claimed.',
    },
    {
        id: 'modelfabric-scoped-device-credential-20261206',
        title: 'ModelFabric: device-bound short-lived credential provisioning',
        state: 'active',
        detail: 'SOURCE ONLY: an internal default-off issuer binds a short-lived credential to a configured tenant, paired device, project, exact owner-consent digest and original device credential. Revocation, expiry, rotation or changed scope denies verification. Existing generic inference endpoints reject the separate credential prefix.',
        evidence:
            'Source includes the separately gated, first-party HTTPS credential-only exchange and regressions for missing consent, wrong origin or scope, duplicate issuance, hash-only storage, expiry, revocation and rotation. Client custody, device-aware inference dispatch, exact-head CI and live QA remain required; no production credential or inference is claimed.',
    },
    {
        id: 'modelfabric-codebridge-native-admission-contract-20261206',
        title: 'ModelFabric: CodeBridge native free-cloud admission contract',
        state: 'active',
        detail: 'SOURCE ONLY: native coding tickets are bound to a single eligible verified-zero route and exact private-source request consent. PR #1393 extends the existing source with provider-reported positive free-model quota eligibility for either documented boolean OpenRouter account-tier value; every historical usage/BYOK counter must still be explicitly zero, with exact catalog all-zero prices. A successful native coding response must also have an actual exact-zero cost witness before its patch may be returned; nonzero, unknown, malformed and replayed responses fail closed. Paid and local fallback remain denied.',
        evidence:
            'PR #1393 (CI/review pending) contains five offline quota/pricing regression cases, two exact native coding cost-receipt negatives and updated synthetic device fixture. This is source-only: no provider account/key was enrolled, no live provider request sent and no billing/owner consent proven. Genuine protected device enrollment, actual free quota, private-source permissions, signed rollout, real coding task and independent QA remain required.',
    },
    {
        id: 'enterprise-mail-attachment-mime-20261206',
        title: 'KMJ Mail: reviewed attachment manifest and native MIME submission',
        state: 'active',
        detail: 'SOURCE ONLY: separate default-off external attachment delivery, immutable reviewed attachment digest, revalidation of exact stored files and fresh antivirus in the worker, MIME construction and matching composer manifest. Loopback native transport only; internal recipient attachments remain blocked.',
        evidence:
            'Additive manifest column with rollback guard, eight-migration rehearsal, in-memory MIME byte and missing/infected file regressions authored. Actual isolated ClamAV, SMTP acceptance and recipient delivery, CI and authenticated QA remain required.',
    },
    {
        id: 'enterprise-mail-attachment-workspace-20261206',
        title: 'KMJ Mail: private attachment workspace and verified download',
        state: 'active',
        detail: 'SOURCE ONLY: scoped attachment list, upload/retry/removal controls, composer-session isolation and an authorized binary download with encrypted integrity and fresh antivirus verification. Draft send remains blocked while attachment delivery is unqualified.',
        evidence:
            'Cross-mailbox and tampered-file regressions and five-viewport synthetic upload/removal tests authored. Exact-head CI, real scanner acceptance, MIME delivery and protected release remain required.',
    },
    {
        id: 'enterprise-mail-private-attachment-store-20261206',
        title: 'KMJ Mail: private encrypted draft attachment intake',
        state: 'active',
        detail: 'SOURCE ONLY: opt-in owner/staff draft attachment intake, local antivirus clean-only admission, encrypted filename and bytes, bounded storage, exact request retry, private metadata readback and authorized removal. Existing draft send is blocked while attachments lack a qualified delivery contract.',
        evidence:
            'Additive schema with rollback protection, internal/external authorization and failure tests, and seven-migration PostgreSQL upgrade checks authored. Real scanner, upload UI, download and MIME delivery remain pending.',
    },
    {
        id: 'enterprise-mail-attachment-scan-20261206',
        title: 'KMJ Mail: private attachment admission and local antivirus foundation',
        state: 'active',
        detail: 'SOURCE ONLY: fixed local ClamAV socket, bounded INSTREAM framing, monotonic deadline, fail-closed verdicts, actual byte MIME and digest, conservative document/image allowlist, safe filenames and file/batch size limits. No upload endpoint, quarantine persistence or outgoing attachment delivery enabled.',
        evidence:
            'Deterministic local socket-pair protocol and policy tests authored. Exact-head CI and real isolated ClamAV clean/infected/unavailable qualification remain required before wiring storage and delivery.',
    },
    {
        id: 'enterprise-mail-multi-recipient-20261206',
        title: 'KMJ Mail: integrated CC and private BCC correspondence',
        state: 'active',
        detail: 'SOURCE ONLY: CC/BCC compose fields, sender-private durable recipient metadata, draft revisions and autosave, per-recipient quota accounting, and worker-side canonical envelope validation. Initial five-recipient bound; reply-all remains unavailable.',
        evidence:
            'Additive migration and rollback guard, private thread readback, in-memory MIME and quota regression tests, and responsive composer tests authored. Exact-head CI, independent review and actual native transport qualification remain required.',
    },
    {
        id: 'enterprise-mail-recipient-contract-20261206',
        title: 'KMJ Mail: bounded To, Cc and private Bcc recipient contract',
        state: 'active',
        detail: 'SOURCE ONLY: canonical address validation, five-recipient fanout bound, cross-field duplicate rejection, sender-private blind-copy metadata and optional recipient set for branded MIME construction. Existing single-recipient submission remains unchanged until persistence, quota accounting, draft revision, composer and worker integration are complete.',
        evidence:
            'In-memory transport tests authored for envelope recipients and serialized Bcc privacy, malformed addresses, injection and excess fanout. Exact-head CI and full isolated submission tests remain required.',
    },
    {
        id: 'enterprise-mail-threaded-drafts-20261206',
        title: 'KMJ Mail: thread-preserving reply drafts',
        state: 'active',
        detail: 'SOURCE ONLY: reply autosave and submission use a mailbox-scoped original message, with correspondent validation and a separate thread when a reopened draft changes recipient. Existing conversation identifiers remain local to the Platform; external MIME reply headers and native JMAP writes are not implemented here.',
        evidence:
            'Internal and external draft regressions cover cross-mailbox anchors, mismatched correspondents, original thread continuity, replay and detached recipient changes. Exact-head CI and real browser acceptance remain required.',
    },
    {
        id: 'enterprise-mail-private-draft-autosave-20261206',
        title: 'KMJ Mail: private autosave and conflict-safe draft editing',
        state: 'active',
        detail: 'SOURCE ONLY: six-second server-side autosave for standalone composition, stable draft creation key, saved content revision, exact replay handling and stale-tab edit/send rejection. No private body is written to browser local storage. Explicit save retains the composer. Reply drafts retain manual saving pending thread-preserving integration.',
        evidence:
            'Private autosave API, composer state, internal/external no-send and retry regressions, and five-width synthetic browser tests authored. Exact-head CI, authenticated staging QA and native delivery remain required.',
    },
    {
        id: 'enterprise-mail-branded-workspace-20261206',
        title: 'KMJ Mail: premium workspace and branded HTML previews',
        state: 'active',
        detail: 'SOURCE ONLY: responsive split compose on desktop, focused mobile compose, authenticated owner/staff template library rendering real branded HTML and plain-text views, reusable draft content and isolated recipient preview with no external tracking or send side effects. Existing mail delivery authorization remains unchanged.',
        evidence:
            'Source changes and regression tests added on the enterprise-mail feature branch. Exact-head CI, actual browser QA and protected staging/native delivery verification remain required. Rich editor, CC/BCC, attachment transport and live native cutover are not completed by this change.',
    },
    {
        id: 'owner-authenticated-dashboard-regressions-20261206',
        title: 'Super Admin: truthful counts, artwork and system health',
        state: 'active',
        detail: 'SOURCE ONLY: count customer profiles rather than all accounts, keep canonical product artwork identity and readable unavailable-art placeholders, display real observed health states and IST dates, and distinguish intentionally disabled staging mail from delivery readiness. Existing platform owners cannot create or overwrite a customer profile through onboarding, including stale concurrent requests. No Mail Engine access policy or production activation is changed.',
        evidence:
            'PR #1370: b4d5f7cc Laravel suite reported 1442 passed and 4 skipped; exact formatter correction and owner UUID-artwork tests added. Actual ELITE staging 44cc7266 diagnostic confirmed CUSTOMER_PROFILE_CONFLICT for the sole configured verified passkey owner; both mail policies deny while private engine health is verified. Owner onboarding guard and regression added. Separate guarded, private archive and staging-only detach still require actual execution and browser verification. Production remains unchanged.',
    },
    {
        id: 'mail-engine-separated-owner-staff-workspaces-20261206',
        title: 'KMJ Mail: separated owner engine and private mailboxes',
        state: 'active',
        detail: 'SOURCE ONLY: separate Super Admin Mail Engine and owner Mailbox routes; staff get a dedicated mailbox workspace without administrative navigation or grant records. Existing consent-based ModelFabric compose, explain and reply are preserved. No public routing, native registry write or production deployment is authorized.',
        evidence:
            'PR #1368: exact owner role checks, staff administrative-route denial, mailbox-only payload and AI consent regression. Prior PostgreSQL Feature runs passed on an earlier head; current-head CI, review, authenticated browser acceptance and native engine cutover remain required.',
    },
    {
        id: 'p0-kslp-case-insensitive-owner-namespace-20261206',
        title: 'KSLP: reserve historical mixed-case KMJ product aliases',
        state: 'active',
        detail: 'SOURCE ONLY: the Licensing Hub refuses historical delegated KMJ_ product aliases regardless of ASCII casing before issuer registration, license issuance and developer bootstrap-key validation. Existing uppercase first-party identifiers are unchanged and the guard does not authorize new owner products.',
        evidence:
            'Isolated PG18 feature regression rejects KmJ_FUTURE_OWNER_PRODUCT modern registration and a preexisting delegated alias row issuing a new customer license; direct namespace assertions cover kmj_cloudos and KmJ_OMNIDESK, with VENDOR.APP unaffected. CI, independent source acceptance and production release gates are separate.',
    },
    {
        id: 'p0-live-old-approval-prefix-readonly-20261206',
        title: 'P0 release: distinguish old live approval from pending cutover',
        state: 'active',
        detail: 'SOURCE ONLY: a bounded owner audit reports when the current 12-character production release label matches an older approved target prefix but the protected expected predecessor is stale. This is explicitly HINT_ONLY, never proof of full-SHA identity or authorization to reactivate a stale release manifest.',
        evidence:
            'The ELITE read-only status on 6 Dec shows current platform-457481eb652f with old approved SHA 457481eb652f..., but expected predecessor platform-72e7c9ada190. Offline regressions keep PRODUCTION_APPROVAL=STALE_CURRENT even for a matching prefix. A fresh owner-approved candidate SHA, current-predecessor witness, independent restore and signed-in QA remain mandatory. No manifest, symlink or service changed.',
    },
    {
        id: 'p0-offsite-timer-readonly-audit-20261206',
        title: 'P0 backup: classify inactive offsite timer separately',
        state: 'active',
        detail: 'SOURCE ONLY: the root-pinned release-blocker audit now inspects the fixed offsite systemd timer LoadState, ActiveState and UnitFileState, so a successful one-shot service cannot hide an inactive or non-persistent recurring timer. Timer state is a bounded read-only diagnostic, never proof of remote encrypted backup, restore or production release approval.',
        evidence:
            'Offline adversarial tests cover inactive, disabled, missing, runtime-only enabled, injected-status and active-timer cases; unknown unit/property access is refused. On 6 Dec ELITE local PGDMP=62 vs encrypted pairs=60 and newest stamps differ; remote SFTP SHA and independent DB+all uploads restore are unverified. Source CI, operator root installation and permission remain separate gates; no timer was changed.',
    },
    {
        id: 'modelfabric-private-worker-native-ticket-20261205',
        title: 'ModelFabric: admission-bound autonomous coding worker',
        state: 'active',
        detail: 'SOURCE ONLY: ModelFabric-only mode, private-source consent/token and a current read-only native free admission are required before autonomous GitHub task processing or checkout. A planning-only free catalog route cannot mark the worker ready; both scheduled and direct per-task entrypoints verify owner consent and read-only native admission before any GitHub labels or checkout mutations. The preflight sends no source prompts, and boolean/noninteger free-route or remaining-request values cannot be mistaken for positive native admission. Strict-free-cloud coding has no legacy provider fallback or unattended merge; dirty worktrees and failed verification patches are preserved without destructive Git resets or cleans.',
        evidence:
            'PR #1364 adds an offline MockTransport failure/success regression suite, worker and preflight policy gating, and an owner-opt-in deployment contract. Exact-head CI, security review, real provider zero-billing receipts, signed worker admission and owner-authenticated ELITE staging approval are still mandatory. No cloud inference, source upload, live credential or production release is claimed.',
    },
    {
        id: 'kslp-cloudos-reserved-first-party-20261205',
        title: 'Licensing Hub: reserve KMJ first-party identities from developer issuers',
        state: 'active',
        detail: 'SOURCE ONLY: the full KMJ_ namespace, including CloudOS, CodeBridge, OmniDesk, CineCore, Calibration Pro, Autonomous IDE and future owner products, is reserved to KMJ in delegated registration, issuance and historical license activation. Suspended/vendor-origin CloudOS seats cannot request customer device transfers. Legitimate first-party CloudOS remains unchanged and transfer remains DEFAULT OFF.',
        evidence:
            'PR #1363 first RED baseline f3da86c8 caught four CloudOS policy failures; additional RED baselines 945d0ec8 (OmniDesk, 2 FAIL/1420 PASS) and 325cf987 (future KMJ_ owner namespace, 2 FAIL/1153 PASS) demonstrated delegated identity squatting.  Central first-party ID allowlist is reused by registration, delegated issue and activation guards, with positive vendor and negative legacy-device tests. Exact-head CI, independent review, ELITE staging, signed client and offsite restore are still required; no production or signing key was changed.',
    },
    {
        id: 'kslp-customer-signed-device-transfer-default-off-20261122',
        title: 'KSLP customer device transfer: verified possession proof and cooldown',
        state: 'active',
        detail: 'Source-only default-OFF KSLP-v1 CloudOS self-service transfer backend uses verified account/organization capability, password confirmation, CSRF, signed Ed25519 new-device proof, 24h cooldown and atomic seat replacement. Cached retries now require a matching actor/license-bound transfer audit record and SHA-256 request digest, rejecting an ordinary activation key. The customer Hub remains read-only without the separately approved native client SDK.',
        evidence:
            'PR #1362 RED test (27ad2c45) reproduced false HTTP 200 on an ordinary activation UUID: 1 failed, 1415 passed. GREEN candidate records only a digest in the existing transfer audit JSON (e71718c) and verifies retry provenance before success (8870bfe), preserving genuine idempotent retries. Exact-head CI/review still required. No enabled feature flag, signed SDK, production install or offline revocation claim.',
    },
    {
        id: 'cloudos-lease-eligibility-before-signing-20261204',
        title: 'CloudOS licensing: eligibility before lease signing',
        state: 'active',
        detail: 'SOURCE ONLY: CloudOS lease issuance checks active status and canonical UTC starts_at against the supplied effective instant before consulting the signer, including instants represented in another timezone. Product and issuer precedence, activation binding, calendar state, signed claims and valid grace expiry remain unchanged.',
        evidence:
            'PR #1345 reproduced five eligibility failures at ca5f4bd, then one supplied-timezone failure at 5a337ab, in PostgreSQL 18. Exact-start and active-grace positives and rollback passed in both RED runs. Final implementation requires fresh exact-head CI and release review; no production activation or concurrent-policy-race guarantee.',
    },
    {
        id: 'india-display-invalid-calendar-20261205',
        title: 'India region: reject impossible display dates',
        state: 'active',
        detail: 'SOURCE ONLY: validate calendar, leap-year, clock and offset ranges before PHP and TypeScript display parsing. Canonical UTC storage, API timestamps, licensing and payment instants stay unchanged.',
        evidence:
            'PR #1348 initial head passed 1366 PHP tests (4 skipped); frontend formatting and delivery progress failures identified. Fresh exact-head CI, review and consolidated staging acceptance remain required.',
    },
    {
        id: 'product-studio-exact-zero-price-20261205',
        title: 'Product Studio: exact-zero provider decimal strings',
        state: 'active',
        detail: 'SOURCE ONLY: reject nonzero provider price and billed-cost decimal strings that underflow to zero when cast to float. Keep zero-only routing, receipt checks and private draft controls.',
        evidence:
            'Standalone PHP underflow reproduced. Catalog, inline receipt and authenticated generation receipt regressions use fake provider responses. Exact-head CI and independent review remain required; no live provider or production action.',
    },
    {
        id: 'customer-access-time-window-20261205',
        title: 'Licensing Hub: truthful product access time windows',
        state: 'active',
        detail: 'SOURCE ONLY: customer access records distinguish scheduled, active, expired and revoked grants. Future or historical records alone no longer imply switched-on access. No grant, signed license, billing or authorization mutation.',
        evidence:
            'Regression covers future, exact start, exact end, past end and revoked records with unchanged stored status. Exact-head CI and independent review remain required.',
    },
    {
        id: 'codebridge-receipt-journal-continuity-20261205',
        title: 'CodeBridge: complete ordered device report journals',
        state: 'active',
        detail: 'SOURCE ONLY: reject gaps, invalid first sequence and backward event timestamps in the bounded device completion journal. Consistent server reports remain unsigned and non-billable.',
        evidence:
            'Database-backed negative and positive regressions authored; exact-head CI and independent review required. No runtime, billing or production changes.',
    },
    {
        id: 'kslp-paged-masked-directory-20261205',
        title: 'Licensing Hub: server-paged masked application key directory',
        state: 'active',
        detail: 'SOURCE ONLY: tenant-scoped read-only directory browsing adds exact customer-reference search and bounded historical pages within the single KSLP authority. No plaintext keys, key digest, device identity, license issuance, payments or production activation.',
        evidence:
            'Draft PR #1359 adds license.manage/password-confirm authorization, consistent issuer/application/license joins, private no-store JSON, 25-row pages and tenant/wildcard/bounds regression tests. Exact-head CI, independent review and owner-authenticated staging acceptance remain required.',
    },
    {
        id: 'kslp-masked-application-directory-export-20261205',
        title: 'Licensing Hub: application-scoped key directory export',
        state: 'active',
        detail: 'SOURCE ONLY: a modern, authorized CSV directory export preserves the legacy user journey without recovering plaintext keys, importing AuthSP source or changing license authority.',
        evidence:
            'Tenant scope, step-up, masked metadata, no-store, cross-tenant denial and formula neutralization regression authored. Exact-head CI and role browser review required.',
    },
    {
        id: 'modelfabric-kilo-catalog-exact-zero-20261205',
        title: 'ModelFabric: exact catalog prices and unambiguous model IDs',
        state: 'active',
        detail: 'SOURCE ONLY: reject nonzero decimal prices that underflow in PHP, ambiguous decoded floats and duplicate keyless catalog IDs; no paid or local inference route added.',
        evidence:
            'Fake keyless catalog regression includes underflow, conflicting duplicates in both orders, ambiguous numeric prices and valid exact zero strings. Exact-head CI and review remain required.',
    },
    {
        id: 'kslp-developer-directory-relational-tenant-guard-20261205',
        title: 'Licensing Hub: strict tenant-product license directory joins',
        state: 'active',
        detail: 'SOURCE ONLY: key listing requires consistent issuer organization, application organization and original signed product code before exposing customer metadata; actual license authority is unchanged.',
        evidence:
            'Database-backed regression corrupts issuer and product links, verifies fail-closed isolation and valid-link visibility. Exact-head CI and independent review required.',
    },
    {
        id: 'modelfabric-product-studio-readiness-truth-20261205',
        title: 'ModelFabric Product Studio: truthful verified-free route eligibility',
        state: 'active',
        detail: 'SOURCE ONLY: an organization UUID alone no longer enables the owner AI button. Require a current tenant-scoped verified-free OpenRouter :free structured-draft route in ModelFabric before offering inference; do not claim that route metadata proves live billing, quota or deployment. Offline review drafts and manual artwork remain available.',
        evidence:
            'Read-only ModelFabricRouter policy planning denies missing, stale and unqualified providers without network inference. Feature test covers no provider, approved OpenRouter free route, alternate-provider rejection and expired price evidence; AI images remain disabled without independent free-route qualification. Exact-head PostgreSQL, frontend CI and independent review required; no production or AI request.',
    },
    {
        id: 'product-studio-modelfabric-scoped-consent-20261205',
        title: 'Product Studio: scoped ModelFabric cloud and consent',
        state: 'active',
        detail: 'SOURCE ONLY: opt-in owner-scoped ModelFabric text integration with public-facts consent, central schema and price receipt checks, saved private drafts and non-AI manual fallback.',
        evidence:
            'On stacked draft #1355. Legacy provider transport remains until full migration and reviewed cutover; exact-head CI, review and staging owner acceptance pending.',
    },
    {
        id: 'modelfabric-structured-verified-zero-20261205',
        title: 'ModelFabric: trusted JSON schema and verified zero-cost receipts',
        state: 'active',
        detail: 'SOURCE ONLY: official free OpenRouter account, current evidence, public consent, pinned zero-cost receipt and one reserved attempt without ambiguous retry.',
        evidence:
            'Stacked on PR #1353. Native Product Studio migration, independent review, exact CI and actual cloud/account verification remain required.',
    },
    {
        id: 'modelfabric-verified-public-cloud-admission-20261205',
        title: 'ModelFabric: shared verified public-cloud admission',
        state: 'active',
        detail: 'SOURCE ONLY: explicit public-prompt consent, exact cloud preset, current free evidence and locked quota reservation prepare a common AI entry point; foreign-tenant price/privacy evidence is excluded.',
        evidence:
            'Fake-provider denial, allowed official route and cross-tenant evidence regressions authored. Product Studio adapter migration, full CI and runtime qualification remain required.',
    },
    {
        id: 'staging-final-path-blade-cache-20261204',
        title: 'Main Platform: final-path staging startup readiness',
        state: 'active',
        detail: 'SOURCE ONLY: the staging candidate builder compiles Blade at its final release path, freezes the generated cache and requires real HTML health, ordinary view and error-page rendering before sealing. Failed probes restore the prior cache; uncertain recovery remains unsealed.',
        evidence:
            'Draft PR #1346: 32 offline boundary and recovery regressions passed; a dedicated PHP 8.4 job compares old-path failures with final-path rendering using the locked Laravel dependency. Exact-head runtime CI, independent approval and live staging acceptance remain separate requirements.',
    },
    {
        id: 'laravel-numeric-validation-security-20261204',
        title: 'Main Platform: patched Laravel numeric validation',
        state: 'active',
        detail: 'SOURCE ONLY: Composer-generated Laravel v13.44.1 dependency update addresses GHSA-c25c-x5r7-2v5m and raises the framework minimum to ^13.44.1. Other package versions and application policy remain unchanged; deployment remains separately gated.',
        evidence:
            'Draft PR #1346: exact-head resolver run 47381796492 passed strict lock validation, production platform requirements and production security audit. Downloaded artifact and original/result file hashes verified before import. Imported-head application CI, independent approval, staging and signed release remain required.',
    },
    {
        id: 'age-sidecar-canonical-digest-verifier-20261204',
        title: 'Backups: canonical V3 AGE sidecar digest verification',
        state: 'active',
        detail: 'SOURCE ONLY: reconcile PR #908 with the V3 producer using real 20xx UTC timestamps, <stamp>.sha256 and exactly one lowercase SHA256, two spaces, exact ciphertext basename and LF. Descriptor-relative nofollow and file identity checks remain enforced; digest equality alone does not prove decryption or restore.',
        evidence:
            'Original PR #908 passed 30 tests; naming and calendar failures reproduced before correction. Final verifier 40, existing vault 19 and V3 policy 15 tests passed on synthetic nonroot fixtures. Fresh exact-head CI and independent review remain required; no real backup read or production approval.',
    },
    {
        id: 'laravel-wildcard-validation-security-20261203',
        title: 'Main Platform: patched Laravel empty-key wildcard validation',
        state: 'active',
        detail: 'SOURCE ONLY: Laravel framework dependency and lock require patched v13.43.0 or newer in the current major line to remediate GHSA-cq3g-fj94-c8p3. Negative validator regressions cover empty array keys; security audits and production deployment remain separately gated.',
        evidence:
            'Source-only security PR: vendor-published advisory, pinned official v13.43.0 commit, updated Composer lock/constraint and fail-closed wildcard validator tests. Exact-head CI, independent approval, staging and signed release still required.',
    },
    {
        id: 'mail-engine-product-service-outbox-20261202',
        title: 'KMJ Mail Engine: authenticated product-scoped outbox service admission',
        state: 'active',
        detail: 'SOURCE ONLY: opt-in, HMAC-authenticated, scoped and throttled internal endpoint accepts only a persisted commerce outbox ID with explicit organization/product UUID grants. P0 configuration validation now rejects oversized or invalid product scopes and noncanonical calendar-invalid UTC cutover timestamps before publish. Durable idempotency and persisted order/payment evidence deny forged sends; customer-chosen recipients and live activation remain disabled. Signed JSON must also contain exactly five unambiguous string pairs; repeated keys, including escaped aliases, are rejected before event lookup or publication.',
        evidence:
            'PR #1337 and PR #1338 merged source-only service and tenant isolation. PR #1339 adds invalid product scope, 100-entry bound and normalized cutover rejection with negative tests. Exact-head CI and independent review for #1339, separate Mail Engine protocol proof, delivery receipts and owner-approved activation remain required. PR #1343 adds signed duplicate-member denial and unchanged valid publication regression; new exact-head CI and independent review pending.',
    },
    {
        id: 'mail-engine-native-staff-passkey-20261202',
        title: 'KMJ Mail Engine: legacy native staff mailbox passkey enforcement',
        state: 'active',
        detail: 'SOURCE ONLY: native staff mailbox, outgoing SMTP queue and private Mail AI now require a current passkey in addition to verified email, explicit unrevoked internal staff grant, and no customer profile. Staff grant alone never gives password-only access; passkey revocation is fail-closed. No new transport or live permission was activated.',
        evidence:
            'Draft PR #1336: NativeMailService staffAllowed policy hardening, fail-closed native mail/passkey regression and staff fixtures for external mail and AI. Independent review, exact-head CI, Mail Engine protocol credentials and production acceptance remain separate.',
    },
    {
        id: 'mail-engine-product-event-scope-20261202',
        title: 'KMJ Mail Engine: cross-product transactional event integrity',
        state: 'active',
        detail: 'SOURCE ONLY: transactional commerce email events require a matching authoritative order organization, verified event status and product ID, and exact persisted payment facts for confirmation messages. External customers remain recipients only; no mail-engine login, SMTP/JMAP credentials, or new transport is enabled.',
        evidence:
            'Feature branch feat/mail-transactional-scope-p1-20261202: BrandedCustomerEvents guards and negative outbox event tests. Independent PR review, exact-head CI, real delivery and mail core integration remain required.',
    },
    {
        id: 'mail-engine-staff-only-boundary-20261202',
        title: 'KMJ Mail Engine: internal staff and Super Admin access boundary',
        state: 'active',
        detail: 'SOURCE ONLY: server-side default-deny policy requires verified email, registered passkey and an existing owner-audited `kmj_mail_staff` grant for Mail Engine mailbox read/send; native internal mail routes now deny customer profiles even with an accidental grant. Only the exact configured Platform Owner may administer mail and recover data. No mail protocol credentials or endpoints are exposed by this change. The directory query now includes the owner email needed by the canonical identity check without returning email to clients; passkey and customer eligibility are checked before the bounded result limit.',
        evidence:
            'PRs #1334 and #1336 merged staff grants/passkeys. P0 follow-on owner guard applies canonical configured owner email to native mailbox, private Mail AI, SMTP profile administration, direct staff grant/revocation, sender aliases and directory role classification, with negative wrong-owner tests. The owner JMAP pilot now additionally requires the exact configured Mail Engine owner and mail.admin scope at both the route and service; staff may only open their own mailbox and never owner settings. Real protocol authorization, production approval and deployment remain separate. PR #1342 adds a directory regression for the configured owner, eligible staff, stale customer grant, wrong owner and revoked staff; new exact-head CI and independent review pending. Source-only PR #1367 adds a controller/service owner-identity guard and explicit staff-denied-settings tests; the initial CI proved wrong-owner JMAP returned 503 instead of 403, while the staff-only mailbox test PASSED. Full exact-head CI, independent approval and live security acceptance remain required.',
    },
    {
        id: 'p0-backup-launcher-failure-verdict-20261202',
        title: 'P0: propagate failed backup checks',
        state: 'active',
        detail: 'SOURCE ONLY: the pinned backup-check launcher preserves both gate results and the counts-only summary but exits nonzero when either child fails, preventing a failed check from masquerading as success.',
        evidence:
            'Offline launcher regression coverage; exact-head CI, independent review and authorized operator acceptance remain required. No independent restore or live release is claimed.',
    },
    {
        id: 'p0-staging-historical-pin-diagnostics-20261202',
        title: 'P0: distinguish stale staging pins from current approval',
        state: 'active',
        detail: 'SOURCE ONLY: the read-only owner audit separately compares historical runner and unit pins when a valid prior approval is stale. Current approval and deployment remain blocked; protected files are opened nonblocking before inode validation.',
        evidence:
            'Offline diagnostic regression coverage; exact-head CI, independent review, approved root installation and actual staging and recovery evidence remain required.',
    },
    {
        id: 'p0-recovery-stop-before-cleanup-20261202',
        title: 'P0: disposable recovery cleanup fails closed',
        state: 'active',
        detail: 'SOURCE ONLY: retain private recovery scratch if PostgreSQL shutdown or stopped-state verification is ambiguous; a failed startup is also tracked. The drill never deletes data from a possibly running disposable cluster.',
        evidence:
            'Offline synthetic cleanup regression tests; exact-head CI, independent review and actual authorized independent recovery are still required.',
    },
    {
        id: 'p0-restored-storage-inventory-bounds-20261202',
        title: 'P0: enforce complete recovery inventory bounds',
        state: 'active',
        detail: 'SOURCE ONLY: bound both explicit and implicit archive directories and restored entries before hashing, and reject foreign-device entries in disposable scratch. Directory-only trees can no longer evade inventory limits.',
        evidence:
            'Synthetic parity regression coverage; exact-head CI, independent review and actual authorized recovery remain required. No production restore claim.',
    },
    {
        id: 'kslp-key-display-cache-protection-20261202',
        title: 'Licensing Hub: private key-display responses',
        state: 'active',
        detail: 'SOURCE ONLY: owner and developer Licensing Hub responses explicitly prevent HTTP caching of one-time key and batch displays. Existing tenant scope, password confirmation, rollout policy and digest-only key storage remain unchanged.',
        evidence:
            'PR #1332: single-key, batch and owner response header regressions; exact-head CI, independent review and authenticated acceptance pending.',
    },
    {
        id: 'elite-prepare-report-identity-20261202',
        title: 'Elite release: exact broker report identity',
        state: 'active',
        detail: 'SOURCE ONLY: the owner Ops page separates the current main candidate from the reported broker SHA and IST timestamp. Comparison remains unknown when current main is unavailable. Impossible report timestamps are rejected. Busy-job protection and protected release authority remain unchanged.',
        evidence:
            'Issue #945: historical report and timestamp regressions plus an unknown-main browser scenario; exact-head CI, independent review and real installed release acceptance pending.',
    },
    {
        id: 'kslp-key-display-cache-protection-20261202',
        title: 'Licensing Hub: private key-display responses',
        state: 'active',
        detail: 'SOURCE ONLY: owner and developer Licensing Hub responses explicitly prevent HTTP caching of one-time key and batch displays. Existing tenant scope, password confirmation, rollout policy and digest-only key storage remain unchanged.',
        evidence:
            'PR #1332: single-key, batch and owner response header regressions; exact-head CI, independent review and authenticated acceptance pending.',
    },
    {
        id: 'modelfabric-device-provisioning-identity-20261129',
        title: 'ModelFabric: verified device identity for automatic provisioning',
        state: 'active',
        detail: 'SOURCE ONLY: validate the existing redeemed device pairing, active license, exact tenant and project, and read/write/execute permissions before future provisioning. The internal consent ledger binds explicit approval to the exact activation and source-policy digest, expiry and revocation. This does not issue or rotate tokens or authorize inference.',
        evidence:
            'PR #1303 source-only identity/consent tests; exact-head CI, review, owner UI/policy enforcement, secure credential delivery and real worker verification remain separate.',
    },
    {
        id: 'owner-system-health-evidence-20261129',
        title: 'Owner dashboard uses scoped health evidence',
        state: 'active',
        detail: 'SOURCE ONLY: local database query, backup marker freshness, mail prerequisites and payment policy replace hardcoded labels. External gateway, worker execution, mail delivery and independent recovery remain unverified without evidence.',
        evidence:
            'PR #1302 source-only; protected CI, independent review, live authenticated owner acceptance and deployment remain required.',
    },
    {
        id: 'autonomous-ide-kslp-first-party-lease-issuer-20261130',
        title: 'Autonomous IDE: KSLP first-party short-lease authority',
        state: 'active',
        detail: 'SOURCE ONLY: a product-scoped Ed25519 five-minute IDE lease encoder verifies the registered active product, matching active plan feature, first-party license and activated device. CloudOS signer scope is unchanged; no signer key or active commercial entitlement is created automatically.',
        evidence:
            'PR #1315: signed-lease and rejected-revocation/device/delegated-vendor regression coverage. Fresh exact-head CI, owner-approved product activation, KSLP signer binding, private host secrets and Windows acceptance remain required.',
    },
    {
        id: 'main-platform-india-region-ist-20261201',
        title: 'India regional dates and time across Main Platform',
        state: 'active',
        detail: 'SOURCE ONLY: shared customer, owner and staff presentation date formatters use India locale en-IN, Asia/Kolkata IST and DDMMYYYY without separators, with HH:mm:ss IST clock and INR grouping. The PHP and TypeScript helpers and HTML presentation configuration agree. Canonical UTC timestamps in databases, APIs, signed grants, mail protocols, accounting and backups are unchanged.',
        evidence:
            'PR #1316 established the India presentation layer. PR #1366 updates DDMMYYYY formatting in both PHP and TypeScript plus tests; focused RED/GREEN GitHub Actions 6/6 PASS. Full exact-head Main Platform CI, independent CODEOWNER review, authenticated UI acceptance and protected ELITE release are separate pending requirements. No production change claimed.',
    },
    {
        id: 'autonomous-ide-licensing-platform-authority-20261130',
        title: 'Autonomous Cloud IDE: Licensing Hub product registration',
        state: 'active',
        detail: 'SOURCE ONLY: Main Platform registers KMJ Autonomous Cloud IDE under its own developer product slug with purchase disabled and an active-only KSLP ide.autonomous.access capability. Model selection and strict cloud-only zero-cost routing belong to ModelFabric, not an IDE-owned billing or provider service.',
        evidence:
            'PR #1310: product catalog, license profile and regressions. KSLP issuance/verifier, device activation, ModelFabric coding tokens, Windows packaging and production signer binding remain pending.',
    },
    {
        id: 'codebridge-owner-fleet-access-20261214',
        title: 'CodeBridge: internal owner fleet project access',
        state: 'active',
        detail: 'SOURCE ONLY: authenticated Platform Owner with verified email, registered passkey and an active internal owner plan receives a tenant-scoped fleet entitlement. Customer grants, device enrollment and project permissions remain authoritative.',
        evidence:
            'Main Platform PR #1449 and CodeBridge PR #1671 implement issuer and gateway acceptance. PostgreSQL and application CI passed on the earlier issuer head; exact-head verification, independent review, signed gateway rollout, staging and live owner acceptance remain pending.',
    },
    {
        id: 'codebridge-owner-resource-only-20261130',
        title: 'CodeBridge: owner-only resource-based execution',
        state: 'active',
        detail: 'SOURCE ONLY: the Elite broker can grant a signed resource-only capability to one explicitly configured active owner license. Existing customers and older agents keep their current policy. No live unlimited grant is claimed.',
        evidence:
            'Root-only owner binding, signed renewal and updated agent acceptance pending.',
    },
    {
        id: 'codebridge-elite-license-renewal-20261130',
        title: 'CodeBridge: isolated Elite license renewal',
        state: 'active',
        detail: 'SOURCE ONLY: default-off Unix socket renewal broker uses the existing authenticated device transaction and a product-scoped signing key isolated from PHP-FPM. The Owner Plan is active, but P520 renewal returned HTTP 503 and its effective concurrency remains one.',
        evidence:
            'PR #1307; exact-head CI, dedicated Elite credential provisioning, staging renewal and Windows signed entitlement acceptance pending.',
    },
    {
        id: 'elite-release-shared-storage-preflight-20261128',
        title: 'Release preflight recognizes exact shared storage',
        state: 'active',
        detail: 'SOURCE ONLY: host readback confirmed exact live HEAD, clean non-storage source and canonical shared storage. Preflight now checks the full index and non-storage worktree without ignoring arbitrary symlinks.',
        evidence:
            'PR #1283 diagnostic and gate regressions; installed root gate upgrade and exact host readback pending.',
    },
    {
        id: 'production-inbox-contract-20261128',
        title: 'Owner Inbox request validation and private response safety',
        state: 'active',
        detail: 'SOURCE ONLY: explicit null and invalid page positions are rejected before JMAP access. Owner summary responses remain private and provider errors stay generic.',
        evidence:
            'Regression tests ported in PR #1281; fresh CI and authenticated mailbox qualification pending.',
    },
    {
        id: 'panel-dashboard-theme-20261128',
        title: 'One dashboard theme for owner and customer panels',
        state: 'active',
        detail: 'SOURCE ONLY: signed-in owner and customer panels use the owner dashboard colours, font, panels, navigation, buttons and full-width layout. Panels are always dark.',
        evidence:
            'Local source tests and preview renders; live and owner acceptance pending.',
    },
    {
        id: 'owner-website-controls-team-20261128',
        title: 'Owner website controls and Team Members page',
        state: 'active',
        detail: 'SOURCE ONLY: the owner can switch public page features and home sections, edit section headings and roadmap steps, and manage team profiles. The Team page starts with sample profiles and is hidden until published. Saving needs the release database migration.',
        evidence:
            'Local source tests and render; PHP tests in CI; live and owner acceptance pending.',
    },
    {
        id: 'public-language-button-removed-20261127',
        title: 'Hindi button removed from public page headers',
        state: 'active',
        detail: 'SOURCE ONLY: public pages shown in English no longer have a language button. A visitor whose saved language is Hindi still sees an English button.',
        evidence:
            'Local source tests; owner visual acceptance and live evidence pending.',
    },
    {
        id: 'production-kslp-reversal-safety-20261128',
        title: 'Reviewed checkout terms and payment reversal safety',
        state: 'active',
        detail: 'SOURCE ONLY: checkout is bound to reviewed order terms; signed refund and dispute signals are correlated fail-closed. No commercial activation or live migration.',
        evidence:
            'Regression tests ported in PR #1282; exact-head CI and rollback rehearsal passed on the prior PR revision; fresh integrated CI and merchant acceptance pending.',
    },
    {
        id: 'public-home-502-link-header-20261127',
        title: 'Home page response headers kept within web server limits',
        state: 'active',
        detail: 'SOURCE ONLY: the preload Link response header is removed because it grew with each built asset and the home page returned 502 after a release. Preload tags remain in the page HTML.',
        evidence: 'Source change and regression test; live evidence pending.',
    },
    {
        id: 'public-ui-icons-polish-20261127',
        title: 'Scroll to top, Kristi avatar and icon polish on public pages',
        state: 'active',
        detail: 'SOURCE ONLY: public pages have a scroll-to-top button and a Kristi avatar launcher. The home page has clearer spacing, readable text sizes and icons, and no language button. Other pages keep the language button. Signed-in pages are unchanged.',
        evidence:
            'Local browser render and source tests; owner visual acceptance and live evidence pending.',
    },
    {
        id: 'public-motion-header-20261127',
        title: 'Cleaner public header, smooth scrolling and motion',
        state: 'active',
        detail: 'SOURCE ONLY: public pages have an aligned sticky header, Lenis smooth scrolling, scroll reveals and mouse hover effects. Reduced-motion requests keep native scrolling without animation. Signed-in pages are unchanged.',
        evidence:
            'Local browser render and source tests; owner visual acceptance and live evidence pending.',
    },
    {
        id: 'products-premium-visual-20261127',
        title: 'Premium product list, centred wide screens and cleaner artwork',
        state: 'active',
        detail: 'SOURCE ONLY: the product list leads with flagship products, fills every row and adds restrained motion. Public sections stay centred above 1680px. Unmeasured figures in three product pictures are blurred and three plain title cards have new concept artwork. Home, product detail and signed-in pages are not redesigned in this change.',
        evidence:
            'Local render and source tests; owner visual acceptance and live evidence pending.',
    },
    {
        id: 'all-products-copy-listing-seo-20261127',
        title: 'All product pages and the product list in plain words',
        state: 'active',
        detail: 'SOURCE ONLY: every catalog product has short customer wording, the product list shows status and published or planned price, and it publishes an item list for search. Several product pictures still contain unmeasured figures and need replacement.',
        evidence:
            'Local render and source tests; no live, Search Console or answer-engine evidence yet.',
    },
    {
        id: 'product-page-seo-geo-20261127',
        title: 'Premium product pages with crawlable answers',
        state: 'active',
        detail: 'SOURCE ONLY: product pages use one clear action, price cards, plain words and visible common questions. The same facts feed server FAQ and breadcrumb structured data, a no-script copy and llms.txt. Locale URLs, hreflang and full server rendering are not done.',
        evidence:
            'Local render at four widths and source tests; no live, Search Console or answer-engine evidence yet.',
    },
    {
        id: 'signup-trial-preregister-20261127',
        title: 'Sign up for a product: CloudOS trial or pre-registration',
        state: 'active',
        detail: 'SOURCE ONLY: a verified customer who signs up for CloudOS gets one 30-day trial license and matching time-limited product access; other products record a pre-registration with no access. Needs the owner post-activation migration step.',
        evidence:
            'Feature tests on the PR; no live or real-customer check yet.',
    },
    {
        id: 'modelfabric-ux-verified-inference-20261127',
        title: 'ModelFabric: provider directory and verified inference status',
        state: 'active',
        detail: 'Compact method-filtered provider directory, truthful eligibility versus successful inference, and responsive management cards. Live synthetic inference and full qualification still pending.',
        evidence:
            'Draft PR #1253; exact-head CI required. No partial production release authorized.',
    },
    {
        id: 'published-prices-20261127',
        title: 'Owner-approved prices on product and purchase pages',
        state: 'active',
        detail: 'SOURCE ONLY: the owner approved the 23 Nov price list plus GST on 27 Nov. Product pages and Purchase Center show it; unready products say it is a planned price. Checkout and automatic charging stay off.',
        evidence:
            'Source and feature tests on the PR; not yet checked on live.',
    },
    {
        id: 'customer-ux-rework-20261127',
        title: 'Customer pages: plain words and one consistent story',
        state: 'active',
        detail: 'SOURCE ONLY: My Services shows license records beside product access, one shared note explains purchase, license and access, Licensing Hub is shorter with no unlaunched plan prices, and Purchase Center states the price status and what gets switched on. No published price exists yet.',
        evidence:
            'Source and feature regression tests on the PR; no live or real-customer check yet.',
    },
    {
        id: 'modelfabric-keyless-quota-20261126',
        title: 'ModelFabric: legitimate keyless free routes',
        state: 'active',
        detail: 'Qualify keyless, OAuth and free API-key providers with exact model admission, account quota controls and public/private data separation.',
        evidence:
            'P0 issue #1233 and keyless gateway regression; consolidated release only after acceptance.',
    },
    {
        id: 'purchase-center-step-explanations-20261127',
        title: 'Purchase Center: each step says who acts and what happens',
        state: 'active',
        detail: 'SOURCE ONLY: the three purchase steps now each explain what happens and who acts, including that no payment is taken on the request page. The page still shows no price or plan; that remains an open finding in the customer UX audit.',
        evidence:
            'Existing purchase-guidance source test passes; no live or mobile check yet.',
    },
    {
        id: 'customer-dashboard-product-wall-20261127',
        title: 'Customer dashboard: purchasable products first',
        state: 'active',
        detail: 'SOURCE ONLY: the customer dashboard product list shows products that accept access requests first and folds the in-development ones into a collapsed section. Other findings from the owner screenshots are recorded as open items in the customer UX audit, not fixed.',
        evidence:
            'Source regression test and type check; no live or mobile check yet.',
    },
    {
        id: 'google-signin-own-rate-limit-20261127',
        title: 'Auth: Google sign-in uses its own rate limiter',
        state: 'active',
        detail: 'SOURCE ONLY: after the live Google sign-in callback returned HTTP 429 on the first real attempt, the Google redirect/callback and onboarding profile routes moved from the shared numeric throttle to their own named per-IP limiters so unrelated traffic from the same IP cannot exhaust the OAuth callback. The exact cause on the live server (shared IP counter or proxy IP) was not proven; live acceptance of a real Google sign-up is pending.',
        evidence:
            'Source regression test on the PR; live Google sign-in not yet proven.',
    },
    {
        id: 'commerce-refund-revoke-access-20261127',
        title: 'Commerce: explicit revoke-access step after a refund',
        state: 'active',
        detail: 'SOURCE ONLY: after the owner has recorded a refund for an order, a separate Super Admin Revoke access button ends the active entitlements of the same organization and product. It is never automatic, needs a recorded refund, is refused while another paid unrefunded order for the same product exists, and is audited. It revokes the entitlement only: individual signed license ids (jti) and an offline client that has not synced are not covered, and no money moves.',
        evidence:
            'Source regression and PostgreSQL feature tests on the PR; live acceptance pending.',
    },
    {
        id: 'release-center-migration-status-20261127',
        title: 'Release Center: read-only pending-migration status',
        state: 'active',
        detail: 'The owner Release Center shows whether any database migration file shipped in the live release is still unapplied, so a missed post-activation step is visible. Read-only: it runs and writes nothing, and it does not replace the root post-activation step or prove a release is ready.',
        evidence:
            'Source regression and PostgreSQL feature test on the PR; live reading after release pending.',
    },
    {
        id: 'registration-google-signin-20261127',
        title: 'Registration: Google sign-up with contact details collected afterwards',
        state: 'active',
        detail: 'SOURCE ONLY and hidden until the owner stores a Google OAuth client in the server secrets: Continue with Google on login and register (authorization-code flow with PKCE and state, verified email required, identity fields only, no package added). A new Google user gets a verified account and organization and then fills phone, country and company on a profile page. A Google login is refused for any account with a passkey or two-factor, and a pre-registered unverified account loses its old password when the real owner signs in. No Google client is configured and no live Google sign-in has been tried.',
        evidence:
            'Source regression and PostgreSQL feature tests with Google calls faked on the PR; live acceptance pending the owner OAuth client.',
    },
    {
        id: 'registration-invisible-bot-guard-20261127',
        title: 'Registration: invisible bot guard',
        state: 'active',
        detail: 'The public signup form now carries a hidden honeypot field and an encrypted, time-stamped, one-use form token that the server checks before any account is created (too-fast, expired, replayed, missing or filled-honeypot submissions are rejected and logged without personal data). No third-party captcha and no cost. It reduces automated signups; it does not prove a human, and OAuth signup and a post-login profile step are not built yet.',
        evidence:
            'Source regression and PostgreSQL feature tests on the PR; live effect on bot signups not yet measured.',
    },
    {
        id: 'payments-cashfree-webhook-step-20261127',
        title: 'Payments: Cashfree guided step 3 follows the client secret',
        state: 'active',
        detail: 'Cashfree signs webhooks with its client secret and has no separate webhook secret, so the guided step now follows the stored test keys and no longer points to a Razorpay-only secret generator. Display logic only; no secret handling changed.',
        evidence:
            'Source regression added; live view of the Cashfree guided setup after release pending.',
    },
    {
        id: 'payments-sandbox-order-step-20261127',
        title: 'Payments: sandbox test order step reflects the recorded result',
        state: 'active',
        detail: 'The guided setup step for the provider sandbox INR 1 test order now turns green from the server-side record of the provider accepting it, with its India-time stamp. This proves only that the stored test keys can create a sandbox order: no payment, no webhook-to-order match and no license are claimed.',
        evidence:
            'Source regression and PostgreSQL feature test on the PR; live click and acceptance pending.',
    },
    {
        id: 'commerce-order-refund-record-20261126',
        title: 'Commerce: owner-only refund record (manual)',
        state: 'active',
        detail: 'SOURCE ONLY: append-only record of a refund the owner already made in the provider dashboard, bounded by the confirmed order amount, idempotent by request key, audited. Super Admin only for now (verified email + passkey + password confirm) through one authority seam; KMJ staff/billing team does not exist yet and must be mapped there when built. JSON route plus a Super Admin Record refund dialog on the owner order list (UI not browser-verified yet), no provider call, no money movement, no order status change and no license revocation.',
        evidence:
            'PostgreSQL feature tests and migration rollback in CI on the PR; exact-head review and live acceptance pending. Refund execution and license revocation remain unimplemented.',
    },
    {
        id: 'modelfabric-canonical-provider-entry-20261126',
        title: 'ModelFabric: canonical owner provider entry',
        state: 'active',
        detail: 'Redirect the legacy owner provider page to the unified AI workspace without changing organization permissions or token access.',
        evidence:
            'Owner and read-only scope regression added; exact-head CI and authenticated acceptance pending.',
    },
    {
        id: 'modelfabric-unified-workspace-20261126',
        title: 'ModelFabric: unified AI workspace',
        state: 'active',
        detail: 'One provider workspace with advanced readiness folded away and explicit OAuth or API-key connection methods.',
        evidence:
            'Source regression checks added; exact-head CI and authenticated live acceptance pending.',
    },
    {
        id: 'codebridge-model-token-entry-20261126',
        title: 'CodeBridge: protected AI token setup',
        state: 'active',
        detail: 'Owner dashboard opens the existing ModelFabric token manager directly. Ordinary device and development tools do not depend on AI credentials.',
        evidence:
            'Source and access-control regressions; exact-head CI and live acceptance pending. Automatic device credential binding is not claimed.',
    },
    {
        id: 'modelfabric-proactive-quota-rotation-20261126',
        title: 'ModelFabric: proactive quota rotation',
        state: 'active',
        detail: 'Prefer verified free routes with available quota before daily caps are exhausted, even for sticky sessions. Preserve hard caps and atomic reservations.',
        evidence:
            'Model and provider quota regression tests added; exact-head CI and production verification pending.',
    },
    {
        id: 'payments-recent-webhook-events-20261126',
        title: 'Payments console: recent webhook events and IST times',
        state: 'active',
        detail: 'Owner console lists the last signed webhook events per provider (sanitized, IST) and shows the last delivery time in dd/mm/yyyy India time.',
        evidence:
            'Feature regression tests added; exact-head CI and live authenticated acceptance pending.',
    },
    {
        id: 'modelfabric-refresh-credential-isolation-20261126',
        title: 'ModelFabric: resilient automatic provider refresh',
        state: 'active',
        detail: 'Isolate unreadable credentials, clear stale discovery, and continue refreshing healthy providers with current owner rules.',
        evidence:
            'Offline credential isolation regression; exact-head CI and production verification pending.',
    },
    {
        id: 'modelfabric-reconnect-verify-20261126',
        title: 'ModelFabric: verify replacement credentials in one action',
        state: 'active',
        detail: 'Refresh the new connection without inference, clear stale health and expire old account-specific evidence and approval rules.',
        evidence:
            'Source and offline regressions; exact-head CI and authenticated live verification pending.',
    },
    {
        id: 'modelfabric-discover-first-workspace-20261126',
        title: 'ModelFabric: discover-first provider directory',
        state: 'active',
        detail: 'Expose all eligible provider presets in a searchable directory, with OAuth filtering, direct guided connection and compact status-filtered account management.',
        evidence:
            'Native UI and source regression; exact-head CI and authenticated production acceptance pending.',
    },
    {
        id: 'payments-console-last-changed-utc-20261126',
        title: 'Payments console: gateway "Last changed" time',
        state: 'active',
        detail: 'Gateway settings now send an explicit UTC timestamp so the console can show the change time in IST instead of "Time unavailable".',
        evidence:
            'Feature regression test added; exact-head CI and live authenticated acceptance pending.',
    },
    {
        id: 'modelfabric-provider-discovery-automation-20261126',
        title: 'ModelFabric: provider expansion and automatic recheck',
        state: 'active',
        detail: 'Add four discovery-only provider presets, apply current owner rules immediately on recheck, and block the retired GitHub Models provider.',
        evidence:
            'Source and synthetic regressions; exact-head CI and live account qualification pending.',
    },
    {
        id: 'modelfabric-single-provider-card-20261126',
        title: 'ModelFabric: single provider management card',
        state: 'active',
        detail: 'Combine connection management, health guidance, model approval and routing limits in one card per provider, with compact optional connection setup.',
        evidence:
            'Source regression coverage; exact-head CI and live authenticated acceptance pending.',
    },
    {
        id: 'modelfabric-unified-provider-workspace-20261126',
        title: 'ModelFabric: unified provider connection workspace',
        state: 'active',
        detail: 'Provider setup, repair, API-key entry and OAuth returns stay inside the native ModelFabric Providers tab while existing authorization and free-only controls remain intact.',
        evidence:
            'Source regression coverage added; exact-head CI, authenticated browser acceptance and guarded Elite deployment remain pending.',
    },
    {
        id: 'kmj-mail-native-info-envelope-20261125',
        title: 'KMJ Mail: exact native info mailbox identity',
        state: 'active',
        detail: 'Preserve the selected SMTP recipient through signed intake and Inbox.',
        evidence:
            'Source contract and synthetic regressions; external delivery pending.',
    },
    {
        id: 'kmj-mail-jmap-owner-inbox-ui-20261125',
        title: 'KMJ Mail: explicit owner Inbox summary panel',
        state: 'active',
        detail: 'Explicit read-only Inbox panel behind owner pilot.',
        evidence: 'Source-only UI; live and browser QA pending.',
    },
    {
        id: 'kmj-mail-jmap-inbox-metadata-20261125',
        title: 'KMJ Mail: bounded Inbox metadata',
        state: 'active',
        detail: 'Account-bound Inbox summaries and exact ID validation.',
        evidence: 'Synthetic tests only; no live mail or deployment.',
    },
    {
        id: 'kmj-mail-jmap-inbox-summary-20261125',
        title: 'KMJ Mail: authenticated Inbox summary transport',
        state: 'active',
        detail: 'Same-session Inbox discovery, query and metadata retrieval.',
        evidence: 'Mock HTTP tests; live qualification pending.',
    },
    {
        id: 'kmj-mail-jmap-owner-endpoint-20261125',
        title: 'KMJ Mail: default-off owner Inbox endpoint',
        state: 'active',
        detail: 'Owner-only read endpoint with throttling and no-store.',
        evidence: 'Synthetic denial tests; no live activation.',
    },
    {
        id: 'kmj-mail-jmap-inbox-transport-20261125',
        title: 'KMJ Mail: authenticated Inbox transport integration',
        state: 'active',
        detail: 'Owner-bound pilot now connects the authenticated session, mailbox discovery and validated Email/query page in one bounded read-only service.',
        evidence:
            'Mock HTTP integration and invalid pagination regressions added. No live mail retrieval, message metadata rendering, route or production activation.',
    },
    {
        id: 'kmj-mail-jmap-inbox-query-20261125',
        title: 'KMJ Mail: bounded personal Inbox query',
        state: 'active',
        detail: 'Source-only Email/query contract derives the unique Inbox from validated personal mailbox metadata, bounds pagination and checks response account, call ID and message identifiers.',
        evidence:
            'Synthetic unit tests added. No message body, HTTP wiring, live mailbox, sending or deployment is claimed.',
    },
    {
        id: 'kmj-mail-jmap-owner-grant-20261125',
        title: 'KMJ Mail: default-off owner mailbox pilot grant',
        state: 'active',
        detail: 'Source-only single-owner read-only pilot requires current verified platform owner with a passkey, exact configured user ID and KMJ mailbox principal. Credentials remain server-side.',
        evidence:
            'Synthetic authorization regressions added. No HTTP route, staff access, automatic account provisioning, real OAuth grant or live activation.',
    },
    {
        id: 'kmj-mail-jmap-transport-boundary-20261125',
        title: 'KMJ Mail: authenticated read-only JMAP transport',
        state: 'active',
        detail: 'Source-only transport pins the HTTPS session and mailbox endpoints, rejects redirects, validates the expected authenticated mailbox identity, bounds response bytes and avoids exposing credentials in transport errors.',
        evidence:
            'Mock HTTP regressions added. Trusted per-user credential provisioning, isolated live TLS/JMAP acceptance and Inbox UI wiring remain pending. No route, outbound send or production activation.',
    },
    {
        id: 'kmj-mail-jmap-response-boundary-20261125',
        title: 'KMJ Mail: account-bound mailbox response validation',
        state: 'active',
        detail: 'Source-only JMAP Mailbox/get response parser rejects mismatched account, method, request ID, malformed metadata and oversized mailbox lists before use.',
        evidence:
            'Synthetic unit regressions added; transport authentication, live session, read-only Inbox and real delivery remain pending.',
    },
    {
        id: 'kmj-mail-jmap-session-foundation-20261125',
        title: 'KMJ Mail: independent JMAP engine foundation',
        state: 'active',
        detail: 'Source-only primary personal mailbox session validation and Mailbox/get request construction with a pinned HTTPS API origin. Existing native mail remains unchanged.',
        evidence:
            'Synthetic unit tests added; exact-head CI, authenticated Stalwart session qualification, user-scoped transport, real Inbox delivery and guarded Elite activation remain pending.',
    },
    {
        id: 'modelfabric-native-request-admission-ticket-20261125',
        title: 'ModelFabric: one-time request-bound coding admission',
        state: 'active',
        detail: 'An authenticated private-source coding client requests a short-lived admission ticket using only a request digest. Native provider checks bind the ticket to an exact route and token; generation consumes the ticket and rechecks admission without a fallback route.',
        evidence:
            'Synthetic HTTP tests cover changed request, foreign token, replay and unknown quota. Actual provider-reported quota and signed CodeBridge runtime remain unverified.',
    },
    {
        id: 'modelfabric-native-openrouter-account-admission-20261125',
        title: 'ModelFabric: authenticated native account and quota gate',
        state: 'active',
        detail: 'Strict coding generation checks the exact OpenRouter free-tier account, current free-model catalog and remaining daily quota before upstream source transfer. The native dispatch sets zero price caps and privacy routing restrictions; other providers require their own account verifier.',
        evidence:
            'Synthetic HTTP tests cover successful admission, missing provider proof and exhausted quota. Live account, real inference, worker activation and billing readback remain unverified.',
    },
    {
        id: 'modelfabric-native-coding-output-integrity-20261125',
        title: 'ModelFabric: bounded complete coding output',
        state: 'active',
        detail: 'Strict-free private-source requests support a bounded output token budget and reject incomplete or oversized provider replies without silently clipping a patch. Existing chat clients retain their previous behavior.',
        evidence:
            'Synthetic provider response regressions cover incomplete output, token limits and complete patches. Real provider billing, signed worker integration and deployment remain unverified.',
    },
    {
        id: 'modelfabric-native-codebridge-scope-20261125',
        title: 'ModelFabric: native CodeBridge token scope preflight',
        state: 'active',
        detail: 'Authenticated model discovery exposes server-derived coding or chat token scope and the strictly free planned route count. FreeLLMAPI is not a required runtime for the native integration.',
        evidence:
            'Controller feature regressions cover scope, route counts and opt-in strict-free cloud routing; credit-limited and custom endpoints are excluded at planning and reservation. Billing, live quota, native CodeBridge transport and worker acceptance remain unverified.',
    },
    {
        id: 'kmj-mail-enterprise-v2-focused-compose-20261125',
        title: 'KMJ Mail Enterprise V2 focused composition',
        state: 'active',
        detail: 'Owner live screenshot showed distracting old-thread underlay, narrow compose form, excessive red and purple and unexplained disabled send. Focused composer replaces the underlay, keeps recipients during AI insertion, shows send blockers and provides independent message scrolling.',
        evidence:
            'Synthetic browser checks cover focus/list switching, draft preservation, no-send and five widths. Actual provider connection, incoming delivery and production acceptance remain separate.',
    },
    {
        id: 'kmj-mail-enterprise-workspace-20261125',
        title: 'KMJ Mail folder-specific enterprise reading workspace',
        state: 'active',
        detail: 'Owner rejected Sent preview in empty Inbox and overloaded mail panels. Source removes cross-folder records, introduces folder-aware empty states, four compact metrics and opt-in collapsible AI while retaining real mailbox, consent and delivery boundaries.',
        evidence:
            'Folder privacy regression and UI contracts added. Authenticated visual QA, real incoming activation, exact-head CI and guarded Elite release remain pending.',
    },
    {
        id: 'kmj-mail-actual-template-preview-20261125',
        title: 'KMJ Mail actual template preview correction',
        state: 'active',
        detail: 'Owner rejected simplified artwork and color swatches despite actual Gmail receipt. Source correction connects six approved header/footer crops and five service icons per theme to the shared renderer, with real sandboxed HTML previews.',
        evidence:
            'All 42 binary assets and the locked manifest are committed; email safety CI verified their hashes. Desktop/mobile visual acceptance and Gmail/Outlook rendering still required. No SMTP changes.',
    },
    {
        id: 'modelfabric-safe-client-connect-20261125',
        title: 'ModelFabric: safer client onboarding and accurate model preflight',
        state: 'active',
        detail: 'Source-only: SDK examples use a private environment credential instead of embedding the issued token. Read-only model check matches private-source coding capability and documents actual chat protocol support.',
        evidence:
            'Source contract tests and exact-head CI pending. Native Responses, tool calling and real provider inference are not claimed; no deployment.',
    },
    {
        id: 'kmj-mail-enterprise-theme-suite-20261125',
        title: 'KMJ Mail shared enterprise branding and default theme selection',
        state: 'active',
        detail: 'Source-only PR #1170 provides Signature Red as default plus five selectable enterprise themes, shared native and transactional mail branding, and owner-only default selection. SMTP transport and inbound routing are unchanged.',
        evidence:
            'Exact-head CI, approved reference visual parity, real Gmail and Outlook rendering, staging migration and protected Elite deployment remain pending. No external send or production activation by this PR.',
    },
    {
        id: 'modelfabric-guided-readiness-ux-20261125',
        title: 'ModelFabric: guided chat and secure coding readiness',
        state: 'active',
        detail: 'Source-only: separate chat and private-source route/token readiness, correct next-step guidance, prevent unusable token creation in the UI, move detailed provider management into its own tab and expose repair actions.',
        evidence:
            'Source contract checks and exact-head CI pending; authenticated desktop/mobile visual acceptance, real provider account repairs and coding-worker integration remain pending. No external inference or deployment.',
    },
    {
        id: 'modelfabric-quota-reservation-20261125',
        title: 'ModelFabric: reserve quota before external inference',
        state: 'active',
        detail: 'Source-only: serialize provider attempt reservations, recheck admitted route and daily caps under a database lock, count interrupted attempts conservatively and finalize the same metadata record after inference.',
        evidence:
            'Regression tests for in-flight and interrupted reservations; exact-head CI and independent PostgreSQL multi-process concurrency acceptance remain pending. No production activation or billing claim.',
    },
    {
        id: 'codebridge-team-allocation-regression-20261125',
        title: 'CodeBridge Team allocation boundary regression',
        state: 'active',
        detail: 'SOURCE ONLY: reject expired or invalid existing assignments on allocation replay; exercise synthetic settlement, sandbox denial, idempotency, serial seat limit and revoked entitlement.',
        evidence:
            'Disposable test records only, not live payment proof. Concurrent last-seat, commercial offer writer, refund enforcement and gateway acceptance remain pending.',
    },
    {
        id: 'codebridge-team-capacity-allocation-20261125',
        title: 'CodeBridge commercial Team capacity and allocation source',
        state: 'active',
        detail: 'SOURCE ONLY: empty order/entitlement/license-linked capacity registry and serialized allocator. Require exact confirmed order, fulfilled entitlement, matching live settlement evidence and verified member; deny absent capacity.',
        evidence:
            'Missing-capacity regression and reversible schema. Live reconciler, approved offer snapshot writer, refund/reversal enforcement, allocation concurrency acceptance and gateway integration remain pending; no live billing or dispatch enabled.',
    },
    {
        id: 'codebridge-internal-seat-proof-issuer-20261125',
        title: 'CodeBridge internal signed seat proof issuance',
        state: 'active',
        detail: 'SOURCE ONLY: issue a five-minute KSLP seat proof for an explicit current assignment, then re-read and verify it against the current scoped key and member identity before returning.',
        evidence:
            'Feature regression for authorized member, foreign member, wrong signer and revoked signer. No purchase allocation, commercial fulfillment authority, public issuance endpoint, dispatch or billing enabled.',
    },
    {
        id: 'codebridge-current-seat-authorization-20261125',
        title: 'CodeBridge current member seat and KSLP key authorization',
        state: 'active',
        detail: 'SOURCE ONLY: compose current explicit assignment with signed proof and current product-scoped KSLP public key; derive canonical seat subject only on successful verification. Reject revoked, generic and wrong-product keys.',
        evidence:
            'Feature regression against real registry and assignment records. No commercial seat quantity, fulfillment binding, issuer, dispatch reservation or live billing enabled; production acceptance remains pending.',
    },
    {
        id: 'codebridge-paid-seat-assignment-registry-20261125',
        title: 'CodeBridge explicit paid-seat assignment registry',
        state: 'active',
        detail: 'SOURCE ONLY: empty KSLP-linked assignment registry and member-scoped read model reject missing, expired, revoked, mismatched tenant, non-Team license or another member assignment.',
        evidence:
            'Feature regression and reversible migration; no assignment writer, commercial proof, seat allocation, signer issuance, dispatch or billing activation. Commercial reference retention requires explicit lifecycle review.',
    },
    {
        id: 'codebridge-signed-paid-seat-proof-contract-20261125',
        title: 'CodeBridge KSLP signed paid-seat proof contract',
        state: 'active',
        detail: 'SOURCE ONLY: verify canonical short-lived Ed25519 proof bound to current tenant, membership, user, license, seat and assignment revision with a separately pinned KSLP key. Device allowance is not a paid seat.',
        evidence:
            'Unit regression for scope mismatch, revision, expiry, wrong key and audience. Commercial assignment persistence, issuer, revocation authority, gateway dispatch integration and production acceptance remain pending; no seats or billing enabled.',
    },
    {
        id: 'codebridge-monthly-ledger-invariants-20261125',
        title: 'CodeBridge monthly ledger counter and replay integrity',
        state: 'active',
        detail: 'SOURCE ONLY: reject inconsistent monthly quota counters before reservation and completion, and prevent a competing execution uniqueness collision from incrementing a losing seat counter.',
        evidence:
            'PR #1159 adds counter-invariant regression coverage. Previous head passed application and PostgreSQL workflows; exact-head CI, concurrent PostgreSQL stress, independent review, trusted paid-seat authority and protected production activation remain separate. No customer billing enabled. Follow-up adds invariant validation before idempotent replay, original UTC month late settlement regression, and explicit denial when a Team device license lacks paid human-seat authority.',
    },
    {
        id: 'codebridge-owner-signer-proof-20261125',
        title: 'CodeBridge owner-confirmed signer enrollment',
        state: 'active',
        detail: 'SOURCE ONLY: password-confirmed owner session issues a short-lived scoped nonce and verifies device Ed25519 proof before immutable key pinning.',
        evidence:
            'Default-off single-tenant pilot only. No production enrollment, paid Team seat, full metering or deployment claim.',
    },
    {
        id: 'codebridge-pilot-receipt-dashboard-20261125',
        title: 'CodeBridge signed pilot reconciliation and dashboard',
        state: 'active',
        detail: 'SOURCE ONLY: persist verified receipt signatures, reconcile exact owner-scoped UTC account counters against execution bindings, and show a separate non-billable pilot panel. Add authenticated HTTP round-trip, replay and fail-closed tests.',
        evidence:
            'Pilot remains default off. Full tool coverage, paid seats, automatic device enrollment, native client acceptance and signed Elite activation are not claimed.',
    },
    {
        id: 'codebridge-hosted-metering-pilot-transport-20261124',
        title: 'CodeBridge signed metering pilot transport',
        state: 'active',
        detail: 'SOURCE ONLY: default-off dedicated gateway-authenticated single-tenant git_status reservation and signed success settlement transport. No Team seat assignment or commercial activation.',
        evidence:
            'Separate pilot token hash and exact tenant binding required. Device key enrollment, native QA, full metering and production activation are not proven.',
    },
    {
        id: 'codebridge-signed-settlement-adapter-20261124',
        title: 'CodeBridge signed settlement adapter',
        state: 'active',
        detail: 'SOURCE ONLY: immutable execution binding and owner-approved device key pinning, current device and project authorization, account-plan reservation and Ed25519-verified transactional settlement. Team seat assignment and runtime transport remain disabled.',
        evidence:
            'Not connected to an HTTP route or live gateway. No commercial activation, charges, signer generation or signed Elite deployment claimed.',
    },
    {
        id: 'codebridge-metering-readiness-consolidated-20261124',
        title: 'CodeBridge hosted usage: scoped receipt and quota foundations',
        state: 'active',
        detail: 'SOURCE ONLY: consolidate earlier unmerged receipt and organization read-model work, strict terminal event order, exact-seat recorded remaining calculation, and an Ed25519 receipt verifier contract. The canonical dashboard shows consumed, remaining and reset as unavailable until an authoritative meter exists.',
        evidence:
            'No signer enrollment, trusted seat resolution, dispatch reservation or settlement activation is claimed. Exact-head CI, concurrent PostgreSQL stress, native host QA and signed Elite release remain separate gates.',
    },
    {
        id: 'codebridge-scoped-progress-expansion-20261124',
        title: 'CodeBridge scoped coding progress and activity evidence',
        state: 'active',
        detail: 'SOURCE ONLY: public proxy allowlist matches nine scoped read operations in CodeBridge PR #1201. Existing JSON behavior and gateway authorization remain authoritative. Dashboard distinguishes known device allocation from unmeasured monthly activity.',
        evidence:
            'Coordinated gateway and platform source changes, exact-head CI, owner review, signed release and actual host acceptance remain required. No usage or billing counters are inferred.',
    },
    {
        id: 'codebridge-domain-sse-progress-pilot-20261124',
        title: 'CodeBridge public domain progress stream',
        state: 'active',
        detail: 'SOURCE ONLY: authenticated status progress requests can relay negotiated upstream SSE frames with bounded bytes and duration, no buffering header, and disconnect cleanup. Ordinary JSON calls and OAuth challenge handling remain unchanged.',
        evidence:
            'Gateway progress pilot #1200 merged. Platform proxy regression tests, exact-head CI, Elite configuration and real client streaming acceptance remain pending.',
    },
    {
        id: 'codebridge-explicit-windows-connector-mode-20261124',
        title: 'CodeBridge Windows setup: generic and Calibration recovery separated',
        state: 'active',
        detail: 'SOURCE ONLY: two fixed first-party CMD downloads now choose explicit generic local enrollment or the P520 Calibration-only recovery mode. Calibration mode rejects other hostnames before runtime setup; generic mode does not auto-select Calibration on P520. Both pin the same script hash, refuse redirects and use no-store responses. New enrollment still requires explicit local project selection and browser approval.',
        evidence:
            'Windows bootstrap contract tests verify exact fixed modes, checksum and query-parameter isolation. Exact-head CI, owner review and real Windows acceptance remain pending. The legacy direct PowerShell default and runtime source pin remain unchanged; no signed updater or deployment is claimed.',
    },
    {
        id: 'codebridge-private-dashboard-presence-consumer-20261124',
        title: 'CodeBridge: authenticated same-host dashboard presence snapshot',
        state: 'active',
        detail: 'SOURCE ONLY: default-off Main Platform gateway consumer submits only redeemed, licensed tenant device/project grants from the authenticated manager session to the fixed private IPv4 loopback presence endpoint. No browser gateway credential, redirects, public forwarding or remote commands. Missing, malformed, mismatched or stale observations remain unverified. Snapshot evidence is not a persistent live connection or supervisor attestation.',
        evidence:
            'Gateway source PR #1194 merged at ea9c3ec8f309 after seven green jobs. Platform consumer tests, exact-head CI and owner review remain required. Protected Elite credential provisioning, signed gateway release, platform deployment and real authenticated acceptance are pending.',
    },
    {
        id: 'codebridge-dashboard-active-license-scope-20261124',
        title: 'CodeBridge dashboard and workspace: active license scope',
        state: 'active',
        detail: 'SOURCE ONLY: the shared device directory requires an unexpired, non-revoked credential and its exact tenant-bound, active, non-revoked CodeBridge license within the validity period. Suspended or expired licenses no longer expose selectable device/project grants through this directory. No existing credential is changed, and registration remains distinct from live gateway presence.',
        evidence:
            'PR #1138 adds CodeBridgeProjectAssignmentHttpTest coverage for suspension, revocation, expiry, future start, mismatched customer and restored license validity. Initial application CI and PostgreSQL gates passed; fresh exact-head CI and owner review are required after this progress sync. Live telemetry and production deployment remain pending.',
    },
    {
        id: 'desktop-commander-code-removal-20261124',
        title: 'Remove KMJ Desktop Commander from the Main Platform code',
        state: 'active',
        detail: 'Owner decision: Desktop Commander is retired and no customer or app depends on it. The catalog entry, license profile, commercial policy, public bootstrap API, pricebook row, CI workflow and tests are removed. The existing database row stays Retired and hidden; no data migration or deletion is performed.',
        evidence:
            'Needs exact-head CI. Not deployed. Removing the row from production is a separate owner-guarded action through the Product Manager.',
    },
    {
        id: 'owner-product-removal-thumbnails-passkey-20261124',
        title: 'Owner Product Manager: guarded removal, list thumbnails and single passkey prompt',
        state: 'active',
        detail: 'Owner-only DELETE for a product that was never live: requires the exact slug typed, refuses public, purchasable, licensable or plan/order/entitlement/release-linked products (database restrict is a second guard), and writes an audit row. The list now shows each product artwork thumbnail, or an honest "No artwork" marker. A successful passkey sign-in now records the password confirmation so the owner is not asked for the passkey a second time; the confirmation still expires after the configured timeout.',
        evidence:
            'OwnerProductRemovalTest and PasskeyLoginConfirmationTest feature regressions need exact-head CI. Real passkey sign-in on production is not yet proven after release; owner must test once.',
    },
    {
        id: 'kslp-omnidesk-scoped-key-security-20261122',
        title: 'KSLP: OmniDesk product-scoped verification keys and membership isolation',
        state: 'active',
        detail: 'Source-only successor to conflicting PR #967 on the unified Licensing Hub main: product-scoped Ed25519 public-key discovery with finite UTC expiry, fail-closed rollback if any scoped key exists, and an UNBOUND verified-member OmniDesk organization authorizer. No online issuer key, license activation/renewal endpoint, signing authority, token/session binding or customer device transfer is enabled by this source change.',
        evidence:
            'PR #1132 (successor to #979 and #967) security/migration/negative tests require new exact-head CI and independent CODEOWNER review. Not deployed; any future rollout requires protected Elite staging, disposable restore, rollback attestation and owner activation.',
    },
    {
        id: 'kslp-reseller-review-grants-20261124',
        title: 'ONE Licensing Hub: explicit product-scoped reseller review delegation',
        state: 'active',
        detail: 'SOURCE ONLY: owner-checked grant and revoke authority for one active issuer product and one verified member, with membership identity pinning, maximum 90-day expiry, reason-bound audit and no silent replacement. The sole permission is funding evidence review; ordinary organization roles and existing license.manage rights are unchanged. Revoked, expired, foreign, inactive and rejoined membership scopes deny review. No HTTP caller, spendable credit, paid issuance, settlement claim or deployment.',
        evidence:
            'Migration 2026_11_24_000100, KslpResellerReviewGrantAuthority, feature regressions covering platform-owner authorization, exact product scope, expiry, product pause, member replacement and audited idempotent revoke. Exact-head CI and independent approval required before source-only merge. Merchant settlement, actual reseller operations and release remain gated.',
    },
    {
        id: 'kslp-reseller-settlement-readiness-20261123',
        title: 'ONE Licensing Hub: read-only reseller settlement blocker inspection',
        state: 'active',
        detail: 'SOURCE ONLY: internal KSLP inspector requires real license.manage tenant scope and exact organization-bound KSLP product + commercial order, then reads bounded provider order links, amount/currency/environment and reconciled/refund/dispute inbox indicators. It unconditionally reports missing delegated reseller grant, approved product SKU mapping, independently verified live merchant settlement, refund/reversal lifecycle and paid product-specific signing. Available credits stay null, verified live settlement false and paid issuance disabled, even for apparently consistent sandbox or forged local live receipts.',
        evidence:
            'KslpResellerSettlementReadinessInspector, Laravel negative coverage for manual confirmation, sandbox capture-like receipt, forged live link, reversal/amount mismatch and cross-tenant deny, with no payment API, credit, entitlement or license mutations. Separate PR #1101 proposes a zero-credit evidence ledger and remains independent. Exact-head CI, owner review and production release gates still required; owner explicitly deferred release.',
    },
    {
        id: 'kslp-reseller-credit-evidence-20261123',
        title: 'ONE Licensing Hub: reseller evidence ledger foundation without credited funds',
        state: 'active',
        detail: 'SOURCE ONLY: new KSLP reseller evidence ledger schema and app-internal service accept only organization-authorized, commercial-order-bound, idempotent, zero-credit PENDING records; reject cross-tenant and cancelled-order evidence. Read-side reports pending counts only, never spendable credits, verified settlements or paid issuance. No customer route, live merchant charges, signer or entitlement side effects.',
        evidence:
            'Migration 2026_11_23_000510, KslpResellerCreditEvidenceLedger, tenant/idempotency/cancel/manual-confirm feature tests and source contract. Must pass exact-head CI and independent review. Phase 2 needs independently confirmed provider settlement, approved reseller grants and refund reconciliation before positive credit, debit or paid license paths.',
    },
    {
        id: 'codebridge-omnidesk-exact-upstream-github-scope-20261123',
        title: 'CodeBridge OmniDesk upstream GitHub repository opt-in (review only)',
        state: 'active',
        detail: 'SOURCE ONLY: existing CodeBridge Render GitHub proxy gains a separate default-OFF, credential-gated opt-in for exactly kmjtechno/kmj-omnidesk. It retains all existing repository scopes, blocks anonymous access and unrelated repositories, and does not authorize GitHub merge, branch writes, customer licensing or a signed OmniDesk session. The gateway-side scoped option is already merged and deployed, but neither upstream nor gateway runtime permission is active.',
        evidence:
            'Isolated controller/main.py exact-repository parser and FastAPI HTTP regression tests in PR #1100. Its independent owner review, exact-head CI, guarded controller Render deploy, protected single-key environment activation on controller and gateway, native github_connection_doctor read_ready and negative unrelated-repo probe remain pending. OmniDesk release and two-PC acceptance unchanged.',
    },
    {
        id: 'kslp-customer-renewal-guidance-20261123',
        title: 'KSLP customer renewal and restricted-license recovery guidance (source only)',
        state: 'active',
        detail: 'Existing verified-customer ONE Licensing Hub gains a renewal and access-review section using already-tenant-scoped KSLP license states and actual expiry/grace dates. Distinguishes RENEWAL_DUE, GRACE, REVOKED, RESTRICTED and NOT_STARTED; displays count truncation explicitly. Purchase link is plan discovery only, not payment. No unsupported renewal charge, active device reset, grace extension, license issuance or privileged access created.',
        evidence:
            'Isolated source PR adds locked-theme customer UI, state-boundary Laravel regression and JS source contract. Exact-head CI, owner independent review, authenticated customer visual acceptance, settlement-verified merchant lifecycle and owner-gated deployment remain separate.',
    },
    {
        id: 'kslp-issuer-quota-readmodel-20261123',
        title: 'ONE Licensing Hub: tenant-scoped issuer quota snapshot, not reseller credits',
        state: 'active',
        detail: 'SOURCE ONLY: reuse canonical KSLP issuer subscription limits and delegated license records to display authorized organization-scoped registered product, monthly issued license and remaining allowance snapshots inside existing developer workspace. Expired and paused issuer subscriptions show unavailable remaining allowances. No wallet balance, settlement proof, additional issuer powers, checkout, paid entitlement or release configuration changes.',
        evidence:
            'New aggregate queries in KslpDeveloperWorkspaceQuery restricted by license.manage membership, existing developer-apps.tsx read-only display, Laravel tenant-isolation/expiry feature tests and static contract regression. Exact-head CI, independent review and later authenticated UX acceptance remain required. Production deployment explicitly deferred by owner.',
    },
    {
        id: 'licensing-customer-guided-journey-20261123',
        title: 'One Licensing Hub: account-aware four-step customer onboarding and safe next actions',
        state: 'active',
        detail: 'SOURCE ONLY: improve existing authenticated customer Licensing Hub with four linked account, product, license and device/download steps plus conditional next action based on real organization memberships, entitlement and license record counts. Keep developer issuer subscription distinct from customer purchase; no second licensing system, fake active license, key, live checkout, live quota, automatic payment or device reset. Source-only until exact-head CI, owner review, protected Elite release and authenticated browser acceptance.',
        evidence:
            'Current-main GitHub PR for licensing-hub.tsx and JavaScript integration contract regression. Existing trusted routes /dashboard, /purchase, /developer/apps and anchor sections only; no KSLP authority, schema, checkout, entitlement, signer or production environment changes.',
    },
    {
        id: 'kmj-mail-empty-inbox-real-sent-reference-parity-20261123',
        title: 'KMJ Mail: owner-approved real-data reader and AI panel visual correction',
        state: 'active',
        detail: 'Source-only correction after owner rejected live screenshot parity. Empty unfiltered Inbox stays honestly at zero while showing clearly labeled up to six real, authenticated-user Sent previews with a branded reader; no invented Inbox/AI content. AI Summary and Reply cards render neutral readiness instructions until actual consented provider responses exist. Compact mail-only navigation keeps the original KMJ locked brand. No mail send, SMTP, data migration, provider activation or billing change.',
        evidence:
            'Owner approved Dashboard/Workspace screenshots are the visual reference, actual 2026-11-23 live screenshot is the mismatch witness. Source PR #1094 includes own-mailbox-only Laravel regression. Exact PR-head checks, owner authenticated browser parity and a new SHA-pinned Elite release are required; no production activation by this PR.',
    },
    {
        id: 'codebridge-usage-preview-unified-hub-20261123',
        title: 'CodeBridge: truthful proposed hosted usage tiers in the ONE customer Licensing Hub',
        state: 'active',
        detail: 'SOURCE ONLY: customer Licensing Hub adds Community 10k Free, Pro 100k at INR 299/month, Team 300k/user at INR 699/month, and custom Business proposals. Explicit not-live labels, null active plan/usage/remaining/reset, no checkout or trial activation, and no meter query or cross-tenant ledger disclosure. Self-hosted Apache-2.0 stays unmetered by KMJ. No standalone licensing service or invented payment/signing.',
        evidence:
            'CodeBridge proposal #1156 and Main Platform ledger #1088 are merged source. New static catalog, existing authenticated KSLP customer workspace injection, React Hub preview and isolation/verification feature tests. Exact-head CI, protected review, post-merge staging, real receipt-verified gateway integration, and owner-pinned Elite release still required.',
    },
    {
        id: 'kmj-mail-locked-reference-visual-parity-20261123',
        title: 'KMJ Mail approved owner screenshot: actual four-pane visual implementation',
        state: 'active',
        detail: 'PR #1086 source candidate applies the owner-approved screenshot to the real React/owner Shell: mail search Ctrl+K, CSS red globe and premium hero, five owner-scoped real KPI metrics, compact folders with subject-search shortcuts, on-page filters and avatar list, private branded reader, floating Compose and consent-first KMJ AI Assistant rail. This is source-only until tested, merged and Elite-approved; sample counts are NEVER fabricated. Real Internet incoming, Spam/Snooze, CC/BCC and MIME attachments are not advertised as working.',
        evidence:
            'PR #1086 branch design/kmj-mail-approved-visual-parity-20261123, Laravel owner mailbox metrics isolation test and actual owner-browser/CI acceptance gates pending. Explicit owner screenshot approval and exact SHA owner-pinned production release required.',
    },
    {
        id: 'codebridge-hosted-monthly-ledger-20261123',
        title: 'CodeBridge: source-only monthly hosted remote tool-call reservation ledger',
        state: 'active',
        detail: 'SOURCE ONLY: introduces two bounded PostgreSQL tables and an internal, currently uncalled service to reserve one UTC-monthly call per owner-authorized account/seat and finalize once only after separately verified device-completion proof. Community 10k, Pro 100k and Team 300k/user are proposed, not active production limits. Immutable month/plan snapshot, idempotent replay, per-seat isolation and exhaustion fail closed; Business and trial require real approved plan contracts. No new public API, live gateway quota, user purchase, automatic paid licensing or payment activation.',
        evidence:
            'P0 issue #1085 and CodeBridge product-contract PR #1156 (merged source only). New PostgreSQL migration, service and isolated regression feature tests. Atomic accounting is NOT yet integrated with real tenant grants, signer evidence, device jobs, usage UI, pending-outcome reconciliation or deployed hosted gateway. Exact-head CI, authenticated staging, owner review and Elite release remain separate requirements.',
    },
    {
        id: 'kmj-mail-ai-copilot-20261123',
        title: 'KMJ Mail: AI-assisted Hinglish compose, Hindi explain and smart reply',
        state: 'active',
        detail: 'Source candidate: authentic owner/staff Mail Center Copilot UI with explicit per-request consent, editable AI draft and human-only Send. Backend uses tenant-scoped ModelFabric verified-zero private no-training routes, reads only requesting user mailbox, fails closed when none is available. No external inbox, AI auto-send or paid provider fallback.',
        evidence:
            'Feature branch feat/kmj-mail-ai-copilot-20261123; gated PHP consent/isolation/no-route tests and connected browser UI. Not production live until exact SHA green CI and owner-pinned Elite release.',
    },
    {
        id: 'kmj-mail-inbox-management-20261123',
        title: 'KMJ Mail: functional inbox management and private bulk organization',
        state: 'active',
        detail: 'PR #1073 adds owner-scoped Archive/Unarchive, Starred and Mark Read/Unread, 40-message pagination, selected-message bulk actions (max 40, atomic), manual forwarding, compact owner UI and truthful outbound-vs-inbound labels. Existing verified owner/staff, password confirmation, per-mailbox copies, rate limits and outbound idempotency remain unchanged. This is NOT a claim of Internet inbound, attachments, CC/BCC or new SMTP transport.',
        evidence:
            'PR #1073 source and PHP feature regressions for cross-mailbox isolation, atomic rollback, archive restore, validation and pagination. Exact-head CI, migration rollback, merged-main acceptance, owner-pinned Elite release and authenticated inbox click acceptance all required before LIVE.',
    },
    {
        id: 'owner-codebridge-stage-dispatch-draft-20261123',
        title: 'CodeBridge Release Center: owner-only one-click source staging (draft)',
        state: 'active',
        detail: 'SOURCE-ONLY draft: PR #1049 adds a guarded Super Admin request for the fixed CodeBridge main staging workflow. Owner/passkey/password gates, server-side GitHub token, duplicate dispatch protection and audit apply. The stage button fails closed when its capability is absent. A GitHub dispatch acknowledgement is not a staging receipt, signature or production release.',
        evidence:
            'PR #1049 is a current-main draft awaiting exact-head CI and independent approval. CodeBridge workflow PR #1142 still requires fresh protected CODEOWNER approval; no GitHub App credential is installed or proved by this source, no owner signing, Elite host installation or live UI change. 24x7 coding remains separately blocked on verified-free-cloud account and private-source consent.',
    },
    {
        id: 'modelfabric-quota-aware-routing-20261122',
        title: 'ModelFabric: model-specific free quota failover and additional provider presets',
        state: 'active',
        detail: 'Source-only: routing scores provider and model independently; a reported Groq model-specific 429 cools that model but leaves other already verified-free models eligible. New Cohere, Qwen Singapore/US and Fireworks connection presets do not create accounts, prove free billing or enable paid inference. All original admission and owner daily caps remain enforced.',
        evidence:
            'PR #1033 and isolated PHP routing regressions. Exact-head PHP/TypeScript/PostgreSQL CI, protected peer review, authenticated staging and signed Elite release still required. Nothing deployed or connected by this source change.',
    },
    {
        id: 'kmj-owner-native-smtp-settings-20261125',
        title: 'KMJ Mail: owner SMTP transport settings and test receipt',
        state: 'active',
        detail: 'Owner-only settings select pinned Elite Postfix or separately server-approved Brevo SMTPS, test to the verified owner, activate a fresh tested profile or pause native external sending. New queue entries pin the route. No credential disclosure or arbitrary SMTP destination. Transactional mail and inbound routing are unchanged.',
        evidence:
            'Source-only until exact CI, owner acceptance, Elite release, post-activation migration and real inbox receipt. Optional Brevo login/key can be saved write-only with application encryption, but server provider approval and a fresh test remain mandatory. No arbitrary SMTP endpoint or paid provider enabled.',
    },
    {
        id: 'kmj-native-external-postfix-compose-20261122',
        title: 'KMJ Mail: guarded independent external sending through Elite Postfix',
        state: 'active',
        detail: 'Postfix loopback SMTP (fixed 127.0.0.1:25, 8-second timeout) is LIVE on platform-4e3becf36eb2 but real acceptance is NOT working: the first actual native-mail job failed with transport_error. Owner no-send SMTP handshake isolated a TLS failure under the native Symfony transport. Follow-up source PR changes only the credential-free, loopback-pinned native mailer to auto_tls=false; the ordinary transactional and Internet mail transports retain their TLS settings. Native SMTP requires explicit owner activation and preserves user authorization, quotas and idempotency.',
        evidence:
            '2026-11-22 P0 #1029: production worker restarted successfully, no blocked postdrop children; ID1 submitting UNKNOWN (do not resend); ID2 failed/transport_error without MTA acceptance; 0 pending native jobs; Postfix queue contains only older Nov 21 deferred message. Owner local no-send handshake reported FAIL/TLS; Postfix smtpd 4 localhost connections, 0 rejects. Source change requires exact-head CI, owner-signed Elite deploy, no-send handshake PASS after release, a NEW consented test and independent recipient inbox authentication evidence. Real outbound delivery remains unverified.',
    },
    {
        id: 'kmj-mail-inbound-quarantine-pilot-20261124',
        title: 'KMJ Mail: signed inbound pilot and encrypted quarantine',
        state: 'active',
        detail: 'PR #1123 implements signed single-recipient intake and encrypted quarantine. Follow-up source adds separately gated plain-text publication to an additive owner-scoped External Inbox table, real sender addresses, search, read state, unverified sender labels and explicit compose-to-sender. Existing internal sender foreign keys remain unchanged. A separate default-off pilot gate extracts plain text from a bounded two-part multipart/alternative message, never rendering HTML. Nested MIME and attachments remain quarantined; no production routing enabled.',
        evidence:
            'Exact-head CI and independent security review pending. Existing MX and info@ forwarding remain unchanged. Before activation, require reviewed key and retention controls, staging receipt, MIME and attachment security, mailbox integration and real external receipt.',
    },
    {
        id: 'kmj-owner-team-mail-center-20261122',
        title: 'KMJ Native Mail: independent owner/staff inbox, threads and drafting',
        state: 'active',
        detail: 'New first-party private KMJ Mail source uses PostgreSQL-backed Inbox/Sent/Drafts/Trash, threaded internal messages, unread state, search, send/reply, reversible trash, verified owner access and an owner-approved internal staff grant/revoke ledger separate from customer organization membership. No Gmail integration. External Internet mail remains gated until independent MX/inbound and outbound receipt validation.',
        evidence:
            'Exact-head PHP/TypeScript/PostgreSQL CI, migration rollback, cross-user mailbox isolation and authenticated owner/staff browser QA pending. No Gmail OAuth, imported Gmail, external inbound, arbitrary SMTP relay, paid service or production cutover from this source branch.',
    },
    {
        id: 'owner-directory-simple-confirm-selected-delete-20261122',
        title: 'Owner Customers: easy single and selected batch deletion',
        state: 'active',
        detail: 'Source-only customer directory UX uses one browser confirmation for individual deletion and page-scoped select-all/checkbox selection for 1-15 explicitly chosen customers. Two or more customers use a bounded owner/password/passkey-gated atomic batch transaction; an unsafe link or missing account rolls the entire selection back. There is no filter-wide unverified cleanup, no deletion of shared organizations or licensed customer records.',
        evidence:
            'New PHP access-control and all-or-nothing rollback tests. Exact-head CI, security review, owner-approved signed Elite release and authenticated browser click verification required before claiming live.',
    },
    {
        id: 'kmj-premium-transactional-email-suite-20261122',
        title: 'KMJ-branded customer email suite: welcome, orders, payments and service notices',
        state: 'active',
        detail: 'Source-only: premium responsive HTML plus plain text with official locked logo; existing signed verification/reset mail preserved. Ten event-specific variants including welcome after verified account and order request/confirmation/cancellation through persisted commerce outbox; payment receipts require independently enabled owner flag and confirmed facts. Queued after commit and default-off to avoid unintended customer messages.',
        evidence:
            'PR #1005 exact-head CI and auth regression required; owner-approved signed Elite release, actual verification/reset inbox delivery, SPF/DKIM/DMARC and protected activation still pending. Not live, no mail queue/DNS/customer mutation.',
    },
    {
        id: 'owner-customer-account-signup-graph-delete-20261122',
        title: 'Owner Customers: complete private signup data deletion',
        state: 'active',
        detail: 'Owner-only single-customer deletion now removes user authentication, customer profile, reset tokens, sessions, memberships and an empty sole-member signup organization together. Shared organizations, active providers, orders, licenses, audit/issuer references and unknown foreign links block the operation without partial data loss. Authenticated delete retains explicit typed confirmation.',
        evidence:
            'Source candidate only. Exact-head CI, independent security review, full Elite release and authenticated browser QA required before claiming LIVE. This does not run bulk cleanup.',
    },
    {
        id: 'owner-directory-contact-validation-20261122',
        title: 'Owner customer contact editing: trim names and validate required profile fields',
        state: 'active',
        detail: 'Source-only customer directory fix: validate trimmed names before saving, require nonblank phone and country when an existing profile submits those fields, and let legacy users without a profile edit their name without sending hidden empty inputs. Does not change account deletion, verification or license permissions.',
        evidence:
            'Regression tests for whitespace/short names, nonnullable contact values and profileless customer edits. Exact-head CI, independent review and protected Elite deployment remain required; no production data mutation by this source change.',
    },
    {
        id: 'owner-directory-guarded-management-20261122b',
        title: 'Owner customer directory: edit, verification filters and guarded delete',
        state: 'active',
        detail: 'Super Admin account directory source includes verified/unverified filters, individual profile and contact edits, and explicit single-account deletion protected against owner identities and linked business records, with transaction/audit controls. No bulk deletion or email verification privilege override.',
        evidence:
            'Source-only candidate. Exact CI, security review, guarded Elite approval and authenticated UI click testing required before claiming this feature live.',
    },
    {
        id: 'unverified-signup-profile-org-audit-20261122',
        title: 'Accounts: second-stage privacy-safe unverified signup linkage audit',
        state: 'active',
        detail: 'Source-only read-only operator command aggregates email-unverified signup profile ownership, sole-owner organization membership and possible commercial organization/user references. Both seven-day and all-age cohorts can be inspected without revealing user names, email, IDs or tokens. The report explicitly refuses to authorize deletion, because cross-service licensing identity and backup/restore must be reviewed separately.',
        evidence:
            'Owner-readonly baseline: 58 users, 2 verified, 56 unverified, 29 aged at least seven days. PR #987 passed 9/9 CI and was owner-reviewed; transplanted to current main after a protected merge conflict. Fresh exact-head CI and independent review required. No production database mutation or user deletion.',
    },
    {
        id: 'auth-brand-owner-profile-dropdown-20261122',
        title: 'Auth logo and owner account profile/logout menu',
        state: 'active',
        detail: 'Source-only UI fix: sign-in, registration and all shared auth pages use the existing locked horizontal KMJ TECHNO logo instead of the tiny glyph. Super Admin Command Center and all owner module headers use accessible profile dropdowns, reusing the existing Settings and explicit POST Logout menu.',
        evidence:
            'Screenshot-reported defects; source regression checks. Requires exact-head CI and protected Elite release before any live claim.',
    },
    {
        id: 'owner-licensing-register-pagination-20261122',
        title: 'Owner Licensing Hub: searchable compact registers and accessible license forms',
        state: 'active',
        detail: 'Source-only UI fix for the excessive owner-page scroll: ten-row paginated issuer organizations with search, ten-row paginated product entitlements and lifecycle audit, accessible previous/next controls, and an expandable embedded Apps/Keys/SDK workspace. The existing registered developer workflow stays in the one owner Hub; the release never changes signed issuance, account-cleanup permissions, entitlement scope, or backend limits.',
        evidence:
            'Screenshot-led review and new static regression gate; exact-head CI and owner authenticated browser acceptance pending. Not live until protected Elite release and migration receipt are independently verified.',
    },
    {
        id: 'single-kslp-customer-licenses-devices-20261122',
        title: 'Single Licensing Hub: verified customer products, licenses and masked device history',
        state: 'active',
        detail: 'Source-only verified-account customer Licensing Hub uses the same KSLP commercial tables as owner and developer workspaces, with membership-scoped organization entitlements and license records, readable expiry/grace, aggregate activation counts and existing entitlement-aware downloads. No device identity, plaintext keys or cross-tenant selection reaches the browser. Transfers, paid key issuance and reseller balances remain separate unapproved workflows.',
        evidence:
            'Customer workspace query, verified Inertia route, unified sidebar entry, premium page, cross-tenant negative tests. Not signed, staged, deployed, or a claim of full AuthSP workflow parity.',
    },
    {
        id: 'owner-one-command-release-helper-20261122',
        title: 'Owner release: one short command instead of a pasted multi-block script',
        state: 'active',
        detail: 'Source-only: scripts/operations/owner-release-main-platform.sh takes only the exact candidate SHA, derives the live release from the current symlink, verifies five pinned helper hashes before running any of them, then runs stage, storage switch, materialize, recovery and the owner approval, and waits for the separate guarded activation before migrating. It never activates production itself and refuses a wrong host, an already-live SHA and a malformed argument. Replaces long pastes that were being corrupted by a dropping SSH connection.',
        evidence:
            'Local contract tests and exact-head CI only; not yet exercised on the Elite host. The helper hashes it pins must be updated whenever a pinned helper changes.',
    },
    {
        id: 'modelfabric-github-catalog-shape-20261122',
        title: 'ModelFabric: GitHub catalog errors show response shape only',
        state: 'active',
        detail: 'Source-only diagnostic: when the GitHub Models catalog is not a JSON list, the provider error now carries the content type, JSON type and top-level key names (never values or body text) so the cause can be fixed from evidence instead of guessing.',
        evidence:
            'Unit test pins the shape code; exact-head CI only. Not deployed.',
    },
    {
        id: 'modelfabric-github-catalog-accept-20261122',
        title: 'ModelFabric: GitHub Models catalog request uses the documented Accept header',
        state: 'active',
        detail: 'Source-only fix: the GitHub Models catalog read now sends Accept application/vnd.github+json as the GitHub REST docs specify, because the connected provider reported invalid_catalog with the generic JSON header. This is a hypothesis until the live connection test passes after a release.',
        evidence:
            'Unit test pins the header; exact-head CI only. Not deployed and not yet proven against the live GitHub catalog.',
    },
    {
        id: 'release-center-live-status-20261122',
        title: 'Release Center phase 3a: advisory live status for Main Platform',
        state: 'active',
        detail: 'Source-only: the read-only Release Center shows, for Main Platform only, this server\'s own deployed SHA and the root preflight receipt state (ready, already live, blocked or no fresh receipt). It is labelled advisory: it is not proof of a release, cannot start one, and other projects stay "not connected". No auto-stage and no approval path were added.',
        evidence:
            'Feature test (advisory fields, degrades to unavailable without a receipt, no entry for other projects), tsc and exact-head CI only. Not deployed and not yet viewed in a browser by the owner.',
    },
    {
        id: 'release-installer-v4-broker-log-20261123',
        title: 'Evidence installer v4: replaces only the known earlier prepare broker with the logging version',
        state: 'active',
        detail: 'The owner installer is pinned to the merge commit that adds the helper log. It may replace the prepare broker only when the installed bytes match the exact earlier reviewed hash.',
        evidence:
            'Offline installer tests and exact-head CI only. Not run on Elite yet.',
    },
    {
        id: 'prepare-broker-helper-log-20261123',
        title: 'Prepare broker keeps the helper output in a root-only log and names the failed step',
        state: 'active',
        detail: 'The first Ops click run failed in the helper after four seconds and the output was thrown away. The broker now stores a bounded root-only log and shows only the fixed BLOCKED marker and exit code in the Ops status.',
        evidence:
            'Offline broker tests and exact-head CI only. Needs a new owner install on Elite to take effect.',
    },
    {
        id: 'staging-auto-advance-after-green-ci-20261123',
        title: 'Staging ref advances by itself after green CI, so the one-click flow stops sticking',
        state: 'active',
        detail: 'After every verification job passes on a main push, the staging-approved ref is fast-forwarded to that exact commit. It is never forced. The owner can stop it by setting KMJ_STAGING_AUTO_PROMOTION to off. Production approval, attestation and activation stay owner gated.',
        evidence:
            'Contract tests and exact-head CI only. The first real advance has not run yet.',
    },
    {
        id: 'release-installer-v3-prepare-broker-20261123',
        title: 'Evidence installer v3: installs the release prepare broker with its own timer approval flag',
        state: 'active',
        detail: 'The owner installer is pinned to a newer exact merge commit and adds the prepare broker and its units. The prepare timer is enabled only by a separate explicit flag.',
        evidence:
            'Offline installer tests and exact-head CI only. Not run on Elite yet.',
    },
    {
        id: 'ops-release-prepare-click-20261123',
        title: 'Ops release prepare click: owner intent for the root prepare broker',
        state: 'active',
        detail: 'The owner Ops page shows the verified main head and broker status and can queue one prepare intent with two explicit attestations. The intent is never an approval or an activation.',
        evidence:
            'Feature tests and exact-head CI only. Broker not installed on Elite; the click has not run a real release.',
    },
    {
        id: 'release-prepare-broker-20261123',
        title: 'Release prepare broker: root intent broker that runs the pinned owner helper in bounded modes',
        state: 'active',
        detail: 'Source only. A one-shot owner intent makes root re-verify main head, exact-head CI and the pinned helper digest, then run the helper in prepare-only mode and migrate once the candidate is live. Never activates production.',
        evidence:
            'Offline tests with doubled network and helper, and exact-head CI only. Not installed or run on Elite.',
    },
    {
        id: 'release-helper-split-modes-20261123',
        title: 'Release helper split modes: prepare-only and post-activation migrate',
        state: 'active',
        detail: 'The owner release helper can stop right after the owner approval and run the live-candidate migration later, so no terminal has to wait for activation. Default behaviour is unchanged.',
        evidence:
            'Static and argument contract tests and exact-head CI only. Not run on Elite.',
    },
    {
        id: 'mail-logo-trim-20261123',
        title: 'Email logo trim: larger tagline using a lossless crop of the approved lockup',
        state: 'active',
        detail: 'Emails now use an email-only copy of the approved lockup with its empty margin removed, rendered at 440px (320px mobile). The canonical logo file is unchanged.',
        evidence:
            'Pixel-identical crop test and exact-head CI only. Not deployed; no real inbox render checked yet.',
    },
    {
        id: 'release-evidence-installer-v2-20261123',
        title: 'Evidence installer v2: adds the rehearsal workspace helper with a bounded atomic upgrade',
        state: 'active',
        detail: 'Updated owner installer pinned to a newer exact merge commit. It adds the rehearsal workspace helper and may atomically replace only the one previously installed runner whose exact earlier digest it knows; any other differing file is still refused.',
        evidence: 'Offline tests and exact-head CI only. Not run on Elite yet.',
    },
    {
        id: 'release-rehearsal-workspace-20261123',
        title: 'Release rehearsal workspace: disposable database and secret-free code-tree copies',
        state: 'active',
        detail: 'Source-only root helper that copies the previous and candidate code trees without any env file, cached config, storage or symlink, creates a loopback-only non-superuser disposable database stamped with a random attestation nonce, writes the root-protected rehearsal config, and cleans everything up afterwards. It never touches production databases, releases, approvals or the live pointer.',
        evidence:
            'Unit tests and exact-head CI only. Not installed or run on Elite. Elite has PHP 8.4, psql, local PostgreSQL 16 and rsync; the real rsync filter test is skipped where rsync is absent.',
    },
    {
        id: 'release-evidence-installer-20261122',
        title: 'Pinned owner installer for the release evidence collectors and admission broker',
        state: 'active',
        detail: 'Source-only owner installer pinned to an exact merge commit. It installs root-owned collector and broker files, requires the private gate copy to be byte-identical to the installed trusted gate, creates private state directories, and enables only the admission broker timer when the owner passes the explicit flag. It never starts the production release unit, writes an approval or an admission.',
        evidence:
            'Offline tests and exact-head CI only. A first owner run stopped fail-closed before installing because the broker state parent directory did not exist yet; the installer now creates it. Not yet installed on Elite; the rollback rehearsal still needs an owner-provisioned disposable database config.',
    },
    {
        id: 'release-collect-all-and-broker-units-20261122',
        title: 'Release evidence runner and admission broker units, plus intent cleanup',
        state: 'active',
        detail: 'Source-only owner-invoked runner that collects every non-owner receipt for the current protected approval in a fixed order from the approval file alone, and fixed systemd units for the admission broker that cannot start a release. The broker now removes each processed intent so a stale request can never block a retry.',
        evidence:
            'Unit tests and exact-head CI only. Nothing is installed on Elite yet; the pinned installer is the next slice.',
    },
    {
        id: 'ops-release-admission-intent-20261122',
        title: 'Ops: owner request for release admission with an explicit authenticated-QA attestation',
        state: 'active',
        detail: 'Passkey-gated Ops action that writes a short-lived admission intent only while the fixed root preflight is waiting for admission evidence, and only with the owner attestation that authenticated QA was completed. It never writes the admission, approves a release or deploys; the root broker re-verifies every receipt.',
        evidence:
            'Feature tests and exact-head CI only. The root broker and collectors are not installed on Elite, so one-click release is not proven end to end.',
    },
    {
        id: 'release-admission-broker-20261122',
        title: 'Release admission broker: root writes the gate admission only from real receipts and an owner intent',
        state: 'active',
        detail: 'Source-only, install-opt-in root broker. After an owner-authenticated intent it re-verifies the protected approval, live predecessor and every collector receipt, mints the authenticated-QA receipt only from the owner attestation in that intent, and writes the per-release admission file with no clobber. It starts no unit and changes no approval or pointer.',
        evidence:
            'Unit tests (including the real gate decision accepting the result) and exact-head CI only. Not installed; the web app does not yet write this intent, so one-click activation is still not proven end to end.',
    },
    {
        id: 'release-collector-public-qa-migration-storage-20261122',
        title: 'Release collectors 5 and 6: public HTTP smoke and derived migration-storage receipt',
        state: 'active',
        detail: 'Source-only. The public QA collector smoke-tests fixed public routes on the staged origin for one final 200 and the exact deploy SHA without redirects; it is not a browser or viewport test. The migration-storage receipt is derived only when valid rollback-rehearsal and disposable-restore receipts both exist for the same SHA and predecessor, per the owner-accepted definition; it inspects no live storage layout.',
        evidence:
            'Unit tests and exact-head CI only. Not installed or run on Elite. Authenticated QA remains an owner passkey click and is not built.',
    },
    {
        id: 'release-collector-rollback-rehearsal-20261122',
        title: 'Release collector 4: rollback-rehearsal receipt from the isolated rehearsal',
        state: 'active',
        detail: 'Source-only collector that runs the existing isolated migrate/rollback rehearsal as the project user against an owner-provisioned disposable database, accepts it only when every required marker passes and none fail, and issues only the rollback-rehearsal receipt. Storage continuity is not covered, so no migration-storage receipt is issued.',
        evidence:
            'Unit tests and exact-head CI only. Not installed or run on Elite; the owner must provision the disposable database config before it can run.',
    },
    {
        id: 'release-collector-backup-restore-20261122',
        title: 'Release collectors 2 and 3: backup-witness and disposable-restore receipts',
        state: 'active',
        detail: 'Source-only collector that re-verifies, read-only, the root-protected pre-deploy witness (bound to the exact SHA and live predecessor), recomputes the bundle SHA-256, and requires the existing uploads restore verifier to pass before writing private receipts. It runs no backup, restores nowhere live and touches no approval or pointer.',
        evidence:
            'Unit tests and exact-head CI only. Not installed or run on Elite. The PostgreSQL restore claim comes from the existing exact-release recovery run that publishes the witness; this collector does not re-run it.',
    },
    {
        id: 'release-collector-staging-origin-20261122',
        title: 'Release collector 1: staging-origin exact-SHA receipt',
        state: 'active',
        detail: 'Source-only collector that reads the fixed staging HTTPS origin with no redirects, requires one final 200 and exactly one deploy-SHA header equal to the approved SHA, and writes a private root-owned receipt for the admission logic. It is not installed, deploys nothing and touches no production data, approval or pointer.',
        evidence:
            'Unit tests and exact-head CI only. Not installed on Elite and not run against the real staged origin; staging currently serves an older SHA, so the receipt will not pass until an owner-approved staging deploy.',
    },
    {
        id: 'release-receipt-store-20261122',
        title: 'Release receipt store: strict root-protected reader for evidence receipts',
        state: 'active',
        detail: 'Source-only, read-only reader that accepts an evidence receipt only from a single-link regular file owned by the trusted uid, mode 0600 or stricter, in a non-writable directory, with strict JSON, and feeds the pure admission logic. It never writes a file or creates an admission.',
        evidence:
            'Unit tests and exact-head CI only. No collector, broker or admission file exists yet; one-click activation stays blocked until they do.',
    },
    {
        id: 'release-admission-receipts-20261122',
        title: 'Release admission receipts: pure fail-closed receipt-to-admission logic',
        state: 'active',
        detail: 'Source-only module that derives the gate admission flags solely from fresh, exact-SHA, passing evidence receipts and the literal owner authorization, with tests that feed the result to the real gate decision. It reads, writes and runs nothing.',
        evidence:
            'Unit tests and exact-head CI only. No collector, broker or admission file exists yet; one-click activation stays blocked until they do.',
    },
    {
        id: 'release-admission-collector-design-20261122',
        title: 'Release admission collector: design for real evidence behind one-click release',
        state: 'active',
        detail: 'Design document only: maps each flag of the fixed gate admission file to a fresh exact-SHA receipt from a fixed root collector (staged origin, owner and public QA, backup witness, disposable restore, rollback rehearsal, migration and storage continuity), with the owner passkey click as the only source of the standing authorization. It changes no gate and installs nothing.',
        evidence:
            'Document review and exact-head CI only. No collector, receipt or broker change exists yet; one-click activation stays blocked until they do.',
    },
    {
        id: 'release-helper-approval-0600-pin-20261122',
        title: 'Owner release helper: pin the private (0600) approval writer',
        state: 'active',
        detail: 'Source-only: the owner release helper now pins the kmj-codebridge approval writer that creates the release approval file private (0600). The autopublish gate, readiness receipt and one-click broker reject any group or world bit, so the previous 0644 file always read as an invalid approval. The gate itself is unchanged.',
        evidence:
            'Observed on KMJ-elite: with the file at 0600 the Supervisor still reported the approval ready and the readiness receipt moved from an invalid-approval block to a correct staging-drift block. The new helper is not yet run; the one-click request is not yet proven end to end.',
    },
    {
        id: 'release-readiness-publisher-installer-20261122',
        title: 'Release readiness publisher: pinned owner installer (source only)',
        state: 'active',
        detail: 'Source-only: a SHA-pinned, root-only, no-overwrite installer for the read-only readiness publisher and its timer, with an inspect mode and an explicit flag to enable only that timer. Until the owner runs it, the Ops page keeps showing no trusted root receipt and the activation request button stays disabled.',
        evidence:
            'Offline negative tests, a dedicated workflow and exact-head CI only. Not run on Elite; no receipt produced yet.',
    },
    {
        id: 'release-readiness-publisher-units-20261122',
        title: 'Release readiness publisher: systemd units (source only)',
        state: 'active',
        detail: 'Source-only: a oneshot service and a 30 second timer template for the existing read-only root readiness publisher, so the Ops page can later show a fresh receipt instead of "no trusted root receipt". The service runs only the fixed publish mode, writes only the receipt directory, cannot start the release unit and treats a blocked decision as a published result, not a failure. Nothing is installed or enabled by this change.',
        evidence:
            'Static unit tests and exact-head CI only. Not installed on Elite, not enabled, no receipt produced yet.',
    },
    {
        id: 'release-center-nav-link-20261122',
        title: 'Release Center: sidebar link under Operations',
        state: 'active',
        detail: 'Source-only: the owner navigation and the Command Center list now link to the read-only Release Center page, which previously could only be reached from the System Status page. No new capability, route or permission.',
        evidence: 'tsc, vp fmt and exact-head CI only. Not deployed.',
    },
    {
        id: 'release-contract-attestations-20261122',
        title: 'Release Center: staging QA and restore attestation names in release contracts',
        state: 'active',
        detail: 'Source-only: release contracts may now name a staging QA probe and a restore probe, and any contract whose release can change data must name a restore probe. The Release Center list shows both, or "not declared". These are names only: nothing runs a QA or a restore and nothing is proven by them.',
        evidence:
            'Offline validator tests, a Feature test of the list fields, tsc and exact-head CI only. Not deployed.',
    },
    {
        id: 'release-center-list-20261122',
        title: 'Release Center phase 2: read-only /operator/release-center list',
        state: 'active',
        detail: 'Source-only: a platform-owner page (passkey gated, GET only) that lists the checked-in release contracts: stage gate, smoke and health probes, rollback, data risk, signing, the owner-passkey approval and the required CI checks. Contracts that fail the safety checks (relaxed approval, wrong filename, oversize, broken JSON) are listed by file name only. It cannot stage, approve or release anything and shows live status as not connected.',
        evidence:
            'Feature tests (owner and guest access, valid and invalid contracts, GET-only, committed contracts load), tsc and exact-head CI only. Not deployed and not yet viewed in a browser by the owner.',
    },
    {
        id: 'release-contracts-validator-20261122',
        title: 'Release Center phase 1: deny-by-default release contracts and validator',
        state: 'active',
        detail: 'Source-only: a versioned release contract (named gates and probes, required CI checks, data risk, owner-passkey approval, signing) for Main Platform and CodeBridge, and a strict validator that rejects unknown keys, commands, paths, duplicate keys, a relaxed approval, a non-main branch and any repository outside kmjtechno. Required check names were read from the real check runs of each repository main head. Nothing reads or acts on these contracts yet.',
        evidence:
            'Offline negative tests in a dedicated workflow and exact-head CI only. No release, stage or approval is executed or changed, and the Release Center page does not exist yet.',
    },
    {
        id: 'universal-release-center-design-20261122',
        title: 'Release Center: design for one one-click release system across KMJ projects',
        state: 'active',
        detail: 'Design document only: one release contract per project, three stages (auto stage and test, one owner passkey approval, auto release with health and rollback), adapters per project kind and a phased plan that starts with Main Platform and CodeBridge. The owner approval stays the only release gate; nothing is implemented, installed or approved by it.',
        evidence:
            'Docs-only change with exact-head CI. The Ops one-click activation is installed but not yet proven end to end, and Windows kinds need a code-signing certificate that does not exist yet.',
    },
    {
        id: 'modelfabric-local-routes-design-20261122',
        title: 'ModelFabric: design for owner-operated local routes (public HTTPS hostname, no SSRF exception)',
        state: 'active',
        detail: 'Design document only: a local model is reached through an owner-run tunnel with a public HTTPS hostname so the SSRF guard stays unchanged, plus an owner attestation, a concurrency limit, a timeout and a daily cap that fail closed. No code, endpoint or model is approved by it.',
        evidence:
            'Docs-only change with exact-head CI. Nothing is implemented and no local model exists yet.',
    },
    {
        id: 'elite-activation-broker-installer-20261122',
        title: 'Elite activation broker: pinned owner installer (one click needs the broker installed)',
        state: 'active',
        detail: 'Source-only: a root installer for the already reviewed owner activation-intent broker (#965). It fetches only the exact reviewed commit, installs without overwrite, refuses to run without the autopublish gate and the intent inbox, and enables the broker timer only with an explicit --enable-timer flag. It never starts the production release unit, writes an approval or switches LIVE.',
        evidence:
            'Offline unit tests in a dedicated workflow and exact-head CI only. Not installed on Elite, so the Ops page one-click activation is not yet usable and no release was activated by it.',
    },
    {
        id: 'modelfabric-error-help-20261122',
        title: 'ModelFabric: plain-language help under each provider error',
        state: 'active',
        detail: 'Source-only, frontend only: a provider card that shows a last error code now also says what it means and what to do (rejected key, rate limit, outage, and for an invalid model catalog the models:read token permission hint). Static copy only; no provider is contacted and routing is unchanged.',
        evidence:
            'Static check and exact-head CI only. Not deployed and not yet verified in a browser by the owner.',
    },
    {
        id: 'modelfabric-token-private-warning-20261122',
        title: 'ModelFabric: token form no longer defaults into a private-source token that cannot route',
        state: 'active',
        detail: 'Source-only, frontend only: Private source defaults to on only when at least one private-source route exists, and a visible warning appears when it is ticked while none does (such a token would answer NO_FREE_ROUTE_AVAILABLE for every request). Found from an owner screenshot of the live page; routing is unchanged.',
        evidence: 'Static check and exact-head CI only. Not deployed.',
    },
    {
        id: 'modelfabric-todo-panel-20261122',
        title: 'ModelFabric: "To do today" panel on the Overview tab',
        state: 'active',
        detail: 'Source-only, frontend only: the Overview tab lists what needs the owner now or soon (expired approvals that are no longer routed, approvals and tokens expiring within 7 days, unhealthy providers, healthy providers with no approved model) with one button each. It only reads data the page already receives; routing and approvals are unchanged.',
        evidence:
            'Static check and exact-head CI only. Not deployed and not yet verified in a browser by the owner.',
    },
    {
        id: 'modelfabric-connect-guide-20261122',
        title: 'ModelFabric: copy-ready Connect guide on the API tokens tab',
        state: 'active',
        detail: 'Source-only, frontend only: the API tokens tab now shows Base URL, model (modelfabric-auto) and API key with copy buttons plus Python SDK and curl snippets, pre-filled with the one-time token only while it is on screen. Nothing is stored in the browser and routing is unchanged.',
        evidence:
            'Static check and exact-head CI only. Not deployed and not yet verified in a browser by the owner.',
    },
    {
        id: 'modelfabric-sticky-sessions-20261122',
        title: 'ModelFabric: sticky sessions keep a conversation on the route that last answered it',
        state: 'active',
        detail: 'Source-only: an optional X-ModelFabric-Session header (opaque id, 30 minute memory, hashed with the organization) moves the last answering route to the front of the already-admitted plan. Evidence, cooldowns, owner caps and credit caps are still checked on every request, so stickiness can never admit a route, and a missing or malformed id changes nothing.',
        evidence:
            'Feature test (preference stored on success, malformed id ignored, 503 still returned with no provider call once evidence is gone), static check and exact-head CI only. Not deployed.',
    },
    {
        id: 'modelfabric-openai-sse-streaming-20261122',
        title: 'ModelFabric: OpenAI-compatible streaming (stream=true) for IDE and SDK clients',
        state: 'active',
        detail: 'Source-only: the OpenAI-compatible endpoint accepts stream=true instead of returning 400. Routing, evidence admission, cooldowns and caps still run to completion first, so a failure stays a normal JSON error (NO_FREE_ROUTE_AVAILABLE is still 503); the verified answer is then replayed as chat.completion.chunk events ending in [DONE]. Compatibility streaming, not token-by-token provider streaming.',
        evidence:
            'Feature test (SSE shape, reassembled text, one provider call, caller model ignored, 503 stays JSON), static check and exact-head CI only. Not deployed.',
    },
    {
        id: 'modelfabric-credit-limited-tier-20261122',
        title: 'ModelFabric: credit-limited approvals with an enforced daily cap (ADR-004 rev 2)',
        state: 'active',
        detail: 'Source-only: an owner approval can now be credit-limited. It needs the owner hard-cap attestation (the provider cannot bill beyond the credits) and a KMJ-side daily request cap that request validation enforces together (no raw DDL: migration policy). The gateway skips such a route at its cap, fails closed without one and sinks it behind other routes at 80%. Renewal needs a fresh attestation; bulk approval and auto-approve rules stay free-only and reset the class.',
        evidence:
            'Feature tests (validation, fail-closed missing cap, cap, 80% sink, renewal, bulk reset), static checks and exact-head CI only. Not deployed, no credit-limited model is approved and no provider was called.',
    },
    {
        id: 'adr-004-rev2-credit-and-local-20261122',
        title: 'ADR-004 revision 2: credit-limited cloud routes and owner-operated local routes',
        state: 'active',
        detail: 'Policy document only, owner-directed: credit-limited cloud routes become admissible under hard-cap rules (no overage possible, own usage counter, expiring evidence) and owner-registered local endpoints are no longer prohibited. Paid fallback stays prohibited and NO_FREE_ROUTE_AVAILABLE stays. No routing code changes: credit and local routes need their own reviewed slices.',
        evidence:
            'Docs-only change with exact-head CI; nothing deployed and no new route is admitted yet.',
    },
    {
        id: 'unverified-cleanup-json-org-reference-20261122',
        title: 'Unverified cleanup: fail closed on unknown JSON organization references',
        state: 'active',
        detail: 'Source-only safety hardening: JSON and JSONB fields whose names imply an organization or tenant reference can contain nested UUID strings. The cleanup eligibility preview now rejects such unreviewed reference shapes instead of treating them as incapable of holding an organization ID. A failed safety preview never grants deletion permission; existing owner-only cleanup flag and exact cohort confirmation remain unchanged.',
        evidence:
            'PostgreSQL JSONB negative regression test and hosted exact-head CI required. No cleanup approval, account deletion, release or live schema reconciliation is implied by this source change.',
    },
    {
        id: 'unverified-cleanup-empty-signup-org-20261122',
        title: 'Unverified-account cleanup: removable when the only link is an empty signup organization',
        state: 'active',
        detail: 'Source-only policy change in the guarded owner cleanup: an old unverified account whose only links are a sole-owner organization that no other table references, plus its own signup contact profile, becomes eligible; purge removes that empty organization with it. Any license, order, subscription, outbox, audit or extra-member reference keeps the account protected. Still behind the owner flag, a hash-confirmed preview and the owner click.',
        evidence:
            'Feature tests and exact-head CI only; production audit of 29 old accounts showed all had a sole-owner organization and one organization had a license row. Not deployed and nothing deleted.',
    },
    {
        id: 'modelfabric-guided-providers-20261122',
        title: 'ModelFabric: guided connect cards for GitHub Models, Cerebras and NVIDIA',
        state: 'active',
        detail: 'Source-only UI: the provider connect page gets guided key cards for GitHub Models, Cerebras and NVIDIA NIM next to Groq, Gemini and Mistral. They only open each provider key page; keys are stored by the existing encrypted flow, and no model is routable without owner evidence.',
        evidence:
            'Static and type checks plus exact-head CI only; not deployed, and no provider key was created or used.',
    },
    {
        id: 'modelfabric-hf-credit-copy-20261122',
        title: 'ModelFabric: correct the Hugging Face free-credit wording',
        state: 'active',
        detail: 'Source-only copy fix: the Hugging Face docs checked on 2026-11-22 list no included monthly inference credits for Free accounts (PRO and Team accounts get credits; Free accounts must buy them), so the connect card no longer promises a free monthly credit. Hugging Face models stay unapproved unless a pricing page shows one as free.',
        evidence:
            'Wording change only; exact-head CI only, not deployed. The pricing page was read on 2026-11-22 and can change.',
    },
    {
        id: 'modelfabric-github-models-20261122',
        title: 'ModelFabric: GitHub Models provider (allowlist only)',
        state: 'active',
        detail: 'Source-only: GitHub Models is added as a provider preset. Discovery reads its separate read-only catalog list and never sends a prompt. It has no free proof in the API, so a model is routable only after an owner attestation or auto-approve rule, like Groq and Gemini.',
        evidence:
            'Feature and static tests with faked HTTP; exact-head CI only, not deployed and no real GitHub token or request was used.',
    },
    {
        id: 'modelfabric-auto-approve-rules-20261122',
        title: 'ModelFabric: one owner rule auto-approves matching free chat models',
        state: 'active',
        detail: 'Source-only: the owner attests once that models matching a narrow pattern (at least 10 literal characters, at most 50 matches) are free today on an allowlist provider, and the six-hourly refresh approves matching new models as ordinary expiring evidence until the rule expires (30 days at most, one-click renew). Image, audio, live and embedding models are never included, a revoked model is never revived, revoking a rule revokes exactly the models it approved, and every step is audited.',
        evidence:
            'Feature and static tests only; exact-head CI only, not deployed, and no real provider was called.',
    },
    {
        id: 'modelfabric-huggingface-token-shape-20261122',
        title: 'ModelFabric: accept the real Hugging Face access token format',
        state: 'active',
        detail: 'Source-only fix from the first real sign-in: Hugging Face answered the token exchange with HTTP 200, but the strict token-shape check rejected the access token. The check now accepts any printable, whitespace-free token up to 4096 characters. A failure reports only the HTTP status, the provider short OAuth error code or a coarse reason (no access token, or the token length), never the response body or the token.',
        evidence:
            'Feature and static tests with faked HTTP; exact-head CI only. Not proven against the real Hugging Face service until the owner retries Connect Hugging Face after deployment.',
    },
    {
        id: 'modelfabric-connect-in-place-20261122',
        title: 'ModelFabric: connect OpenRouter and Hugging Face from the ModelFabric page',
        state: 'active',
        detail: 'Source-only: the one-click OpenRouter and Hugging Face sign-ins can now be started from the ModelFabric Providers panel and return to that page instead of the CodeBridge provider page; the Hugging Face free-account attestation moves with it. A failed Hugging Face token exchange now reports only the HTTP status and the provider short OAuth error code, never the response body or a token, so the cause can be diagnosed.',
        evidence:
            'Feature and static tests with faked HTTP; exact-head CI only. The first real Hugging Face sign-in failed at token exchange (cause not yet known); this change only improves the diagnostics and has not been proven to fix it.',
    },
    {
        id: 'modelfabric-select-models-20261121',
        title: 'ModelFabric: approve only the models you tick',
        state: 'active',
        detail: 'Source-only: the bulk approval now acts on models the owner explicitly ticks from the provider discovery list instead of every listed model, because a provider list can include paid-only or non-chat models. Server rules are unchanged: models must be in the last discovery, one explicit attestation, maximum 50, audited.',
        evidence:
            'Static test and exact-head CI only; no change to evidence expiry or to which providers can be unlocked.',
    },
    {
        id: 'modelfabric-bulk-evidence-renew-20261121',
        title: 'ModelFabric: approve many models at once and renew evidence in one click',
        state: 'active',
        detail: 'Source-only: for an allowlist provider the owner can approve every listed model (up to 50) with one pricing-page attestation instead of one form per model, and renew expiring evidence for another 30 days with one confirmed click. Models must come from the provider last discovery, both actions need an explicit attestation, are applied in one transaction and audited. Revoked evidence is never revived, and providers without a verified free tier still cannot be unlocked. Evidence still expires after at most 30 days.',
        evidence:
            'Feature and static tests; exact-head CI only. Not a claim that any model is actually free: the owner attests that from the provider pricing page.',
    },
    {
        id: 'elite-oneclick-release-preflight-receipt-20261121',
        title: 'Owner one-click Stage/Verify/Deploy prerequisite: trusted Elite preflight receipt',
        state: 'active',
        detail: 'Source-only P0 issue #945 progress: a fixed KMJ-elite root publisher reports real guarded release-preflight decisions into a root-owned fresh receipt; Laravel refuses forged, stale or contradictory evidence. Owner Ops shows Stage/Verify/Deploy as separate gated steps and can refresh proof in one click. This is read-only, not actual staging, not a trusted deployment broker, and does not create owner approvals or mutate LIVE.',
        evidence:
            'PR #957 adds Python and Laravel negative tests, fixed receipt reader, owner gated UI and exact-head CI. The root publisher still requires separate reviewed installation; independent stage origin, Elite PG+uploads restore, rollback and Supervisor execution remain REQUIRED before real one-click deployment.',
    },
    {
        id: 'modelfabric-huggingface-oauth-20261121',
        title: 'ModelFabric: one-click Hugging Face sign-in',
        state: 'active',
        detail: 'Source-only: Connect Hugging Face uses the documented OAuth code + PKCE flow with a public client described by a metadata document served from this site (oauth/clients/huggingface.json), so no app has to be registered by hand. Only the inference-api scope is requested, the owner must attest the account is a Free account with no payment method (a PRO or pay-as-you-go account could be billed), the token is exchanged server-side and stored encrypted, and reconnecting replaces the key. Models still need per-model price evidence before any request is sent.',
        evidence:
            'Feature and static tests with faked HTTP; exact-head CI only. Not proven against the real Hugging Face service: token lifetime and refresh are not documented, so the first real sign-in, and any reconnect after expiry, are unverified until the owner clicks Connect.',
    },
    {
        id: 'modelfabric-daily-caps-priority-20261121',
        title: 'ModelFabric: owner daily caps and provider priority',
        state: 'active',
        detail: 'Source-only: per-provider owner daily request cap (UTC day, counted from the metadata ledger) and a priority number. A provider at 80% of its cap is deprioritised and at 100% is skipped, so work shifts to another approved provider before the provider itself hits a limit; priority only nudges ties and never overrides task fit or the verified-zero rules. Owner-only, audited. Adds migration 2026_11_21_000400.',
        evidence:
            "Feature and static tests with faked HTTP; exact-head CI only, not deployed, no real provider called. The cap counts attempts this app routed, not the provider's own quota.",
    },
    {
        id: 'modelfabric-dashboard-parity-20261121',
        title: 'ModelFabric: owner Dashboard look and plain-language guidance',
        state: 'active',
        detail: 'Source-only UI rework after owner feedback that the page must match the main Super Admin Dashboard: the same earth hero, compact KPI tiles and red-icon panels, plus a next-step guide, Overview / Free models / API tokens / Activity tabs and plain-language wording (the technical status code stays visible in small print). No routing, evidence or token logic changed.',
        evidence:
            'vp fmt, vp check, tsc and static tests; exact-head CI only. Not yet reviewed in a real browser: layout against the dashboard is unconfirmed until the owner sees it after deploy.',
    },
    {
        id: 'modelfabric-guided-ux-20261121',
        title: 'ModelFabric: guided setup page',
        state: 'active',
        detail: 'Source-only UI rework after owner feedback: a 4-step progress bar (connect, verify, routes, token), provider cards with usable and discovered counts, a model picker fed by the last discovery, a suggested (unverified) pricing page per provider, a required confirmation before saving evidence, grouped route lists with plain-language reasons, and a copy button plus curl example for new tokens. No routing or policy logic changed.',
        evidence:
            'vp fmt, vp check, tsc and static tests; exact-head CI only, not deployed, not yet reviewed in a real browser by the owner.',
    },
    {
        id: 'ops-oneclick-queue-noclobber-20261121',
        title: 'One-click deploy prerequisite: non-overwriting operator request queue',
        state: 'active',
        detail: 'Source-only safety fix for owner Ops actions: the private pending action file now uses same-filesystem atomic create-only publication instead of rename, so a second click cannot silently replace another pending request. Existing role/step-up gates and audit remain unchanged. This does not add a Stage/Verify/Deploy web action, broker, protected approval or live release.',
        evidence:
            'PR #949 regression tests cover preservation of pending requests and dangling-symlink rejection. Exact-head CI must pass before merge; no deployment or production mutation performed.',
    },
    {
        id: 'modelfabric-openai-endpoint-20261121',
        title: 'ModelFabric: OpenAI-compatible endpoint and API tokens for the coding worker',
        state: 'active',
        detail: 'Source-only: /api/modelfabric/v1/chat/completions and /models behind owner-created bearer tokens (SHA-256 hash only, shown once, expiry, revoke, per-token and per-IP throttle). The caller cannot choose a provider or model; routing uses only verified-zero evidence, private-source tokens reach only models with documented no-training handling, streaming is refused and the answer is NO_FREE_ROUTE_AVAILABLE when nothing qualifies. Only metadata is logged. This does not activate the coding worker.',
        evidence:
            'Feature and static tests with faked HTTP; exact-head CI only, not deployed, no real provider called and no worker connected yet.',
    },
    {
        id: 'modelfabric-smart-routing-20261121',
        title: 'ModelFabric: task-aware model choice and pre-emptive limit shifting',
        state: 'active',
        detail: 'Source-only: a rule-based profile (simple, coding, complex) and model-family tiers order the routes the verified-zero planner already admitted, so easy work uses lighter models and hard coding uses stronger ones. Provider-reported remaining quota deprioritises a provider before it runs out, and provider retry-after sets the cooldown. NVIDIA NIM preset added (allowlist only, needs evidence). Research notes and the roadmap are in docs/modelfabric. Tier hints are heuristics and are not benchmarked yet.',
        evidence:
            'Unit and feature tests with faked HTTP; exact-head CI only, nothing deployed, no real provider called, no coding benchmark run.',
    },
    {
        id: 'modelfabric-failover-gateway-20261121',
        title: 'ModelFabric: verified-zero failover, cooldowns, auto-refresh and routing analytics',
        state: 'active',
        detail: 'Source-only, ideas adopted from the MIT-licensed FreeLLMAPI project and reimplemented in Laravel: a gateway walks only routes the verified-zero planner admits, tries at most 3, cools down rate-limited or failing providers, stops routing a rejected key and logs metadata only (no prompt, response or key). Model discovery now refreshes every 6 hours through the read-only catalog call so routes no longer silently go stale, and the owner page shows 24-hour request, success and latency figures.',
        evidence:
            'Feature tests use faked HTTP and cover failover, cooldown skip, rejected key and metadata-only logging; exact-head CI only, nothing deployed, no real provider was called.',
    },
    {
        id: 'modelfabric-verified-zero-router-20261121',
        title: 'ModelFabric & AI: owner page with verified-zero price evidence and route plan',
        state: 'active',
        detail: 'Source-only, roadmap section 15 and ADR-004: the sidebar ModelFabric & AI entry now opens a real owner page. The owner records current, expiring (30 days maximum) price evidence for an exact discovered model on an allowlist provider, and a planner shows which routes qualify or returns NO_FREE_ROUTE_AVAILABLE with per-provider reasons. A separate private-source plan needs documented no-training evidence. Evidence can never unlock a provider with no free tier, and there is no paid or unknown-cost fallback.',
        evidence:
            'Feature tests cover expiry, revocation, non-free providers, undiscovered models and owner-only access; exact-head CI only, nothing deployed, no provider was called and no inference verified.',
    },
    {
        id: 'kslp-atomic-trial-batch-20261121',
        title: 'Licensing Hub: atomic multi-customer trial key batch',
        state: 'active',
        detail: 'Source-only, carved from reviewed draft #897 without its dependency changes: a developer can issue 2 to 10 trial keys in one all-or-nothing transaction with capability, password step-up, reason, quota and rollout checks. Trial only, never a commercial plan; keys are shown once from a session flash and never stored in clear. The one-time flash now also survives the redirect from the developer page to the owner Hub.',
        evidence:
            'Feature tests cover quota rollback, cross-tenant denial and duplicate customers; exact-head CI only, nothing deployed, not full AuthSP parity.',
    },
    {
        id: 'kslp-tenant-device-summary-20261121',
        title: 'Licensing Hub: tenant-scoped device binding totals per key',
        state: 'active',
        detail: 'Source-only, carved from reviewed draft #896: developer key list shows recorded and non-deactivated binding counts and the latest recorded activation, aggregated per license inside the tenant. No device identifiers, hardware hashes or tokens are exposed, and bindings are labelled as not proof of online presence or entitlement.',
        evidence:
            'Feature test asserts tenant isolation and absence of identifiers; exact-head CI only, nothing deployed.',
    },
    {
        id: 'kslp-app-lifecycle-audited-20261121',
        title: 'Licensing Hub: guarded app rename and emergency pause/resume',
        state: 'active',
        detail: 'Source-only, carved from reviewed draft #894: server-authorized app rename/pause/resume on the existing KSLP authority. Product codes stay immutable; tenant capability, recent password step-up, audit reason, issuer and application locks and fail-closed status checks govern changes. A paused application rejects online bootstrap keys and new trial issuance. Already signed offline leases are not revoked instantly by this action.',
        evidence:
            'Negative feature tests cover cross-tenant attempts, stale step-up, paused keys and guarded resume; exact-head CI only, nothing deployed, not full AuthSP parity.',
    },
    {
        id: 'kslp-v1-strict-signed-verifier-20261121',
        title: 'Strict signed KSLP v1 license verifier in PHP and Rust',
        state: 'active',
        detail: 'Source-only hardening carried from the reviewed draft stack: signature-first claim parsing, bounded v1 types, rejection of non-canonical base64url, duplicate JSON members and alternate serialization, with signed negative vectors in PHP and Rust. No route, issuance or entitlement change.',
        evidence:
            'Exact-head CI runs the PHP unit vectors and Rust tests; nothing deployed yet.',
    },
    {
        id: 'single-licensing-hub-navigation-20261121',
        title: 'One Licensing Hub entry in navigation',
        state: 'active',
        detail: 'Source-only navigation change: the separate Sandbox Token Lab entry is removed from the sidebar and owner workspace map and the developer entry is renamed Licensing Hub. The sandbox page stays reachable from inside the Hub and still labels sandbox tokens as non-commercial. No licensing logic, authorization or route changed.',
        evidence:
            'Static navigation and licensing integration tests assert a single entry; no live proof until deployed.',
    },
    {
        id: 'gateway-setup-guardrails-20261121',
        title: 'Razorpay and Cashfree webhook setup guide with Live-mode and wrong-key guardrails',
        state: 'active',
        detail: 'Source-only owner console guide update: Razorpay steps warn to switch Test Mode on first and use Netbanking Success, and Cashfree gets a numbered Test-environment guide (Test keys, endpoint URL, version 2023-08-01, two payment events, no separate secret, 401 and Batch Resend recovery). One-click OAuth connect needs partner status with each provider and is not available to this account.',
        evidence:
            'Static owner payment UX test asserts the guardrails; no live proof until deployed.',
    },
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
        id: 'product-cloud-complete-structured-draft',
        title: 'Complete structured product drafts',
        state: 'verified',
        detail: 'A real zero-cost cloud response stopped at the token limit and produced invalid JSON. PR #622 aligns a concise bounded product schema with an 8000-token budget, requests strict structured output, and refuses any non-stop completion before parsing or applying it. Generated content remains reviewable and unsaved; manual editing limits are preserved.',
        evidence:
            'Owner execution on exact staging source fe4045acd08d50a7438dbfc6fee0610b02e1df50 confirms both HTTP200, usage cost ZERO, finish_reason=stop and PASS_COMPLETE_VALIDATED_ZERO_COST_UNSAVED. All 10 PR checks and staging promotion passed. No product write or production change occurred.',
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
    {
        id: 'codebridge-control-center-release-candidate',
        title: 'CodeBridge customer Control Center release candidate',
        state: 'active',
        detail: 'Tenant-scoped device management, password-confirmed disconnect, accessible dashboard workspaces, OAuth state handling and official CodeBridge branding have passed integrated source and real-browser testing. Production deployment, live agent presence and connected ChatGPT app metadata acceptance remain pending. PR #472 is under review to add fail-closed OAuth consent/PKCE/implicit-login regression checks to the existing frontend CI; static checks are not authenticated production OAuth evidence.',
        evidence:
            'Consolidated Main Platform RC PR #398 head 88182bb149f3001dcdedbd197ed7437d8acc14c6 is based on 81 integration commits across 42 changed files. Prior Claude PR #387 exact-head GitHub Actions Verify Foundation, Platform Runtime, Main Platform CI, License Contract and real-browser UI smoke all passed, as did CircleCI PHP tests, Pint, PHPStan and CodeBridge device-control. Main-target PR #398 found a missing delivery-progress synchronization record; this entry provides accurate ACTIVE status, not a deployed/verified claim. Final PR-head CI, independent auth/tenant review, staging deployment, customer-domain SHA and authenticated live acceptance are still required.',
    },
    {
        id: 'codebridge-hosted-client-onboarding',
        title: 'CodeBridge hosted client onboarding',
        state: 'active',
        detail: 'Native VS Code/Insiders one-click MCP install links are implemented for the customer portal behind CI review; real browser OAuth and production rollout remain unverified. A fail-closed Main Platform MCP proxy adapter now normalizes verified legacy HTTP 200 unauthorized tool errors into HTTP 401 OAuth challenges; production rollout and true IDE OAuth retest remain pending. A tenant-scoped customer device/project directory and one-click Copilot setup links are implemented behind review gates; gateway-sourced live heartbeat and multi-project local onboarding remain pending. Hosted OAuth account linking, browser/Claude client connectivity, pinned one-click Linux/VPS installer bootstrap, a credential-free ChatGPT Desktop marketplace setup download with bundled local OAuth bridge, customer-facing setup guidance, product-specific CodeBridge terms/privacy/support surfaces, a secure allowlisted GitHub bridge, a private Main Platform GitHub credential broker, authoritative pairing gateway discovery, account-authorized device/project grants, the current exact-head one-click runtime pin, guarded development-channel unattended updates, a bounded legacy /agent compatibility proxy for pre-fix enrollments, and a durable PKCE-only Claude public OAuth client that survives stale DCR registration loss are implemented; public Plugins Directory publication and live production rollout remain release gates',
        evidence:
            'Main Platform legacy-OAuth 401 adapter and adversarial proxy regressions are under review; customer-side success is not claimed until staging and production /mcp smoke pass. Customer device listing, tenant-isolated approved pairing counts, and no-GitHub-sign-in UI workflow are included in PR #344 clean successor; live heartbeat and additional local project grants require further implementation and production tests. CodeBridge exact-head commit ff8a64273ce4 passed CodeBridge CI after PR #94 and adds the guarded hourly development auto-update timer; Main Platform /install is pinned to that immutable runtime so fresh devices inherit the authoritative agent-gateway fix, current account/device diagnostics, and development auto-update path; PR #300 merged the authoritative pairing gateway contract and PR #302 merged account-authorized device/project grants; PR #304 adds a POST-only health/poll/result compatibility proxy; PR #308 adds a stable Claude public OAuth client; CodeBridge PR #104 merged the ChatGPT Desktop marketplace and bundled local OAuth bridge; CodeBridge PR #105 added a credential-free personal-marketplace fallback when Codex CLI is unavailable, and PR #106 corrected the personal marketplace path relative to ~/.agents/plugins; this branch syncs that corrected installer into the account dashboard while keeping public Plugins Directory publication as the universal customer one-click gate',
    },
    {
        id: 'codebridge-license-renewal',
        title: 'CodeBridge license renewal',
        state: 'active',
        detail: 'Signed device leases, proof-bound enrollment, authenticated credential rotation/revocation, and real-database concurrency gates are implemented; production exposure and signing configuration remain pending',
        evidence:
            'PR #247 signed renewal + PR #248 hash-only enrollment + PR #249 authenticated credential management and PostgreSQL concurrency verification merged with exact-head CI green',
    },
    {
        id: 'locked-landing-product-portfolio',
        title: 'Locked landing product portfolio',
        state: 'verified',
        detail: 'The locked black-and-red landing receives the governed product portfolio including OmniDesk and CodeBridge, with canonical product-detail routing and lifecycle-gated actions. PR #469 under review adds an image-load-error fallback shared with the locked Super Admin product cards; original artwork and geometry are preserved for valid assets. Pixel-perfect owner visual signoff remains pending.',
        evidence:
            'PR #258 merged as 606ecf279172; staging promotion, exact-SHA deploy, desktop/mobile browser QA and authenticated surface smoke all passed; CodeBridge remains non-commercial until hosted identity, packaging and production security gates pass',
    },
    {
        id: 'p0-locked-width-public-auth-super-admin-url',
        title: 'Locked width and public account entry / Super Admin route',
        state: 'active',
        detail: 'P0 code candidate caps the landing at 1280px while preserving locked artwork and responsive breakpoints, keeps both Login/Register visible on compact mobile, and exposes a named, owner-only password-confirmed /super-admin dashboard alias without removing legacy /operator. This is source work, not live production acceptance.',
        evidence:
            'Candidate P0 PR is under exact-head CI. Production still serves platform-8070dad72c55 and the protected release controller reports readyToActivate=false due to a stale expected-current release. Public registration remains correctly fail-closed until Laravel mail transport is actually activated; no permissions, billing or database changes were made.',
    },

    {
        id: 'p0-real-guest-locked-qa-canonical-owner-route',
        title: 'Guest Login/Register and canonical Super Admin browser acceptance',
        state: 'active',
        detail: 'Candidate PR #528 changes the local six-width browser preview to a signed-out guest for the public landing and a synthetic authorized owner for /super-admin. It checks actually visible and viewport-bounded Login/Register links, truthful registration-paused label, centered 1280px landing, bounded 1520px owner workspace, and the canonical owner route. Staging authenticated smoke also probes /super-admin while preserving /operator.',
        evidence:
            'This remains a source QA candidate pending exact-head checks, protected deployment approval for the actual running production release, external registration email proof, and post-cutover guest/owner live acceptance. No production files, users, payment records or secrets were changed.',
    },
    {
        id: 'admin-product-authority',
        title: 'Admin product authority',
        state: 'active',
        detail: 'Platform-owner product management now binds lifecycle, public visibility, artwork, purchase/licensing controls and deterministic drag-and-drop ordering to the locked public landing while commercial state fails closed',
        evidence:
            'PR #263 lifecycle/catalog ordering and non-available purchase regression; combined website + Super Admin source integration PR #338 at cdd47de with 12 frontend contract tests, isolated PHP Unit/Feature, PHPStan/Pint, fresh SQLite owner-policy seed and Chromium public guest QA 42/42 PASS; PR #449 exact source 121695ee13d002dfad06f2d716cd7ae69a16ed49 completed isolated production-build and ephemeral PostgreSQL 18 authenticated owner/nonowner browser smoke; six of seven free standard GitHub-hosted workflows passed after the public-repository rerun on 18 October 2026. Verify Foundation required this delivery-progress sync and must pass on the NEW exact head. Landing artwork still awaits visual signoff; candidate is NOT merged or deployed, and owner product-management lifecycle acceptance and protected release approval remain pending; no live owner grant claimed',
    },
    {
        id: 'authority-foundation',
        title: 'Authority foundation',
        state: 'verified',
        detail: 'Architecture + authority chain with audited, idempotent entitlement issuance and revocation',
        evidence:
            'Foundation verification + PR #174 entitlement revocation exact-head evidence',
    },
    {
        id: 'staging-delivery',
        title: 'Staging delivery',
        state: 'active',
        detail: 'Promotion remains exact-SHA gated; the VPS systemd timer is now the sole deployment authority and GitHub-hosted verification waits for a staging-only exact-SHA response header before HTTP, rendered UI, and browser QA can pass',
        evidence:
            'PR #293 replaces the stale reusable SSH deploy-key path with timer convergence + X-KMJ-Deploy-SHA evidence and moves bounded recovery/authenticated route regression off the offline self-hosted runner; exact live rollout evidence is required before returning this milestone to verified',
    },
    {
        id: 'frontend-live-sync',
        title: 'Frontend live sync',
        state: 'verified',
        detail: 'Rendered public platform + deterministic build + evidence-backed multi-product portfolio',
        evidence:
            'PR #71 + rendered UI check + PR #187 public product surface + PR #199 expanded roadmap portfolio under CI',
    },
    {
        id: 'public-trust-center',
        title: 'Public trust center',
        state: 'verified',
        detail: 'Evidence-backed public Trust Center with governed access, licensing, security-boundary and authentic product-evidence policy is merged and staging-approved',
        evidence:
            'PR #201 + Verify Foundation #1222 + Platform Runtime CI #380 + staging-approved a55934ee9830',
    },
    {
        id: 'public-locale-foundation',
        title: 'Public English/Hindi locale foundation',
        state: 'verified',
        detail: 'Validated en/hi locale selection, persisted public preference and shared Inertia language-switch state are merged without claiming full catalog translation',
        evidence:
            'PR #202 + Verify Foundation #1225 + Platform Runtime CI #382 + Staging Promotion Gate #163 + staging-approved 26738902ca37',
    },
    {
        id: 'public-seo-foundation',
        title: 'Public SEO metadata foundation',
        state: 'active',
        detail: 'Canonical metadata, truthful JSON-LD, public Company/Capabilities surfaces, canonical sitemap, and fail-closed indexing are implemented. This candidate adds initial Blade HTML title, description, canonical and social metadata sourced from public Inertia page props without a separate SSR server. It preserves the locked UI, private noindex and staging indexing gate. Hreflang remains gated on real translated URLs. This is source-only, not proof of live crawler visibility or production deployment.',
        evidence:
            'PR #203 SEO foundation + PR #211 corporate surfaces + merged PR #593 public sitemap/robots parity. Candidate PR #597 adds public initial HTML metadata and isolated feature tests; exact-head CI, raw HTML and social crawler QA, guarded release approval and post-deploy verification remain required.',
    },
    {
        id: 'transactional-outbox-foundation',
        title: 'Transactional outbox foundation',
        state: 'verified',
        detail: 'Durable domain-event outbox persistence, producer idempotency enforcement, rollback-safe consumer receipts, retry scheduling/backoff, bounded attempts and transactional licensing audit publication are implemented and verified',
        evidence:
            'PR #212 merged + current OutboxDispatcherTest, OutboxBatchWorkerTest and DomainEventAtomicityTest green on main; stale PR #213 closed as superseded',
    },
    {
        id: 'registration-onboarding',
        title: 'Registration onboarding',
        state: 'verified',
        detail: 'Owner organization created on signup',
        evidence: 'PR #62',
    },
    {
        id: 'commerce-ledger',
        title: 'Commerce order ledger',
        state: 'verified',
        detail: 'Governed provider-neutral order authority',
        evidence: 'PR #67',
    },
    {
        id: 'dependency-security-hardening',
        title: 'Production dependency security hardening',
        state: 'active',
        detail: 'Six reported GitHub Dependabot advisories are addressed in candidate npm/Composer lockfiles, including bounded tinypool 2.1.2 override without a Vite Plus major upgrade; hosted CI and production promotion remain gated',
        evidence:
            '2026-10-09 security patch candidate: shell-quote 1.12.0, source-map-js 1.2.2, tinypool 2.1.2, league/commonmark 2.10.3; npm audit reports 0 in isolated worktree and Composer reports no advisories; do not claim deployed until production verified',
    },
    {
        id: 'payment-reconciliation',
        title: 'Payment reconciliation',
        state: 'verified',
        detail: 'Provider-neutral reconciliation boundary',
        evidence: 'PR #74',
    },
    {
        id: 'razorpay-provider-authenticity',
        title: 'Razorpay payment gateway integration',
        state: 'active',
        detail: 'Server-side Razorpay raw webhook HMAC and fail-closed test-key-only Orders API client implemented without charging customers; Razorpay real sandbox checkout, captured-payment reconciliation, authenticated webhooks, customer billing and merchant cross-border activation remain gated',
        evidence:
            'PR #340: HMAC trust boundary. Follow-up RazorpaySandboxOrderClient branch: 4 mocked tests / 17 assertions and Pint PASS; test-key-only Orders API, no live keys or charge endpoints, no entitlement grants from raw payment callbacks',
    },
    {
        id: 'international-payment-gateways',
        title: 'Cashfree and Razorpay international gateway integration',
        state: 'active',
        detail: 'Cashfree sandbox credential-header control-byte and length rejection is under exact-head review in PR #462; it prevents malformed sandbox provider requests without changing merchant settings or enabling payments. Cashfree signed webhooks, sandbox-only server-created orders, provider-bound verification and read-only passkey-gated Super Admin payment readiness have source and regression coverage; merchant-approved accounts still need independently verified credentials, cross-border activation, payment settlement/reconciliation, subscriptions and refunds before live collection. PR #451 merges owner-only guided TEST credentials and opt-in sandbox connection probes; PR #465 merged the Razorpay config-key readiness check; PR #466 merged strict Razorpay sandbox key validation in the owner vault. PR #467 merged corrupt encrypted Cashfree/Razorpay ID and secret fail-closed validation. PR #468 under review ensures Super Admin sandbox readiness requires the same owner-vault keys the probe actually uses, rather than config-only environment credentials. No change verifies merchant settlement or enables live charging. New additive operator audit outcome migration is validated on disposable PostgreSQL, but production data migration, merchant settlement and live billing remain unverified and disabled',
        evidence:
            'PR #451 merged source (not deployed): one-place Razorpay/Cashfree sandbox onboarding, phone-gated Cashfree test order, encrypted TEST credentials and owner audit-only probe. PostgreSQL audit outcome VARCHAR(24) overflow found by PR #454 disposable migration/rollback QA; additive widening to 64 is under exact-head CI. Real hosted CI and merchant sandbox acceptance are still release gates. PR #347: verified Cashfree raw-body HMAC/webhook, sandbox-only server order, provider-bound signature router, password-confirmed owner-only payment readiness console, and Git-worktree deploy evidence. Isolated payment/admin PHPUnit 25 tests/112 assertions, full Feature suite exit 0 (1796 assertions), lint/type/build/PHPStan/Pint/Vite guard PASS. Real credentials, cross-border approval and captured-payment reconciliation remain NOT verified; no live charges or license issuance from raw webhooks',
    },
    {
        id: 'desktop-commander-commercial-control-plane',
        title: 'Desktop Commander commercial control plane',
        state: 'active',
        detail: 'Main Platform-authoritative local-first licensing with a cacheable public-beta bootstrap, seven-day signed entitlement cadence, offline Ed25519 verification contract, refresh jitter and no idle licensing heartbeat; billing remains disabled',
        evidence:
            'Clean current-main integration of PR #241 contract; exact-head CI required before merge',
    },
    {
        id: 'license-lifecycle',
        title: 'License lifecycle',
        state: 'verified',
        detail: 'Issue -> validate -> authoritative product + entitlement binding -> revoke operator flow',
        evidence: 'PR #68 + SandboxProductAuthorityValidationTest',
    },
    {
        id: 'license-claim-contract',
        title: 'License tenant claim hardening',
        state: 'verified',
        detail: 'Complete tenant/product/entitlement identity and coherent issue/expiry ordering are required before sandbox validation succeeds. PR #471 is separately under review for bounded canonical base64url parsing and issuer length parity; this is not a production license activation.',
        evidence: 'PR #99; PR #471 pending exact-head CI and review',
    },
    {
        id: 'license-time-contract',
        title: 'License time-bound hardening',
        state: 'verified',
        detail: 'Fail closed on future-issued or overlong sandbox license tokens and cap issuance to the 30-minute sandbox contract',
        evidence: 'PR #103',
    },
    {
        id: 'rust-license-claims-contract',
        title: 'Rust license claim parity',
        state: 'verified',
        detail: 'Fail closed when a Rust-valid response omits the complete sandbox tenant/product/entitlement/time claim contract',
        evidence: 'PR #105',
    },
    {
        id: 'rust-license-time-contract',
        title: 'Rust license time parity',
        state: 'verified',
        detail: 'Independently enforce issue-time skew, maximum lifetime and expiry in the PHP orchestration boundary even when Rust reports valid',
        evidence: 'PR #106',
    },
    {
        id: 'rust-verifier-response-contract',
        title: 'Rust verifier response contract',
        state: 'verified',
        detail: 'Fail closed when the Rust verifier returns semantically inconsistent valid/reason/claims combinations',
        evidence: 'PR #107',
    },
    {
        id: 'rust-invalid-claims-contract',
        title: 'Rust invalid-response claim isolation',
        state: 'verified',
        detail: 'Reject invalid Rust verifier responses that still carry claims so failure paths cannot leak or propagate stale license identity data',
        evidence: 'PR #108',
    },
    {
        id: 'rust-runner-envelope-contract',
        title: 'Rust verifier runner envelope',
        state: 'verified',
        detail: 'Fail closed when the verifier transport envelope omits or mistypes exit_code/output before response parsing begins',
        evidence: 'PR #109',
    },
    {
        id: 'rust-license-input-contract',
        title: 'Rust verifier input contract',
        state: 'verified',
        detail: 'Reject empty sandbox license input before invoking the Rust verifier so malformed requests fail closed deterministically',
        evidence: 'PR #110',
    },
    {
        id: 'rust-nonblank-identity-contract',
        title: 'Rust non-blank identity contract',
        state: 'verified',
        detail: 'Reject whitespace-only JTI and tenant/product/entitlement identity claims before Rust-authoritative sandbox validation can succeed',
        evidence: 'PR #111',
    },
    {
        id: 'php-nonblank-identity-contract',
        title: 'PHP non-blank identity contract',
        state: 'verified',
        detail: 'Reject whitespace-only JTI and tenant/product/entitlement identity claims in the PHP validator so PHP, cross-check and Rust authority paths share the same identity contract',
        evidence: 'PR #112',
    },
    {
        id: 'php-object-payload-contract',
        title: 'PHP license payload object contract',
        state: 'verified',
        detail: 'Reject signed scalar JSON payloads before claim access so the PHP validator only accepts object/map license claims and fails closed deterministically',
        evidence: 'PR #113',
    },
    {
        id: 'php-map-payload-contract',
        title: 'PHP license payload map contract',
        state: 'verified',
        detail: 'Reject signed JSON list payloads so only associative claim maps can enter the PHP license validation authority path',
        evidence: 'PR #114',
    },
    {
        id: 'sandbox-issuer-identity-contract',
        title: 'Sandbox issuer identity contract',
        state: 'verified',
        detail: 'Reject blank organization/product/entitlement identities before signing so the issuer cannot create a token that its own validators must reject',
        evidence: 'PR #115',
    },
    {
        id: 'sandbox-signing-secret-contract',
        title: 'Sandbox signing secret contract',
        state: 'verified',
        detail: 'Reject whitespace-only signing secrets before sandbox token issuance so minimum byte length cannot be satisfied by blank key material',
        evidence: 'PR #116',
    },
    {
        id: 'php-validator-secret-contract',
        title: 'PHP validator secret contract',
        state: 'verified',
        detail: 'Fail closed when the PHP sandbox validator is configured with blank or sub-32-byte key material so validation cannot operate with a weaker secret contract than issuance',
        evidence: 'PR #117',
    },
    {
        id: 'canonical-license-identities',
        title: 'Canonical license identity contract',
        state: 'verified',
        detail: 'Reject surrounding whitespace in sandbox tenant/product/entitlement identities at issuance and reject non-canonical signed identities at validation so authority and revocation comparisons stay deterministic',
        evidence: 'PR #118',
    },
    {
        id: 'positive-license-lifetime',
        title: 'Positive sandbox license lifetime',
        state: 'verified',
        detail: 'Reject zero-length or reversed issued-at/expiry intervals so signed sandbox licenses always represent a strictly positive validity window',
        evidence: 'PR #119',
    },
    {
        id: 'issuer-positive-license-lifetime',
        title: 'Issuer positive lifetime parity',
        state: 'verified',
        detail: 'Reject same-second expiry before signing so the sandbox issuer cannot create a token that the validator must immediately reject',
        evidence: 'PR #120',
    },
    {
        id: 'manual-sales-earning-lane',
        title: 'Manual sales earning lane',
        state: 'verified',
        detail: 'Customer Purchase Center + commercial product activation + owner-confirmed external payment evidence before governed entitlement/license fulfillment',
        evidence:
            'PR #126 + ManualSalesFlowTest + authenticated Purchase Center staging smoke',
    },
    {
        id: 'organization-capabilities',
        title: 'Organization capabilities',
        state: 'verified',
        detail: 'Tenant capability + selected-org binding enforced',
        evidence: 'PR #77 / #80 / #82',
    },
    {
        id: 'license-audit-governance',
        title: 'License audit governance',
        state: 'verified',
        detail: 'Capability-scope privileged audit visibility',
        evidence: 'PR #85',
    },
    {
        id: 'passkey-first-auth',
        title: 'Passkey-first auth path',
        state: 'verified',
        detail: 'Passkey preferred login + enrollment guidance',
        evidence: 'PR #78 / #79',
    },
    {
        id: 'session-device-visibility',
        title: 'Session/device visibility',
        state: 'verified',
        detail: 'Password-confirmed session inventory + sign-out-other-sessions control',
        evidence: 'PR #89',
    },
    {
        id: 'step-up-revocation',
        title: 'Step-up revocation',
        state: 'verified',
        detail: 'Sensitive license revocation requires step-up',
        evidence: 'PR #81',
    },
    {
        id: 'guarded-worker-runtime',
        title: 'Guarded worker runtime',
        state: 'verified',
        detail: 'Push + safe-issue wake-up, five-minute no-idle dispatch, bounded task capacity, parallel verification, bounded explicit PHP platform context, explicitly declared new-file creation context, and owner-gate constraint classification that preserves real privileged-action blocking',
        evidence:
            'PR #72 + PR #127 worker reliability + PR #157 scoped PHP context under CI + PR #165 no-idle continuity + PR #166 negative-constraint classification under CI + PR #169 direct untouched-constraint classification + PR #171 comma-list negative-constraint classification + PR #186 declared new-file context support under CI',
    },
    {
        id: 'verified-free-ai-route',
        title: 'Verified-free AI route',
        state: 'verified',
        detail: 'Free-cloud task completion and worker patch safeguards are verified with bounded file context, scoped patches, fail-closed zero-cost routing, public-only anonymous provider isolation, key-detected provider federation, and a local classification-aware verified-free gateway for additional public-safe capacity',
        evidence:
            'PR #140 + Verify Foundation run 34918844470 success; PR #149 + Verify Foundation run 35064856704 success + Platform Runtime CI run 35064856695 success; PR #204 merged after Verify Foundation #1231 + Platform Runtime CI #385; PR #205 merged after Verify Foundation #1235 + Platform Runtime CI #388; PR #207 exact-head verification in progress',
    },
    {
        id: 'revenue-working-phase',
        title: 'Revenue working phase',
        state: 'verified',
        detail: 'Confirmed order -> entitlement -> governed sandbox license handoff is staging-approved',
        evidence: 'PR #90 / #91 / #93 + staging-approved 81137e0617c9',
    },
    {
        id: 'staging-live-monitor',
        title: 'Staging live operations monitor',
        state: 'verified',
        detail: 'Live public platform verified with exact deployed commit and rendered browser checks; public operations monitoring is removed from the customer surface and operator telemetry remains behind authenticated owner controls',
        evidence:
            'PR #129 + deploy run 34909642182 (5e25dfdfc033) + PR #187 public-monitor removal under CI',
    },
    {
        id: 'ops-readiness-evidence',
        title: 'Ops readiness evidence',
        state: 'verified',
        detail: 'Backup freshness + worker/AI posture + authenticated smoke; the staging control panel now has a tested shared-VPS publisher for worker, runner, task, PR/CI and deployment evidence, refreshed by the five-minute watchdog and worker lifecycle; the native Main Platform staging-home cutover away from the legacy mirror is tracked under CI without changing milestone state. Owner Ops telemetry now skips hidden-tab polling and refreshes on visibility return (PR #464 under review; live authenticated acceptance remains pending). PR #474 bounded inner storage archive validation, and PR #475 merged exact-PR-head adversarial archive-contract CI separately from synthetic merge-SHA recovery. PR #476 under review additionally prevents duplicate restore destinations hidden behind noncanonical tar paths. PR #655 adds a root-owned exact-SHA staging release-attestation parser under CI, but staging activation, fresh offsite restore and owner production approval remain unverified. Neither CI proves independent offsite download or a real production-database restore. Upload freshness and archive integrity do NOT prove independent offsite retrieval, successful database restore or recovered application acceptance.',
        evidence:
            'PR #132 + deploy 34912567459 + authenticated smoke 34912692783 + PR #148 control panel + PR #154 live-evidence publisher under CI + PR #159 Purchase Center authenticated smoke under CI + PR #164 stale delivery evidence preservation under CI + PR #170 native staging-home cutover + PR #179 post-worker delivery finalizer + finalizer run 35210616307 + authenticated smoke run 35210726834',
    },
    {
        id: 'sandbox-v1-product-contract',
        title: 'Sandbox v1 product contract',
        state: 'verified',
        detail: 'Product-specific capability profiles, fail-closed purchase boundaries, and the shared versioned PHP/Rust kmj.sandbox.v1 contract are merged with product-side integration evidence',
        evidence:
            'Main Platform PR #190 merged + KMJ CloudOS adapter PR #4 merged after 6/6 verifier tests + KMJ Calibration Pro adapter PR #9 merged after Debug 7/7 and Release 7/7 tests',
    },
    {
        id: 'omnidesk-licensing-contract',
        title: 'KMJ OmniDesk licensing contract',
        state: 'active',
        detail: 'Main Platform owns the OmniDesk commercial licensing control plane. Ed25519 device activation/renewal proof verifiers, tenant-scoped binding, revocation/expiry-gated lease cursor and PostgreSQL single-use challenge ledger are source-merged. A restricted owner-managed renewal-challenge HTTP adapter is under exact-head QA; public customer lease issuance, device-only authorization and protected production signer remain disabled.',
        evidence:
            'PR #711 activation proof, #712 renewal proof, #713 tenant/lifecycle cursor and #714 one-time challenge ledger merged with exact-head CI. This candidate tests the unbound-authorizer 503 guard, manager-only access, tenant non-disclosure, nonce rotation, no-store response, invalid payload rejection and revoked-license denial. No issued signed license, live customer activation, production owner QA or commercial release is claimed.',
    },
    {
        id: 'production-hardening',
        title: 'Production hardening',
        state: 'verified',
        detail: 'Ops Command Center + owner-gated production readiness',
        evidence:
            'PR #97 + PR #98 + completed issue #95 + OperatorOpsConsoleTest',
    },
    {
        id: 'elite-oneclick-owner-activation-intent-20261121',
        title: 'Exact-SHA owner one-click activation intent and root-gated broker',
        state: 'active',
        detail: 'Source-only production activation intent: password-confirmed Platform Owner can queue a short-lived exact-SHA predecessor request only if the root-attested preflight is fresh. The independent Elite broker rechecks owner-protected admission and LIVE CAS before starting ONLY the fixed production release systemd unit, with a root-only no-replay claim. No new timer is installed and accepted is never called deployed.',
        evidence:
            'PR source implements Laravel owner request and audit, unique no-clobber inbox, Python root broker, optional systemd unit/timer templates and negative CI. Requires reviewed root installation and legitimate staging, disposable restore, rollback and owner approval; DR remains NOT_VERIFIED.',
    },
    {
        id: 'razorpay-sandbox-current-main-reconciliation-20261123',
        title: 'Razorpay payment trust: verified sandbox capture, durable order intent and early webhook recovery',
        state: 'active',
        detail: 'SOURCE ONLY: previously green #928/#929/#1056/#1064/#1068 Razorpay sandbox guards consolidated on main after #1071. One committed intent before external provider order call prevents duplicate create on uncertain outcome; bounded early signed webhook retry; production skips the sandbox worker. No live charges, refunds, subscriptions, entitlements or signed licenses.',
        evidence:
            'New exact-main PR under review. Prior combined #1068 had 14/14 checks and 12/12 workflow PASS but became non-mergeable as main advanced. Latest Fast Release Guide SHA pin correction independently MERGED in #1071, so this PR intentionally does not touch that guide. New exact-head QA, migration rollback and authenticated staging are still required before any merge. Elite production mutation NONE.',
    },
    {
        id: 'razorpay-provider-evidence-hardening-20261123',
        title: 'Razorpay sandbox checkout and settlement evidence fail-closed hardening',
        state: 'active',
        detail: 'SOURCE ONLY: reject reusing a non-sandbox or non-INR Razorpay provider-order link in the sandbox checkout; never treat missing, non-integer or malformed refunded amounts as independent proof of a captured, unrefunded payment. Merchant live transactions, refunds, subscription rights, product entitlements and signed license activation remain disabled.',
        evidence:
            'Targeted feature regressions in RazorpayCheckoutReconciliationTest, exact-head CI and reviewed PR #1078. Not merged, not staged or deployed to Elite. Requires independent review, fresh owner-pinned release approval, actual merchant acceptance and separate settlement/reversal ledger.',
    },
    {
        id: 'licensing-guided-authsp-owner-current-main-20261123',
        title: 'One Licensing Hub: AuthSP-style guided owner workspaces and product readiness',
        state: 'active',
        detail: 'SOURCE ONLY: reorganize the existing protected owner Licensing Hub into Overview, Customers & licenses, Developer apps & keys, and Security & audit, with deep-link/hash workspace navigation and a direct Payment gateway setup path. Retains existing KSLP authorization, tenant scopes, audits and endpoints; no second licensing server, customer account purge, charges, automatic signed license or entitlement grant.',
        evidence:
            'Existing source-reviewed #1058 UI and Node navigation contracts applied to unchanged main-equivalent base on a fresh current-main branch, plus product-by-product workflow/payment evidence matrix. Exact-head review and tests are required, as are authenticated browser acceptance, customer-device signer interop, owner-pinned Elite release, and verified merchant and DR gates. Not live.',
    },
    {
        id: 'kmj-competitive-pricebook-current-main-20261123',
        title: 'KMJ revenue: owner-only competitive draft across 15 registered products',
        state: 'active',
        detail: 'SOURCE ONLY: 15 canonical KMJ product SKU proposals in INR minor units with CodeBridge owner-approved reference preserved, illustrative OmniDesk Solo INR 149/month and CloudOS BYO-infra INR 499/month, plus four explicitly unregistered roadmap concepts. A collapsed owner-only Product Management preview cannot create a checkout, price public offer, subscription, entitlement, live charge or signed license.',
        evidence:
            'Original reviewed pricebook #1061 code, tests and source-only research were ported onto unchanged matching current-main base; versioned private JSON and service fail closed when any commercial enablement flag is true. Owner margin, tax, actual merchant rate, per-product signing, real customer and native-device validation, exact-head CI/review and protected Elite release remain unverified.',
    },
    {
        id: 'kslp-product-evidence-workspace-20261124',
        title: 'ONE Licensing Hub: issuer and delegated reseller evidence workspace',
        state: 'active',
        detail: 'SOURCE ONLY: authorized issuer cards show exact tenant/product pending unverified zero-credit evidence. Delegated verified members get a distinct review-only section in the same workspace via the merged product grant authority. A single scoped SQL query matches user, current membership identity, permission, active issuer/product, expiry and revocation; no foreign products, customer keys, payment identifiers, wallet balance or issuance privileges. Missing evidence schema is unavailable and bounded result truncation is explicit.',
        evidence:
            'KslpDeveloperWorkspaceQuery, KslpResellerReviewGrantAuthority, existing developer-apps UI and HTTP regressions for issuer counts, corrupted foreign scope, ungranted member denial, exact delegated product and revoked grant. No new route or mutation authority. Full exact-head CI, independent owner review and protected release gates still required.',
    },
    {
        id: 'kslp-owner-reseller-review-management-20261124',
        title: 'ONE Licensing Hub: protected owner reseller review permission management',
        state: 'active',
        detail: 'SOURCE ONLY: existing owner hub adds bounded eligible verified member/product selection, recorded review-grant directory, reason-bound grant and revoke actions using the single KSLP authority. Owner identity, passkey and password confirmation remain mandatory. Creation is default-disabled by a separate rollout gate; authorized emergency revocation remains available. No wallet, credits, checkout, paid licenses, role expansion or customer-key access.',
        evidence:
            'KslpOwnerResellerReviewDirectory, protected operator routes, existing owner Licensing Hub component and HTTP regressions covering non-owner denial, step-up, default-off, scoped grant, revoke with creation disabled and no financial side effects. Exact-head CI and independent owner source review required; no deployment or live activation.',
    },
    {
        id: 'owner-product-revenue-readiness-20261208',
        title: 'Commerce: shared owner product revenue readiness',
        state: 'active',
        detail: 'SOURCE ONLY: payment and licensing workspaces use the same bounded catalog snapshot with published list prices, lifecycle, purchase and licensing controls, and active entitlement policy counts. These read-only facts do not authorize checkout or prove native activation.',
        evidence:
            'Revenue mission product-readiness candidate adds shared service, owner workspace and catalog regression. Exact-head CI, review and actual staging QA remain required. No commercial prices or live gateway settings changed.',
    },
    {
        id: 'popular-payment-gateways-guided-setup-20261221',
        title: 'Popular India and global payment gateways with guided setup',
        state: 'active',
        detail: 'Catalog and fail-closed sandbox credential validation for six popular gateways (Razorpay, Cashfree, Stripe, PayPal, PhonePe, PayU), constant-time Stripe/PhonePe/PayU webhook signature verification, and a 3-step guided setup UI card; live charging remains disabled until merchant-verified sandbox acceptance passes',
        evidence:
            'PR #1691: PopularPaymentGatewayCatalog, PopularPaymentGatewayCatalogTest, PaymentGatewayQuickSetupCard and check-popular-payment-gateways.test.mjs; sandbox-only fail-closed guard preserved',
    },
    {
        id: 'native-mail-rich-html-reader-20261223',
        title: 'Mail: native JMAP safe HTML reader and reading pane',
        state: 'active',
        detail: 'Server-sanitized HTML email reader with sandboxed iframe.',
        evidence: 'JmapSafeHtmlSanitizer, JmapRichMessage, and unit tests.',
    },
];

export const verifiedDeliveryMilestones = deliveryMilestones.filter(
    (milestone) => milestone.state === 'verified',
).length;

export const deliveryProgress = Math.round(
    (verifiedDeliveryMilestones / deliveryMilestones.length) * 100,
);

export const deliveryProgressMeta = {
    label: 'Revenue-capable working phase',
    note: 'Evidence-based delivery milestones, not total product completion.',
    refreshed: '2026-11-14',
} as const;
