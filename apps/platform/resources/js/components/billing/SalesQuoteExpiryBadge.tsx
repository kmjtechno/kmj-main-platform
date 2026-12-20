export type QuoteValidityState = 'active' | 'expiring' | 'expired';

export interface SalesQuoteSnapshot {
    quoteRef: string;
    daysRemaining: number;
    amountLabel: string;
    state: QuoteValidityState;
}

export interface SalesQuoteExpiryBadgeProps {
    quote: SalesQuoteSnapshot;
    onReissueQuote?: () => void;
    className?: string;
}

export function isSalesQuoteExpired(quote: SalesQuoteSnapshot): boolean {
    return quote.state === 'expired' || quote.daysRemaining <= 0;
}

function quoteTone(state: QuoteValidityState): string {
    if (state === 'active') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'expiring') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function SalesQuoteExpiryBadge({
    quote,
    onReissueQuote,
    className = '',
}: SalesQuoteExpiryBadgeProps) {
    const expired = isSalesQuoteExpired(quote);

    return (
        <section
            aria-label="Sales quote expiry"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Quote {quote.quoteRef}
                    </h3>
                    <p className="text-xs text-slate-500">
                        {quote.amountLabel}
                    </p>
                </div>
                {expired && onReissueQuote ? (
                    <button
                        type="button"
                        onClick={onReissueQuote}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Reissue Quote
                    </button>
                ) : null}
            </div>

            {expired ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    QUOTE_EXPIRED_RENEWAL_REQUIRED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    {quote.daysRemaining}d remaining
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${quoteTone(quote.state)}`}
                >
                    {quote.state}
                </span>
            </div>
        </section>
    );
}
