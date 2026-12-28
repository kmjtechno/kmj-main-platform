import { formatIstStamp } from '@/lib/format-ist-date-time';
import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

type Props = {
    provider: 'razorpay' | 'cashfree';
    credentialsReady: boolean;
    captureAt?: string | null;
    reportAt?: string | null;
};

const RATE_LIMIT_MESSAGE =
    'Too many verification attempts. Please wait 10 minutes before trying again.';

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

function requestHeaders(): Record<string, string> {
    const token = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
    };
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
    const [currency, setCurrency] = useState<'INR' | 'USD'>('INR');
    const [date, setDate] = useState('');
    const [busyAction, setBusyAction] = useState<'capture' | 'report' | null>(
        null,
    );
    const [message, setMessage] = useState('');
    const activeCurrency = provider === 'razorpay' ? currency : 'INR';
    const busy = busyAction !== null;
    const trimmedOrderId = orderId.trim();
    const trimmedPaymentId = paymentId.trim();
    const amountMinor = /^[0-9]{1,7}(?:\.[0-9]{1,2})?$/.test(amount.trim())
        ? Math.round(Number(amount.trim()) * 100)
        : 0;
    const isoSettlementDate = parseDdmmyyyyToIso(date);
    const canVerifyCapture =
        !busy &&
        credentialsReady &&
        trimmedOrderId !== '' &&
        trimmedPaymentId !== '' &&
        amountMinor >= 100 &&
        amountMinor <= 100000000;
    const canVerifyReport =
        canVerifyCapture &&
        activeCurrency === 'INR' &&
        isoSettlementDate !== null;

    async function verifyCapture() {
        if (!canVerifyCapture) return;
        setBusyAction('capture');
        setMessage('');
        try {
            const response = await fetch(
                `/operator/payments/gateways/${provider}/verify-capture`,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: requestHeaders(),
                    body: JSON.stringify({
                        order_id: trimmedOrderId,
                        payment_id: trimmedPaymentId,
                        amount_minor: amountMinor,
                        currency: activeCurrency,
                    }),
                },
            );
            if (response.status === 429) {
                setMessage(RATE_LIMIT_MESSAGE);
                return;
            }
            if (!response.ok) throw new Error('Capture not verified');
            const result = (await response.json()) as { verified?: boolean };
            if (result.verified !== true)
                throw new Error('Capture not verified');
            setMessage(
                `Sandbox capture verified (${activeCurrency}, read-only). Settlement report is still checked separately; live charging remains locked.`,
            );
            router.reload({ only: ['paymentReadiness'] });
        } catch {
            setMessage(
                'Capture not verified. Check the full test order ID, payment ID, currency and amount, or review provider availability.',
            );
        } finally {
            setBusyAction(null);
        }
    }

    async function verify(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!canVerifyReport || !isoSettlementDate) return;
        setBusyAction('report');
        setMessage('');
        try {
            const response = await fetch(
                `/operator/payments/gateways/${provider}/verify-settlement-report`,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: requestHeaders(),
                    body: JSON.stringify({
                        order_id: trimmedOrderId,
                        payment_id: trimmedPaymentId,
                        amount_minor: amountMinor,
                        settlement_date: isoSettlementDate,
                    }),
                },
            );
            if (response.status === 429) {
                setMessage(RATE_LIMIT_MESSAGE);
                return;
            }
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
            setBusyAction(null);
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
                    {provider === 'razorpay' ? (
                        <label className="grid gap-2 text-sm">
                            Capture currency
                            <select
                                className={inputClass}
                                value={currency}
                                onChange={(event) =>
                                    setCurrency(
                                        event.target.value === 'USD'
                                            ? 'USD'
                                            : 'INR',
                                    )
                                }
                            >
                                <option value="INR">INR (Indian Rupee)</option>
                                <option value="USD">
                                    USD (International test capture)
                                </option>
                            </select>
                        </label>
                    ) : null}
                    <label className="grid gap-2 text-sm">
                        Gross amount ({activeCurrency})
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
                <div className="flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        onClick={() => void verifyCapture()}
                        disabled={!canVerifyCapture}
                        className="border-border min-h-11 w-fit rounded-lg border px-4 py-2 text-sm font-semibold disabled:opacity-50"
                    >
                        {busyAction === 'capture'
                            ? 'Verifying capture…'
                            : 'Verify capture proof'}
                    </button>
                    <button
                        type="submit"
                        disabled={!canVerifyReport}
                        className="border-border min-h-11 w-fit rounded-lg border px-4 py-2 text-sm font-semibold disabled:opacity-50"
                    >
                        {busyAction === 'report'
                            ? 'Verifying report…'
                            : 'Verify sandbox report'}
                    </button>
                </div>
                <p className="text-muted-foreground text-xs">
                    Use Verify capture proof immediately after a test payment
                    (supports INR and USD for Razorpay). Verify sandbox report
                    additionally requires a processed INR settlement batch and
                    UTR on the settlement date (DDMMYYYY).
                </p>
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
