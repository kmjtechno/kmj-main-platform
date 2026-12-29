import { Head, Link, useForm } from '@inertiajs/react';
import OperatorModuleNavigation from '@/components/operator-module-navigation';

type Portal = 'owner' | 'staff' | 'buyer';
type CaseRow = { id: string; order_id: string; status: string };
type CaseDetail = CaseRow & {
    revision: number;
    summary: string;
    order_status: string;
    assignee_user_id?: number | null;
    history: {
        revision: number;
        action: string;
        from_status: string | null;
        to_status: string;
        created_at: string;
    }[];
};
type Assignee = { id: number; name: string; department: string };
type Props = {
    portal: Portal;
    cases: {
        data: CaseRow[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    selected: CaseDetail | null;
    order: { id: string; status: string } | null;
    requestKey: string | null;
    assignees: Assignee[];
};

const button =
    'rounded-lg border px-4 py-2 text-sm font-semibold hover:opacity-80 disabled:opacity-50';
const field =
    'bg-background text-foreground rounded-lg border px-3 py-2 text-sm';

function OpenCase({
    order,
    requestKey,
}: {
    order: string;
    requestKey: string;
}) {
    const form = useForm({ case_id: requestKey, summary: '' });

    return (
        <form
            className="grid gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/customer/orders/' + order + '/support-cases');
            }}
        >
            <h2 className="font-bold">Open a support case</h2>
            <p className="text-sm">Order {order}</p>
            <label className="grid gap-1 text-sm">
                Describe the issue
                <textarea
                    required
                    maxLength={1500}
                    rows={5}
                    className={field}
                    value={form.data.summary}
                    onChange={(event) =>
                        form.setData('summary', event.target.value)
                    }
                />
            </label>
            <p className="text-sm">
                Do not include passwords, payment details or credentials.
            </p>
            {form.hasErrors && (
                <p role="alert" className="text-sm text-amber-500">
                    {Object.values(form.errors).join(' ')}
                </p>
            )}
            <button className={button} disabled={form.processing}>
                Submit case
            </button>
        </form>
    );
}

function CaseActions({
    base,
    portal,
    selected,
    assignees,
}: {
    base: string;
    portal: Portal;
    selected: CaseDetail;
    assignees: Assignee[];
}) {
    const assignment = useForm({
        revision: selected.revision,
        assignee_id: String(selected.assignee_user_id ?? ''),
    });
    const action = useForm({ revision: selected.revision });

    return (
        <div className="grid gap-3">
            {portal === 'owner' && (
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        assignment.post(base + '/' + selected.id + '/assign');
                    }}
                >
                    <label className="grid grow gap-1 text-sm">
                        Active staff
                        <select
                            required
                            className={field}
                            value={assignment.data.assignee_id}
                            onChange={(event) =>
                                assignment.setData(
                                    'assignee_id',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="">Select a staff member</option>
                            {assignees.map((person) => (
                                <option key={person.id} value={person.id}>
                                    {person.name} · {person.department}
                                </option>
                            ))}
                        </select>
                    </label>
                    <button className={button} disabled={assignment.processing}>
                        Assign case
                    </button>
                    {assignment.hasErrors && (
                        <p
                            role="alert"
                            className="w-full text-sm text-amber-500"
                        >
                            {Object.values(assignment.errors).join(' ')}
                        </p>
                    )}
                </form>
            )}
            <div className="flex flex-wrap gap-2">
                {selected.status === 'assigned' && (
                    <button
                        className={button}
                        disabled={action.processing}
                        onClick={() => {
                            action.transform((data) => ({
                                ...data,
                                action: 'escalate',
                            }));
                            action.post(
                                base + '/' + selected.id + '/transition',
                            );
                        }}
                    >
                        Escalate to owner
                    </button>
                )}
                <button
                    className={button}
                    disabled={action.processing}
                    onClick={() => {
                        if (!window.confirm('Close this case permanently?')) {
                            return;
                        }
                        action.transform((data) => ({
                            ...data,
                            action: 'close',
                        }));
                        action.post(base + '/' + selected.id + '/transition');
                    }}
                >
                    Close case
                </button>
            </div>
            {action.hasErrors && (
                <p role="alert" className="text-sm text-amber-500">
                    {Object.values(action.errors).join(' ')}
                </p>
            )}
        </div>
    );
}

