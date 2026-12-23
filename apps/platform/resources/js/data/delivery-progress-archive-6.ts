import type { DeliveryMilestone } from './delivery-progress';

export const archivedDeliveryMilestones6: DeliveryMilestone[] = [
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
        id: 'staging-delivery',
        title: 'Staging delivery',
        state: 'active',
        detail: 'Promotion remains exact-SHA gated; the VPS systemd timer is now the sole deployment authority and GitHub-hosted verification waits for a staging-only exact-SHA response header before HTTP, rendered UI, and browser QA can pass',
        evidence:
            'PR #293 replaces the stale reusable SSH deploy-key path with timer convergence + X-KMJ-Deploy-SHA evidence and moves bounded recovery/authenticated route regression off the offline self-hosted runner; exact live rollout evidence is required before returning this milestone to verified',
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
        id: 'dependency-security-hardening',
        title: 'Production dependency security hardening',
        state: 'active',
        detail: 'Six reported GitHub Dependabot advisories are addressed in candidate npm/Composer lockfiles, including bounded tinypool 2.1.2 override without a Vite Plus major upgrade; hosted CI and production promotion remain gated',
        evidence:
            '2026-10-09 security patch candidate: shell-quote 1.12.0, source-map-js 1.2.2, tinypool 2.1.2, league/commonmark 2.10.3; npm audit reports 0 in isolated worktree and Composer reports no advisories; do not claim deployed until production verified',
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
        id: 'omnidesk-licensing-contract',
        title: 'KMJ OmniDesk licensing contract',
        state: 'active',
        detail: 'Main Platform owns the OmniDesk commercial licensing control plane. Ed25519 device activation/renewal proof verifiers, tenant-scoped binding, revocation/expiry-gated lease cursor and PostgreSQL single-use challenge ledger are source-merged. A restricted owner-managed renewal-challenge HTTP adapter is under exact-head QA; public customer lease issuance, device-only authorization and protected production signer remain disabled.',
        evidence:
            'PR #711 activation proof, #712 renewal proof, #713 tenant/lifecycle cursor and #714 one-time challenge ledger merged with exact-head CI. This candidate tests the unbound-authorizer 503 guard, manager-only access, tenant non-disclosure, nonce rotation, no-store response, invalid payload rejection and revoked-license denial. No issued signed license, live customer activation, production owner QA or commercial release is claimed.',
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
];
