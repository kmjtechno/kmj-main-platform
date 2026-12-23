import type { DeliveryMilestone } from './delivery-progress';

export const archivedDeliveryMilestones1: DeliveryMilestone[] = [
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
];