export default function SupportCases({
    portal,
    cases,
    selected,
    order,
    requestKey,
    assignees,
}: Props) {
    const base =
        portal === 'owner'
            ? '/operator/support-cases'
            : portal === 'staff'
              ? '/staff/support-cases'
              : '/customer/support-cases';
    const panel =
        portal === 'owner'
            ? 'kmj-admin-metric rounded-xl border p-5'
            : 'bg-card rounded-xl border p-5';

    return (
        <>
            <Head title="Support cases" />
            <div
                className={
                    portal === 'owner'
                        ? 'owner-admin-page kmj-admin-shell flex flex-col gap-5'
                        : 'flex flex-col gap-5 p-4 sm:p-6'
                }
            >
                {portal === 'owner' && (
                    <OperatorModuleNavigation active="support" />
                )}
                <header
                    className={
                        portal === 'owner'
                            ? 'owner-admin-hero kmj-admin-hero'
                            : 'bg-card rounded-xl border p-5'
                    }
                >
                    <h1 className="text-2xl font-bold">Support cases</h1>
                    <p className="text-sm">
                        {portal === 'owner'
                            ? 'Review order-linked cases and manage assignments.'
                            : portal === 'staff'
                              ? 'Your current case assignments.'
                              : 'Track your purchase-related support requests.'}
                    </p>
                    {portal === 'buyer' && (
                        <Link className="text-sm underline" href="/purchase">
                            Back to purchase center
                        </Link>
                    )}
                </header>
                <div className="grid gap-5 xl:grid-cols-[1fr_1.4fr]">
                    <section className={panel}>
                        <h2 className="mb-3 font-bold">Cases</h2>
                        {!cases.data.length && (
                            <p className="text-sm">
                                No accessible cases on this page.
                            </p>
                        )}
                        <ul className="grid gap-2">
                            {cases.data.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        href={base + '/' + item.id}
                                        aria-current={
                                            selected?.id === item.id
                                                ? 'page'
                                                : undefined
                                        }
                                        className="block rounded-lg border p-3 text-sm hover:opacity-80"
                                    >
                                        <strong className="capitalize">
                                            {item.status}
                                        </strong>
                                        <p>Case {item.id.slice(0, 8)}</p>
                                        <p>Order {item.order_id.slice(0, 8)}</p>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        <nav
                            className="mt-3 flex gap-2"
                            aria-label="Case pages"
                        >
                            {cases.prev_page_url && (
                                <Link
                                    className={button}
                                    href={cases.prev_page_url}
                                >
                                    Previous
                                </Link>
                            )}
                            {cases.next_page_url && (
                                <Link
                                    className={button}
                                    href={cases.next_page_url}
                                >
                                    Next
                                </Link>
                            )}
                        </nav>
                    </section>
                    <section className={panel + ' grid content-start gap-4'}>
                        {order && requestKey ? (
                            <OpenCase
                                key={requestKey}
                                order={order.id}
                                requestKey={requestKey}
                            />
                        ) : selected ? (
                            <>
                                <h2 className="font-bold">
                                    Case {selected.id.slice(0, 8)}
                                </h2>
                                <p className="text-sm">
                                    <strong className="capitalize">
                                        {selected.status}
                                    </strong>{' '}
                                    · Revision {selected.revision}
                                </p>
                                <p className="text-sm wrap-anywhere">
                                    Order {selected.order_id} ·{' '}
                                    {selected.order_status}
                                </p>
                                <p className="rounded-lg border p-3 text-sm wrap-anywhere whitespace-pre-wrap">
                                    {selected.summary}
                                </p>
                                {portal !== 'buyer' &&
                                    selected.status !== 'closed' && (
                                        <CaseActions
                                            key={
                                                selected.id +
                                                '-' +
                                                selected.revision
                                            }
                                            base={base}
                                            portal={portal}
                                            selected={selected}
                                            assignees={assignees}
                                        />
                                    )}
                                <section>
                                    <h3 className="mb-2 font-bold">History</h3>
                                    <ul className="grid gap-2">
                                        {selected.history.map((item) => (
                                            <li
                                                key={item.revision}
                                                className="rounded-lg border p-2 text-sm"
                                            >
                                                <span className="capitalize">
                                                    {item.action}
                                                </span>{' '}
                                                · {item.to_status} · Revision{' '}
                                                {item.revision}
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            </>
                        ) : (
                            <p className="text-sm">
                                Select a case to view details.
                            </p>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}
