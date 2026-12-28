import { formatIstStamp } from '@/lib/format-ist-date-time';
import { INDIA_DISPLAY_LOCALE } from '@/lib/india-region.mjs';
import { Head, router, usePage } from '@inertiajs/react';
import JmapOwnerInbox, {
    type NativeFolderStats,
    type NativePreview,
} from '@/components/jmap-owner-inbox';
import MailAiCopilot from '@/components/mail-ai-copilot';
import MailHtmlPreview from '@/components/mail-html-preview';
import SubmittedMailAttachments from '@/components/submitted-mail-attachments';
import '../../css/kmj-mail-approved.css';
import { useEffect, useMemo, useCallback, useState } from 'react';
import {
    recipientListIssue,
    useMailDraftAutosave,
} from '@/hooks/use-mail-draft-autosave';
import type { DraftFields } from '@/hooks/use-mail-draft-autosave';
import { usePrivateDraftAttachments } from '@/hooks/use-private-draft-attachments';
import {
    Archive,
    Cloud,
    Users,
    Mail,
    SlidersHorizontal,
    Sparkles,
    X,
    ArrowLeft,
    ChevronRight,
    Forward,
    ChevronLeft,
    FileText,
    Inbox,
    LockKeyhole,
    MailOpen,
    Pencil,
    RotateCcw,
    Search,
    Send,
    Star,
    RefreshCw,
    ShieldCheck,
    Trash2,
} from 'lucide-react';

type Contact = {
    id: number;
    name: string;
    role: string;
};
type MailItem = {
    id: number;
    thread_id: string;
    folder: string;
    subject: string;
    snippet: string;
    sender_user_id: number;
    recipient_user_id: number | null;
    recipient_email: string | null;
    sender_email: string | null;
    delivery_state: string | null;
    unread: boolean;
    starred: boolean;
    at: string;
};
type ThreadItem = {
    id: number;
    from_id: number;
    to_id: number | null;
    recipient_email: string | null;
    sender_email: string | null;
    delivery_state: string | null;
    starred: boolean;
    folder: string;
    subject: string;
    body: string;
    draft_revision?: string | null;
    recipient_extras?: { cc: string[]; bcc: string[] };
    has_submitted_attachments?: boolean;
    at: string;
};
type Template = {
    kind: string;
    subject: string;
    category: string;
    heading: string;
    intro: string;
    notice: string;
};
type Folder = 'inbox' | 'sent' | 'drafts' | 'archive' | 'starred' | 'trash';
type View = 'mail' | 'compose' | 'templates';

type Props = {
    audience: 'owner' | 'staff';
    workspaceMode: 'native_internal';
    templates: Template[];
    mailbox: {
        items: MailItem[];
        unread: number;
        total: number;
        page: number;
        page_size: number;
        has_more: boolean;
    };
    mailMetrics: {
        total_messages: number;
        unread: number;
        mail_text_bytes: number;
    };
    folder: Folder;
    q: string;
    selectedThread: { items: ThreadItem[]; thread_id: string } | null;
    selectedMessageId: number | null;
    directory: Contact[];
    myUserId: number;
    externalMailEnabled: boolean;
    attachmentStorageReady?: boolean;
    attachmentIntakeEnabled?: boolean;
    attachmentExternalDeliveryEnabled?: boolean;
    externalInboundPilotConfigured?: boolean;
    jmapOwnerInboxEnabled?: boolean;
    externalInbox?: {
        total: number;
        unread: number;
        matching: number;
        items: {
            id: number;
            sender: string;
            subject: string;
            at: string;
            unread: boolean;
        }[];
        selected: {
            id: number;
            sender: string;
            recipient: string;
            subject: string;
            body: string;
            at: string;
        } | null;
    } | null;
    externalOutbound: {
        state: 'not_activated' | 'ready_to_queue';
        from: string | null;
    };
    transportCanAttempt: boolean;
    testEnabled: boolean;
};

const folderDefs: { id: Folder; label: string; icon: typeof Inbox }[] = [
    { id: 'inbox', label: 'Inbox', icon: Inbox },
    { id: 'sent', label: 'Sent', icon: Send },
    { id: 'drafts', label: 'Drafts', icon: FileText },
    { id: 'archive', label: 'Archive', icon: Archive },
    { id: 'starred', label: 'Starred', icon: Star },
    { id: 'trash', label: 'Trash', icon: Trash2 },
];

