import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CalendarClock,
    Inbox,
    LockKeyhole,
    RotateCcw,
} from 'lucide-react';
import OperatorModuleNavigation from '@/components/operator-module-navigation';
import { priceLines, type PricePlan } from '@/lib/price-labels';

type Labels = Record<string, string>;
type Desk = {
    stages: Labels;
    intents: Labels;
    timelines: Labels;
    sources: Labels;
    rows: Enquiry[];
    filters: { stage?: string | null; intent?: string | null };
    total: number;
    counts: Record<string, number>;
    channels: Record<string, number>;
    previous: string | null;
    next: string | null;
    conflict: string | null;
    saved: string | null;
};

type Enquiry = {
    id: string;
    revision: number;
    received: string;
    name: string;
    email: string;
    country: string;
    details: string;
    product: string;
    slug: string | null;
    lifecycle: string | null;
    reference: string | null;
    plans: PricePlan[];
    stage: string;
    intent: string;
    source: string;
    timeline: string;
    follow_up: string | null;
    due: string | null;
    scope: string | null;
    estimate: string | number | null;
    currency: string;
    suggestion: string | null;
};

const root = '/operator/sales';
const panel = 'bg-card min-w-0 rounded-2xl border p-5';
const input =
    'mt-2 block min-h-11 w-full min-w-0 rounded-lg border px-3 py-2 text-base font-normal';
const action =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-red-600 px-5 text-sm font-bold text-white disabled:opacity-60';
const link =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border px-4 text-sm font-semibold hover:bg-white/5';

function options(items: Labels) {
    return Object.entries(items).map(([value, label]) => (
        <option key={value} value={value}>
            {label}
        </option>
    ));
}

function FollowUp({ row, stages }: { row: Enquiry; stages: Labels }) {
    const form = useForm({
        revision: row.revision,
        stage: row.stage,
        follow_up: row.follow_up ?? '',
        scope: row.scope ?? '',
        estimate: String(row.estimate ?? ''),
        currency: row.currency,
    });
    const proposal = form.data.stage === 'proposal';
    return (
        <form
            className="grid min-w-0 content-start gap-4 text-sm font-semibold sm:grid-cols-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.put(root + '/' + row.id, {
                    preserveScroll: (page) => !page.props.conflict,
                    errorBag: row.id,
                });
            }}
        >
            <label className="min-w-0">
                Stage
                <select
                    className={input}
                    value={form.data.stage}
                    onChange={(e) => form.setData('stage', e.target.value)}
                >
                    {options(stages)}
                </select>
            </label>
            <label>
                Follow-up date · IST
                <input
                    type="date"
                    className={input}
                    disabled={form.data.stage === 'closed'}
                    value={form.data.follow_up}
                    onChange={(e) => form.setData('follow_up', e.target.value)}
                />
            </label>
            <label className="sm:col-span-2">
                Private scope and next step
                <textarea
                    className={input}
                    rows={4}
                    maxLength={1500}
                    required={proposal}
                    value={form.data.scope}
                    placeholder="Deliverables, exclusions and next steps"
                    onChange={(e) => form.setData('scope', e.target.value)}
                />
            </label>
            <label>
                Draft currency
                <select
                    className={input}
                    value={form.data.currency}
                    onChange={(event) => {
                        form.setData({
                            ...form.data,
                            currency: event.target.value,
                            estimate: '',
                        });
                    }}
                >
                    <option value="INR">INR</option>
                    <option value="USD">USD</option>
                </select>
            </label>
            <label>
                Draft estimate · {form.data.currency} before tax
                <input
                    className={input}
                    type="number"
                    min={1}
                    max={999999999}
                    required={proposal}
                    value={form.data.estimate}
                    onChange={(e) => form.setData('estimate', e.target.value)}
                />
            </label>
            <p className="text-muted-foreground text-xs leading-5 font-normal sm:col-span-2">
                Proposals require a scope and estimate. Saving sends no message
                and creates no order.
            </p>
            {form.hasErrors && (
                <div role="alert" className="text-red-300 sm:col-span-2">
                    {Object.entries(form.errors).map(([field, error]) => (
                        <p key={field}>{error}</p>
                    ))}
                </div>
            )}
            <button
                className={action + ' sm:col-span-2'}
                type="submit"
                disabled={form.processing}
            >
                <LockKeyhole size={16} aria-hidden="true" />
                {form.processing ? 'Saving…' : 'Save privately'}
            </button>
        </form>
    );
}

