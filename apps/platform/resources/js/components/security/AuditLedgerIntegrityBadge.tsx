export type LedgerChainState = 'intact' | 'broken' | 'unverified';

export interface AuditLedgerSnapshot {
    entryCount: number;
    headHash: string | null;
    state: LedgerChainState;
}

export interface AuditLedgerIntegrityBadgeProps {
    snapshot: AuditLedgerSnapshot;
    onVerifyLedger?: () => void;
    className?: string;
}

export function isAuditLedgerIntact(snapshot: AuditLedgerSnapshot): boolean {
    return snapshot.state === 'intact' && snapshot.headHash !== null;
}

function ledgerTone(state: LedgerChainState): string {
    if (state === 'intact') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'unverified') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function AuditLedgerIntegrityBadge({
    snapshot,
    onVerifyLedger,
    className = '',
}: AuditLedgerIntegrityBadgeProps) {
    const intact = isAuditLedgerIntact(snapshot);

    return (
        <section
            aria-label="Audit ledger integrity"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Audit Ledger Integrity
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        {snapshot.headHash ?? 'NO_LEDGER_HEAD'}
                    </p>
                </div>
                {onVerifyLedger ? (
                    <button
                        type="button"
                        onClick={onVerifyLedger}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Verify Ledger
                    </button>
                ) : null}
            </div>

            {!intact ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    LEDGER_CHAIN_BROKEN
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    Entries: {snapshot.entryCount}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${ledgerTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
