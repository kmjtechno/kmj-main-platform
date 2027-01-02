import { archivedDeliveryMilestones1 } from './delivery-progress-archive-1';
import { archivedDeliveryMilestones2 } from './delivery-progress-archive-2';
import { archivedDeliveryMilestones3 } from './delivery-progress-archive-3';
import { archivedDeliveryMilestones4 } from './delivery-progress-archive-4';
import { archivedDeliveryMilestones5 } from './delivery-progress-archive-5';
import { archivedDeliveryMilestones6 } from './delivery-progress-archive-6';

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
        id: 'codebridge-owner-readiness-endpoint-20270102',
        title: 'CodeBridge: owner-only commercial readiness JSON endpoint (Phase 6 Step 12)',
        state: 'active',
        detail: 'Exposes read-only GET /operator/codebridge/commercial-readiness protected by auth, verified, password.confirm, and PlatformOwnerAccess returning CodeBridgeCommercialReadinessSnapshot with Cache-Control: no-store while keeping trial_live=false, checkout_live=false, and meter_live=false.',
        evidence:
            'PR #1821: apps/platform/app/Http/Controllers/CodeBridge/OwnerCommercialReadinessController.php, apps/platform/routes/codebridge-admin.php, apps/platform/tests/Feature/CodeBridge/OwnerCommercialReadinessHttpTest.php.',
    },
    {
        id: 'codebridge-commercial-readiness-snapshot-20270102',
        title: 'CodeBridge: fail-closed commercial readiness snapshot aggregator (Phase 6 Step 11)',
        state: 'active',
        detail: 'Adds pure fail-closed CodeBridgeCommercialReadinessSnapshot (KMJ_CODEBRIDGE_COMMERCIAL_READINESS_SNAPSHOT_V1) uniting CodeBridgePlanCatalog pricing alignment, UTC monthly window, 14-day card-free Pro trial invariants, and CodeBridgeCommercialLaunchGate while keeping trial_live=false, checkout_live=false, and meter_live=false.',
        evidence:
            'PR #1820: apps/platform/app/Services/Licensing/CodeBridge/CodeBridgeCommercialReadinessSnapshot.php, apps/platform/tests/Unit/Licensing/CodeBridgeCommercialReadinessSnapshotTest.php.',
    },
    {
        id: 'codebridge-trial-launch-gate-20270102',
        title: 'CodeBridge: 14-day Pro trial lifecycle and commercial launch readiness gate (Phase 6 Step 10)',
        state: 'active',
        detail: 'Adds pure fail-closed CodeBridgeProTrialLifecycle (card-free 14-day Pro trial, 1-per-account dedupe, verified email guard, UTC window, non-destructive expiry to Community) and CodeBridgeCommercialLaunchGate (KMJ_CODEBRIDGE_COMMERCIAL_LAUNCH_GATE_V1) with PHPUnit unit tests while preserving trial_live=false, checkout_live=false, and meter_live=false.',
        evidence:
            'PR #1819: apps/platform/app/Services/Licensing/CodeBridge/CodeBridgeProTrialLifecycle.php, apps/platform/app/Services/Licensing/CodeBridge/CodeBridgeCommercialLaunchGate.php, apps/platform/tests/Unit/Licensing/CodeBridgeProTrialLifecycleTest.php, apps/platform/tests/Unit/Licensing/CodeBridgeCommercialLaunchGateTest.php.',
    },
    {
        id: 'codebridge-usage-trial-ui-card-20270101',
        title: 'CodeBridge: read-only usage & 14-day Pro trial preview card in Licensing Hub',
        state: 'active',
        detail: 'Adds fail-closed UsageTrialPreviewCard displaying UTC monthly call metering status, 14-day card-free Pro trial disclosures, self-hosted unmetered status, and docs/PRICING.md-aligned reference plans from codebridge_usage_preview inside Licensing Hub while keeping meter_live=false, checkout_live=false, and trial_live=false.',
        evidence:
            'PR #1818: apps/platform/resources/js/components/codebridge/usage-trial-preview-card.tsx, apps/platform/resources/js/pages/licensing-hub.tsx.',
    },
    {
        id: 'codebridge-plan-catalog-alignment-20270101',
        title: 'CodeBridge: align CodeBridgePlanCatalog with latest docs/PRICING.md',
        state: 'active',
        detail: 'Updates CodeBridgePlanCatalog and feature tests (CodeBridgePlanCatalogTest, HostedUsagePreviewHttpTest) to match docs/PRICING.md: Community 10,000 calls/mo and 1/1/1 limits; Solo Pro INR 1,299/yr and USD 35/yr. Preserves fail-closed meter_live=false, checkout_live=false, and trial_live=false.',
        evidence:
            'PR #1817: apps/platform/app/Services/Licensing/CodeBridge/CodeBridgePlanCatalog.php, apps/platform/tests/Feature/CodeBridge/CodeBridgePlanCatalogTest.php, apps/platform/tests/Feature/CodeBridge/HostedUsagePreviewHttpTest.php.',
    },
    {
        id: 'codebridge-usage-batch-processor-20270101',
        title: 'CodeBridge: end-to-end KMJ_CODEBRIDGE_USAGE_BATCH_V1 envelope processor (Phase 6 Step 9)',
        state: 'active',
        detail: 'Adds pure fail-closed CodeBridgeUsageBatchEnvelopeProcessor validating gateway-emitted KMJ_CODEBRIDGE_USAGE_BATCH_V1 envelopes (schema, duplicate batch_id, tenant, kid, skew, meter_live=false, per-item execution_ids manifest) and projecting verified batches through CodeBridgeUsageReceiptIngestor into CodeBridgeCustomerUsageViewContract.',
        evidence:
            'PR #1816: apps/platform/app/Services/Licensing/CodeBridge/CodeBridgeUsageBatchEnvelopeProcessor.php, apps/platform/tests/Unit/Licensing/CodeBridgeUsageBatchEnvelopeProcessorTest.php.',
    },
    {
        id: 'codebridge-customer-usage-view-20270101',
        title: 'CodeBridge: customer-facing read-only usage and 14-day trial view contract (Phase 6 Step 8)',
        state: 'active',
        detail: 'Adds pure fail-closed CodeBridgeCustomerUsageViewContract (KMJ_CODEBRIDGE_CUSTOMER_USAGE_VIEW_V1) projecting attested CodeBridgeUsageReceiptIngestor summaries and 14-day Pro trial states without leaking tokens or execution IDs, preserving meter_live=false, checkout_live=false, and self-hosted unmetered disclosures.',
        evidence:
            'PR #1815: apps/platform/app/Services/Licensing/CodeBridge/CodeBridgeCustomerUsageViewContract.php, apps/platform/tests/Unit/Licensing/CodeBridgeCustomerUsageViewContractTest.php.',
    },
    {
        id: 'codebridge-usage-receipt-ingestor-20270101',
        title: 'CodeBridge: Ed25519 usage receipt ingestor and UTC monthly summary aggregator (Phase 6 Step 6)',
        state: 'active',
        detail: 'Adds pure fail-closed CodeBridgeUsageReceiptIngestor bridging CodeBridgeUsageReceiptVerifier and CodeBridgeTrialAndUsagePolicy with strict tenant isolation, exact-once execution_id deduplication, replay-conflict detection, UTC month scoping, 80%/100% zero-overage rules, and self-hosted unmetered invariant.',
        evidence:
            'PR #1814: apps/platform/app/Services/Licensing/CodeBridge/CodeBridgeUsageReceiptIngestor.php, apps/platform/tests/Unit/Licensing/CodeBridgeUsageReceiptIngestorTest.php.',
    },
    {
        id: 'codebridge-usage-receipt-verifier-20270101',
        title: 'CodeBridge: Ed25519 gateway execution receipt verifier (Phase 6 Step 5b)',
        state: 'active',
        detail: 'Adds pure fail-closed CodeBridgeUsageReceiptVerifier (sodium_crypto_sign_verify_detached) wire-compatible with kmj-codebridge src/hosted-usage-receipt.js (PR #1815), re-verifying derived UTC period and countable invariants via CodeBridgeTrialAndUsagePolicy without mutating billing state.',
        evidence:
            'PR #1813: apps/platform/app/Services/Licensing/CodeBridge/CodeBridgeUsageReceiptVerifier.php, apps/platform/tests/Unit/Licensing/CodeBridgeUsageReceiptVerifierTest.php.',
    },
    {
        id: 'kristi-super-admin-4tab-upgrade-20270101',
        title: 'Kristi AI /operator/kristi 4-tab Super Admin App & audit contract fixes',
        state: 'active',
        detail: 'Fix Kristi AI audit contract bugs and upgrade /operator/kristi into the full 4-tab Super Admin App console.',
        evidence:
            'PR #1812: operator-kristi-live-console.tsx and Kristi operator contract updates.',
    },
    {
        id: 'modelfabric-deep-audit-fixes-20261231',
        title: 'ModelFabric deep audit fixes: discovery-only counts, caps, 75% thresholds & error counts',
        state: 'active',
        detail: 'Exclude healthy discovery-only providers from need-attention counters/filters in ai-providers.tsx, show hourly and monthly owner caps on ProviderCard, include groq in nativeCount and reuse gateway instance, add 24h error_counts breakdown in analytics, and align remaining 80% thresholds to 75%.',
        evidence:
            'PR #1810: ai-providers.tsx, ModelFabricController, ModelFabricGateway & operator-modelfabric.tsx.',
    },
    {
        id: 'codebridge-trial-and-usage-policy-20261231',
        title: 'CodeBridge: 14-day Pro trial eligibility and UTC monthly quota policy (Phase 6 Step 3)',
        state: 'active',
        detail: 'Adds pure fail-closed CodeBridgeTrialAndUsagePolicy aligned with docs/PRICING.md and docs/PREMIUM-ROADMAP.md: UTC calendar-month reset windows, exact-once execution accounting, 80% warning / 100% pause without overage or forced upgrade, Team per-seat scaling, custom Business, and card-free 14-day Pro-only trial anti-abuse checks.',
        evidence:
            'PR #1811: apps/platform/app/Services/Licensing/CodeBridge/CodeBridgeTrialAndUsagePolicy.php, apps/platform/tests/Unit/Licensing/CodeBridgeTrialAndUsagePolicyTest.php.',
    },
    {
        id: 'codebridge-commercial-lease-claims-20261231',
        title: 'CodeBridge: commercial plan and 14-day Pro trial lease claim encoding (Phase 6 Step 2)',
        state: 'active',
        detail: 'Extends CodeBridgeLeaseEncoder to validate optional plan (community/pro/team/business) and trial (max 14 days, pro-only) claims with fail-closed anti-escalation checks while preserving legacy leases and owner-unlimited flags. Aligns with kmj-codebridge docs/PRICING.md and PR #1813.',
        evidence:
            'PR #1805 / PR #1807: apps/platform/app/Services/Licensing/CodeBridge/CodeBridgeLeaseEncoder.php, apps/platform/tests/Unit/Licensing/CodeBridgeCommercialLeaseEncoderTest.php.',
    },
    {
        id: 'modelfabric-v3-sprint6-smart-shift-autopilot-ux-20261231',
        title: 'ModelFabric v3 Sprint 6: smart-shift hardening, audio failover & autopilot UX',
        state: 'active',
        detail: 'Per-model 75% quota radar & non-Groq 429 isolation, hourly cap headroom scoring, Whisper multi-model/provider audio failover with activity logging, default-on provider auto-verify, one-click /operator/modelfabric/sync-all autopilot sync, and uncluttered autopilot-first UI.',
        evidence: 'PR #1804: ModelFabricGateway, Audio, Controller & UX.',
    },
    {
        id: 'super-admin-kristi-live-command-deck-20261231',
        title: 'Super Admin: live governed Kristi AI Command Deck and full-power action bridge on /operator/kristi',
        state: 'active',
        detail: 'Adds fail-closed owner-only /operator/kristi/live/* bridge (OperatorKristiBridgeController) with loopback-only daemon validation, live chat, Tier-C HMAC approve/reject, propose, and 15 governed full-power actions (Supreme Cycle, Ecosystem Scan, Dev Plan, Factory Propose, SEO/GEO Audit, Growth Campaign, Mail Queue, Briefing Push, Memory, Routines, Dream, Mute) embedded inside /operator/kristi while keeping kristi.kmjtechno.com locked behind Super Admin Gate.',
        evidence:
            'PR #1803: apps/platform/app/Http/Controllers/OperatorKristiBridgeController.php, apps/platform/routes/kristi-mobile.php, apps/platform/config/services.php, apps/platform/resources/js/components/operator-kristi-live-console.tsx, apps/platform/resources/js/pages/operator-kristi.tsx, apps/platform/tests/Feature/OperatorKristiBridgeTest.php.',
    },
    {
        id: 'modelfabric-v3-sprint5-catalog-tier-sync-20261231',
        title: 'ModelFabric v3 Sprint 5: align ModelCatalog Tier 3/2 and coding preference hints with newly admitted frontier families',
        state: 'active',
        detail: 'Updates ModelCatalog heuristic routing hints so magistral-medium, command-a-reasoning, mistral-large, Qwen3.5, gemini-flash-latest, and mistral-small-3 receive accurate Tier 3/2 and coding preference in RouteScorer and ModelFabricAutoSelector.',
        evidence: 'ModelCatalog.php and ModelFabricV3Sprint4Test.php.',
    },
    {
        id: 'modelfabric-v3-sprint4-catalog-recovery-20261231',
        title: 'ModelFabric v3 Sprint 4: +26 verified free-tier patterns, frontier coding tags, and refresh heuristic cooldown recovery',
        state: 'active',
        detail: 'Expands automated zero-spend catalog admission by 26 verified patterns across Gemini, NVIDIA NIM, Hugging Face, Groq, Mistral, Cohere, and Cerebras with automatic [chat, code] capability tagging on frontier coding families, and auto-clears stale non-authoritative heuristic cooldowns when modelfabric:refresh verifies health=ok while strictly preserving authoritative cooldowns.',
        evidence:
            'PR #1801: ModelFabricPresetRules.php, ModelFabricRefreshCommand.php, and ModelFabricV3Sprint4Test.php.',
    },
    {
        id: 'modelfabric-v3-sprint3-atomic-caps-coding-20261231',
        title: 'ModelFabric v3 Sprint 3: atomic per-model reserveAttempt() cap, 5x SambaNova sibling capacity, and automatic chat+code capability tagging',
        state: 'active',
        detail: 'Enforces per-model daily caps atomically inside ModelFabricGateway::reserveAttempt() (under lockForUpdate) and nativePreflightAllowed() to eliminate concurrent worker overshoot, unlocks 5x SambaNova free capacity (90 provider RPD with 18 per-model RPD + automatic upgrade of legacy 18-call provider caps), and auto-tags coding-capable preset rules and exact models with [chat, code] capabilities with refresh auto-upgrade.',
        evidence:
            'ModelFabricPresetRules.php, ModelFabricGateway.php, and ModelFabricV3Sprint3Test.php.',
    },
    {
        id: 'modelfabric-v3-sprint2-headroom-radar-20261231',
        title: 'ModelFabric v3 Sprint 2: true headroom percentage, 6-band load spreading, per-model QuotaRadar, and Groq private-coding auto-heal',
        state: 'active',
        detail: 'Fixes routeHeadroomPct() to compute true remaining/limit percentages instead of scaling raw request counts, upgrades RouteScorer to a smooth 6-band headroom gradient so equal-tier limited models spread load before hitting 75%, adds per-model daily cap forecasting and dead-model cooldown visibility to ModelFabricQuotaRadar and quotaObservations(), and normalizes Groq preset data_handling to no-training-documented with automatic refresh migration.',
        evidence:
            'PR #1799: ModelFabricQuotaRadar.php, RouteScorer.php, ModelFabricPresetRules.php, ModelFabricGateway.php, ModelFabricV2IntelligenceTest.php, and OpenAiCompatibleAdapterRateLimitTest.php.',
    },
    {
        id: 'modelfabric-audio-transcriptions-20261231',
        title: 'ModelFabric: unified OpenAI-compatible audio transcription endpoint (/api/modelfabric/v1/audio/transcriptions)',
        state: 'active',
        detail: 'Adds POST /api/modelfabric/v1/audio/transcriptions authenticated by the same single general-chat ModelFabric Bearer token so Kristi AI and KMJ apps route zero-cost Hinglish/English Whisper STT through ModelFabric without separate provider keys.',
        evidence:
            'PR #1797: apps/platform/app/Http/Controllers/ModelFabricAudioController.php, apps/platform/routes/model-fabric-audio.php, and apps/platform/bootstrap/app.php.',
    },
    {
        id: 'modelfabric-v3-per-model-shift-20261231',
        title: 'ModelFabric v3 Sprint 1: per-model proactive 75% quota shift, SambaNova GLM-5.3 exact admission, 2026 frontier catalog, and 6h dead-model cooldown',
        state: 'active',
        detail: 'Adds per-model daily/burst usage and proactive 75% shift / 100% hard-skip enforcement in ModelFabricOwnerQuota and ModelFabricGateway so tight-limit $0 models (SambaNova GLM-5.3/MiniMax-M3/gemma-4-31B, Groq Llama-3.3-70B/Qwen3-32B, Gemini 2.5 Pro/Flash, Cohere Command A, Mistral) stay under their individual limits and seamlessly shift before hitting 429s, expands ModelFabricPresetRules with exact_models admission and 2026 frontier coding patterns, updates ModelCatalog coding tiers, and cools dead model_not_found routes for 6 hours.',
        evidence:
            'PR #1796: ModelCatalog.php, ModelFabricOwnerQuota.php, ModelFabricPresetRules.php, ModelFabricGateway.php, ModelFabricV2IntelligenceTest.php, and OpenAiCompatibleAdapterRateLimitTest.php.',
    },
    {
        id: 'modelfabric-v2-kristi-pool-sync-20261230',
        title: 'Kristi AI & ModelFabric v2: 13-tier router pool sync, live quota headroom badges, and feature test suite',
        state: 'active',
        detail: 'Expands /operator/kristi Free LLM Pool from 7 to 13 tiers synced with all 10 ModelFabric v2 quick-connect routers, adds batched zero-N+1 live ModelFabricOwnerQuota headroom and proactive Near-cap/Cooling/Degraded status labels, updates Kristi orchestrator metadata to v4.6, and adds end-to-end Laravel Feature tests for conservative daily/monthly cap auto-seeding, DegradationTracker hysteresis, and opt-in SHA-256 zero-token response caching.',
        evidence:
            'PR #1792: apps/platform/routes/kristi-admin.php, apps/platform/tests/Feature/KristiAdminControlCenterTest.php, apps/platform/tests/Feature/ModelFabricV2GatewayTest.php, and docs/modelfabric/MODELFABRIC_V2_INTELLIGENT_ROUTER_ROADMAP.md.',
    },
    {
        id: 'modelfabric-v2-intelligent-router-20261230',
        title: 'ModelFabric v2: proactive daily/monthly quota shift, 10-router quick connect, headroom scoring, and Hinglish task profiling',
        state: 'active',
        detail: 'Adds ModelFabric v2 roadmap, eliminates N+1 AiModelEvidence queries in ModelFabricRouter, fixes Groq rate-limit regexes in OpenAiCompatibleAdapter, ranks ModelFabricAutoSelector by tier/coding capability, includes daily/monthly-limited $0 free models (SambaNova 2026 live MiniMax-M3*, gemma-4-31B*, gpt-oss-120* + expanded patterns) with conservative default caps for proactive 80% shift-before-exhaustion, expands ai-provider-connect-hub.tsx to 10 verified free-tier routers, upgrades TaskProfiler (UTF-8/Hinglish) and RouteScorer (headroom_pct), and adds sticky struggle escalation, isDegraded(), and opt-in SHA-256 public response cache to ModelFabricGateway.',
        evidence:
            'PR #1791 & PR #1795: docs/modelfabric/MODELFABRIC_V2_INTELLIGENT_ROUTER_ROADMAP.md, ModelFabricRouter.php, ModelFabricAutoSelector.php, ModelFabricPresetRules.php, OpenAiCompatibleAdapter.php, TaskProfiler.php, RouteScorer.php, ModelFabricGateway.php, ai-provider-connect-hub.tsx, OpenAiCompatibleAdapterRateLimitTest.php, and ModelFabricV2IntelligenceTest.php.',
    },
    {
        id: 'owner-sales-conversion-record-20261230',
        title: 'Owner-reviewed sales conversion record draft',
        state: 'active',
        detail: 'Links a revision-bound sales enquiry to an existing confirmed order and its recorded quote and invoice evidence. Existing sales, billing and entitlement flows remain unchanged. Synthetic tests and isolated migration rehearsal are authored; exact CI and rollout remain pending.',
        evidence:
            'SalesConversionRecorder.php, sales_conversion_records migration and SalesConversionRecorderTest.php. No tax invoice issuance, payment or mail execution.',
    },
    {
        id: 'staff-payslip-workspace-20261229',
        title: 'Private payroll and payslip workspace draft',
        state: 'active',
        detail: 'Adds owner statement draft and publication screens, and active staff own published payslips in existing protected layouts. Synthetic HTTP tests authored; exact CI, authenticated visual QA, corrections and rollout remain pending. No payment execution or salary permission change.',
        evidence:
            'Stacked draft: StaffPayslipController, StaffPayslips, operator-payroll.tsx, staff-payslips.tsx and StaffPayslipWorkspaceTest.php.',
    },
    {
        id: 'staff-private-pay-statements-20261229',
        title: 'Staff payroll records and private payslip PDF draft',
        state: 'active',
        detail: 'Adds owner-only recorded INR amounts and immutable publication, own published statement reads and private PDF download for active verified staff. Synthetic tests and migration rehearsal added; actual payroll, taxes, payment, salary grants, UI and rollout remain unverified.',
        evidence:
            'Stacked draft: StaffPayslips, StaffPayslipController, PayslipStatementPdf and StaffPayslipsTest.',
    },
    {
        id: 'workforce-attendance-ui-20261229',
        title: 'Workforce attendance and leave workspace',
        state: 'active',
        detail: 'Staff can use their own attendance and leave records; the owner can review pending requests. Existing membership, passkey and revision checks remain authoritative.',
        evidence:
            'WorkforceAttendanceController.php, staff-workforce.tsx, operator-workforce.tsx and synthetic HTTP feature tests. Draft CI and deployment verification pending.',
    },
    {
        id: 'kmj-mailbox-enterprise-v3-20261229',
        title: 'KMJ Mail: Enterprise v3 safe HTML formatter, always-visible attach UX, and Mail Engine ClamAV security card',
        state: 'active',
        detail: 'Adds HTML-escaped MailBodyFormatter::toSafeHtml() (adversarial QA required) wired into emails/kmj-native-outgoing.blade.php, keeps the Attach button always visible with disabled tooltips, adds file-type/size hint, forgotten-attachment smart guard, Ctrl/Cmd+B/I/K shortcuts, autofill/focus polish, and adds the Attachments & ClamAV socket-status card (scanner health not attested) to operator-mail-engine.tsx.',
        evidence:
            'PR #1775: apps/platform/app/Services/Mail/MailBodyFormatter.php, apps/platform/resources/views/emails/kmj-native-outgoing.blade.php, apps/platform/resources/js/components/mail-modern-composer.tsx, apps/platform/resources/css/kmj-mail-approved.css, apps/platform/app/Http/Controllers/NativeMailController.php, apps/platform/resources/js/pages/operator-mail-engine.tsx.',
    },
    {
        id: 'buyer-invoice-preview-20261229',
        title: 'Buyer invoice preview',
        state: 'active',
        detail: 'Verified buyers can preview a confirmed manual order and its recorded credits. The preview does not issue a tax invoice.',
        evidence:
            'BuyerInvoiceLedger.php, InvoicePreviewPdf.php and BuyerInvoiceTest.php. Deployment pending.',
    },
    {
        id: 'internal-staff-directory-20261229',
        title: 'Internal staff directory',
        state: 'active',
        detail: 'Owner-managed invitations, passkey-based acceptance, expiry, suspension and revocation. Membership does not grant mailbox or billing access.',
        evidence:
            'StaffDirectory.php, StaffDirectoryController.php and StaffDirectoryTest.php. Deployment pending.',
    },
    {
        id: 'scoped-support-case-backend-20261229',
        title: 'Order-linked support case backend draft',
        state: 'active',
        detail: 'Adds owner-assigned, revision-bound case delegation, escalation and terminal closure with encrypted summaries and event history. Existing staff, organization and order identities remain unchanged.',
        evidence:
            'Draft PR #1779: SupportCaseService.php, a dedicated migration and SupportCaseServiceTest.php. Exact-head tests, HTTP/UI integration and deployment are pending.',
    },
    {
        id: 'scoped-support-case-ui-20261229',
        title: 'Order-linked support case integration draft',
        state: 'active',
        detail: 'Adds authenticated buyer, assigned staff and owner case pages, preserving existing order, organization and staff authorization. No financial or mailbox privileges are granted.',
        evidence:
            'Stacked support UI draft: SupportCaseController.php, support-cases.php, support case pages and synthetic HTTP-level tests. Exact-head CI and deployment pending.',
    },
    {
        id: 'staff-refund-boundaries-20261229',
        title: 'Staff permissions and refund ledger checks',
        state: 'active',
        detail: 'Blank order, organization and currency values now require review before a refund total can be used. Tests cover customer ownership, passkey removal and ledger mismatches.',
        evidence:
            'PR #1773: OrderRefundLedger.php and StaffBillingBoundaryTest.php. Deployment remains pending.',
    },
    {
        id: 'kmj-mailbox-sent-sync-composer-20261228',
        title: 'KMJ Mail: sync SMTP-accepted outbound mail to JMAP Sent mailbox and polish composer UX',
        state: 'active',
        detail: 'Adds JmapOwnerSentAppender wired into SubmitNativeExternalMail so SMTP-accepted external mail is appended into the owner JMAP Sent folder, fixes Cc/Bcc label Tailwind formatting and typo copy in mail-center.tsx, and updates stale admin status copy in operator-mail-engine.tsx.',
        evidence:
            'PR #1766 & PR #1769: apps/platform/app/Services/Mail/JmapOwnerSentAppender.php, apps/platform/app/Jobs/SubmitNativeExternalMail.php (pilot_access_token config fix), apps/platform/resources/js/pages/mail-center.tsx, apps/platform/resources/js/pages/operator-mail-engine.tsx.',
    },
    {
        id: 'kmj-mailbox-worldclass-ux-20261228',
        title: 'KMJ Mail: owner JMAP Email/set actions (auto mark-read, trash, archive, spam, star, restore, delete forever) and UX/UI overhaul',
        state: 'active',
        detail: 'Adds owner-only POST operator/mail/jmap/messages/action backed by JmapOwnerActionTransport (server-resolved mailbox roles, trash-only permanent delete guard), optimistic auto mark-as-read on open with rollback, bulk select bar, hover quick actions, undo toast, keyboard shortcuts (J/K/S/U/E/#/Del/Esc), and NativeMailPreviewToolbar with bounce diagnostics.',
        evidence:
            'PR #1764: apps/platform/app/Services/Mail/JmapOwnerActionTransport.php, apps/platform/app/Http/Controllers/JmapOwnerMessageActionController.php, apps/platform/routes/workforce-mail.php, apps/platform/resources/js/components/jmap-owner-inbox.tsx, apps/platform/resources/js/components/native-mail-preview-toolbar.tsx, apps/platform/tests/Feature/Mail/JmapOwnerMessageActionEndpointTest.php.',
    },
    {
        id: 'modelfabric-full-autopilot-live-catalog-20261228',
        title: 'ModelFabric: live catalog patterns for NVIDIA NIM, Hugging Face, and Gemini 3 Flash with instant auto-admit on recheck',
        state: 'active',
        detail: 'Expands ModelFabricPresetRules with live-verified zero-spend chat patterns for NVIDIA NIM (google/gemma-3-*, nvidia/nemotron-3*, nvidia/cosmos-reason*, bigcode/starcoder2-*), Hugging Face router (Qwen/Qwen2.5-72B-*, Qwen/Qwen2.5-Coder-*, Qwen/Qwen3-14B*, Qwen/Qwen3-235B-*, CohereLabs/c4ai-command-*, LiquidAI/LFM*), and Gemini 3 Flash (models/gemini-3-flash*), and triggers ensureForProvider() + apply() immediately on store(), key replace update(), and test() Recheck models.',
        evidence:
            'apps/platform/app/Services/AiProviders/ModelFabricPresetRules.php, apps/platform/app/Http/Controllers/AiProviderController.php.',
    },
    {
        id: 'modelfabric-autopilot-preset-rules-20261228',
        title: 'ModelFabric: autonomous zero-spend preset free-model admission, auto-renewal, and auth alerts',
        state: 'active',
        detail: 'Adds ModelFabricPresetRules service for zero-spend owner preset rules (Gemini, NVIDIA NIM, Cohere, Groq, Cerebras, Mistral) respecting revoked rules and NON_CHAT exclusions, wires --auto-admit into modelfabric:refresh on a 6-hour schedule with 7-day expiry auto-renewal and secret-free auth_failed alerts, and verifies behavior in ModelFabricAutopilotTest.',
        evidence:
            'apps/platform/app/Services/AiProviders/ModelFabricPresetRules.php, apps/platform/app/Console/Commands/ModelFabricRefreshCommand.php, apps/platform/routes/console.php, apps/platform/tests/Feature/ModelFabricAutopilotTest.php.',
    },
    {
        id: 'super-admin-kristi-live-modelfabric-pool-20261228',
        title: 'Super Admin: sync /operator/kristi 7-tier Free LLM Pool live with connected ModelFabric providers',
        state: 'active',
        detail: 'Replaces static configured flags in routes/kristi-admin.php with live AiProvider and ProviderManager::admittedFreeModels() status for Groq, OpenRouter, Gemini, NVIDIA NIM, and ModelFabric Gateway, adds a live Status badge column and connected-tier KPI to operator-kristi.tsx, and verifies connected vs. evidence-pending provider reporting in KristiAdminControlCenterTest.',
        evidence:
            'apps/platform/routes/kristi-admin.php, apps/platform/resources/js/pages/operator-kristi.tsx, apps/platform/tests/Feature/KristiAdminControlCenterTest.php.',
    },
    {
        id: 'super-admin-kristi-ui-polish-20261228',
        title: 'Super Admin: /operator/kristi UI/UX polish (hero button contrast, dark switch toggle, Exact SHA pills, idle gate preview)',
        state: 'active',
        detail: 'Polishes operator-kristi.tsx with dark translucent contrast scrims on hero ModelFabric/Operations buttons, an accessible dark role="switch" toggle replacing the raw browser checkbox, amber Required pills in the Exact SHA column, and an idle-state Selected Gate Preview card in Live Policy Gate Evaluator.',
        evidence: 'apps/platform/resources/js/pages/operator-kristi.tsx.',
    },
    {
        id: 'super-admin-kristi-supreme-orchestrator-20261228',
        title: 'Super Admin: Kristi v4.5 Supreme Ecosystem Orchestrator policy matrix and 8-product fleet panel on /operator/kristi',
        state: 'active',
        detail: 'Extends /operator/kristi (routes/kristi-admin.php and operator-kristi.tsx) with the Kristi v4.5 Human-on-the-Loop L3/L4 Supreme Ecosystem Orchestrator policy matrix (5m cycle, 3/hr auto-retry circuit breaker, 30m escalation cooldown, Tier A-D boundaries), 8-product KMJ Ecosystem fleet grid, and matching Feature test assertions in KristiAdminControlCenterTest.',
        evidence:
            'apps/platform/routes/kristi-admin.php, apps/platform/resources/js/pages/operator-kristi.tsx, apps/platform/tests/Feature/KristiAdminControlCenterTest.php.',
    },
    {
        id: 'super-admin-kristi-control-center-20261227',
        title: 'Super Admin: Kristi AI Control Center (/operator/kristi) with 7-tier Free Cloud LLM pool and live policy evaluator',
        state: 'active',
        detail: 'Adds owner-gated /operator/kristi inside Super Admin (routes/kristi-admin.php registered in bootstrap/app.php) with governed capability matrix, ADR-005/ADR-009 live policy gate evaluator calling /api/v1/owner/kristi/evaluate, zero-card 7-tier Free Cloud LLM rotation pool table (no secrets exposed), and nav links in OperatorModuleNavigation, OwnerModuleShell, and OperatorWorkspaceMap.',
        evidence:
            'apps/platform/routes/kristi-admin.php, apps/platform/bootstrap/app.php, apps/platform/resources/js/pages/operator-kristi.tsx, apps/platform/resources/js/components/operator-module-navigation.tsx, apps/platform/resources/js/layouts/owner-module-shell.tsx, apps/platform/resources/js/components/operator-workspace-map.tsx.',
    },
    {
        id: 'digital-services-seo-jsonld-20261227',
        title: 'Digital Services: truthful schema.org JSON-LD (WebPage, Service ItemList, BreadcrumbList) and Twitter Card metadata',
        state: 'active',
        detail: 'Adds schema.org WebPage, 4-service ItemList, and BreadcrumbList JSON-LD plus Twitter Card tags to /digital-services (digital-services.blade.php) describing only the four visible remote services without fake offers or ratings.',
        evidence:
            'apps/platform/resources/views/digital-services.blade.php, apps/platform/tests/Feature/DigitalServicesTest.php.',
    },
    {
        id: 'codebridge-v5-installers-pin-20261227',
        title: 'CodeBridge: pin Linux /install and Windows 1-click bootstrap installers to verified v5.0.0 HEAD (5eae941e)',
        state: 'active',
        detail: 'Updates /install (routes/web.php) and /install-codebridge-windows.ps1 (resources/codebridge/install-windows-device.ps1) to pin kmj-codebridge v5.0.0 main SHA 5eae941e9371ed04ad61cc5cdf5c576c432efd9a while keeping credential-free bootstrap and dynamic SHA-256 launcher verification intact.',
        evidence:
            'apps/platform/routes/web.php, apps/platform/resources/codebridge/install-windows-device.ps1, apps/platform/tests/Feature/CodeBridgeInstallerBootstrapTest.php.',
    },
    {
        id: 'codebridge-v5-public-product-page-20261227',
        title: 'CodeBridge: align /products/kmj-codebridge public catalog copy and SEO answers with v5.0.0 developer preview',
        state: 'active',
        detail: 'Updates PublicProductCatalog and ProductAnswers for kmj-codebridge to surface the live v5.0.0 developer preview on GitHub and 1-command /connect AI client setup while preserving fail-closed preregister access and not-on-sale billing invariants.',
        evidence:
            'apps/platform/app/Services/Commerce/PublicProductCatalog.php, apps/platform/app/Services/Seo/ProductAnswers.php, apps/platform/tests/Feature/ProductDiscoveryContentTest.php.',
    },
    {
        id: 'codebridge-universal-ai-setup-20261227',
        title: 'CodeBridge: Universal 1-Command AI Auto-Setup for Windows, macOS, Linux, and Web AI clients',
        state: 'active',
        detail: 'Adds /install-ai-universal.ps1 and /install-ai-universal.sh endpoints that safely merge https://kmjtechno.com/mcp into all detected AI apps (OpenAI Codex, Antigravity, Gemini CLI, Claude Code, Cursor, VS Code, Windsurf) without touching API keys, plus a Universal Setup hero card on /services/kmj-codebridge.',
        evidence:
            'apps/platform/app/Http/Controllers/CodeBridgeUniversalSetupController.php, routes/codebridge-windows-installer.php, components/codebridge/ai-quick-connect.tsx, tests/Feature/CodeBridgeUniversalSetupTest.php.',
    },
    {
        id: 'codebridge-control-center-ux-overhaul-20261227',
        title: 'CodeBridge: Control Center UX/UI overhaul — horizontal top tabs, balanced setup grid, 5-col KPI strip',
        state: 'active',
        detail: 'Replaces the duplicate 220px left sidebar rail with a horizontal top tab bar, collapses specialized ChatGPT Desktop and P520 Calibration Pro connectors into a details accordion to eliminate ~700px of empty vertical void, fixes the 4+1 orphan KPI row to a 5-column strip, tones down competing red CTAs, merges stacked disclaimer banners, and adds a direct Global Fleet View link for owners.',
        evidence:
            'apps/platform/resources/js/components/codebridge/control-center-hub.tsx, pages/services/codebridge.tsx, components/codebridge/device-control-center.tsx.',
    },
    {
        id: 'super-admin-ux-polish-kristi-health-20261227',
        title: 'Super Admin: default collapsed Kristi drawer and live systemHealth on /operator',
        state: 'active',
        detail: 'Defaults KristiOwnerAssistant conversation drawer to collapsed on initial load and passes the live 7-row OwnerSystemHealthSnapshot to /operator as well as /super-admin.',
        evidence:
            'PR #1741: apps/platform/resources/js/components/kristi-owner-assistant.tsx and apps/platform/routes/web.php.',
    },
    {
        id: 'super-admin-codebridge-fleet-health-20261227',
        title: 'Super Admin: CodeBridge global fleet view, live gateway health probe, and KSLP row controls',
        state: 'active',
        detail: 'Wires OwnerSystemHealthSnapshot CodeBridge row to bounded fail-closed /api/v5/connect-status probe, adds owner-gated /operator/codebridge/fleet cross-organization fleet view, and hardens KSLP per-row plan controls.',
        evidence:
            'OwnerSystemHealthSnapshot, routes/codebridge-admin.php, operator-codebridge-fleet.tsx, operator-codebridge-owner.tsx, operator-kslp.tsx, OwnerSystemHealthSnapshotTest, and CodeBridgeAdminHttpTest.',
    },
    {
        id: 'codebridge-revenue-plans-kslp-mapping-20261227',
        title: 'CodeBridge: canonical INR/USD revenue plans, KSLP tier mapping, and Control Center Billing comparison',
        state: 'active',
        detail: 'Adds CodeBridgePlanCatalog as the single source of truth for Community Free (₹0/$0), Solo Pro (₹149/$3.99), HyperSpeed Team (₹399/$6.99), and Agency & Business plans with bidirectional KSLP plan mapping, fail-closed UPI/card checkout rail metadata, HostedUsagePreview wiring, and Billing tab plan comparison.',
        evidence:
            'apps/platform/app/Services/Licensing/CodeBridge/CodeBridgePlanCatalog.php, HostedUsagePreview.php, control-center-hub.tsx, CodeBridgePlanCatalogTest.php.',
    },
    {
        id: 'codebridge-customer-dashboard-ux-20261226',
        title: 'CodeBridge: 4-tab Customer Control Center, ?profile=core + /connect + Gemini 1-click Copy, Inertia device pairing',
        state: 'active',
        detail: 'Simplifies the customer CodeBridge Control Center from 7 to 4 tabs with legacy hash compatibility, adds ?profile=core fast-connect copy and /connect portal actions, updates /install to verified kmj-codebridge HEAD 0afc777e, and migrates /codebridge/pair from Blade to Inertia React.',
        evidence:
            'apps/platform/resources/js/components/codebridge/control-center-hub.tsx, pages/services/codebridge.tsx, pages/services/codebridge-pair.tsx, routes/web.php.',
    },
    {
        id: 'codebridge-faster-cheaper-plans-sync-20261226',
        title: 'CodeBridge: faster and cheaper hosted plan catalog sync (Solo Pro ₹149, HyperSpeed Team ₹399)',
        state: 'active',
        detail: 'Synchronizes HostedUsagePreview customer workspace plan comparison with the canonical kmj-codebridge manifest: Community Free (15K calls), Solo Pro (₹149/mo, 250K calls), HyperSpeed Team (₹399/user/mo, 1M calls), and Agency & Business.',
        evidence:
            'apps/platform/app/Services/CodeBridge/HostedUsagePreview.php aligned with kmj-codebridge PR #1751 (0afc777e).',
    },
    {
        id: 'codebridge-p0-security-and-kslp-plan-fix-20261226',
        title: 'CodeBridge: tenant-scoped pairing count and KSLP change_plan route fix',
        state: 'active',
        detail: 'Fixes unreachable KSLP admin change_plan match arm before default abort(422) and scopes CodeBridge entitlement pending_pairings count to the active tenant approved pairings.',
        evidence:
            'PR #1733: apps/platform/routes/kslp-admin.php and apps/platform/routes/web.php verified by Laravel feature tests and foundation checks.',
    },
    {
        id: 'p0-tenant-pairing-and-products-route-20261226',
        title: 'P0: tenant-scoped dashboard pending_pairings and unique operator/products POST route',
        state: 'active',
        detail: 'Scopes dashboard CodeBridge pending_pairings count to the active tenant approved pairings and removes the shadowed duplicate POST operator/products route from commerce-sales.php.',
        evidence:
            'apps/platform/routes/web.php and apps/platform/routes/commerce-sales.php verified via php -l and CI.',
    },
    {
        id: 'global-digital-services-20261226',
        title: 'Remote digital services and public product discovery',
        state: 'active',
        detail: 'PR #1731 connects four digital services and a private sitemap comparison to the sales desk. It also updates discovery routes and product metadata. Review, recovery verification and rollout remain open.',
        evidence:
            'DigitalServicesTest, SalesEnquiryTest and check-public-discovery.test.mjs',
    },
    {
        id: 'omnidesk-windows-evaluation-tour-20261224',
        title: 'OmniDesk Windows evaluation, premium plans and enquiries',
        state: 'active',
        detail: 'PR #1726 published the Windows evaluation page and GitHub Latest download. PR #1727 adds premium plan cards, billing display, a Team budget calculator, 19 feature cards, text-only competitor comparisons and plan-specific sales enquiry context. Integrated CI, owner review and release checks are pending.',
        evidence:
            'PR #1726; PR #1727; scripts/check-product-page.test.mjs; SalesEnquiryTest',
    },
    {
        id: 'modelfabric-intelligence-wiring-20261223',
        title: 'ModelFabric live wiring of RetryHintTracker, DegradationTracker, ToolCallRescue, and scheduled CooldownProbeService',
        state: 'active',
        detail: 'Wires honest multi-route RetryHintTracker, hysteresis-guarded DegradationTracker, opt-in schema-gated inline ToolCallRescue, and automatic 2-minute modelfabric:probe-cooldowns early recovery directly into ModelFabricGateway and Laravel console scheduling.',
        evidence: 'ModelFabricIntelligenceWiringTest',
    },
    {
        id: 'modelfabric-freellmapi-intelligence-20261223',
        title: 'ModelFabric FreeLLMAPI (MIT) routing & resilience intelligence modules',
        state: 'active',
        detail: 'Adopts honest RetryHintTracker, hysteresis-guarded DegradationTracker, schema-gated inline ToolCallRescue, and heuristic CooldownProbeService while preserving verified zero-cost, owner-attested, fail-closed PostgreSQL routing.',
        evidence: 'ModelFabricFreeLlmApiIntelligenceTest',
    },
    {
        id: 'modelfabric-attested-groq-native-coding-20261223',
        title: 'ModelFabric attested free-tier Groq native coding route (opt-in)',
        state: 'active',
        detail: 'Adds fail-closed NativeGroqAdmission and explicit MODELFABRIC_NATIVE_CODING_GROQ_ENABLED opt-in (default off) for owner-attested free no-training Groq coding routes while keeping OpenRouter exact-zero receipt primary and unchanged.',
        evidence: 'ModelFabricAttestedGroqNativeCodingTest',
    },
    {
        id: 'native-mail-v7-html-styles-compose-20261223',
        title: 'KMJ Mail V7: safe inline HTML styles/images, always-visible inbox in compose, and theme/signature bar',
        state: 'active',
        detail: 'Preserves safe inline CSS, bgcolor, % dimensions and bounded data:image/https images in JmapSafeHtmlSanitizer and iframe CSP, keeps JmapOwnerInbox visible beside Compose smarter, and exposes the 6 KMJ Enterprise HTML themes with JSON switching.',
        evidence:
            'PR #1715: JmapSafeHtmlSanitizer, JmapRichMessageTest, OwnerNativeSmtpController, NativeMailController, mail-center.tsx, kmj-mail-approved.css.',
    },
    {
        id: 'modelfabric-openrouter-429-source-20261223',
        title: 'ModelFabric OpenRouter 429 limit-source diagnostics',
        state: 'active',
        detail: 'Classifies OpenRouter 429 error.metadata.limit_source into allowlisted account-minute, upstream shared pool, or unknown labels for quota observations and the routing overview without caching raw bodies or secrets.',
        evidence: 'OpenRouterThrottleTest and ModelFabricLimitsTest',
    },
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
        id: 'product-cloud-complete-structured-draft',
        title: 'Complete structured product drafts',
        state: 'verified',
        detail: 'A real zero-cost cloud response stopped at the token limit and produced invalid JSON. PR #622 aligns a concise bounded product schema with an 8000-token budget, requests strict structured output, and refuses any non-stop completion before parsing or applying it. Generated content remains reviewable and unsaved; manual editing limits are preserved.',
        evidence:
            'Owner execution on exact staging source fe4045acd08d50a7438dbfc6fee0610b02e1df50 confirms both HTTP200, usage cost ZERO, finish_reason=stop and PASS_COMPLETE_VALIDATED_ZERO_COST_UNSAVED. All 10 PR checks and staging promotion passed. No product write or production change occurred.',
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
        id: 'authority-foundation',
        title: 'Authority foundation',
        state: 'verified',
        detail: 'Architecture + authority chain with audited, idempotent entitlement issuance and revocation',
        evidence:
            'Foundation verification + PR #174 entitlement revocation exact-head evidence',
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
        id: 'payment-reconciliation',
        title: 'Payment reconciliation',
        state: 'verified',
        detail: 'Provider-neutral reconciliation boundary',
        evidence: 'PR #74',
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
        id: 'production-hardening',
        title: 'Production hardening',
        state: 'verified',
        detail: 'Ops Command Center + owner-gated production readiness',
        evidence:
            'PR #97 + PR #98 + completed issue #95 + OperatorOpsConsoleTest',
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
        title: 'Mail: native JMAP safe HTML reader, HTTPS images and V6 compose workspace',
        state: 'active',
        detail: 'Server-sanitized HTML email reader with safe HTTPS remote image support, compact V6 compose pane, and on-demand AI Copilot drawer.',
        evidence:
            'PR #1712: JmapSafeHtmlSanitizer, JmapRichMessage, JmapRichMessageTest, jmap-owner-inbox.tsx, mail-ai-copilot.tsx, and kmj-mail-approved.css.',
    },
    ...archivedDeliveryMilestones1,
    ...archivedDeliveryMilestones2,
    ...archivedDeliveryMilestones3,
    ...archivedDeliveryMilestones4,
    ...archivedDeliveryMilestones5,
    ...archivedDeliveryMilestones6,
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
