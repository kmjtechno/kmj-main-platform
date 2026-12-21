export type VerifierKeyState = 'active' | 'expiring' | 'empty';

export interface KslpVerifierKeySnapshot {
    productCode: string;
    algorithm: string;
    activeKeyCount: number;
    state: VerifierKeyState;
}

export interface KslpVerifierKeyStatusCardProps {
    snapshot: KslpVerifierKeySnapshot;
    onEnrollKey?: () => void;
    className?: string;
}

export function hasActiveKslpVerifier(
    snapshot: KslpVerifierKeySnapshot,
): boolean {
    return snapshot.activeKeyCount > 0 && snapshot.state !== 'empty';
}

function keyTone(state: VerifierKeyState): string {
    if (state === 'active') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'expiring') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function KslpVerifierKeyStatusCard({
    snapshot,
    onEnrollKey,
    className = '',
}: KslpVerifierKeyStatusCardProps) {
    const active = hasActiveKslpVerifier(snapshot);

    return (
        <section
            aria-label="KSLP verifier key status"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {snapshot.productCode} Verifier
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        {snapshot.algorithm}
                    </p>
                </div>
                {onEnrollKey ? (
                    <button
                        type="button"
                        onClick={onEnrollKey}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Enroll Key
                    </button>
                ) : null}
            </div>

            {!active ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    KSLP_VERIFIER_KEYS_EMPTY
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    Active keys: {snapshot.activeKeyCount}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${keyTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
