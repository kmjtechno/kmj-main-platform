export interface CorsOriginGuardProps {
    readonly apiLabel: string;
    readonly wildcardCount: number;
}

export function CorsOriginGuardCard(props: CorsOriginGuardProps) {
    const status =
        props.wildcardCount === 0
            ? 'CORS_ALLOWLIST_ONLY'
            : 'CORS_WILDCARD_DETECTED';

    return (
        <section
            aria-label="CORS origin guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                CORS Origin Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.apiLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Wildcards: {props.wildcardCount}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
