export type KristiApprovalRiskTier =
    | 'T2_SAFE_WRITE'
    | 'T3_PRIVILEGED';

export type KristiApprovalStatus =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'expired';

export interface KristiApprovalProposal {
    id: string;
    capabilityId: string;
    title: string;
    summary: string;
    riskTier: KristiApprovalRiskTier;
    status: KristiApprovalStatus;
    requestedAtIso: string;
    expiresAtIso: string;
    impactScope: string;
}

export function isApprovalActionable(
    proposal: KristiApprovalProposal,
    nowMs: number = Date.now(),
): boolean {
    if (proposal.status !== 'pending') {
        return false;
    }

    const expiresMs = Date.parse(proposal.expiresAtIso);
    if (Number.isNaN(expiresMs)) {
        return false;
    }

    return expiresMs > nowMs;
}

export function applyOwnerDecision(
    proposals: readonly KristiApprovalProposal[],
    proposalId: string,
    decision: 'approved' | 'rejected',
    nowMs: number = Date.now(),
): KristiApprovalProposal[] {
    return proposals.map((item) => {
        if (item.id !== proposalId) {
            return item;
        }

        if (!isApprovalActionable(item, nowMs)) {
            return {
                ...item,
                status:
                    item.status === 'pending' ? 'expired' : item.status,
            };
        }

        return {
            ...item,
            status: decision,
        };
    });
}

export function countPendingApprovals(
    proposals: readonly KristiApprovalProposal[],
    nowMs: number = Date.now(),
): number {
    return proposals.filter((item) => isApprovalActionable(item, nowMs)).length;
}
