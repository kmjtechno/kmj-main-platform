import { useCallback, useEffect, useState } from 'react';
import {
    evaluateKristiCapability,
    fetchKristiBootstrap,
    registerKristiServiceWorker,
    type KristiBootstrapPayload,
    type KristiEvaluationDecision,
} from '@/lib/kristi-mobile';

export function KristiMobileControlCard() {
    const [bootstrap, setBootstrap] = useState<KristiBootstrapPayload | null>(
        null,
    );
    const [decision, setDecision] = useState<KristiEvaluationDecision | null>(
        null,
    );
    const [busyId, setBusyId] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [swReady, setSwReady] = useState(false);

    useEffect(() => {
        const controller = new AbortController();

        void fetchKristiBootstrap(controller.signal)
            .then((data) => {
                setBootstrap(data);
                setError(null);
            })
            .catch((err: unknown) => {
                if (controller.signal.aborted) {
                    return;
                }
                const message =
                    err instanceof Error
                        ? err.message
                        : 'Unable to load Kristi mobile control plane.';
                setError(message);
            });

        void registerKristiServiceWorker()
            .then((registration) => {
                setSwReady(registration !== null);
            })
            .catch(() => {
                setSwReady(false);
            });

        return () => {
            controller.abort();
        };
    }, []);

    const handleEvaluate = useCallback(
        async (capabilityId: string, ownerConfirmed: boolean) => {
            setBusyId(capabilityId);
            setError(null);

            try {
                const result = await evaluateKristiCapability({
                    capability_id: capabilityId,
                    owner_confirmed: ownerConfirmed,
                });
                setDecision(result);
            } catch (err: unknown) {
                const message =
                    err instanceof Error
                        ? err.message
                        : 'Policy gate check failed.';
                setError(message);
            } finally {
                setBusyId(null);
            }
        },
        [],
    );

    return (
        <section
            aria-label="Kristi Mobile Command"
            className="rounded-xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="text-base font-semibold tracking-tight">
                        Kristi Mobile Command
                    </h2>
                    <p className="text-xs text-slate-400">
                        Governed ADR-009 owner coordination and policy gate
                    </p>
                </div>
                <span className="rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-0.5 text-xs font-medium text-emerald-300">
                    {swReady ? 'PWA Push Ready' : 'Web Session'}
                </span>
            </div>

            {error && (
                <p
                    role="alert"
                    className="mt-3 rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-xs text-rose-200"
                >
                    {error}
                </p>
            )}

            {decision && (
                <div className="mt-3 rounded-lg border border-sky-500/30 bg-sky-500/10 p-3 text-xs">
                    <div className="font-semibold text-sky-200">
                        {decision.capability_id} — {decision.risk_tier}
                    </div>
                    <p className="mt-1 text-slate-200">{decision.reason}</p>
                    <p className="mt-1 text-slate-400">
                        Allowed: {decision.allowed ? 'Yes' : 'No'} | Owner
                        approval:{' '}
                        {decision.requires_approval ? 'Required' : 'Not needed'}
                    </p>
                </div>
            )}

            <div className="mt-4 grid gap-2 sm:grid-cols-2">
                {(bootstrap?.capabilities ?? []).map((capability) => {
                    const isBusy = busyId === capability.id;

                    return (
                        <div
                            key={capability.id}
                            className="flex flex-col justify-between rounded-lg border border-slate-800 bg-slate-900/80 p-3"
                        >
                            <div>
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-sm font-medium text-slate-100">
                                        {capability.label}
                                    </span>
                                    <span className="rounded bg-slate-800 px-1.5 py-0.5 font-mono text-[10px] text-slate-300">
                                        {capability.risk_tier}
                                    </span>
                                </div>
                                <p className="mt-1 font-mono text-[11px] text-slate-400">
                                    {capability.id}
                                </p>
                            </div>
                            <div className="mt-3 flex gap-2">
                                <button
                                    type="button"
                                    disabled={isBusy}
                                    onClick={() => {
                                        void handleEvaluate(
                                            capability.id,
                                            false,
                                        );
                                    }}
                                    className="rounded-md border border-slate-700 bg-slate-800 px-2.5 py-1 text-xs font-medium text-slate-100 hover:bg-slate-700 disabled:opacity-50"
                                >
                                    Check Gate
                                </button>
                                {capability.requires_owner_approval && (
                                    <button
                                        type="button"
                                        disabled={isBusy}
                                        onClick={() => {
                                            void handleEvaluate(
                                                capability.id,
                                                true,
                                            );
                                        }}
                                        className="rounded-md bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-500 disabled:opacity-50"
                                    >
                                        Simulate Approve
                                    </button>
                                )}
                            </div>
                        </div>
                    );
                })}
            </div>
        </section>
    );
}
