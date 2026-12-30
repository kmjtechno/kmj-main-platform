import { formatIstDate, formatIstStamp } from '@/lib/format-ist-date-time';
import { formatUserDateTime } from '@/lib/format-user-date-time';
import { Head, Link, router } from '@inertiajs/react';
import '../../../css/codebridge-premium.css';
import { useEffect, useRef, useState } from 'react';
import CodeBridgeControlCenterHub, {
    type CodeBridgeSection,
    type HostedPilotUsage,
    type HostedUsagePreview,
} from '@/components/codebridge/control-center-hub';
import DeviceControlCenter, {
    type CodeBridgeDevice,
    type PresenceSnapshot,
} from '@/components/codebridge/device-control-center';
import { codeBridgeDeviceQuotaDisplay } from '@/components/codebridge/device-policy-display';
import {
    codeBridgeAnchorFromHash,
    codeBridgeHashIsNavigable,
    codeBridgeSectionFromHash,
} from '@/components/codebridge/section-routing.mjs';
import {
    ArrowLeft,
    CheckCircle2,
    KeyRound,
    Laptop2,
    Link2,
    Search,
    Server,
    ShieldCheck,
    TerminalSquare,
    Wrench,
} from 'lucide-react';

type Organization = {
    id: string;
    name: string;
    role: string;
};

type Entitlement = {
    id: string;
    capability: string;
    status: string;
    starts_at: string;
};

type ConnectedClient = {
    client_id: string;
    client_name: string;
    sessions: number;
    scopes: string[];
    connected_at: string | null;
    last_active_at: string | null;
};

type RegisteredDevice = CodeBridgeDevice;

type Service = {
    endpoint: string;
    oauth_ready: boolean;
    plan: string | null;
    license_status: string;
    license_starts_at: string | null;
    license_expires_at: string | null;
    permissions: string[];
    device_limit: number | null;
    managed_devices: number;
    devices: RegisteredDevice[];
    presence_snapshot?: PresenceSnapshot | null;
    hosted_usage_preview?: HostedUsagePreview | null;
    hosted_pilot_usage?: HostedPilotUsage | null;
    pending_pairings: number;
    connected_clients: ConnectedClient[];
    access_token_ttl_seconds: number;
};

type Props = {
    organization: Organization;
    entitlement: Entitlement;
    service: Service;
    canManageOwnerPlan: boolean;
    canManageDevices: boolean;
};

const CHATGPT_DESKTOP_SETUP_URL = '/install-chatgpt-desktop.ps1';
const DESKTOP_INSTALL_DESCRIPTION =
    'Download the KMJ Desktop setup once. It adds the official KMJ marketplace; CodeBridge is installed by default and opens browser OAuth on first use.';
const CONNECTED_CLIENTS_DESCRIPTION =
    'Review authorized OAuth refresh grants. An authorization does not confirm a live IDE session; revoke unused clients at any time.';
const NO_CONNECTED_CLIENTS =
    'No unexpired CodeBridge OAuth refresh grants are registered for this account.';

// VS Code expects exactly one percent-encoded MCP server configuration in
// its registered URI handler; do not include tokens or the whole mcp.json.
function vscodeInstallUrl(endpoint: string, insiders = false): string {
    const scheme = insiders ? 'vscode-insiders' : 'vscode';
    const server = { name: 'kmj-codebridge', type: 'http', url: endpoint };
    return `${scheme}:mcp/install?${encodeURIComponent(JSON.stringify(server))}`;
}

