export type KristiAlertCategory =
    | 'approval_required'
    | 'ci_failure'
    | 'release_blocker'
    | 'revenue_event';

export type KristiAlertPreferences = Record<KristiAlertCategory, boolean>;

export type KristiPushPermissionState =
    | 'granted'
    | 'denied'
    | 'default'
    | 'unsupported';

const PREFS_STORAGE_KEY = 'kmj.kristi.push.prefs.v1';

export const DEFAULT_KRISTI_ALERT_PREFERENCES: KristiAlertPreferences = {
    approval_required: true,
    ci_failure: true,
    release_blocker: true,
    revenue_event: true,
};

export function detectPushPermission(): KristiPushPermissionState {
    if (
        typeof window === 'undefined' ||
        typeof Notification === 'undefined' ||
        !('serviceWorker' in navigator)
    ) {
        return 'unsupported';
    }
    const perm = Notification.permission;
    if (perm === 'granted' || perm === 'denied' || perm === 'default') {
        return perm;
    }
    return 'unsupported';
}

export async function requestPushPermission(): Promise<KristiPushPermissionState> {
    if (detectPushPermission() === 'unsupported') {
        return 'unsupported';
    }
    try {
        const result = await Notification.requestPermission();
        if (
            result === 'granted' ||
            result === 'denied' ||
            result === 'default'
        ) {
            return result;
        }
        return 'unsupported';
    } catch {
        return 'denied';
    }
}

export function loadAlertPreferences(): KristiAlertPreferences {
    if (typeof window === 'undefined') {
        return { ...DEFAULT_KRISTI_ALERT_PREFERENCES };
    }
    try {
        const raw = window.localStorage.getItem(PREFS_STORAGE_KEY);
        if (!raw) {
            return { ...DEFAULT_KRISTI_ALERT_PREFERENCES };
        }
        const parsed = JSON.parse(raw) as Partial<KristiAlertPreferences>;
        return {
            approval_required:
                typeof parsed.approval_required === 'boolean'
                    ? parsed.approval_required
                    : true,
            ci_failure:
                typeof parsed.ci_failure === 'boolean'
                    ? parsed.ci_failure
                    : true,
            release_blocker:
                typeof parsed.release_blocker === 'boolean'
                    ? parsed.release_blocker
                    : true,
            revenue_event:
                typeof parsed.revenue_event === 'boolean'
                    ? parsed.revenue_event
                    : true,
        };
    } catch {
        return { ...DEFAULT_KRISTI_ALERT_PREFERENCES };
    }
}

export function saveAlertPreferences(prefs: KristiAlertPreferences): void {
    if (typeof window === 'undefined') {
        return;
    }
    try {
        window.localStorage.setItem(PREFS_STORAGE_KEY, JSON.stringify(prefs));
    } catch {
        // Ignore storage quota or private-mode errors.
    }
}
