import { useState } from 'react';
import { KristiFleetHealthCard } from '@/components/kristi/KristiFleetHealthCard';
import { KristiLicensingPulseCard } from '@/components/kristi/KristiLicensingPulseCard';
import { KristiMobileNavDock } from '@/components/kristi/KristiMobileNavDock';
import { KristiPasskeyConfirmSheet } from '@/components/kristi/KristiPasskeyConfirmSheet';
import { KristiPushAlertCard } from '@/components/kristi/KristiPushAlertCard';
import { useKristiMobile } from '@/hooks/use-kristi-mobile';
import type { KristiFleetHealthSnapshot } from '@/lib/kristi-fleet-health';
import type { KristiLicensingSnapshot } from '@/lib/kristi-licensing-pulse';
import { KRISTI_MOBILE_QUICK_COMMANDS } from '@/lib/kristi-mobile-commands';
import type { KristiTierApprovalAction } from '@/lib/kristi-passkey-gate';

type KristiMobileCommandShellProps = {
    currentPath?: string;
    fleetSnapshot: KristiFleetHealthSnapshot;
    licensingSnapshot: KristiLicensingSnapshot;
    onApproveHighRisk?: (actionId: string) => void;
};

export function KristiMobileCommandShell({
    currentPath = '/operator/kristi-mobile',
    fleetSnapshot,
    licensingSnapshot,
    onApproveHighRisk,
}: KristiMobileCommandShellProps) {
    const {
        bootstrap,
        loading,
        error,
        lastEvaluation,
        evaluating,
        refresh,
        evaluate,
    } = useKristiMobile();
    const [pendingAction, setPendingAction] =
        useState<KristiTierApprovalAction | null>(null);

    async function handleQuickCommand(capability: string, label: string) {
        const result = await evaluate(capability);
        if (result?.requires_approval) {
            setPendingAction({
                id: capability,
                title: label,
                tier: result.tier === 'D' ? 'D' : 'C',
                summary: result.reason,
                targetRef: capability,
            });
        }
    }

    return (
        <div className="mx-auto max-w-3xl space-y-4 pb-24">
            <header className="rounded-2xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100 shadow-lg">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p className="text-xs font-semibold tracking-wider text-cyan-300 uppercase">
                            Kristi Phase 4 Mobile OS
                        </p>
                        <h1 className="text-lg font-semibold text-white">
                            Owner Mobile Control Center
                        </h1>
                    </div>
                    <button
                        type="button"
                        disabled={loading}
                        onClick={() => void refresh()}
                        className="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-medium text-slate-200 hover:border-cyan-400 disabled:opacity-50"
                    >
                        {loading ? 'Syncing...' : 'Sync Bootstrap'}
                    </button>
                </div>

                {error ? (
                    <p
                        role="alert"
                        className="mt-3 rounded-xl border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-xs text-rose-200"
                    >
                        {error}
                    </p>
                ) : null}

                {bootstrap ? (
                    <p className="mt-2 text-xs text-slate-400">
                        Contract {bootstrap.contract_version} ·{' '}
                        {bootstrap.capabilities.length} governed capabilities ·{' '}
                        {bootstrap.owner_verified
                            ? 'Owner Verified'
                            : 'Read-Only'}
                    </p>
                ) : null}

                <div className="mt-3 grid grid-cols-2 gap-2">
                    {KRISTI_MOBILE_QUICK_COMMANDS.map((cmd) => (
                        <button
                            key={cmd.id}
                            type="button"
                            disabled={evaluating}
                            onClick={() =>
                                void handleQuickCommand(
                                    cmd.capability,
                                    cmd.label,
                                )
                            }
                            className="rounded-xl border border-slate-800 bg-slate-900/70 p-2.5 text-left hover:border-cyan-500/50 disabled:opacity-50"
                        >
                            <p className="text-xs font-semibold text-white">
                                {cmd.label}
                            </p>
                            <p className="mt-0.5 text-[11px] text-slate-400">
                                {cmd.hint}
                            </p>
                        </button>
                    ))}
                </div>

                {lastEvaluation ? (
                    <div className="mt-3 rounded-xl border border-slate-800 bg-slate-900/60 px-3 py-2 text-xs text-slate-300">
                        <span className="font-mono text-cyan-300">
                            {lastEvaluation.capability}
                        </span>{' '}
                        · Tier {lastEvaluation.tier} ·{' '}
                        {lastEvaluation.allowed
                            ? 'Allowed'
                            : lastEvaluation.requires_approval
                              ? 'Approval Required'
                              : 'Denied'}
                    </div>
                ) : null}
            </header>

            {pendingAction ? (
                <KristiPasskeyConfirmSheet
                    action={pendingAction}
                    onConfirm={(actionId) => {
                        onApproveHighRisk?.(actionId);
                        setPendingAction(null);
                    }}
                    onCancel={() => setPendingAction(null)}
                />
            ) : null}

            <KristiFleetHealthCard
                snapshot={fleetSnapshot}
                onRefresh={() => void refresh()}
                refreshing={loading}
            />

            <KristiLicensingPulseCard snapshot={licensingSnapshot} />

            <KristiPushAlertCard />

            <KristiMobileNavDock currentPath={currentPath} />
        </div>
    );
}
