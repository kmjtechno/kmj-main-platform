import OperatorModuleNavigation from '@/components/operator-module-navigation';
import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    Building2,
    KeyRound,
    RefreshCw,
    Search,
    Server,
    ShieldCheck,
} from 'lucide-react';
import { useMemo, useState } from 'react';

type FleetSummary = {
    totalOrganizations: number;
    activeLicenses: number;
    totalDevices: number;
    activeDevices: number;
    revokedDevices: number;
    expiredDevices: number;
};

type GatewayHealth = {
    status: 'healthy' | 'partial' | 'degraded' | 'disabled' | 'unverified';
    label: string;
    detail: string;
    observed_at: string | null;
};

type FleetDevice = {
    deviceId: string;
    deviceName: string;
    tenantId: string;
    organizationName: string;
    plan: string | null;
    licenseStatus: string | null;
    platform: string | null;
    arch: string | null;
    projectName: string | null;
    credentialStatus: 'active' | 'revoked' | 'expired';
    heartbeatStatus: 'not_verified';
    expiresAt: string | null;
    revokedAt: string | null;
};

type Props = {
    summary: FleetSummary;
    gatewayHealth: GatewayHealth;
    devices: FleetDevice[];
};

const statusBadgeTone: Record<FleetDevice['credentialStatus'], string> = {
    active: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
    revoked: 'border-red-500/40 bg-red-500/15 text-red-300',
    expired: 'border-amber-500/40 bg-amber-500/15 text-amber-300',
};

const gatewayBadgeTone: Record<GatewayHealth['status'], string> = {
    healthy: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
    partial: 'border-sky-500/40 bg-sky-500/15 text-sky-300',
    degraded: 'border-red-500/40 bg-red-500/15 text-red-300',
    disabled: 'border-zinc-500/40 bg-zinc-500/15 text-zinc-300',
    unverified: 'border-amber-500/40 bg-amber-500/15 text-amber-300',
};

