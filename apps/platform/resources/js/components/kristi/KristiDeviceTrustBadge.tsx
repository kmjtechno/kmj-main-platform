export type DeviceTrustState = 'trusted' | 'review' | 'blocked';

export interface KristiDeviceTrustSnapshot {
    deviceName: string;
    attested: boolean;
    trustScore: number;
    state: DeviceTrustState;
}

export interface KristiDeviceTrustBadgeProps {
    snapshot: KristiDeviceTrustSnapshot;
    onReverifyDevice?: () => void;
    className?: string;
}

export function isKristiDeviceTrusted(
    snapshot: KristiDeviceTrustSnapshot,
): boolean {
    return snapshot.attested && snapshot.state === 'trusted';
}

function trustTone(state: DeviceTrustState): string {
    if (state === 'trusted') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'review') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function KristiDeviceTrustBadge({
    snapshot,
    onReverifyDevice,
    className = '',
}: KristiDeviceTrustBadgeProps) {
    const trusted = isKristiDeviceTrusted(snapshot);

    return (
        <section
            aria-label="Kristi device trust"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {snapshot.deviceName}
                    </h3>
                    <p className="text-xs text-slate-500">
                        Score: {snapshot.trustScore} / 100
                    </p>
                </div>
                {onReverifyDevice ? (
                    <button
                        type="button"
                        onClick={onReverifyDevice}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Reverify Device
                    </button>
                ) : null}
            </div>

            {!trusted ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    UNTRUSTED_DEVICE_BLOCKED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    {snapshot.attested ? 'Attested' : 'Unattested'}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${trustTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
