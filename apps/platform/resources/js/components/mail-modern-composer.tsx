import MailHtmlPreview from '@/components/mail-html-preview';
import {
    AlertCircle,
    Bold,
    CheckCircle2,
    Code,
    Eye,
    FileText,
    Italic,
    Link2,
    List,
    ListOrdered,
    Paperclip,
    Pencil,
    Quote,
    RefreshCw,
    Send,
    Sparkles,
    Trash2,
    Undo2,
    X,
} from 'lucide-react';
import {
    type Dispatch,
    type DragEvent,
    type KeyboardEvent,
    type SetStateAction,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';

export type ComposerContact = {
    id: number;
    name: string;
    role: string;
};

export type ComposerTemplate = {
    kind: string;
    subject: string;
    category: string;
    heading: string;
    intro: string;
    notice: string;
};

export type ComposerPreviewState = {
    subject: string;
    body: string;
    revision: number;
};

export type ComposerAttachmentsApi = {
    items: Array<{ id: string; name: string; bytes: number }>;
    ready: boolean;
    loadFailed: boolean;
    busy: boolean;
    error: string | null;
    scope: string;
    retry: { file: File; key: string } | null;
    reload: () => void;
    upload: (file: File, key?: string) => Promise<unknown> | void;
    remove: (id: string) => Promise<unknown> | void;
    discardRetry: () => void;
};

export type ComposerDraftAutosaveState = {
    supported: boolean;
    status: 'idle' | 'saving' | 'saved' | 'error' | 'conflict';
    valid: boolean;
    dirty: boolean;
};

type Props = {
    base: string;
    busy: boolean;
    draftId: number | null;
    replyId: number | null;
    composerMinimized: boolean;
    setComposerMinimized: Dispatch<SetStateAction<boolean>>;
    composerFocused: boolean;
    setComposerFocused: Dispatch<SetStateAction<boolean>>;
    closeComposer: () => void;
    recipientType: 'external' | 'internal';
    setRecipientType: (next: 'external' | 'internal') => void;
    recipientEmail: string;
    setRecipientEmail: (next: string) => void;
    ccText: string;
    setCcText: (next: string) => void;
    bccText: string;
    setBccText: (next: string) => void;
    recipientId: string;
    setRecipientId: (next: string) => void;
    directory: ComposerContact[];
    templates: ComposerTemplate[];
    externalOutbound: { from?: string | null; state?: string };
    subject: string;
    setSubject: (next: string) => void;
    body: string;
    setBody: (next: string) => void;
    attachmentStorageReady: boolean;
    attachmentCanSend: boolean;
    attachmentIntakeEnabled: boolean;
    attachments: ComposerAttachmentsApi;
    composePreview: ComposerPreviewState | null;
    setComposePreview: Dispatch<SetStateAction<ComposerPreviewState | null>>;
    draftAutosave: ComposerDraftAutosaveState;
    sendBlockReason: string | null;
    submit: (action: 'send' | 'draft') => void;
};

const EMAIL_PATTERN = /^[^\s@<>,;"]+@[^\s@<>,;"]+\.[^\s@<>,;"]+$/;

function parseEmailList(raw: string): string[] {
    return raw
        .split(/[\s,;]+/)
        .map((item) => item.trim())
        .filter((item) => item.length > 0);
}

export default function MailModernComposer({
    base,
    busy,
    draftId,
    replyId,
    composerMinimized,
    setComposerMinimized,
    composerFocused,
    setComposerFocused,
    closeComposer,
    recipientType,
    setRecipientType,
    recipientEmail,
    setRecipientEmail,
    ccText,
    setCcText,
    bccText,
    setBccText,
    recipientId,
    setRecipientId,
    directory,
    templates,
    externalOutbound,
    subject,
    setSubject,
    body,
    setBody,
    attachmentStorageReady,
    attachmentCanSend,
    attachmentIntakeEnabled,
    attachments,
    composePreview,
    setComposePreview,
    draftAutosave,
    sendBlockReason,
    submit,
}: Props) {
    const textareaRef = useRef<HTMLTextAreaElement | null>(null);
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const [showCc, setShowCc] = useState(ccText.trim().length > 0);
    const [showBcc, setShowBcc] = useState(bccText.trim().length > 0);
    const [showTemplates, setShowTemplates] = useState(false);
    const [isDragging, setIsDragging] = useState(false);
    const [pendingFile, setPendingFile] = useState<File | null>(null);
    const [undoSeconds, setUndoSeconds] = useState<number | null>(null);

    const activeTab: 'write' | 'preview' = composePreview ? 'preview' : 'write';

    const ccChips = useMemo(() => parseEmailList(ccText), [ccText]);
    const bccChips = useMemo(() => parseEmailList(bccText), [bccText]);
    const trimmedTo = recipientEmail.trim();
    const toValid = trimmedTo.length > 0 && EMAIL_PATTERN.test(trimmedTo);

    useEffect(() => {
        if (ccText.trim().length > 0) setShowCc(true);
    }, [ccText]);

    useEffect(() => {
        if (bccText.trim().length > 0) setShowBcc(true);
    }, [bccText]);

    // Auto-upload queued attachment once private draft is created & ready.
    useEffect(() => {
        if (
            pendingFile &&
            draftId &&
            attachments.ready &&
            attachmentIntakeEnabled &&
            !attachments.busy
        ) {
            const fileToUpload = pendingFile;
            setPendingFile(null);
            void attachments.upload(fileToUpload);
        }
    }, [pendingFile, draftId, attachments, attachmentIntakeEnabled]);

    // 5-second Undo Send countdown timer.
    useEffect(() => {
        if (undoSeconds === null) return;
        if (undoSeconds <= 0) {
            setUndoSeconds(null);
            submit('send');
            return;
        }
        const timer = window.setTimeout(() => {
            setUndoSeconds((prev) => (prev === null ? null : prev - 1));
        }, 1000);
        return () => window.clearTimeout(timer);
    }, [undoSeconds, submit]);

    // Cancel pending send if validation becomes blocked.
    useEffect(() => {
        if (sendBlockReason !== null && undoSeconds !== null) {
            setUndoSeconds(null);
        }
    }, [sendBlockReason, undoSeconds]);

    const applyFormat = (prefix: string, suffix = '', placeholder = 'text') => {
        const el = textareaRef.current;
        if (!el) {
            setBody(`${body}${prefix}${placeholder}${suffix}`);
            return;
        }
        const start = el.selectionStart ?? body.length;
        const end = el.selectionEnd ?? body.length;
        const selected = body.slice(start, end) || placeholder;
        const next = `${body.slice(0, start)}${prefix}${selected}${suffix}${body.slice(end)}`;
        if (next.length <= 12000) {
            setBody(next);
            window.requestAnimationFrame(() => {
                el.focus();
                const cursorStart = start + prefix.length;
                el.setSelectionRange(
                    cursorStart,
                    cursorStart + selected.length,
                );
            });
        }
    };

    const insertSignature = () => {
        const sender = externalOutbound.from ?? 'info@kmjtechno.com';
        const sig = `\n\n—\nKMJ TECHNO\n${sender} · https://kmjtechno.com`;
        if (body.length + sig.length <= 12000) {
            setBody(`${body.trimEnd()}${sig}`);
        }
    };

    const handleAttachFile = (file: File | undefined) => {
        if (!file || !attachmentStorageReady || !attachmentIntakeEnabled) {
            return;
        }
        if (attachments.items.length >= 3) return;
        if (draftId && attachments.ready) {
            void attachments.upload(file);
            return;
        }
        setPendingFile(file);
        if (!busy && draftAutosave.status !== 'saving') {
            submit('draft');
        }
    };

    const handleDrop = (event: DragEvent<HTMLDivElement>) => {
        event.preventDefault();
        setIsDragging(false);
        const file = event.dataTransfer.files?.[0];
        handleAttachFile(file);
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLElement>) => {
        if (!(event.ctrlKey || event.metaKey)) return;
        const key = event.key.toLowerCase();
        if (event.key === 'Enter') {
            event.preventDefault();
            if (sendBlockReason === null && undoSeconds === null) {
                setUndoSeconds(5);
            }
            return;
        }
        if (key === 'b') {
            event.preventDefault();
            applyFormat('**', '**', 'bold text');
        } else if (key === 'i') {
            event.preventDefault();
            applyFormat('*', '*', 'italic text');
        } else if (key === 'k') {
            event.preventDefault();
            applyFormat('[', '](https://kmjtechno.com)', 'link text');
        }
    };

    const mentionsAttachment = useMemo(
        () =>
            /\b(attach(?:ed|ment|ments|ing)?|enclosed|pdf|invoice|resume|brochure)\b/i.test(
                body,
            ),
        [body],
    );
    const showMissingAttachmentHint =
        mentionsAttachment &&
        attachments.items.length === 0 &&
        !pendingFile &&
        body.trim().length > 0;

    const removeChip = (
        target: string,
        list: string[],
        setter: (next: string) => void,
    ) => {
        setter(list.filter((item) => item !== target).join(', '));
    };

    const openPreviewTab = () => {
        setComposePreview((old) => ({
            subject,
            body,
            revision: (old?.revision ?? 0) + 1,
        }));
    };

    const headerTitle =
        subject.trim().length > 0
            ? subject.trim()
            : draftId
              ? 'Edit draft'
              : replyId
                ? 'Reply'
                : 'New message';

    return (
        <div
            className={
                'kmj-mail-compose-overlay-layout ' +
                (composerMinimized ? 'is-minimized' : '')
            }
        >
            <div
                className={
                    'kmj-mail-floating-compose kmj-mail-modern-composer ' +
                    (isDragging ? 'is-dragging' : '')
                }
                aria-label="Mail composer"
                role="region"
                onDragOver={(event) => {
                    event.preventDefault();
                    if (attachmentStorageReady && attachmentIntakeEnabled) {
                        setIsDragging(true);
                    }
                }}
                onDragLeave={() => setIsDragging(false)}
                onDrop={handleDrop}
            >
                <div className="p-4 sm:p-5">
                    <div className="kmj-mail-compose-head">
                        <strong className="flex min-w-0 items-center gap-2 truncate text-sm">
                            <Pencil className="size-3.5 shrink-0 text-red-400" />
                            <span className="truncate">{headerTitle}</span>
                        </strong>
                        <div className="flex shrink-0 items-center gap-1.5">
                            {!composerMinimized && (
                                <div
                                    className="kmj-mail-composer-tabs"
                                    role="group"
                                    aria-label="Composer mode"
                                >
                                    <button
                                        type="button"
                                        aria-pressed={activeTab === 'write'}
                                        onClick={() => setComposePreview(null)}
                                        className={
                                            activeTab === 'write'
                                                ? 'is-active'
                                                : ''
                                        }
                                    >
                                        Write
                                    </button>
                                    <button
                                        type="button"
                                        aria-pressed={activeTab === 'preview'}
                                        aria-label="Preview HTML"
                                        disabled={busy}
                                        onClick={openPreviewTab}
                                        className={
                                            activeTab === 'preview'
                                                ? 'is-active'
                                                : ''
                                        }
                                    >
                                        <Eye className="size-3" />
                                        Preview
                                    </button>
                                </div>
                            )}
                            {!composerMinimized && (
                                <button
                                    type="button"
                                    aria-pressed={composerFocused}
                                    onClick={() =>
                                        setComposerFocused((old) => !old)
                                    }
                                    className="kmj-mail-focus-toggle rounded-md border px-2.5 text-xs"
                                >
                                    {composerFocused
                                        ? 'Show message list'
                                        : 'Focus composer'}
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() =>
                                    setComposerMinimized((old) => !old)
                                }
                                aria-label={
                                    composerMinimized
                                        ? 'Expand composer'
                                        : 'Minimize composer'
                                }
                                title={
                                    composerMinimized ? 'Expand' : 'Minimize'
                                }
                                className="rounded-md border border-white/20 px-2 text-sm"
                            >
                                {composerMinimized ? '+' : '−'}
                            </button>
                            <button
                                type="button"
                                onClick={closeComposer}
                                disabled={busy}
                                aria-label="Close compose window"
                                className="rounded-md border border-white/20 p-1"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                    </div>

                    {isDragging && (
                        <div className="mb-3 rounded-xl border border-dashed border-red-400/70 bg-red-500/10 px-4 py-3 text-center text-xs font-semibold text-red-200">
                            Drop file here to auto-save private draft &amp; scan
                            with ClamAV
                        </div>
                    )}

                    <div className="space-y-2.5">
                        {/* Compact From + Recipient Type Row */}
                        <div
                            className="kmj-mail-composer-row flex flex-wrap items-center justify-between gap-2"
                            role="group"
                            aria-label="Recipient type"
                        >
                            <span className="text-muted-foreground text-xs">
                                From{' '}
                                <strong className="text-foreground font-semibold">
                                    {externalOutbound.from ??
                                        'KMJ domain sender'}
                                </strong>
                            </span>
                            <div className="inline-flex rounded-lg border border-white/10 bg-white/[0.03] p-0.5">
                                <button
                                    type="button"
                                    aria-pressed={recipientType === 'external'}
                                    disabled={replyId !== null}
                                    onClick={() => setRecipientType('external')}
                                    className={
                                        'rounded-md px-2.5 py-1 text-xs font-semibold transition ' +
                                        (recipientType === 'external'
                                            ? 'bg-red-600/90 text-white'
                                            : 'text-muted-foreground hover:text-foreground')
                                    }
                                >
                                    External email
                                </button>
                                <button
                                    type="button"
                                    aria-pressed={recipientType === 'internal'}
                                    disabled={replyId !== null}
                                    onClick={() => {
                                        setCcText('');
                                        setBccText('');
                                        setRecipientType('internal');
                                    }}
                                    className={
                                        'rounded-md px-2.5 py-1 text-xs font-semibold transition ' +
                                        (recipientType === 'internal'
                                            ? 'bg-red-600/90 text-white'
                                            : 'text-muted-foreground hover:text-foreground')
                                    }
                                >
                                    KMJ colleague
                                </button>
                            </div>
                        </div>

                        {replyId !== null && (
                            <p className="text-muted-foreground text-xs">
                                Replying in the original conversation. Use
                                Forward to choose another recipient.
                            </p>
                        )}

                        {/* Compact Inline To / Cc / Bcc */}
                        {recipientType === 'external' ? (
                            <div className="space-y-1.5">
                                <div className="kmj-mail-composer-row flex items-center gap-2">
                                    <span className="text-muted-foreground w-8 shrink-0 text-xs font-semibold">
                                        To
                                    </span>
                                    <input
                                        type="email"
                                        aria-label="External recipient email address"
                                        readOnly={replyId !== null}
                                        inputMode="email"
                                        autoComplete="email"
                                        maxLength={254}
                                        placeholder="recipient@company.com"
                                        value={recipientEmail}
                                        onChange={(event) =>
                                            setRecipientEmail(
                                                event.target.value,
                                            )
                                        }
                                        className="text-foreground min-w-0 flex-1 bg-transparent py-1.5 text-sm focus:outline-none"
                                    />
                                    {trimmedTo.length > 0 &&
                                        (toValid ? (
                                            <CheckCircle2
                                                className="size-4 shrink-0 text-emerald-400"
                                                aria-hidden="true"
                                            />
                                        ) : (
                                            <AlertCircle
                                                className="size-4 shrink-0 text-amber-400"
                                                aria-hidden="true"
                                            />
                                        ))}
                                    {replyId === null && (
                                        <div className="flex shrink-0 items-center gap-1">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setShowCc((prev) => !prev)
                                                }
                                                className={
                                                    'rounded px-1.5 py-0.5 text-[11px] font-semibold transition ' +
                                                    (showCc
                                                        ? 'bg-white/10 text-white'
                                                        : 'text-muted-foreground hover:text-foreground')
                                                }
                                            >
                                                Cc
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setShowBcc((prev) => !prev)
                                                }
                                                className={
                                                    'rounded px-1.5 py-0.5 text-[11px] font-semibold transition ' +
                                                    (showBcc
                                                        ? 'bg-white/10 text-white'
                                                        : 'text-muted-foreground hover:text-foreground')
                                                }
                                            >
                                                Bcc
                                            </button>
                                        </div>
                                    )}
                                </div>

                                {replyId === null && showCc && (
                                    <div className="kmj-mail-composer-row space-y-1">
                                        <div className="flex items-center gap-2">
                                            <span className="text-muted-foreground w-8 shrink-0 text-xs font-medium">
                                                Cc
                                            </span>
                                            <input
                                                aria-label="Cc addresses"
                                                value={ccText}
                                                onChange={(event) =>
                                                    setCcText(
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={1024}
                                                placeholder="copy@example.com"
                                                className="text-foreground min-w-0 flex-1 bg-transparent py-1 text-sm focus:outline-none"
                                            />
                                        </div>
                                        {ccChips.length > 0 && (
                                            <div className="flex flex-wrap gap-1 pl-10">
                                                {ccChips.map((addr) => (
                                                    <span
                                                        key={addr}
                                                        className={
                                                            'kmj-mail-composer-chip ' +
                                                            (EMAIL_PATTERN.test(
                                                                addr,
                                                            )
                                                                ? 'is-valid'
                                                                : 'is-invalid')
                                                        }
                                                    >
                                                        {addr}
                                                        <button
                                                            type="button"
                                                            aria-label={`Remove ${addr}`}
                                                            onClick={() =>
                                                                removeChip(
                                                                    addr,
                                                                    ccChips,
                                                                    setCcText,
                                                                )
                                                            }
                                                        >
                                                            <X className="size-3" />
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                )}

                                {replyId === null && showBcc && (
                                    <div className="kmj-mail-composer-row space-y-1">
                                        <div className="flex items-center gap-2">
                                            <span className="text-muted-foreground w-8 shrink-0 text-xs font-medium">
                                                Bcc
                                            </span>
                                            <input
                                                aria-label="Bcc addresses"
                                                value={bccText}
                                                onChange={(event) =>
                                                    setBccText(
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={1024}
                                                placeholder="private@example.com"
                                                className="text-foreground min-w-0 flex-1 bg-transparent py-1 text-sm focus:outline-none"
                                            />
                                        </div>
                                        {bccChips.length > 0 && (
                                            <div className="flex flex-wrap gap-1 pl-10">
                                                {bccChips.map((addr) => (
                                                    <span
                                                        key={addr}
                                                        className={
                                                            'kmj-mail-composer-chip ' +
                                                            (EMAIL_PATTERN.test(
                                                                addr,
                                                            )
                                                                ? 'is-valid'
                                                                : 'is-invalid')
                                                        }
                                                    >
                                                        {addr}
                                                        <button
                                                            type="button"
                                                            aria-label={`Remove ${addr}`}
                                                            onClick={() =>
                                                                removeChip(
                                                                    addr,
                                                                    bccChips,
                                                                    setBccText,
                                                                )
                                                            }
                                                        >
                                                            <X className="size-3" />
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        ) : (
                            <div className="kmj-mail-composer-row flex items-center gap-2">
                                <span className="text-muted-foreground w-8 shrink-0 text-xs font-semibold">
                                    To
                                </span>
                                <select
                                    aria-label="KMJ recipient"
                                    disabled={replyId !== null}
                                    value={recipientId}
                                    onChange={(event) =>
                                        setRecipientId(event.target.value)
                                    }
                                    className="bg-background text-foreground min-h-9 min-w-0 flex-1 rounded-lg border border-white/10 px-2.5 text-sm"
                                >
                                    <option value="">
                                        Select an approved team member
                                    </option>
                                    {directory.map((person) => (
                                        <option
                                            key={person.id}
                                            value={person.id}
                                        >
                                            {person.name} · {person.role}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}

                        {/* Inline Subject Row */}
                        <div className="kmj-mail-composer-row flex items-center gap-2">
                            <span className="text-muted-foreground w-14 shrink-0 text-xs font-semibold">
                                Subject
                            </span>
                            <input
                                value={subject}
                                onChange={(e) => setSubject(e.target.value)}
                                onKeyDown={handleKeyDown}
                                maxLength={180}
                                aria-label="Mail subject"
                                placeholder="What is this about?"
                                className="text-foreground min-w-0 flex-1 bg-transparent py-1.5 text-sm font-medium focus:outline-none"
                            />
                        </div>

                        {/* Modern Formatting & Quick-Insert Toolbar */}
                        {activeTab === 'write' && (
                            <div className="kmj-mail-composer-toolbar">
                                <div className="flex flex-wrap items-center gap-1">
                                    <button
                                        type="button"
                                        title="Bold"
                                        aria-label="Bold"
                                        onClick={() =>
                                            applyFormat('**', '**', 'bold text')
                                        }
                                    >
                                        <Bold className="size-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        title="Italic"
                                        aria-label="Italic"
                                        onClick={() =>
                                            applyFormat('*', '*', 'italic text')
                                        }
                                    >
                                        <Italic className="size-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        title="Bullet list"
                                        aria-label="Bullet list"
                                        onClick={() =>
                                            applyFormat('\n- ', '', 'List item')
                                        }
                                    >
                                        <List className="size-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        title="Numbered list"
                                        aria-label="Numbered list"
                                        onClick={() =>
                                            applyFormat(
                                                '\n1. ',
                                                '',
                                                'First item',
                                            )
                                        }
                                    >
                                        <ListOrdered className="size-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        title="Quote"
                                        aria-label="Quote"
                                        onClick={() =>
                                            applyFormat('\n> ', '', 'Quote')
                                        }
                                    >
                                        <Quote className="size-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        title="Link"
                                        aria-label="Insert link"
                                        onClick={() =>
                                            applyFormat(
                                                '[',
                                                '](https://kmjtechno.com)',
                                                'link text',
                                            )
                                        }
                                    >
                                        <Link2 className="size-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        title="Code"
                                        aria-label="Inline code"
                                        onClick={() =>
                                            applyFormat('`', '`', 'code')
                                        }
                                    >
                                        <Code className="size-3.5" />
                                    </button>
                                    <span
                                        className="mx-1 h-4 w-px bg-white/10"
                                        aria-hidden="true"
                                    />
                                    <button
                                        type="button"
                                        title="Insert KMJ signature"
                                        onClick={insertSignature}
                                        className="px-2 text-[11px] font-medium"
                                    >
                                        Signature
                                    </button>
                                    {templates.length > 0 && (
                                        <div className="relative">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setShowTemplates(
                                                        (prev) => !prev,
                                                    )
                                                }
                                                className="flex items-center gap-1 px-2 text-[11px] font-medium"
                                            >
                                                <FileText className="size-3" />
                                                Templates
                                            </button>
                                            {showTemplates && (
                                                <div className="absolute left-0 z-30 mt-1 w-64 rounded-xl border border-white/15 bg-[#0f1626] p-1.5 shadow-2xl">
                                                    {templates.map((tpl) => (
                                                        <button
                                                            key={tpl.kind}
                                                            type="button"
                                                            onClick={() => {
                                                                if (
                                                                    !subject.trim()
                                                                ) {
                                                                    setSubject(
                                                                        tpl.subject,
                                                                    );
                                                                }
                                                                setBody(
                                                                    [
                                                                        tpl.intro,
                                                                        tpl.notice,
                                                                    ].join(
                                                                        '\n\n',
                                                                    ),
                                                                );
                                                                setShowTemplates(
                                                                    false,
                                                                );
                                                            }}
                                                            className="block w-full rounded-lg px-2.5 py-1.5 text-left text-xs text-slate-200 hover:bg-white/10"
                                                        >
                                                            <span className="block truncate font-semibold">
                                                                {tpl.subject}
                                                            </span>
                                                            <span className="text-muted-foreground block truncate text-[10px]">
                                                                {tpl.category}
                                                            </span>
                                                        </button>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </div>
                                <a
                                    href="#kmj-ai-copilot"
                                    className="inline-flex items-center gap-1.5 rounded-lg border border-fuchsia-500/35 bg-fuchsia-500/15 px-2.5 py-1 text-[11px] font-semibold text-fuchsia-100 transition hover:bg-fuchsia-500/25"
                                >
                                    <Sparkles className="size-3" />
                                    KMJ AI
                                </a>
                            </div>
                        )}

                        {/* Writing Canvas OR Branded HTML Preview */}
                        {activeTab === 'write' ? (
                            <div className="relative">
                                <textarea
                                    ref={textareaRef}
                                    value={body}
                                    onChange={(e) => setBody(e.target.value)}
                                    onKeyDown={handleKeyDown}
                                    maxLength={12000}
                                    rows={10}
                                    aria-label="Message body"
                                    placeholder="Write your message… (Ctrl+Enter to send, drag & drop files to attach)"
                                    className="kmj-mail-composer-canvas w-full resize-y rounded-xl border border-white/10 bg-black/25 p-3.5 text-sm leading-6 focus:border-red-500/50 focus:outline-none"
                                />
                                <span className="text-muted-foreground mt-1 flex items-center justify-between text-[11px]">
                                    <span>
                                        Branded external email · HTML &amp;
                                        plain text
                                    </span>
                                    <span>
                                        {body.length.toLocaleString()}/12,000
                                    </span>
                                </span>
                            </div>
                        ) : (
                            <div className="space-y-2">
                                <div className="kmj-mail-compose-preview-actions">
                                    <span className="text-muted-foreground text-xs">
                                        Branded KMJ HTML Preview
                                    </span>
                                    <div className="flex items-center gap-1.5">
                                        {composePreview &&
                                            (composePreview.subject !==
                                                subject ||
                                                composePreview.body !==
                                                    body) && (
                                                <button
                                                    type="button"
                                                    onClick={openPreviewTab}
                                                    className="inline-flex items-center gap-1 rounded-lg border border-amber-400/40 bg-amber-500/10 px-2.5 py-1 text-xs font-semibold text-amber-200"
                                                >
                                                    <RefreshCw className="size-3" />
                                                    Refresh preview
                                                </button>
                                            )}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setComposePreview(null)
                                            }
                                            className="rounded-lg border border-white/15 px-2.5 py-1 text-xs"
                                        >
                                            Close preview
                                        </button>
                                    </div>
                                </div>
                                {composePreview && (
                                    <MailHtmlPreview
                                        key={composePreview.revision}
                                        base={base}
                                        mode="compose"
                                        subject={composePreview.subject}
                                        body={composePreview.body}
                                    />
                                )}
                            </div>
                        )}

                        {/* Compact Private Attachments Chips (Auto-draft enabled) */}
                        {attachmentStorageReady && (
                            <section
                                className="space-y-2"
                                aria-label="Draft attachments"
                            >
                                <input
                                    ref={fileInputRef}
                                    type="file"
                                    aria-label="Add attachment"
                                    accept=".pdf,.png,.jpg,.jpeg,.txt,.csv"
                                    disabled={
                                        busy ||
                                        attachments.busy ||
                                        !!attachments.retry ||
                                        !attachmentIntakeEnabled ||
                                        attachments.items.length >= 3
                                    }
                                    onChange={(event) => {
                                        const file = event.target.files?.[0];
                                        event.target.value = '';
                                        handleAttachFile(file);
                                    }}
                                    className="sr-only"
                                />

                                {(attachments.items.length > 0 ||
                                    pendingFile ||
                                    attachments.busy ||
                                    attachments.error ||
                                    attachments.loadFailed ||
                                    attachments.retry) && (
                                    <div className="rounded-xl border border-white/10 bg-white/[0.02] p-2.5">
                                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <span className="font-semibold text-slate-200">
                                                Private attachments (
                                                {attachments.items.length}/3 ·
                                                16 MiB)
                                            </span>
                                            <span className="text-muted-foreground text-[11px]">
                                                {attachmentCanSend
                                                    ? 'ClamAV verified before send'
                                                    : 'Encrypted in private draft'}
                                            </span>
                                        </div>

                                        {pendingFile && (
                                            <p
                                                role="status"
                                                className="mt-1.5 text-xs text-sky-300"
                                            >
                                                Auto-saving private draft to
                                                attach {pendingFile.name}…
                                            </p>
                                        )}

                                        {attachments.items.length > 0 && (
                                            <div className="mt-2 flex flex-wrap gap-1.5">
                                                {attachments.items.map(
                                                    (item) => (
                                                        <div
                                                            key={item.id}
                                                            className="flex items-center gap-2 rounded-lg border border-white/10 bg-black/30 px-2.5 py-1.5 text-xs"
                                                        >
                                                            <Paperclip className="size-3 text-emerald-400" />
                                                            <span className="max-w-[180px] truncate font-medium">
                                                                {item.name}
                                                            </span>
                                                            <span className="text-muted-foreground text-[11px]">
                                                                {Math.ceil(
                                                                    item.bytes /
                                                                        1024,
                                                                )}{' '}
                                                                KiB
                                                            </span>
                                                            <a
                                                                className="text-sky-300 hover:underline"
                                                                href={`${attachments.scope}/${item.id}/download`}
                                                                download
                                                            >
                                                                Download
                                                            </a>
                                                            <button
                                                                type="button"
                                                                disabled={
                                                                    busy ||
                                                                    attachments.busy ||
                                                                    !!attachments.retry
                                                                }
                                                                onClick={() =>
                                                                    void attachments.remove(
                                                                        item.id,
                                                                    )
                                                                }
                                                                aria-label="Remove"
                                                                title={`Remove ${item.name}`}
                                                                className="text-muted-foreground hover:text-red-400 disabled:opacity-40"
                                                            >
                                                                <X className="size-3.5" />
                                                            </button>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}

                                        {attachments.busy && (
                                            <p
                                                role="status"
                                                className="mt-1.5 text-xs"
                                            >
                                                Scanning private attachment…
                                            </p>
                                        )}
                                        {attachments.loadFailed && (
                                            <div className="mt-1.5 flex items-center gap-2 text-xs">
                                                <span role="status">
                                                    Attachment list unavailable.
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={attachments.reload}
                                                    className="rounded border px-2 py-0.5 text-xs"
                                                >
                                                    Reload
                                                </button>
                                            </div>
                                        )}
                                        {attachments.error && (
                                            <p
                                                role="alert"
                                                className="mt-1.5 text-xs text-amber-300"
                                            >
                                                {attachments.error}
                                            </p>
                                        )}
                                        {attachments.retry && (
                                            <div className="mt-2 flex flex-wrap gap-2">
                                                <button
                                                    type="button"
                                                    disabled={
                                                        busy ||
                                                        attachments.busy ||
                                                        !attachments.ready ||
                                                        !attachmentIntakeEnabled
                                                    }
                                                    onClick={() => {
                                                        const request =
                                                            attachments.retry;
                                                        if (request)
                                                            void attachments.upload(
                                                                request.file,
                                                                request.key,
                                                            );
                                                    }}
                                                    className="rounded-lg border px-2.5 py-1 text-xs"
                                                >
                                                    Retry same file
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={attachments.busy}
                                                    onClick={
                                                        attachments.discardRetry
                                                    }
                                                    className="rounded-lg border px-2.5 py-1 text-xs"
                                                >
                                                    Discard upload
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </section>
                        )}

                        {/* Forgotten Attachment Smart Guard */}
                        {showMissingAttachmentHint && (
                            <div
                                role="status"
                                className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-400/35 bg-amber-500/10 px-3 py-2 text-xs text-amber-200"
                            >
                                <span>
                                    You mentioned an attachment, but no files
                                    are attached yet.
                                </span>
                                {attachmentStorageReady &&
                                    attachmentIntakeEnabled && (
                                        <button
                                            type="button"
                                            disabled={busy || attachments.busy}
                                            onClick={() =>
                                                fileInputRef.current?.click()
                                            }
                                            className="inline-flex items-center gap-1 rounded-lg border border-amber-300/40 bg-amber-500/20 px-2.5 py-1 text-[11px] font-semibold text-amber-100 hover:bg-amber-500/30 disabled:opacity-40"
                                        >
                                            <Paperclip className="size-3" />
                                            Attach file
                                        </button>
                                    )}
                            </div>
                        )}

                        {/* 5-Second Undo Send Bar */}
                        {undoSeconds !== null && (
                            <div
                                role="status"
                                aria-live="assertive"
                                className="kmj-mail-undo-bar"
                            >
                                <span className="text-xs font-semibold text-white">
                                    Sending email in {undoSeconds}s…
                                </span>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setUndoSeconds(null);
                                            submit('send');
                                        }}
                                        className="rounded-lg bg-red-600 px-3 py-1 text-xs font-semibold text-white hover:bg-red-500"
                                    >
                                        Send now
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setUndoSeconds(null)}
                                        className="inline-flex items-center gap-1 rounded-lg border border-white/25 bg-white/10 px-3 py-1 text-xs font-semibold text-white hover:bg-white/20"
                                    >
                                        <Undo2 className="size-3.5" />
                                        Undo
                                    </button>
                                </div>
                            </div>
                        )}

                        {/* Compact Live Status Line */}
                        <div className="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                            <p
                                role="status"
                                aria-live="polite"
                                className="text-muted-foreground"
                                id="kmj-mail-draft-status"
                            >
                                {!draftAutosave.supported
                                    ? 'Automatic draft saving unavailable.'
                                    : draftAutosave.status === 'saving'
                                      ? 'Saving private draft…'
                                      : draftAutosave.status === 'conflict'
                                        ? 'Draft changed in another session. Reopen before sending.'
                                        : draftAutosave.status === 'error'
                                          ? 'Draft save not confirmed. Retry save before sending.'
                                          : !draftAutosave.valid
                                            ? 'Complete or clear recipient address to save.'
                                            : draftAutosave.dirty
                                              ? 'Unsaved changes · autosave active'
                                              : draftAutosave.status ===
                                                      'saved' || draftId
                                                ? 'Saved in your private KMJ mailbox'
                                                : 'Private draft autosave ready'}
                            </p>
                            <p
                                role="status"
                                aria-live="polite"
                                id="kmj-mail-send-status"
                                className="kmj-mail-send-status text-muted-foreground"
                            >
                                {sendBlockReason ??
                                    'Ready · Ctrl+Enter to send'}
                            </p>
                        </div>

                        {/* Unified Modern Action Footer */}
                        <div className="kmj-mail-composer-footer flex flex-wrap items-center justify-between gap-2 border-t border-white/10 pt-3">
                            <div className="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    disabled={
                                        !attachmentStorageReady ||
                                        !attachmentIntakeEnabled ||
                                        busy ||
                                        attachments.busy ||
                                        attachments.items.length >= 3
                                    }
                                    onClick={() =>
                                        fileInputRef.current?.click()
                                    }
                                    title={
                                        !attachmentStorageReady
                                            ? 'Attachment storage migration pending on server'
                                            : !attachmentIntakeEnabled
                                              ? 'Attachment intake disabled in server config'
                                              : attachments.items.length >= 3
                                                ? 'Maximum 3 attachments per email'
                                                : 'Attach PDF, PNG, JPG, TXT, or CSV (max 3 files / 16 MiB)'
                                    }
                                    className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-white/15 bg-white/[0.03] px-3 text-xs font-semibold text-slate-200 transition hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-40"
                                >
                                    <Paperclip className="size-3.5" />
                                    Attach
                                    {attachments.items.length > 0
                                        ? ` (${attachments.items.length})`
                                        : ''}
                                </button>
                                <span
                                    className="text-muted-foreground hidden text-[10px] sm:inline"
                                    aria-hidden="true"
                                >
                                    PDF/PNG/JPG/TXT/CSV · 3 files / 16 MiB
                                </span>
                                <button
                                    type="button"
                                    onClick={() => submit('draft')}
                                    disabled={
                                        busy ||
                                        draftAutosave.status === 'saving' ||
                                        draftAutosave.status === 'conflict' ||
                                        (draftAutosave.supported &&
                                            !draftAutosave.valid)
                                    }
                                    className="min-h-9 rounded-lg border border-white/15 px-3 text-xs font-semibold text-slate-200 transition hover:bg-white/10 disabled:opacity-40"
                                >
                                    {draftAutosave.status === 'error'
                                        ? 'Retry save'
                                        : 'Save draft'}
                                </button>
                                <button
                                    type="button"
                                    onClick={closeComposer}
                                    disabled={busy}
                                    title="Discard / close composer"
                                    aria-label="Discard draft"
                                    className="text-muted-foreground inline-flex min-h-9 items-center justify-center rounded-lg border border-transparent px-2.5 text-xs transition hover:border-white/15 hover:text-red-400"
                                >
                                    <Trash2 className="size-3.5" />
                                </button>
                            </div>

                            <button
                                type="button"
                                onClick={() => setUndoSeconds(5)}
                                disabled={
                                    sendBlockReason !== null ||
                                    undoSeconds !== null
                                }
                                aria-describedby="kmj-mail-send-status"
                                className="flex min-h-10 items-center gap-2 rounded-xl bg-red-600 px-5 text-sm font-semibold text-white shadow-lg shadow-red-600/20 transition hover:bg-red-500 disabled:opacity-40"
                            >
                                <Send className="size-4" />
                                {recipientType === 'external'
                                    ? 'Send email'
                                    : 'Send internally'}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
