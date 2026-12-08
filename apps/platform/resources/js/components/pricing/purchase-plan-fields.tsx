import type { PricePlan } from '@/lib/price-labels';

type Props = {
    plans: PricePlan[];
    planName: string;
    period: string;
    units: string;
    onPlanChange: (value: string) => void;
    onPeriodChange: (value: string) => void;
    onUnitsChange: (value: string) => void;
};

export default function PurchasePlanFields({
    plans,
    planName,
    period,
    units,
    onPlanChange,
    onPeriodChange,
    onUnitsChange,
}: Props) {
    const selected = plans.find((plan) => plan.name === planName);
    const fieldClass = 'bg-background min-h-11 w-full rounded-xl border px-3';

    if (plans.length === 0) return null;

    return (
        <fieldset className="space-y-3 rounded-xl border p-4">
            <legend className="px-1 text-sm font-bold">Choose a plan</legend>
            <label className="block space-y-2 text-sm">
                <span>Plan</span>
                <select
                    className={fieldClass}
                    value={planName}
                    onChange={(event) => onPlanChange(event.target.value)}
                >
                    <option value="">Request a manual quote</option>
                    {plans.map((plan) => (
                        <option key={plan.name} value={plan.name}>
                            {plan.name}
                        </option>
                    ))}
                </select>
            </label>
            {selected && (
                <>
                    <label className="block space-y-2 text-sm">
                        <span>Billing period</span>
                        <select
                            className={fieldClass}
                            value={period}
                            onChange={(event) =>
                                onPeriodChange(event.target.value)
                            }
                        >
                            {selected.monthly_minor !== undefined && (
                                <option value="monthly">Monthly</option>
                            )}
                            {selected.annual_minor !== undefined && (
                                <option value="annual">Annual</option>
                            )}
                        </select>
                    </label>
                    <label className="block space-y-2 text-sm">
                        <span>Quantity ({selected.unit})</span>
                        <input
                            className={fieldClass}
                            type="number"
                            min={selected.minimum_units ?? 1}
                            max={10000}
                            step={1}
                            required
                            value={units}
                            onChange={(event) =>
                                onUnitsChange(event.target.value)
                            }
                        />
                    </label>
                </>
            )}
            <p className="text-muted-foreground text-xs">
                KMJ confirms the final amount with GST. No payment is taken
                now.
            </p>
        </fieldset>
    );
}
