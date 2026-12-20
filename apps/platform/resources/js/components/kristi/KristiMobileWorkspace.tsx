import { useState } from 'react';
import { KristiApprovalInbox } from '@/components/kristi/KristiApprovalInbox';
import { KristiMobileChatPanel } from '@/components/kristi/KristiMobileChatPanel';
import { KristiMobileInstallBanner } from '@/components/kristi/KristiMobileInstallBanner';
import { KristiMobileQuickBar } from '@/components/kristi/KristiMobileQuickBar';
import { KristiRevenuePulseCard } from '@/components/kristi/KristiRevenuePulseCard';
import {
    applyOwnerDecision,
    countPendingApprovals,
    type KristiApprovalProposal,
} from '@/lib/kristi-approval-queue';
import type { KristiRevenueSnapshot } from '@/lib/kristi-revenue-pulse';

interface KristiMobileWorkspaceProps {
    initialProposals: readonly KristiApprovalProposal[];
    revenueSnapshot: KristiRevenueSnapshot;
    onRefreshSnapshot?: () => void;
}

export function KristiMobileWorkspace({
    initialProposals,
    revenueSnapshot,
    onRefreshSnapshot,
}: KristiMobileWorkspaceProps) {
    const [proposals, setProposals] = useState<KristiApprovalProposal[]>([
        ...initialProposals,
    ]);
    const [readOnlyMode, setReadOnlyMode] = useState(false);
    const [lastVoiceTranscript, setLastVoiceTranscript] = useState<
        string | null
    >(null);

    const pendingCount = countPendingApprovals(proposals);

    const handleDecision = (
        proposalId: string,
        decision: 'approved' | 'rejected',
    ) => {
        if (readOnlyMode) {
            return;
        }
        setProposals((prev) => applyOwnerDecision(prev, proposalId, decision));
    };

    const handleSendCommand = async (capabilityId: string, message: string) => {
        if (readOnlyMode && !capabilityId.endsWith('.read')) {
            return {
                text: `Read-only guard active. Blocked write command: "${message}".`,
                riskTier: 'GUARD_READ_ONLY',
            };
        }

        const response = await fetch('/api/v1/owner/kristi/evaluate', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                capability_id: capabilityId,
                actor_role: 'owner',
                target_scope: 'mobile',
            }),
        });

        if (!response.ok) {
            return {
                text: `Policy gate returned HTTP ${response.status} for ${capabilityId}.`,
                riskTier: 'UNAVAILABLE',
            };
        }

        const data = (await response.json()) as {
            decision?: string;
            risk_tier?: string;
            reason?: string;
        };

        return {
            text: `${data.decision ?? 'evaluated'}: ${data.reason ?? message}`,
            riskTier: data.risk_tier ?? 'T0_READ',
        };
    };

    return (
        <div className="mx-auto flex w-full max-w-2xl flex-col gap-4 px-3 py-4">
            <KristiMobileInstallBanner />

            <KristiMobileQuickBar
                pendingApprovals={pendingCount}
                readOnlyMode={readOnlyMode}
                onRefresh={() => {
                    onRefreshSnapshot?.();
                }}
                onToggleReadOnly={() => {
                    setReadOnlyMode((prev) => !prev);
                }}
                onVoiceCommand={(transcript) => {
                    setLastVoiceTranscript(transcript);
                }}
            />

            {lastVoiceTranscript ? (
                <p className="rounded-lg border border-indigo-500/30 bg-indigo-500/10 px-3 py-2 text-xs text-indigo-200">
                    Voice captured: {lastVoiceTranscript}
                </p>
            ) : null}

            <KristiRevenuePulseCard snapshot={revenueSnapshot} />

            <KristiApprovalInbox
                proposals={proposals}
                busyId={readOnlyMode ? 'read-only' : null}
                onDecision={handleDecision}
            />

            <KristiMobileChatPanel onSendCommand={handleSendCommand} />
        </div>
    );
}
