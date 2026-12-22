import { type FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    Globe2,
    LockKeyhole,
    ShieldCheck,
    Server,
    TriangleAlert,
} from 'lucide-react';
import OperatorModuleNavigation from '@/components/operator-module-navigation';

type RelaySettings = {
    storage_ready: boolean;
    relay_enabled: boolean;
    relay_url: string;
    relay_lite_mode: boolean;
    endpoint_verified: boolean;
};

export default function OperatorOmniDeskRelay({
    relay,
}: {
    relay: RelaySettings;
}) {
    const form = useForm({
        relay_enabled: relay.relay_enabled,
        relay_url: relay.relay_url,
        relay_lite_mode: relay.relay_lite_mode,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put('/operator/omnidesk/relay', { preserveScroll: true });
    };

    return (
        <>
            <Head title="OmniDesk Relay Settings · Super Admin" />
            <main className="owner-admin-page kmj-admin-shell mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6">
                <OperatorModuleNavigation active="omnidesk" />
                <section className="bg-card rounded-2xl border p-6">
                    <div className="flex items-center gap-3">
                        <Globe2
                            className="h-7 w-7 text-red-500"
                            aria-hidden="true"
                        />
                        <div>
                            <h1 className="text-2xl font-bold">
                                OmniDesk · Internet Relay
                            </h1>
                            <p className="text-muted-foreground text-sm">
                                Super Admin controls for the public Windows
                                client discovery endpoint.
                            </p>
                        </div>
                    </div>
                    <p className="mt-4 rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm">
                        Main Platform publishes settings only. It does not host
                        remote sessions, forward video/input, or issue session
                        permissions. This panel cannot enable remote control,
                        licensing, or unattended access.
                    </p>
                </section>

                <section className="grid gap-4 md:grid-cols-3">
                    <div className="bg-card rounded-xl border p-5">
                        <Server
                            aria-hidden="true"
                            className="mb-2 text-red-500"
                        />
                        <h2 className="font-semibold">Configuration storage</h2>
                        <p className="mt-1 text-sm">
                            {relay.storage_ready
                                ? 'Available'
                                : 'Migration required'}
                        </p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <ShieldCheck
                            aria-hidden="true"
                            className="mb-2 text-red-500"
                        />
                        <h2 className="font-semibold">Published relay</h2>
                        <p className="mt-1 text-sm">
                            {relay.relay_enabled
                                ? 'Configured · not verified'
                                : 'Disabled'}
                        </p>
                    </div>
                    <div className="bg-card rounded-xl border p-5">
                        <LockKeyhole
                            aria-hidden="true"
                            className="mb-2 text-red-500"
                        />
                        <h2 className="font-semibold">Network acceptance</h2>
                        <p className="mt-1 text-sm">
                            {relay.endpoint_verified
                                ? 'Verified'
                                : 'Not independently verified'}
                        </p>
                    </div>
                </section>

                <form
                    onSubmit={submit}
                    className="bg-card space-y-5 rounded-2xl border p-6"
                >
                    <h2 className="text-lg font-semibold">
                        Managed relay configuration
                    </h2>
                    <label className="block space-y-2 text-sm font-medium">
                        <span>KMJ-controlled secure WebSocket endpoint</span>
                        <input
                            value={form.data.relay_url}
                            onChange={(event) =>
                                form.setData('relay_url', event.target.value)
                            }
                            type="url"
                            placeholder="wss://relay.kmjtechno.com/relay"
                            autoComplete="off"
                            spellCheck={false}
                            maxLength={255}
                            className="bg-background w-full rounded-lg border p-3 text-sm"
                            aria-invalid={Boolean(form.errors.relay_url)}
                            aria-describedby="omnidesk-relay-url-help"
                        />
                        <p
                            id="omnidesk-relay-url-help"
                            className="text-muted-foreground text-xs"
                        >
                            Allowed: KMJ-controlled *.kmjtechno.com or
                            *.kmjtechno-net.workers.dev, WSS with /relay path
                            only. Do not enter passwords, tokens, query strings
                            or IPs.
                        </p>
                        {form.errors.relay_url && (
                            <p role="alert" className="text-xs text-red-500">
                                {form.errors.relay_url}
                            </p>
                        )}
                    </label>

                    <div className="space-y-3">
                        <label className="bg-background/50 border-border hover:border-border/80 flex cursor-pointer items-center justify-between gap-4 rounded-xl border p-4 text-sm transition-colors">
                            <span>
                                <span className="block font-medium">
                                    Publish enabled relay to OmniDesk clients
                                </span>
                                <span className="text-muted-foreground mt-0.5 block text-xs">
                                    Controls whether desktop clients receive an
                                    active relay discovery URL.
                                </span>
                            </span>
                            <span className="relative inline-flex shrink-0 items-center">
                                <input
                                    type="checkbox"
                                    role="switch"
                                    checked={form.data.relay_enabled}
                                    onChange={(event) =>
                                        form.setData(
                                            'relay_enabled',
                                            event.target.checked,
                                        )
                                    }
                                    className="peer sr-only"
                                />
                                <span className="h-6 w-11 rounded-full border border-white/15 bg-slate-800 transition-colors peer-checked:border-emerald-400/50 peer-checked:bg-emerald-600 peer-focus-visible:ring-2 peer-focus-visible:ring-red-500" />
                                <span className="pointer-events-none absolute left-0.5 size-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5" />
                            </span>
                        </label>
                        <label className="bg-background/50 border-border hover:border-border/80 flex cursor-pointer items-center justify-between gap-4 rounded-xl border p-4 text-sm transition-colors">
                            <span>
                                <span className="block font-medium">
                                    Conservative relay-lite media mode
                                </span>
                                <span className="text-muted-foreground mt-0.5 block text-xs">
                                    Reduces relay bandwidth for low-internet
                                    remote sessions.
                                </span>
                            </span>
                            <span className="relative inline-flex shrink-0 items-center">
                                <input
                                    type="checkbox"
                                    role="switch"
                                    checked={form.data.relay_lite_mode}
                                    onChange={(event) =>
                                        form.setData(
                                            'relay_lite_mode',
                                            event.target.checked,
                                        )
                                    }
                                    className="peer sr-only"
                                />
                                <span className="h-6 w-11 rounded-full border border-white/15 bg-slate-800 transition-colors peer-checked:border-emerald-400/50 peer-checked:bg-emerald-600 peer-focus-visible:ring-2 peer-focus-visible:ring-red-500" />
                                <span className="pointer-events-none absolute left-0.5 size-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5" />
                            </span>
                        </label>
                    </div>
                    {(form.errors.relay_enabled ||
                        form.errors.relay_lite_mode) && (
                        <p role="alert" className="text-xs text-red-500">
                            {form.errors.relay_enabled ||
                                form.errors.relay_lite_mode}
                        </p>
                    )}
                    {!relay.storage_ready && (
                        <p
                            role="alert"
                            className="flex items-center gap-2 text-sm text-amber-600"
                        >
                            <TriangleAlert className="size-4" /> Apply the
                            reviewed database migration before saving.
                        </p>
                    )}
                    <button
                        type="submit"
                        disabled={!relay.storage_ready || form.processing}
                        className="rounded-lg bg-red-600 px-5 py-3 text-sm font-bold text-white disabled:opacity-50"
                    >
                        {form.processing ? 'Saving…' : 'Save relay settings'}
                    </button>
                </form>

                <section className="bg-card space-y-2 rounded-2xl border p-6 text-sm">
                    <h2 className="font-semibold">Windows client endpoint</h2>
                    <code className="bg-muted block rounded-lg p-3 break-all">
                        https://kmjtechno.com/api/v1/omnidesk/settings
                    </code>
                    <p className="text-muted-foreground">
                        Missing storage or disabled configuration publishes
                        version 1 with relay_enabled=false. Publish only after
                        relay server, TLS, independent two-PC WAN connectivity
                        and consent checks are verified.
                    </p>
                    <Link
                        href="/operator/kslp"
                        className="text-red-500 underline"
                    >
                        Licensing and activation settings remain in Licensing
                        Hub
                    </Link>
                </section>
            </main>
        </>
    );
}
