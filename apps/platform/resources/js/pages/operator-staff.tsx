import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import OperatorModuleNavigation from '@/components/operator-module-navigation';

type Member = {
    user_id: number;
    name: string;
    email: string;
    department: string;
    revision: number;
    expiry: string;
    status: 'invited' | 'active' | 'suspended' | 'expired' | 'revoked';
};

type EventRow = {
    id: number;
    actor: string;
    subject: string;
    action: string;
    created_at: string;
    department: string;
    revision: number;
};

type Props = {
    members: {
        data: Member[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    events: EventRow[];
    query: string;
};

const field = 'rounded-lg border border-white/20 bg-black/20 px-3 py-2 text-sm';
const button =
    'rounded-lg border border-white/20 px-3 py-2 text-sm font-semibold hover:bg-white/10 disabled:opacity-50';

function Invitation({ member }: { member?: Member }) {
    const form = useForm({
        action: 'invite',
        email: member?.email ?? '',
        revision: member?.revision ?? 0,
        department: member?.department ?? '',
        days: '30',
    });
    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/operator/staff', { onSuccess: () => form.reset() });
            }}
        >
            <label className="grid grow gap-1 text-sm">
                Verified account email
                <input
                    className={field}
                    type="email"
                    required
                    readOnly={Boolean(member)}
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                />
            </label>
            <label className="grid grow gap-1 text-sm">
                Department
                <input
                    className={field}
                    required
                    maxLength={80}
                    value={form.data.department}
                    onChange={(e) => form.setData('department', e.target.value)}
                />
            </label>
            <label className="grid gap-1 text-sm">
                Valid days
                <input
                    className={field}
                    type="number"
                    min={1}
                    max={365}
                    required
                    value={form.data.days}
                    onChange={(e) => form.setData('days', e.target.value)}
                />
            </label>
            <button
                disabled={form.processing}
                className="rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white hover:bg-red-700"
            >
                {member ? 'Invite again' : 'Create invitation'}
            </button>
            {form.hasErrors && (
                <p role="alert" className="w-full text-sm text-amber-300">
                    {Object.values(form.errors).join(' ')}
                </p>
            )}
        </form>
    );
}

function StaffRow({ member }: { member: Member }) {
    const [confirming, setConfirming] = useState('');
    const form = useForm({
        user_id: member.user_id,
        revision: member.revision,
    });
    const status = member.status;
    const actions =
        status === 'active'
            ? ['suspend', 'revoke']
            : status === 'suspended'
              ? ['resume', 'revoke']
              : status === 'invited'
                ? ['revoke']
                : [];
    return (
        <li className="flex flex-wrap items-center gap-4 border-t border-white/10 py-4">
            <div className="min-w-0 grow wrap-anywhere">
                <strong>{member.name}</strong>
                <p className="text-sm text-slate-400">{member.email}</p>
            </div>
            <div className="min-w-0 grow text-sm wrap-anywhere">
                <p>
                    {member.department} ·{' '}
                    <strong className="capitalize">{status}</strong>
                </p>
                <p className="text-slate-400">Expires {member.expiry} IST</p>
            </div>
            {actions.length === 0 ? (
                <details className="w-full">
                    <summary className="cursor-pointer text-sm">
                        New invitation
                    </summary>
                    <Invitation member={member} />
                </details>
            ) : confirming ? (
                <div className="flex flex-wrap items-center gap-2">
                    <button
                        className={button}
                        disabled={form.processing}
                        onClick={() => {
                            form.transform((data) => ({
                                ...data,
                                action: confirming,
                            }));
                            form.post('/operator/staff', {
                                preserveScroll: true,
                                onFinish: () => setConfirming(''),
                            });
                        }}
                    >
                        Confirm {confirming} · {member.name}
                    </button>
                    <button
                        className={button}
                        onClick={() => setConfirming('')}
                    >
                        Cancel
                    </button>
                </div>
            ) : (
                <div className="flex gap-2">
                    {actions.map((action) => (
                        <button
                            key={action}
                            className={button + ' capitalize'}
                            onClick={() => setConfirming(action)}
                        >
                            {action}
                        </button>
                    ))}
                </div>
            )}
        </li>
    );
}

export default function Staff({ members, events, query }: Props) {
    return (
        <>
            <Head title="Staff directory" />
            <div className="owner-admin-page kmj-admin-shell flex flex-col gap-5">
                <OperatorModuleNavigation active="staff" />
                <header className="owner-admin-hero kmj-admin-hero">
                    <h1>Staff directory</h1>
                    <Link className={button} href="/operator/payroll">
                        Payroll statements
                    </Link>
                    <p>
                        Manage internal memberships. Mailbox access and billing
                        permissions are managed separately.
                    </p>
                    <Link className={button} href="/operator/staff/workforce">
                        Review staff leave
                    </Link>
                </header>
                <section className="kmj-admin-metric grid gap-4 rounded-xl border p-5">
                    <h2 className="text-lg font-bold">Invite a colleague</h2>
                    <p className="text-sm">
                        Invitations are available in the signed-in account at
                        /staff/membership. No email is sent. Validity starts
                        today.
                    </p>
                    <Invitation />
                </section>
                <section className="kmj-admin-metric rounded-xl border p-5">
                    <form
                        action="/operator/staff"
                        method="get"
                        className="mb-4 flex flex-wrap gap-2"
                    >
                        <input
                            name="q"
                            defaultValue={query}
                            maxLength={80}
                            className={field + ' grow'}
                            aria-label="Search staff"
                            placeholder="Exact name, email or department"
                        />
                        <button className={button}>Search</button>
                        {query && (
                            <Link className={button} href="/operator/staff">
                                Clear
                            </Link>
                        )}
                    </form>
                    <ul>
                        {members.data.map((member) => (
                            <StaffRow
                                key={member.user_id + '-' + member.revision}
                                member={member}
                            />
                        ))}
                    </ul>
                    {!members.data.length && (
                        <p>
                            {query
                                ? 'No match. Try the full email address.'
                                : 'No staff memberships yet.'}
                        </p>
                    )}
                    <nav aria-label="Member pages" className="flex gap-2">
                        {members.prev_page_url && (
                            <Link
                                className={button}
                                href={members.prev_page_url}
                            >
                                Previous
                            </Link>
                        )}
                        {members.next_page_url && (
                            <Link
                                className={button}
                                href={members.next_page_url}
                            >
                                Next
                            </Link>
                        )}
                    </nav>
                </section>
                <section className="kmj-admin-metric rounded-xl border p-5">
                    <h2 className="mb-3 text-lg font-bold">
                        Latest 25 changes · All staff
                    </h2>
                    {!events.length && <p>No membership changes yet.</p>}
                    {events.map((item) => (
                        <div
                            key={item.id}
                            className="flex flex-wrap justify-between gap-2 border-t border-white/10 py-3 text-sm"
                        >
                            <span>
                                {item.actor} · {item.action} · {item.subject} ·{' '}
                                {item.department}
                            </span>
                            <span className="text-slate-400">
                                {item.created_at} IST · v{item.revision}
                            </span>
                        </div>
                    ))}
                </section>
            </div>
        </>
    );
}
