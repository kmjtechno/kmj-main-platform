export type LeadSlaState = 'within-sla' | 'due-soon' | 'overdue';

export interface SalesEnquirySlaSnapshot {
    leadRef: string;
    productName: string;
    elapsedMinutes: number;
    targetMinutes: number;
    state: LeadSlaState;
}

export interface SalesEnquirySlaTimerCardProps {
    lead: SalesEnquirySlaSnapshot;
    onClaimLead?: () => void;
    className?: string;
}

export function isLeadResponseOverdue(lead: SalesEnquirySlaSnapshot): boolean {
    return lead.state === 'overdue' || lead.elapsedMinutes > lead.targetMinutes;
}

function leadTone(state: LeadSlaState): string {
    if (state === 'within-sla') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'due-soon') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function SalesEnquirySlaTimerCard({
    lead,
    onClaimLead,
    className = '',
}: SalesEnquirySlaTimerCardProps) {
    const overdue = isLeadResponseOverdue(lead);

    return (
        <section
            aria-label="Sales enquiry SLA timer"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {lead.productName} Lead
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        Ref {lead.leadRef}
                    </p>
                </div>
                {onClaimLead ? (
                    <button
                        type="button"
                        onClick={onClaimLead}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Claim Lead
                    </button>
                ) : null}
            </div>

            {overdue ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    LEAD_RESPONSE_OVERDUE
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    {lead.elapsedMinutes} / {lead.targetMinutes} min
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${leadTone(lead.state)}`}
                >
                    {lead.state}
                </span>
            </div>
        </section>
    );
}
