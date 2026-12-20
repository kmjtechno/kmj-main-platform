export type TlsHealthState = 'valid' | 'expiring' | 'expired';

export interface TenantDomainTlsRecord {
    domain: string;
    daysRemaining: number;
    hstsEnabled: boolean;
    state: TlsHealthState;
}

export interface TenantDomainTlsGuardCardProps {
    records: TenantDomainTlsRecord[];
    onRenewCert?: (domain: string) => void;
    className?: string;
}

export function hasExpiringTlsCert(records: TenantDomainTlsRecord[]): boolean {
    return records.some((r) => r.state !== 'valid' || r.daysRemaining <= 14);
}

function tlsTone(state: TlsHealthState): string {
    if (state === 'valid') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'expiring') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function TenantDomainTlsGuardCard({
    records,
    onRenewCert,
    className = '',
}: TenantDomainTlsGuardCardProps) {
    const hasAlert = hasExpiringTlsCert(records);

    return (
        <section
            aria-label="Tenant domain TLS guard"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Tenant Domain TLS Guard
            </h3>

            {hasAlert ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    TLS_CERT_EXPIRING_SOON
                </p>
            ) : null}

            <ul className="mt-3 space-y-2">
                {records.map((item) => (
                    <li
                        key={item.domain}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs"
                    >
                        <div>
                            <p className="font-mono font-medium text-slate-900">
                                {item.domain}
                            </p>
                            <p className="text-slate-500">
                                {item.daysRemaining}d left ·{' '}
                                {item.hstsEnabled ? 'HSTS ON' : 'HSTS OFF'}
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <span
                                className={`rounded border px-2 py-0.5 font-medium ${tlsTone(item.state)}`}
                            >
                                {item.state}
                            </span>
                            {onRenewCert ? (
                                <button
                                    type="button"
                                    onClick={() => onRenewCert(item.domain)}
                                    className="rounded border border-slate-300 px-2 py-0.5 font-medium text-slate-700 hover:bg-slate-100"
                                >
                                    Renew Cert
                                </button>
                            ) : null}
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
