export interface ReferrerPolicyGuardProps {
    readonly siteLabel: string;
    readonly weakRoutes: number;
}

export function ReferrerPolicyGuardCard(props: ReferrerPolicyGuardProps) {
    const status =
        props.weakRoutes === 0
            ? 'REFERRER_POLICY_STRICT'
            : 'REFERRER_POLICY_WEAK';

    return (
        <section
            aria-label="Referrer policy guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Referrer Policy Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.siteLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Weak routes: {props.weakRoutes}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
