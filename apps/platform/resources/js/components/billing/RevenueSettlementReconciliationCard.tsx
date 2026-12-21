type GatewayProvider = 'razorpay' | 'cashfree';

export interface SettlementLedgerSnapshot {
    gateway: GatewayProvider;
    capturedInr: number;
    refundedInr: number;
    refundLedgerValid: boolean;
    reconciledAtUtc: string;
}

export interface RevenueSettlementReconciliationCardProps {
    snapshot: SettlementLedgerSnapshot;
    onExportReceipt?: () => void;
}

export function calculateNetSettlementInr(
    snapshot: SettlementLedgerSnapshot,
): number {
    if (!snapshot.refundLedgerValid) {
        return 0;
    }

    return Math.max(0, snapshot.capturedInr - snapshot.refundedInr);
}

export function RevenueSettlementReconciliationCard({
    snapshot,
    onExportReceipt,
}: RevenueSettlementReconciliationCardProps) {
    const netInr = calculateNetSettlementInr(snapshot);

    return (
        <section
            aria-label="Revenue Settlement Reconciliation"
            className="space-y-4 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-amber-400 uppercase">
                        INR Settlement Audit
                    </p>
                    <h2 className="text-lg font-semibold text-white uppercase">
                        {snapshot.gateway} Ledger
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    {snapshot.refundLedgerValid
                        ? 'LEDGER_RECONCILED'
                        : 'REFUND_LEDGER_CORRUPT_BLOCKED'}
                </span>
            </header>

            <p className="text-xs text-slate-300">
                Net INR: {netInr} · Captured: {snapshot.capturedInr} · Refunded:{' '}
                {snapshot.refundedInr}
            </p>

            {onExportReceipt && (
                <button
                    className="min-h-11 rounded-xl border border-amber-400/50 bg-amber-500/15 px-4 py-2 text-xs font-medium text-amber-100 transition hover:bg-amber-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400"
                    onClick={onExportReceipt}
                    type="button"
                >
                    Export Audit Receipt
                </button>
            )}
        </section>
    );
}
