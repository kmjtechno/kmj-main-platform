import { useEffect, useRef, useState } from 'react';

export type DraftAttachment = {
    id: string;
    name: string;
    mime: string;
    bytes: number;
    sha256: string;
    state: 'clean_private';
};

type Receipt = {
    scope: string;
    items: DraftAttachment[];
    manifest: string | null;
    status: 'loading' | 'ready' | 'error';
};

type PendingUpload = { scope: string; file: File; key: string };

function validAttachment(value: unknown): value is DraftAttachment {
    if (!value || typeof value !== 'object') return false;
    const item = value as Partial<DraftAttachment>;
    return (
        typeof item.id === 'string' &&
        /^[0-9a-f-]{36}$/i.test(item.id) &&
        typeof item.name === 'string' &&
        typeof item.mime === 'string' &&
        typeof item.bytes === 'number' &&
        Number.isSafeInteger(item.bytes) &&
        item.bytes > 0 &&
        item.bytes <= 8 * 1024 * 1024 &&
        typeof item.sha256 === 'string' &&
        /^[a-f0-9]{64}$/.test(item.sha256) &&
        item.state === 'clean_private'
    );
}

function headers(): Record<string, string> {
    const xsrf = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);
    return {
        Accept: 'application/json',
        ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}),
    };
}

export function usePrivateDraftAttachments(
    base: string,
    draftId: number | null,
    active: boolean,
    storageReady: boolean,
    composerKey: string,
) {
    const endpoint =
        active && storageReady && draftId !== null
            ? base + '/drafts/' + draftId + '/attachments'
            : '';
    const scope = endpoint ? endpoint + '#' + composerKey : '';
    const [receipt, setReceipt] = useState<Receipt | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [pending, setPending] = useState<PendingUpload | null>(null);
    const [refresh, setRefresh] = useState(0);
    const running = useRef(false);
    const current = receipt?.scope === scope ? receipt : null;
    const retry = pending?.scope === scope ? pending : null;
    const items = current?.items ?? [];
    const ready = scope === '' || current?.status === 'ready';
    const manifest = current?.manifest ?? null;

    useEffect(() => {
        if (!scope) return;
        const controller = new AbortController();
        void (async () => {
            try {
                const response = await fetch(endpoint, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: headers(),
                    signal: controller.signal,
                });
                if (!response.ok)
                    throw new Error('Attachment list unavailable');
                const data: unknown = await response.json();
                if (
                    !data ||
                    typeof data !== 'object' ||
                    !('attachments' in data) ||
                    !Array.isArray(data.attachments) ||
                    !data.attachments.every(validAttachment) ||
                    !('manifest' in data) ||
                    (data.attachments.length === 0
                        ? data.manifest !== null
                        : typeof data.manifest !== 'string' ||
                          !/^[a-f0-9]{64}$/.test(data.manifest))
                ) {
                    throw new Error('Invalid attachment receipt');
                }
                if (!controller.signal.aborted) {
                    setReceipt({
                        scope,
                        items: data.attachments,
                        manifest:
                            typeof data.manifest === 'string'
                                ? data.manifest
                                : null,
                        status: 'ready',
                    });
                }
            } catch {
                if (!controller.signal.aborted) {
                    setReceipt({
                        scope,
                        items: [],
                        manifest: null,
                        status: 'error',
                    });
                }
            }
        })();
        return () => controller.abort();
    }, [endpoint, scope, refresh]);

    function reload() {
        if (!scope || running.current) return;
        setError('');
        setReceipt({ scope, items: [], manifest: null, status: 'loading' });
        setRefresh((value) => value + 1);
    }

    async function upload(file: File, key?: string) {
        if (!scope || !ready || running.current) return;
        if (file.size <= 0 || file.size > 8 * 1024 * 1024) {
            setError('Choose a file no larger than 8 MiB.');
            return;
        }
        if (
            !key &&
            (items.length >= 3 ||
                items.reduce((sum, item) => sum + item.bytes, 0) + file.size >
                    16 * 1024 * 1024)
        ) {
            setError('A draft can contain three files and 16 MiB total.');
            return;
        }
        const request = { scope, file, key: key ?? crypto.randomUUID() };
        running.current = true;
        setBusy(true);
        setError('');
        setPending(request);
        try {
            const form = new FormData();
            form.append('client_key', request.key);
            form.append('file', request.file);
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: headers(),
                body: form,
            });
            if (response.status === 422) {
                setPending(null);
                setError('File rejected. Check the file type, name or limits.');
                return;
            }
            if (response.status === 503) {
                setError(
                    'Attachment scanning or intake is unavailable. Retry later.',
                );
                return;
            }
            if (!response.ok) throw new Error('Upload not confirmed');
            const data: unknown = await response.json();
            if (
                !data ||
                typeof data !== 'object' ||
                !('attachment' in data) ||
                !validAttachment(data.attachment)
            ) {
                throw new Error('Invalid upload receipt');
            }
            // Re-read the server's complete authoritative list, rather than
            // deriving a send authorization from a partial mutation receipt.
            setReceipt({ scope, items: [], manifest: null, status: 'loading' });
            setRefresh((value) => value + 1);
            setPending(null);
        } catch {
            setError(
                'Upload not confirmed. Retry the same file or reload the list.',
            );
        } finally {
            running.current = false;
            setBusy(false);
        }
    }

    async function remove(id: string) {
        if (!scope || !ready || running.current || retry) return;
        running.current = true;
        setBusy(true);
        setError('');
        try {
            const response = await fetch(endpoint + '/' + id, {
                method: 'DELETE',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: headers(),
            });
            if (!response.ok) throw new Error('Removal not confirmed');
            setReceipt({ scope, items: [], manifest: null, status: 'loading' });
            setRefresh((value) => value + 1);
        } catch {
            setError('Removal not confirmed. Reload the attachment list.');
            setReceipt({ scope, items: [], manifest: null, status: 'error' });
        } finally {
            running.current = false;
            setBusy(false);
        }
    }

    function discardRetry() {
        if (running.current) return;
        setPending(null);
        reload();
    }

    return {
        scope: endpoint,
        items,
        manifest,
        ready,
        busy,
        error,
        retry,
        loadFailed: current?.status === 'error',
        reload,
        upload,
        remove,
        discardRetry,
        isRunning: () => running.current,
    };
}
