import { rupees } from '@/lib/price-labels';
import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type Props = {
    orderId: string;
    status: string;
    quote: {
        subtotal_minor: number;
        tax_minor: number;
        total_minor: number;
    } | null;
    accepted: boolean;
};

export default function PurchaseOrderQuote({
    orderId,
    status,
    quote,
    accepted,
}: Props) {
    const form = useForm({ total_minor: quote?.total_minor ?? 0 });
    const canAccept =
        quote !== null &&
        status === 'requested' &&
        !accepted &&
        !form.processing;

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!canAccept) return;
        form.post(`/purchase/orders/${orderId}/quote/accept`);
    };

    return (
        <>
            <Head title="Review order quote" />
            <main className="mx-auto w-full max-w-xl space-y-4 p-5">
                <Link href="/purchase" className="text-sm underline">
                    Back to Purchase Center
                </Link>
                <section className="bg-card space-y-4 rounded-xl border p-5">
                    <h1 className="text-xl font-bold">Your order quote</h1>
                    {!quote ? (
                        <p>KMJ has not approved your quote yet.</p>
                    ) : (
                        <>
                            <p>Subtotal: {rupees(quote.subtotal_minor)}</p>
                            <p>GST: {rupees(quote.tax_minor)}</p>
                            <p className="text-lg font-bold">
                                Final total: {rupees(quote.total_minor)}
                            </p>
                            {accepted ? (
                                <p role="status">You accepted this quote.</p>
                            ) : (
                                <form className="grid gap-3" onSubmit={submit}>
                                    <button
                                        type="submit"
                                        disabled={!canAccept}
                                        className="min-h-11 rounded-lg bg-red-600 px-4 text-white disabled:opacity-50"
                                    >
                                        Accept final quote
                                    </button>
                                    {form.errors.total_minor && (
                                        <p
                                            role="alert"
                                            className="text-red-500"
                                        >
                                            {form.errors.total_minor}
                                        </p>
                                    )}
                                </form>
                            )}
                        </>
                    )}
                    <p className="text-muted-foreground text-sm">
                        Accepting a quote does not charge you or activate a
                        product. Payment is a separate step.
                    </p>
                </section>
            </main>
        </>
    );
}
