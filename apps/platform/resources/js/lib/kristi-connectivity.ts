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
    return new Intl.DateTimeFormat('en-IN', {
        timeZone: 'Asia/Kolkata',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
    }).format(new Date(ms));
}
