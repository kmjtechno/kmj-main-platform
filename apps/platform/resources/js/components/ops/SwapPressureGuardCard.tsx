export interface SwapPressureGuardProps {
    readonly hostLabel: string;
    readonly swapPercent: number;
    readonly maxSwapPercent: number;
}

export function SwapPressureGuardCard(props: SwapPressureGuardProps) {
    const status =
        props.swapPercent <= props.maxSwapPercent
            ? 'SWAP_USAGE_LOW'
            : 'SWAP_PRESSURE_HIGH';

    return (
        <section
            aria-label="Swap pressure guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Swap Pressure Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.hostLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Swap: {props.swapPercent}%
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
