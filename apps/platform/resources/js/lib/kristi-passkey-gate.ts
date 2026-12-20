export type KristiPasskeyCapability = {
    supported: boolean;
    platformAuthenticator: boolean;
};

export type KristiTierApprovalAction = {
    id: string;
    title: string;
    tier: 'C' | 'D';
    summary: string;
    targetRef: string;
};

export async function detectPasskeyCapability(): Promise<KristiPasskeyCapability> {
    if (
        typeof window === 'undefined' ||
        typeof window.PublicKeyCredential === 'undefined'
    ) {
        return { supported: false, platformAuthenticator: false };
    }
    try {
        const available =
            typeof window.PublicKeyCredential
                .isUserVerifyingPlatformAuthenticatorAvailable === 'function'
                ? await window.PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable()
                : false;
        return { supported: true, platformAuthenticator: available };
    } catch {
        return { supported: true, platformAuthenticator: false };
    }
}

export function requiresStrictPasskey(
    action: KristiTierApprovalAction,
): boolean {
    return action.tier === 'C' || action.tier === 'D';
}
