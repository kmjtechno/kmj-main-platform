export type TaxVerificationState = 'verified' | 'pending' | 'unverified';

export interface InvoiceTaxProfile {
    legalEntity: string;
    taxId: string | null;
    jurisdiction: string;
    state: TaxVerificationState;
}

export interface InvoiceTaxComplianceCardProps {
    profile: InvoiceTaxProfile;
    onVerifyTaxId?: () => void;
    className?: string;
}

export function isTaxProfileVerified(profile: InvoiceTaxProfile): boolean {
    return profile.state === 'verified' && profile.taxId !== null;
}

function taxTone(state: TaxVerificationState): string {
    if (state === 'verified') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'pending') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function InvoiceTaxComplianceCard({
    profile,
    onVerifyTaxId,
    className = '',
}: InvoiceTaxComplianceCardProps) {
    const verified = isTaxProfileVerified(profile);

    return (
        <section
            aria-label="Invoice tax compliance"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {profile.legalEntity}
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        {profile.taxId ?? 'UNREGISTERED'} ({profile.jurisdiction}
                        )
                    </p>
                </div>
                {onVerifyTaxId ? (
                    <button
                        type="button"
                        onClick={onVerifyTaxId}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Verify Tax ID
                    </button>
                ) : null}
            </div>

            {!verified ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    TAX_PROFILE_UNVERIFIED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">Tax Compliance</span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${taxTone(profile.state)}`}
                >
                    {profile.state}
                </span>
            </div>
        </section>
    );
}
