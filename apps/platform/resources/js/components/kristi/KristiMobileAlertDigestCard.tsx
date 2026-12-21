export interface KristiMobileAlertDigest {
    unreadCritical: number;
    unreadWarning: number;
    lastUpdatedAt: string;
}

export interface KristiMobileAlertDigestCardProps {
    digest: KristiMobileAlertDigest;
    onAcknowledgeAll?: () => void;
    className?: string;
}

export function hasUnreadCriticalAlerts(
    digest: KristiMobileAlertDigest,
): boolean {
    return digest.unreadCritical > 0;
}

export function KristiMobileAlertDigestCard({
    digest,
    onAcknowledgeAll,
    className = '',
}: KristiMobileAlertDigestCardProps) {
    const critical = hasUnreadCriticalAlerts(digest);

    return (
        <section
            aria-label="Kristi mobile alert digest"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Mobile Alert Digest
                    </h3>
                    <p className="text-xs text-slate-500">
                        Updated: {digest.lastUpdatedAt}
                    </p>
                </div>
                {onAcknowledgeAll ? (
                    <button
                        type="button"
                        onClick={onAcknowledgeAll}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Acknowledge All
                    </button>
                ) : null}
            </div>

            {critical ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    UNREAD_CRITICAL_ALERTS_ACTIVE
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    Critical: {digest.unreadCritical}
                </span>
                <span className="text-slate-600">
                    Warnings: {digest.unreadWarning}
                </span>
            </div>
        </section>
    );
}
