export type KristiBootstrapPayload = {
    contract_version: string;
    owner_verified: boolean;
    risk_tiers: Record<string, string>;
    capabilities: Array<{
        key: string;
        tier: string;
        description: string;
    }>;
};

export type KristiEvaluatePayload = {
    capability: string;
    allowed: boolean;
    requires_approval: boolean;
    tier: string;
    reason: string;
};

export type KristiApiResult<T> =
    | { ok: true; data: T }
    | { ok: false; status: number; error: string };

function readCsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta?.getAttribute('content') ?? null;
}

export async function fetchKristiBootstrap(
    signal?: AbortSignal,
): Promise<KristiApiResult<KristiBootstrapPayload>> {
    try {
        const res = await fetch('/api/v1/owner/kristi/bootstrap', {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
            },
            signal,
        });
        if (!res.ok) {
            return {
                ok: false,
                status: res.status,
                error: `Bootstrap request returned HTTP ${res.status}.`,
            };
        }
        const data = (await res.json()) as KristiBootstrapPayload;
        return { ok: true, data };
    } catch {
        return {
            ok: false,
            status: 0,
            error: 'Unable to reach Kristi owner bootstrap endpoint.',
        };
    }
}

export async function evaluateKristiCapability(
    capability: string,
    signal?: AbortSignal,
): Promise<KristiApiResult<KristiEvaluatePayload>> {
    const csrf = readCsrfToken();
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
    };
    if (csrf) {
        headers['X-CSRF-TOKEN'] = csrf;
    }
    try {
        const res = await fetch('/api/v1/owner/kristi/evaluate', {
            method: 'POST',
            credentials: 'same-origin',
            headers,
            body: JSON.stringify({ capability }),
            signal,
        });
        if (!res.ok) {
            return {
                ok: false,
                status: res.status,
                error: `Policy evaluation returned HTTP ${res.status}.`,
            };
        }
        const data = (await res.json()) as KristiEvaluatePayload;
        return { ok: true, data };
    } catch {
        return {
            ok: false,
            status: 0,
            error: 'Unable to reach Kristi policy evaluation endpoint.',
        };
    }
}
