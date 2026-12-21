import { useState } from 'react';
import {
    filterGatewaysByRegion,
    type GatewayRegion,
    type PopularGatewayId,
} from '@/lib/popular-payment-gateways';

interface PaymentGatewayQuickSetupCardProps {
    configuredIds?: readonly PopularGatewayId[];
    onSelectGateway?: (id: PopularGatewayId) => void;
}

const REGION_TABS: ReadonlyArray<{
    value: GatewayRegion | 'all';
    label: string;
}> = [
    { value: 'all', label: 'All Popular (6)' },
    { value: 'india', label: 'India (UPI & Cards)' },
    { value: 'global', label: 'Global (USD / EUR)' },
];

export function PaymentGatewayQuickSetupCard({
    configuredIds = [],
    onSelectGateway,
}: PaymentGatewayQuickSetupCardProps) {
    const [region, setRegion] = useState<GatewayRegion | 'all'>('all');
    const [selectedId, setSelectedId] = useState<PopularGatewayId>('razorpay');

    const visibleGateways = filterGatewaysByRegion(region);
    const activeGateway =
        visibleGateways.find((g) => g.id === selectedId) ?? visibleGateways[0];

    function handlePick(id: PopularGatewayId) {
        setSelectedId(id);
        onSelectGateway?.(id);
    }

    return (
        <section
            aria-label="One-Click Guided Payment Gateway Setup"
            className="rounded-xl border border-slate-800 bg-slate-950/90 p-5 text-slate-100"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="text-base font-semibold tracking-tight">
                        Popular Payment Gateways — Guided Setup
                    </h2>
                    <p className="text-xs text-slate-400">
                        Select any India or global gateway, copy sandbox keys,
                        and verify with zero live charges.
                    </p>
                </div>
                <span className="rounded-full border border-amber-500/40 bg-amber-500/10 px-3 py-1 text-[11px] font-medium text-amber-200">
                    Sandbox Guard Active · Live Checkout Locked
                </span>
            </div>

            <div className="mt-4 flex flex-wrap gap-1.5">
                {REGION_TABS.map((tab) => (
                    <button
                        key={tab.value}
                        type="button"
                        aria-pressed={region === tab.value}
                        onClick={() => {
                            setRegion(tab.value);
                        }}
                        className={`rounded-md px-3 py-1.5 text-xs font-medium ${
                            region === tab.value
                                ? 'bg-red-700 text-white'
                                : 'border border-slate-700 bg-slate-900 text-slate-300 hover:bg-slate-800'
                        }`}
                    >
                        {tab.label}
                    </button>
                ))}
            </div>

            <div className="mt-4 grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                {visibleGateways.map((gw) => {
                    const isConfigured = configuredIds.includes(gw.id);
                    const isSelected = activeGateway?.id === gw.id;

                    return (
                        <button
                            key={gw.id}
                            type="button"
                            aria-pressed={isSelected}
                            onClick={() => {
                                handlePick(gw.id);
                            }}
                            className={`rounded-lg border p-3 text-left transition ${
                                isSelected
                                    ? 'border-red-500/70 bg-slate-900'
                                    : 'border-slate-800 bg-slate-900/50 hover:border-slate-700'
                            }`}
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-sm font-semibold text-slate-100">
                                    {gw.name}
                                </span>
                                <span
                                    className={`rounded-full px-2 py-0.5 text-[10px] font-medium ${
                                        isConfigured
                                            ? 'bg-emerald-500/15 text-emerald-300'
                                            : 'bg-slate-800 text-slate-400'
                                    }`}
                                >
                                    {isConfigured ? 'Configured' : 'Ready'}
                                </span>
                            </div>
                            <p className="mt-1 text-xs text-slate-400">
                                {gw.tagline}
                            </p>
                            <p className="mt-2 font-mono text-[10px] text-slate-500">
                                {gw.currencies.join(' · ')}
                            </p>
                        </button>
                    );
                })}
            </div>

            {activeGateway && (
                <div className="mt-4 rounded-lg border border-slate-800 bg-slate-900/70 p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 className="text-sm font-semibold text-white">
                                {activeGateway.name} — 3-Step Guided Setup
                            </h3>
                            <p className="text-xs text-slate-400">
                                Methods: {activeGateway.methods.join(', ')} ·
                                Key hint: {activeGateway.sandboxPrefixHint}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <a
                                href={activeGateway.dashboardUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="rounded-md bg-red-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-red-600"
                            >
                                Open {activeGateway.name} API Keys
                            </a>
                            <a
                                href={activeGateway.docsUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="rounded-md border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800"
                            >
                                Setup Docs
                            </a>
                        </div>
                    </div>

                    <ol className="mt-3 list-decimal space-y-1.5 pl-4 text-xs text-slate-300">
                        {activeGateway.steps.map((step) => (
                            <li key={step}>{step}</li>
                        ))}
                    </ol>
                </div>
            )}
        </section>
    );
}
