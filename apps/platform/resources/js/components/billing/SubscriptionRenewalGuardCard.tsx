export type RenewalPaymentState = 'verified' | 'expiring' | 'unverified';

export interface SubscriptionRenewalSnapshot {
    planName: string;
    renewsOn: string;
    amountLabel: string;
    paymentState: RenewalPaymentState;
}

export interface SubscriptionRenewalGuardCardProps {
    snapshot: SubscriptionRenewalSnapshot;
    onVerifyPayment?: () => void;
    className?: string;
}

export function isRenewalPaymentReady(
    snapshot: SubscriptionRenewalSnapshot,
): boolean {
    return snapshot.paymentState === 'verified';
}

function paymentTone(state: RenewalPaymentState): string {
    if (state === 'verified') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'expiring') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function SubscriptionRenewalGuardCard({
    snapshot,
    onVerifyPayment,
    className = '',
}: SubscriptionRenewalGuardCardProps) {
    const ready = isRenewalPaymentReady(snapshot);

    return (
        <section
            aria-label="Subscription renewal guard"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {snapshot.planName} Renewal
                    </h3>
                    <p className="text-xs text-slate-500">
                        Renews {snapshot.renewsOn}
                    </p>
                </div>
                {onVerifyPayment ? (
                    <button
                        type="button"
                        onClick={onVerifyPayment}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Verify Payment
                    </button>
                ) : null}
            </div>

            {!ready ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    RENEWAL_PAYMENT_UNVERIFIED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="font-medium text-slate-700">
                    {snapshot.amountLabel}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${paymentTone(snapshot.paymentState)}`}
                >
                    {snapshot.paymentState}
                </span>
            </div>
        </section>
    );
}
