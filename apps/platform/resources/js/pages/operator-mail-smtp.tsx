import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Mail, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { formatIstStamp } from '../lib/format-ist-date-time';

type Profile = 'loopback' | 'brevo' | 'native';

type Smtp = {
    installed: boolean;
    theme_installed: boolean;
    theme: string;
    themes: Record<
        string,
        {
            label: string;
            header: string;
            footer: string;
            accent: string;
            ink: string;
            tint: string;
            layout: string;
        }
    >;
    active: string;
    loopback_ready: boolean;
    brevo_ready: boolean;
    native_ready: boolean;
    brevo_credentials_stored: boolean;
    brevo_server_approved: boolean;
    tested_profile: string | null;
    tested_at: string | null;
    sender: string;
};

export default function OperatorMailSmtp({
    smtp,
    themePreviews,
    themeArtworkReady,
}: {
    smtp: Smtp;
    themePreviews: Record<string, string>;
    themeArtworkReady: Record<string, boolean>;
}) {
    const page = usePage();
    const base = page.url.startsWith('/operator/mail-engine/')
        ? '/operator/mail-engine/smtp'
        : '/operator/mail/smtp';
    const [profile, setProfile] = useState<Profile>(
        smtp.active === 'brevo' || smtp.active === 'native'
            ? smtp.active
            : 'loopback',
    );
    const [busy, setBusy] = useState(false);
    const [theme, setTheme] = useState(smtp.theme);
    const preview = smtp.themes[theme];
    const previewHtml = (id: string) =>
        themePreviews[id]?.replaceAll(
            'https://kmjtechno.com/assets/brand/mail/',
            '/assets/brand/mail/',
        );
    const [login, setLogin] = useState('');
    const [password, setPassword] = useState('');
    const readyByProfile: Record<Profile, boolean> = {
        loopback: smtp.loopback_ready,
        brevo: smtp.brevo_ready,
        native: smtp.native_ready,
    };
    const ready = readyByProfile[profile];
    const activeLabel: Record<string, string> = {
        loopback: 'Elite Postfix',
        brevo: 'Brevo SMTPS',
        native: 'KMJ Native SMTPS',
    };
    const hostByProfile: Record<Profile, string> = {
        loopback: '127.0.0.1',
        brevo: 'smtp-relay.brevo.com',
        native: 'mail.kmjtechno.com',
    };
    const brevoAuthentication = smtp.brevo_credentials_stored
        ? 'Encrypted owner credentials'
        : 'Server-provisioned credentials';
    const authenticationByProfile: Record<Profile, string> = {
        loopback: 'No credentials on local hop',
        brevo: brevoAuthentication,
        native: 'Server-only signed native credentials',
    };
    const flash = page.props.flash;
    const status =
        flash &&
        typeof flash === 'object' &&
        'status' in flash &&
        typeof flash.status === 'string'
            ? flash.status
            : null;
    const errors = page.props.errors;
    const error =
        errors && typeof errors === 'object'
            ? Object.values(errors).find((value) => typeof value === 'string')
            : null;

    const submit = (action: 'test' | 'activate' | 'pause') => {
        if (busy) return;
        if (
            action === 'test' &&
            !window.confirm(
                'Send one fixed SMTP test email to your verified account address?',
            )
        )
            return;
        if (
            action === 'activate' &&
            !window.confirm(
                'Select this transport for new KMJ Mail submissions? Old queued messages will not be silently rerouted.',
            )
        )
            return;
        if (
            action === 'pause' &&
            !window.confirm('Pause new native external email submissions?')
        )
            return;

        setBusy(true);
        router.post(
            base + '/' + action,
            action === 'pause' ? {} : { profile },
            {
                preserveScroll: true,
                onFinish: () => setBusy(false),
            },
        );
    };

    const saveCredentials = () => {
        if (busy || !login || !password) return;
        setBusy(true);
        router.post(
            base + '/credentials',
            { smtp_login: login, password },
            {
                preserveScroll: true,
                onFinish: () => {
                    setBusy(false);
                    setLogin('');
                    setPassword('');
                },
            },
        );
    };

    return (
        <>
            <Head title="KMJ Mail Engine · SMTP settings" />
            <div className="owner-admin-page w-full space-y-3">
                <Link
                    href="/operator/mail-engine"
                    className="text-muted-foreground inline-flex items-center gap-2 text-sm"
                >
                    <ArrowLeft className="size-4" /> Back to Mail Engine
                </Link>
                <header className="owner-admin-hero">
                    <Mail className="size-7 text-red-400" />
                    <h1 className="mt-3 text-2xl font-bold">SMTP settings</h1>
                    <p className="mt-2 text-sm text-slate-300">
                        Outbound transport: Postfix, Brevo or KMJ Native. These
                        settings do not activate public Mail Engine listeners or
                        change inbound routing.
                    </p>
                </header>
                {(status || error) && (
                    <p
                        role={error ? 'alert' : 'status'}
                        className={
                            error
                                ? 'rounded-xl border border-red-500/40 bg-red-500/10 p-4 text-sm text-red-300'
                                : 'rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-4 text-sm text-emerald-300'
                        }
                    >
                        {error ?? status}
                    </p>
                )}
                <section className="bg-card space-y-5 rounded-2xl border p-5">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <p className="text-muted-foreground text-xs">
                                Active transport
                            </p>
                            <strong className="mt-1 block text-lg">
                                {activeLabel[smtp.active] ??
                                    'Paused / unavailable'}
                            </strong>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs">
                                Configured domain sender
                            </p>
                            <strong className="mt-1 block break-all">
                                {smtp.sender || 'Not configured'}
                            </strong>
                        </div>
                    </div>
                    <label className="block text-sm font-semibold">
                        SMTP provider
                        <select
                            className="bg-background mt-2 block min-h-11 w-full rounded-xl border px-3"
                            value={profile}
                            onChange={(event) =>
                                setProfile(event.target.value as Profile)
                            }
                        >
                            <option value="loopback">
                                KMJ Elite Postfix (primary)
                            </option>
                            <option value="brevo">
                                Brevo SMTPS (optional)
                            </option>
                            <option value="native">
                                KMJ Native SMTPS (signed public only)
                            </option>
                        </select>
                    </label>
                    <div className="grid gap-3 text-sm sm:grid-cols-2">
                        <div className="rounded-xl border p-3">
                            <p className="text-muted-foreground text-xs">
                                SMTP host
                            </p>
                            <strong>{hostByProfile[profile]}</strong>
                        </div>
                        <div className="rounded-xl border p-3">
                            <p className="text-muted-foreground text-xs">
                                Port and encryption
                            </p>
                            <strong>
                                {profile === 'loopback'
                                    ? '25 · Local only'
                                    : '465 · Implicit TLS'}
                            </strong>
                        </div>
                        <div className="rounded-xl border p-3">
                            <p className="text-muted-foreground text-xs">
                                Authentication
                            </p>
                            <strong>{authenticationByProfile[profile]}</strong>
                        </div>
                        <div className="rounded-xl border p-3">
                            <p className="text-muted-foreground text-xs">
                                Configuration status
                            </p>
                            <strong>
                                {ready ? 'Ready to test' : 'Not ready'}
                            </strong>
                        </div>
                    </div>
                    {profile === 'brevo' && (
                        <form
                            className="space-y-3 rounded-xl border p-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                saveCredentials();
                            }}
                        >
                            <h2 className="text-sm font-bold">
                                Brevo SMTP credentials
                            </h2>
                            <p className="text-muted-foreground text-xs">
                                {smtp.brevo_server_approved
                                    ? 'Server provider approval is present. '
                                    : 'Server provider approval is still required. '}
                                Pause or select local SMTP before rotation.
                            </p>
                            <label className="block text-xs">
                                SMTP login
                                <input
                                    type="password"
                                    autoComplete="off"
                                    value={login}
                                    maxLength={254}
                                    onChange={(event) =>
                                        setLogin(event.target.value)
                                    }
                                    className="bg-background mt-1 block min-h-10 w-full rounded-lg border px-3"
                                />
                            </label>
                            <label className="block text-xs">
                                SMTP password / key
                                <input
                                    type="password"
                                    autoComplete="new-password"
                                    value={password}
                                    maxLength={1024}
                                    onChange={(event) =>
                                        setPassword(event.target.value)
                                    }
                                    className="bg-background mt-1 block min-h-10 w-full rounded-lg border px-3"
                                />
                            </label>
                            <button
                                type="submit"
                                disabled={
                                    busy ||
                                    !smtp.installed ||
                                    smtp.active === 'brevo' ||
                                    !login ||
                                    !password
                                }
                                className="rounded-lg border px-3 py-2 text-sm font-semibold disabled:opacity-40"
                            >
                                Save encrypted credentials
                            </button>
                        </form>
                    )}
                    <p className="text-muted-foreground text-sm">
                        Passwords and keys are never returned to the browser.
                        Remote SMTP requires a server-approved provider account.
                        Do not activate a paid plan.
                    </p>
                    {smtp.tested_profile && (
                        <p className="rounded-xl border p-3 text-sm">
                            Last accepted test: {smtp.tested_profile} ·{' '}
                            {smtp.tested_at
                                ? formatIstStamp(smtp.tested_at, smtp.tested_at)
                                : 'Time unavailable'}
                            . Check the real inbox separately. Activation
                            requires a fresh test on the same profile.
                        </p>
                    )}
                    {smtp.installed &&
                        ready &&
                        smtp.tested_profile !== profile && (
                            <p className="text-xs text-amber-400">
                                Run &ldquo;Send test email&rdquo; on this
                                profile before activating.
                            </p>
                        )}
                    <div className="flex flex-wrap gap-3">
                        <button
                            type="button"
                            disabled={busy || !smtp.installed || !ready}
                            onClick={() => submit('test')}
                            className="rounded-xl border px-4 py-3 text-sm font-semibold disabled:opacity-40"
                        >
                            Send test email
                        </button>
                        <button
                            type="button"
                            disabled={
                                busy ||
                                !smtp.installed ||
                                !ready ||
                                smtp.tested_profile !== profile
                            }
                            onClick={() => submit('activate')}
                            className="rounded-xl bg-red-600 px-4 py-3 text-sm font-semibold text-white disabled:opacity-40"
                        >
                            Activate tested profile
                        </button>
                        <button
                            type="button"
                            disabled={busy || !smtp.installed}
                            onClick={() => submit('pause')}
                            className="rounded-xl border px-4 py-3 text-sm font-semibold disabled:opacity-40"
                        >
                            Pause sending
                        </button>
                    </div>
                </section>
                <section className="bg-card space-y-4 rounded-2xl border p-5">
                    <h2 className="text-lg font-bold">
                        Default email branding
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        Select the shared theme for new business, account and
                        transactional emails. This does not change SMTP routing.
                    </p>
                    <p className="text-muted-foreground text-xs">
                        Actual outgoing HTML rendered with a fixed sample.
                        Previewing never sends email or changes the saved theme.
                    </p>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {Object.entries(smtp.themes).map(([id, palette]) => (
                            <button
                                key={id}
                                type="button"
                                aria-pressed={theme === id}
                                onClick={() => setTheme(id)}
                                className="overflow-hidden rounded-xl border text-left aria-pressed:ring-2 aria-pressed:ring-red-500"
                            >
                                <div className="relative mx-auto h-[310px] w-[186px] overflow-hidden bg-[#edf1f5]">
                                    <iframe
                                        title={palette.label + ' thumbnail'}
                                        srcDoc={previewHtml(id)}
                                        sandbox=""
                                        referrerPolicy="no-referrer"
                                        tabIndex={-1}
                                        aria-hidden="true"
                                        loading="lazy"
                                        className="pointer-events-none absolute top-0 left-0 h-[1033px] w-[620px] origin-top-left scale-[0.3] border-0"
                                    />
                                </div>
                                <div className="border-t p-3 text-sm font-semibold">
                                    {palette.label}
                                    {smtp.theme === id ? ' · Active' : ''}
                                    {!themeArtworkReady[id] && (
                                        <p className="mt-1 text-xs font-normal text-amber-500">
                                            Artwork missing · fallback only
                                        </p>
                                    )}
                                </div>
                            </button>
                        ))}
                    </div>
                    {preview && (
                        <div className="space-y-3 rounded-xl border p-3">
                            <h3 className="text-sm font-semibold">
                                Full email preview: {preview.label}
                            </h3>
                            <iframe
                                key={theme}
                                title={preview.label + ' full email preview'}
                                srcDoc={previewHtml(theme)}
                                sandbox=""
                                referrerPolicy="no-referrer"
                                className="h-[1080px] w-full rounded-lg border-0 bg-[#edf1f5]"
                            />
                        </div>
                    )}
                    <button
                        type="button"
                        disabled={
                            busy ||
                            !smtp.theme_installed ||
                            theme === smtp.theme
                        }
                        onClick={() => {
                            setBusy(true);
                            router.post(
                                base + '/theme',
                                { theme },
                                {
                                    preserveScroll: true,
                                    onFinish: () => setBusy(false),
                                },
                            );
                        }}
                        className="rounded-xl bg-red-600 px-4 py-3 text-sm font-semibold text-white disabled:opacity-40"
                    >
                        Save default branding
                    </button>
                </section>
                <div className="bg-card flex gap-3 rounded-xl border p-4">
                    <ShieldCheck className="size-5 shrink-0 text-red-400" />
                    <p className="text-muted-foreground text-sm">
                        SMTP acceptance is not recipient inbox delivery.
                        Changing profiles never retries unknown submissions or
                        automatically switches existing messages to a new
                        provider. Incoming email routing is independent.
                    </p>
                </div>
            </div>
        </>
    );
}
