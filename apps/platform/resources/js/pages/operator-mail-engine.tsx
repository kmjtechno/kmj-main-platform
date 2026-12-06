import { Head, Link, router, usePage } from '@inertiajs/react';
import { Mail, Settings, ShieldCheck, UserPlus } from 'lucide-react';
import { useState } from 'react';

type StaffMember = {
    user_id: number;
    name: string;
    email: string;
    sender_alias: string | null;
};

type Props = {
    staff: StaffMember[];
    deliveryMode?: 'isolated_staging' | 'standard';
    ownerOutboundState?: 'not_activated' | 'ready_to_queue';
    legacyTransport: {
        active: string;
        sender: string;
        loopbackReady: boolean;
        brevoReady: boolean;
    };
    ownerJmapPilotConfigured: boolean;
    platformSubmissionCounts: Record<string, number> | null;
    nativeHealth: {
        status: 'verified' | 'blocked' | 'unavailable';
        age_seconds: number | null;
        candidate_pid: number | null;
    };
};

export default function OperatorMailEngine({
    staff,
    deliveryMode = 'standard',
    ownerOutboundState = 'not_activated',
    legacyTransport,
    ownerJmapPilotConfigured,
    platformSubmissionCounts,
    nativeHealth,
}: Props) {
    const page = usePage();
    const [busy, setBusy] = useState(false);
    const [staffId, setStaffId] = useState('');
    const setupSteps = [
        { label: 'Private native runtime', state: nativeHealth.status === 'verified' ? 'Verified' : 'Not verified', ready: nativeHealth.status === 'verified' },
        { label: 'Scoped owner JMAP', state: ownerJmapPilotConfigured ? 'Configured · test required' : 'Setup required', ready: false },
        { label: 'Owner external submission', state: deliveryMode === 'isolated_staging' ? 'Isolated staging' : ownerOutboundState === 'ready_to_queue' ? 'Ready to queue' : 'Setup required', ready: ownerOutboundState === 'ready_to_queue' },
        { label: 'Recipient inbox delivery', state: 'Not independently verified', ready: false },
    ];
    const [aliasDrafts, setAliasDrafts] = useState<Record<number, string>>({});
    const flash = page.props.flash;
    const errors = page.props.errors;
    const status =
        flash &&
        typeof flash === 'object' &&
        'status' in flash &&
        typeof flash.status === 'string'
            ? flash.status
            : null;
    const error =
        errors && typeof errors === 'object'
            ? Object.values(errors).find((value) => typeof value === 'string')
            : null;

    const checkConnection = () => {
        if (busy || !ownerJmapPilotConfigured) return;
        setBusy(true);
        router.post(
            '/operator/mail-engine/connection/check',
            {},
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    const changeStaff = (action: 'grant' | 'revoke', id: number) => {
        if (busy) return;
        setBusy(true);
        router.post(
            action === 'grant'
                ? '/operator/mail-engine/staff'
                : '/operator/mail-engine/staff/' + id + '/revoke',
            action === 'grant' ? { target_user_id: id } : {},
            { onFinish: () => setBusy(false), preserveScroll: true },
        );
    };

    const updateStaffSenderAlias = (
        staffId: number,
        currentAlias: string | null,
    ) => {
        if (busy) return;
        setBusy(true);
        router.post(
            '/operator/mail-engine/staff/' + staffId + '/sender-alias',
            {
                sender_alias:
                    (aliasDrafts[staffId] ?? currentAlias ?? '').trim() || null,
            },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    return (
        <>
            <Head title="KMJ Mail Engine · Administration" />
            <div className="owner-admin-page mx-auto w-full max-w-[1440px] space-y-4 p-4">
                <header className="rounded-2xl border border-slate-700 bg-gradient-to-br from-[#0d1827] to-[#301021] p-6 text-white">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <Settings className="size-7 text-red-400" />
                            <h1 className="mt-3 text-2xl font-bold">
                                KMJ Mail Engine
                            </h1>
                            <p className="mt-2 text-sm text-slate-300">
                                Owner-only administration. Your private mailbox
                                is a separate workspace.
                            </p>
                        </div>
                        <Link
                            href="/operator/mail"
                            className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/20 px-4 text-sm font-semibold"
                        >
                            <Mail className="size-4" /> Open mailbox
                        </Link>
                    </div>
                </header>
                {(status || error) && (
                    <p role="status" className="rounded-xl border p-4 text-sm">
                        {error ?? status}
                    </p>
                )}
                <section aria-label="Mail setup readiness" className="space-y-4 rounded-2xl border border-slate-700 bg-[#101c2c] p-5 text-slate-100">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p className="text-xs font-semibold tracking-wide text-slate-400 uppercase">Delivery control plane</p>
                            <h2 className="mt-1 text-xl font-semibold">Setup &amp; readiness</h2>
                        </div>
                        <span className="rounded-full border border-amber-500/40 bg-amber-500/10 px-3 py-1.5 text-xs text-amber-200">
                            {deliveryMode === 'isolated_staging' ? 'Staging · external send disabled' : 'Verify before live delivery'}
                        </span>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {setupSteps.map((step, index) => (
                            <div key={step.label} className="min-w-0 rounded-xl border border-slate-700 bg-[#0c1523] p-4">
                                <span className="text-xs font-semibold text-slate-400">{String(index + 1).padStart(2, '0')} / 04</span>
                                <p className="mt-2 text-sm font-medium">{step.label}</p>
                                <p className={step.ready ? 'mt-2 text-xs font-semibold text-emerald-300' : 'mt-2 text-xs font-semibold text-amber-200'}>{step.state}</p>
                            </div>
                        ))}
                    </div>
                    <p className="text-xs leading-6 text-slate-300">
                        Native process health, account configuration, submission and recipient delivery are separate checks. No setup indicator sends an email or changes routing.
                    </p>
                </section>
                <section className="bg-card space-y-4 rounded-2xl border p-5">
                    <h2 className="text-lg font-bold">Native runtime health</h2>
                    <p className="text-muted-foreground text-sm">
                        Private process and listener evidence at page load. This
                        is not public mail or restart qualification.
                    </p>
                    <div className="rounded-xl border p-4" role="status">
                        <strong className="block text-sm">
                            {nativeHealth.status === 'verified'
                                ? 'Private process and listeners verified'
                                : nativeHealth.status === 'blocked'
                                  ? 'Native health check blocked'
                                  : 'No fresh verified health receipt'}
                        </strong>
                        {nativeHealth.age_seconds !== null && (
                            <p className="text-muted-foreground mt-2 text-xs">
                                Observation age at page load:{' '}
                                {nativeHealth.age_seconds} seconds
                            </p>
                        )}
                        {nativeHealth.status === 'verified' && (
                            <p className="mt-2 text-sm">
                                PID {nativeHealth.candidate_pid} · Private SMTP,
                                IMAP, JMAP and isolated PostgreSQL verified
                            </p>
                        )}
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => {
                                setBusy(true);
                                router.reload({
                                    only: ['nativeHealth'],
                                    onFinish: () => setBusy(false),
                                });
                            }}
                            className="mt-3 min-h-10 rounded-lg border px-3 text-xs font-semibold disabled:opacity-40"
                        >
                            Refresh runtime evidence
                        </button>
                    </div>
                </section>
                <section className="bg-card space-y-4 rounded-2xl border p-5">
                    <h2 className="text-lg font-bold">
                        Transport &amp; connection
                    </h2>
                    <p className="text-muted-foreground text-sm">
                        Current Platform mail transport is separate from native
                        engine qualification. Public routing and historical
                        mailbox migration require verified cutover.
                    </p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="rounded-xl border p-4">
                            <p className="text-muted-foreground text-xs">
                                Selected legacy Platform outbound profile
                            </p>
                            <strong className="mt-2 block">
                                {legacyTransport.active === 'loopback'
                                    ? 'Elite Postfix'
                                    : legacyTransport.active === 'brevo'
                                      ? 'Brevo SMTPS'
                                      : 'Paused / unavailable'}
                            </strong>
                            <p className="text-muted-foreground mt-2 text-xs break-all">
                                {legacyTransport.sender ||
                                    'Sender not configured'}
                            </p>
                            <p className="mt-2 text-xs font-medium text-slate-300">
                                {legacyTransport.active === 'loopback' && legacyTransport.loopbackReady || legacyTransport.active === 'brevo' && legacyTransport.brevoReady ? 'Profile configuration ready' : 'Selected profile is not ready'}
                            </p>
                        </div>
                        <div className="rounded-xl border p-4">
                            <p className="text-muted-foreground text-xs">
                                Native JMAP connection
                            </p>
                            <strong className="mt-2 block">
                                {ownerJmapPilotConfigured
                                    ? 'Read-only pilot configured'
                                    : 'Not configured'}
                            </strong>
                            <p className="text-muted-foreground mt-2 text-xs">
                                Configuration is not proof of live mail
                                delivery.
                            </p>
                            <button
                                type="button"
                                disabled={busy || !ownerJmapPilotConfigured}
                                onClick={checkConnection}
                                className="mt-3 min-h-10 rounded-lg border px-3 text-xs font-semibold disabled:opacity-40"
                            >
                                Test owner JMAP connection
                            </button>
                        </div>
                    </div>
                    <Link
                        href="/operator/mail-engine/smtp"
                        className="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-semibold"
                    >
                        <ShieldCheck className="size-4" /> SMTP and email
                        branding
                    </Link>
                </section>
                <section className="bg-card space-y-4 rounded-2xl border p-5">
                    <h2 className="text-lg font-bold">Mail operations</h2>
                    <p className="text-muted-foreground text-sm">
                        Platform submission records only. Native engine queue,
                        storage, and restart controls require a separately
                        authorized engine connection.
                    </p>
                    {platformSubmissionCounts === null ? (
                        <p className="text-sm">
                            Submission status unavailable.
                        </p>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            {[
                                ['queued', 'Queued'],
                                [
                                    'submitting',
                                    'Submission in progress / unknown',
                                ],
                                ['mta_accepted', 'Server accepted'],
                                ['failed', 'Failed'],
                                ['blocked', 'Blocked'],
                            ].map(([key, label]) => (
                                <div
                                    key={key}
                                    className="rounded-xl border p-3"
                                >
                                    <p className="text-muted-foreground text-xs">
                                        {label}
                                    </p>
                                    <strong className="mt-2 block text-xl tabular-nums">
                                        {platformSubmissionCounts[key]}
                                    </strong>
                                </div>
                            ))}
                        </div>
                    )}
                    <p className="text-muted-foreground text-xs">
                        Server acceptance does not prove recipient delivery. No
                        individual mailbox contents are shown here.
                    </p>
                    <Link
                        href="/operator/modelfabric"
                        className="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-semibold"
                    >
                        <Settings className="size-4" /> ModelFabric AI settings
                    </Link>
                    <p className="text-muted-foreground text-xs">
                        Owner and staff compose, explain and reply from their
                        own Mailbox. Existing private free AI and per-action
                        consent rules remain in force.
                    </p>
                </section>
                <section className="bg-card rounded-2xl border p-5">
                    <h2 className="text-lg font-bold">Staff access</h2>
                    <div className="mt-4 space-y-4">
                        <p className="text-muted-foreground text-xs leading-6">
                            Give an existing, email-verified KMJ user internal
                            staff mail access. This is not customer organization
                            administration or Gmail delegation.
                        </p>
                        <Link
                            href="/operator/directory"
                            className="text-xs font-semibold text-red-500 underline"
                        >
                            Find the verified user ID in Customers &amp; Orgs
                        </Link>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (/^[1-9]\d*$/.test(staffId))
                                    changeStaff('grant', Number(staffId));
                            }}
                            className="flex gap-2"
                        >
                            <input
                                aria-label="Verified user ID"
                                inputMode="numeric"
                                value={staffId}
                                onChange={(e) => setStaffId(e.target.value)}
                                placeholder="Verified user ID"
                                className="bg-background min-h-11 min-w-0 flex-1 rounded-xl border px-3 text-sm"
                            />
                            <button
                                type="submit"
                                disabled={busy || !/^[1-9]\d*$/.test(staffId)}
                                className="min-h-11 rounded-xl bg-red-600 px-3 text-xs font-bold text-white disabled:opacity-40"
                            >
                                <UserPlus className="inline size-4" /> Grant
                            </button>
                        </form>
                        {staff.map((person) => (
                            <div
                                key={person.user_id}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3"
                            >
                                <div>
                                    <strong className="block text-sm">
                                        {person.name}
                                    </strong>
                                    <span className="text-muted-foreground text-xs">
                                        ID {person.user_id} · {person.email}
                                    </span>
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        <label className="min-w-0 flex-1 text-xs font-semibold">
                                            Approved @kmjtechno.com sender alias
                                            <input
                                                type="email"
                                                maxLength={254}
                                                aria-label={
                                                    'Sender alias for ' +
                                                    person.name
                                                }
                                                value={
                                                    aliasDrafts[
                                                        person.user_id
                                                    ] ??
                                                    person.sender_alias ??
                                                    ''
                                                }
                                                placeholder="colleague@kmjtechno.com"
                                                onChange={(event) =>
                                                    setAliasDrafts((old) => ({
                                                        ...old,
                                                        [person.user_id]:
                                                            event.target.value,
                                                    }))
                                                }
                                                className="bg-background mt-2 min-h-11 w-full rounded-xl border px-3 text-xs"
                                            />
                                        </label>
                                        <button
                                            type="button"
                                            disabled={busy}
                                            onClick={() =>
                                                updateStaffSenderAlias(
                                                    person.user_id,
                                                    person.sender_alias,
                                                )
                                            }
                                            className="min-h-11 self-end rounded-xl border px-3 text-xs font-semibold"
                                        >
                                            Save alias
                                        </button>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                'Revoke this staff member’s KMJ Mail access?',
                                            )
                                        )
                                            changeStaff(
                                                'revoke',
                                                person.user_id,
                                            );
                                    }}
                                    className="min-h-10 rounded-xl border px-3 text-xs font-semibold text-red-500"
                                >
                                    Revoke
                                </button>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </>
    );
}
