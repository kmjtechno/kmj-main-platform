export type KristiRiskTier =
    | 'T0_READ'
    | 'T1_DRAFT'
    | 'T2_SAFE_WRITE'
    | 'T3_PRIVILEGED'
    | 'T4_FORBIDDEN';

export interface KristiCapability {
    id: string;
    label: string;
    domain: string;
    risk_tier: KristiRiskTier;
    requires_owner_approval: boolean;
}

export interface KristiBootstrapPayload {
    service: string;
    phase: string;
    risk_tiers: KristiRiskTier[];
    capabilities: KristiCapability[];
}

export interface KristiEvaluationRequest {
    capability_id: string;
    owner_confirmed?: boolean;
}

export interface KristiEvaluationDecision {
    capability_id: string;
    allowed: boolean;
    requires_approval: boolean;
    risk_tier: KristiRiskTier | 'UNKNOWN';
    reason: string;
}

const BOOTSTRAP_ENDPOINT = '/api/v1/owner/kristi/bootstrap';
const EVALUATE_ENDPOINT = '/api/v1/owner/kristi/evaluate';
const SERVICE_WORKER_URL = '/kristi-mobile-sw.js';

function readCsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const meta = document.querySelector<HTMLMetaElement>(
        'meta[name="csrf-token"]',
    );
    const token = meta?.content?.trim();

    return token && token.length > 0 ? token : null;
}

export async function fetchKristiBootstrap(
    signal?: AbortSignal,
): Promise<KristiBootstrapPayload> {
    const response = await fetch(BOOTSTRAP_ENDPOINT, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
        },
        signal,
    });

    if (!response.ok) {
        throw new Error(`Kristi bootstrap failed (${response.status})`);
    }

    return (await response.json()) as KristiBootstrapPayload;
}

export async function evaluateKristiCapability(
    payload: KristiEvaluationRequest,
    signal?: AbortSignal,
): Promise<KristiEvaluationDecision> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
    };

    const csrfToken = readCsrfToken();
    if (csrfToken !== null) {
        headers['X-CSRF-TOKEN'] = csrfToken;
    }

    const response = await fetch(EVALUATE_ENDPOINT, {
        method: 'POST',
        credentials: 'same-origin',
        headers,
        body: JSON.stringify({
            capability_id: payload.capability_id,
            owner_confirmed: payload.owner_confirmed ?? false,
        }),
        signal,
    });

    if (!response.ok) {
        throw new Error(`Kristi evaluation failed (${response.status})`);
    }

    return (await response.json()) as KristiEvaluationDecision;
}

export async function registerKristiServiceWorker(): Promise<ServiceWorkerRegistration | null> {
    if (
        typeof window === 'undefined' ||
        typeof navigator === 'undefined' ||
        !('serviceWorker' in navigator)
    ) {
        return null;
    }

    return navigator.serviceWorker.register(SERVICE_WORKER_URL, {
        scope: '/',
        updateViaCache: 'none',
    });
}
