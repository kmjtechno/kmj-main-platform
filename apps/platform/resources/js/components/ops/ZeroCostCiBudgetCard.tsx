export type CiBudgetState = 'within-free' | 'near-cap' | 'blocked';

export interface ZeroCostCiBudgetSnapshot {
    usedMinutes: number;
    freeLimitMinutes: number;
    paidMinutes: number;
    state: CiBudgetState;
}

export interface ZeroCostCiBudgetCardProps {
    snapshot: ZeroCostCiBudgetSnapshot;
    onAuditWorkflows?: () => void;
    className?: string;
}

export function isCiBudgetZeroCostCompliant(
    snapshot: ZeroCostCiBudgetSnapshot,
): boolean {
    return (
        snapshot.paidMinutes === 0 &&
        snapshot.usedMinutes <= snapshot.freeLimitMinutes &&
        snapshot.state !== 'blocked'
    );
}

function budgetTone(state: CiBudgetState): string {
    if (state === 'within-free') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'near-cap') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function ZeroCostCiBudgetCard({
    snapshot,
    onAuditWorkflows,
    className = '',
}: ZeroCostCiBudgetCardProps) {
    const compliant = isCiBudgetZeroCostCompliant(snapshot);

    return (
        <section
            aria-label="Zero cost CI budget"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Zero-Cost CI Budget
                    </h3>
                    <p className="text-xs text-slate-500">
                        Paid minutes: {snapshot.paidMinutes}
                    </p>
                </div>
                {onAuditWorkflows ? (
                    <button
                        type="button"
                        onClick={onAuditWorkflows}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Audit Workflows
                    </button>
                ) : null}
            </div>

            {!compliant ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    CI_BUDGET_GUARD_ACTIVE
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    {snapshot.usedMinutes} / {snapshot.freeLimitMinutes} free
                    min
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${budgetTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
