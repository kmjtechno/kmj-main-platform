import { useEffect, useState } from 'react';
import {
    formatSyncLabel,
    readBrowserOnlineState,
} from '@/lib/kristi-connectivity';

type KristiConnectivityStripProps = {
    queuedActions?: number;
    lastSyncedIso?: string | null;
};

export function KristiConnectivityStrip({
    queuedActions = 0,
    lastSyncedIso = null,
}: KristiConnectivityStripProps) {
    const [online, setOnline] = useState<boolean>(() =>
        readBrowserOnlineState(),
    );

    useEffect(() => {
        function handleOnline() {
            setOnline(true);
        }
        function handleOffline() {
            setOnline(false);
        }
        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);
        return () => {
            window.removeEventListener('online', handleOnline);
            window.removeEventListener('offline', handleOffline);
        };
    }, []);

    return (
        <div
            role="status"
            aria-live="polite"
            className={`flex flex-wrap items-center justify-between gap-2 rounded-xl border px-3 py-2 text-xs ${
                online
                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-200'
                    : 'border-amber-500/40 bg-amber-500/15 text-amber-200'
            }`}
        >
            <span className="font-semibold">
                {online ? 'Online' : 'Offline Mode'}
            </span>
            <span className="text-[11px] opacity-90">
                {queuedActions > 0
                    ? `${queuedActions} queued · `
                    : ''}
                Sync: {formatSyncLabel(lastSyncedIso)}
            </span>
        </div>
    );
}
