export interface NtpClockSkewGuardProps {
    readonly hostLabel: string;
    readonly skewMs: number;
    readonly maxSkewMs: number;
}

export function NtpClockSkewGuardCard(props: NtpClockSkewGuardProps) {
    const status =
        props.skewMs <= props.maxSkewMs ? 'CLOCK_SKEW_OK' : 'CLOCK_SKEW_HIGH';

    return (
        <section
            aria-label="NTP clock skew guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                NTP Clock Skew Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.hostLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Skew: {props.skewMs} ms
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
