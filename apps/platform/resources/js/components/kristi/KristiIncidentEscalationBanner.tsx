type EscalationSeverity = 'info' | 'warning' | 'critical';

export interface KristiIncidentEscalation {
    incidentId: string;
    serviceKey: string;
    severity: EscalationSeverity;
    ownerActionRequired: boolean;
    summary: string;
    openedAtUtc: string;
}

export interface KristiIncidentEscalationBannerProps {
    incident: KristiIncidentEscalation;
    onAcknowledge?: (incidentId: string) => void;
}

export function requiresImmediateOwnerAction(
    incident: KristiIncidentEscalation,
): boolean {
    return incident.severity === 'critical' && incident.ownerActionRequired;
}

export function KristiIncidentEscalationBanner({
    incident,
    onAcknowledge,
}: KristiIncidentEscalationBannerProps) {
    const urgent = requiresImmediateOwnerAction(incident);

    return (
        <section
            aria-label="Kristi Incident Escalation Banner"
            className="space-y-4 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-rose-400 uppercase">
                        Incident Escalation Policy
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        {incident.serviceKey}
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    {urgent
                        ? 'CRITICAL_OWNER_ACTION_REQUIRED'
                        : 'MONITORING_ONLY'}
                </span>
            </header>

            <p className="text-xs text-slate-300">
                {incident.summary} · Opened: {incident.openedAtUtc}
            </p>

            {onAcknowledge && (
                <button
                    className="min-h-11 rounded-xl border border-rose-400/50 bg-rose-500/15 px-4 py-2 text-xs font-medium text-rose-100 transition hover:bg-rose-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-400"
                    onClick={() => onAcknowledge(incident.incidentId)}
                    type="button"
                >
                    Acknowledge Escalation
                </button>
            )}
        </section>
    );
}
