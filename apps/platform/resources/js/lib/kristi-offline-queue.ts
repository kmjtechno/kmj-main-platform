export interface KristiQueuedMobileAction {
    id: string;
    capabilityId: string;
    payload: Record<string, string>;
    queuedAtIso: string;
}

const STORAGE_KEY = 'kmj.kristi.mobile.offline_queue.v1';

export function readKristiOfflineQueue(): KristiQueuedMobileAction[] {
    if (typeof window === 'undefined') {
        return [];
    }

    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (!raw) {
            return [];
        }
        const parsed = JSON.parse(raw) as unknown;
        if (!Array.isArray(parsed)) {
            return [];
        }

        return parsed.filter(
            (item): item is KristiQueuedMobileAction =>
                typeof item === 'object' &&
                item !== null &&
                typeof (item as KristiQueuedMobileAction).id === 'string' &&
                typeof (item as KristiQueuedMobileAction).capabilityId ===
                    'string',
        );
    } catch {
        return [];
    }
}

export function enqueueKristiOfflineAction(
    capabilityId: string,
    payload: Record<string, string>,
): KristiQueuedMobileAction[] {
    const next: KristiQueuedMobileAction[] = [
        ...readKristiOfflineQueue(),
        {
            id: `queued-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
            capabilityId,
            payload,
            queuedAtIso: new Date().toISOString(),
        },
    ];

    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
        } catch {
            // Ignore storage quota failures on restricted mobile browsers.
        }
    }

    return next;
}

export function clearKristiOfflineQueue(): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.removeItem(STORAGE_KEY);
    } catch {
        // Ignore storage errors.
    }
}
