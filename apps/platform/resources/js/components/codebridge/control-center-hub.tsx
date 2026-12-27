import { formatIstDate } from '@/lib/format-ist-date-time';
import { Link } from '@inertiajs/react';
import type { PresenceSnapshot } from './device-control-center';
import { codeBridgeDeviceQuotaDisplay } from './device-policy-display';
import type { ReactNode } from 'react';
import {
    Activity,
    ArrowRight,
    Cable,
    CreditCard,
    KeyRound,
    MonitorSmartphone,
    Settings2,
    ShieldCheck,
} from 'lucide-react';

export type CodeBridgeSection = 'overview' | 'devices' | 'billing' | 'settings';

export type HostedUsagePreview = {
    status: 'proposal_only';
    meter_live: false;
    used_calls: null;
    remaining_calls: null;
    next_reset_at: null;
};

export type HostedPilotUsage = {
    status: 'pilot_only';
    billable: false;
    tool: 'git_status';
    limit: number;
    completed: number;
    reserved: number;
    remaining: number;
    reset_at: string;
};

type Props = {
    organizationName: string;
    plan: string | null;
    licenseStatus: string;
    licenseExpiresAt: string | null;
    managedDevices: number;
    deviceLimit: number | null;
    pendingPairings: number;
    authorizedClientGrants: number;
    oauthReady: boolean;
    presenceSnapshot?: PresenceSnapshot | null;
    hostedUsagePreview?: HostedUsagePreview | null;
    hostedPilotUsage?: HostedPilotUsage | null;
    canManageOwnerPlan: boolean;
    activeSection: CodeBridgeSection;
    onSectionChange: (section: CodeBridgeSection) => void;
    children: ReactNode;
};

const navigation = [
    { id: 'overview', label: 'Overview', icon: Activity },
    { id: 'devices', label: 'Devices & setup', icon: MonitorSmartphone },
    { id: 'billing', label: 'Plan & usage', icon: CreditCard },
    { id: 'settings', label: 'Security & apps', icon: Settings2 },
] as const;

function validDate(value: string | null): string {
    if (!value) return 'Not reported';
    return formatIstDate(value, 'Not reported');
}

function Metric({
    label,
    value,
    detail,
}: {
    label: string;
    value: string | number;
    detail: string;
}) {
    return (
        <div className="bg-background rounded-xl border p-4">
            <p className="text-muted-foreground text-xs font-semibold uppercase">
                {label}
            </p>
            <p className="mt-1 text-xl font-black">{value}</p>
            <p className="text-muted-foreground mt-1 text-xs leading-5">
                {detail}
            </p>
        </div>
    );
}

