export type QuotaGuardState = 'normal' | 'warning' | 'tripped';

export interface TenantQuotaBurnRecord {
    tenantName: string;
    usedUnits: number;
    limitUnits: number;
    windowLabel: string;
    state: QuotaGuardState;
}

export interface TenantQuotaBurnGuardProps {
    record: TenantQuotaBurnRecord;
    onResetWindow?: () => void;
    className?: string;
}

export function isQuotaGuardTripped(record: TenantQuotaBurnRecord): boolean {
    return record.state === 'tripped' || record.usedUnits >= record.limitUnits;
}

function guardTone(state: QuotaGuardState): string {
    if (state === 'normal') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'warning') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function TenantQuotaBurnGuard({
    record,
    onResetWindow,
    className = '',
}: TenantQuotaBurnGuardProps) {
    const tripped = isQuotaGuardTripped(record);
    const ratio =
        record.limitUnits > 0
            ? Math.min(
                  100,
                  Math.round((record.usedUnits / record.limitUnits) * 100),
              )
            : 100;

    return (
        <section
            aria-label="Tenant quota burn guard"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {record.tenantName} Quota Guard
                    </h3>
                    <p className="text-xs text-slate-500">
                        Window: {record.windowLabel}
                    </p>
                </div>
                {onResetWindow ? (
                    <button
                        type="button"
                        onClick={onResetWindow}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Reset Window
                    </button>
                ) : null}
            </div>

            {tripped ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    QUOTA_GUARD_TRIPPED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    {record.usedUnits} / {record.limitUnits} units ({ratio}%)
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${guardTone(record.state)}`}
                >
                    {record.state}
                </span>
            </div>
        </section>
    );
}
