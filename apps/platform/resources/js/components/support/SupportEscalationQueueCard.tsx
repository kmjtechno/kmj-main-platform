export type EscalationSeverity = 'p1' | 'p2' | 'p3';

export interface SupportEscalationItem {
    id: string;
    subject: string;
    severity: EscalationSeverity;
    ownerName: string | null;
}

export interface SupportEscalationQueueCardProps {
    items: SupportEscalationItem[];
    onAssignOwner?: (ticketId: string) => void;
    className?: string;
}

export function hasUnassignedEscalation(
    items: SupportEscalationItem[],
): boolean {
    return items.some((item) => item.ownerName === null);
}

function severityTone(severity: EscalationSeverity): string {
    if (severity === 'p1') {
        return 'bg-rose-100 text-rose-800 border-rose-200';
    }
    if (severity === 'p2') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-slate-100 text-slate-800 border-slate-200';
}

export function SupportEscalationQueueCard({
    items,
    onAssignOwner,
    className = '',
}: SupportEscalationQueueCardProps) {
    const unassigned = hasUnassignedEscalation(items);

    return (
        <section
            aria-label="Support escalation queue"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Support Escalation Queue
            </h3>

            {unassigned ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    UNASSIGNED_ESCALATION_ACTIVE
                </p>
            ) : null}

            <ul className="mt-3 space-y-2">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                    >
                        <div>
                            <p className="font-medium text-slate-900">
                                {item.subject}
                            </p>
                            <p className="text-slate-500">
                                Owner: {item.ownerName ?? 'UNASSIGNED'}
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <span
                                className={`rounded border px-2 py-0.5 font-medium uppercase ${severityTone(item.severity)}`}
                            >
                                {item.severity}
                            </span>
                            {item.ownerName === null && onAssignOwner ? (
                                <button
                                    type="button"
                                    onClick={() => onAssignOwner(item.id)}
                                    className="rounded border border-slate-300 px-2 py-0.5 font-medium text-slate-700 hover:bg-slate-100"
                                >
                                    Assign Owner
                                </button>
                            ) : null}
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
