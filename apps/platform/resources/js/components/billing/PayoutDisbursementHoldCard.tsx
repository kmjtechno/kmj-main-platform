export type PayoutHoldState = 'released' | 'review' | 'held';

export interface PayoutDisbursementSnapshot {
    batchId: string;
    amountLabel: string;
    kycVerified: boolean;
    state: PayoutHoldState;
}

export interface PayoutDisbursementHoldCardProps {
    snapshot: PayoutDisbursementSnapshot;
    onReviewHold?: () => void;
    className?: string;
}

export function isPayoutHoldActive(
    snapshot: PayoutDisbursementSnapshot,
): boolean {
    return !snapshot.kycVerified || snapshot.state !== 'released';
}

function holdTone(state: PayoutHoldState): string {
    if (state === 'released') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'review') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function PayoutDisbursementHoldCard({
    snapshot,
    onReviewHold,
    className = '',
}: PayoutDisbursementHoldCardProps) {
    const held = isPayoutHoldActive(snapshot);

    return (
        <section
            aria-label="Payout disbursement hold"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Payout Disbursement Guard
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        Batch {snapshot.batchId}
                    </p>
                </div>
                {onReviewHold ? (
                    <button
                        type="button"
                        onClick={onReviewHold}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Review Hold
                    </button>
                ) : null}
            </div>

            {held ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    PAYOUT_HOLD_VERIFICATION_REQUIRED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="font-medium text-slate-700">
                    {snapshot.amountLabel}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${holdTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
