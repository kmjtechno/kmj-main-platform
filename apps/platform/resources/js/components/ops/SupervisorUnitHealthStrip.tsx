export type SupervisorUnitState = 'active' | 'degraded' | 'failed';

export interface SupervisorUnitStatus {
    unit: string;
    state: SupervisorUnitState;
    uptimeLabel: string;
}

export interface SupervisorUnitHealthStripProps {
    units: SupervisorUnitStatus[];
    onRefreshUnits?: () => void;
    className?: string;
}

export function areSupervisorUnitsHealthy(
    units: SupervisorUnitStatus[],
): boolean {
    return units.length > 0 && units.every((item) => item.state === 'active');
}

function unitTone(state: SupervisorUnitState): string {
    if (state === 'active') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'degraded') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function SupervisorUnitHealthStrip({
    units,
    onRefreshUnits,
    className = '',
}: SupervisorUnitHealthStripProps) {
    const healthy = areSupervisorUnitsHealthy(units);

    return (
        <section
            aria-label="Supervisor unit health"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-sm font-semibold text-slate-900">
                    Supervisor Unit Health
                </h3>
                {onRefreshUnits ? (
                    <button
                        type="button"
                        onClick={onRefreshUnits}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Refresh Units
                    </button>
                ) : null}
            </div>

            {!healthy ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    SUPERVISOR_UNIT_UNHEALTHY
                </p>
            ) : null}

            <ul className="mt-3 grid gap-2 sm:grid-cols-3">
                {units.map((item) => (
                    <li
                        key={item.unit}
                        className="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                    >
                        <div>
                            <p className="font-mono font-medium text-slate-900">
                                {item.unit}
                            </p>
                            <p className="text-slate-500">{item.uptimeLabel}</p>
                        </div>
                        <span
                            className={`rounded border px-2 py-0.5 font-medium ${unitTone(item.state)}`}
                        >
                            {item.state}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