export default function CodeBridgeService({
    organization,
    entitlement,
    service,
    canManageOwnerPlan,
    canManageDevices,
}: Props) {
    const [activeSection, setActiveSection] =
        useState<CodeBridgeSection>('overview');
    // A second hashchange can target the same visible section; a revision
    // forces the post-render anchor effect to run even without a tab change.
    const [hashNavigationRevision, setHashNavigationRevision] = useState(0);
    const pendingAnchor = useRef<{
        section: CodeBridgeSection;
        id: string;
    } | null>(null);

    // Other KMJ pages deep-link here (for example
    // /services/kmj-codebridge#codebridge-device-control). The hash is not
    // sent to the server, so apply it after mount to avoid a hydration
    // mismatch, then scroll once the target section has rendered.
    useEffect(() => {
        const apply = () => {
            if (!codeBridgeHashIsNavigable(window.location.hash)) return;
            const section = codeBridgeSectionFromHash(window.location.hash);
            const id = codeBridgeAnchorFromHash(window.location.hash);
            pendingAnchor.current = id === null ? null : { section, id };
            setActiveSection(section);
            setHashNavigationRevision((revision) => revision + 1);
        };
        apply();
        window.addEventListener('hashchange', apply);
        return () => window.removeEventListener('hashchange', apply);
    }, []);

    useEffect(() => {
        const pending = pendingAnchor.current;
        // The first effect pass still shows the overview; wait until the
        // section that owns the anchor is the one on screen.
        if (pending === null || pending.section !== activeSection) return;
        pendingAnchor.current = null;
        document.getElementById(pending.id)?.scrollIntoView({ block: 'start' });
    }, [activeSection, hashNavigationRevision]);
    const [clientSearch, setClientSearch] = useState('');
    const [showAllClients, setShowAllClients] = useState(false);
    const [copyStatus, setCopyStatus] = useState('');
    const [revokingClient, setRevokingClient] = useState<string | null>(null);

    const matchingClients = service.connected_clients.filter((client) =>
        [client.client_name, client.client_id, ...client.scopes]
            .join(' ')
            .toLocaleLowerCase()
            .includes(clientSearch.trim().toLocaleLowerCase()),
    );
    const visibleClients =
        clientSearch.trim() || showAllClients
            ? matchingClients
            : matchingClients.slice(0, 5);

    const coreEndpoint = service.endpoint.includes('?')
        ? `${service.endpoint}&profile=core`
        : `${service.endpoint}?profile=core`;

    const copyEndpoint = async () => {
        try {
            await navigator.clipboard.writeText(service.endpoint);
            setCopyStatus('MCP endpoint copied.');
        } catch {
            setCopyStatus('Copy unavailable. Select the endpoint above.');
        }
    };

    const copyCoreEndpoint = async () => {
        try {
            await navigator.clipboard.writeText(coreEndpoint);
            setCopyStatus('Fast Core (?profile=core) MCP endpoint copied.');
        } catch {
            setCopyStatus(
                'Copy unavailable. Select the ?profile=core endpoint above.',
            );
        }
    };

    const revokeClient = (clientId: string, clientName: string) => {
        if (
            revokingClient !== null ||
            !window.confirm(
                `Revoke future CodeBridge refresh access for "${clientName}"? Existing access tokens can work until expiry.`,
            )
        ) {
            return;
        }
        setRevokingClient(clientId);
        router.post(
            `/services/kmj-codebridge/oauth-clients/${encodeURIComponent(clientId)}/revoke`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setRevokingClient(null),
            },
        );
    };

    return (
        <>
            <Head title="KMJ CodeBridge" />

            <div className="kmj-codebridge-premium owner-admin-surface flex h-full min-w-0 flex-1 flex-col gap-6 overflow-x-hidden p-4 sm:p-6">
                <section className="border-sidebar-border/70 from-background via-background dark:border-sidebar-border overflow-hidden rounded-2xl border bg-gradient-to-br to-red-950/10 p-6 sm:p-8">
                    <Link
                        href="/dashboard"
                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-2 text-xs font-bold"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        Back to My Services
                    </Link>

                    <div className="mt-6 grid min-w-0 gap-6 2xl:grid-cols-[minmax(0,1fr)_minmax(420px,680px)] 2xl:items-start">
                        <div className="flex items-start gap-4">
                            <span className="grid h-14 w-14 shrink-0 place-items-center rounded-2xl border border-red-500/20 bg-red-500/10 text-red-500">
                                <img
                                    src="/assets/kmj-codebridge-icon.png"
                                    alt="Official KMJ CodeBridge icon"
                                    width={40}
                                    height={40}
                                    className="h-10 w-10 object-contain"
                                />
                            </span>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-3xl font-black tracking-tight">
                                        KMJ CodeBridge
                                    </h1>
                                    <span className="rounded-full border border-emerald-500/15 bg-emerald-500/5 px-2 py-1 text-xs font-black text-emerald-600 uppercase dark:text-emerald-400">
                                        Entitlement: {entitlement.status}
                                    </span>
                                </div>
                                <p className="text-muted-foreground mt-1 text-xs">
                                    {organization.name}
                                </p>
                                <p className="text-muted-foreground mt-4 max-w-2xl text-sm leading-6">
                                    Connect ChatGPT to authorized computers and
                                    VPS projects through a secure,
                                    project-scoped MCP bridge. CodeBridge
                                    exposes only approved files, Git operations
                                    and quality gates.
                                </p>
                            </div>
                        </div>

                        <nav
                            aria-label="CodeBridge quick actions"
                            className="grid min-w-0 gap-3"
                        >
                            <div className="grid gap-2 sm:grid-cols-2">
                                <button
                                    type="button"
                                    onClick={() => setActiveSection('devices')}
                                    className="focus-visible:ring-ring inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-red-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-red-500 focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Laptop2
                                        className="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Connect Windows PC
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setActiveSection('devices')}
                                    className="focus-visible:ring-ring inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border px-4 py-2 text-sm font-bold transition hover:border-red-500/40 hover:text-red-500 focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Laptop2
                                        className="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Manage devices
                                </button>
                            </div>
                            <div
                                aria-label="Workspaces and integrations"
                                className="flex flex-wrap gap-2"
                            >
                                <Link
                                    href="/services/kmj-codebridge/workspace"
                                    className="focus-visible:ring-ring inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition hover:border-red-500/40 hover:text-red-500 focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Laptop2
                                        className="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    AI Workspace
                                </Link>
                                <Link
                                    href="/services/kmj-codebridge/ai-providers"
                                    className="focus-visible:ring-ring inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition hover:border-red-500/40 hover:text-red-500 focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <KeyRound
                                        className="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    AI Providers
                                </Link>
                                {canManageOwnerPlan && (
                                    <Link
                                        href="/operator/modelfabric?tab=tokens"
                                        className="focus-visible:ring-ring inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition hover:border-red-500/40 hover:text-red-500 focus-visible:ring-2 focus-visible:outline-none"
                                    >
                                        <KeyRound
                                            className="h-4 w-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        AI API tokens
                                    </Link>
                                )}
                                <a
                                    href={vscodeInstallUrl(service.endpoint)}
                                    className="focus-visible:ring-ring inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition hover:border-red-500/40 hover:text-red-500 focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Laptop2
                                        className="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Open in VS Code / Copilot
                                </a>
                                <a
                                    href={CHATGPT_DESKTOP_SETUP_URL}
                                    download
                                    className="focus-visible:ring-ring inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition hover:border-red-500/40 hover:text-red-500 focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Link2
                                        className="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Set up ChatGPT Desktop
                                </a>
                                <a
                                    href="/connect"
                                    className="focus-visible:ring-ring inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-red-500/30 bg-red-500/5 px-3 py-2 text-xs font-bold text-red-600 transition hover:bg-red-500/10 focus-visible:ring-2 focus-visible:outline-none dark:text-red-400"
                                >
                                    <Link2
                                        className="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    1-Click Connect Portal
                                </a>
                                <Link
                                    href="/codebridge/pair"
                                    className="focus-visible:ring-ring inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition hover:border-red-500/40 hover:text-red-500 focus-visible:ring-2 focus-visible:outline-none"
                                >
                                    <Laptop2
                                        className="h-4 w-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    Approve pairing
                                </Link>
                            </div>
                        </nav>
                    </div>
                </section>

                <CodeBridgeControlCenterHub
                    organizationName={organization.name}
                    plan={service.plan}
                    licenseStatus={service.license_status}
                    licenseExpiresAt={service.license_expires_at}
                    managedDevices={service.managed_devices}
                    deviceLimit={service.device_limit}
                    pendingPairings={service.pending_pairings}
                    authorizedClientGrants={service.connected_clients.length}
                    oauthReady={service.oauth_ready}
                    presenceSnapshot={service.presence_snapshot}
                    hostedUsagePreview={service.hosted_usage_preview}
                    hostedPilotUsage={service.hosted_pilot_usage}
                    canManageOwnerPlan={canManageOwnerPlan}
                    activeSection={activeSection}
                    onSectionChange={setActiveSection}
                >
                    {activeSection === 'overview' && (
                        <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Metric
                                label="License"
                                value={service.license_status}
                                hint={
                                    service.plan
                                        ? titleCase(service.plan) + ' plan'
                                        : 'Setup required'
                                }
                            />
                            <Metric
                                label="OAuth"
                                value={
                                    service.oauth_ready
                                        ? 'Ready'
                                        : 'Unavailable'
                                }
                                hint="OAuth authorization configuration"
                            />
                            <Metric
                                label="Registered devices"
                                value={service.managed_devices}
                                hint={
                                    codeBridgeDeviceQuotaDisplay(
                                        service.plan,
                                        service.managed_devices,
                                        service.device_limit,
                                    ).registrationHint
                                }
                            />
                            <Metric
                                label="Valid until"
                                value={formatDate(service.license_expires_at)}
                                hint="Main Platform license authority"
                            />
                        </section>
                    )}

                    {activeSection === 'devices' && (
                        <section className="grid items-start gap-6 xl:grid-cols-[1.2fr_0.8fr]">
                            <div className="border-sidebar-border/70 bg-card dark:border-sidebar-border rounded-2xl border p-5 sm:p-6">
                                <div className="flex items-center gap-2">
                                    <Server className="h-5 w-5 text-red-500" />
                                    <h2 className="font-black">Connection</h2>
                                </div>
                                <p className="text-muted-foreground mt-1 text-xs">
                                    Use this endpoint when connecting KMJ
                                    CodeBridge as an MCP service. Missing AI
                                    credentials do not prevent core MCP access.
                                </p>

                                <div className="mt-5 rounded-xl border bg-black/5 p-4 dark:bg-white/[0.02]">
                                    <div className="text-muted-foreground text-xs font-bold tracking-wider uppercase">
                                        MCP endpoint
                                    </div>
                                    <code className="mt-2 block overflow-x-auto rounded-lg bg-black/5 px-3 py-2 text-xs dark:bg-white/[0.03]">
                                        {service.endpoint}
                                    </code>
                                    <div className="mt-3 inline-flex items-center gap-1.5 text-xs font-bold text-emerald-600 dark:text-emerald-400">
                                        <CheckCircle2 className="h-3.5 w-3.5" />
                                        Protected by OAuth 2.1 + PKCE
                                    </div>
                                </div>

                                <div className="mt-5 rounded-xl border p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <div className="flex items-center gap-2 text-xs font-black">
                                                <Laptop2 className="h-3.5 w-3.5" />
                                                Connect a Windows device
                                            </div>
                                            <p className="text-muted-foreground mt-2 text-xs leading-5">
                                                Run on the target PC. Choose an
                                                existing private enrollment or
                                                select a local project and
                                                approve a new pairing on KMJ.
                                                Git and Node.js 24 are required.
                                            </p>
                                        </div>
                                        <a
                                            href="/install-codebridge-windows-generic.cmd"
                                            download="KMJ-CodeBridge-Connect-Any-Windows.cmd"
                                            className="inline-flex h-10 shrink-0 items-center gap-2 rounded-xl border px-4 text-xs font-black"
                                        >
                                            <Laptop2 className="h-3.5 w-3.5" />
                                            Download Windows connector
                                        </a>
                                    </div>
                                </div>

                                <div className="mt-4 rounded-xl border p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-2 text-xs font-black">
                                                <TerminalSquare className="h-3.5 w-3.5 text-red-500" />
                                                Install on Linux / VPS
                                            </div>
                                            <p className="text-muted-foreground mt-1.5 text-xs leading-5">
                                                Download and inspect the pinned
                                                bootstrap first, then run the
                                                saved script in its folder.
                                                Pairing still requires browser
                                                approval; no agent token is
                                                entered manually.
                                            </p>
                                        </div>
                                        <a
                                            href="/install"
                                            download="KMJ-CodeBridge-VPS.sh"
                                            className="inline-flex h-9 shrink-0 items-center rounded-xl border border-red-500/30 px-3 text-xs font-bold text-red-500 hover:bg-red-500/10"
                                        >
                                            Download Linux / VPS bootstrap
                                        </a>
                                    </div>
                                    <code className="mt-3 block overflow-x-auto rounded-lg bg-black/5 px-3 py-2 text-xs dark:bg-white/[0.03]">
                                        sudo bash KMJ-CodeBridge-VPS.sh
                                    </code>
                                </div>

                                <details className="mt-4 rounded-xl border p-4">
                                    <summary className="flex cursor-pointer items-center justify-between gap-2 text-xs font-black">
                                        <span className="inline-flex items-center gap-2">
                                            <Laptop2 className="h-3.5 w-3.5 text-red-500" />
                                            More connectors: ChatGPT Desktop
                                            &amp; P520 Calibration Pro
                                        </span>
                                        <span className="text-muted-foreground text-xs font-medium">
                                            Expand
                                        </span>
                                    </summary>
                                    <div className="mt-4 space-y-4">
                                        <div className="rounded-xl border border-white/10 bg-white/[0.02] p-4">
                                            <div className="flex flex-wrap items-center justify-between gap-3">
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-center gap-2 text-xs font-black">
                                                        <Laptop2 className="h-3.5 w-3.5 text-red-500" />
                                                        ChatGPT Desktop
                                                    </div>
                                                    <p className="text-muted-foreground mt-1.5 text-xs leading-5">
                                                        {
                                                            DESKTOP_INSTALL_DESCRIPTION
                                                        }
                                                    </p>
                                                </div>
                                                <a
                                                    href={
                                                        CHATGPT_DESKTOP_SETUP_URL
                                                    }
                                                    download
                                                    className="inline-flex h-9 shrink-0 items-center justify-center gap-2 rounded-xl border border-red-500/35 bg-red-500/10 px-3.5 text-xs font-bold text-red-400 transition hover:bg-red-500/20"
                                                >
                                                    <Link2 className="h-3.5 w-3.5" />
                                                    Download setup
                                                </a>
                                            </div>
                                            <ol className="text-muted-foreground mt-3 space-y-2 text-xs leading-5">
                                                <li className="flex gap-2.5">
                                                    <StepNumber value="1" />
                                                    Download and run the KMJ
                                                    ChatGPT Desktop setup once.
                                                </li>
                                                <li className="flex gap-2.5">
                                                    <StepNumber value="2" />
                                                    Fully quit and reopen
                                                    ChatGPT Desktop. KMJ
                                                    CodeBridge is installed by
                                                    default.
                                                </li>
                                                <li className="flex gap-2.5">
                                                    <StepNumber value="3" />
                                                    Use CodeBridge. Its local
                                                    bridge opens KMJ browser
                                                    OAuth automatically on first
                                                    use.
                                                </li>
                                            </ol>
                                        </div>

                                        <div className="rounded-xl border border-white/10 bg-white/[0.02] p-4">
                                            <div className="flex flex-wrap items-center justify-between gap-3">
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-center gap-2 text-xs font-black">
                                                        <Laptop2 className="h-3.5 w-3.5 text-red-500" />
                                                        P520 Calibration Pro
                                                        workstation
                                                    </div>
                                                    <p className="text-muted-foreground mt-1.5 text-xs leading-5">
                                                        This connector is only
                                                        for the approved P520
                                                        Calibration Pro
                                                        enrollment, not other
                                                        projects. Download and
                                                        run it on that PC.
                                                        Already enrolled? Choose
                                                        YES to reuse its private
                                                        config. First
                                                        connection? Choose NO
                                                        and approve in your KMJ
                                                        account. Git and Node.js
                                                        24 are required; missing
                                                        prerequisites are
                                                        reported safely, never
                                                        installed without your
                                                        approval.
                                                    </p>
                                                </div>
                                                <a
                                                    href="/install-codebridge-windows.cmd"
                                                    download="KMJ-CodeBridge-Connect-Windows.cmd"
                                                    className="inline-flex h-9 shrink-0 items-center gap-2 rounded-xl border border-red-500/35 bg-red-500/10 px-3.5 text-xs font-bold text-red-400 transition hover:bg-red-500/20"
                                                >
                                                    <Laptop2 className="h-3.5 w-3.5" />
                                                    Download Calibration Pro
                                                    connector
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </details>
                            </div>

                            <div className="border-sidebar-border/70 bg-card dark:border-sidebar-border rounded-2xl border p-5 sm:p-6">
                                <div className="flex items-center gap-2">
                                    <ShieldCheck className="h-5 w-5 text-red-500" />
                                    <h2 className="font-black">
                                        Access & security
                                    </h2>
                                </div>

                                <div className="mt-5 space-y-3">
                                    <InfoRow
                                        label="Organization"
                                        value={organization.name}
                                    />
                                    <InfoRow
                                        label="Capability"
                                        value={entitlement.capability}
                                    />
                                    <InfoRow
                                        label="Plan"
                                        value={
                                            service.plan
                                                ? titleCase(service.plan)
                                                : '—'
                                        }
                                    />
                                    <InfoRow
                                        label="Started"
                                        value={formatDate(
                                            service.license_starts_at,
                                        )}
                                    />
                                    <InfoRow
                                        label="Pending pairings"
                                        value={String(service.pending_pairings)}
                                    />
                                </div>

                                <div className="mt-5 rounded-xl border p-4">
                                    <div className="text-xs font-black">
                                        Authorized permissions
                                    </div>
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        {service.permissions.length === 0 && (
                                            <span className="text-muted-foreground text-xs">
                                                No permissions reported. Ask an
                                                administrator to verify your
                                                grant.
                                            </span>
                                        )}
                                        {service.permissions.map(
                                            (permission) => (
                                                <span
                                                    key={permission}
                                                    className="rounded-lg border px-2.5 py-1 text-xs font-bold uppercase"
                                                >
                                                    {permission}
                                                </span>
                                            ),
                                        )}
                                    </div>
                                </div>

                                {canManageOwnerPlan &&
                                    service.plan !== 'owner' && (
                                        <Link
                                            href="/operator/codebridge/owner-plan"
                                            className="mt-5 inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl border border-red-500/30 px-4 text-xs font-bold text-red-500 transition hover:border-red-500"
                                        >
                                            <ShieldCheck className="h-3.5 w-3.5" />
                                            Manage internal Owner Plan
                                        </Link>
                                    )}

                                <div className="mt-5 flex flex-col gap-2.5">
                                    {canManageOwnerPlan && (
                                        <Link
                                            href="/operator/codebridge/fleet"
                                            className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl border px-4 text-xs font-bold transition hover:border-red-500/40 hover:text-red-500"
                                        >
                                            <Server className="h-3.5 w-3.5" />
                                            Global Fleet View
                                        </Link>
                                    )}
                                    <Link
                                        href="/settings/security"
                                        className="inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl border px-4 text-xs font-bold transition hover:border-red-500/40 hover:text-red-500"
                                    >
                                        <KeyRound className="h-3.5 w-3.5" />
                                        Account security
                                    </Link>
                                </div>
                            </div>
                        </section>
                    )}

                    {activeSection === 'devices' && (
                        <DeviceControlCenter
                            tenantId={organization.id}
                            plan={service.plan}
                            licenseStatus={service.license_status}
                            licenseExpiresAt={service.license_expires_at}
                            permissions={service.permissions}
                            devices={service.devices}
                            presenceSnapshot={service.presence_snapshot}
                            managedCount={service.managed_devices}
                            deviceLimit={service.device_limit}
                            canManage={canManageDevices}
                            endpoint={service.endpoint}
                        />
                    )}

                    {activeSection === 'devices' && (
                        <section className="border-sidebar-border/70 bg-card dark:border-sidebar-border rounded-2xl border p-5 sm:p-6">
                            <h2 className="font-black">
                                Connect your AI workspace
                            </h2>
                            <p className="text-muted-foreground mt-1 text-xs leading-5">
                                Connect the same authorized projects to ChatGPT,
                                Gemini, Claude, VS Code / GitHub Copilot, Cursor
                                or another OAuth-capable MCP client. Use the
                                Fast Core profile (?profile=core) for rapid tool
                                discovery, or open /connect for 1-click setup.
                            </p>
                            <div className="mt-4 flex flex-wrap gap-3">
                                <a
                                    href={vscodeInstallUrl(service.endpoint)}
                                    className="inline-flex h-10 items-center rounded-xl bg-red-600 px-4 text-xs font-bold text-white hover:bg-red-500"
                                >
                                    One-click VS Code / Copilot
                                </a>
                                <a
                                    href={vscodeInstallUrl(
                                        service.endpoint,
                                        true,
                                    )}
                                    className="inline-flex h-10 items-center rounded-xl border px-4 text-xs font-bold"
                                >
                                    VS Code Insiders
                                </a>

                                <a
                                    href={CHATGPT_DESKTOP_SETUP_URL}
                                    download
                                    className="inline-flex h-10 items-center rounded-xl border px-4 text-xs font-bold"
                                >
                                    Install ChatGPT Desktop
                                </a>
                                <a
                                    href="/connect"
                                    className="inline-flex h-10 items-center rounded-xl border border-red-500/40 px-4 text-xs font-bold text-red-600 hover:bg-red-500/5 dark:text-red-400"
                                >
                                    Open /connect Portal
                                </a>
                                <button
                                    type="button"
                                    onClick={() => {
                                        void copyCoreEndpoint();
                                    }}
                                    className="inline-flex h-10 items-center rounded-xl border px-4 text-xs font-bold"
                                >
                                    1-Click Copy (?profile=core)
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        void copyEndpoint();
                                    }}
                                    className="inline-flex h-10 items-center rounded-xl border px-4 text-xs font-bold"
                                >
                                    Copy MCP endpoint for other IDEs
                                </button>
                            </div>
                            {copyStatus && (
                                <p
                                    role="status"
                                    className="text-muted-foreground mt-2 text-xs"
                                >
                                    {copyStatus}
                                </p>
                            )}
                            <div className="mt-5 grid gap-3 lg:grid-cols-2">
                                <div className="rounded-xl border p-4">
                                    <h3 className="text-xs font-black">
                                        Gemini &amp; Fast Core Profile
                                        (?profile=core)
                                    </h3>
                                    <p className="text-muted-foreground mt-2 text-xs leading-5">
                                        Add KMJ CodeBridge in Gemini, Gemini
                                        CLI, ChatGPT or Cursor using the Fast
                                        Core Streamable HTTP MCP URL for faster
                                        tool loading, or open /connect for
                                        guided 1-click setup.
                                    </p>
                                    <code className="mt-3 block rounded-lg border px-3 py-2 text-xs break-all">
                                        {coreEndpoint}
                                    </code>
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                void copyCoreEndpoint();
                                            }}
                                            className="min-h-10 rounded-lg bg-red-600 px-3 py-2 text-xs font-bold text-white hover:bg-red-500"
                                        >
                                            Copy Gemini / Core URL
                                        </button>
                                        <a
                                            href="/connect"
                                            className="inline-flex min-h-10 items-center rounded-lg border px-3 py-2 text-xs font-bold"
                                        >
                                            Open /connect
                                        </a>
                                    </div>
                                </div>
                                <div className="rounded-xl border p-4">
                                    <h3 className="text-xs font-black">
                                        Claude Desktop / Claude web
                                    </h3>
                                    <p className="text-muted-foreground mt-2 text-xs leading-5">
                                        Open Claude Settings, then Connectors
                                        and Add custom connector. Use this
                                        hosted Streamable HTTP MCP URL and
                                        complete KMJ browser OAuth. Do not paste
                                        device tokens.
                                    </p>
                                    <code className="mt-3 block rounded-lg border px-3 py-2 text-xs break-all">
                                        {service.endpoint}
                                    </code>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            void copyEndpoint();
                                        }}
                                        className="mt-3 min-h-10 rounded-lg border px-3 py-2 text-xs font-bold"
                                    >
                                        Copy Claude MCP URL
                                    </button>
                                    <p className="text-muted-foreground mt-2 text-xs leading-5">
                                        For third-party inference Gateway mode
                                        in Claude Desktop, use Inference
                                        configuration, Connectors, Managed MCP
                                        servers, Add server, Streamable HTTP and
                                        OAuth auto-registration instead.
                                    </p>
                                </div>
                                <div className="rounded-xl border p-4">
                                    <h3 className="text-xs font-black">
                                        Multiple AI chats / automatic updates
                                    </h3>
                                    <p className="text-muted-foreground mt-2 text-xs leading-5">
                                        Multiple ChatGPT, Claude and IDE
                                        sessions can use the same authorized
                                        gateway. New CodeBridge work lanes
                                        protect reserved files from overlapping
                                        CodeBridge edits after the compatible
                                        gateway and device agent are deployed.
                                        Actual execution concurrency remains
                                        plan and hardware limited.
                                    </p>
                                    <p className="text-muted-foreground mt-3 text-xs leading-5">
                                        Verified hosted MCP updates are served
                                        centrally. Your AI desktop app may need
                                        to reconnect to refresh tools;
                                        third-party app binaries and marketplace
                                        icons cannot be silently updated by
                                        CodeBridge.
                                    </p>
                                </div>
                            </div>
                            <p className="text-muted-foreground mt-3 text-xs">
                                VS Code opens a confirmation dialog before
                                adding the MCP server. Complete KMJ browser
                                OAuth when prompted. If your system does not
                                handle VS Code install links, use the Windows
                                fallback or copy the MCP endpoint. No GitHub
                                login is required for device authorization.
                            </p>
                        </section>
                    )}

                    {activeSection === 'settings' && (
                        <section
                            id="codebridge-clients"
                            className="border-sidebar-border/70 bg-card dark:border-sidebar-border rounded-2xl border p-5 sm:p-6"
                        >
                            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                <div>
                                    <h2 className="font-black">
                                        Authorized AI clients
                                    </h2>
                                    <p className="text-muted-foreground mt-1 text-xs leading-5">
                                        {CONNECTED_CLIENTS_DESCRIPTION}
                                    </p>
                                </div>
                                <span className="rounded-full border px-3 py-1 text-xs font-bold">
                                    {service.connected_clients.length}{' '}
                                    authorized
                                </span>
                            </div>

                            {service.connected_clients.length > 0 && (
                                <label className="relative mt-4 block">
                                    <span className="sr-only">
                                        Search authorized AI clients
                                    </span>
                                    <Search className="text-muted-foreground pointer-events-none absolute top-3 left-3 h-4 w-4" />
                                    <input
                                        type="search"
                                        value={clientSearch}
                                        onChange={(event) =>
                                            setClientSearch(event.target.value)
                                        }
                                        placeholder="Search client name or scope"
                                        className="bg-background min-h-10 w-full rounded-xl border pr-4 pl-10 text-sm outline-none focus-visible:ring-2 focus-visible:ring-red-500"
                                    />
                                </label>
                            )}

                            {service.connected_clients.length === 0 ? (
                                <div className="text-muted-foreground mt-5 rounded-xl border border-dashed p-5 text-xs">
                                    {NO_CONNECTED_CLIENTS}
                                </div>
                            ) : (
                                <div className="mt-5 grid gap-3">
                                    {visibleClients.map((client) => (
                                        <div
                                            key={client.client_id}
                                            className="flex flex-col justify-between gap-4 rounded-xl border p-4 lg:flex-row lg:items-center"
                                        >
                                            <div className="min-w-0">
                                                <div className="text-sm font-black">
                                                    {client.client_name}
                                                </div>
                                                <div className="text-muted-foreground mt-1 text-xs">
                                                    {clientSummary(client)}
                                                </div>
                                                <div className="text-muted-foreground mt-1 font-mono text-xs">
                                                    Client ID · …
                                                    {client.client_id.slice(
                                                        -10,
                                                    )}
                                                </div>
                                                <div className="mt-2 flex flex-wrap gap-2">
                                                    {client.scopes.map(
                                                        (scope) => (
                                                            <span
                                                                key={scope}
                                                                className="rounded-lg border px-2 py-1 text-xs font-bold"
                                                            >
                                                                {scope}
                                                            </span>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                aria-label={`Revoke ${client.client_name}, client ending ${client.client_id.slice(-10)}`}
                                                onClick={() =>
                                                    revokeClient(
                                                        client.client_id,
                                                        client.client_name,
                                                    )
                                                }
                                                disabled={
                                                    revokingClient !== null
                                                }
                                                className="inline-flex min-h-10 shrink-0 items-center justify-center rounded-xl border border-red-500/30 px-3 text-xs font-black text-red-500 transition hover:bg-red-500/10 disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                {revokingClient ===
                                                client.client_id
                                                    ? 'Revoking...'
                                                    : 'Revoke access'}
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            )}

                            {service.connected_clients.length > 0 &&
                                matchingClients.length === 0 && (
                                    <p className="text-muted-foreground mt-3 text-xs">
                                        No authorized AI client matches your
                                        search.
                                    </p>
                                )}
                            {!clientSearch.trim() &&
                                matchingClients.length > 5 && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setShowAllClients(
                                                (current) => !current,
                                            )
                                        }
                                        className="mt-3 min-h-10 rounded-xl border px-4 text-xs font-bold hover:border-red-500/40"
                                    >
                                        {showAllClients
                                            ? 'Show fewer clients'
                                            : `Show all ${matchingClients.length} clients`}
                                    </button>
                                )}
                            <p className="text-muted-foreground mt-4 text-xs leading-4">
                                Revoking stops future OAuth refresh grants.
                                Existing access tokens may remain valid for up
                                to{' '}
                                {Math.max(
                                    1,
                                    Math.ceil(
                                        service.access_token_ttl_seconds / 60,
                                    ),
                                )}{' '}
                                minutes.
                            </p>
                        </section>
                    )}

                    {activeSection === 'overview' && (
                        <section className="border-sidebar-border/70 bg-card dark:border-sidebar-border rounded-2xl border p-5 sm:p-6">
                            <div>
                                <h2 className="font-black">
                                    What CodeBridge can do
                                </h2>
                                <p className="text-muted-foreground mt-1 text-xs">
                                    Capabilities remain scoped to authorized
                                    projects and administrator-approved
                                    operations.
                                </p>
                            </div>

                            <div className="mt-5 grid gap-3 md:grid-cols-3">
                                <Capability
                                    icon={Laptop2}
                                    title="Inspect authorized projects"
                                    text="Read project structure, files, Git status, diffs and recent history."
                                />
                                <Capability
                                    icon={Wrench}
                                    title="Guarded code changes"
                                    text="Edit files using hash preconditions so stale writes are rejected."
                                />
                                <Capability
                                    icon={TerminalSquare}
                                    title="Verified quality gates"
                                    text="Run configured checks without exposing unrestricted shell access."
                                />
                            </div>
                        </section>
                    )}
                </CodeBridgeControlCenterHub>
            </div>
        </>
    );
}

function Metric({
    label,
    value,
    hint,
}: {
    label: string;
    value: string | number;
    hint: string;
}) {
    return (
        <div className="bg-card rounded-2xl border p-4">
            <div className="text-muted-foreground text-xs font-bold tracking-wider uppercase">
                {label}
            </div>
            <div className="mt-1 text-lg font-black">{value}</div>
            <div className="text-muted-foreground mt-1 text-xs">{hint}</div>
        </div>
    );
}

function InfoRow({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-start justify-between gap-4 rounded-xl border px-3 py-2.5">
            <span className="text-muted-foreground text-xs">{label}</span>
            <span className="max-w-[65%] text-right text-xs font-bold">
                {value}
            </span>
        </div>
    );
}

function Capability({
    icon: Icon,
    title,
    text,
}: {
    icon: typeof Laptop2;
    title: string;
    text: string;
}) {
    return (
        <div className="rounded-xl border p-4">
            <Icon className="h-4 w-4 text-red-500" />
            <div className="mt-3 text-xs font-black">{title}</div>
            <p className="text-muted-foreground mt-1 text-xs leading-5">
                {text}
            </p>
        </div>
    );
}

function StepNumber({ value }: { value: string }) {
    return (
        <span className="bg-muted text-foreground grid h-6 w-6 shrink-0 place-items-center rounded-lg text-xs font-black">
            {value}
        </span>
    );
}

function titleCase(value: string): string {
    return value
        .split(/[-_]/)
        .filter(Boolean)
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

function clientSummary(client: ConnectedClient): string {
    const sessions =
        client.sessions === 1
            ? '1 authorized refresh session'
            : `${client.sessions} authorized refresh sessions`;

    return `${sessions} · Last token activity ${formatDateTime(client.last_active_at)}`;
}

function formatDateTime(value?: string | null): string {
    if (!value) return '—';
    return formatUserDateTime(value, {
        fallback: formatIstStamp(value, value),
        includeSeconds: true,
    });
}

function formatDate(value?: string | null): string {
    if (!value) return '—';
    return formatUserDateTime(value, {
        fallback: formatIstDate(value, value),
    });
}
