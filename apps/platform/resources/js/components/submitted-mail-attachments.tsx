import { useEffect, useState } from 'react';
import type { DraftAttachment } from '@/hooks/use-private-draft-attachments';

export default function SubmittedMailAttachments({
    endpoint,
}: {
    endpoint: string;
}) {
    const [expanded, setExpanded] = useState(false);
    const [result, setResult] = useState<{
        items: DraftAttachment[];
        error: boolean;
    } | null>(null);

    useEffect(() => {
        if (!expanded) return;
        const controller = new AbortController();
        void (async () => {
            try {
                const response = await fetch(endpoint, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok)
                    throw new Error('Attachment list unavailable');
                const data = (await response.json()) as {
                    attachments?: DraftAttachment[];
                };
                if (
                    !Array.isArray(data.attachments) ||
                    data.attachments.length > 3 ||
                    !data.attachments.every(
                        (item) =>
                            item &&
                            typeof item.id === 'string' &&
                            /^[0-9a-f-]{36}$/i.test(item.id) &&
                            typeof item.name === 'string' &&
                            Number.isSafeInteger(item.bytes) &&
                            item.bytes > 0 &&
                            item.bytes <= 8 * 1024 * 1024 &&
                            item.state === 'clean_private',
                    )
                ) {
                    throw new Error('Invalid attachment receipt');
                }
                if (!controller.signal.aborted) {
                    setResult({ items: data.attachments, error: false });
                }
            } catch {
                if (!controller.signal.aborted)
                    setResult({ items: [], error: true });
            }
        })();
        return () => controller.abort();
    }, [endpoint, expanded]);

    return (
        <section
            className="m-4 rounded-xl border p-3"
            aria-label="Submitted attachments"
        >
            <button
                type="button"
                aria-expanded={expanded}
                className="rounded-lg border px-3 py-2 text-xs font-semibold"
                onClick={() => {
                    setResult(null);
                    setExpanded((value) => !value);
                }}
            >
                {expanded
                    ? 'Hide private attachments'
                    : 'View private attachments'}
            </button>
            {expanded && (
                <div className="mt-2 space-y-2">
                    {!result ? (
                        <p role="status" className="text-xs">
                            Checking frozen attachment list…
                        </p>
                    ) : result.error ? (
                        <p role="alert" className="text-xs">
                            Attachment list could not be verified. Close and
                            reopen to retry.
                        </p>
                    ) : (
                        result.items.map((item) => (
                            <div
                                key={item.id}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-2"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="text-xs font-semibold break-all">
                                        {item.name}
                                    </p>
                                    <p className="text-muted-foreground text-xs">
                                        {Math.ceil(item.bytes / 1024)} KiB ·
                                        sender copy
                                    </p>
                                </div>
                                <a
                                    className="rounded-lg border px-3 py-2 text-xs"
                                    href={
                                        endpoint + '/' + item.id + '/download'
                                    }
                                    download
                                >
                                    Download verified file
                                </a>
                            </div>
                        ))
                    )}
                </div>
            )}
        </section>
    );
}
