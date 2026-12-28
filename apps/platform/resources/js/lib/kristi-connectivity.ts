import { formatIstStamp } from './format-ist-date-time';

export type KristiConnectivityState = {
    online: boolean;
    queuedActions: number;
    lastSyncedIso: string | null;
};

export function readBrowserOnlineState(): boolean {
    if (typeof navigator === 'undefined') {
        return true;
    }
    return navigator.onLine !== false;
}

export function formatSyncLabel(iso: string | null): string {
    if (!iso) {
        return 'Not synced yet';
    }

    return formatIstStamp(iso, 'Synced');
}
