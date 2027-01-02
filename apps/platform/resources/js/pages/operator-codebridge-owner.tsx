import CommercialReadinessPanel, {
    type CommercialReadinessSnapshot,
} from '@/components/codebridge/commercial-readiness-panel';
import { type CodeBridgeDevice } from '@/components/codebridge/device-control-center';
import OperatorModuleNavigation from '@/components/operator-module-navigation';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ShieldCheck, Server, LockKeyhole } from 'lucide-react';

type License = {
    id: string;
    customer_id: string;
    plan: string;
    status: string;
    expires_at: string;
    revoked_at: string | null;
};

type ManagedOrganization = {
    id: string;
    name: string;
    plan: string | null;
    deviceLimit: number | null;
    managedCount: number;
    canManage: boolean;
    devices: CodeBridgeDevice[];
};

type OwnerCapability = {
    id: string;
    priority: 'P0' | 'P1';
    label: string;
    acceptance: string;
    gate: string;
};

type Props = {
    organizations: ManagedOrganization[];
    endpoint: string;
    licenses: License[];
    limits: { devices: number; concurrent_jobs: number };
    ownerCapabilityRequirements: {
        requiredConcurrentJobs: number;
        signedConcurrentJobsCeiling: number;
        capabilities: OwnerCapability[];
    };
    commercialReadiness?: CommercialReadinessSnapshot;
    errors?: Record<string, string>;
};

const CONFIRM = 'UPGRADE_CODEBRIDGE_OWNER';

