import { useState } from 'react';
import {
    countBlockedAuditEntries,
    filterKristiAuditEntries,
    formatIstTimestamp,
    type KristiAuditDecision,
    type KristiAuditEntry,
} from '@/lib/kristi-audit-timeline';

interface KristiAuditTimelineCardProps {
    entries: readonly KristiAuditEntry[];
}

const FILTER_OPTIONS: ReadonlyArray<{
    value: KristiAuditDecision | 'all';
    label: string;
}> = [
    { value: 'all', label: 'All' },
    { value: 'allow', label: 'Allowed' },
    { value: 'require_approval', label: 'Approval' },
    { value: 'deny', label: 'Denied' },
];

export function KristiAuditTimelineCard({
    entries,
}: KristiAuditTimelineCardProps) {
    const [filter, setFilter] = useState<KristiAuditDecision | 'all'>('all');
    const visibleEntries = filterKristiAuditEntries(entries, filter);
    const blockedCount = countBlockedAuditEntries(entries);

    return (
        <section
            aria-label="Kristi Action Audit Timeline"
            className="rounded-xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100"
        >
            <div className="flex items-center justify-between gap-2">
                <div>
                    <h2 className="text-base font-semibold tracking-tight">
                        Kristi Audit Timeline
                    </h2>
                    <p className="text-xs text-slate-400">
                        Policy decisions and owner actions in IST
                    </p>
                </div>
                <span className="rounded-full border border-slate-700 bg-slate-900 px-2.5 py-0.5 text-[11px] font-medium text-slate-300">
                    {blockedCount} Denied
                </span>
            </div>

            <div className="mt-3 flex flex-wrap gap-1.5">
                {FILTER_OPTIONS.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={filter === option.value}
                        onClick={() => {
                            setFilter(option.value);
                        }}
                        className={`rounded-md px-2.5 py-1 text-xs font-medium ${
                            filter === option.value
                                ? 'bg-indigo-600 text-white'
                                : 'border border-slate-700 bg-slate-900 text-slate-300 hover:bg-slate-800'
                        }`}
                    >
                        {option.label}
                    </button>
                ))}
            </div>

            {visibleEntries.length === 0 ? (
                <p className="mt-3 rounded-lg border border-slate-800 bg-slate-900/60 p-3 text-xs text-slate-400">
                    No Kristi audit events match this filter.
                </p>
            ) : (
                <ol className="mt-3 space-y-2">
                    {visibleEntries.map((entry) => (
                        <li
                            key={entry.id}
                            className="rounded-lg border border-slate-800 bg-slate-900/80 p-3"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-mono text-[11px] text-slate-200">
                                    {entry.capabilityId}
                                </span>
                                <span className="text-[11px] text-slate-400">
                                    {formatIstTimestamp(entry.recordedAtIso)}
                                </span>
                            </div>
                            <p className="mt-1 text-xs text-slate-300">
                                {entry.summary}
                            </p>
                            <div className="mt-2 flex flex-wrap items-center gap-2 font-mono text-[10px] text-slate-400">
                                <span>{entry.riskTier}</span>
                                <span>{entry.decision}</span>
                                <span>{entry.actor}</span>
                            </div>
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}
