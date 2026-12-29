import { Head, Link, router, usePage } from '@inertiajs/react';
import { Mail, Settings, ShieldCheck, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { INDIA_DISPLAY_LOCALE } from '../lib/india-region.mjs';

type StaffMember = {
    user_id: number;
    name: string;
    email: string;
    sender_alias: string | null;
};

type Props = {
    staff: StaffMember[];
    legacyTransport: {
        active: string;
        sender: string;
        loopbackReady: boolean;
        brevoReady: boolean;
    };
    ownerJmapPilotConfigured: boolean;
    platformSubmissionCounts: Record<string, number> | null;
    attachmentSecurity?: {
        storageReady: boolean;
        intakeEnabled: boolean;
        externalDeliveryEnabled: boolean;
        clamdSocketReady: boolean;
        draftFileCount: number;
        draftTotalBytes: number;
    };
    nativeHealth: {
        status: 'verified' | 'blocked' | 'unavailable';
        age_seconds: number | null;
        candidate_pid: number | null;
    };
};

function formatObservationAge(seconds: number): string {
    if (seconds < 60) {
        return `${seconds}s ago`;
    }
    const minutes = Math.floor(seconds / 60);
    const remSeconds = seconds % 60;
    if (minutes < 60) {
        return remSeconds > 0
            ? `${minutes}m ${remSeconds}s ago`
            : `${minutes}m ago`;
    }
    const hours = Math.floor(minutes / 60);
    const remMinutes = minutes % 60;
    return remMinutes > 0 ? `${hours}h ${remMinutes}m ago` : `${hours}h ago`;
}

export default function OperatorMailEngine({
    staff,
    legacyTransport,
    ownerJmapPilotConfigured,
    platformSubmissionCounts,
    attachmentSecurity = {
        storageReady: false,
        intakeEnabled: false,
        externalDeliveryEnabled: false,
        clamdSocketReady: false,
        draftFileCount: 0,
        draftTotalBytes: 0,
    },
    nativeHealth,
}: Props) {
    const page = usePage();
    const [busyAction, setBusyAction] = useState<string | null>(null);
    const busy = busyAction !== null;
    const [staffId, setStaffId] = useState('');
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
        setBusyAction('jmap-check');
        router.post(
            '/operator/mail-engine/connection/check',
            {},
            { preserveScroll: true, onFinish: () => setBusyAction(null) },
        );
    };

    const changeStaff = (action: 'grant' | 'revoke', id: number) => {
        if (busy) return;
        setBusyAction(`${action}-${id}`);
        router.post(
            action === 'grant'
                ? '/operator/mail-engine/staff'
                : '/operator/mail-engine/staff/' + id + '/revoke',
            action === 'grant' ? { target_user_id: id } : {},
            { onFinish: () => setBusyAction(null), preserveScroll: true },
        );
    };

    const updateStaffSenderAlias = (
        targetStaffId: number,
        currentAlias: string | null,
    ) => {
        if (busy) return;
        setBusyAction(`alias-${targetStaffId}`);
        router.post(
            '/operator/mail-engine/staff/' + targetStaffId + '/sender-alias',
            {
                sender_alias:
                    (aliasDrafts[targetStaffId] ?? currentAlias ?? '').trim() ||
                    null,
            },
            { preserveScroll: true, onFinish: () => setBusyAction(null) },
        );
    };

    const healthCardClass =
        nativeHealth.status === 'verified'
            ? 'rounded-xl border border-emerald-500/40 bg-emerald-500/5 p-4'
            : nativeHealth.status === 'blocked'
              ? 'rounded-xl border border-red-500/40 bg-red-500/5 p-4'
              : 'rounded-xl border border-amber-500/40 bg-amber-500/5 p-4';

    const healthDotClass =
        nativeHealth.status === 'verified'
            ? 'size-2.5 shrink-0 rounded-full bg-emerald-400'
            : nativeHealth.status === 'blocked'
              ? 'size-2.5 shrink-0 rounded-full bg-red-400'
              : 'size-2.5 shrink-0 rounded-full bg-amber-400';

    const transportKnown =
        legacyTransport.active === 'loopback' ||
        legacyTransport.active === 'brevo' ||
        legacyTransport.active === 'native';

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
                <section className="bg-card space-y-4 rounded-2xl border p-5">
                    <h2 className="text-lg font-bold">Native runtime health</h2>
                    <p className="text-muted-foreground text-sm">
                        Private process and listener evidence at page load. This
                        is not public mail or restart qualification.
                    </p>
                    <div className={healthCardClass} role="status">
                        <strong className="flex items-center gap-2 text-sm">
                            <span
                                aria-hidden="true"
                                className={healthDotClass}
                            />
                            {nativeHealth.status === 'verified'
                                ? 'Private process and listeners verified'
                                : nativeHealth.status === 'blocked'
                                  ? 'Native health check blocked'
                                  : 'No fresh verified health receipt'}
                        </strong>
                        {nativeHealth.age_seconds !== null && (
                            <p className="text-muted-foreground mt-2 text-xs">
                                Observation age at page load:{' '}
                                {formatObservationAge(nativeHealth.age_seconds)}{' '}
                                (
                                {nativeHealth.age_seconds.toLocaleString(
                                    INDIA_DISPLAY_LOCALE,
                                )}{' '}
                                s)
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
                                setBusyAction('health-refresh');
                                router.reload({
                                    only: ['nativeHealth'],
                                    onFinish: () => setBusyAction(null),
                                });
                            }}
                            className="mt-3 min-h-10 rounded-lg border px-3 text-xs font-semibold disabled:opacity-40"
                        >
                            {busyAction === 'health-refresh'
                                ? 'Refreshing...'
                                : 'Refresh runtime evidence'}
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
                                Current Platform outbound profile
                            </p>
                            <strong className="mt-2 flex items-center gap-2">
                                <span
                                    aria-hidden="true"
                                    className={
                                        transportKnown
                                            ? 'size-2 shrink-0 rounded-full bg-emerald-400'
                                            : 'size-2 shrink-0 rounded-full bg-amber-400'
                                    }
                                />
                                {legacyTransport.active === 'loopback'
                                    ? 'Elite Postfix'
                                    : legacyTransport.active === 'brevo'
                                      ? 'Brevo SMTPS'
                                      : legacyTransport.active === 'native'
                                        ? 'KMJ Native SMTPS'
                                        : 'Paused / unavailable'}
                            </strong>
                            <p className="text-muted-foreground mt-2 text-xs break-all">
                                {legacyTransport.sender ||
                                    'Sender not configured'}
                            </p>
                        </div>
                        <div className="rounded-xl border p-4">
                            <p className="text-muted-foreground text-xs">
                                Native JMAP connection
                            </p>
                            <strong className="mt-2 flex items-center gap-2">
                                <span
                                    aria-hidden="true"
                                    className={
                                        ownerJmapPilotConfigured
                                            ? 'size-2 shrink-0 rounded-full bg-emerald-400'
                                            : 'size-2 shrink-0 rounded-full bg-amber-400'
                                    }
                                />
                                {ownerJmapPilotConfigured
                                    ? 'Native JMAP connected (read/write)'
                                    : 'Not configured'}
                            </strong>
                            <p className="text-muted-foreground mt-2 text-xs">
                                {ownerJmapPilotConfigured
                                    ? 'Owner mailbox sync, actions, Sent copy, and Trash controls are active.'
                                    : 'Configuration is not proof of live mail delivery.'}
                            </p>
                            <button
                                type="button"
                                disabled={busy || !ownerJmapPilotConfigured}
                                onClick={checkConnection}
                                className="mt-3 min-h-10 rounded-lg border px-3 text-xs font-semibold disabled:opacity-40"
                            >
                                {busyAction === 'jmap-check'
                                    ? 'Testing...'
                                    : 'Test owner JMAP connection'}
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
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-bold">
                                Attachments &amp; ClamAV security
                            </h2>
                            <p className="text-muted-foreground text-sm">
                                Storage configuration and ClamAV socket
                                presence. Scanner health and encryption are not
                                verified here.
                            </p>
                        </div>
                        <span
                            className={
                                attachmentSecurity.intakeEnabled &&
                                attachmentSecurity.clamdSocketReady
                                    ? 'inline-flex items-center gap-1.5 rounded-full border border-amber-500/30 bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-300'
                                    : 'inline-flex items-center gap-1.5 rounded-full border border-amber-500/30 bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-300'
                            }
                        >
                            <span
                                aria-hidden="true"
                                className={
                                    attachmentSecurity.intakeEnabled &&
                                    attachmentSecurity.clamdSocketReady
                                        ? 'size-2 rounded-full bg-amber-400'
                                        : 'size-2 rounded-full bg-amber-400'
                                }
                            />
                            {attachmentSecurity.intakeEnabled &&
                            attachmentSecurity.clamdSocketReady
                                ? 'Socket detected - scan unverified'
                                : 'Attention needed'}
                        </span>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-xl border p-3">
                            <p className="text-muted-foreground text-xs">
                                Draft storage table
                            </p>
                            <strong className="mt-1.5 flex items-center gap-2 text-sm">
                                <span
                                    aria-hidden="true"
                                    className={
                                        attachmentSecurity.storageReady
                                            ? 'size-2 shrink-0 rounded-full bg-emerald-400'
                                            : 'size-2 shrink-0 rounded-full bg-red-400'
                                    }
                                />
                                {attachmentSecurity.storageReady
                                    ? 'Storage table present (encryption unverified)'
                                    : 'Migration missing'}
                            </strong>
                        </div>
                        <div className="rounded-xl border p-3">
                            <p className="text-muted-foreground text-xs">
                                Upload intake flag
                            </p>
                            <strong className="mt-1.5 flex items-center gap-2 text-sm">
                                <span
                                    aria-hidden="true"
                                    className={
                                        attachmentSecurity.intakeEnabled
                                            ? 'size-2 shrink-0 rounded-full bg-emerald-400'
                                            : 'size-2 shrink-0 rounded-full bg-amber-400'
                                    }
                                />
                                {attachmentSecurity.intakeEnabled
                                    ? 'Enabled'
                                    : 'Disabled'}
                            </strong>
                        </div>
                        <div className="rounded-xl border p-3">
                            <p className="text-muted-foreground text-xs">
                                External delivery
                            </p>
                            <strong className="mt-1.5 flex items-center gap-2 text-sm">
                                <span
                                    aria-hidden="true"
                                    className={
                                        attachmentSecurity.externalDeliveryEnabled
                                            ? 'size-2 shrink-0 rounded-full bg-emerald-400'
                                            : 'size-2 shrink-0 rounded-full bg-amber-400'
                                    }
                                />
                                {attachmentSecurity.externalDeliveryEnabled
                                    ? 'Configured for loopback (delivery unverified)'
                                    : 'Paused / internal only'}
                            </strong>
                        </div>
                        <div className="rounded-xl border p-3">
                            <p className="text-muted-foreground text-xs">
                                ClamAV daemon socket
                            </p>
                            <strong className="mt-1.5 flex items-center gap-2 text-sm">
                                <span
                                    aria-hidden="true"
                                    className={
                                        attachmentSecurity.clamdSocketReady
                                            ? 'size-2 shrink-0 rounded-full bg-emerald-400'
                                            : 'size-2 shrink-0 rounded-full bg-red-400'
                                    }
                                />
                                {attachmentSecurity.clamdSocketReady
                                    ? 'Socket present (scanner health unverified)'
                                    : 'Socket offline'}
                            </strong>
                        </div>
                    </div>
                    <p className="text-muted-foreground text-xs">
                        Stored draft files:{' '}
                        <strong className="text-foreground tabular-nums">
                            {attachmentSecurity.draftFileCount.toLocaleString(
                                INDIA_DISPLAY_LOCALE,
                            )}
                        </strong>{' '}
                        · Total recorded payload:{' '}
                        <strong className="text-foreground tabular-nums">
                            {(
                                attachmentSecurity.draftTotalBytes /
                                (1024 * 1024)
                            ).toFixed(2)}{' '}
                            MiB
                        </strong>{' '}
                        · Limits: PDF/PNG/JPG/TXT/CSV, max 3 files / 16 MiB per
                        email (8 MiB per file).
                    </p>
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
                            ].map(([key, label]) => {
                                const count =
                                    platformSubmissionCounts[key] ?? 0;
                                const hasIssue =
                                    (key === 'failed' || key === 'blocked') &&
                                    count > 0;
                                return (
                                    <div
                                        key={key}
                                        className={
                                            hasIssue
                                                ? 'rounded-xl border border-red-500/40 bg-red-500/5 p-3'
                                                : 'rounded-xl border p-3'
                                        }
                                    >
                                        <p className="text-muted-foreground text-xs">
                                            {label}
                                        </p>
                                        <strong
                                            className={
                                                hasIssue
                                                    ? 'mt-2 block text-xl text-red-400 tabular-nums'
                                                    : 'mt-2 block text-xl tabular-nums'
                                            }
                                        >
                                            {count.toLocaleString(
                                                INDIA_DISPLAY_LOCALE,
                                            )}
                                        </strong>
                                    </div>
                                );
                            })}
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
                                <UserPlus className="inline size-4" />{' '}
                                {busyAction?.startsWith('grant-')
                                    ? 'Granting...'
                                    : 'Grant'}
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
                                            className="min-h-11 self-end rounded-xl border px-3 text-xs font-semibold disabled:opacity-40"
                                        >
                                            {busyAction ===
                                            `alias-${person.user_id}`
                                                ? 'Saving...'
                                                : 'Save alias'}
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
                                    className="min-h-10 rounded-xl border px-3 text-xs font-semibold text-red-500 disabled:opacity-40"
                                >
                                    {busyAction === `revoke-${person.user_id}`
                                        ? 'Revoking...'
                                        : 'Revoke'}
                                </button>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </>
    );
}
