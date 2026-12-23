import type { DeliveryMilestone } from './delivery-progress';

export const archivedDeliveryMilestones4: DeliveryMilestone[] = [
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
];
