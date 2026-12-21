export interface CookieSameSiteGuardProps {
    readonly domainLabel: string;
    readonly weakCookieCount: number;
}

export function CookieSameSiteGuardCard(props: CookieSameSiteGuardProps) {
    const status =
        props.weakCookieCount === 0
            ? 'COOKIE_SAMESITE_STRICT'
            : 'COOKIE_SAMESITE_WEAK';

    return (
        <section
            aria-label="Cookie SameSite guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Cookie SameSite Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.domainLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Weak: {props.weakCookieCount}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
