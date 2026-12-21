export type CommissionPayoutState = 'approved' | 'pending' | 'blocked';

export interface PartnerCommissionSnapshot {
    partnerName: string;
    commissionLabel: string;
    dealCount: number;
    state: CommissionPayoutState;
}

export interface PartnerCommissionPayoutCardProps {
    payout: PartnerCommissionSnapshot;
    onApprovePayout?: () => void;
    className?: string;
}

export function requiresCommissionApproval(
    payout: PartnerCommissionSnapshot,
): boolean {
    return payout.state !== 'approved';
}

function payoutTone(state: CommissionPayoutState): string {
    if (state === 'approved') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'pending') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function PartnerCommissionPayoutCard({
    payout,
    onApprovePayout,
    className = '',
}: PartnerCommissionPayoutCardProps) {
    const needsApproval = requiresCommissionApproval(payout);

    return (
        <section
            aria-label="Partner commission payout"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {payout.partnerName}
                    </h3>
                    <p className="text-xs text-slate-500">
                        {payout.dealCount} qualified deals
                    </p>
                </div>
                {needsApproval && onApprovePayout ? (
                    <button
                        type="button"
                        onClick={onApprovePayout}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Approve Payout
                    </button>
                ) : null}
            </div>

            {needsApproval ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"
                >
                    COMMISSION_APPROVAL_REQUIRED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="font-medium text-slate-700">
                    {payout.commissionLabel}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${payoutTone(payout.state)}`}
                >
                    {payout.state}
                </span>
            </div>
        </section>
    );
}
