type ReceiptOutcome = 'approved' | 'rejected' | 'expired';

export interface KristiApprovalReceipt {
    receiptId: string;
    capabilityKey: string;
    commitSha: string;
    outcome: ReceiptOutcome;
    passkeyVerified: boolean;
    recordedAtUtc: string;
}

export interface KristiApprovalReceiptTimelineProps {
    receipts: KristiApprovalReceipt[];
    onInspectReceipt?: (receiptId: string) => void;
}

export function countVerifiedReceipts(
    receipts: KristiApprovalReceipt[],
): number {
    return receipts.filter(
        (item) => item.outcome === 'approved' && item.passkeyVerified,
    ).length;
}

export function KristiApprovalReceiptTimeline({
    receipts,
    onInspectReceipt,
}: KristiApprovalReceiptTimelineProps) {
    const verifiedCount = countVerifiedReceipts(receipts);

    return (
        <section
            aria-label="Kristi Approval Receipt Timeline"
            className="space-y-5 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-indigo-400 uppercase">
                        SHA-Bound Approval Ledger
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        Approval Receipt Timeline
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    Verified: {verifiedCount}
                </span>
            </header>

            <ol className="space-y-3">
                {receipts.map((item) => (
                    <li
                        className="rounded-xl border border-slate-800 bg-slate-900/70 p-4"
                        key={item.receiptId}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p className="text-sm font-semibold text-white">
                                    {item.capabilityKey}
                                </p>
                                <p className="text-xs text-slate-400">
                                    SHA: {item.commitSha.slice(0, 8)} ·{' '}
                                    {item.recordedAtUtc}
                                </p>
                            </div>
                            <span className="rounded-full border border-slate-700 px-2.5 py-0.5 text-xs text-slate-200 uppercase">
                                {item.outcome}
                            </span>
                        </div>

                        {onInspectReceipt && (
                            <button
                                className="mt-3 min-h-11 rounded-xl border border-indigo-400/50 bg-indigo-500/15 px-4 py-2 text-xs font-medium text-indigo-100 transition hover:bg-indigo-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400"
                                onClick={() => onInspectReceipt(item.receiptId)}
                                type="button"
                            >
                                View Receipt
                            </button>
                        )}
                    </li>
                ))}
            </ol>
        </section>
    );
}
