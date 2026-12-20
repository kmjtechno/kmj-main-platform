import { Head } from '@inertiajs/react';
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

interface OperatorKristiMobilePageProps {
    proposals?: readonly KristiApprovalProposal[];
    revenueSnapshot?: KristiRevenueSnapshot;
}

const DEFAULT_REVENUE_SNAPSHOT: KristiRevenueSnapshot = {
    recordedInrPaise: 0,
    refundedInrPaise: 0,
    pendingFulfillmentCount: 0,
    activePaidPlansCount: 0,
    gateways: [
        {
            provider: 'razorpay',
            mode: 'sandbox',
            webhookVerified: false,
            sandboxProbePassed: false,
        },
        {
            provider: 'cashfree',
            mode: 'sandbox',
            webhookVerified: false,
            sandboxProbePassed: false,
        },
    ],
};

export default function OperatorKristiMobile({
    proposals = [],
    revenueSnapshot = DEFAULT_REVENUE_SNAPSHOT,
}: OperatorKristiMobilePageProps) {
    const [items, setItems] = useState<KristiApprovalProposal[]>([
        ...proposals,
    ]);
    const [readOnlyMode, setReadOnlyMode] = useState(false);
    const [voiceNotice, setVoiceNotice] = useState<string | null>(null);

    const pendingCount = countPendingApprovals(items);

    const handleDecision = (
        proposalId: string,
        decision: 'approved' | 'rejected',
    ) => {
        if (readOnlyMode) {
            return;
        }
        setItems((prev) => applyOwnerDecision(prev, proposalId, decision));
    };

    const handleSendCommand = async (capabilityId: string, message: string) => {
        if (readOnlyMode && !capabilityId.endsWith('.read')) {
            return {
                text: `Read-only mode active. Blocked write request: "${message}".`,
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
                text: `Kristi policy gate returned HTTP ${response.status}.`,
                riskTier: 'UNAVAILABLE',
            };
        }

        const payload = (await response.json()) as {
            decision?: string;
            risk_tier?: string;
            reason?: string;
        };

        return {
            text: `${payload.decision ?? 'evaluated'}: ${payload.reason ?? message}`,
            riskTier: payload.risk_tier ?? 'T0_READ',
        };
    };

    return (
        <>
            <Head title="Kristi Mobile Control" />
            <main className="min-h-screen bg-slate-950 text-slate-100">
                <div className="mx-auto flex w-full max-w-2xl flex-col gap-4 px-3 py-5">
                    <header className="flex items-center justify-between gap-2">
                        <div>
                            <h1 className="text-lg font-semibold tracking-tight">
                                Kristi Mobile Control
                            </h1>
                            <p className="text-xs text-slate-400">
                                Owner-only mobile coordination and approval
                                console
                            </p>
                        </div>
                        <span className="rounded-full border border-indigo-500/40 bg-indigo-500/10 px-2.5 py-0.5 text-[11px] font-medium text-indigo-200">
                            Phase 4
                        </span>
                    </header>

                    <KristiMobileInstallBanner />

                    <KristiMobileQuickBar
                        pendingApprovals={pendingCount}
                        readOnlyMode={readOnlyMode}
                        onRefresh={() => {
                            window.location.reload();
                        }}
                        onToggleReadOnly={() => {
                            setReadOnlyMode((prev) => !prev);
                        }}
                        onVoiceCommand={(transcript) => {
                            setVoiceNotice(transcript);
                        }}
                    />

                    {voiceNotice ? (
                        <p className="rounded-lg border border-indigo-500/30 bg-indigo-500/10 px-3 py-2 text-xs text-indigo-200">
                            Voice captured: {voiceNotice}
                        </p>
                    ) : null}

                    <KristiRevenuePulseCard snapshot={revenueSnapshot} />

                    <KristiApprovalInbox
                        proposals={items}
                        busyId={readOnlyMode ? 'read-only' : null}
                        onDecision={handleDecision}
                    />

                    <KristiMobileChatPanel onSendCommand={handleSendCommand} />
                </div>
            </main>
        </>
    );
}
