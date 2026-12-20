type Role = 'member' | 'tenant_admin' | 'owner' | 'super_admin';

export type EliteControlRole = Role;

export interface EliteTenantPolicyState {
    tenantId: string;
    tenantName: string;
    tenantSuspended: boolean;
    ownerLocked: boolean;
    maxConcurrentJobs: number;
    maxLeaseMinutes: number;
    allowWriteLanes: boolean;
    policyFingerprint: string;
}

export interface EliteControlPanelProps {
    actorRole: EliteControlRole;
    actorTenantId: string;
    policy: EliteTenantPolicyState;
    onPauseDevice?: (tenantId: string) => void;
    onResumeDevice?: (tenantId: string) => void;
    onRevokeGrant?: (tenantId: string) => void;
    onOverridePolicy?: (tenantId: string, breakGlassReason: string) => void;
}

export function canControlTenant(
    actorRole: EliteControlRole,
    actorTenantId: string,
    policy: EliteTenantPolicyState,
): boolean {
    if (actorRole === 'super_admin') {
        return true;
    }

    if (actorTenantId !== policy.tenantId) {
        return false;
    }

    if (policy.tenantSuspended) {
        return false;
    }

    return actorRole === 'tenant_admin' || actorRole === 'owner';
}

export function EliteControlPanels({
    actorRole,
    actorTenantId,
    policy,
    onPauseDevice,
    onResumeDevice,
    onRevokeGrant,
    onOverridePolicy,
}: EliteControlPanelProps) {
    const isSuperAdmin = actorRole === 'super_admin';
    const isCrossTenant = actorTenantId !== policy.tenantId;
    const customerCanAct = canControlTenant(actorRole, actorTenantId, policy);
    const resumeBlocked = !isSuperAdmin && policy.ownerLocked;
    const writeEnabled = policy.allowWriteLanes && !policy.tenantSuspended;
    const writeLaneLabel = writeEnabled ? 'Enabled' : 'Read-Only';
    const overrideReason = 'Owner verified policy enforcement review';
    const adminNote = isCrossTenant
        ? 'Cross-tenant break-glass override requires an audited justification.'
        : 'Owner-scoped policy enforcement active for this tenant.';

    return (
        <section
            aria-label="KMJ CodeBridge ELITE Control Panels"
            className="space-y-6 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-sky-400 uppercase">
                        ELITE Control Surface
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        {policy.tenantName}
                    </h2>
                </div>
                <div className="flex flex-wrap items-center gap-2 text-xs">
                    <span
                        aria-live="polite"
                        className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 font-medium text-slate-200"
                    >
                        {policy.tenantSuspended ? 'Suspended' : 'Active'}
                    </span>
                    {policy.ownerLocked && (
                        <span className="rounded-full border border-amber-500/40 bg-amber-500/10 px-3 py-1 font-medium text-amber-300">
                            Owner Policy Locked
                        </span>
                    )}
                </div>
            </header>

            <dl className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-4">
                    <dt className="text-xs text-slate-400">
                        Max Concurrent Jobs
                    </dt>
                    <dd className="mt-1 text-xl font-semibold text-white">
                        {policy.maxConcurrentJobs}
                    </dd>
                </div>
                <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-4">
                    <dt className="text-xs text-slate-400">Max Lease Window</dt>
                    <dd className="mt-1 text-xl font-semibold text-white">
                        {policy.maxLeaseMinutes} min
                    </dd>
                </div>
                <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-4">
                    <dt className="text-xs text-slate-400">Write Lanes</dt>
                    <dd className="mt-1 text-xl font-semibold text-white">
                        {writeLaneLabel}
                    </dd>
                </div>
            </dl>

            <div
                aria-label="Tenant Control Actions"
                className="flex flex-wrap gap-3"
            >
                <button
                    aria-disabled={!customerCanAct}
                    className="min-h-11 rounded-xl border border-slate-700 bg-slate-900 px-4 py-2 text-sm font-medium text-white transition hover:border-sky-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-400 disabled:cursor-not-allowed disabled:opacity-50"
                    disabled={!customerCanAct}
                    onClick={() => onPauseDevice?.(policy.tenantId)}
                    type="button"
                >
                    Pause Device
                </button>
                <button
                    aria-disabled={!customerCanAct || resumeBlocked}
                    className="min-h-11 rounded-xl border border-slate-700 bg-slate-900 px-4 py-2 text-sm font-medium text-white transition hover:border-emerald-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-400 disabled:cursor-not-allowed disabled:opacity-50"
                    disabled={!customerCanAct || resumeBlocked}
                    onClick={() => onResumeDevice?.(policy.tenantId)}
                    type="button"
                >
                    Resume Device
                </button>
                <button
                    aria-disabled={!customerCanAct}
                    className="min-h-11 rounded-xl border border-rose-500/40 bg-rose-500/10 px-4 py-2 text-sm font-medium text-rose-200 transition hover:border-rose-400 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-400 disabled:cursor-not-allowed disabled:opacity-50"
                    disabled={!customerCanAct}
                    onClick={() => onRevokeGrant?.(policy.tenantId)}
                    type="button"
                >
                    Revoke Device Grant
                </button>
            </div>

            {isSuperAdmin && (
                <div
                    aria-label="Super Admin Policy Enforcement"
                    className="rounded-xl border border-indigo-500/30 bg-indigo-950/30 p-4"
                    role="region"
                >
                    <h3 className="text-sm font-semibold text-indigo-200">
                        Super Admin Enforcement
                    </h3>
                    <p className="mt-1 text-xs text-slate-300">{adminNote}</p>
                    <button
                        className="mt-3 min-h-11 rounded-xl border border-indigo-400/50 bg-indigo-600/20 px-4 py-2 text-sm font-medium text-indigo-100 transition hover:bg-indigo-600/30 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400"
                        onClick={() =>
                            onOverridePolicy?.(policy.tenantId, overrideReason)
                        }
                        type="button"
                    >
                        Apply Super Admin Policy Override
                    </button>
                </div>
            )}

            <footer className="border-t border-slate-800 pt-3 text-xs text-slate-400">
                Policy Fingerprint:{' '}
                <code className="text-slate-300">
                    {policy.policyFingerprint}
                </code>
            </footer>
        </section>
    );
}
