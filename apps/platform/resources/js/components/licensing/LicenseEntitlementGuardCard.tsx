type EntitlementState = 'active' | 'revoked' | 'expired';

export interface TenantLicenseEntitlement {
    licenseId: string;
    organizationId: string;
    productSlug: string;
    state: EntitlementState;
    tenantBound: boolean;
    expiresAtUtc: string;
}

export interface LicenseEntitlementGuardCardProps {
    entitlement: TenantLicenseEntitlement;
    onVerifyToken?: (licenseId: string) => void;
    onRevokeLicense?: (licenseId: string) => void;
}

export function isEntitlementUsable(
    entitlement: TenantLicenseEntitlement,
): boolean {
    return entitlement.state === 'active' && entitlement.tenantBound;
}

export function LicenseEntitlementGuardCard({
    entitlement,
    onVerifyToken,
    onRevokeLicense,
}: LicenseEntitlementGuardCardProps) {
    const usable = isEntitlementUsable(entitlement);

    return (
        <section
            aria-label="License Entitlement Guard"
            className="space-y-4 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-emerald-400 uppercase">
                        Tenant-Bound Licensing
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        {entitlement.productSlug}
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    {usable
                        ? 'ENTITLEMENT_VERIFIED'
                        : 'TENANT_MISMATCH_BLOCKED'}
                </span>
            </header>

            <p className="text-xs text-slate-300">
                Org: {entitlement.organizationId} · Expires:{' '}
                {entitlement.expiresAtUtc}
            </p>

            <div className="flex flex-wrap gap-2">
                {onVerifyToken && (
                    <button
                        className="min-h-11 rounded-xl border border-emerald-400/50 bg-emerald-500/15 px-4 py-2 text-xs font-medium text-emerald-100 transition hover:bg-emerald-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-400"
                        onClick={() => onVerifyToken(entitlement.licenseId)}
                        type="button"
                    >
                        Verify Token
                    </button>
                )}
                {onRevokeLicense && (
                    <button
                        className="min-h-11 rounded-xl border border-rose-400/50 bg-rose-500/15 px-4 py-2 text-xs font-medium text-rose-100 transition hover:bg-rose-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-400"
                        onClick={() => onRevokeLicense(entitlement.licenseId)}
                        type="button"
                    >
                        Revoke License
                    </button>
                )}
            </div>
        </section>
    );
}