export default function CodeBridgeControlCenterHub({
    organizationName,
    plan,
    licenseStatus,
    licenseExpiresAt,
    managedDevices,
    deviceLimit,
    pendingPairings,
    authorizedClientGrants,
    oauthReady,
    presenceSnapshot,
    hostedUsagePreview,
    hostedPilotUsage,
    canManageOwnerPlan,
    activeSection,
    onSectionChange,
    children,
}: Props) {
    const pilotReset = hostedPilotUsage?.reset_at.slice(0, 10);
    const entries = presenceSnapshot?.entries;
    const checkedGrants = entries?.length ?? null;
    const ready = entries?.filter((entry) => entry.status === 'READY');
    const readyGrants = ready?.length ?? null;
    const checkedAt = presenceSnapshot?.observedAt ?? null;
    return (
        <section
            aria-label="CodeBridge workspace management"
            className="grid min-w-0 gap-5 lg:grid-cols-[220px_minmax(0,1fr)]"
        >
            <aside className="bg-card h-fit rounded-2xl border p-4 lg:sticky lg:top-4">
                <div className="flex items-center gap-2">
                    <Cable className="h-4 w-4 text-red-500" />
                    <h2 className="text-sm font-black">Control Center</h2>
                </div>
                <p className="text-muted-foreground mt-2 text-xs leading-5">
                    Manage your authorized CodeBridge workspace.
                </p>
                <nav
                    aria-label="CodeBridge sections"
                    className="mt-4 grid grid-cols-2 gap-1 sm:grid-cols-3 lg:grid-cols-1"
                >
                    {navigation.map(({ id, label, icon: Icon }) => (
                        <button
                            key={id}
                            type="button"
                            aria-pressed={activeSection === id}
                            onClick={() => onSectionChange(id)}
                            className={[
                                'focus-visible:ring-ring flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-left text-sm font-semibold transition focus-visible:ring-2 focus-visible:outline-none',
                                activeSection === id
                                    ? 'bg-red-500/10 text-foreground'
                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                            ].join(' ')}
                        >
                            <Icon
                                aria-hidden="true"
                                className="h-4 w-4 shrink-0 text-red-500"
                            />
                            {label}
                        </button>
                    ))}
                </nav>
                <button
                    type="button"
                    onClick={() => onSectionChange('devices')}
                    className="mt-4 inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-xl bg-red-600 px-3 text-xs font-black text-white hover:bg-red-500"
                >
                    <MonitorSmartphone className="h-4 w-4" />
                    Connect Windows device
                </button>
            </aside>

            <div className="min-w-0 space-y-5">
                <section
                    id="codebridge-overview"
                    hidden={activeSection !== 'overview'}
                    aria-labelledby="codebridge-overview-heading"
                    className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2
                                id="codebridge-overview-heading"
                                className="font-black"
                            >
                                Workspace overview
                            </h2>
                            <p className="text-muted-foreground mt-1 text-xs">
                                {organizationName}
                            </p>
                        </div>
                        <Link
                            href="/codebridge/pair"
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-xs font-bold hover:border-red-500/40"
                        >
                            Approve a new pairing
                            <ArrowRight className="h-4 w-4" />
                        </Link>
                    </div>
                    <div className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        <Metric
                            label="Registered devices"
                            value={managedDevices}
                            detail="Registration does not establish live presence"
                        />
                        <Metric
                            label="Pending pairings"
                            value={pendingPairings}
                            detail="Approved codes awaiting device redemption"
                        />
                        <Metric
                            label="Authorized apps"
                            value={authorizedClientGrants}
                            detail="Refresh grants, not live app sessions"
                        />
                        <Metric
                            label="Device allocation"
                            value={
                                codeBridgeDeviceQuotaDisplay(
                                    plan,
                                    managedDevices,
                                    deviceLimit,
                                ).value
                            }
                            detail="Licensed registrations, not runtime capacity"
                        />
                        <Metric
                            label="Verified project grants"
                            value={
                                readyGrants === null || checkedGrants === null
                                    ? 'Not verified'
                                    : `${readyGrants} / ${checkedGrants}`
                            }
                            detail="Ready at the last authenticated check"
                        />
                        <Metric
                            label="Gateway check"
                            value={validDate(checkedAt)}
                            detail="Snapshot only; refresh in Devices"
                        />
                    </div>
                    <div className="mt-5 grid gap-2 sm:grid-cols-3">
                        {[
                            {
                                id: 'devices' as const,
                                label: 'Devices & AI setup',
                                icon: MonitorSmartphone,
                            },
                            {
                                id: 'billing' as const,
                                label: 'Plan & usage limits',
                                icon: CreditCard,
                            },
                            {
                                id: 'settings' as const,
                                label: 'Security & connected apps',
                                icon: Settings2,
                            },
                        ].map(({ id, label, icon: Icon }) => (
                            <button
                                key={id}
                                type="button"
                                onClick={() => onSectionChange(id)}
                                className="flex min-h-11 items-center gap-2 rounded-xl border px-3 text-left text-xs font-bold hover:border-red-500/40"
                            >
                                <Icon className="h-4 w-4 shrink-0 text-red-500" />
                                {label}
                                <ArrowRight className="ml-auto h-4 w-4 shrink-0" />
                            </button>
                        ))}
                    </div>
                </section>

                <section
                    id="codebridge-usage"
                    hidden={activeSection !== 'billing'}
                    aria-labelledby="codebridge-usage-heading"
                    className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
                >
                    <div className="flex items-center gap-2">
                        <Activity className="h-5 w-5 text-red-500" />
                        <h2
                            id="codebridge-usage-heading"
                            className="font-black"
                        >
                            Usage & limits
                        </h2>
                    </div>
                    <p className="text-muted-foreground mt-2 text-xs leading-5">
                        Accurate counters only. This page does not yet receive
                        verified job, token, model or monthly call metering from
                        CodeBridge.
                    </p>
                    <div className="mt-4 grid gap-3 sm:grid-cols-2">
                        <Metric
                            label="Device allocation"
                            value={
                                codeBridgeDeviceQuotaDisplay(
                                    plan,
                                    managedDevices,
                                    deviceLimit,
                                ).value
                            }
                            detail={
                                codeBridgeDeviceQuotaDisplay(
                                    plan,
                                    managedDevices,
                                    deviceLimit,
                                ).detail
                            }
                        />
                        <Metric
                            label="Monthly execution usage"
                            value="Not reported"
                            detail={
                                hostedUsagePreview?.status === 'proposal_only'
                                    ? 'Meter not activated'
                                    : 'No verified meter response'
                            }
                        />
                        <Metric
                            label="Monthly remaining calls"
                            value="Not reported"
                            detail="Verified receipt settlement required"
                        />
                        <Metric
                            label="Next monthly reset"
                            value="Not reported"
                            detail="UTC monthly policy; not activated"
                        />
                    </div>
                    <p className="text-muted-foreground mt-3 text-xs">
                        Device allocation is not a monthly execution quota.
                    </p>
                    {hostedPilotUsage?.status === 'pilot_only' && (
                        <div className="mt-4 rounded-xl border p-4">
                            <h3 className="font-bold">
                                Signed read-only pilot
                            </h3>
                            <p className="text-muted-foreground mt-1 text-xs">
                                Non-billable git_status only. Not total usage.
                            </p>
                            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                <Metric
                                    label="Pilot completed"
                                    value={hostedPilotUsage.completed}
                                    detail="Signed successful receipts"
                                />
                                <Metric
                                    label="Pilot reserved"
                                    value={hostedPilotUsage.reserved}
                                    detail="Unsettled calls"
                                />
                                <Metric
                                    label="Pilot remaining"
                                    value={hostedPilotUsage.remaining}
                                    detail="After completed and reserved calls"
                                />
                                <Metric
                                    label="Pilot reset (UTC)"
                                    value={pilotReset ?? 'Not reported'}
                                    detail="Calendar month boundary"
                                />
                            </div>
                        </div>
                    )}
                </section>

                <section
                    id="codebridge-plan-billing"
                    hidden={activeSection !== 'billing'}
                    aria-labelledby="codebridge-billing-heading"
                    className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
                >
                    <div className="flex items-center gap-2">
                        <CreditCard className="h-5 w-5 text-red-500" />
                        <h2
                            id="codebridge-billing-heading"
                            className="font-black"
                        >
                            Plan & billing
                        </h2>
                    </div>
                    <div className="mt-4 grid gap-3 sm:grid-cols-2">
                        <Metric
                            label="Current plan"
                            value={plan ?? 'Not reported'}
                            detail={`License status: ${licenseStatus}`}
                        />
                        <Metric
                            label="License valid until"
                            value={validDate(licenseExpiresAt)}
                            detail="From the KMJ licensing authority"
                        />
                    </div>
                    <div
                        aria-label="CodeBridge faster and cheaper plans"
                        className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        <div className="bg-background rounded-xl border p-3.5">
                            <p className="text-xs font-black">Community</p>
                            <p className="mt-1 text-base font-black">₹0 / $0</p>
                            <p className="text-muted-foreground mt-1 text-xs leading-5">
                                15K calls/mo · 2 devices · KSLP trial
                            </p>
                        </div>
                        <div className="bg-background rounded-xl border border-red-500/35 p-3.5">
                            <p className="text-xs font-black">Solo Pro</p>
                            <p className="mt-1 text-base font-black">
                                ₹149/mo · $3.99/mo
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs leading-5">
                                250K calls/mo · 5 devices · KSLP professional
                            </p>
                        </div>
                        <div className="bg-background rounded-xl border p-3.5">
                            <p className="text-xs font-black">
                                HyperSpeed Team
                            </p>
                            <p className="mt-1 text-base font-black">
                                ₹399/user · $6.99/user
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs leading-5">
                                1M calls/mo · 15 devices/user · KSLP business
                            </p>
                        </div>
                        <div className="bg-background rounded-xl border p-3.5">
                            <p className="text-xs font-black">
                                Agency & Business
                            </p>
                            <p className="mt-1 text-base font-black">Custom</p>
                            <p className="text-muted-foreground mt-1 text-xs leading-5">
                                Custom call volume · Dedicated SLA · KSLP
                                enterprise
                            </p>
                        </div>
                    </div>
                    <p className="text-muted-foreground mt-3 text-xs leading-5">
                        This view shows entitlements, not a payment transaction
                        history. Invoices and paid consumption must be obtained
                        from verified billing records. Request UPI or card
                        activation in the Purchase Center.
                    </p>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <Link
                            href="/purchase"
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-xs font-bold hover:border-red-500/40"
                        >
                            Open Purchase Center
                            <ArrowRight className="h-4 w-4" />
                        </Link>
                        {canManageOwnerPlan && (
                            <Link
                                href="/operator/codebridge/owner-plan"
                                className="inline-flex min-h-10 items-center rounded-xl border px-4 text-xs font-bold"
                            >
                                Manage internal Owner Plan
                            </Link>
                        )}
                    </div>
                </section>

                <section
                    id="codebridge-settings"
                    hidden={activeSection !== 'settings'}
                    aria-labelledby="codebridge-settings-heading"
                    className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
                >
                    <div className="flex items-center gap-2">
                        <Settings2 className="h-5 w-5 text-red-500" />
                        <h2
                            id="codebridge-settings-heading"
                            className="font-black"
                        >
                            Settings & security
                        </h2>
                    </div>
                    <p className="text-muted-foreground mt-2 text-xs leading-5">
                        OAuth discovery:{' '}
                        {oauthReady ? 'Available' : 'Not verified'}. Device
                        credential revocation is available in the Devices
                        section. Connected app grants are managed below.
                    </p>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => onSectionChange('devices')}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-xs font-bold hover:border-red-500/40"
                        >
                            <MonitorSmartphone className="h-4 w-4 text-red-500" />
                            Manage device approvals
                        </button>
                        <Link
                            href="/settings/security"
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-xs font-bold hover:border-red-500/40"
                        >
                            <KeyRound className="h-4 w-4 text-red-500" />
                            Account security
                        </Link>
                        <button
                            type="button"
                            onClick={() => onSectionChange('settings')}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-xs font-bold"
                        >
                            <ShieldCheck className="h-4 w-4 text-red-500" />
                            Review app grants
                        </button>
                    </div>
                </section>
                {children}
            </div>
        </section>
    );
}
