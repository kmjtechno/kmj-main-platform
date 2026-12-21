export interface KristiAlertNoiseProps {
    readonly channelLabel: string;
    readonly noisyAlerts: number;
    readonly maxNoisy: number;
}

export function KristiAlertNoiseCard(props: KristiAlertNoiseProps) {
    const status =
        props.noisyAlerts <= props.maxNoisy
            ? 'ALERT_NOISE_LOW'
            : 'ALERT_NOISE_HIGH';

    return (
        <section
            aria-label="Kristi alert noise"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Kristi Alert Noise
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.channelLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Noisy: {props.noisyAlerts}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
