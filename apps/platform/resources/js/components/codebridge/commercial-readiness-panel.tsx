import { LockKeyhole, ShieldCheck } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

export type CommercialReadinessPlan = {
    id: string;
    label: string;
    monthly_calls: number | null;
    monthly_price_inr: number | null;
    annual_price_inr: number | null;
    monthly_price_usd: number | null;
    annual_price_usd: number | null;
    custom_pricing: boolean;
};

export type CommercialReadinessSnapshot = {
    schema: string;
    utc_window: {
        period: string;
        start_at: number;
        reset_at: number;
    };
    catalog: {
        plan_count: number;
        aligned_with_pricing_doc: boolean;
        plans: CommercialReadinessPlan[];
    };
    checkout_rails: {
        india?: string[];
        global?: string[];
    };
    trial_policy: {
        trial_days: number;
        trial_plan_id: string;
        fallback_plan_id: string;
        card_required: boolean;
        auto_convert: boolean;
        non_destructive_expiry: boolean;
        trial_live: boolean;
    };
    launch_gate: {
        schema: string;
        ready_for_live_revenue: boolean;
        can_activate_trial: boolean;
        can_activate_checkout: boolean;
        missing_trial_prerequisites: string[];
        missing_prerequisites: string[];
        trial_live: boolean;
        checkout_live: boolean;
        meter_live: boolean;
    };
    flags: {
        trial_live: boolean;
        checkout_live: boolean;
        meter_live: boolean;
        self_hosted_unmetered: boolean;
    };
};

function formatMonthlyCalls(calls: number | null): string {
    if (calls === null) {
        return 'Custom / contract';
    }

    return `${calls.toLocaleString('en-US')} calls/mo`;
}

function formatPlanPrice(plan: CommercialReadinessPlan): string {
    if (plan.custom_pricing) {
        return 'Custom';
    }

    if (
        (plan.monthly_price_inr ?? 0) === 0 &&
        (plan.monthly_price_usd ?? 0) === 0
    ) {
        return 'Free';
    }

    const parts: string[] = [];
    if (plan.monthly_price_inr !== null) {
        const annualInr =
            plan.annual_price_inr !== null
                ? ` / ₹${plan.annual_price_inr.toLocaleString('en-IN')}/yr`
                : '';
        parts.push(
            `₹${plan.monthly_price_inr.toLocaleString('en-IN')}/mo${annualInr}`,
        );
    }
    if (plan.monthly_price_usd !== null) {
        const annualUsd =
            plan.annual_price_usd !== null
                ? ` / US$${plan.annual_price_usd}/yr`
                : '';
        parts.push(`US$${plan.monthly_price_usd}/mo${annualUsd}`);
    }

    return parts.join(' · ') || 'Custom';
}