export default function OperatorCodeBridgeFleet({
    summary,
    gatewayHealth,
    devices,
}: Props) {
    const [search, setSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState<
        'all' | FleetDevice['credentialStatus']
    >('all');

    const filteredDevices = useMemo(() => {
        const needle = search.trim().toLocaleLowerCase();
        return devices.filter((device) => {
            if (
                statusFilter !== 'all' &&
                device.credentialStatus !== statusFilter
            ) {
                return false;
            }
            if (!needle) {
                return true;
            }
            const haystack = [
                device.deviceName,
                device.deviceId,
                device.organizationName,
                device.tenantId,
                device.plan ?? '',
                device.platform ?? '',
                device.projectName ?? '',
            ]
                .join(' ')
                .toLocaleLowerCase();
            return haystack.includes(needle);
        });
    }, [devices, search, statusFilter]);

    return (
        <>
            <Head title="CodeBridge Global Fleet" />
            <div className="owner-admin-page kmj-admin-shell flex min-w-0 flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <OperatorModuleNavigation active="codebridge" />

                <section className="owner-admin-hero kmj-admin-hero rounded-[1.65rem] p-6 sm:p-8">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="max-w-3xl">
                            <p className="text-xs font-semibold tracking-wider text-red-400 uppercase">
                                Owner Global Operations
                            </p>
                            <h1 className="mt-1 text-3xl font-black tracking-tight sm:text-4xl">
                                CodeBridge Global Fleet
                            </h1>
                            <p className="text-muted-foreground mt-2 text-sm">
                                Cross-organization inventory of registered
                                CodeBridge device credentials, active KSLP
                                licenses, and live gateway reachability.
                                Platform records track enrollment and grants;
                                individual agent heartbeats stay honestly marked
                                as unverified until polled directly on the
                                gateway.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Link
                                href="/operator/codebridge/owner-plan"
                                className="rounded-lg border px-4 py-2 text-sm font-medium"
                            >
                                Owner Plan Controls
                            </Link>
                            <Link
                                href="/operator/kslp"
                                className="rounded-lg border px-4 py-2 text-sm font-medium"
                            >
                                Licensing Hub
                            </Link>
                            <button
                                type="button"
                                onClick={() => router.reload()}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white"
                            >
                                <RefreshCw className="h-4 w-4" />
                                Refresh Fleet
                            </button>
                        </div>
                    </div>
                </section>

                <section
                    aria-label="Global CodeBridge fleet summary"
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div className="bg-card rounded-2xl border p-5">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold uppercase">
                            <Server className="h-4 w-4 text-emerald-400" />
                            Active Devices
                        </div>
                        <div className="mt-2 text-3xl font-black">
                            {summary.activeDevices}
                        </div>
                        <p className="text-muted-foreground mt-1 text-xs">
                            {summary.totalDevices} total registered credentials
                        </p>
                    </div>
                    <div className="bg-card rounded-2xl border p-5">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold uppercase">
                            <KeyRound className="h-4 w-4 text-sky-400" />
                            Active Licenses
                        </div>
                        <div className="mt-2 text-3xl font-black">
                            {summary.activeLicenses}
                        </div>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Active KMJ_CODEBRIDGE KSLP entitlements
                        </p>
                    </div>
                    <div className="bg-card rounded-2xl border p-5">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold uppercase">
                            <Building2 className="h-4 w-4 text-violet-400" />
                            Organizations
                        </div>
                        <div className="mt-2 text-3xl font-black">
                            {summary.totalOrganizations}
                        </div>
                        <p className="text-muted-foreground mt-1 text-xs">
                            {summary.revokedDevices} revoked ·{' '}
                            {summary.expiredDevices} expired credentials
                        </p>
                    </div>
                    <div className="bg-card rounded-2xl border p-5">
                        <div className="text-muted-foreground flex items-center justify-between gap-2 text-xs font-semibold uppercase">
                            <span className="inline-flex items-center gap-2">
                                <Activity className="h-4 w-4 text-amber-400" />
                                Gateway Probe
                            </span>
                            <span
                                className={`rounded-full border px-2 py-0.5 text-xs font-semibold ${gatewayBadgeTone[gatewayHealth.status]}`}
                            >
                                {gatewayHealth.label}
                            </span>
                        </div>
                        <p className="text-muted-foreground mt-2 text-xs leading-relaxed">
                            {gatewayHealth.detail}
                        </p>
                    </div>
                </section>

                <section className="bg-card min-w-0 space-y-4 rounded-2xl border p-5 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <ShieldCheck className="h-5 w-5 text-red-400" />
                            <h2 className="text-lg font-bold">
                                Registered Fleet Credentials (
                                {filteredDevices.length})
                            </h2>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative flex items-center">
                                <Search className="text-muted-foreground pointer-events-none absolute left-3 h-4 w-4" />
                                <input
                                    type="search"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Filter device, org, plan, project..."
                                    aria-label="Filter fleet devices"
                                    className="bg-background rounded-lg border py-1.5 pr-3 pl-9 text-sm"
                                />
                            </label>
                            <select
                                aria-label="Filter by credential status"
                                value={statusFilter}
                                onChange={(e) =>
                                    setStatusFilter(
                                        e.target.value as
                                            | 'all'
                                            | FleetDevice['credentialStatus'],
                                    )
                                }
                                className="bg-background rounded-lg border px-3 py-1.5 text-sm"
                            >
                                <option value="all">All statuses</option>
                                <option value="active">Active</option>
                                <option value="revoked">Revoked</option>
                                <option value="expired">Expired</option>
                            </select>
                        </div>
                    </div>

                    {filteredDevices.length === 0 ? (
                        <p className="text-muted-foreground py-8 text-center text-sm">
                            No CodeBridge device credentials match the current
                            filter.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-muted-foreground border-b text-xs uppercase">
                                    <tr>
                                        <th className="p-3">Device</th>
                                        <th className="p-3">Organization</th>
                                        <th className="p-3">Plan</th>
                                        <th className="p-3">Platform</th>
                                        <th className="p-3">Credential</th>
                                        <th className="p-3">Heartbeat</th>
                                        <th className="p-3">Expires</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {filteredDevices.map((device) => (
                                        <tr
                                            key={`${device.tenantId}:${device.deviceId}`}
                                            className="border-b last:border-0"
                                        >
                                            <td className="p-3">
                                                <div className="font-semibold">
                                                    {device.deviceName}
                                                </div>
                                                <div className="text-muted-foreground font-mono text-xs">
                                                    {device.deviceId}
                                                </div>
                                                {device.projectName && (
                                                    <div className="text-muted-foreground mt-0.5 text-xs">
                                                        Project:{' '}
                                                        {device.projectName}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="p-3">
                                                <div className="font-medium">
                                                    {device.organizationName}
                                                </div>
                                                <div className="text-muted-foreground font-mono text-xs">
                                                    {device.tenantId}
                                                </div>
                                            </td>
                                            <td className="p-3">
                                                <span className="font-medium">
                                                    {device.plan ??
                                                        'unassigned'}
                                                </span>
                                            </td>
                                            <td className="p-3 text-xs">
                                                {device.platform
                                                    ? `${device.platform}${device.arch ? ` / ${device.arch}` : ''}`
                                                    : '—'}
                                            </td>
                                            <td className="p-3">
                                                <span
                                                    className={`inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold ${statusBadgeTone[device.credentialStatus]}`}
                                                >
                                                    {device.credentialStatus}
                                                </span>
                                            </td>
                                            <td className="text-muted-foreground p-3 text-xs">
                                                Not verified
                                            </td>
                                            <td className="text-muted-foreground p-3 font-mono text-xs">
                                                {device.expiresAt ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
