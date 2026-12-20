type RiskTier = 'A' | 'B' | 'C' | 'D';

export interface KristiKernelDecisionRecord {
    decisionId: string;
    capabilityKey: string;
    riskTier: RiskTier;
    policyVerdict: 'allow' | 'approval_required' | 'diagnose_only' | 'denied';
    approvalTokenPresent: boolean;
    verifierPassed: boolean;
    freeRouteCode: string;
    recordedAtUtc: string;
}

export interface KristiRiskTierAuditPanelProps {
    decisions: KristiKernelDecisionRecord[];
    onApproveTierC?: (decisionId: string) => void;
}

export function isTierBlockedFromAutoRun(tier: RiskTier): boolean {
    return tier === 'C' || tier === 'D';
}

export function KristiRiskTierAuditPanel({
    decisions,
    onApproveTierC,
}: KristiRiskTierAuditPanelProps) {
    return (
        <section
            aria-label="Kristi Governed Kernel Risk Tier Audit"
            className="space-y-5 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="border-b border-slate-800 pb-4">
                <p className="text-xs font-semibold tracking-wider text-violet-400 uppercase">
                    ADR-005 Governed Layer
                </p>
                <h2 className="text-lg font-semibold text-white">
                    Kristi Risk Tier Audit Log
                </h2>
            </header>

            <ul className="space-y-3">
                {decisions.map((item) => {
                    const needsOwner =
                        item.riskTier === 'C' &&
                        item.policyVerdict === 'approval_required';

                    return (
                        <li
                            className="rounded-xl border border-slate-800 bg-slate-900/70 p-4"
                            key={item.decisionId}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p className="text-sm font-semibold text-white">
                                        {item.capabilityKey}
                                    </p>
                                    <p className="text-xs text-slate-400">
                                        Tier {item.riskTier} ·{' '}
                                        {item.policyVerdict} ·{' '}
                                        {item.freeRouteCode}
                                    </p>
                                </div>
                                <span
                                    aria-live="polite"
                                    className="rounded-full border border-slate-700 bg-slate-950 px-3 py-1 text-xs font-medium text-slate-200"
                                >
                                    {item.verifierPassed
                                        ? 'Verified'
                                        : 'Unverified'}
                                </span>
                            </div>

                            {item.riskTier === 'D' && (
                                <p className="mt-2 text-xs text-amber-300">
                                    Tier D destructive actions remain
                                    diagnose-only.
                                </p>
                            )}

                            {needsOwner && onApproveTierC && (
                                <button
                                    className="mt-3 min-h-11 rounded-xl border border-violet-400/50 bg-violet-500/15 px-4 py-2 text-xs font-medium text-violet-100 transition hover:bg-violet-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-400"
                                    onClick={() =>
                                        onApproveTierC(item.decisionId)
                                    }
                                    type="button"
                                >
                                    Approve with Passkey
                                </button>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