export default function CommercialReadinessPanel() {
    const [snapshot, setSnapshot] =
        useState<CommercialReadinessSnapshot | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    const loadSnapshot = useCallback(async (signal?: AbortSignal) => {
        setLoading(true);
        setError(null);
        try {
            const response = await fetch(
                '/operator/codebridge/commercial-readiness',
                {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                    signal,
                },
            );
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            const data =
                (await response.json()) as CommercialReadinessSnapshot;
            setSnapshot(data);
        } catch (err) {
            if (err instanceof DOMException && err.name === 'AbortError') {
                return;
            }
            setError('Unable to load commercial readiness snapshot.');
        } finally {
            if (!signal?.aborted) {
                setLoading(false);
            }
        }
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        void loadSnapshot(controller.signal);

        return () => controller.abort();
    }, [loadSnapshot]);

    const flagEntries = snapshot
        ? [
              { label: 'trial_live', value: snapshot.flags.trial_live },
              { label: 'checkout_live', value: snapshot.flags.checkout_live },
              { label: 'meter_live', value: snapshot.flags.meter_live },
              {
                  label: 'self_hosted_unmetered',
                  value: snapshot.flags.self_hosted_unmetered,
              },
          ]
        : [];

    return (
        <section
            className="bg-card min-w-0 space-y-5 rounded-2xl border p-5 sm:p-6"
            aria-label="Commercial launch readiness snapshot"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <div className="flex items-center gap-2">
                        <ShieldCheck className="h-5 w-5 text-emerald-500" />
                        <h2 className="text-lg font-bold">
                            Commercial Launch Readiness (Fail-Closed)
                        </h2>
                    </div>
                    <p className="text-muted-foreground text-sm">
                        Read-only owner snapshot aligned with{' '}
                        <code>docs/PRICING.md</code>
                        {snapshot && (
                            <>
                                {' '}
                                · UTC window{' '}
                                <span className="font-mono font-semibold">
                                    {snapshot.utc_window.period}
                                </span>
                            </>
                        )}
                        . Live billing, trials, and metering stay disabled until
                        explicit owner activation.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-500/40 bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-400">
                        <LockKeyhole className="h-3.5 w-3.5" />
                        {snapshot?.launch_gate.ready_for_live_revenue
                            ? 'Gate ready (manual activation required)'
                            : 'Live revenue locked'}
                    </span>
                    <button
                        type="button"
                        onClick={() => void loadSnapshot()}
                        disabled={loading}
                        className="rounded-lg border px-3 py-1.5 text-xs font-medium disabled:opacity-50"
                    >
                        {loading ? 'Refreshing…' : 'Refresh'}
                    </button>
                    <a
                        href="/operator/codebridge/commercial-readiness"
                        target="_blank"
                        rel="noreferrer"
                        className="rounded-lg border px-3 py-1.5 text-xs font-medium"
                    >
                        View JSON receipt
                    </a>
                </div>
            </div>

            {error && (
                <p role="alert" className="text-xs text-amber-400">
                    {error}
                </p>
            )}

            {snapshot && (
                <>
                    <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        {flagEntries.map((flag) => (
                            <div
                                key={flag.label}
                                className="flex items-center justify-between rounded-xl border px-3 py-2 text-xs"
                            >
                                <code className="font-mono">{flag.label}</code>
                                <span
                                    className={
                                        flag.value
                                            ? 'font-semibold text-emerald-400'
                                            : 'font-semibold text-amber-400'
                                    }
                                >
                                    {String(flag.value)}
                                </span>
                            </div>
                        ))}
                    </div>

                    <div className="grid gap-3 md:grid-cols-2 lg:grid-cols-4">
                        {snapshot.catalog.plans.map((plan) => (
                            <div
                                key={plan.id}
                                className="flex flex-col justify-between gap-2 rounded-xl border p-3.5"
                            >
                                <div>
                                    <div className="flex items-center justify-between gap-2">
                                        <h3 className="text-sm font-bold">
                                            {plan.label}
                                        </h3>
                                        <span className="text-muted-foreground font-mono text-[11px]">
                                            {plan.id}
                                        </span>
                                    </div>
                                    <p className="mt-1 text-xs font-semibold">
                                        {formatPlanPrice(plan)}
                                    </p>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    {formatMonthlyCalls(plan.monthly_calls)}
                                </p>
                            </div>
                        ))}
                    </div>

                    <div className="grid gap-4 lg:grid-cols-2">
                        <div className="rounded-xl border p-4 text-xs">
                            <h3 className="text-sm font-semibold">
                                14-Day Card-Free Pro Trial Policy
                            </h3>
                            <ul className="text-muted-foreground mt-2 space-y-1">
                                <li>
                                    Duration:{' '}
                                    <strong className="text-foreground">
                                        {snapshot.trial_policy.trial_days} days
                                    </strong>{' '}
                                    on{' '}
                                    <code>
                                        {snapshot.trial_policy.trial_plan_id}
                                    </code>
                                </li>
                                <li>
                                    Card required:{' '}
                                    <code>
                                        {String(
                                            snapshot.trial_policy.card_required,
                                        )}
                                    </code>{' '}
                                    · Auto-convert:{' '}
                                    <code>
                                        {String(
                                            snapshot.trial_policy.auto_convert,
                                        )}
                                    </code>
                                </li>
                                <li>
                                    Non-destructive expiry fallback:{' '}
                                    <code>
                                        {snapshot.trial_policy.fallback_plan_id}
                                    </code>
                                </li>
                            </ul>
                        </div>

                        <div className="rounded-xl border p-4 text-xs">
                            <h3 className="text-sm font-semibold">
                                Missing Launch-Gate Prerequisites (
                                {
                                    snapshot.launch_gate.missing_prerequisites
                                        .length
                                }
                                )
                            </h3>
                            {snapshot.launch_gate.missing_prerequisites
                                .length === 0 ? (
                                <p className="mt-2 text-emerald-400">
                                    All checkout prerequisites satisfied.
                                </p>
                            ) : (
                                <ul className="text-muted-foreground mt-2 flex flex-wrap gap-1.5">
                                    {snapshot.launch_gate.missing_prerequisites.map(
                                        (item) => (
                                            <li
                                                key={item}
                                                className="rounded-md border px-2 py-0.5 font-mono text-[11px]"
                                            >
                                                {item}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            )}
                        </div>
                    </div>
                </>
            )}
        </section>
    );
}
