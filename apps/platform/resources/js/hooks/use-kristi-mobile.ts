import { useCallback, useEffect, useState } from 'react';
import {
    evaluateKristiCapability,
    fetchKristiBootstrap,
    type KristiBootstrapPayload,
    type KristiEvaluatePayload,
} from '@/lib/kristi-api-client';

export type KristiMobileHookState = {
    bootstrap: KristiBootstrapPayload | null;
    loading: boolean;
    error: string | null;
    lastEvaluation: KristiEvaluatePayload | null;
    evaluating: boolean;
    refresh: () => Promise<void>;
    evaluate: (capability: string) => Promise<KristiEvaluatePayload | null>;
};

export function useKristiMobile(): KristiMobileHookState {
    const [bootstrap, setBootstrap] = useState<KristiBootstrapPayload | null>(
        null,
    );
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [lastEvaluation, setLastEvaluation] =
        useState<KristiEvaluatePayload | null>(null);
    const [evaluating, setEvaluating] = useState(false);

    const refresh = useCallback(async () => {
        setLoading(true);
        setError(null);
        const result = await fetchKristiBootstrap();
        if (result.ok) {
            setBootstrap(result.data);
        } else {
            setError(result.error);
        }
        setLoading(false);
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        void fetchKristiBootstrap(controller.signal).then((result) => {
            if (controller.signal.aborted) {
                return;
            }
            if (result.ok) {
                setBootstrap(result.data);
                setError(null);
            } else {
                setError(result.error);
            }
            setLoading(false);
        });
        return () => {
            controller.abort();
        };
    }, []);

    const evaluate = useCallback(
        async (capability: string): Promise<KristiEvaluatePayload | null> => {
            setEvaluating(true);
            const result = await evaluateKristiCapability(capability);
            setEvaluating(false);
            if (result.ok) {
                setLastEvaluation(result.data);
                setError(null);
                return result.data;
            }
            setError(result.error);
            return null;
        },
        [],
    );

    return {
        bootstrap,
        loading,
        error,
        lastEvaluation,
        evaluating,
        refresh,
        evaluate,
    };
}
