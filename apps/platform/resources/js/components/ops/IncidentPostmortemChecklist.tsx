export interface PostmortemCheckItem {
    id: string;
    label: string;
    done: boolean;
}

export interface IncidentPostmortemChecklistProps {
    incidentId: string;
    items: PostmortemCheckItem[];
    onPublishReview?: () => void;
    className?: string;
}

export function isPostmortemComplete(items: PostmortemCheckItem[]): boolean {
    return items.length > 0 && items.every((item) => item.done);
}

export function IncidentPostmortemChecklist({
    incidentId,
    items,
    onPublishReview,
    className = '',
}: IncidentPostmortemChecklistProps) {
    const complete = isPostmortemComplete(items);

    return (
        <section
            aria-label="Incident postmortem checklist"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Postmortem Checklist
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        Incident {incidentId}
                    </p>
                </div>
                {complete && onPublishReview ? (
                    <button
                        type="button"
                        onClick={onPublishReview}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Publish Review
                    </button>
                ) : null}
            </div>

            {!complete ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"
                >
                    POSTMORTEM_INCOMPLETE_GATE
                </p>
            ) : null}

            <ul className="mt-3 space-y-2">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                    >
                        <span className="text-slate-800">{item.label}</span>
                        <span
                            className={`rounded px-2 py-0.5 font-medium ${
                                item.done
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-amber-100 text-amber-800'
                            }`}
                        >
                            {item.done ? 'done' : 'pending'}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
