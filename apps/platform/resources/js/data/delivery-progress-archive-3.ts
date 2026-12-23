import type { DeliveryMilestone } from './delivery-progress';

export const archivedDeliveryMilestones3: DeliveryMilestone[] = [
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
];