export default function MailCenter({
    audience,
    templates,
    mailbox,
    mailMetrics,
    folder,
    q,
    selectedThread,
    selectedMessageId,
    directory,
    myUserId,
    externalOutbound,
    externalInboundPilotConfigured = false,
    externalInbox = null,
    jmapOwnerInboxEnabled = false,
    attachmentStorageReady = false,
    attachmentIntakeEnabled = false,
    attachmentExternalDeliveryEnabled = false,
}: Props) {
    const page = usePage();
    const flash = page.props.flash;
    const errors = page.props.errors;
    const status =
        flash &&
        typeof flash === 'object' &&
        'status' in flash &&
        typeof flash.status === 'string'
            ? flash.status
            : null;
    const errorText =
        errors && typeof errors === 'object'
            ? Object.values(errors).find((value) => typeof value === 'string')
            : null;

    const isOwner = audience === 'owner';
    const base = isOwner ? '/operator/mail' : '/team/mail';
    const [view, setView] = useState<View>('mail');
    const [nativePreview, setNativePreview] = useState<NativePreview | null>(
        null,
    );
    const [nativeBodyMode, setNativeBodyMode] = useState<'html' | 'plain'>(
        'html',
    );
    const [mailTab, setMailTab] = useState<
        'primary' | 'team' | 'updates' | 'system'
    >('primary');
    const nativeOnlyMode =
        audience === 'owner' && Boolean(jmapOwnerInboxEnabled);
    const [nativeStats, setNativeStats] = useState<NativeFolderStats | null>(
        null,
    );
    const [composerMinimized, setComposerMinimized] = useState(false);
    const [composerFocused, setComposerFocused] = useState(false);
    const [composePreview, setComposePreview] = useState<{
        subject: string;
        body: string;
        revision: number;
    } | null>(null);
    const handleNativePreview = useCallback((preview: typeof nativePreview) => {
        setNativePreview(preview);
        if (preview) {
            setView((current) => (current === 'compose' ? 'mail' : current));
        }
    }, []);
    const preferredComposerFocus = () =>
        window.matchMedia('(max-width: 1120px)').matches;
    const [search, setSearch] = useState(q);
    const activeSearch = q.trim();
    const [busy, setBusy] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [recipientId, setRecipientId] = useState('');
    const [recipientType, setRecipientType] = useState<'external' | 'internal'>(
        'external',
    );
    const [recipientEmail, setRecipientEmail] = useState('');
    const [ccText, setCcText] = useState('');
    const [bccText, setBccText] = useState('');
    const [clientKey, setClientKey] = useState('');
    const [subject, setSubject] = useState('');
    const [body, setBody] = useState('');
    const [replyId, setReplyId] = useState<number | null>(null);
    const draftFields = useMemo<DraftFields>(
        () => ({
            recipient_type: recipientType,
            recipient_email:
                recipientType === 'external'
                    ? recipientEmail.trim() || null
                    : null,
            recipient_id:
                recipientType === 'internal' && recipientId
                    ? Number(recipientId)
                    : null,
            cc_addresses:
                recipientType === 'external' && replyId === null
                    ? ccText
                          .split(',')
                          .map((value) => value.trim())
                          .filter(Boolean)
                    : [],
            bcc_addresses:
                recipientType === 'external' && replyId === null
                    ? bccText
                          .split(',')
                          .map((value) => value.trim())
                          .filter(Boolean)
                    : [],
            reply_to_id: replyId,
            subject,
            body,
        }),
        [
            recipientType,
            recipientEmail,
            recipientId,
            ccText,
            bccText,
            replyId,
            subject,
            body,
        ],
    );
    const draftAutosave = useMailDraftAutosave({
        base,
        fields: draftFields,
        clientKey,
        active: view === 'compose',
        busy,
    });
    const draftId = draftAutosave.draftId;
    const attachments = usePrivateDraftAttachments(
        base,
        draftId,
        view === 'compose',
        attachmentStorageReady,
        clientKey,
    );
    const draftBlocked =
        draftAutosave.status === 'saving' ||
        draftAutosave.status === 'error' ||
        draftAutosave.status === 'conflict';
    const canLeaveComposer = () => {
        if (view !== 'compose') return true;
        if (busy || draftAutosave.isSaving() || attachments.isRunning())
            return false;
        return (
            (!draftAutosave.dirty && !draftBlocked && !attachments.retry) ||
            window.confirm(
                'Leave the composer? Unsaved edits may be lost. Saved drafts remain in your mailbox.',
            )
        );
    };
    useEffect(() => {
        if (
            view !== 'compose' ||
            (!draftAutosave.dirty &&
                !draftBlocked &&
                !attachments.busy &&
                !attachments.retry)
        )
            return;
        const warn = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [
        view,
        draftAutosave.dirty,
        draftBlocked,
        attachments.busy,
        attachments.retry,
    ]);
    const [templateKind, setTemplateKind] = useState(templates[0]?.kind ?? '');
    const [templateQuery, setTemplateQuery] = useState('');
    const activeTemplate = templates.find((t) => t.kind === templateKind);
    const filteredTemplates = useMemo(
        () =>
            templates.filter((t) =>
                (t.subject + ' ' + t.category + ' ' + t.heading)
                    .toLowerCase()
                    .includes(templateQuery.toLowerCase()),
            ),
        [templateQuery, templates],
    );
    const contactName = (id: number | null | undefined) =>
        directory.find((c) => c.id === id)?.name ??
        (id === myUserId ? 'You' : 'Team member');

    const navigate = (
        nextFolder: Folder,
        message?: number,
        searchTerm: string = search,
        nextPage = 1,
    ) => {
        if (!canLeaveComposer()) return;
        setNativePreview(null);
        setView('mail');
        setSelectedIds([]);
        if (nextFolder !== folder) setMailTab('primary');
        setSearch(searchTerm);
        router.get(
            base,
            {
                folder: nextFolder,
                ...(searchTerm.trim() ? { q: searchTerm.trim() } : {}),
                ...(message ? { message } : {}),
                ...(nextPage > 1 ? { page: nextPage } : {}),
            },
            { preserveScroll: true },
        );
    };

    const startCompose = () => {
        if (!canLeaveComposer()) return false;
        setCcText('');
        setBccText('');
        setRecipientId('');
        setRecipientEmail('');
        setRecipientType('external');
        setClientKey(crypto.randomUUID());
        setSubject('');
        setBody('');
        draftAutosave.reset();
        setReplyId(null);
        setComposerMinimized(false);
        setComposerFocused(preferredComposerFocus());
        setComposePreview(null);
        setView('compose');
        return true;
    };

    const startReply = () => {
        if (!canLeaveComposer()) return false;
        const eligible = selectedThread?.items.filter((item) =>
            ['inbox', 'sent', 'archive'].includes(item.folder),
        );
        const latest =
            eligible?.find((item) => item.id === selectedMessageId) ??
            eligible?.at(-1);
        if (!latest) return;
        setCcText('');
        setBccText('');
        const other =
            latest.from_id === myUserId ? latest.to_id : latest.from_id;
        const external =
            latest.recipient_email ??
            (latest.from_id !== myUserId ? latest.sender_email : null);
        if (external) {
            setRecipientType('external');
            setRecipientEmail(external);
            setRecipientId('');
        } else {
            if (other === null) return;
            setRecipientType('internal');
            setRecipientId(String(other));
            setRecipientEmail('');
        }
        setClientKey(crypto.randomUUID());
        setSubject(
            latest.subject.toLowerCase().startsWith('re:')
                ? latest.subject
                : 'Re: ' + latest.subject,
        );
        setBody('');
        draftAutosave.reset();
        setReplyId(latest.id);
        setComposerMinimized(false);
        setComposerFocused(preferredComposerFocus());
        setComposePreview(null);
        setView('compose');
        return true;
    };

    const editDraft = () => {
        if (!canLeaveComposer()) return false;
        const drafts = selectedThread?.items.filter(
            (item) => item.folder === 'drafts',
        );
        const selected =
            drafts?.find((item) => item.id === selectedMessageId) ??
            drafts?.at(-1);
        if (!selected) return;
        const type =
            selected.recipient_email || selected.to_id === null
                ? 'external'
                : 'internal';
        setRecipientType(type);
        setRecipientEmail(selected.recipient_email ?? '');
        setCcText((selected.recipient_extras?.cc ?? []).join(', '));
        setBccText((selected.recipient_extras?.bcc ?? []).join(', '));
        setRecipientId(selected.to_id === null ? '' : String(selected.to_id));
        setClientKey(crypto.randomUUID());
        setSubject(selected.subject);
        setBody(selected.body);
        draftAutosave.reset(selected.id, selected.draft_revision ?? null, {
            recipient_type: type,
            recipient_email: selected.recipient_email,
            recipient_id: selected.to_id,
            cc_addresses: selected.recipient_extras?.cc ?? [],
            bcc_addresses: selected.recipient_extras?.bcc ?? [],
            reply_to_id: null,
            subject: selected.subject,
            body: selected.body,
        });
        setReplyId(null);
        setComposerMinimized(false);
        setComposerFocused(preferredComposerFocus());
        setComposePreview(null);
        setView('compose');
        return true;
    };

    const attachmentCanSend =
        recipientType === 'external' && attachmentExternalDeliveryEnabled;
    const sendBlockReason =
        busy || draftAutosave.status === 'saving' || attachments.busy
            ? 'A mail action is in progress.'
            : !attachments.ready || attachments.retry
              ? 'Verify the private attachment list before sending.'
              : attachments.items.length > 0 &&
                  (!attachmentCanSend || !attachments.manifest)
                ? 'Attachment delivery is not enabled for this draft. Remove attachments before sending.'
                : draftAutosave.status === 'error' ||
                    draftAutosave.status === 'conflict'
                  ? 'Resolve the draft save before sending.'
                  : recipientType === 'external' &&
                      externalOutbound.state !== 'ready_to_queue'
                    ? 'External sending is not activated. You can save a draft.'
                    : recipientType === 'external' &&
                        !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(
                            recipientEmail.trim(),
                        )
                      ? 'Enter a valid recipient email address.'
                      : recipientType === 'external' &&
                          recipientListIssue(draftFields)
                        ? recipientListIssue(draftFields)
                        : recipientType === 'internal' && !recipientId
                          ? 'Choose an approved colleague.'
                          : !subject.trim()
                            ? 'Enter a subject.'
                            : !body.trim()
                              ? 'Write your message.'
                              : null;

    const closeComposer = () => {
        if (!canLeaveComposer()) return;
        setView('mail');
    };

    const submit = (action: 'send' | 'draft') => {
        if (busy || draftAutosave.isSaving() || attachments.isRunning()) return;
        if (action === 'draft' && draftAutosave.supported) {
            draftAutosave.saveNow();
            return;
        }
        const external = recipientType === 'external';
        if (action === 'send' && sendBlockReason) return;
        if (!draftAutosave.suspendForSend()) return;

        const key = clientKey || crypto.randomUUID();
        setClientKey(key);
        setBusy(true);
        const destination = external
            ? {
                  recipient_email: recipientEmail.trim(),
                  cc_addresses: draftFields.cc_addresses,
                  bcc_addresses: draftFields.bcc_addresses,
              }
            : recipientId
              ? { recipient_id: Number(recipientId) }
              : {};
        const params =
            action === 'send' && !draftId
                ? {
                      ...destination,
                      subject,
                      body,
                      client_key: key,
                      ...(replyId ? { reply_to_id: replyId } : {}),
                  }
                : {
                      ...destination,
                      recipient_type: recipientType,
                      ...(action === 'draft' && draftId
                          ? { draft_id: draftId }
                          : {}),
                      ...(action === 'send' && draftAutosave.revision
                          ? { draft_revision: draftAutosave.revision }
                          : {}),
                      ...(action === 'send' && external && attachments.manifest
                          ? { attachment_manifest: attachments.manifest }
                          : {}),
                      ...(replyId ? { reply_to_id: replyId } : {}),
                      subject,
                      body,
                  };
        router.post(
            base +
                (action === 'draft'
                    ? '/drafts'
                    : draftId
                      ? '/drafts/' + draftId + '/send'
                      : external
                        ? '/send-external'
                        : '/send'),
            params,
            {
                preserveScroll: true,
                onFinish: () => {
                    draftAutosave.resumeAfterSend();
                    setBusy(false);
                },
                onSuccess: () => setView('mail'),
            },
        );
    };

    const actOnMessage = (
        operation: 'trash' | 'restore' | 'send-draft',
        id: number,
    ) => {
        if (busy) return;
        setBusy(true);
        const path =
            operation === 'send-draft'
                ? base + '/drafts/' + id + '/send'
                : base + '/messages/' + id + '/' + operation;
        router.post(
            path,
            {},
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    const manageMessages = (
        action:
            | 'star'
            | 'unstar'
            | 'read'
            | 'unread'
            | 'archive'
            | 'unarchive'
            | 'trash'
            | 'restore',
        ids: number[] = selectedIds,
    ) => {
        if (busy || ids.length === 0) return;
        setBusy(true);
        router.post(
            base + '/messages/manage',
            { ids, action, folder },
            {
                preserveScroll: true,
                onFinish: () => setBusy(false),
                onSuccess: () => setSelectedIds([]),
            },
        );
    };

    const forwardMessage = () => {
        const current =
            selectedThread?.items.find(
                (item) => item.id === selectedMessageId,
            ) ?? selectedThread?.items.at(-1);
        if (!current) return;
        setCcText('');
        setBccText('');
        setRecipientType('external');
        setRecipientEmail('');
        setRecipientId('');
        setClientKey(crypto.randomUUID());
        setSubject(
            current.subject.toLowerCase().startsWith('fwd:')
                ? current.subject
                : 'Fwd: ' + current.subject,
        );
        setBody(
            [
                '',
                '',
                '---------- Forwarded KMJ message ----------',
                'From: ' +
                    (current.sender_email ?? contactName(current.from_id)),
                'Date: ' + current.at,
                'Subject: ' + current.subject,
                '',
                current.body,
            ]
                .join('\n')
                .slice(0, 12000),
        );
        draftAutosave.reset();
        setReplyId(null);
        setComposerMinimized(false);
        setComposerFocused(preferredComposerFocus());
        setComposePreview(null);
        setView('compose');
        return true;
    };

    const deliveryLabel = (state: string | null) => {
        switch (state) {
            case 'queued':
                return 'Queued for SMTP';
            case 'submitting':
                return 'Submission status unknown';
            case 'mta_accepted':
                return 'Accepted by mail server';
            case 'failed':
                return 'Submission failed';
            case 'blocked':
                return 'Blocked by security policy';
            default:
                return null;
        }
    };

    const selected =
        selectedThread?.items.find((item) => item.id === selectedMessageId) ??
        selectedThread?.items.at(-1);
    const folderLabel =
        folderDefs.find((item) => item.id === folder)?.label ?? 'Mail';
    // These are UI filters on the current page only, not invented server-side
    // priority or spam classifiers. The actual full mailbox remains accessible.
    const visibleItems = useMemo(() => {
        if (mailTab === 'primary') return mailbox.items;
        return mailbox.items.filter((item) => {
            if (mailTab === 'team') return item.recipient_user_id !== null;
            if (mailTab === 'updates') {
                return /update|release|status|progress|milestone/i.test(
                    item.subject,
                );
            }
            return /system|security|password|verification|notice|alert/i.test(
                item.subject,
            );
        });
    }, [mailTab, mailbox.items]);
    const allPageSelected =
        visibleItems.length > 0 &&
        visibleItems.every((item) => selectedIds.includes(item.id));

    // app.tsx already mounts AppLayout (owner: OwnerModuleShell; staff: sidebar).
    // Nesting AppLayout here duplicates the entire top bar and sidebar.
    return (
        <>
            <Head title="KMJ Mail · Enterprise inbox and correspondence" />
            <div
                data-test="kmj-native-mail"
                data-view={view}
                data-compose-focus={
                    view === 'compose' && composerFocused && !composerMinimized
                }
                className="owner-admin-page kmj-admin-shell kmj-mail-approved-shell mx-auto flex w-full max-w-[1720px] min-w-0 flex-col gap-3 px-3 py-4 sm:px-5 lg:px-6"
            >
                <header
                    className="kmj-mail-hero"
                    aria-label="KMJ Mail Enterprise"
                >
                    <div className="kmj-mail-globe" aria-hidden="true">
                        <span className="kmj-mail-globe-k">K</span>
                    </div>
                    <div className="kmj-mail-hero-top">
                        <div className="kmj-mail-hero-brand">
                            <div className="kmj-mail-hero-icon">
                                <MailOpen aria-hidden="true" />
                            </div>
                            <div>
                                <p className="kmj-mail-eyebrow">
                                    KMJ TECHNO / ENTERPRISE COMMUNICATIONS
                                </p>
                                <h1>
                                    KMJ Mail <span>Enterprise</span>
                                </h1>
                                <p className="kmj-mail-hero-subtitle">
                                    Secure, private and AI-powered team mail for
                                    your organization.
                                </p>
                            </div>
                        </div>
                        <div className="kmj-mail-secure-panel">
                            <ShieldCheck size={26} aria-hidden="true" />
                            <div>
                                <strong>Private &amp; Secure</strong>
                                <small>
                                    Authorized KMJ team mail · AI by consent
                                </small>
                            </div>
                        </div>
                    </div>
                    <div
                        className="kmj-mail-metrics"
                        aria-label="Live private mailbox metrics"
                    >
                        <div className="kmj-mail-metric">
                            <span className="kmj-mail-metric-icon">
                                <Inbox size={22} />
                            </span>
                            <div>
                                <small>Unread</small>
                                <strong>
                                    {(nativeOnlyMode && nativeStats
                                        ? nativeStats.unread
                                        : mailMetrics.unread
                                    ).toLocaleString(INDIA_DISPLAY_LOCALE)}
                                </strong>
                            </div>
                        </div>
                        <div className="kmj-mail-metric">
                            <span className="kmj-mail-metric-icon">
                                <Mail size={22} />
                            </span>
                            <div>
                                <small>Total Messages</small>
                                <strong>
                                    {(nativeOnlyMode && nativeStats
                                        ? nativeStats.total
                                        : mailMetrics.total_messages
                                    ).toLocaleString(INDIA_DISPLAY_LOCALE)}
                                </strong>
                            </div>
                        </div>
                        <div className="kmj-mail-metric">
                            <span className="kmj-mail-metric-icon">
                                <Users size={22} />
                            </span>
                            <div>
                                <small>Team Recipients</small>
                                <strong>
                                    {directory
                                        .filter(
                                            (contact) =>
                                                contact.id !== myUserId,
                                        )
                                        .length.toLocaleString(
                                            INDIA_DISPLAY_LOCALE,
                                        )}
                                </strong>
                                <em>Authorized directory entries</em>
                            </div>
                        </div>
                        {!nativeOnlyMode && (
                            <div className="kmj-mail-metric">
                                <span className="kmj-mail-metric-icon">
                                    <Cloud size={22} />
                                </span>
                                <div>
                                    <small>Storage Used</small>
                                    <strong title="Approximate stored mail text only">
                                        {mailMetrics.mail_text_bytes.toLocaleString(
                                            INDIA_DISPLAY_LOCALE,
                                        )}{' '}
                                        B
                                    </strong>
                                    <em>Approx. mail text</em>
                                </div>
                            </div>
                        )}

                        <div className="kmj-mail-metric">
                            <span className="kmj-mail-metric-icon">
                                <Send size={22} />
                            </span>
                            <div>
                                <small>Mail Transport</small>
                                <strong className="kmj-mail-metric-status">
                                    <span
                                        className={
                                            externalOutbound.state ===
                                            'ready_to_queue'
                                                ? 'is-ready'
                                                : 'is-offline'
                                        }
                                    />
                                    {externalOutbound.state === 'ready_to_queue'
                                        ? 'SMTP ready'
                                        : 'Not activated'}
                                </strong>
                                <em>Acceptance ≠ inbox delivery</em>
                            </div>
                        </div>
                    </div>
                </header>

                {status && (
                    <p
                        role="status"
                        className="kmj-mail-status rounded-xl border border-red-500/20 bg-red-500/5 px-4 py-3 text-sm"
                    >
                        {status}
                    </p>
                )}
                {typeof errorText === 'string' && (
                    <p
                        role="alert"
                        className="kmj-mail-status rounded-xl border border-red-500/40 p-4 text-sm text-red-500"
                    >
                        {errorText}
                    </p>
                )}

                <div
                    className={
                        'kmj-mail-workspace-grid grid min-h-[640px] min-w-0 gap-3 ' +
                        (view === 'compose'
                            ? 'lg:grid-cols-[205px_minmax(0,1fr)] 2xl:grid-cols-[205px_minmax(0,1fr)_330px]'
                            : 'lg:grid-cols-[205px_minmax(285px,390px)_minmax(0,1fr)] 2xl:grid-cols-[205px_335px_minmax(0,1fr)_330px]')
                    }
                >
                    <aside
                        aria-label="Mail folders"
                        className="kmj-mail-folders from-card to-background min-w-0 rounded-2xl border border-slate-700/40 bg-gradient-to-b p-3 shadow-[0_18px_40px_-30px_rgba(0,0,0,0.8)]"
                    >
                        <button
                            type="button"
                            onClick={() => {
                                if (view === 'compose') {
                                    setComposerMinimized(false);
                                    setComposerFocused(true);
                                } else {
                                    startCompose();
                                }
                            }}
                            className="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#e32143] to-[#b91035] px-4 text-sm font-bold text-white shadow-[0_12px_25px_-15px_rgba(240,42,76,0.9)] transition hover:brightness-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500"
                        >
                            <Pencil className="size-4" /> Compose
                        </button>
                        <nav
                            aria-label="Private mail folders"
                            className="mt-4 grid grid-cols-2 gap-1 sm:grid-cols-3 lg:grid-cols-1"
                        >
                            {folderDefs.map(({ id, label, icon: Icon }) => (
                                <button
                                    key={id}
                                    type="button"
                                    onClick={() => navigate(id, undefined, '')}
                                    aria-current={
                                        folder === id &&
                                        (view === 'mail' || view === 'compose')
                                            ? 'page'
                                            : undefined
                                    }
                                    className={
                                        'flex min-h-11 items-center gap-3 rounded-xl px-3 text-left text-[13px] font-medium transition focus-visible:outline-2 focus-visible:outline-red-500 ' +
                                        (folder === id &&
                                        (view === 'mail' || view === 'compose')
                                            ? 'border border-red-500/25 bg-red-500/10 font-bold text-red-400 shadow-[inset_3px_0_0_0_#e52945]'
                                            : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground border border-transparent')
                                    }
                                >
                                    <Icon className="size-4 shrink-0" />
                                    <span>{label}</span>
                                    {id === 'inbox' && mailbox.unread > 0 && (
                                        <span className="ml-auto rounded-lg bg-red-500 px-1.5 text-[10px] font-bold text-white">
                                            {mailbox.unread}
                                        </span>
                                    )}
                                </button>
                            ))}
                        </nav>
                        <div className="kmj-mail-search-labels mt-4 border-t border-white/10 pt-3">
                            <div className="flex items-center justify-between gap-2 px-2 text-xs font-bold">
                                <span>Labels</span>
                                <span className="text-[10px] font-normal text-slate-400">
                                    Quick search
                                </span>
                            </div>
                            {[
                                ['CodeBridge', '#4a9cff'],
                                ['CloudOS', '#a458ed'],
                                ['OmniDesk', '#f59d28'],
                                ['Licensing', '#21b995'],
                                ['Support', '#ef4068'],
                                ['Marketing', '#e745a2'],
                            ].map(([name, color]) => (
                                <button
                                    key={name}
                                    type="button"
                                    title={'Search current folder for ' + name}
                                    onClick={() =>
                                        navigate(folder, undefined, name)
                                    }
                                    className="flex min-h-8 w-full items-center gap-2 rounded-lg px-2 text-left text-xs text-slate-300 hover:bg-white/[0.06]"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="size-3.5 shrink-0 rounded-sm"
                                        style={{ background: color }}
                                    />
                                    {name}
                                </button>
                            ))}
                        </div>
                        <div className="mt-4 border-t pt-4">
                            <button
                                type="button"
                                onClick={() => {
                                    if (canLeaveComposer())
                                        setView('templates');
                                }}
                                className="text-muted-foreground hover:text-foreground flex min-h-11 w-full items-center gap-2 rounded-xl px-3 text-sm"
                            >
                                <FileText className="size-4" /> Templates
                            </button>
                        </div>
                        <div
                            id="kmj-mail-help"
                            className="mt-5 rounded-xl border border-white/10 bg-gradient-to-br from-[#182131] to-[#111822] p-3 text-xs leading-5 text-slate-300"
                        >
                            <p className="flex items-center gap-2 font-bold text-white">
                                <LockKeyhole
                                    size={14}
                                    className="text-[#ff6076]"
                                />
                                Private by default
                            </p>
                            <details className="mt-2">
                                <summary className="cursor-pointer font-medium">
                                    Privacy and diagnostics
                                </summary>
                                <p className="mt-2">
                                    Only authorized KMJ staff can open private
                                    team mail. External Inbox uses a limited
                                    plain-text pilot; attachments and CC/BCC
                                    require separate verified services.
                                </p>
                                <p className="mt-2">
                                    Stored mail text (approx.):{' '}
                                    {mailMetrics.mail_text_bytes.toLocaleString()}{' '}
                                    B
                                </p>
                            </details>
                        </div>
                    </aside>

                    <section
                        aria-label="Mail list"
                        className={
                            'kmj-mail-list bg-card/90 min-w-0 overflow-hidden rounded-2xl border border-slate-700/40 p-3 shadow-[0_18px_40px_-30px_rgba(0,0,0,0.8)]'
                        }
                    >
                        <div className="kmj-mail-list-head flex items-center justify-between gap-2 px-2 pt-2">
                            <div>
                                <h2 className="text-lg font-extrabold tracking-tight">
                                    {view === 'templates'
                                        ? 'Original KMJ templates'
                                        : folderDefs.find(
                                              (f) => f.id === folder,
                                          )?.label}
                                </h2>
                                <p className="text-muted-foreground mt-1 text-xs">
                                    {view === 'mail' || view === 'compose'
                                        ? (nativeOnlyMode
                                              ? 'KMJ Native Mail · '
                                              : 'Your private mailbox · ') +
                                          (nativeOnlyMode
                                              ? (nativeStats?.total ?? '…')
                                              : mailbox.total) +
                                          ' messages'
                                        : view === 'templates'
                                          ? 'Readable, reusable, fully KMJ-branded.'
                                          : 'KMJ internal workspace mail'}
                                </p>
                            </div>
                        </div>
                        {(view === 'mail' || view === 'compose') && (
                            <>
                                {!nativeOnlyMode && (
                                    <div
                                        className="kmj-mail-tabs"
                                        role="tablist"
                                        aria-label="On-page message filters"
                                    >
                                        {(
                                            [
                                                ['primary', 'Primary'],
                                                ['team', 'Team'],
                                                ['updates', 'Updates'],
                                                ['system', 'System'],
                                            ] as const
                                        ).map(([tab, label]) => (
                                            <button
                                                type="button"
                                                role="tab"
                                                key={tab}
                                                aria-selected={mailTab === tab}
                                                onClick={() => {
                                                    setMailTab(tab);
                                                    setSelectedIds([]);
                                                }}
                                            >
                                                {label}
                                            </button>
                                        ))}
                                        <button
                                            type="button"
                                            title="Clear filter"
                                            aria-label="Show all messages on this page"
                                            onClick={() =>
                                                setMailTab('primary')
                                            }
                                        >
                                            <SlidersHorizontal className="size-4" />
                                        </button>
                                    </div>
                                )}
                                <form
                                    className="mt-3 flex gap-2"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        if (!nativeOnlyMode)
                                            navigate(folder, undefined, search);
                                    }}
                                >
                                    <label className="relative min-w-0 flex-1">
                                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                        <span className="sr-only">
                                            Search private messages
                                        </span>
                                        <input
                                            aria-label="Search private messages"
                                            value={search}
                                            onChange={(e) =>
                                                setSearch(e.target.value)
                                            }
                                            maxLength={80}
                                            placeholder="Search messages"
                                            className="bg-background min-h-11 w-full rounded-xl border pr-2 pl-9 text-sm"
                                        />
                                    </label>
                                    <button
                                        type="submit"
                                        className="min-h-11 rounded-xl border px-3 text-xs font-semibold"
                                    >
                                        Find
                                    </button>
                                </form>
                                {activeSearch !== '' && (
                                    <div
                                        role="status"
                                        className="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-500/30 bg-amber-500/5 px-3 py-2 text-xs"
                                    >
                                        <span className="min-w-0 text-slate-200">
                                            {mailbox.total} results in{' '}
                                            <strong>
                                                {
                                                    folderDefs.find(
                                                        (item) =>
                                                            item.id === folder,
                                                    )?.label
                                                }
                                            </strong>{' '}
                                            for “{activeSearch}”. Colored
                                            shortcuts search this folder; they
                                            are not saved labels.
                                        </span>
                                        <button
                                            type="button"
                                            aria-label="Clear mail search and show all messages in this folder"
                                            onClick={() => {
                                                setSearch('');
                                                navigate(folder, undefined, '');
                                            }}
                                            className="min-h-9 shrink-0 rounded-lg border border-amber-400/35 bg-amber-500/10 px-3 font-bold text-amber-100 hover:bg-amber-500/20"
                                        >
                                            Clear search
                                        </button>
                                    </div>
                                )}
                                {!nativeOnlyMode && (
                                    <>
                                        <div className="kmj-mail-toolbar bg-background/30 mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border p-2">
                                            <label className="flex items-center gap-2 text-xs font-semibold">
                                                <input
                                                    type="checkbox"
                                                    aria-label="Select all visible messages"
                                                    checked={allPageSelected}
                                                    onChange={() =>
                                                        setSelectedIds(
                                                            allPageSelected
                                                                ? []
                                                                : visibleItems.map(
                                                                      (item) =>
                                                                          item.id,
                                                                  ),
                                                        )
                                                    }
                                                    disabled={
                                                        visibleItems.length ===
                                                        0
                                                    }
                                                    className="size-4 accent-red-500"
                                                />
                                                Select page
                                            </label>
                                            <div className="flex items-center gap-2">
                                                <span className="text-muted-foreground text-xs">
                                                    {mailTab === 'primary'
                                                        ? mailbox.total +
                                                          ' total'
                                                        : visibleItems.length +
                                                          ' on this page'}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        navigate(
                                                            folder,
                                                            undefined,
                                                            q,
                                                            mailbox.page,
                                                        )
                                                    }
                                                    className="flex min-h-9 items-center gap-1 rounded-lg border px-2 text-xs font-semibold"
                                                    aria-label="Refresh mail list"
                                                >
                                                    <RefreshCw className="size-3.5" />
                                                    Refresh
                                                </button>
                                            </div>
                                        </div>
                                        {selectedIds.length > 0 && (
                                            <div className="mt-2 flex flex-wrap items-center gap-2 rounded-xl border border-red-500/30 bg-red-500/5 p-2">
                                                <span className="text-xs font-bold text-red-500">
                                                    {selectedIds.length}{' '}
                                                    selected
                                                </span>
                                                {(folder === 'inbox' ||
                                                    folder === 'archive') && (
                                                    <>
                                                        <button
                                                            type="button"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                manageMessages(
                                                                    'read',
                                                                )
                                                            }
                                                            className="rounded-lg border px-2 py-2 text-xs"
                                                        >
                                                            Mark read
                                                        </button>
                                                        <button
                                                            type="button"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                manageMessages(
                                                                    'unread',
                                                                )
                                                            }
                                                            className="rounded-lg border px-2 py-2 text-xs"
                                                        >
                                                            Mark unread
                                                        </button>
                                                    </>
                                                )}
                                                {folder === 'inbox' && (
                                                    <button
                                                        type="button"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            manageMessages(
                                                                'archive',
                                                            )
                                                        }
                                                        className="rounded-lg border px-2 py-2 text-xs"
                                                    >
                                                        Archive
                                                    </button>
                                                )}
                                                {folder === 'archive' && (
                                                    <button
                                                        type="button"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            manageMessages(
                                                                'unarchive',
                                                            )
                                                        }
                                                        className="rounded-lg border px-2 py-2 text-xs"
                                                    >
                                                        To inbox
                                                    </button>
                                                )}
                                                {folder !== 'trash' &&
                                                    folder !== 'drafts' && (
                                                        <button
                                                            type="button"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                manageMessages(
                                                                    folder ===
                                                                        'starred'
                                                                        ? 'unstar'
                                                                        : 'star',
                                                                )
                                                            }
                                                            className="rounded-lg border px-2 py-2 text-xs"
                                                        >
                                                            {folder ===
                                                            'starred'
                                                                ? 'Unstar'
                                                                : 'Star'}
                                                        </button>
                                                    )}
                                                {folder === 'trash' ? (
                                                    <button
                                                        type="button"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            manageMessages(
                                                                'restore',
                                                            )
                                                        }
                                                        className="rounded-lg border px-2 py-2 text-xs"
                                                    >
                                                        Restore
                                                    </button>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            manageMessages(
                                                                'trash',
                                                            )
                                                        }
                                                        className="rounded-lg border px-2 py-2 text-xs"
                                                    >
                                                        Move to Trash
                                                    </button>
                                                )}
                                            </div>
                                        )}
                                    </>
                                )}
                                {isOwner &&
                                    jmapOwnerInboxEnabled &&
                                    (view === 'mail' || view === 'compose') && (
                                        <JmapOwnerInbox
                                            key={`${page.url}:${folder}`}
                                            folder={folder}
                                            onPreview={handleNativePreview}
                                            autoLoad
                                            primary
                                            searchQuery={search}
                                            onStats={setNativeStats}
                                        />
                                    )}
                                {folder === 'inbox' &&
                                    externalInbox &&
                                    !(isOwner && jmapOwnerInboxEnabled) && (
                                        <section
                                            id="kmj-external-inbox"
                                            aria-label="External incoming email"
                                            className="mt-3 rounded-xl border border-slate-700 p-3"
                                        >
                                            <h3 className="text-sm font-bold">
                                                External Inbox
                                            </h3>
                                            <p className="mt-1 text-xs font-medium text-slate-300">
                                                {externalInboundPilotConfigured
                                                    ? 'Plain-text receiving pilot configured'
                                                    : 'Receiving not activated'}
                                            </p>
                                            <p className="text-muted-foreground mt-1 text-xs">
                                                {externalInbox.unread} unread ·{' '}
                                                {externalInbox.matching}{' '}
                                                matching · {externalInbox.total}{' '}
                                                total
                                            </p>
                                            {externalInbox.items.map((item) => (
                                                <button
                                                    key={item.id}
                                                    type="button"
                                                    onClick={() => {
                                                        if (!canLeaveComposer())
                                                            return;
                                                        setNativePreview(null);
                                                        setView('mail');
                                                        setSelectedIds([]);
                                                        router.get(
                                                            base,
                                                            {
                                                                folder: 'inbox',
                                                                incoming:
                                                                    item.id,
                                                                ...(q
                                                                    ? { q }
                                                                    : {}),
                                                            },
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        );
                                                    }}
                                                    className="mt-2 w-full rounded-lg border border-slate-700 p-3 text-left hover:border-red-400"
                                                >
                                                    <strong className="block truncate text-xs">
                                                        {item.unread
                                                            ? '• '
                                                            : ''}
                                                        {item.sender}
                                                    </strong>
                                                    <span className="mt-1 block truncate text-sm">
                                                        {item.subject}
                                                    </span>
                                                    <small className="text-muted-foreground">
                                                        {item.at.slice(0, 16)}
                                                    </small>
                                                </button>
                                            ))}
                                            {externalInbox.items.length ===
                                                0 && (
                                                <p className="text-muted-foreground mt-2 text-xs">
                                                    {externalInboundPilotConfigured
                                                        ? 'No matching incoming messages.'
                                                        : 'Incoming routing requires owner activation.'}
                                                </p>
                                            )}
                                            {externalInbox.matching > 40 && (
                                                <p className="text-muted-foreground mt-2 text-xs">
                                                    Latest 40 matches. Refine
                                                    search to find older email.
                                                </p>
                                            )}
                                        </section>
                                    )}
                                {!nativeOnlyMode && (
                                    <>
                                        <div className="kmj-mail-message-list mt-3 space-y-1.5">
                                            {visibleItems.map((item) => (
                                                <div
                                                    key={item.id}
                                                    className="flex items-start gap-2"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        aria-label={
                                                            'Select ' +
                                                            (item.subject ||
                                                                'message')
                                                        }
                                                        checked={selectedIds.includes(
                                                            item.id,
                                                        )}
                                                        onChange={(event) =>
                                                            setSelectedIds(
                                                                (previous) =>
                                                                    event.target
                                                                        .checked
                                                                        ? [
                                                                              ...previous,
                                                                              item.id,
                                                                          ]
                                                                        : previous.filter(
                                                                              (
                                                                                  id,
                                                                              ) =>
                                                                                  id !==
                                                                                  item.id,
                                                                          ),
                                                            )
                                                        }
                                                        className="mt-5 size-4 shrink-0 accent-red-500"
                                                    />
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            navigate(
                                                                folder,
                                                                item.id,
                                                                q,
                                                                mailbox.page,
                                                            )
                                                        }
                                                        aria-current={
                                                            selected?.id ===
                                                            item.id
                                                                ? 'true'
                                                                : undefined
                                                        }
                                                        className={
                                                            'hover:bg-muted/50 min-w-0 flex-1 rounded-xl border p-4 text-left shadow-sm transition hover:border-red-500/40 focus-visible:outline-2 focus-visible:outline-red-500 ' +
                                                            (selected?.id ===
                                                            item.id
                                                                ? 'border-red-500/50 bg-red-500/5'
                                                                : 'border-border/70 bg-background/35')
                                                        }
                                                    >
                                                        <div className="flex items-center justify-between gap-2">
                                                            <span className="flex min-w-0 items-center gap-1.5 truncate text-[13px] font-semibold">
                                                                <span
                                                                    aria-hidden="true"
                                                                    className="kmj-mail-sender-avatar"
                                                                >
                                                                    {(
                                                                        item.sender_email ??
                                                                        item.recipient_email ??
                                                                        contactName(
                                                                            item.sender_user_id,
                                                                        )
                                                                    )
                                                                        .slice(
                                                                            0,
                                                                            1,
                                                                        )
                                                                        .toUpperCase()}
                                                                </span>
                                                                {item.unread && (
                                                                    <span className="size-2 rounded-full bg-red-500" />
                                                                )}
                                                                {item.starred && (
                                                                    <Star className="size-3 fill-amber-400 text-amber-400" />
                                                                )}
                                                                {item.folder ===
                                                                    'inbox' ||
                                                                item.folder ===
                                                                    'archive'
                                                                    ? (item.sender_email ??
                                                                      contactName(
                                                                          item.sender_user_id,
                                                                      ))
                                                                    : (item.recipient_email ??
                                                                      contactName(
                                                                          item.recipient_user_id,
                                                                      ))}
                                                            </span>
                                                            <span className="text-muted-foreground shrink-0 text-[11px] tabular-nums">
                                                                {item.at.slice(
                                                                    5,
                                                                    10,
                                                                )}{' '}
                                                                {item.at.slice(
                                                                    11,
                                                                    16,
                                                                )}
                                                            </span>
                                                        </div>
                                                        {deliveryLabel(
                                                            item.delivery_state,
                                                        ) && (
                                                            <span
                                                                className={
                                                                    'mt-2 inline-block rounded-md border px-2 py-1 text-[10px] font-semibold ' +
                                                                    (item.delivery_state ===
                                                                        'failed' ||
                                                                    item.delivery_state ===
                                                                        'blocked'
                                                                        ? 'border-red-500/30 bg-red-500/10 text-red-400'
                                                                        : item.delivery_state ===
                                                                                'queued' ||
                                                                            item.delivery_state ===
                                                                                'submitting'
                                                                          ? 'border-amber-500/25 bg-amber-500/10 text-amber-300'
                                                                          : 'border-slate-500/25 bg-slate-500/10 text-slate-300')
                                                                }
                                                            >
                                                                {deliveryLabel(
                                                                    item.delivery_state,
                                                                )}
                                                            </span>
                                                        )}
                                                        <div className="mt-2 truncate text-[15px] leading-6 font-bold">
                                                            {item.subject ||
                                                                '(No subject)'}
                                                        </div>
                                                        <p className="text-muted-foreground mt-1 line-clamp-2 text-[13px] leading-[21px]">
                                                            {item.snippet}
                                                        </p>
                                                    </button>
                                                </div>
                                            ))}
                                            {visibleItems.length === 0 && (
                                                <div className="rounded-xl border border-dashed px-4 py-6 text-center">
                                                    <MailOpen className="text-muted-foreground mx-auto size-7" />
                                                    <p className="mt-2 text-sm font-semibold">
                                                        {activeSearch
                                                            ? 'No messages match your search'
                                                            : mailTab !==
                                                                'primary'
                                                              ? 'No messages in this filter'
                                                              : 'No messages in this folder'}
                                                    </p>
                                                    <p className="text-muted-foreground mt-1 text-xs">
                                                        {activeSearch
                                                            ? 'Clear search to browse this folder.'
                                                            : mailTab !==
                                                                'primary'
                                                              ? 'Choose Primary to see all messages on this page.'
                                                              : 'New conversations will appear here.'}
                                                    </p>
                                                </div>
                                            )}
                                        </div>
                                        {mailbox.total > mailbox.page_size && (
                                            <div className="mt-4 flex items-center justify-between gap-2 border-t pt-3">
                                                <span className="text-muted-foreground text-xs">
                                                    {Math.min(
                                                        (mailbox.page - 1) *
                                                            mailbox.page_size +
                                                            1,
                                                        mailbox.total,
                                                    )}
                                                    –
                                                    {Math.min(
                                                        mailbox.page *
                                                            mailbox.page_size,
                                                        mailbox.total,
                                                    )}{' '}
                                                    of {mailbox.total}
                                                </span>
                                                <div className="flex gap-2">
                                                    <button
                                                        type="button"
                                                        disabled={
                                                            mailbox.page <= 1
                                                        }
                                                        onClick={() =>
                                                            navigate(
                                                                folder,
                                                                undefined,
                                                                q,
                                                                mailbox.page -
                                                                    1,
                                                            )
                                                        }
                                                        className="flex min-h-9 items-center gap-1 rounded-lg border px-3 text-xs disabled:opacity-40"
                                                    >
                                                        <ChevronLeft className="size-3.5" />
                                                        Previous
                                                    </button>
                                                    <button
                                                        type="button"
                                                        disabled={
                                                            !mailbox.has_more
                                                        }
                                                        onClick={() =>
                                                            navigate(
                                                                folder,
                                                                undefined,
                                                                q,
                                                                mailbox.page +
                                                                    1,
                                                            )
                                                        }
                                                        className="flex min-h-9 items-center gap-1 rounded-lg border px-3 text-xs disabled:opacity-40"
                                                    >
                                                        Next
                                                        <ChevronRight className="size-3.5" />
                                                    </button>
                                                </div>
                                            </div>
                                        )}
                                    </>
                                )}
                            </>
                        )}
                        {view === 'templates' && (
                            <>
                                <label className="mt-3 block">
                                    <span className="sr-only">
                                        Find templates
                                    </span>
                                    <input
                                        value={templateQuery}
                                        onChange={(e) =>
                                            setTemplateQuery(e.target.value)
                                        }
                                        placeholder="Find a template"
                                        className="bg-background min-h-11 w-full rounded-xl border px-3 text-sm"
                                    />
                                </label>
                                <div className="mt-3 space-y-2">
                                    {filteredTemplates.map((item) => (
                                        <button
                                            key={item.kind}
                                            type="button"
                                            onClick={() =>
                                                setTemplateKind(item.kind)
                                            }
                                            className={
                                                'w-full rounded-xl border px-3 py-4 text-left ' +
                                                (templateKind === item.kind
                                                    ? 'border-red-500/50 bg-red-500/5'
                                                    : '')
                                            }
                                        >
                                            <span className="block text-[10px] font-bold tracking-wider text-red-500">
                                                {item.category}
                                            </span>
                                            <strong className="mt-1 block text-sm">
                                                {item.subject}
                                            </strong>
                                        </button>
                                    ))}
                                </div>
                            </>
                        )}
                    </section>

                    <section
                        aria-label="KMJ private message"
                        className="kmj-mail-reader bg-card/95 min-w-0 overflow-hidden rounded-2xl border border-slate-700/40 shadow-[0_18px_40px_-30px_rgba(0,0,0,0.8)]"
                    >
                        {view === 'compose' ? (
                            <div
                                className={
                                    'kmj-mail-compose-overlay-layout ' +
                                    (composerMinimized ? 'is-minimized' : '')
                                }
                            >
                                <div
                                    className="kmj-mail-floating-compose"
                                    aria-label="Mail composer"
                                    role="region"
                                >
                                    <div className="p-5 sm:p-6">
                                        <div className="kmj-mail-compose-head">
                                            <strong className="flex items-center gap-2 text-sm">
                                                <Pencil className="size-4" />
                                                {draftId
                                                    ? 'Edit draft'
                                                    : replyId
                                                      ? 'Reply'
                                                      : 'New message'}
                                            </strong>
                                            <div className="flex items-center gap-2">
                                                {!composerMinimized && (
                                                    <button
                                                        type="button"
                                                        aria-pressed={
                                                            composerFocused
                                                        }
                                                        onClick={() =>
                                                            setComposerFocused(
                                                                (old) => !old,
                                                            )
                                                        }
                                                        className="kmj-mail-focus-toggle rounded-md border px-3 text-xs"
                                                    >
                                                        {composerFocused
                                                            ? 'Show message list'
                                                            : 'Focus composer'}
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setComposerMinimized(
                                                            (old) => !old,
                                                        )
                                                    }
                                                    aria-label={
                                                        composerMinimized
                                                            ? 'Expand composer'
                                                            : 'Minimize composer'
                                                    }
                                                    title={
                                                        composerMinimized
                                                            ? 'Expand'
                                                            : 'Minimize'
                                                    }
                                                    className="rounded-md border border-white/20 px-2 text-sm"
                                                >
                                                    {composerMinimized
                                                        ? '+'
                                                        : '−'}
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
                                        <div className="space-y-4">
                                            <div
                                                role="group"
                                                aria-label="Recipient type"
                                            >
                                                <p className="mb-2 text-xs font-semibold">
                                                    Send to
                                                </p>
                                                {replyId !== null && (
                                                    <p className="text-muted-foreground mb-2 text-xs">
                                                        Replying in the original
                                                        conversation. Use
                                                        Forward to choose
                                                        another recipient.
                                                    </p>
                                                )}
                                                <div className="flex flex-wrap gap-2">
                                                    <button
                                                        type="button"
                                                        aria-pressed={
                                                            recipientType ===
                                                            'external'
                                                        }
                                                        disabled={
                                                            replyId !== null
                                                        }
                                                        onClick={() =>
                                                            setRecipientType(
                                                                'external',
                                                            )
                                                        }
                                                        className={
                                                            'min-h-11 rounded-xl border px-4 text-sm font-semibold ' +
                                                            (recipientType ===
                                                            'external'
                                                                ? 'border-red-500 bg-red-500/10 text-red-500'
                                                                : 'text-muted-foreground hover:text-foreground')
                                                        }
                                                    >
                                                        External email
                                                    </button>
                                                    <button
                                                        type="button"
                                                        aria-pressed={
                                                            recipientType ===
                                                            'internal'
                                                        }
                                                        disabled={
                                                            replyId !== null
                                                        }
                                                        onClick={() => {
                                                            setCcText('');
                                                            setBccText('');
                                                            setRecipientType(
                                                                'internal',
                                                            );
                                                        }}
                                                        className={
                                                            'min-h-11 rounded-xl border px-4 text-sm font-semibold ' +
                                                            (recipientType ===
                                                            'internal'
                                                                ? 'border-red-500 bg-red-500/10 text-red-500'
                                                                : 'text-muted-foreground hover:text-foreground')
                                                        }
                                                    >
                                                        KMJ colleague
                                                    </button>
                                                </div>
                                            </div>
                                            {recipientType === 'external' ? (
                                                <div className="space-y-2">
                                                    <label className="block text-xs font-semibold">
                                                        To · external email
                                                        address
                                                        <input
                                                            type="email"
                                                            aria-label="External recipient email address"
                                                            readOnly={
                                                                replyId !== null
                                                            }
                                                            inputMode="email"
                                                            autoComplete="email"
                                                            maxLength={254}
                                                            placeholder="someone@gmail.com"
                                                            value={
                                                                recipientEmail
                                                            }
                                                            onChange={(event) =>
                                                                setRecipientEmail(
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                            className="bg-background mt-2 min-h-12 w-full rounded-xl border px-3 text-sm"
                                                        />
                                                    </label>
                                                    {replyId === null && (
                                                        <div className="grid gap-2 sm:grid-cols-2">
                                                            <label className="block text-xs font-semibold">
                                                                Cc · visible
                                                                copies
                                                                <input
                                                                    aria-label="Cc addresses"
                                                                    value={
                                                                        ccText
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setCcText(
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    maxLength={
                                                                        1024
                                                                    }
                                                                    placeholder="copy@example.com"
                                                                    className="bg-background mt-2 min-h-10 w-full rounded-xl border px-3 text-sm"
                                                                />
                                                            </label>
                                                            <label className="block text-xs font-semibold">
                                                                Bcc · blind
                                                                copies
                                                                <input
                                                                    aria-label="Bcc addresses"
                                                                    value={
                                                                        bccText
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        setBccText(
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    maxLength={
                                                                        1024
                                                                    }
                                                                    placeholder="private@example.com"
                                                                    className="bg-background mt-2 min-h-10 w-full rounded-xl border px-3 text-sm"
                                                                />
                                                            </label>
                                                            <p className="text-muted-foreground text-xs sm:col-span-2">
                                                                Comma-separated
                                                                addresses. Five
                                                                total
                                                                recipients. Bcc
                                                                is private to
                                                                the sender.
                                                            </p>
                                                        </div>
                                                    )}
                                                    <div className="text-muted-foreground rounded-xl border border-dashed px-4 py-3 text-xs leading-5">
                                                        <strong className="text-foreground block">
                                                            From:{' '}
                                                            {externalOutbound.from ??
                                                                'KMJ domain sender (not activated)'}
                                                        </strong>
                                                        {externalOutbound.state ===
                                                        'ready_to_queue'
                                                            ? 'Ready to queue · server acceptance is not inbox delivery.'
                                                            : 'Sending not activated · drafts are available.'}
                                                    </div>
                                                </div>
                                            ) : (
                                                <label className="block text-xs font-semibold">
                                                    To · verified KMJ colleague
                                                    <select
                                                        aria-label="KMJ recipient"
                                                        disabled={
                                                            replyId !== null
                                                        }
                                                        value={recipientId}
                                                        onChange={(event) =>
                                                            setRecipientId(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className="bg-background mt-2 min-h-12 w-full rounded-xl border px-3 text-sm"
                                                    >
                                                        <option value="">
                                                            Select an approved
                                                            team member
                                                        </option>
                                                        {directory.map(
                                                            (person) => (
                                                                <option
                                                                    key={
                                                                        person.id
                                                                    }
                                                                    value={
                                                                        person.id
                                                                    }
                                                                >
                                                                    {
                                                                        person.name
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        person.role
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </label>
                                            )}
                                            <label className="block text-xs font-semibold">
                                                Subject
                                                <input
                                                    value={subject}
                                                    onChange={(e) =>
                                                        setSubject(
                                                            e.target.value,
                                                        )
                                                    }
                                                    maxLength={180}
                                                    aria-label="Mail subject"
                                                    placeholder="What is this about?"
                                                    className="bg-background mt-2 min-h-12 w-full rounded-xl border px-3 text-sm"
                                                />
                                            </label>
                                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-fuchsia-500/25 bg-fuchsia-500/5 p-2">
                                                <span className="flex items-center gap-2 text-xs font-bold text-fuchsia-200">
                                                    <Sparkles className="size-4" />{' '}
                                                    KMJ AI · Write with AI
                                                </span>
                                                <a
                                                    href="#kmj-ai-copilot"
                                                    className="rounded-lg border border-fuchsia-500/40 bg-fuchsia-500/20 px-3 py-1.5 text-xs font-semibold text-fuchsia-100"
                                                >
                                                    Open Copilot
                                                </a>
                                            </div>
                                            <label className="block text-xs font-semibold">
                                                Message
                                                <textarea
                                                    value={body}
                                                    onChange={(e) =>
                                                        setBody(e.target.value)
                                                    }
                                                    maxLength={12000}
                                                    rows={10}
                                                    aria-label="Message body"
                                                    placeholder="Write a clear, professional message..."
                                                    className="bg-background mt-2 w-full resize-y rounded-xl border p-4 text-sm leading-6"
                                                />
                                                <span className="text-muted-foreground mt-1 block text-right text-[11px]">
                                                    {body.length}/12,000
                                                </span>
                                            </label>
                                            {attachmentStorageReady && (
                                                <section
                                                    className="rounded-xl border p-3"
                                                    aria-label="Draft attachments"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <strong className="text-sm">
                                                            Private attachments
                                                        </strong>
                                                        <span className="text-muted-foreground text-xs">
                                                            {
                                                                attachments
                                                                    .items
                                                                    .length
                                                            }
                                                            /3 files · 16 MiB
                                                            total
                                                        </span>
                                                    </div>
                                                    <p className="text-muted-foreground mt-1 text-xs">
                                                        Files are scanned and
                                                        encrypted in your
                                                        private draft.
                                                        {attachmentCanSend
                                                            ? 'Verified files are rescanned before native mail submission.'
                                                            : 'Attachment delivery is not enabled for this draft.'}
                                                    </p>
                                                    {!draftId ? (
                                                        <p className="mt-2 text-xs">
                                                            Save the draft
                                                            before attaching
                                                            files.
                                                        </p>
                                                    ) : !attachments.ready ? (
                                                        <div className="mt-2 flex items-center gap-2">
                                                            <span
                                                                role="status"
                                                                className="text-xs"
                                                            >
                                                                {attachments.loadFailed
                                                                    ? 'Attachment list unavailable.'
                                                                    : 'Checking attachments…'}
                                                            </span>
                                                            {attachments.loadFailed && (
                                                                <button
                                                                    type="button"
                                                                    onClick={
                                                                        attachments.reload
                                                                    }
                                                                    className="rounded-lg border px-3 py-2 text-xs"
                                                                >
                                                                    Reload
                                                                </button>
                                                            )}
                                                        </div>
                                                    ) : (
                                                        <>
                                                            {attachments.items.map(
                                                                (item) => (
                                                                    <div
                                                                        key={
                                                                            item.id
                                                                        }
                                                                        className="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-lg border p-2"
                                                                    >
                                                                        <div className="min-w-0 flex-1">
                                                                            <p className="text-xs font-semibold break-all">
                                                                                {
                                                                                    item.name
                                                                                }
                                                                            </p>
                                                                            <p className="text-muted-foreground text-xs">
                                                                                {Math.ceil(
                                                                                    item.bytes /
                                                                                        1024,
                                                                                )}{' '}
                                                                                KiB
                                                                                ·
                                                                                scanned
                                                                                at
                                                                                intake
                                                                            </p>
                                                                        </div>
                                                                        <a
                                                                            className="rounded-lg border px-2 py-1 text-xs"
                                                                            href={
                                                                                attachments.scope +
                                                                                '/' +
                                                                                item.id +
                                                                                '/download'
                                                                            }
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
                                                                            className="rounded-lg border px-2 py-1 text-xs disabled:opacity-40"
                                                                        >
                                                                            Remove
                                                                        </button>
                                                                    </div>
                                                                ),
                                                            )}
                                                            {attachmentIntakeEnabled ? (
                                                                <label className="mt-3 block text-xs font-semibold">
                                                                    Add
                                                                    attachment
                                                                    <input
                                                                        type="file"
                                                                        aria-label="Add attachment"
                                                                        accept=".pdf,.png,.jpg,.jpeg,.txt,.csv"
                                                                        disabled={
                                                                            busy ||
                                                                            attachments.busy ||
                                                                            !!attachments.retry ||
                                                                            attachments
                                                                                .items
                                                                                .length >=
                                                                                3
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) => {
                                                                            const file =
                                                                                event
                                                                                    .target
                                                                                    .files?.[0];
                                                                            event.target.value =
                                                                                '';
                                                                            if (
                                                                                file
                                                                            )
                                                                                void attachments.upload(
                                                                                    file,
                                                                                );
                                                                        }}
                                                                        className="mt-2 block w-full text-xs disabled:opacity-40"
                                                                    />
                                                                </label>
                                                            ) : (
                                                                <p className="mt-2 text-xs">
                                                                    New
                                                                    attachment
                                                                    intake is
                                                                    disabled
                                                                    until
                                                                    scanner
                                                                    qualification.
                                                                </p>
                                                            )}
                                                        </>
                                                    )}
                                                    {attachments.busy && (
                                                        <p
                                                            role="status"
                                                            className="mt-2 text-xs"
                                                        >
                                                            Checking private
                                                            attachment…
                                                        </p>
                                                    )}
                                                    {attachments.error && (
                                                        <p
                                                            role="alert"
                                                            className="mt-2 text-xs text-amber-300"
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
                                                                className="rounded-lg border px-3 py-2 text-xs"
                                                            >
                                                                Retry same file
                                                            </button>
                                                            <button
                                                                type="button"
                                                                disabled={
                                                                    attachments.busy
                                                                }
                                                                onClick={
                                                                    attachments.discardRetry
                                                                }
                                                                className="rounded-lg border px-3 py-2 text-xs"
                                                            >
                                                                Discard pending
                                                                upload and
                                                                reload
                                                            </button>
                                                        </div>
                                                    )}
                                                </section>
                                            )}
                                            <div className="kmj-mail-compose-preview-actions">
                                                <span className="text-muted-foreground text-xs">
                                                    Branded external email ·
                                                    HTML and plain text
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setComposePreview(
                                                            (old) => ({
                                                                subject,
                                                                body,
                                                                revision:
                                                                    (old?.revision ??
                                                                        0) + 1,
                                                            }),
                                                        )
                                                    }
                                                    disabled={busy}
                                                    className="rounded-lg border px-3 py-2 text-xs font-semibold"
                                                >
                                                    Preview HTML
                                                </button>
                                                {composePreview && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setComposePreview(
                                                                null,
                                                            )
                                                        }
                                                        className="rounded-lg border px-3 py-2 text-xs"
                                                    >
                                                        Close preview
                                                    </button>
                                                )}
                                            </div>
                                            {composePreview && (
                                                <>
                                                    {(composePreview.subject !==
                                                        subject ||
                                                        composePreview.body !==
                                                            body) && (
                                                        <p
                                                            role="status"
                                                            className="text-xs text-amber-300"
                                                        >
                                                            Draft changed.
                                                            Refresh HTML preview
                                                            to see your latest
                                                            edits.
                                                        </p>
                                                    )}
                                                    <MailHtmlPreview
                                                        key={
                                                            composePreview.revision
                                                        }
                                                        base={base}
                                                        mode="compose"
                                                        subject={
                                                            composePreview.subject
                                                        }
                                                        body={
                                                            composePreview.body
                                                        }
                                                    />
                                                </>
                                            )}
                                            <p className="text-muted-foreground text-xs leading-5">
                                                Up to five external recipients
                                                including Cc and Bcc. Reply-all
                                                is not supported yet. Attachment
                                                delivery depends on the
                                                qualified native transport.
                                            </p>
                                            <p
                                                role="status"
                                                aria-live="polite"
                                                className="text-muted-foreground text-xs"
                                                id="kmj-mail-draft-status"
                                            >
                                                {!draftAutosave.supported
                                                    ? 'Automatic draft saving is unavailable for this draft.'
                                                    : draftAutosave.status ===
                                                        'saving'
                                                      ? 'Saving private draft…'
                                                      : draftAutosave.status ===
                                                          'conflict'
                                                        ? 'Draft changed in another session. Reopen it before editing or sending.'
                                                        : draftAutosave.status ===
                                                            'error'
                                                          ? 'Draft save not confirmed. Choose Retry save before sending.'
                                                          : !draftAutosave.valid
                                                            ? 'Complete or clear the recipient address to save.'
                                                            : draftAutosave.dirty
                                                              ? 'Unsaved changes · autosave after 6 seconds'
                                                              : draftAutosave.status ===
                                                                      'saved' ||
                                                                  draftId
                                                                ? 'Saved in your private KMJ mailbox'
                                                                : 'Private draft autosave enabled'}
                                            </p>
                                            <p
                                                role="status"
                                                aria-live="polite"
                                                id="kmj-mail-send-status"
                                                className="kmj-mail-send-status text-sm"
                                            >
                                                {sendBlockReason ??
                                                    'Ready for your review. Nothing is sent until you choose Send.'}
                                            </p>
                                            <div className="flex flex-wrap items-center justify-end gap-2 border-t border-white/10 pt-3">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        submit('send')
                                                    }
                                                    disabled={
                                                        sendBlockReason !== null
                                                    }
                                                    aria-describedby="kmj-mail-send-status"
                                                    className="flex min-h-11 items-center gap-2 rounded-xl bg-red-600 px-5 text-sm font-semibold text-white hover:bg-red-500 disabled:opacity-40"
                                                >
                                                    <Send className="size-4" />{' '}
                                                    {recipientType ===
                                                    'external'
                                                        ? 'Send email'
                                                        : 'Send internally'}
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        submit('draft')
                                                    }
                                                    disabled={
                                                        busy ||
                                                        draftAutosave.status ===
                                                            'saving' ||
                                                        draftAutosave.status ===
                                                            'conflict' ||
                                                        (draftAutosave.supported &&
                                                            !draftAutosave.valid)
                                                    }
                                                    className="min-h-11 rounded-xl border px-5 text-sm font-semibold"
                                                >
                                                    {draftAutosave.status ===
                                                    'error'
                                                        ? 'Retry save'
                                                        : 'Save draft'}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        ) : view === 'templates' && activeTemplate ? (
                            <>
                                <div className="kmj-mail-template-heading border-b p-4">
                                    <div>
                                        <span className="text-xs font-bold tracking-widest text-red-400 uppercase">
                                            KMJ BRAND LIBRARY
                                        </span>
                                        <h2 className="mt-2 text-lg font-bold">
                                            {activeTemplate.subject}
                                        </h2>
                                        <p className="text-muted-foreground mt-1 text-xs">
                                            Review the template before using it
                                            in correspondence.
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        className="rounded-lg border px-3 py-2 text-sm font-semibold"
                                        onClick={() => {
                                            if (!startCompose()) return;
                                            setSubject(activeTemplate.subject);
                                            setBody(
                                                [
                                                    activeTemplate.intro,
                                                    activeTemplate.notice,
                                                ].join('\n\n'),
                                            );
                                        }}
                                    >
                                        Use as draft
                                    </button>
                                </div>
                                <MailHtmlPreview
                                    key={activeTemplate.kind}
                                    base={base}
                                    mode="catalog"
                                    kind={activeTemplate.kind}
                                />
                            </>
                        ) : nativePreview && view === 'mail' ? (
                            <div className="flex h-full flex-col p-5 sm:p-6">
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 pb-4">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/25 bg-emerald-500/10 px-3 py-1 text-[11px] font-semibold tracking-wide text-emerald-300">
                                            <ShieldCheck className="size-3.5" />
                                            KMJ Native Mail
                                        </span>
                                        {nativePreview.hasAttachment && (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-white/15 bg-white/[0.04] px-2.5 py-1 text-[11px] text-slate-300">
                                                <FileText className="size-3" />
                                                Attachment
                                            </span>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {nativePreview.html && (
                                            <div className="inline-flex rounded-lg border border-white/15 bg-white/[0.03] p-0.5 text-xs">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setNativeBodyMode(
                                                            'html',
                                                        )
                                                    }
                                                    className={
                                                        'rounded-md px-2.5 py-1 font-medium transition ' +
                                                        (nativeBodyMode ===
                                                        'html'
                                                            ? 'bg-red-500/20 text-white'
                                                            : 'text-slate-400 hover:text-white')
                                                    }
                                                >
                                                    HTML
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setNativeBodyMode(
                                                            'plain',
                                                        )
                                                    }
                                                    className={
                                                        'rounded-md px-2.5 py-1 font-medium transition ' +
                                                        (nativeBodyMode ===
                                                        'plain'
                                                            ? 'bg-red-500/20 text-white'
                                                            : 'text-slate-400 hover:text-white')
                                                    }
                                                >
                                                    Plain text
                                                </button>
                                            </div>
                                        )}
                                        {nativePreview.senderEmail && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    if (!startCompose()) return;
                                                    setRecipientType(
                                                        'external',
                                                    );
                                                    setRecipientEmail(
                                                        nativePreview.senderEmail,
                                                    );
                                                    setRecipientId('');
                                                    setSubject(
                                                        /^re:/i.test(
                                                            nativePreview.subject,
                                                        )
                                                            ? nativePreview.subject
                                                            : 'Re: ' +
                                                                  nativePreview.subject,
                                                    );
                                                    setBody(
                                                        '\n\n--- Original message ---\nFrom: ' +
                                                            nativePreview.sender +
                                                            '\n\n' +
                                                            (nativePreview.text ??
                                                                ''),
                                                    );
                                                }}
                                                className="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/[0.04] px-3 py-1.5 text-xs font-semibold text-white transition hover:border-red-400/50 hover:bg-red-500/15"
                                            >
                                                <RotateCcw className="size-3.5" />
                                                Reply
                                            </button>
                                        )}
                                        <button
                                            type="button"
                                            onClick={() => {
                                                if (!startCompose()) return;
                                                setRecipientType('external');
                                                setRecipientEmail('');
                                                setRecipientId('');
                                                setSubject(
                                                    /^fwd:/i.test(
                                                        nativePreview.subject,
                                                    )
                                                        ? nativePreview.subject
                                                        : 'Fwd: ' +
                                                              nativePreview.subject,
                                                );
                                                setBody(
                                                    '\n\n--- Forwarded message ---\nFrom: ' +
                                                        nativePreview.sender +
                                                        '\nSubject: ' +
                                                        nativePreview.subject +
                                                        '\n\n' +
                                                        (nativePreview.text ??
                                                            ''),
                                                );
                                            }}
                                            className="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/[0.04] px-3 py-1.5 text-xs font-semibold text-white transition hover:border-white/30"
                                        >
                                            <Forward className="size-3.5" />
                                            Forward
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setNativePreview(null)
                                            }
                                            className="inline-flex items-center gap-1 rounded-lg border border-white/15 px-3 py-1.5 text-xs text-slate-300 transition hover:border-white/30 hover:text-white"
                                        >
                                            <X className="size-3.5" />
                                            Close preview
                                        </button>
                                    </div>
                                </div>
                                <div className="mt-5 rounded-2xl border border-white/10 bg-white/[0.03] p-4 sm:p-5">
                                    <h2 className="text-xl font-bold tracking-tight break-words text-white sm:text-2xl">
                                        {nativePreview.subject}
                                    </h2>
                                    <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                                        <div className="flex items-center gap-3">
                                            <div className="flex size-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-red-500/80 to-rose-700/80 text-sm font-bold text-white">
                                                {(
                                                    nativePreview.sender.trim()[0] ||
                                                    'M'
                                                ).toUpperCase()}
                                            </div>
                                            <div className="min-w-0">
                                                <div className="truncate text-sm font-semibold text-white">
                                                    {nativePreview.sender}
                                                </div>
                                                {nativePreview.senderEmail && (
                                                    <div className="truncate text-xs text-slate-400">
                                                        &lt;
                                                        {
                                                            nativePreview.senderEmail
                                                        }
                                                        &gt;
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                        {nativePreview.receivedAt && (
                                            <span className="rounded-full border border-white/10 bg-white/[0.04] px-3 py-1 text-xs text-slate-300">
                                                {formatIstStamp(
                                                    nativePreview.receivedAt,
                                                )}
                                            </span>
                                        )}
                                    </div>
                                </div>
                                {nativePreview.html &&
                                nativeBodyMode === 'html' ? (
                                    <div className="mt-4 flex flex-1 flex-col gap-2">
                                        <div className="flex items-center justify-between px-1 text-[11px] text-slate-400">
                                            <span>
                                                Sanitized HTML view · Scripts
                                                &amp; forms blocked · Safe HTTPS
                                                &amp; inline images enabled
                                            </span>
                                        </div>
                                        <iframe
                                            title="Native HTML message"
                                            sandbox="allow-popups allow-popups-to-escape-sandbox"
                                            referrerPolicy="no-referrer"
                                            srcDoc={
                                                '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src https: data:;"><style>body{margin:0;padding:24px;background:#ffffff;color:#111827;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:14px;line-height:1.65;word-wrap:break-word;}a{color:#dc2626;text-decoration:underline;}img{max-width:100%!important;height:auto!important;border-radius:6px;}table{max-width:100%!important;border-collapse:collapse;}td,th{padding:6px 8px;vertical-align:top;}pre{background:#f3f4f6;padding:12px;border-radius:8px;overflow:auto;}blockquote{margin:12px 0;padding-left:12px;border-left:3px solid #e5e7eb;color:#4b5563;}</style></head><body>' +
                                                nativePreview.html +
                                                '</body></html>'
                                            }
                                            className="min-h-[540px] w-full flex-1 rounded-2xl border border-white/15 bg-white shadow-sm"
                                        />
                                    </div>
                                ) : (
                                    <div className="mt-4 rounded-2xl border border-white/10 bg-white/[0.03] p-5 text-sm leading-7 break-words whitespace-pre-wrap text-slate-200">
                                        {nativePreview.text ??
                                            'No plain-text body is available.'}
                                    </div>
                                )}
                                {nativePreview.truncated && (
                                    <p className="mt-3 text-xs text-amber-300">
                                        Preview truncated to the safe size
                                        limit.
                                    </p>
                                )}
                                <p className="text-muted-foreground mt-4 text-xs">
                                    HTML and attachments are not loaded.
                                </p>
                            </div>
                        ) : externalInbox?.selected ? (
                            <div className="p-5">
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-700 pb-4">
                                    <button
                                        type="button"
                                        onClick={() => navigate('inbox')}
                                        className="rounded-lg border px-3 py-2 text-xs"
                                    >
                                        Back to Inbox
                                    </button>
                                    <span className="text-xs text-amber-300">
                                        External sender · Unverified
                                    </span>
                                </div>
                                <h2 className="my-4 text-2xl font-bold break-words">
                                    {externalInbox.selected.subject}
                                </h2>
                                <div className="rounded-xl border border-slate-700 p-4">
                                    <p className="text-sm break-all">
                                        From: {externalInbox.selected.sender}
                                    </p>
                                    <p className="text-muted-foreground mt-1 text-xs break-all">
                                        To: {externalInbox.selected.recipient}
                                    </p>
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        {externalInbox.selected.at}
                                    </p>
                                    <p className="mt-5 border-t border-slate-700 pt-4 text-sm leading-7 break-words whitespace-pre-wrap">
                                        {externalInbox.selected.body}
                                    </p>
                                </div>
                                <p className="mt-4 text-xs text-amber-300">
                                    Sender authentication is not verified. Treat
                                    links and requests as untrusted.
                                </p>
                                <button
                                    type="button"
                                    onClick={() => {
                                        const incoming = externalInbox.selected;
                                        if (!incoming) return;
                                        if (!startCompose()) return;
                                        setRecipientEmail(incoming.sender);
                                        setSubject(
                                            incoming.subject
                                                .toLowerCase()
                                                .startsWith('re:')
                                                ? incoming.subject
                                                : 'Re: ' + incoming.subject,
                                        );
                                    }}
                                    className="mt-4 rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white"
                                >
                                    Compose to sender
                                </button>
                                <p className="text-muted-foreground mt-2 text-xs">
                                    Opens a new outgoing draft. Internet
                                    reply-thread headers are not yet supported.
                                </p>
                            </div>
                        ) : selectedThread &&
                          selectedThread.items.length > 0 ? (
                            <div className="p-4 sm:p-5">
                                <div className="kmj-mail-reader-toolbar flex flex-wrap items-center justify-between gap-2 border-b border-white/10 pb-3">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            navigate(
                                                folder,
                                                undefined,
                                                q,
                                                mailbox.page,
                                            )
                                        }
                                        className="flex min-h-9 items-center gap-2 rounded-lg border border-white/15 px-3 text-xs"
                                    >
                                        <ArrowLeft className="size-4" />
                                        Back to {folder}
                                    </button>
                                    <span className="text-[11px] text-slate-400">
                                        Private owner-scoped thread
                                    </span>
                                </div>
                                <div className="border-border/60 flex flex-wrap items-center justify-between gap-3 border-b py-4">
                                    <div>
                                        <p className="text-[11px] font-bold tracking-widest text-red-500 uppercase">
                                            PRIVATE CONVERSATION
                                        </p>
                                        <h2 className="mt-2 text-2xl font-black tracking-tight">
                                            {selectedThread.items[0].subject}
                                        </h2>
                                    </div>
                                    <div className="kmj-mail-read-actions flex flex-wrap gap-2">
                                        {folder === 'drafts' ? (
                                            <>
                                                <button
                                                    type="button"
                                                    onClick={editDraft}
                                                    className="min-h-10 rounded-xl border px-3 text-xs font-semibold"
                                                >
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={busy || !selected}
                                                    onClick={() =>
                                                        selected &&
                                                        actOnMessage(
                                                            'send-draft',
                                                            selected.id,
                                                        )
                                                    }
                                                    className="min-h-10 rounded-xl bg-red-600 px-3 text-xs font-semibold text-white disabled:opacity-40"
                                                >
                                                    Send draft
                                                </button>
                                            </>
                                        ) : folder !== 'trash' ? (
                                            <button
                                                type="button"
                                                onClick={startReply}
                                                className="min-h-10 rounded-xl bg-red-600 px-3 text-xs font-semibold text-white"
                                            >
                                                Reply
                                            </button>
                                        ) : null}
                                        {folder !== 'drafts' &&
                                            folder !== 'trash' &&
                                            selected && (
                                                <>
                                                    <button
                                                        type="button"
                                                        onClick={forwardMessage}
                                                        className="flex min-h-10 items-center gap-1 rounded-xl border px-3 text-xs font-semibold"
                                                    >
                                                        <Forward className="size-3.5" />
                                                        Forward
                                                    </button>
                                                    <button
                                                        type="button"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            manageMessages(
                                                                selected.starred
                                                                    ? 'unstar'
                                                                    : 'star',
                                                                [selected.id],
                                                            )
                                                        }
                                                        className="flex min-h-10 items-center gap-1 rounded-xl border px-3 text-xs font-semibold"
                                                    >
                                                        <Star className="size-3.5" />
                                                        {selected.starred
                                                            ? 'Unstar'
                                                            : 'Star'}
                                                    </button>
                                                    {(selected.folder ===
                                                        'inbox' ||
                                                        selected.folder ===
                                                            'archive') && (
                                                        <button
                                                            type="button"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                manageMessages(
                                                                    'unread',
                                                                    [
                                                                        selected.id,
                                                                    ],
                                                                )
                                                            }
                                                            className="min-h-10 rounded-xl border px-3 text-xs font-semibold"
                                                        >
                                                            Mark unread
                                                        </button>
                                                    )}
                                                    {selected.folder ===
                                                        'inbox' && (
                                                        <button
                                                            type="button"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                manageMessages(
                                                                    'archive',
                                                                    [
                                                                        selected.id,
                                                                    ],
                                                                )
                                                            }
                                                            className="flex min-h-10 items-center gap-1 rounded-xl border px-3 text-xs font-semibold"
                                                        >
                                                            <Archive className="size-3.5" />
                                                            Archive
                                                        </button>
                                                    )}
                                                    {selected.folder ===
                                                        'archive' && (
                                                        <button
                                                            type="button"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                manageMessages(
                                                                    'unarchive',
                                                                    [
                                                                        selected.id,
                                                                    ],
                                                                )
                                                            }
                                                            className="min-h-10 rounded-xl border px-3 text-xs font-semibold"
                                                        >
                                                            To inbox
                                                        </button>
                                                    )}
                                                </>
                                            )}
                                        {folder === 'trash' ? (
                                            <button
                                                type="button"
                                                disabled={busy || !selected}
                                                onClick={() =>
                                                    selected &&
                                                    actOnMessage(
                                                        'restore',
                                                        selected.id,
                                                    )
                                                }
                                                className="flex min-h-10 items-center gap-1 rounded-xl border px-3 text-xs"
                                            >
                                                <RotateCcw className="size-3.5" />{' '}
                                                Restore
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                disabled={busy || !selected}
                                                onClick={() =>
                                                    selected &&
                                                    actOnMessage(
                                                        'trash',
                                                        selected.id,
                                                    )
                                                }
                                                className="flex min-h-10 items-center gap-1 rounded-xl border px-3 text-xs"
                                            >
                                                <Trash2 className="size-3.5" />{' '}
                                                Trash
                                            </button>
                                        )}
                                    </div>
                                </div>
                                <div className="kmj-mail-thread-messages mt-0 space-y-4">
                                    {selectedThread.items.map((item) => (
                                        <article
                                            key={item.id}
                                            className="kmj-mail-thread-card border-border/70 bg-background/50 overflow-hidden rounded-xl border"
                                        >
                                            <div className="kmj-mail-message-meta flex flex-wrap items-start justify-between gap-2 p-4">
                                                <div className="text-xs">
                                                    <strong className="block">
                                                        {item.from_id ===
                                                        myUserId
                                                            ? 'You'
                                                            : (item.sender_email ??
                                                              contactName(
                                                                  item.from_id,
                                                              ))}
                                                    </strong>
                                                    <span className="text-muted-foreground">
                                                        To{' '}
                                                        {item.recipient_email ??
                                                            contactName(
                                                                item.to_id,
                                                            )}
                                                    </span>
                                                    {item.from_id ===
                                                        myUserId && (
                                                        <>
                                                            {!!item
                                                                .recipient_extras
                                                                ?.cc.length && (
                                                                <span className="text-muted-foreground block">
                                                                    Cc:{' '}
                                                                    {item.recipient_extras.cc.join(
                                                                        ', ',
                                                                    )}
                                                                </span>
                                                            )}
                                                            {!!item
                                                                .recipient_extras
                                                                ?.bcc
                                                                .length && (
                                                                <span className="text-muted-foreground block">
                                                                    Bcc
                                                                    (private):{' '}
                                                                    {item.recipient_extras.bcc.join(
                                                                        ', ',
                                                                    )}
                                                                </span>
                                                            )}
                                                        </>
                                                    )}
                                                    {deliveryLabel(
                                                        item.delivery_state,
                                                    ) && (
                                                        <span className="mt-2 block text-[11px] font-semibold text-red-500">
                                                            {deliveryLabel(
                                                                item.delivery_state,
                                                            )}
                                                            {item.delivery_state ===
                                                            'mta_accepted'
                                                                ? ' · Not inbox delivery proof'
                                                                : ''}
                                                        </span>
                                                    )}
                                                </div>
                                                <span className="text-muted-foreground text-[11px]">
                                                    {item.at.slice(0, 19)}
                                                </span>
                                            </div>
                                            <div className="kmj-mail-message-brand flex flex-wrap items-center justify-between gap-4 p-4">
                                                <img
                                                    src="/assets/brand/kmj-logo-horizontal-readable.svg"
                                                    width="210"
                                                    height="55"
                                                    alt="KMJ TECHNO — INNOVATE | BUILD | SCALE"
                                                    className="h-11 w-auto object-contain"
                                                />
                                                <div className="text-right">
                                                    <strong className="block text-base">
                                                        KMJ Mail Enterprise
                                                    </strong>
                                                    <small className="text-[11px]">
                                                        Private mail workspace
                                                    </small>
                                                </div>
                                            </div>
                                            <p className="kmj-mail-message-body text-[15px] leading-7 break-words whitespace-pre-wrap">
                                                {item.body}
                                            </p>
                                            {item.from_id === myUserId &&
                                                item.has_submitted_attachments && (
                                                    <SubmittedMailAttachments
                                                        key={
                                                            base +
                                                            ':' +
                                                            myUserId +
                                                            ':' +
                                                            item.id
                                                        }
                                                        endpoint={
                                                            base +
                                                            '/messages/' +
                                                            item.id +
                                                            '/attachments'
                                                        }
                                                    />
                                                )}
                                        </article>
                                    ))}
                                </div>
                            </div>
                        ) : (
                            <div className="kmj-mail-empty-reader relative flex min-h-[420px] flex-col overflow-hidden">
                                <div className="flex items-center justify-between gap-3 border-b border-white/10 px-5 py-4 sm:px-6">
                                    <div>
                                        <p className="text-[10px] font-bold tracking-[0.18em] text-red-400 uppercase">
                                            READING PANE
                                        </p>
                                        <p className="mt-1 text-sm font-semibold">
                                            {
                                                folderDefs.find(
                                                    (item) =>
                                                        item.id === folder,
                                                )?.label
                                            }{' '}
                                            conversations
                                        </p>
                                    </div>
                                    <div className="text-muted-foreground rounded-full border border-white/10 bg-white/[0.04] px-3 py-1.5 text-xs">
                                        {nativeOnlyMode
                                            ? (nativeStats?.total ?? '…')
                                            : mailbox.total}{' '}
                                        in this folder
                                    </div>
                                </div>
                                <div className="relative flex flex-1 items-center justify-center p-6 sm:p-10">
                                    <div className="w-full max-w-[470px]">
                                        <div className="flex size-14 items-center justify-center rounded-2xl border border-slate-600/50 bg-slate-800/50">
                                            <MailOpen className="size-8 text-[#ff4763]" />
                                        </div>
                                        <h2 className="mt-5 text-2xl leading-tight font-semibold tracking-tight">
                                            {nativeOnlyMode
                                                ? nativeStats === null
                                                    ? 'Loading ' +
                                                      folderLabel +
                                                      '…'
                                                    : nativeStats.total > 0
                                                      ? 'Select a message to read'
                                                      : folder === 'inbox'
                                                        ? 'Inbox is clear'
                                                        : folderLabel +
                                                          ' is empty'
                                                : visibleItems.length
                                                  ? 'Select a conversation'
                                                  : activeSearch
                                                    ? 'No matching conversations'
                                                    : mailTab !== 'primary'
                                                      ? 'No messages in this filter'
                                                      : folder === 'inbox'
                                                        ? 'Inbox is clear'
                                                        : folderLabel +
                                                          ' is empty'}
                                        </h2>
                                        <p className="text-muted-foreground mt-3 max-w-md text-sm leading-7">
                                            {nativeOnlyMode
                                                ? nativeStats === null
                                                    ? 'Syncing live messages from KMJ Native Mail Engine…'
                                                    : nativeStats.total > 0
                                                      ? 'Choose any email from ' +
                                                        folderLabel +
                                                        ' on the left to inspect its headers and message body.'
                                                      : 'No live messages in ' +
                                                        folderLabel +
                                                        '. Compose a new email or switch folders.'
                                                : visibleItems.length
                                                  ? 'Select a message from the list to read its conversation and delivery status.'
                                                  : activeSearch
                                                    ? 'Clear your search or try another term.'
                                                    : mailTab !== 'primary'
                                                      ? 'Choose Primary to see the complete page of messages.'
                                                      : folder === 'inbox' &&
                                                          externalInbox &&
                                                          externalInbox.matching >
                                                              0
                                                        ? isOwner &&
                                                          jmapOwnerInboxEnabled
                                                            ? 'Click "Load latest" in Native mail engine · Inbox to view your live messages.'
                                                            : 'No internal conversations. Select an incoming email from External Inbox to read it.'
                                                        : 'There are no private conversations in this folder. Start a new message or choose another folder.'}
                                        </p>
                                        <div className="mt-6 flex flex-wrap gap-3">
                                            {activeSearch !== '' && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setSearch('');
                                                        navigate(
                                                            folder,
                                                            undefined,
                                                            '',
                                                        );
                                                    }}
                                                    className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-gradient-to-r from-[#e62446] to-[#b40c32] px-4 text-sm font-bold text-white transition hover:brightness-110"
                                                >
                                                    <X className="size-4" />
                                                    Clear search
                                                </button>
                                            )}
                                            {!jmapOwnerInboxEnabled &&
                                                visibleItems.length > 0 && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            navigate(
                                                                folder,
                                                                visibleItems[0]
                                                                    .id,
                                                                q,
                                                                mailbox.page,
                                                            )
                                                        }
                                                        className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-gradient-to-r from-[#e62446] to-[#b40c32] px-4 text-sm font-bold text-white transition hover:brightness-110"
                                                    >
                                                        <MailOpen className="size-4" />
                                                        Open latest message
                                                    </button>
                                                )}
                                            <button
                                                type="button"
                                                onClick={startCompose}
                                                className={
                                                    jmapOwnerInboxEnabled
                                                        ? 'inline-flex min-h-11 items-center gap-2 rounded-xl bg-gradient-to-r from-[#e62446] to-[#b40c32] px-4 text-sm font-bold text-white transition hover:brightness-110'
                                                        : 'inline-flex min-h-11 items-center gap-2 rounded-xl border border-white/15 bg-white/[0.04] px-4 text-sm font-semibold hover:bg-white/[0.08]'
                                                }
                                            >
                                                <Pencil className="size-4" />
                                                Compose message
                                            </button>
                                            {folder === 'inbox' &&
                                                visibleItems.length === 0 &&
                                                !activeSearch && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            navigate(
                                                                'sent',
                                                                undefined,
                                                                '',
                                                            )
                                                        }
                                                        className="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-semibold hover:bg-white/[0.08]"
                                                    >
                                                        <Send className="size-4" />
                                                        View Sent
                                                    </button>
                                                )}
                                            {mailTab !== 'primary' && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setMailTab('primary')
                                                    }
                                                    className="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-semibold hover:bg-white/[0.08]"
                                                >
                                                    Show all on page
                                                </button>
                                            )}
                                            {folder === 'inbox' &&
                                                externalInbox &&
                                                !externalInboundPilotConfigured && (
                                                    <a
                                                        href="#kmj-external-inbox"
                                                        className="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 text-sm font-semibold hover:bg-white/[0.08]"
                                                    >
                                                        Review receiving status
                                                    </a>
                                                )}
                                        </div>
                                        <p className="text-muted-foreground mt-6 flex items-center gap-2 text-xs">
                                            <ShieldCheck className="size-4 shrink-0 text-red-400" />
                                            Private records. Owner-controlled
                                            team access.
                                        </p>
                                    </div>
                                </div>
                            </div>
                        )}
                    </section>
                    <MailAiCopilot
                        defaultDesktopExpanded={isOwner}
                        base={base}
                        selectedMessageId={
                            nativePreview ? null : (selected?.id ?? null)
                        }
                        onUseCompose={(suggestedSubject, suggestedBody) => {
                            if (view !== 'compose' && !startCompose()) return;
                            setComposerMinimized(false);
                            setSubject(suggestedSubject);
                            setBody(suggestedBody);
                        }}
                        onUseReply={(suggestedBody) => {
                            if (nativePreview || !selected) return;
                            if (!startReply()) return;
                            setBody(suggestedBody);
                        }}
                    />
                </div>
            </div>
        </>
    );
}