export default function OperatorSales({
    rows,
    total,
    stages,
    counts,
    channels,
    filters,
    intents,
    timelines,
    sources,
    previous,
    next,
    conflict,
    saved,
}: Desk) {
    const filtered = Boolean(filters.stage || filters.intent || previous);
    return (
        <>
            <Head title="Sales enquiries" />
            <div className="owner-admin-page kmj-admin-shell flex flex-col">
                <OperatorModuleNavigation active="sales" />
                <header className="owner-admin-hero kmj-admin-hero flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <div className="mb-2 flex items-center gap-2 text-xs font-bold tracking-wider text-red-400 uppercase">
                            <LockKeyhole size={14} aria-hidden="true" />
                            Owner only · Business
                        </div>
                        <h1>Sales enquiries</h1>
                        <p className="mt-2 text-sm">
                            Due follow-ups come first, then new requests with a
                            30-day timeline. Verify the sender before sharing
                            private information.
                        </p>
                    </div>
                    <Link className={link} href="/operator/website">
                        Website controls
                        <ArrowRight size={16} aria-hidden="true" />
                    </Link>
                </header>
                {conflict && (
                    <p
                        role="alert"
                        className="rounded-xl border border-amber-400/40 p-4 wrap-anywhere text-amber-300"
                    >
                        Enquiry {conflict} changed before your update. Your
                        changes were not saved. Review the latest record before
                        trying again.
                    </p>
                )}
                {saved && (
                    <p
                        role="status"
                        className="rounded-xl border border-emerald-400/30 bg-emerald-500/10 p-4 text-sm text-emerald-300"
                    >
                        Changes saved privately. No message sent.
                    </p>
                )}
                <nav
                    aria-label="Enquiries by stage"
                    className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5"
                >
                    {Object.entries(stages).map(([key, label]) => (
                        <Link
                            key={key}
                            href={root}
                            data={{ stage: key, intent: filters.intent ?? '' }}
                            aria-current={
                                filters.stage === key ? 'page' : undefined
                            }
                            className="kmj-admin-metric rounded-xl border p-4 hover:ring-1 hover:ring-white/40 aria-[current=page]:ring-2 aria-[current=page]:ring-red-500"
                        >
                            <span className="text-muted-foreground text-sm">
                                {label}
                            </span>
                            <strong className="mt-2 flex items-center justify-between text-3xl tabular-nums">
                                {counts[key] ?? 0}
                                <ArrowRight
                                    className="text-red-400"
                                    size={16}
                                    aria-hidden="true"
                                />
                            </strong>
                        </Link>
                    ))}
                </nav>
                <details className={panel}>
                    <summary className="cursor-pointer text-sm font-bold">
                        Reported sources · all enquiries
                    </summary>
                    <dl className="mt-4 grid gap-3 text-sm md:grid-cols-2 xl:grid-cols-3">
                        {Object.entries(sources).map(([key, label]) => (
                            <div
                                className="flex justify-between gap-3 border-t pt-3"
                                key={key}
                            >
                                <dt>{label}</dt>
                                <dd className="font-bold tabular-nums">
                                    {channels[key] ?? 0}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </details>
                <form
                    action={root}
                    method="get"
                    key={[filters.stage, filters.intent].join(':')}
                    className={
                        panel +
                        ' grid items-end gap-3 text-sm font-semibold sm:grid-cols-2 xl:grid-cols-[1fr_2fr_auto_auto]'
                    }
                >
                    <label>
                        Stage
                        <select
                            name="stage"
                            className={input}
                            defaultValue={filters.stage ?? ''}
                        >
                            <option value="">All stages</option>
                            {options(stages)}
                        </select>
                    </label>
                    <label>
                        Request type
                        <select
                            name="intent"
                            className={input}
                            defaultValue={filters.intent ?? ''}
                        >
                            <option value="">All requests</option>
                            {options(intents)}
                        </select>
                    </label>
                    <button type="submit" className={action}>
                        Apply filters
                    </button>
                    <Link href={root} className={link}>
                        <RotateCcw size={14} aria-hidden="true" />
                        Reset
                    </Link>
                </form>
                <h2 className="text-lg font-bold" aria-live="polite">
                    Enquiry inbox · {total}
                </h2>
                {rows.length === 0 && (
                    <section className={panel + ' py-12 text-center'}>
                        <Inbox
                            className="mx-auto mb-4 text-red-400"
                            size={32}
                            aria-hidden="true"
                        />
                        <h3 className="text-lg font-bold">
                            {filtered
                                ? 'No enquiries match this view.'
                                : 'No sales enquiries yet'}
                        </h3>
                        <p className="text-muted-foreground mx-auto mt-2 mb-5 max-w-lg text-sm">
                            {filtered
                                ? 'Try a different stage or request type.'
                                : 'Project briefs from the product pages and contact form will appear here for private follow-up.'}
                        </p>
                        {filtered ? (
                            <Link href={root} className={link}>
                                Clear filters
                            </Link>
                        ) : (
                            <a href="/contact-sales" className={link}>
                                View enquiry form
                                <ArrowRight size={16} aria-hidden="true" />
                            </a>
                        )}
                    </section>
                )}
                {rows.map((row) => (
                    <article
                        key={row.id}
                        className={
                            panel + ' grid gap-6 wrap-anywhere xl:grid-cols-2'
                        }
                    >
                        <div className="min-w-0 space-y-3 text-sm">
                            <div className="flex flex-wrap items-center gap-3 text-xs font-bold text-red-400">
                                {intents[row.intent]} · {stages[row.stage]}
                                {row.due && (
                                    <span className="inline-flex items-center gap-1 text-amber-300">
                                        <CalendarClock
                                            size={14}
                                            aria-hidden="true"
                                        />
                                        {row.due}
                                    </span>
                                )}
                            </div>
                            <h3 className="text-xl font-bold">{row.product}</h3>
                            <p className="text-muted-foreground">
                                {timelines[row.timeline]} ·{' '}
                                {sources[row.source]}
                            </p>
                            <div className="border-t pt-4">
                                <strong>
                                    {row.name} · {row.country}
                                </strong>
                                <p>{row.email}</p>
                            </div>
                            <p className="leading-6 whitespace-pre-wrap">
                                {row.details}
                            </p>
                            {row.suggestion && (
                                <div className="rounded-lg border p-4">
                                    <strong>Suggested reply · unsent</strong>
                                    <p>{row.suggestion}</p>
                                </div>
                            )}
                            <p className="text-muted-foreground text-xs leading-5">
                                Received {row.received}
                                <br />
                                {row.id}
                            </p>
                            {row.slug && (
                                <details className="rounded-lg border p-4">
                                    <summary className="cursor-pointer font-semibold">
                                        {row.reference}
                                    </summary>
                                    <Link
                                        href={'/products/' + row.slug}
                                        className="my-3 inline-block underline"
                                    >
                                        Product details · {row.lifecycle}
                                    </Link>
                                    {row.plans.length ? (
                                        row.plans.map((plan) => (
                                            <p key={plan.name} className="mb-2">
                                                {plan.name} ·{' '}
                                                {priceLines(plan).join(' · ')}
                                            </p>
                                        ))
                                    ) : (
                                        <p>No published price</p>
                                    )}
                                </details>
                            )}
                        </div>
                        <FollowUp
                            key={row.revision}
                            row={row}
                            stages={stages}
                        />
                    </article>
                ))}
                {(previous || next) && (
                    <nav
                        aria-label="Enquiry pages"
                        className="flex justify-between gap-3"
                    >
                        {previous && (
                            <Link href={previous} className={link}>
                                <ArrowLeft size={16} aria-hidden="true" />
                                Previous
                            </Link>
                        )}
                        {next && (
                            <Link href={next} className={link}>
                                Next
                                <ArrowRight size={16} aria-hidden="true" />
                            </Link>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}
