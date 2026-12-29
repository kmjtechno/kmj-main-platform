import { Head, Link, useForm } from '@inertiajs/react';

type Attendance = {
    work_date: string;
    checked_in_at: string;
    checked_out_at: string | null;
    revision: number;
};

type Leave = {
    id: number;
    starts_on: string;
    ends_on: string;
    status: 'pending' | 'approved' | 'rejected' | 'cancelled';
    revision: number;
};

type Props = {
    calendar_day: string;
    today: Attendance | null;
    attendance: Attendance[];
    leaves: Leave[];
};

const button =
    'rounded-lg border px-3 py-2 text-sm font-semibold hover:bg-muted disabled:opacity-50';
const field = 'rounded-lg border bg-background px-3 py-2 text-sm';

function AttendanceAction({ today }: { today: Attendance | null }) {
    const form = useForm({ revision: today?.revision ?? 1 });

    if (today?.checked_out_at) {
        return <p>Attendance completed for today.</p>;
    }

    return (
        <button
            type="button"
            className={button}
            disabled={form.processing}
            onClick={() =>
                form.post(
                    today
                        ? '/staff/workforce/check-out'
                        : '/staff/workforce/check-in',
                    { preserveScroll: true },
                )
            }
        >
            {today ? 'Check out' : 'Check in'}
        </button>
    );
}

function LeaveForm() {
    const form = useForm({ starts_on: '', ends_on: '' });

    return (
        <form
            className="grid gap-3 sm:grid-cols-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/staff/workforce/leave', {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <label className="grid gap-1 text-sm">
                First day of leave
                <input
                    className={field}
                    type="date"
                    required
                    value={form.data.starts_on}
                    onChange={(event) =>
                        form.setData('starts_on', event.target.value)
                    }
                />
                {form.errors.starts_on && (
                    <span role="alert">{form.errors.starts_on}</span>
                )}
            </label>
            <label className="grid gap-1 text-sm">
                Last day of leave
                <input
                    className={field}
                    type="date"
                    required
                    min={form.data.starts_on || undefined}
                    value={form.data.ends_on}
                    onChange={(event) =>
                        form.setData('ends_on', event.target.value)
                    }
                />
                {form.errors.ends_on && (
                    <span role="alert">{form.errors.ends_on}</span>
                )}
            </label>
            <button
                className={button + ' sm:col-span-2'}
                disabled={form.processing}
            >
                Request leave
            </button>
        </form>
    );
}

function LeaveRow({ leave }: { leave: Leave }) {
    const form = useForm({ revision: leave.revision });

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 border-t py-3">
            <div>
                <p>
                    {leave.starts_on} – {leave.ends_on}
                </p>
                <p className="text-muted-foreground text-sm capitalize">
                    {leave.status}
                </p>
            </div>
            {leave.status === 'pending' && (
                <button
                    type="button"
                    className={button}
                    disabled={form.processing}
                    onClick={() =>
                        form.post(
                            '/staff/workforce/leave/' + leave.id + '/cancel',
                            { preserveScroll: true },
                        )
                    }
                >
                    Cancel request
                </button>
            )}
        </li>
    );
}

export default function Workforce({
    calendar_day,
    today,
    attendance,
    leaves,
}: Props) {
    return (
        <>
            <Head title="My attendance and leave" />
            <div className="mx-auto grid w-full max-w-4xl gap-5 p-5">
                <header>
                    <Link
                        href="/staff/membership"
                        className="text-sm underline"
                    >
                        Staff membership
                    </Link>
                    <h1 className="mt-2 text-2xl font-bold">
                        My attendance and leave
                    </h1>
                    <p className="text-muted-foreground text-sm">
                        Dates and times are in IST. Leave decisions are made by
                        the platform owner.
                    </p>
                </header>
                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="text-lg font-bold">
                        Today · {calendar_day}
                    </h2>
                    {today ? (
                        <dl className="grid gap-2 text-sm sm:grid-cols-2">
                            <div>
                                <dt>Checked in</dt>
                                <dd>{today.checked_in_at} IST</dd>
                            </div>
                            <div>
                                <dt>Checked out</dt>
                                <dd>
                                    {today.checked_out_at
                                        ? today.checked_out_at + ' IST'
                                        : 'Not yet'}
                                </dd>
                            </div>
                        </dl>
                    ) : (
                        <p>No attendance recorded for today.</p>
                    )}
                    <AttendanceAction
                        key={calendar_day + '-' + (today?.revision ?? 0)}
                        today={today}
                    />
                </section>
                <section className="grid gap-4 rounded-xl border p-5">
                    <h2 className="text-lg font-bold">Leave requests</h2>
                    <LeaveForm />
                    <ul>
                        {leaves.map((leave) => (
                            <LeaveRow
                                key={leave.id + '-' + leave.revision}
                                leave={leave}
                            />
                        ))}
                    </ul>
                    {!leaves.length && <p>No leave requests.</p>}
                    <p className="text-muted-foreground text-xs">
                        Up to 30 records, pending requests shown first.
                    </p>
                </section>
                <section className="grid gap-3 rounded-xl border p-5">
                    <h2 className="text-lg font-bold">Recent attendance</h2>
                    {attendance.map((row) => (
                        <div
                            className="grid gap-1 border-t py-3 text-sm sm:grid-cols-3"
                            key={row.work_date}
                        >
                            <strong>{row.work_date}</strong>
                            <span>In: {row.checked_in_at} IST</span>
                            <span>
                                Out: {row.checked_out_at ?? 'Not recorded'}
                            </span>
                        </div>
                    ))}
                    {!attendance.length && <p>No attendance history.</p>}
                    <p className="text-muted-foreground text-xs">
                        Up to 30 records.
                    </p>
                </section>
            </div>
        </>
    );
}
