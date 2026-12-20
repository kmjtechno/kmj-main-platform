export interface KristiInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

export type KristiNotificationStatus =
    | 'granted'
    | 'denied'
    | 'default'
    | 'unsupported';

export function isKristiStandaloneMode(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    const mediaStandalone =
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(display-mode: standalone)').matches;
    const iosStandalone =
        'standalone' in window.navigator &&
        Boolean(
            (window.navigator as Navigator & { standalone?: boolean })
                .standalone,
        );

    return mediaStandalone || iosStandalone;
}

export function getKristiNotificationStatus(): KristiNotificationStatus {
    if (typeof window === 'undefined' || !('Notification' in window)) {
        return 'unsupported';
    }

    return window.Notification.permission;
}

export async function requestKristiNotificationPermission(): Promise<KristiNotificationStatus> {
    if (typeof window === 'undefined' || !('Notification' in window)) {
        return 'unsupported';
    }

    return window.Notification.requestPermission();
}

export async function registerKristiServiceWorker(): Promise<ServiceWorkerRegistration | null> {
    if (
        typeof window === 'undefined' ||
        !('serviceWorker' in window.navigator)
    ) {
        return null;
    }

    try {
        return await window.navigator.serviceWorker.register(
            '/kristi-mobile-sw.js',
        );
    } catch {
        return null;
    }
}
