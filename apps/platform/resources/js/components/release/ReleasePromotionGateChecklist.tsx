export type GateReceiptState = 'verified' | 'stale' | 'missing';

export interface ReleaseGateCheck {
    id: string;
    label: string;
    state: GateReceiptState;
    sha: string | null;
}

export interface ReleasePromotionGateChecklistProps {
    targetSha: string;
    liveSha: string;
    checks: ReleaseGateCheck[];
    onRefreshReceipts?: () => void;
    className?: string;
}

export function canPromoteRelease(checks: ReleaseGateCheck[]): boolean {
    return checks.length > 0 && checks.every((c) => c.state === 'verified');
}

function receiptTone(state: GateReceiptState): string {
    if (state === 'verified') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'stale') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function ReleasePromotionGateChecklist({
    targetSha,
    liveSha,
    checks,
    onRefreshReceipts,
    className = '',
}: ReleasePromotionGateChecklistProps) {
    const ready = canPromoteRelease(checks);

    return (
        <section
            aria-label="Release promotion gate checklist"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Release Promotion Gate
                    </h3>
                    <p className="text-xs text-slate-500">
                        Live {liveSha} to Target {targetSha}
                    </p>
                </div>
                {onRefreshReceipts ? (
                    <button
                        type="button"
                        onClick={onRefreshReceipts}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Refresh Receipts
                    </button>
                ) : null}
            </div>

            {!ready ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    PROMOTION_BLOCKED_MISSING_RECEIPT
                </p>
            ) : null}

            <ul className="mt-3 space-y-2">
                {checks.map((item) => (
                    <li
                        key={item.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                    >
                        <div>
                            <p className="font-medium text-slate-900">
                                {item.label}
                            </p>
                            <p className="font-mono text-slate-500">
                                {item.sha ?? 'NO_SHA_RECEIPT'}
                            </p>
                        </div>
                        <span
                            className={`rounded border px-2 py-0.5 font-medium ${receiptTone(item.state)}`}
                        >
                            {item.state}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
