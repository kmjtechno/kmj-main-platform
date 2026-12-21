const IST_OFFSET_MS = 330 * 60 * 1000;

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
    const ms = Date.parse(iso);
    if (Number.isNaN(ms)) {
        return 'Synced';
    }
    const ist = new Date(ms + IST_OFFSET_MS);
    const hours24 = ist.getUTCHours();
    const hour = String(hours24 % 12 || 12).padStart(2, '0');
    const minutes = String(ist.getUTCMinutes()).padStart(2, '0');
    const period = hours24 >= 12 ? 'pm' : 'am';
    return `${hour}:${minutes} ${period} IST`;
}
