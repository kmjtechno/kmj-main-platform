import { useEffect, useState } from 'react';
import {
    clearKristiOfflineQueue,
    readKristiOfflineQueue,
    type KristiQueuedMobileAction,
} from '@/lib/kristi-offline-queue';

interface KristiOfflineQueueBannerProps {
    onReplay?: (actions: readonly KristiQueuedMobileAction[]) => Promise<void>;
}

export function KristiOfflineQueueBanner({
    onReplay,
}: KristiOfflineQueueBannerProps) {
    const [online, setOnline] = useState(true);
    const [queued, setQueued] = useState<KristiQueuedMobileAction[]>([]);
    const [replaying, setReplaying] = useState(false);

    useEffect(() => {
        setOnline(typeof navigator === 'undefined' ? true : navigator.onLine);
        setQueued(readKristiOfflineQueue());

        const handleOnline = () => {
            setOnline(true);
            setQueued(readKristiOfflineQueue());
        };
        const handleOffline = () => {
            setOnline(false);
        };

        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);

        return () => {
            window.removeEventListener('online', handleOnline);
            window.removeEventListener('offline', handleOffline);
        };
    }, []);

    if (online && queued.length === 0) {
        return null;
    }

    const handleSync = async () => {
        if (!online || replaying || queued.length === 0) {
            return;
        }
        setReplaying(true);
        try {
            if (onReplay) {
                await onReplay(queued);
            }
            clearKristiOfflineQueue();
            setQueued([]);
        } finally {
            setReplaying(false);
        }
    };

    return (
        <aside
            aria-label="Kristi Mobile Network Queue"
            className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs text-amber-100"
        >
            <span>
                {online
                    ? `${queued.length} queued mobile command(s) ready to sync.`
                    : `Offline mode — ${queued.length} command(s) queued locally.`}
            </span>
            {online && queued.length > 0 ? (
                <button
                    type="button"
                    disabled={replaying}
                    onClick={() => {
                        void handleSync();
                    }}
                    className="rounded-md bg-amber-500 px-2.5 py-1 text-xs font-medium text-slate-950 hover:bg-amber-400 disabled:opacity-50"
                >
                    {replaying ? 'Syncing...' : 'Sync Now'}
                </button>
            ) : null}
        </aside>
    );
}
