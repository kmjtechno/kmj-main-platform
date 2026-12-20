export interface CustomerCreditSnapshot {
    accountName: string;
    balanceCents: number;
    pendingCents: number;
    currency: string;
}

export interface CustomerCreditLedgerCardProps {
    snapshot: CustomerCreditSnapshot;
    onAuditLedger?: () => void;
    className?: string;
}

export function isCreditBalanceNegative(
    snapshot: CustomerCreditSnapshot,
): boolean {
    return snapshot.balanceCents < 0;
}

export function CustomerCreditLedgerCard({
    snapshot,
    onAuditLedger,
    className = '',
}: CustomerCreditLedgerCardProps) {
    const negative = isCreditBalanceNegative(snapshot);
    const balance = (snapshot.balanceCents / 100).toFixed(2);
    const pending = (snapshot.pendingCents / 100).toFixed(2);

    return (
        <section
            aria-label="Customer credit ledger"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {snapshot.accountName} Credits
                    </h3>
                    <p className="text-xs text-slate-500">
                        Pending: {snapshot.currency} {pending}
                    </p>
                </div>
                {onAuditLedger ? (
                    <button
                        type="button"
                        onClick={onAuditLedger}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Audit Ledger
                    </button>
                ) : null}
            </div>

            {negative ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    CREDIT_BALANCE_NEGATIVE_HOLD
                </p>
            ) : null}

            <p className="mt-3 text-sm font-semibold text-slate-900">
                {snapshot.currency} {balance}
            </p>
        </section>
    );
}
