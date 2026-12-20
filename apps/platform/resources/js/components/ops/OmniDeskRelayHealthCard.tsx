export type RelayStatus = 'online' | 'degraded' | 'offline';

export interface OmniDeskRelaySnapshot {
    relayRegion: string;
    latencyMs: number;
    verifierPublished: boolean;
    state: RelayStatus;
}

export interface OmniDeskRelayHealthCardProps {
    snapshot: OmniDeskRelaySnapshot;
    onCheckVerifier?: () => void;
    className?: string;
}

export function isOmniDeskVerifierReady(
    snapshot: OmniDeskRelaySnapshot,
): boolean {
    return snapshot.verifierPublished && snapshot.state === 'online';
}

function relayTone(state: RelayStatus): string {
    if (state === 'online') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'degraded') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function OmniDeskRelayHealthCard({
    snapshot,
    onCheckVerifier,
    className = '',
}: OmniDeskRelayHealthCardProps) {
    const ready = isOmniDeskVerifierReady(snapshot);

    return (
        <section
            aria-label="OmniDesk relay health"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        OmniDesk Relay Health
                    </h3>
                    <p className="text-xs text-slate-500">
                        {snapshot.relayRegion} · {snapshot.latencyMs} ms
                    </p>
                </div>
                {onCheckVerifier ? (
                    <button
                        type="button"
                        onClick={onCheckVerifier}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Check Verifier
                    </button>
                ) : null}
            </div>

            {!ready ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    OMNIDESK_VERIFIER_UNPUBLISHED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    {snapshot.verifierPublished
                        ? 'Verifier published'
                        : 'Verifier missing'}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${relayTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