export default function OperatorCodeBridgeOwner({
    licenses,
    limits,
    organizations,
    ownerCapabilityRequirements,
    commercialReadiness,
}: Props) {
    const [confirmation, setConfirmation] = useState('');
    const [processing, setProcessing] = useState<string | null>(null);
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;

    const upgrade = (license: License) => {
        if (confirmation !== CONFIRM || processing !== null) return;
        setProcessing(license.id);
        router.post(
            '/operator/codebridge/licenses/owner-tier',
            {
                license_id: license.id,
                tenant_id: license.customer_id,
                confirm: confirmation,
            },
            {
                preserveScroll: true,
                onFinish: () => setProcessing(null),
                onSuccess: () => setConfirmation(''),
            },
        );
    };

    return (
        <>
            <Head title="KMJ CodeBridge Control Center" />
            <div className="owner-admin-page kmj-admin-shell flex min-w-0 flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <OperatorModuleNavigation active="codebridge" />
                <section className="owner-admin-hero kmj-admin-hero rounded-[1.65rem] p-6 sm:p-8">
                    <h1 className="text-3xl font-black tracking-tight sm:text-4xl">
                        CodeBridge Control Center
                    </h1>
                    <p className="text-muted-foreground mt-2 text-sm">
                        Read-only owner view of every organization you manage,
                        plus Owner Plan settings. Connecting a computer,
                        approving a pairing code, disconnecting devices,
                        assigning projects, AI providers and client setup live
                        in one place — the main CodeBridge Control Center.
                    </p>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <Link
                            href="/services/kmj-codebridge"
                            className="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white"
                        >
                            Open CodeBridge setup &amp; pairing
                        </Link>
                        <Link
                            href="/operator/codebridge/fleet"
                            className="rounded-lg border px-4 py-2 text-sm font-medium"
                        >
                            Global Fleet View
                        </Link>
                        <button
                            type="button"
                            onClick={() =>
                                router.reload({ only: ['organizations'] })
                            }
                            className="rounded-lg border px-4 py-2 text-sm"
                        >
                            Refresh devices
                        </button>
                    </div>
                </section>
                {commercialReadiness && (
                    <CommercialReadinessPanel snapshot={commercialReadiness} />
                )}
                {organizations.length === 0 && (
                    <section className="bg-card rounded-2xl border p-5 sm:p-6">
                        <h2 className="font-bold">
                            No managed organization yet
                        </h2>
                        <p className="text-muted-foreground mt-2 text-sm">
                            This account has no organization it can manage.
                            Device controls appear here after an authorized
                            organization and CodeBridge license are associated
                            with the account. Pairing does not create a license
                            automatically.
                        </p>
                    </section>
                )}
                {organizations.map((organization) => (
                    <section
                        key={organization.id}
                        className="bg-card min-w-0 space-y-3 rounded-2xl border p-5 sm:p-6"
                        aria-label={`${organization.name} device summary`}
                    >
                        <h2 className="text-lg font-bold">
                            {organization.name}
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Read-only summary:{' '}
                            {organization.plan ?? 'no active plan'},{' '}
                            {organization.managedCount} registered
                            {organization.deviceLimit === null
                                ? ' device(s)'
                                : ` of ${organization.deviceLimit} device(s)`}
                            . Registration does not prove a live gateway
                            connection.
                        </p>
                        {!organization.canManage && (
                            <p role="status" className="text-sm text-amber-300">
                                An active CodeBridge license is required to
                                manage devices in this organization.
                            </p>
                        )}
                        {organization.devices.length > 0 && (
                            <ul className="divide-y rounded-lg border text-sm">
                                {organization.devices.map((device) => (
                                    <li
                                        key={device.id}
                                        className="flex flex-wrap justify-between gap-2 p-3"
                                    >
                                        <span className="font-semibold">
                                            {device.name}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {device.projects.length} project(s)
                                            · connection not verified
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                ))}
                {organizations.length > 0 && (
                    <p className="text-muted-foreground text-sm">
                        Pairing, device disconnect and project assignment are
                        available only in the{' '}
                        <Link
                            href="/services/kmj-codebridge#codebridge-device-control"
                            className="font-semibold underline"
                        >
                            CodeBridge Control Center
                        </Link>
                        .
                    </p>
                )}
                <details className="bg-card rounded-xl border p-4">
                    <summary className="cursor-pointer font-bold">
                        Owner license settings
                    </summary>
                    <div className="mt-4 space-y-4">
                        <section className="kmj-admin-hero rounded-[1.65rem] p-6 sm:p-8">
                            <div className="flex items-center gap-3">
                                <ShieldCheck className="h-8 w-8 text-red-500" />
                                <div>
                                    <h2 className="text-2xl font-bold">
                                        KMJ CodeBridge — Internal Owner Plan
                                    </h2>
                                    <p className="text-muted-foreground mt-1 text-sm">
                                        Verified KMJ Platform Owner only. This
                                        is an internal, non-billable license
                                        tier — not a public customer
                                        subscription or a payment.
                                    </p>
                                </div>
                            </div>
                            <div className="mt-5 flex flex-wrap gap-3 text-sm">
                                <span className="rounded-lg border px-3 py-2">
                                    <Server className="mr-2 inline h-4 w-4" />
                                    Owner commercial device quota: unlimited
                                </span>
                                <span className="rounded-lg border px-3 py-2">
                                    Unlimited commercial job quota with signed
                                    Owner entitlement
                                </span>
                                <span className="rounded-lg border px-3 py-2">
                                    Read, write and approved execution
                                </span>
                            </div>
                            <p className="text-muted-foreground mt-4 text-sm">
                                Commercial quota is uncapped for the verified
                                internal Owner entitlement only. The legacy
                                signed-token compatibility limit remains{' '}
                                {limits.concurrent_jobs} jobs; newer agents
                                honor an independently verified Owner unlimited
                                claim and schedule work according to CPU, RAM,
                                disk and approved project permissions. An active
                                dashboard plan does not prove the device has
                                renewed its signed Owner lease. Audit records,
                                revocation and existing license expiry remain
                                enforced. No unrestricted shell or automatic
                                payment is enabled.
                            </p>
                        </section>

                        <section
                            className="bg-card rounded-2xl border p-6"
                            aria-label="CodeBridge Owner Plan capability requirements"
                        >
                            <h2 className="text-lg font-bold">
                                Owner Plan engineering capabilities
                            </h2>
                            <p className="text-muted-foreground mt-2 text-sm">
                                These are the 12 required owner-only
                                capabilities, not a claim that they are running
                                on a device. Acceptance requires at least{' '}
                                {
                                    ownerCapabilityRequirements.requiredConcurrentJobs
                                }{' '}
                                independent jobs. The legacy signed token
                                ceiling is{' '}
                                {
                                    ownerCapabilityRequirements.signedConcurrentJobsCeiling
                                }
                                ; actual capacity is limited by the current
                                verified device lease and resource admission. No
                                feature below grants a privileged command, AI
                                billing, camera capture or desktop access.
                            </p>
                            {(['P0', 'P1'] as const).map((priority) => (
                                <div key={priority} className="mt-5">
                                    <h3 className="text-sm font-semibold">
                                        {priority} requirements
                                    </h3>
                                    <ul className="mt-2 divide-y rounded-xl border">
                                        {ownerCapabilityRequirements.capabilities
                                            .filter(
                                                (feature) =>
                                                    feature.priority ===
                                                    priority,
                                            )
                                            .map((feature) => (
                                                <li
                                                    key={feature.id}
                                                    className="p-3 text-sm"
                                                >
                                                    <p className="font-semibold">
                                                        {feature.label}
                                                    </p>
                                                    <p className="text-muted-foreground mt-1">
                                                        Pass:{' '}
                                                        {feature.acceptance}
                                                    </p>
                                                    <p className="text-muted-foreground mt-1 text-xs">
                                                        Required proof:{' '}
                                                        {feature.gate}
                                                    </p>
                                                    <p className="mt-1 text-xs font-medium">
                                                        Device activation: Not
                                                        verified
                                                    </p>
                                                </li>
                                            ))}
                                    </ul>
                                </div>
                            ))}
                            <p className="text-muted-foreground mt-3 text-xs">
                                Zero additional cost and no CI, license,
                                signing, consent or security bypass. Calibration
                                Studio jobs and owner files remain untouched by
                                this requirements view.
                            </p>
                        </section>

                        <section className="bg-card rounded-2xl border p-6">
                            <div className="flex items-center gap-2">
                                <LockKeyhole className="h-5 w-5 text-red-500" />
                                <h2 className="font-bold">
                                    Explicit owner confirmation
                                </h2>
                            </div>
                            <p className="text-muted-foreground mt-2 text-sm">
                                Your account must have verified platform-owner
                                access, a registered passkey and recent password
                                confirmation. Enter the phrase below to upgrade
                                one of your own organization&apos;s active
                                CodeBridge licenses.
                            </p>
                            <label
                                htmlFor="owner-confirmation"
                                className="mt-4 block text-sm font-medium"
                            >
                                Type {CONFIRM}
                            </label>
                            <input
                                id="owner-confirmation"
                                autoComplete="off"
                                spellCheck={false}
                                value={confirmation}
                                onChange={(e) =>
                                    setConfirmation(e.target.value)
                                }
                                className="bg-background mt-2 w-full max-w-lg rounded-lg border p-3 font-mono text-sm"
                            />
                            {errors?.license_id && (
                                <p
                                    role="alert"
                                    className="mt-2 text-sm text-red-500"
                                >
                                    {errors.license_id}
                                </p>
                            )}
                        </section>

                        <section className="bg-card rounded-2xl border p-6">
                            <h2 className="font-bold">
                                Your authorized CodeBridge licenses
                            </h2>
                            {licenses.length === 0 ? (
                                <p className="text-muted-foreground mt-3 text-sm">
                                    No CodeBridge license is associated with an
                                    organization owned by this account. Nothing
                                    has been changed.
                                </p>
                            ) : (
                                <div className="mt-4 space-y-3">
                                    {licenses.map((license) => {
                                        const eligible =
                                            license.status === 'active' &&
                                            license.revoked_at === null &&
                                            new Date(
                                                license.expires_at,
                                            ).getTime() > Date.now() &&
                                            license.plan !== 'owner';
                                        return (
                                            <div
                                                key={license.id}
                                                className="flex flex-wrap items-center justify-between gap-4 rounded-xl border p-4"
                                            >
                                                <div className="min-w-0">
                                                    <div className="font-mono text-xs break-all">
                                                        {license.id}
                                                    </div>
                                                    <p className="text-muted-foreground mt-1 text-xs break-all">
                                                        Organization:{' '}
                                                        {license.customer_id}
                                                    </p>
                                                    <p className="mt-1 text-sm">
                                                        Plan:{' '}
                                                        <b>{license.plan}</b> ·
                                                        Status: {license.status}{' '}
                                                        · Expires:{' '}
                                                        {license.expires_at}
                                                    </p>
                                                </div>
                                                {license.plan === 'owner' ? (
                                                    <span className="text-sm font-semibold">
                                                        {license.status ===
                                                            'active' &&
                                                        license.revoked_at ===
                                                            null &&
                                                        new Date(
                                                            license.expires_at,
                                                        ).getTime() > Date.now()
                                                            ? 'Owner Plan Active'
                                                            : 'Owner Plan Inactive'}
                                                    </span>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        disabled={
                                                            !eligible ||
                                                            confirmation !==
                                                                CONFIRM ||
                                                            processing !== null
                                                        }
                                                        onClick={() =>
                                                            upgrade(license)
                                                        }
                                                        className="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-40"
                                                    >
                                                        {processing ===
                                                        license.id
                                                            ? 'Activating…'
                                                            : 'Activate Owner Plan'}
                                                    </button>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </section>
                    </div>
                </details>
            </div>
        </>
    );
}
