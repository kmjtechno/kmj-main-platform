import { formatIstStamp } from '@/lib/format-ist-date-time';
import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

type Props = {
    provider: 'razorpay' | 'cashfree';
    credentialsReady: boolean;
    captureAt?: string | null;
    reportAt?: string | null;
};

/** Parse locked India display date DDMMYYYY into canonical API Y-m-d, rejecting invalid calendar dates. */
function parseDdmmyyyyToIso(value: string): string | null {
    const match = /^([0-9]{2})([0-9]{2})([0-9]{4})$/.exec(value.trim());
    if (!match) return null;
    const day = Number(match[1]);
    const month = Number(match[2]);
    const year = Number(match[3]);
    if (month < 1 || month > 12 || day < 1 || day > 31) return null;
    const candidate = new Date(Date.UTC(year, month - 1, day));
    if (
        candidate.getUTCFullYear() !== year ||
        candidate.getUTCMonth() !== month - 1 ||
        candidate.getUTCDate() !== day
    ) {
        return null;
    }
    return `${match[3]}-${match[2]}-${match[1]}`;
}

export default function SandboxSettlementEvidence({
    provider,
    credentialsReady,
    captureAt,
    reportAt,
}: Props) {
    const [orderId, setOrderId] = useState('');
    const [paymentId, setPaymentId] = useState('');
    const [amount, setAmount] = useState('');
    const [date, setDate] = useState('');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const amountMinor = /^[0-9]{1,7}(?:\.[0-9]{1,2})?$/.test(amount)
        ? Math.round(Number(amount) * 100)
        : 0;
    const isoSettlementDate = parseDdmmyyyyToIso(date);
    const canVerify =
        !busy &&
        credentialsReady &&
        amountMinor >= 100 &&
        amountMinor <= 100000000 &&
        isoSettlementDate !== null;

    async function verify(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canVerify || !isoSettlementDate) return;
        setBusy(true);
        setMessage('');
        try {
            const token = document.cookie
                .split('; ')
                .find((item) => item.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length);
            const response = await fetch(
                `/operator/payments/gateways/${provider}/verify-settlement-report`,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(token
                            ? { 'X-XSRF-TOKEN': decodeURIComponent(token) }
                            : {}),
                    },
                    body: JSON.stringify({
                        order_id: orderId,
                        payment_id: paymentId,
                        amount_minor: amountMinor,
                        settlement_date: isoSettlementDate,
                    }),
                },
            );
            if (!response.ok) throw new Error('Report not verified');
            const result = (await response.json()) as { verified?: boolean };
            if (result.verified !== true)
                throw new Error('Report not verified');
            setMessage(
                'Sandbox provider report matched. Bank credit is not verified; live charging remains locked.',
            );
            setOrderId('');
            setPaymentId('');
            setAmount('');
            setDate('');
            router.reload({ only: ['paymentReadiness'] });
        } catch {
            setMessage(
                'Report not verified. Check the test order, payment, amount and settlement date (DDMMYYYY), or review provider availability.',
            );
        } finally {
            setBusy(false);
        }
    }

    const inputClass =
        'bg-background border-border min-h-11 w-full rounded-lg border px-3 py-2 text-sm';

    return (
        <section
            id="sandbox-settlement-evidence"
            aria-label="Sandbox settlement report verification"
            className="bg-card rounded-2xl border p-5"
        >
            <h2 className="text-lg font-bold">Sandbox settlement evidence</h2>
            <p className="text-muted-foreground mt-2 text-sm leading-6">
                Read-only test-mode verification of an existing provider payment
                and settlement report. No payment, refund, payout or license
                will be created. Bank credit requires a separate bank statement
                match.
            </p>
            <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt>Capture proof (current test keys)</dt>
                    <dd className="text-muted-foreground">
                        {captureAt ? formatIstStamp(captureAt) : 'Not verified'}
                    </dd>
                </div>
                <div>
                    <dt>Provider settlement report (current test keys)</dt>
                    <dd className="text-muted-foreground">
                        {reportAt ? formatIstStamp(reportAt) : 'Not verified'}
                    </dd>
                </div>
            </dl>
            <form
                onSubmit={(event) => void verify(event)}
                className="mt-4 grid gap-4"
            >
                <fieldset
                    disabled={busy || !credentialsReady}
                    className="grid gap-4 sm:grid-cols-2"
                >
                    <label className="grid gap-2 text-sm">
                        Test order ID
                        <input
                            className={inputClass}
                            value={orderId}
                            onChange={(event) => setOrderId(event.target.value)}
                            required
                            maxLength={106}
                            autoComplete="off"
                        />
                    </label>
                    <label className="grid gap-2 text-sm">
                        Test payment ID
                        <input
                            className={inputClass}
                            value={paymentId}
                            onChange={(event) =>
                                setPaymentId(event.target.value)
                            }
                            required
                            maxLength={104}
                            autoComplete="off"
                        />
                    </label>
                    <label className="grid gap-2 text-sm">
                        Gross amount (INR)
                        <input
                            className={inputClass}
                            value={amount}
                            onChange={(event) => setAmount(event.target.value)}
                            required
                            inputMode="decimal"
                            maxLength={10}
                            autoComplete="off"
                        />
                    </label>
                    <label className="grid gap-2 text-sm">
                        Settlement date (DDMMYYYY, IST)
                        <input
                            className={inputClass}
                            type="text"
                            inputMode="numeric"
                            placeholder="DDMMYYYY"
                            pattern="[0-9]{8}"
                            maxLength={8}
                            value={date}
                            onChange={(event) =>
                                setDate(event.target.value.replace(/\D/g, ''))
                            }
                            required
                            autoComplete="off"
                        />
                    </label>
                </fieldset>
                <button
                    type="submit"
                    disabled={!canVerify}
                    className="border-border min-h-11 w-fit rounded-lg border px-4 py-2 text-sm font-semibold disabled:opacity-50"
                >
                    {busy ? 'Verifying report…' : 'Verify sandbox report'}
                </button>
                {!credentialsReady ? (
                    <p className="text-muted-foreground text-xs">
                        Save valid sandbox credentials first.
                    </p>
                ) : null}
                {message ? (
                    <p role="status" className="text-sm">
                        {message}
                    </p>
                ) : null}
            </form>
        </section>
    );
}
