import { Head, Link } from '@inertiajs/react';

type Statement = {
    id: number;
    period: string;
    currency: string;
    gross_minor: number;
    deduction_minor: number;
    net_minor: number;
};

const money = (minor: number) =>
    new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
    }).format(minor / 100);

export default function StaffPayslips({
    statements,
}: {
    statements: Statement[];
}) {
    return (
        <>
            <Head title="My payslips" />
            <main className="mx-auto my-8 grid w-full max-w-3xl gap-4 px-4">
                <header className="grid gap-2">
                    <h1 className="text-2xl font-bold">My payslips</h1>
                    <p>Only your published payroll statements are shown.</p>
                    <Link className="underline" href="/staff/membership">
                        Staff membership
                    </Link>
                </header>
                <ul className="grid gap-3">
                    {statements.map((statement) => (
                        <li
                            key={statement.id}
                            className="grid gap-3 rounded-xl border p-5"
                        >
                            <h2 className="font-bold">{statement.period}</h2>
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
                            <a
                                className="justify-self-start rounded-lg border px-4 py-2 font-semibold"
                                href={
                                    '/staff/payslips/' +
                                    statement.id +
                                    '/download'
                                }
                            >
                                Download PDF
                            </a>
                        </li>
                    ))}
                </ul>
                {!statements.length && (
                    <p className="rounded-xl border p-5">
                        You have no published payslips yet.
                    </p>
                )}
            </main>
        </>
    );
}
