import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import OperatorModuleNavigation from '@/components/operator-module-navigation';

type Statement = {
    id: number;
    staff_name: string;
    staff_user_id: number;
    period: string;
    currency: string;
    gross_minor: number;
    deduction_minor: number;
    net_minor: number;
    status: string;
    revision: number;
};

type Props = {
    staff: { id: number; name: string }[];
    statements: Statement[];
    current_period: string;
};

const field = 'rounded-lg border border-white/20 bg-black/20 px-3 py-2 text-sm';
const button =
    'rounded-lg border border-white/20 px-3 py-2 text-sm font-semibold hover:bg-white/10 disabled:opacity-50';
const money = (minor: number) =>
    new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
    }).format(minor / 100);

function Draft({
    staff,
    current_period,
}: Pick<Props, 'staff' | 'current_period'>) {
    const form = useForm({
        staff_user_id: '',
        period: current_period,
        gross_minor: '',
        deduction_minor: '0',
    });

    return (
        <form
            className="grid gap-3 sm:grid-cols-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.post('/operator/payroll/drafts', {
                    onSuccess: () => form.reset(),
                });
            }}
        >
            <label className="grid gap-1 text-sm">
                Active staff member
                <select
                    className={field}
                    required
                    value={form.data.staff_user_id}
                    onChange={(e) =>
                        form.setData('staff_user_id', e.target.value)
                    }
                >
                    <option value="">Select staff</option>
                    {staff.map((member) => (
                        <option key={member.id} value={member.id}>
                            {member.name} (ID {member.id})
                        </option>
                    ))}
                </select>
            </label>
            <label className="grid gap-1 text-sm">
                Statement period
                <input
                    className={field}
                    type="month"
                    required
                    min="2000-01"
                    max={current_period}
                    value={form.data.period}
                    onChange={(e) => form.setData('period', e.target.value)}
                />
            </label>
            <label className="grid gap-1 text-sm">
                Gross amount (paise)
                <input
                    className={field}
                    type="number"
                    required
                    min={0}
                    max={100000000}
                    step={1}
                    value={form.data.gross_minor}
                    onChange={(e) =>
                        form.setData('gross_minor', e.target.value)
                    }
                />
            </label>
            <label className="grid gap-1 text-sm">
                Deduction (paise)
                <input
                    className={field}
                    type="number"
                    required
                    min={0}
                    max={form.data.gross_minor || 0}
                    step={1}
                    value={form.data.deduction_minor}
                    onChange={(e) =>
                        form.setData('deduction_minor', e.target.value)
                    }
                />
            </label>
            <p className="text-sm sm:col-span-2">
                100 paise = ₹1. Verify gross and deduction before saving.
            </p>
            <button
                className={button}
                disabled={form.processing || staff.length === 0}
            >
                Save private draft
            </button>
            {form.hasErrors && (
                <p
                    role="alert"
                    className="text-sm text-amber-300 sm:col-span-2"
                >
                    {Object.values(form.errors).join(' ')}
                </p>
            )}
        </form>
    );
}

function StatementRow({ statement }: { statement: Statement }) {
    const [confirming, setConfirming] = useState(false);
    const form = useForm({ revision: statement.revision });

    return (
        <li className="grid gap-3 border-t border-white/10 py-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <strong>
                    {statement.staff_name} (ID {statement.staff_user_id})
                </strong>
                <span className="capitalize">
                    {statement.period} · {statement.status}
                </span>
            </div>
            <dl className="grid gap-2 text-sm sm:grid-cols-3">
                <div>
                    <dt>Gross</dt>
                    <dd>{money(statement.gross_minor)}</dd>
                </div>
                <div>
                    <dt>Deduction</dt>
                    <dd>{money(statement.deduction_minor)}</dd>
                </div>
                <div>
                    <dt>Net</dt>
                    <dd>{money(statement.net_minor)}</dd>
                </div>
            </dl>
            {statement.status === 'draft' &&
                (confirming ? (
                    <div className="flex flex-wrap items-center gap-2">
                        <p className="w-full text-sm">
                            Publish this statement to this staff member? It will
                            become immutable. No payment will be initiated.
                        </p>
                        <button
                            className={button}
                            disabled={form.processing}
                            onClick={() =>
                                form.post(
                                    '/operator/payroll/drafts/' +
                                        statement.id +
                                        '/publish',
                                    { onFinish: () => setConfirming(false) },
                                )
                            }
                        >
                            Confirm publication
                        </button>
                        <button
                            className={button}
                            disabled={form.processing}
                            onClick={() => setConfirming(false)}
                        >
                            Cancel
                        </button>
                    </div>
                ) : (
                    <button
                        className={button + ' justify-self-start'}
                        onClick={() => setConfirming(true)}
                    >
                        Review and publish
                    </button>
                ))}
            {form.hasErrors && (
                <p role="alert" className="text-sm text-amber-300">
                    {Object.values(form.errors).join(' ')}
                </p>
            )}
        </li>
    );
}

export default function Payroll({ staff, statements, current_period }: Props) {
    return (
        <>
            <Head title="Staff payroll statements" />
            <main className="owner-admin-page kmj-admin-shell flex flex-col gap-5">
                <OperatorModuleNavigation active="staff" />
                <header className="owner-admin-hero kmj-admin-hero">
                    <h1>Staff payroll statements</h1>
                    <p>
                        Record and publish private payslips. This workspace does
                        not calculate statutory deductions or execute payments.
                    </p>
                    <Link
                        className={button + ' inline-block'}
                        href="/operator/staff"
                    >
                        Staff directory
                    </Link>
                </header>
                <section className="kmj-admin-metric grid gap-4 rounded-xl border p-5">
                    <h2 className="text-lg font-bold">New statement draft</h2>
                    {!staff.length && <p>No eligible active staff members.</p>}
                    <Draft staff={staff} current_period={current_period} />
                </section>
                <section className="kmj-admin-metric rounded-xl border p-5">
                    <h2 className="text-lg font-bold">Recent statements</h2>
                    <p className="mb-3 text-sm">
                        Showing up to 100 recent records.
                    </p>
                    <ul>
                        {statements.map((statement) => (
                            <StatementRow
                                key={statement.id + '-' + statement.revision}
                                statement={statement}
                            />
                        ))}
                    </ul>
                    {!statements.length && <p>No recorded statements yet.</p>}
                </section>
            </main>
        </>
    );
}
