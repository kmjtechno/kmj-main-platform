import type { DeliveryMilestone } from './delivery-progress';

export const archivedDeliveryMilestones2: DeliveryMilestone[] = [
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
];
