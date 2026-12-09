import { formatIstStamp } from '@/lib/format-ist-date-time';
import { toMinorUnits } from '@/lib/money-minor';
import { rupees } from '@/lib/price-labels';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Props = {
    order: {
        id: string;
        status: string;
        product_id: string;
        organization_id: string;
    };
    plan: {
        plan_name: string;
        period: string;
        units: number;
        subtotal_minor: number;
    } | null;
    accepted: boolean;
    paidTermPreview:
        | {
              status: 'illustration_only';
              plan: string;
              period: string;
              starts_at: string;
              expires_at: string;
          }
        | { status: 'review_required' }
        | null;
    quote: {
        subtotal_minor: number;
        tax_minor: number;
        total_minor: number;
    } | null;
};

export default function OperatorOrderQuote({
    order,
    plan,
    quote,
    accepted,
    paidTermPreview,
}: Props) {
    const form = useForm({
        subtotal_minor: plan ? (plan.subtotal_minor / 100).toFixed(2) : '',
        tax_minor: '',
    });
    const subtotal = toMinorUnits(form.data.subtotal_minor, 'INR');
    const taxText = form.data.tax_minor.trim();
    const tax = /^0+(?:\.0{1,2})?$/.test(taxText)
        ? 0
        : toMinorUnits(taxText, 'INR');
    const total = subtotal !== null && tax !== null ? subtotal + tax : null;
    const canApprove =
        total !== null &&
        Number.isSafeInteger(total) &&
        !quote &&
        order.status === 'requested' &&
        !form.processing;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!canApprove || subtotal === null || tax === null) return;
        form.transform(() => ({
            subtotal_minor: String(subtotal),
            tax_minor: String(tax),
        }));
        form.post(`/operator/orders/${order.id}/quote`);
    };

    return (
        <>
            <Head title="Approve order quote" />
            <main className="mx-auto w-full max-w-2xl space-y-5 p-4 sm:p-6">
                <Link
                    href="/operator#commercial-orders"
                    className="text-sm font-semibold underline"
                >
                    Back to commercial orders
                </Link>
                <section className="bg-card space-y-4 rounded-2xl border p-5">
                    <h1 className="text-2xl font-bold">Approve order quote</h1>
                    <p className="text-muted-foreground text-sm">
                        Review the order, enter the applicable GST amount and
                        approve the final INR total. This does not charge the
                        customer or activate a license.
                    </p>
                    <dl className="space-y-2 text-sm">
                        <div>
                            <dt className="text-muted-foreground">Order</dt>
                            <dd className="break-all">{order.id}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Organization
                            </dt>
                            <dd className="break-all">
                                {order.organization_id}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Product</dt>
                            <dd className="break-all">{order.product_id}</dd>
                        </div>
                        {plan && (
                            <div>
                                <dt className="text-muted-foreground">
                                    Requested plan
                                </dt>
                                <dd>
                                    {plan.plan_name} · {plan.period} ·{' '}
                                    {plan.units}
                                </dd>
                                <dd>{rupees(plan.subtotal_minor)} + GST</dd>
                            </div>
                        )}
                    </dl>
                    {quote ? (
                        <div className="space-y-2 rounded-xl border p-4">
                            <h2 className="font-bold">Approved quote</h2>
                            <p role="status" className="text-sm">
                                {accepted
                                    ? order.status === 'confirmed'
                                        ? 'Customer accepted the exact quote. Payment evidence has been recorded.'
                                        : 'Customer accepted the exact quote. Verify payment evidence next.'
                                    : 'Awaiting customer acceptance. Payment confirmation is blocked.'}
                            </p>
                            <p>Subtotal: {rupees(quote.subtotal_minor)}</p>
                            <p>GST: {rupees(quote.tax_minor)}</p>
                            <p className="font-bold">
                                Total: {rupees(quote.total_minor)}
                            </p>
                            <p className="text-muted-foreground text-sm">
                                This quote is immutable. It is not payment
                                confirmation.
                            </p>
                        </div>
                    ) : order.status === 'requested' ? (
                        <form className="grid gap-4" onSubmit={submit}>
                            <label className="grid gap-2 text-sm">
                                Subtotal (INR)
                                <input
                                    className="bg-background min-h-11 rounded-lg border px-3"
                                    inputMode="decimal"
                                    value={form.data.subtotal_minor}
                                    readOnly={plan !== null}
                                    required
                                    onChange={(event) =>
                                        form.setData(
                                            'subtotal_minor',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="grid gap-2 text-sm">
                                GST amount (INR)
                                <input
                                    className="bg-background min-h-11 rounded-lg border px-3"
                                    inputMode="decimal"
                                    value={form.data.tax_minor}
                                    required
                                    onChange={(event) =>
                                        form.setData(
                                            'tax_minor',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <p role="status" className="font-bold">
                                Total:{' '}
                                {total === null
                                    ? 'Enter amounts'
                                    : rupees(total)}
                            </p>
                            <p className="text-muted-foreground text-sm">
                                Verify applicable tax before approving. The
                                amount cannot be edited after approval.
                            </p>
                            {(form.errors.subtotal_minor ||
                                form.errors.tax_minor) && (
                                <p
                                    role="alert"
                                    className="text-sm text-red-500"
                                >
                                    {form.errors.subtotal_minor ||
                                        form.errors.tax_minor}
                                </p>
                            )}
                            <button
                                type="submit"
                                disabled={!canApprove}
                                className="min-h-11 rounded-lg bg-red-600 px-4 font-bold text-white disabled:opacity-50"
                            >
                                Approve final quote
                            </button>
                        </form>
                    ) : (
                        <p>This order is no longer awaiting a quote.</p>
                    )}
                </section>
                {paidTermPreview && (
                    <section
                        aria-label="Paid term review"
                        className="bg-card space-y-3 rounded-2xl border p-5"
                    >
                        <h2 className="text-lg font-bold">Paid term review</h2>
                        {paidTermPreview.status === 'illustration_only' ? (
                            <>
                                <p className="text-sm font-semibold">
                                    {paidTermPreview.plan} ·{' '}
                                    {paidTermPreview.period}
                                </p>
                                <dl className="space-y-2 text-sm">
                                    <div>
                                        <dt>
                                            Illustrative start (payment
                                            confirmation)
                                        </dt>
                                        <dd>
                                            {formatIstStamp(
                                                paidTermPreview.starts_at,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>Illustrative expiry</dt>
                                        <dd>
                                            {formatIstStamp(
                                                paidTermPreview.expires_at,
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                                <p className="text-muted-foreground text-sm">
                                    Read-only calculation from the accepted
                                    order. This does not approve a service
                                    start, grant access or issue a license.
                                </p>
                            </>
                        ) : (
                            <p role="status" className="text-sm">
                                Paid term unavailable. Review the product,
                                accepted quote, payment and refund evidence.
                                No access can be granted from this preview.
                            </p>
                        )}
                    </section>
                )}
            </main>
        </>
    );
}
