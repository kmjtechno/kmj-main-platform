import { Head, Link, router } from '@inertiajs/react';
import { Boxes, Cpu, KeyRound, Search, ShieldCheck } from 'lucide-react';
import { useState } from 'react';

type FleetDevice = {
    device_id?: string;
    label?: string | null;
    status?: string;
};

type FleetOrg = {
    id: string;
    name: string;
    plan: string | null;
    license_expires_at: string | null;
    active_devices: number;
    pending_pairings: number;
    devices: FleetDevice[];
};

type Props = {
    summary: {
        total_organizations: number;
        active_devices: number;
        pending_pairings: number;
        active_licenses: number;
    };
    organizations: FleetOrg[];
    filters: { q: string };
    endpoint: string;
    gatewayHealth?: {
        status: string;
        label: string;
        detail: string;
        observed_at: string | null;
    } | null;
};

export default function OperatorCodeBridgeFleet({
    summary,
    organizations,
    filters,
    endpoint,
    gatewayHealth,
}: Props) {
    const [q, setQ] = useState(filters.q ?? '');

    const applySearch = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/operator/codebridge/fleet',
            q.trim() ? { q: q.trim() } : {},
            { preserveState: true, replace: true },
        );
    };

    return (
        <>
            <Head title="KMJ CodeBridge Global Fleet · Super Admin" />
            <div className="owner-admin-page kmj-admin-shell flex min-w-0 flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <section className="owner-admin-hero kmj-admin-hero rounded-[1.65rem] p-6 sm:p-8">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p className="text-xs font-extrabold tracking-[0.14em] text-red-500 uppercase">
                                KMJ CodeBridge · Global Fleet
                            </p>
                            <h1 className="mt-1 text-2xl font-black tracking-tight sm:text-3xl">
                                Cross-Tenant CodeBridge Fleet
                            </h1>
                            <p className="text-muted-foreground mt-2 text-sm">
                                Read-only global visibility across
                                organizations, active device credentials,
                                pending pairings, and live gateway status.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Link
                                href="/operator/codebridge/owner-plan"
                                className="rounded-lg border px-4 py-2 text-sm font-semibold hover:border-red-500/40"
                            >
                                Owner Plan Controls
                            </Link>
                            <Link
                                href="/super-admin"
                                className="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white"
                            >
                                Command Center
                            </Link>
                        </div>
                    </div>
                </section>

                <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="bg-card rounded-2xl border p-4">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold">
                            <Boxes className="h-4 w-4 text-red-500" />
                            Organizations
                        </div>
                        <p className="mt-2 text-2xl font-black">
                            {summary.total_organizations}
                        </p>
                    </div>
                    <div className="bg-card rounded-2xl border p-4">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold">
                            <Cpu className="h-4 w-4 text-emerald-500" />
                            Active Devices
                        </div>
                        <p className="mt-2 text-2xl font-black">
                            {summary.active_devices}
                        </p>
                    </div>
                    <div className="bg-card rounded-2xl border p-4">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold">
                            <KeyRound className="h-4 w-4 text-amber-500" />
                            Approved Pending Pairings
                        </div>
                        <p className="mt-2 text-2xl font-black">
                            {summary.pending_pairings}
                        </p>
                    </div>
                    <div className="bg-card rounded-2xl border p-4">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold">
                            <ShieldCheck className="h-4 w-4 text-sky-500" />
                            Active CodeBridge Licenses
                        </div>
                        <p className="mt-2 text-2xl font-black">
                            {summary.active_licenses}
                        </p>
                    </div>
                </section>

                <section className="bg-card rounded-2xl border p-5">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h2 className="text-base font-bold">
                                Gateway &amp; Tenant Directory
                            </h2>
                            <p className="text-muted-foreground mt-1 text-xs">
                                MCP Endpoint:{' '}
                                <code className="font-mono">{endpoint}</code>
                                {gatewayHealth
                                    ? ` · ${gatewayHealth.label} (${gatewayHealth.detail})`
                                    : ''}
                            </p>
                        </div>
                        <form
                            onSubmit={applySearch}
                            className="flex items-center gap-2"
                        >
                            <label className="relative">
                                <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2" />
                                <input
                                    type="search"
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Filter organization..."
                                    aria-label="Filter organization"
                                    className="bg-background h-9 rounded-lg border pr-3 pl-9 text-xs"
                                />
                            </label>
                            <button
                                type="submit"
                                className="rounded-lg border px-3 py-2 text-xs font-semibold"
                            >
                                Filter
                            </button>
                        </form>
                    </div>

                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full min-w-[760px] text-left text-xs">
                            <thead className="text-muted-foreground border-b">
                                <tr>
                                    <th className="p-3">Organization</th>
                                    <th className="p-3">Plan</th>
                                    <th className="p-3">Active Devices</th>
                                    <th className="p-3">Pending Pairings</th>
                                    <th className="p-3">License Expiry</th>
                                </tr>
                            </thead>
                            <tbody>
                                {organizations.map((org) => (
                                    <tr
                                        key={org.id}
                                        className="border-b last:border-0"
                                    >
                                        <td className="p-3">
                                            <div className="font-semibold">
                                                {org.name}
                                            </div>
                                            <div className="text-muted-foreground font-mono text-[11px]">
                                                {org.id}
                                            </div>
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {org.plan ?? 'None'}
                                        </td>
                                        <td className="p-3">
                                            {org.active_devices}
                                        </td>
                                        <td className="p-3">
                                            {org.pending_pairings}
                                        </td>
                                        <td className="p-3">
                                            {org.license_expires_at ?? '—'}
                                        </td>
                                    </tr>
                                ))}
                                {organizations.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="text-muted-foreground p-6 text-center"
                                        >
                                            No matching organizations found.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </>
    );
}
