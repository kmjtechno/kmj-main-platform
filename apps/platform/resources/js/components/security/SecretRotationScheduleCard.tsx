export type RotationStatus = 'current' | 'due-soon' | 'overdue';

export interface CredentialRotationItem {
    id: string;
    label: string;
    ageDays: number;
    maxAgeDays: number;
    status: RotationStatus;
}

export interface SecretRotationScheduleCardProps {
    items: CredentialRotationItem[];
    onRotateNow?: (itemId: string) => void;
    className?: string;
}

export function hasOverdueRotation(items: CredentialRotationItem[]): boolean {
    return items.some(
        (item) => item.status === 'overdue' || item.ageDays > item.maxAgeDays,
    );
}

function rotationTone(status: RotationStatus): string {
    if (status === 'current') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (status === 'due-soon') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function SecretRotationScheduleCard({
    items,
    onRotateNow,
    className = '',
}: SecretRotationScheduleCardProps) {
    const overdue = hasOverdueRotation(items);

    return (
        <section
            aria-label="Credential rotation schedule"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Rotation Schedule
            </h3>

            {overdue ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    CREDENTIAL_ROTATION_OVERDUE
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
                                {item.label}
                            </p>
                            <p className="text-slate-500">
                                {item.ageDays}d / {item.maxAgeDays}d
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <span
                                className={`rounded border px-2 py-0.5 font-medium ${rotationTone(item.status)}`}
                            >
                                {item.status}
                            </span>
                            {onRotateNow ? (
                                <button
                                    type="button"
                                    onClick={() => onRotateNow(item.id)}
                                    className="rounded border border-slate-300 px-2 py-0.5 font-medium text-slate-700 hover:bg-slate-100"
                                >
                                    Rotate Now
                                </button>
                            ) : null}
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
