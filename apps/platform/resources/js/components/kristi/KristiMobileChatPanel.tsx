import { useState, type FormEvent } from 'react';

export interface KristiMobileMessage {
    id: string;
    sender: 'owner' | 'kristi';
    text: string;
    riskTier?: string;
    createdAtIso: string;
}

export interface KristiMobileCommandReply {
    text: string;
    riskTier?: string;
}

interface KristiMobileChatPanelProps {
    initialMessages?: readonly KristiMobileMessage[];
    onSendCommand: (
        capabilityId: string,
        message: string,
    ) => Promise<KristiMobileCommandReply>;
}

const QUICK_COMMANDS: ReadonlyArray<{
    label: string;
    capabilityId: string;
    prompt: string;
}> = [
    {
        label: 'Health Pulse',
        capabilityId: 'platform.health.read',
        prompt: 'Check KMJ-elite live health and active release.',
    },
    {
        label: 'Revenue Status',
        capabilityId: 'billing.revenue.summary',
        prompt: 'Summarize today billing and checkout readiness.',
    },
    {
        label: 'Pending Approvals',
        capabilityId: 'kristi.approvals.list',
        prompt: 'List pending T2/T3 actions needing owner approval.',
    },
];

export function KristiMobileChatPanel({
    initialMessages = [],
    onSendCommand,
}: KristiMobileChatPanelProps) {
    const [messages, setMessages] = useState<KristiMobileMessage[]>([
        ...initialMessages,
    ]);
    const [draft, setDraft] = useState('');
    const [sending, setSending] = useState(false);

    const dispatchCommand = async (capabilityId: string, text: string) => {
        const trimmed = text.trim();
        if (!trimmed || sending) {
            return;
        }

        const nowIso = new Date().toISOString();
        const ownerMsg: KristiMobileMessage = {
            id: `owner-${Date.now()}`,
            sender: 'owner',
            text: trimmed,
            createdAtIso: nowIso,
        };

        setMessages((prev) => [...prev, ownerMsg]);
        setDraft('');
        setSending(true);

        try {
            const reply = await onSendCommand(capabilityId, trimmed);
            const kristiMsg: KristiMobileMessage = {
                id: `kristi-${Date.now()}`,
                sender: 'kristi',
                text: reply.text,
                riskTier: reply.riskTier,
                createdAtIso: new Date().toISOString(),
            };
            setMessages((prev) => [...prev, kristiMsg]);
        } catch {
            setMessages((prev) => [
                ...prev,
                {
                    id: `kristi-err-${Date.now()}`,
                    sender: 'kristi',
                    text: 'Unable to reach Kristi Mobile Control API right now.',
                    createdAtIso: new Date().toISOString(),
                },
            ]);
        } finally {
            setSending(false);
        }
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        void dispatchCommand('kristi.owner.message', draft);
    };

    return (
        <section
            aria-label="Kristi Mobile Coordination Chat"
            className="rounded-xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100"
        >
            <div className="flex items-center justify-between gap-2">
                <div>
                    <h2 className="text-base font-semibold tracking-tight">
                        Kristi Mobile Control Chat
                    </h2>
                    <p className="text-xs text-slate-400">
                        Direct owner coordination with policy-gated actions
                    </p>
                </div>
                <span className="rounded-full border border-sky-500/40 bg-sky-500/10 px-2.5 py-0.5 text-[11px] font-medium text-sky-200">
                    {sending ? 'Working...' : 'Ready'}
                </span>
            </div>

            <div className="mt-3 flex flex-wrap gap-2">
                {QUICK_COMMANDS.map((cmd) => (
                    <button
                        key={cmd.capabilityId}
                        type="button"
                        disabled={sending}
                        onClick={() => {
                            void dispatchCommand(cmd.capabilityId, cmd.prompt);
                        }}
                        className="rounded-md border border-slate-700 bg-slate-900 px-2.5 py-1 text-xs text-slate-200 hover:bg-slate-800 disabled:opacity-50"
                    >
                        {cmd.label}
                    </button>
                ))}
            </div>

            <div className="mt-4 max-h-72 space-y-2 overflow-y-auto rounded-lg border border-slate-800 bg-slate-900/60 p-3">
                {messages.length === 0 ? (
                    <p className="text-xs text-slate-400">
                        Send a command or tap a quick action to coordinate with
                        Kristi.
                    </p>
                ) : (
                    messages.map((msg) => (
                        <div
                            key={msg.id}
                            className={`rounded-lg px-3 py-2 text-xs ${
                                msg.sender === 'owner'
                                    ? 'ml-6 bg-indigo-600/20 text-indigo-100'
                                    : 'mr-6 bg-slate-800 text-slate-100'
                            }`}
                        >
                            <div className="flex items-center justify-between gap-2 text-[10px] text-slate-400">
                                <span className="font-semibold uppercase">
                                    {msg.sender}
                                </span>
                                {msg.riskTier ? (
                                    <span className="font-mono">
                                        {msg.riskTier}
                                    </span>
                                ) : null}
                            </div>
                            <p className="mt-1 whitespace-pre-wrap">
                                {msg.text}
                            </p>
                        </div>
                    ))
                )}
            </div>

            <form
                onSubmit={handleSubmit}
                className="mt-3 flex items-center gap-2"
            >
                <input
                    type="text"
                    value={draft}
                    disabled={sending}
                    onChange={(event) => {
                        setDraft(event.target.value);
                    }}
                    placeholder="Message Kristi (e.g. check revenue or deploy status)..."
                    className="flex-1 rounded-md border border-slate-700 bg-slate-900 px-3 py-2 text-xs text-slate-100 placeholder:text-slate-500 focus:border-indigo-500 focus:outline-none"
                />
                <button
                    type="submit"
                    disabled={sending || draft.trim().length === 0}
                    className="rounded-md bg-indigo-600 px-3 py-2 text-xs font-medium text-white hover:bg-indigo-500 disabled:opacity-50"
                >
                    Send
                </button>
            </form>
        </section>
    );
}
