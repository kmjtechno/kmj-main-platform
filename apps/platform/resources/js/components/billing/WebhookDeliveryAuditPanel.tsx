export type WebhookDeliveryStatus = 'delivered' | 'retrying' | 'failed';

export interface WebhookDeliveryRecord {
    id: string;
    endpoint: string;
    eventType: string;
    status: WebhookDeliveryStatus;
    httpCode: number | null;
    signatureVerified: boolean;
    deliveredAt: string | null;
}

export interface WebhookDeliveryAuditPanelProps {
    records: WebhookDeliveryRecord[];
    secretFingerprint: string | null;
    onRotateSecret?: () => void;
    className?: string;
}

export function hasUnverifiedWebhookFailure(
    records: WebhookDeliveryRecord[],
): boolean {
    return records.some((r) => !r.signatureVerified || r.status === 'failed');
}

function deliveryTone(status: WebhookDeliveryStatus): string {
    if (status === 'delivered') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (status === 'retrying') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function WebhookDeliveryAuditPanel({
    records,
    secretFingerprint,
    onRotateSecret,
    className = '',
}: WebhookDeliveryAuditPanelProps) {
    const hasAlert = hasUnverifiedWebhookFailure(records);

    return (
        <section
            aria-label="Webhook delivery audit"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Webhook Delivery Audit
                    </h3>
                    <p className="text-xs text-slate-500">
                        Secret: {secretFingerprint ?? 'UNSET'}
                    </p>
                </div>
                {onRotateSecret ? (
                    <button
                        type="button"
                        onClick={onRotateSecret}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Rotate Secret
                    </button>
                ) : null}
            </div>

            {hasAlert ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    Signature or delivery failure detected on active webhooks.
                </p>
            ) : null}

            {records.length === 0 ? (
                <p className="mt-3 text-xs text-slate-500">
                    NO_VERIFIED_DELIVERY_YET
                </p>
            ) : (
                <ul className="mt-3 space-y-2">
                    {records.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                        >
                            <div className="min-w-0">
                                <p className="truncate font-medium text-slate-900">
                                    {item.eventType}
                                </p>
                                <p className="truncate text-slate-500">
                                    {item.endpoint}
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                <span className="text-slate-600">
                                    {item.signatureVerified
                                        ? 'HMAC OK'
                                        : 'UNVERIFIED'}
                                </span>
                                <span
                                    className={`rounded border px-2 py-0.5 font-medium ${deliveryTone(item.status)}`}
                                >
                                    {item.status}
                                    {item.httpCode !== null
                                        ? ` (${item.httpCode})`
                                        : ''}
                                </span>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
