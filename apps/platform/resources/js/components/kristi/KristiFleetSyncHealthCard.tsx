export type FleetLaneSyncState = 'synced' | 'stale' | 'offline';

export interface KristiFleetLaneStatus {
    laneId: string;
    agentLabel: string;
    state: FleetLaneSyncState;
}

export interface KristiFleetSyncHealthCardProps {
    lanes: KristiFleetLaneStatus[];
    onSyncFleet?: () => void;
    className?: string;
}

export function hasStaleFleetLane(lanes: KristiFleetLaneStatus[]): boolean {
    return lanes.some((lane) => lane.state !== 'synced');
}

function laneTone(state: FleetLaneSyncState): string {
    if (state === 'synced') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'stale') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function KristiFleetSyncHealthCard({
    lanes,
    onSyncFleet,
    className = '',
}: KristiFleetSyncHealthCardProps) {
    const stale = hasStaleFleetLane(lanes);

    return (
        <section
            aria-label="Kristi fleet sync health"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-sm font-semibold text-slate-900">
                    Kristi Fleet Sync Health
                </h3>
                {onSyncFleet ? (
                    <button
                        type="button"
                        onClick={onSyncFleet}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Sync Fleet
                    </button>
                ) : null}
            </div>

            {stale ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"
                >
                    FLEET_LANE_STALE_DETECTED
                </p>
            ) : null}

            <ul className="mt-3 space-y-2">
                {lanes.map((lane) => (
                    <li
                        key={lane.laneId}
                        className="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                    >
                        <span className="font-medium text-slate-900">
                            {lane.agentLabel}
                        </span>
                        <span
                            className={`rounded border px-2 py-0.5 font-medium ${laneTone(lane.state)}`}
                        >
                            {lane.state}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
