import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Laptop2, ShieldAlert } from 'lucide-react';
import { type FormEvent, useState } from 'react';

type PairingOrg = {
    id: string;
    name: string;
};

type PairingPreview = {
    code: string;
    device_id: string;
    device_name: string;
    platform: string;
    arch: string;
    project_id: string;
    project_name: string;
    permissions: string[];
    expires_at: string;
    organizations: PairingOrg[];
};

type Props = {
    pairing: PairingPreview | null;
    code: string;
    status?: string | null;
    pairingProblem?: string | null;
    errors?: Record<string, string>;
};

export default function CodeBridgePair({
    pairing,
    code,
    status,
    pairingProblem,
    errors = {},
}: Props) {
    const [lookupCode, setLookupCode] = useState(code);
    const approveForm = useForm({
        code: pairing?.code ?? code,
        tenant_id: pairing?.organizations?.[0]?.id ?? '',
    });

    const firstError = Object.values(errors)[0] ?? null;

    const handleLookup = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/codebridge/pair',
            { code: lookupCode.trim() },
            { preserveScroll: true },
        );
    };

    const handleApprove = (e: FormEvent) => {
        e.preventDefault();
        approveForm.post('/codebridge/pair', { preserveScroll: true });
    };

    return (
        <>
            <Head title="Approve KMJ CodeBridge device" />
            <main className="mx-auto my-10 max-w-2xl px-4 sm:px-6">
                <div className="bg-card rounded-2xl border p-6 shadow-sm sm:p-8">
                    <Link
                        href="/services/kmj-codebridge"
                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-2 text-xs font-bold"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        Back to KMJ CodeBridge
                    </Link>

                    <div className="mt-5 flex items-center gap-3">
                        <span className="grid h-11 w-11 shrink-0 place-items-center rounded-xl border border-red-500/20 bg-red-500/10 text-red-500">
                            <Laptop2 className="h-5 w-5" />
                        </span>
                        <div>
                            <h1 className="text-2xl font-black tracking-tight">
                                Connect KMJ CodeBridge
                            </h1>
                            <p className="text-muted-foreground mt-1 text-xs leading-5">
                                Approve only a VPS/device you recognize. The
                                installer never needs your KMJ password.
                            </p>
                        </div>
                    </div>

                    {status && (
                        <div
                            role="status"
                            className="mt-5 flex items-center gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs font-semibold text-emerald-700 dark:text-emerald-300"
                        >
                            <CheckCircle2 className="h-4 w-4 shrink-0" />
                            <span>{status}</span>
                        </div>
                    )}

                    {firstError && (
                        <div
                            role="alert"
                            className="mt-5 flex items-center gap-2 rounded-xl border border-red-500/30 bg-red-500/10 p-3 text-xs font-semibold text-red-700 dark:text-red-300"
                        >
                            <ShieldAlert className="h-4 w-4 shrink-0" />
                            <span>{firstError}</span>
                        </div>
                    )}

                    {pairingProblem ===
                        'CODEBRIDGE_DEVICE_ALREADY_ENROLLED' && (
                        <div
                            role="status"
                            aria-label="Existing device recovery"
                            className="bg-muted/40 mt-5 space-y-2 rounded-xl border p-4 text-xs leading-5"
                        >
                            <strong className="block text-sm font-black">
                                This device is already registered.
                            </strong>
                            <p className="text-muted-foreground">
                                Do not repeat pairing or create a second device.
                                On this Windows PC, open the existing CodeBridge{' '}
                                <strong>CONNECT-ANY-DEVICE.cmd</strong> launcher
                                and choose <strong>YES</strong> to reconnect
                                using the original private agent configuration.
                            </p>
                            <p className="text-muted-foreground">
                                If the original private agent configuration is
                                genuinely unavailable, an authorized
                                organization manager can disconnect this exact
                                device from Device Control Center, confirm their
                                account password and device ID, then approve a
                                fresh pairing. Disconnect revokes the existing
                                credential; it cannot recover or show the old
                                token.
                            </p>
                            <Link
                                href="/services/kmj-codebridge#codebridge-device-control"
                                className="inline-flex min-h-10 items-center font-bold text-red-600 hover:underline dark:text-red-400"
                            >
                                Open CodeBridge Device Control Center
                            </Link>
                        </div>
                    )}

                    {!pairing ? (
                        <form
                            onSubmit={handleLookup}
                            className="mt-6 space-y-4"
                        >
                            <div>
                                <label
                                    htmlFor="code"
                                    className="block text-xs font-bold"
                                >
                                    Pairing code
                                </label>
                                <input
                                    id="code"
                                    name="code"
                                    value={lookupCode}
                                    onChange={(e) =>
                                        setLookupCode(e.target.value)
                                    }
                                    placeholder="ABCD-EFGH"
                                    autoComplete="off"
                                    required
                                    className="bg-background mt-1.5 w-full rounded-xl border px-3 py-2.5 text-sm"
                                />
                            </div>
                            <button
                                type="submit"
                                className="inline-flex min-h-11 items-center rounded-xl bg-red-600 px-5 text-sm font-bold text-white transition hover:bg-red-500"
                            >
                                Check device
                            </button>
                        </form>
                    ) : (
                        <div className="mt-6 space-y-5">
                            <div className="bg-muted/30 space-y-1.5 rounded-xl border p-4 text-xs leading-5">
                                <strong className="block text-sm font-black">
                                    {pairing.device_name}
                                </strong>
                                <p>Device ID: {pairing.device_id}</p>
                                <p>
                                    Platform: {pairing.platform} /{' '}
                                    {pairing.arch}
                                </p>
                                <p>
                                    Project: {pairing.project_name} (
                                    {pairing.project_id})
                                </p>
                                <p>
                                    Permissions:{' '}
                                    {pairing.permissions.join(', ')}
                                </p>
                                <p>Expires: {pairing.expires_at}</p>
                            </div>

                            {pairing.organizations.length === 0 ? (
                                <div
                                    role="alert"
                                    className="rounded-xl border border-red-500/30 bg-red-500/10 p-3 text-xs font-semibold text-red-700 dark:text-red-300"
                                >
                                    No eligible KMJ CodeBridge license is
                                    available for an organization you manage.
                                </div>
                            ) : (
                                pairingProblem !==
                                    'CODEBRIDGE_DEVICE_ALREADY_ENROLLED' && (
                                    <form
                                        onSubmit={handleApprove}
                                        className="space-y-4"
                                    >
                                        <div>
                                            <label
                                                htmlFor="tenant_id"
                                                className="block text-xs font-bold"
                                            >
                                                KMJ organization
                                            </label>
                                            <select
                                                id="tenant_id"
                                                name="tenant_id"
                                                value={
                                                    approveForm.data.tenant_id
                                                }
                                                onChange={(e) =>
                                                    approveForm.setData(
                                                        'tenant_id',
                                                        e.target.value,
                                                    )
                                                }
                                                required
                                                className="bg-background mt-1.5 w-full rounded-xl border px-3 py-2.5 text-sm"
                                            >
                                                {pairing.organizations.map(
                                                    (org) => (
                                                        <option
                                                            key={org.id}
                                                            value={org.id}
                                                        >
                                                            {org.name}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </div>
                                        <button
                                            type="submit"
                                            disabled={approveForm.processing}
                                            className="inline-flex min-h-11 items-center rounded-xl bg-red-600 px-5 text-sm font-bold text-white transition hover:bg-red-500 disabled:opacity-60"
                                        >
                                            Approve CodeBridge device
                                        </button>
                                    </form>
                                )
                            )}
                        </div>
                    )}
                </div>
            </main>
        </>
    );
}
