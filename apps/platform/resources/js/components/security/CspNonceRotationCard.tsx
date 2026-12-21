export interface CspNonceRotationProps {
    readonly routeLabel: string;
    readonly reusedCount: number;
}

export function CspNonceRotationCard(props: CspNonceRotationProps) {
    const status =
        props.reusedCount === 0 ? 'NONCE_PER_REQUEST' : 'NONCE_REUSED';

    return (
        <section
            aria-label="CSP nonce rotation"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                CSP Nonce Rotation
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.routeLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Reused: {props.reusedCount}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
