export interface PasskeySessionItem {
    id: string;
    deviceLabel: string;
    lastUsedAt: string;
    current: boolean;
}

export interface PasskeySessionRevocationPanelProps {
    sessions: PasskeySessionItem[];
    onRevokeSession?: (sessionId: string) => void;
    className?: string;
}

export function countRevocablePasskeySessions(
    sessions: PasskeySessionItem[],
): number {
    return sessions.filter((item) => !item.current).length;
}

export function PasskeySessionRevocationPanel({
    sessions,
    onRevokeSession,
    className = '',
}: PasskeySessionRevocationPanelProps) {
    const revocableCount = countRevocablePasskeySessions(sessions);

    return (
        <section
            aria-label="Passkey session revocation"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-sm font-semibold text-slate-900">
                    Passkey Sessions
                </h3>
                <span className="text-xs text-slate-500">
                    Revocable: {revocableCount}
                </span>
            </div>

            {sessions.length === 0 ? (
                <p className="mt-3 text-xs text-slate-500">
                    NO_ACTIVE_PASSKEY_SESSIONS
                </p>
            ) : (
                <ul className="mt-3 space-y-2">
                    {sessions.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                        >
                            <div>
                                <p className="font-medium text-slate-900">
                                    {item.deviceLabel}
                                </p>
                                <p className="text-slate-500">
                                    Last used: {item.lastUsedAt}
                                </p>
                            </div>
                            {item.current ? (
                                <span className="rounded bg-emerald-100 px-2 py-0.5 font-medium text-emerald-800">
                                    Current
                                </span>
                            ) : onRevokeSession ? (
                                <button
                                    type="button"
                                    onClick={() => onRevokeSession(item.id)}
                                    className="rounded border border-rose-300 px-2 py-0.5 font-medium text-rose-700 hover:bg-rose-50"
                                >
                                    Revoke
                                </button>
                            ) : null}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
