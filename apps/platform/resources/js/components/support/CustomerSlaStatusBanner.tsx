export type SlaComplianceState = 'on-track' | 'at-risk' | 'breached';

export interface CustomerSlaSnapshot {
    tier: string;
    responseTargetMinutes: number;
    openCriticalCount: number;
    state: SlaComplianceState;
}

export interface CustomerSlaStatusBannerProps {
    snapshot: CustomerSlaSnapshot;
    onEscalateTicket?: () => void;
    className?: string;
}

export function isSlaBreachRiskActive(snapshot: CustomerSlaSnapshot): boolean {
    return snapshot.state !== 'on-track' || snapshot.openCriticalCount > 0;
}

function slaTone(state: SlaComplianceState): string {
    if (state === 'on-track') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'at-risk') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function CustomerSlaStatusBanner({
    snapshot,
    onEscalateTicket,
    className = '',
}: CustomerSlaStatusBannerProps) {
    const riskActive = isSlaBreachRiskActive(snapshot);

    return (
        <section
            aria-label="Customer SLA status"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {snapshot.tier} SLA Status
                    </h3>
                    <p className="text-xs text-slate-500">
                        Target: {snapshot.responseTargetMinutes} min response
                    </p>
                </div>
                {onEscalateTicket ? (
                    <button
                        type="button"
                        onClick={onEscalateTicket}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Escalate Ticket
                    </button>
                ) : null}
            </div>

            {riskActive ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    SLA_BREACH_RISK_ACTIVE
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    Open critical: {snapshot.openCriticalCount}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${slaTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
