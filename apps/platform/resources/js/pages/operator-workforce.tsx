import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import OperatorModuleNavigation from '@/components/operator-module-navigation';

type Review = {
    id: number;
    starts_on: string;
    ends_on: string;
    staff_name: string;
    revision: number;
};

const button =
    'rounded-lg border border-white/20 px-3 py-2 text-sm font-semibold hover:bg-white/10 disabled:opacity-50';

function ReviewRow({ row }: { row: Review }) {
    const [confirming, setConfirming] = useState<
        'approved' | 'rejected' | null
    >(null);
    const form = useForm({ revision: row.revision });

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 py-4">
            <div className="min-w-0 wrap-anywhere">
                <strong>{row.staff_name}</strong>
                <p className="text-sm text-slate-400">
                    {row.starts_on} – {row.ends_on} IST
                </p>
            </div>
            {confirming ? (
                <div className="flex flex-wrap gap-2">
                    <button
                        className={button}
                        disabled={form.processing}
                        onClick={() => {
                            form.transform((data) => ({
                                ...data,
                                decision: confirming,
                            }));
                            form.post(
                                '/operator/staff/workforce/leave/' +
                                    row.id +
                                    '/review',
                                {
                                    preserveScroll: true,
                                    onFinish: () => setConfirming(null),
                                },
                            );
                        }}
                    >
                        Confirm{' '}
                        {confirming === 'approved' ? 'approval' : 'rejection'}
                    </button>
                    <button
                        className={button}
                        disabled={form.processing}
                        onClick={() => setConfirming(null)}
                    >
                        Keep pending
                    </button>
                </div>
            ) : (
                <div className="flex gap-2">
                    <button
                        className={button}
                        onClick={() => setConfirming('approved')}
                    >
                        Approve
                    </button>
                    <button
                        className={button}
                        onClick={() => setConfirming('rejected')}
                    >
                        Reject
                    </button>
                </div>
            )}
        </li>
    );
}

export default function WorkforceReview({ queue }: { queue: Review[] }) {
    return (
        <>
            <Head title="Staff leave review" />
            <div className="owner-admin-page kmj-admin-shell flex flex-col gap-5">
                <OperatorModuleNavigation active="staff" />
                <header className="owner-admin-hero kmj-admin-hero">
                    <h1>Staff leave review</h1>
                    <p>Review pending leave requests. Dates are in IST.</p>
                    <Link className={button} href="/operator/staff">
                        Staff directory
                    </Link>
                </header>
                <section className="kmj-admin-metric rounded-xl border p-5">
                    <h2 className="mb-3 text-lg font-bold">Pending requests</h2>
                    <ul>
                        {queue.map((row) => (
                            <ReviewRow
                                key={row.id + '-' + row.revision}
                                row={row}
                            />
                        ))}
                    </ul>
                    {!queue.length && <p>No pending requests.</p>}
                    <p className="mt-3 text-sm text-slate-400">
                        Oldest 50 requests. Decisions are final for each
                        revision.
                    </p>
                </section>
            </div>
        </>
    );
}
