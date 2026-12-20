export const KRISTI_NATIVE_CONTRACT_VERSION = '2026-12-20.v1';

export type KristiNativeHostPlatform = 'android_twa' | 'ios_webview' | 'web';

export type KristiDeepLinkAction =
    | 'open_approvals'
    | 'open_fleet'
    | 'open_revenue'
    | 'open_licensing'
    | 'open_chat';

const DEEP_LINK_PREFIX = 'kmj://kristi/';

const DEEP_LINK_ROUTE_MAP: Record<KristiDeepLinkAction, string> = {
    open_approvals: '/operator/kristi-mobile#approvals',
    open_fleet: '/operator/kristi-mobile#fleet',
    open_revenue: '/operator/kristi-mobile#revenue',
    open_licensing: '/operator/kristi-mobile#licensing',
    open_chat: '/operator/kristi-mobile#chat',
};

export function detectKristiHostPlatform(): KristiNativeHostPlatform {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') {
        return 'web';
    }
    const ua = navigator.userAgent.toLowerCase();
    const isStandalone =
        window.matchMedia?.('(display-mode: standalone)').matches ?? false;
    if (isStandalone && ua.includes('android')) {
        return 'android_twa';
    }
    if (ua.includes('iphone') || ua.includes('ipad')) {
        return isStandalone ? 'ios_webview' : 'web';
    }
    return 'web';
}

export function resolveKristiDeepLink(raw: string): string | null {
    const trimmed = raw.trim();
    if (!trimmed.startsWith(DEEP_LINK_PREFIX)) {
        return null;
    }
    const key = trimmed.slice(DEEP_LINK_PREFIX.length);
    if (Object.prototype.hasOwnProperty.call(DEEP_LINK_ROUTE_MAP, key)) {
        return DEEP_LINK_ROUTE_MAP[key as KristiDeepLinkAction];
    }
    return null;
}

export function buildKristiNativeBootstrapMeta(): {
    contractVersion: string;
    hostPlatform: KristiNativeHostPlatform;
    apiBasePath: string;
} {
    return {
        contractVersion: KRISTI_NATIVE_CONTRACT_VERSION,
        hostPlatform: detectKristiHostPlatform(),
        apiBasePath: '/api/v1/owner/kristi',
    };
}
