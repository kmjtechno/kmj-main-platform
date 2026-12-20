type PrivateRouteVerdict = 'eligible' | 'blocked_paid' | 'blocked_consent';

export interface PrivateRouteAuditSummary {
    routeKey: string;
    verdict: PrivateRouteVerdict;
    zeroCostVerified: boolean;
    privacyConsentVerified: boolean;
    reasonCode: string;
}

export interface PrivateRouteGuardBannerProps {
    summary: PrivateRouteAuditSummary;
    onRefreshAudit?: () => void;
}

export function isPrivateRouteAllowed(
    summary: PrivateRouteAuditSummary,
): boolean {
    return (
        summary.verdict === 'eligible' &&
        summary.zeroCostVerified &&
        summary.privacyConsentVerified
    );
}

export function PrivateRouteGuardBanner({
    summary,
    onRefreshAudit,
}: PrivateRouteGuardBannerProps) {
    const allowed = isPrivateRouteAllowed(summary);

    return (
        <section
            aria-label="ModelFabric Private Route Guard"
            className="space-y-4 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-amber-400 uppercase">
                        Private Route Eligibility Guard
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        {summary.routeKey}
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    {allowed ? 'PRIVATE_ROUTE_ELIGIBLE' : 'FAIL_CLOSED_BLOCKED'}
                </span>
            </header>

            <p className="text-xs text-slate-300">
                Reason: {summary.reasonCode} · Zero-Cost:{' '}
                {summary.zeroCostVerified ? 'Yes' : 'No'}
            </p>

            {onRefreshAudit && (
                <button
                    className="min-h-11 rounded-xl border border-amber-400/50 bg-amber-500/15 px-4 py-2 text-xs font-medium text-amber-100 transition hover:bg-amber-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400"
                    onClick={onRefreshAudit}
                    type="button"
                >
                    Reverify Route
                </button>
            )}
        </section>
    );
}
