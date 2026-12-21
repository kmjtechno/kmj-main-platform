export type DunningStage = 'current' | 'retrying' | 'expired';

export interface BillingDunningSnapshot {
    invoiceRef: string;
    attemptCount: number;
    graceDaysLeft: number;
    stage: DunningStage;
}

export interface BillingDunningRetryGuardProps {
    snapshot: BillingDunningSnapshot;
    onRetryCharge?: () => void;
    className?: string;
}

export function isDunningGraceExpired(
    snapshot: BillingDunningSnapshot,
): boolean {
    return snapshot.stage === 'expired' || snapshot.graceDaysLeft <= 0;
}

function dunningTone(stage: DunningStage): string {
    if (stage === 'current') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (stage === 'retrying') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function BillingDunningRetryGuard({
    snapshot,
    onRetryCharge,
    className = '',
}: BillingDunningRetryGuardProps) {
    const expired = isDunningGraceExpired(snapshot);

    return (
        <section
            aria-label="Billing dunning retry guard"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Invoice {snapshot.invoiceRef}
                    </h3>
                    <p className="text-xs text-slate-500">
                        Attempts: {snapshot.attemptCount}
                    </p>
                </div>
                {onRetryCharge ? (
                    <button
                        type="button"
                        onClick={onRetryCharge}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Retry Charge
                    </button>
                ) : null}
            </div>

            {expired ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    DUNNING_GRACE_EXPIRED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    Grace left: {snapshot.graceDaysLeft}d
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${dunningTone(snapshot.stage)}`}
                >
                    {snapshot.stage}
                </span>
            </div>
        </section>
    );
}
