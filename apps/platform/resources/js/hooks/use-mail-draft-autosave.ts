import { useCallback, useEffect, useRef, useState } from 'react';

export type DraftFields = {
    recipient_type: 'external' | 'internal';
    recipient_email: string | null;
    recipient_id: number | null;
    cc_addresses: string[];
    bcc_addresses: string[];
    reply_to_id: number | null;
    subject: string;
    body: string;
};

type DraftReceipt = { draft_id: number; draft_revision: string };
type DraftRequest = DraftFields & {
    client_key: string;
    draft_id?: number;
    draft_revision?: string;
};
type DraftStatus = 'idle' | 'saving' | 'saved' | 'error' | 'conflict';

type Options = {
    base: string;
    fields: DraftFields;
    clientKey: string;
    active: boolean;
    busy: boolean;
};

export function recipientListIssue(fields: DraftFields): string | null {
    const extra = [...fields.cc_addresses, ...fields.bcc_addresses];
    if (!fields.recipient_email && extra.length > 0) {
        return 'Enter the primary recipient before adding Cc or Bcc.';
    }
    const addresses = fields.recipient_email
        ? [fields.recipient_email, ...extra]
        : [];
    if (addresses.length > 5) return 'Choose no more than five recipients.';
    if (
        addresses.some(
            (email) => !/^[^\s@<>,;"]+@[^\s@<>,;"]+\.[^\s@<>,;"]+$/.test(email),
        )
    ) {
        return 'Enter valid email addresses separated by commas.';
    }
    if (
        new Set(addresses.map((email) => email.toLowerCase())).size !==
        addresses.length
    ) {
        return 'Each address can appear only once in To, Cc or Bcc.';
    }
    return null;
}

const fingerprint = (fields: DraftFields) => JSON.stringify(fields);

function isReceipt(value: unknown): value is DraftReceipt {
    return (
        !!value &&
        typeof value === 'object' &&
        'draft_id' in value &&
        typeof value.draft_id === 'number' &&
        Number.isSafeInteger(value.draft_id) &&
        value.draft_id > 0 &&
        'draft_revision' in value &&
        typeof value.draft_revision === 'string' &&
        /^[a-f0-9]{64}$/.test(value.draft_revision)
    );
}

export function useMailDraftAutosave({
    base,
    fields,
    clientKey,
    active,
    busy,
}: Options) {
    const [draftId, setDraftId] = useState<number | null>(null);
    const [revision, setRevision] = useState<string | null>(null);
    const [saved, setSaved] = useState<string | null>(null);
    const [status, setStatus] = useState<DraftStatus>('idle');
    const [manual, setManual] = useState(false);
    const pending = useRef<DraftRequest | null>(null);
    const running = useRef(false);
    const suspended = useRef(false);
    const snapshot = fingerprint(fields);
    const hasContent = !!(
        fields.recipient_email ||
        fields.recipient_id ||
        fields.cc_addresses.length ||
        fields.bcc_addresses.length ||
        fields.subject ||
        fields.body
    );
    const dirty = saved === null ? hasContent : snapshot !== saved;
    const supported = draftId === null || revision !== null;
    const valid = recipientListIssue(fields) === null;

    const reset = (
        id: number | null = null,
        version: string | null = null,
        initial: DraftFields | null = null,
    ) => {
        setDraftId(id);
        setRevision(version);
        setSaved(initial ? fingerprint(initial) : null);
        setStatus('idle');
        setManual(false);
        pending.current = null;
        suspended.current = false;
    };

    const save = useCallback(
        async (request: DraftRequest) => {
            if (running.current || suspended.current) return;
            running.current = true;
            pending.current = request;
            setStatus('saving');
            setManual(false);
            try {
                const xsrf = document.cookie
                    .split('; ')
                    .find((part) => part.startsWith('XSRF-TOKEN='))
                    ?.slice('XSRF-TOKEN='.length);
                const response = await fetch(base + '/drafts/autosave', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        ...(xsrf
                            ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) }
                            : {}),
                    },
                    body: JSON.stringify(request),
                });
                if (response.status === 409) {
                    setStatus('conflict');
                    return;
                }
                if (!response.ok) throw new Error('Draft save failed');
                const receipt: unknown = await response.json();
                if (!isReceipt(receipt))
                    throw new Error('Invalid draft receipt');
                setDraftId(receipt.draft_id);
                setRevision(receipt.draft_revision);
                setSaved(
                    fingerprint({
                        recipient_type: request.recipient_type,
                        recipient_email: request.recipient_email,
                        recipient_id: request.recipient_id,
                        cc_addresses: request.cc_addresses,
                        bcc_addresses: request.bcc_addresses,
                        reply_to_id: request.reply_to_id,
                        subject: request.subject,
                        body: request.body,
                    }),
                );
                pending.current = null;
                setStatus('saved');
            } catch {
                // Preserve the exact pending request in memory. Retrying a
                // changed payload after a lost create response could conflict.
                setStatus('error');
            } finally {
                running.current = false;
            }
        },
        [base],
    );

    useEffect(() => {
        if (
            !active ||
            !supported ||
            busy ||
            !clientKey ||
            !valid ||
            status === 'saving' ||
            status === 'error' ||
            status === 'conflict' ||
            (!manual && !dirty)
        ) {
            return;
        }
        const timer = window.setTimeout(
            () => {
                void save(
                    pending.current ?? {
                        ...fields,
                        client_key: clientKey,
                        ...(draftId !== null ? { draft_id: draftId } : {}),
                        ...(revision ? { draft_revision: revision } : {}),
                    },
                );
            },
            manual ? 0 : 6000,
        );
        return () => window.clearTimeout(timer);
    }, [
        active,
        supported,
        busy,
        clientKey,
        valid,
        status,
        manual,
        dirty,
        fields,
        draftId,
        revision,
        save,
    ]);

    const saveNow = () => {
        if (!supported || !valid || status === 'conflict' || running.current) {
            return;
        }
        if (status === 'error') setStatus('idle');
        setManual(true);
    };

    const suspendForSend = () => {
        if (running.current || pending.current !== null) return false;
        suspended.current = true;
        return true;
    };

    const resumeAfterSend = () => {
        suspended.current = false;
    };

    return {
        draftId,
        revision,
        status,
        dirty,
        supported,
        valid,
        reset,
        saveNow,
        suspendForSend,
        resumeAfterSend,
        isSaving: () => running.current,
    };
}
