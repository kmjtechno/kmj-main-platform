export interface HstsPreloadGuardProps {
    readonly hostLabel: string;
    readonly preloadActive: boolean;
    readonly maxAgeSeconds: number;
}

export function HstsPreloadGuardCard(props: HstsPreloadGuardProps) {
    const status = props.preloadActive
        ? 'HSTS_PRELOAD_ACTIVE'
        : 'HSTS_PRELOAD_MISSING';

    return (
        <section
            aria-label="HSTS preload guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                HSTS Preload Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.hostLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Max-Age: {props.maxAgeSeconds}s
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
