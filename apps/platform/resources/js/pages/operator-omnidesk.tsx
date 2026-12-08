import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

type RelaySettings = {
    relay_enabled: boolean;
    relay_url: string | null;
    relay_lite_mode: boolean;
};

export default function OperatorOmniDesk({
    settings,
    storageReady,
}: {
    settings: RelaySettings;
    storageReady: boolean;
}) {
    const form = useForm({
        relay_enabled: settings.relay_enabled,
        relay_url: settings.relay_url ?? '',
        relay_lite_mode: settings.relay_lite_mode,
    });

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put('/super-admin/omnidesk', { preserveScroll: true });
    }

    return (
        <main className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-5 sm:p-8">
            <Head title="OmniDesk · Super Admin" />
            <header>
                <Link href="/super-admin" className="text-sm underline">
                    Super Admin
                </Link>
                <h1 className="mt-3 text-2xl font-semibold">OmniDesk</h1>
            </header>
            <section className="rounded-xl border p-5">
                <h2 className="text-lg font-semibold">Internet relay</h2>
                <p className="text-muted-foreground mt-1 text-sm">
                    Publish the connection address for OmniDesk clients. Normal
                    Device ID connections do not require a KMJ account.
                </p>
                {!storageReady && (
                    <p className="mt-3 text-sm" role="status">
                        Relay settings storage is pending deployment.
                    </p>
                )}
                <form onSubmit={save} className="mt-4 space-y-4">
                    <fieldset disabled={!storageReady || form.processing}>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.relay_enabled}
                                onChange={(event) =>
                                    form.setData(
                                        'relay_enabled',
                                        event.target.checked,
                                    )
                                }
                            />
                            Enable the internet relay
                        </label>
                        <label
                            htmlFor="omnidesk-relay-url"
                            className="mt-4 block text-sm font-medium"
                        >
                            Secure relay URL
                        </label>
                        <input
                            id="omnidesk-relay-url"
                            type="url"
                            placeholder="wss://relay.example.com/relay"
                            value={form.data.relay_url}
                            maxLength={255}
                            required={form.data.relay_enabled}
                            aria-invalid={!!form.errors.relay_url}
                            aria-describedby={
                                form.errors.relay_url
                                    ? 'relay-url-error'
                                    : undefined
                            }
                            onChange={(event) =>
                                form.setData('relay_url', event.target.value)
                            }
                            className="bg-background mt-1 w-full rounded-md border px-3 py-2 text-sm"
                        />
                        {form.errors.relay_url && (
                            <p
                                id="relay-url-error"
                                className="mt-1 text-sm text-red-600"
                            >
                                {form.errors.relay_url}
                            </p>
                        )}
                        <label className="mt-4 flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.relay_lite_mode}
                                onChange={(event) =>
                                    form.setData(
                                        'relay_lite_mode',
                                        event.target.checked,
                                    )
                                }
                            />
                            Use less data for live viewing over the relay
                        </label>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Caps the relay live view at 320 × 180. Local network
                            sessions keep their usual quality.
                        </p>
                        <button
                            type="submit"
                            className="bg-primary text-primary-foreground mt-4 rounded-md px-4 py-2 text-sm font-medium disabled:opacity-50"
                        >
                            {form.processing
                                ? 'Saving…'
                                : 'Save relay settings'}
                        </button>
                    </fieldset>
                    {form.recentlySuccessful && (
                        <p role="status" className="text-sm">
                            Relay settings saved.
                        </p>
                    )}
                </form>
            </section>
            <section className="rounded-xl border p-5">
                <h2 className="text-lg font-semibold">Paid licensing</h2>
                <Link
                    href="/operator/kslp"
                    className="mt-3 inline-block text-sm underline"
                >
                    Open Licensing Hub
                </Link>
            </section>
        </main>
    );
}
