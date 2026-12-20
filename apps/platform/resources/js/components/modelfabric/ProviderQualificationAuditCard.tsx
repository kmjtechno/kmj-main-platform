type QualificationStatus = 'qualified' | 'revoked' | 'expired' | 'blocked';

export interface ProviderQualificationRecord {
    providerKey: string;
    displayName: string;
    status: QualificationStatus;
    zeroPriceVerified: boolean;
    noTrainingVerified: boolean;
    privateSourceConsent: boolean;
    remainingQuota: number;
    evidenceExpiresAtUtc: string;
    reasonCode: string;
}

export interface ProviderQualificationAuditCardProps {
    records: ProviderQualificationRecord[];
    onRenewEvidence?: (providerKey: string) => void;
    onRevokeProvider?: (providerKey: string) => void;
}

export function hasEligibleFreeRoute(
    records: ProviderQualificationRecord[],
): boolean {
    return records.some(
        (item) =>
            item.status === 'qualified' &&
            item.zeroPriceVerified &&
            item.noTrainingVerified &&
            item.privateSourceConsent &&
            item.remainingQuota > 0,
    );
}

export function ProviderQualificationAuditCard({
    records,
    onRenewEvidence,
    onRevokeProvider,
}: ProviderQualificationAuditCardProps) {
    const routeAvailable = hasEligibleFreeRoute(records);

    return (
        <section
            aria-label="ModelFabric Provider Qualification Audit"
            className="space-y-5 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-emerald-400 uppercase">
                        Zero-Cost Admission Policy
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        Provider Qualification Audit
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    {routeAvailable
                        ? 'Verified Free Route Ready'
                        : 'NO_FREE_ROUTE_AVAILABLE'}
                </span>
            </header>

            {!routeAvailable && (
                <div
                    className="rounded-xl border border-rose-500/40 bg-rose-950/30 p-4 text-xs text-rose-200"
                    role="alert"
                >
                    Fail-closed active: no paid or local fallback is permitted
                    when verified zero-cost provider evidence is missing.
                </div>
            )}

            <ul className="space-y-3">
                {records.map((item) => (
                    <li
                        className="rounded-xl border border-slate-800 bg-slate-900/70 p-4"
                        key={item.providerKey}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p className="text-sm font-semibold text-white">
                                    {item.displayName}
                                </p>
                                <p className="text-xs text-slate-400">
                                    {item.reasonCode} · Quota:{' '}
                                    {item.remainingQuota}
                                </p>
                            </div>
                            <span className="rounded-full border border-slate-700 px-2.5 py-0.5 text-xs text-slate-200 uppercase">
                                {item.status}
                            </span>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2 text-xs text-slate-300">
                            <span>
                                Zero-Price:{' '}
                                {item.zeroPriceVerified ? 'Yes' : 'No'}
                            </span>
                            <span>
                                No-Training:{' '}
                                {item.noTrainingVerified ? 'Yes' : 'No'}
                            </span>
                            <span>
                                Expires: {item.evidenceExpiresAtUtc}
                            </span>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {onRenewEvidence && (
                                <button
                                    className="min-h-11 rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-4 py-2 text-xs font-medium text-emerald-200 transition hover:bg-emerald-500/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-400"
                                    onClick={() =>
                                        onRenewEvidence(item.providerKey)
                                    }
                                    type="button"
                                >
                                    Renew Evidence
                                </button>
                            )}
                            {onRevokeProvider && (
                                <button
                                    className="min-h-11 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-2 text-xs font-medium text-rose-200 transition hover:bg-rose-500/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-400"
                                    onClick={() =>
                                        onRevokeProvider(item.providerKey)
                                    }
                                    type="button"
                                >
                                    Revoke Route
                                </button>
                            )}
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
