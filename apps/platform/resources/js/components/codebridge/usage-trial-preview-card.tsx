import { Activity, Clock, ShieldCheck, Sparkles } from 'lucide-react';

export type CodeBridgePlanPreview = {
    id: string;
    label: string;
    monthly_calls: number | null;
    monthly_price_inr: number | null;
    annual_price_inr: number | null;
    monthly_price_usd: number | null;
    annual_price_usd: number | null;
    per_user: boolean;
    minimum_users?: number;
    custom_pricing: boolean;
    kslp_plan: string;
    limits: Record<string, number | null>;
};

export type CodeBridgeUsagePreviewData = {
    status: string;
    meter_live: boolean;
    checkout_live: boolean;
    trial_live: boolean;
    used_calls: number | null;
    remaining_calls: number | null;
    next_reset_at: string | null;
    active_plan: string | null;
    unit: string;
    period: string;
    self_hosted_unmetered: boolean;
    ai_provider_fees_included: boolean;
    checkout_rails?: {
        checkout_live: boolean;
        inr_rails?: string[];
        usd_rails?: string[];
        purchase_path?: string;
        sales_path?: string;
    };
    plans?: CodeBridgePlanPreview[];
};

type Props = {
    preview?: CodeBridgeUsagePreviewData | null;
};

function formatNumber(value: number | null | undefined): string {
    if (typeof value !== 'number' || !Number.isFinite(value)) {
        return 'Custom';
    }
    return value.toLocaleString('en-US');
}

function formatPrice(plan: CodeBridgePlanPreview): string {
    if (plan.custom_pricing || plan.monthly_price_usd === null) {
        return 'Custom';
    }
    if (plan.monthly_price_usd === 0 && plan.monthly_price_inr === 0) {
        return 'Free';
    }
    const suffix = plan.per_user ? '/user/mo' : '/mo';
    const parts: string[] = [];
    if (typeof plan.monthly_price_inr === 'number') {
        parts.push(
            `₹${plan.monthly_price_inr.toLocaleString('en-IN')}${suffix}`,
        );
    }
    if (typeof plan.monthly_price_usd === 'number') {
        parts.push(`US$${plan.monthly_price_usd}${suffix}`);
    }
    return parts.join(' · ') || 'Custom';
}

export function UsageTrialPreviewCard({ preview }: Props) {
    const meterLive = preview?.meter_live === true;
    const trialLive = preview?.trial_live === true;
    const checkoutLive = preview?.checkout_live === true;
    const selfHostedUnmetered = preview?.self_hosted_unmetered !== false;
    const plans = Array.isArray(preview?.plans) ? preview.plans : [];

    const usedDisplay =
        meterLive && typeof preview?.used_calls === 'number'
            ? preview.used_calls.toLocaleString('en-US')
            : 'Not metered yet';

    const remainingDisplay =
        meterLive && typeof preview?.remaining_calls === 'number'
            ? preview.remaining_calls.toLocaleString('en-US')
            : '—';

    return (
        <section
            id="codebridge-usage-preview"
            aria-labelledby="codebridge-usage-heading"
            role="status"
            className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2
                        id="codebridge-usage-heading"
                        className="flex items-center gap-2 font-bold"
                    >
                        <Activity
                            className="size-5 text-red-500"
                            aria-hidden="true"
                        />
                        CodeBridge monthly usage &amp; 14-day Pro trial
                    </h2>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Read-only preview. No live billing, automatic charges,
                        or unverified usage numbers are shown on this page.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <span className="bg-muted rounded-full px-3 py-1 text-xs font-semibold">
                        {meterLive
                            ? 'Metering active'
                            : 'Metering not live yet'}
                    </span>
                    <span className="bg-muted rounded-full px-3 py-1 text-xs font-semibold">
                        {checkoutLive ? 'Checkout active' : 'Checkout not live'}
                    </span>
                    <span className="bg-muted rounded-full px-3 py-1 text-xs font-semibold">
                        {trialLive ? 'Trial active' : 'Trial launch pending'}
                    </span>
                </div>
            </div>

            <div className="mt-4 grid gap-3 sm:grid-cols-3">
                <div className="bg-muted/30 rounded-xl border p-4">
                    <p className="text-muted-foreground text-xs font-medium">
                        Completed remote tool calls (UTC month)
                    </p>
                    <p className="mt-1 text-lg font-bold">{usedDisplay}</p>
                    <p className="text-muted-foreground mt-1 text-xs">
                        Remaining: {remainingDisplay}
                    </p>
                </div>

                <div className="bg-muted/30 rounded-xl border p-4">
                    <p className="text-muted-foreground flex items-center gap-1.5 text-xs font-medium">
                        <Sparkles className="size-3.5" aria-hidden="true" />
                        14-day Pro trial
                    </p>
                    <p className="mt-1 text-sm font-bold">
                        Card-free · No auto-conversion
                    </p>
                    <p className="text-muted-foreground mt-1 text-xs">
                        Expires non-destructively back to Community. Self-hosted
                        data stays untouched.
                    </p>
                </div>

                <div className="bg-muted/30 rounded-xl border p-4">
                    <p className="text-muted-foreground flex items-center gap-1.5 text-xs font-medium">
                        <ShieldCheck className="size-3.5" aria-hidden="true" />
                        Metering disclosures
                    </p>
                    <p className="mt-1 text-sm font-bold">
                        {selfHostedUnmetered
                            ? 'Self-hosted: unmetered'
                            : 'Metered execution'}
                    </p>
                    <p className="text-muted-foreground mt-1 text-xs">
                        AI provider fees are not included. Period resets on the
                        1st of each month (UTC).
                    </p>
                </div>
            </div>

            {plans.length > 0 && (
                <div className="mt-4">
                    <p className="text-muted-foreground mb-2 flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase">
                        <Clock className="size-3.5" aria-hidden="true" />
                        Reference hosted plans (proposal only)
                    </p>
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,13rem),1fr))] gap-2.5">
                        {plans.map((plan) => (
                            <div
                                key={plan.id}
                                className="rounded-xl border p-3 text-sm"
                            >
                                <p className="font-bold">{plan.label}</p>
                                <p className="text-muted-foreground mt-0.5 text-xs">
                                    {formatPrice(plan)}
                                    {plan.per_user && plan.minimum_users
                                        ? ` (min ${plan.minimum_users})`
                                        : ''}
                                </p>
                                <p className="mt-1.5 text-xs font-medium">
                                    {plan.monthly_calls === null
                                        ? 'Custom monthly calls'
                                        : `${formatNumber(plan.monthly_calls)} calls/mo`}
                                </p>
                            </div>
                        ))}
                    </div>
                </div>
            )}
        </section>
    );
}
