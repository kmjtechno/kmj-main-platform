import {
    countPendingApprovals,
    isApprovalActionable,
    type KristiApprovalProposal,
} from '@/lib/kristi-approval-queue';

interface KristiApprovalInboxProps {
    proposals: readonly KristiApprovalProposal[];
    busyId?: string | null;
    onDecision: (
        proposalId: string,
        decision: 'approved' | 'rejected',
    ) => void;
}

export function KristiApprovalInbox({
    proposals,
    busyId = null,
    onDecision,
}: KristiApprovalInboxProps) {
    const pendingCount = countPendingApprovals(proposals);

    return (
        <section
            aria-label="Kristi Approval Inbox"
            className="rounded-xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100"
        >
            <div className="flex items-center justify-between gap-2">
                <div>
                    <h2 className="text-base font-semibold tracking-tight">
                        Kristi Approval Inbox
                    </h2>
                    <p className="text-xs text-slate-400">
                        Approve or reject governed T2/T3 actions from mobile
                    </p>
                </div>
                <span className="rounded-full border border-amber-500/40 bg-amber-500/10 px-2.5 py-0.5 text-xs font-medium text-amber-200">
                    {pendingCount} Pending
                </span>
            </div>

            {proposals.length === 0 ? (
                <p className="mt-4 rounded-lg border border-slate-800 bg-slate-900/60 p-3 text-xs text-slate-400">
                    No owner approvals are currently queued by Kristi.
                </p>
            ) : (
                <div className="mt-4 space-y-3">
                    {proposals.map((proposal) => {
                        const actionable = isApprovalActionable(proposal);
                        const isBusy = busyId === proposal.id;

                        return (
                            <article
                                key={proposal.id}
                                className="rounded-lg border border-slate-800 bg-slate-900/80 p-3"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="text-sm font-medium text-slate-100">
                                        {proposal.title}
                                    </h3>
                                    <span className="rounded bg-slate-800 px-1.5 py-0.5 font-mono text-[10px] text-slate-300">
                                        {proposal.riskTier}
                                    </span>
                                </div>
                                <p className="mt-1 text-xs text-slate-300">
                                    {proposal.summary}
                                </p>
                                <p className="mt-1 font-mono text-[11px] text-slate-400">
                                    {proposal.capabilityId} | Scope:{' '}
                                    {proposal.impactScope}
                                </p>
                                <div className="mt-3 flex flex-wrap items-center gap-2">
                                    {actionable ? (
                                        <>
                                            <button
                                                type="button"
                                                disabled={isBusy}
                                                onClick={() => {
                                                    onDecision(
                                                        proposal.id,
                                                        'approved',
                                                    );
                                                }}
                                                className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50"
                                            >
                                                Approve
                                            </button>
                                            <button
                                                type="button"
                                                disabled={isBusy}
                                                onClick={() => {
                                                    onDecision(
                                                        proposal.id,
                                                        'rejected',
                                                    );
                                                }}
                                                className="rounded-md border border-rose-500/40 bg-rose-500/10 px-3 py-1.5 text-xs font-medium text-rose-200 hover:bg-rose-500/20 disabled:opacity-50"
                                            >
                                                Reject
                                            </button>
                                        </>
                                    ) : (
                                        <span className="rounded border border-slate-700 bg-slate-800 px-2 py-0.5 text-[11px] uppercase tracking-wide text-slate-300">
                                            {proposal.status}
                                        </span>
                                    )}
                                </div>
                            </article>
                        );
                    })}
                </div>
            )}
        </section>
    );
}
