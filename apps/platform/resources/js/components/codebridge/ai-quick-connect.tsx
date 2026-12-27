import { useState } from 'react';
import { Check, Copy, ExternalLink, Sparkles } from 'lucide-react';

type QuickClientId = 'codex' | 'vscode' | 'cursor' | 'chatgpt' | 'claude';

const DEFAULT_ENDPOINT = 'https://kmjtechno.com/mcp';

const CLIENT_TABS: ReadonlyArray<{ id: QuickClientId; label: string }> = [
    { id: 'codex', label: 'OpenAI Codex' },
    { id: 'vscode', label: 'VS Code / Copilot' },
    { id: 'cursor', label: 'Cursor' },
    { id: 'chatgpt', label: 'ChatGPT & Gemini' },
    { id: 'claude', label: 'Claude' },
];

function vscodeInstallUrl(endpoint: string, insiders = false): string {
    const scheme = insiders ? 'vscode-insiders' : 'vscode';
    const server = { name: 'kmj-codebridge', type: 'http', url: endpoint };
    return `${scheme}:mcp/install?${encodeURIComponent(JSON.stringify(server))}`;
}

function cursorInstallUrl(endpoint: string): string {
    const payload = JSON.stringify({ url: endpoint });
    const encoded =
        typeof btoa === 'function'
            ? encodeURIComponent(btoa(payload))
            : encodeURIComponent(payload);
    return `https://cursor.com/install-mcp?name=kmj-codebridge&config=${encoded}`;
}

export default function AiQuickConnect({
    endpoint = DEFAULT_ENDPOINT,
}: {
    endpoint?: string;
}) {
    const [activeClient, setActiveClient] = useState<QuickClientId>('codex');
    const [copiedLabel, setCopiedLabel] = useState<string | null>(null);

    const coreEndpoint = endpoint.includes('?')
        ? `${endpoint}&profile=core`
        : `${endpoint}?profile=core`;
    const codexCommand = `codex mcp add kmj-codebridge --url ${endpoint} && codex mcp login kmj-codebridge`;
    const claudeCodeCommand =
        'claude plugin marketplace add kmjtechno/kmj-codebridge && claude plugin install kmj-codebridge@kmj-techno';

    const copyValue = async (value: string, label: string) => {
        try {
            await navigator.clipboard.writeText(value);
            setCopiedLabel(label);
        } catch {
            setCopiedLabel(`Select and copy the ${label.toLowerCase()} above.`);
        }
    };

    return (
        <section
            id="codebridge-quick-connect"
            aria-labelledby="codebridge-quick-connect-heading"
            className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div className="flex items-center gap-2">
                        <Sparkles className="h-4 w-4 text-red-500" />
                        <h2
                            id="codebridge-quick-connect-heading"
                            className="font-black"
                        >
                            Quick Connect Your AI App
                        </h2>
                    </div>
                    <p className="text-muted-foreground mt-1 text-xs leading-5">
                        3 simple steps — pick your AI app, click the 1-click
                        button or copy 1 line, and approve KMJ sign-in.
                    </p>
                </div>
                <a
                    href="/connect"
                    className="inline-flex min-h-9 items-center gap-1.5 rounded-xl border border-red-500/40 px-3.5 text-xs font-bold text-red-600 transition hover:bg-red-500/5 dark:text-red-400"
                >
                    Open /connect Portal
                    <ExternalLink className="h-3.5 w-3.5" />
                </a>
            </div>

            <div className="mt-4 grid gap-2 sm:grid-cols-3">
                {[
                    '1. Pick your AI app',
                    '2. Click 1-click setup or paste 1 line',
                    '3. Approve KMJ sign-in & start',
                ].map((step) => (
                    <div
                        key={step}
                        className="bg-background rounded-xl border px-3 py-2 text-xs font-bold"
                    >
                        {step}
                    </div>
                ))}
            </div>

            <div
                role="tablist"
                aria-label="Choose AI app"
                className="mt-4 flex flex-wrap gap-2"
            >
                {CLIENT_TABS.map((tab) => {
                    const selected = activeClient === tab.id;
                    return (
                        <button
                            key={tab.id}
                            type="button"
                            role="tab"
                            aria-selected={selected}
                            onClick={() => {
                                setActiveClient(tab.id);
                                setCopiedLabel(null);
                            }}
                            className={[
                                'inline-flex min-h-9 items-center rounded-xl border px-3.5 text-xs font-bold transition',
                                selected
                                    ? 'border-red-500/40 bg-red-600 text-white'
                                    : 'bg-background hover:border-red-500/40',
                            ].join(' ')}
                        >
                            {tab.label}
                        </button>
                    );
                })}
            </div>

            <div className="bg-background mt-4 rounded-xl border p-4">
                {activeClient === 'codex' && (
                    <div>
                        <p className="text-xs font-black">
                            OpenAI Codex — 1-Line Terminal Setup
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs leading-5">
                            Paste this single line in your terminal. It adds KMJ
                            CodeBridge and opens KMJ browser login
                            automatically.
                        </p>
                        <code className="bg-card mt-3 block rounded-lg border px-3 py-2 text-xs break-all">
                            {codexCommand}
                        </code>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={() => {
                                    void copyValue(
                                        codexCommand,
                                        'Codex 1-line command copied! Paste in terminal & press Enter.',
                                    );
                                }}
                                className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-red-600 px-4 text-xs font-bold text-white transition hover:bg-red-500"
                            >
                                <Copy className="h-3.5 w-3.5" />
                                Copy Codex 1-Line Setup
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    void copyValue(
                                        endpoint,
                                        'MCP URL copied.',
                                    );
                                }}
                                className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-xs font-bold"
                            >
                                Copy MCP URL
                            </button>
                        </div>
                    </div>
                )}

                {activeClient === 'vscode' && (
                    <div>
                        <p className="text-xs font-black">
                            VS Code / GitHub Copilot — One-Click Install
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs leading-5">
                            Click once to open VS Code with KMJ CodeBridge
                            pre-configured, then confirm and sign in with your
                            KMJ account.
                        </p>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <a
                                href={vscodeInstallUrl(endpoint)}
                                className="inline-flex min-h-10 items-center rounded-xl bg-red-600 px-4 text-xs font-bold text-white transition hover:bg-red-500"
                            >
                                One-Click VS Code / Copilot
                            </a>
                            <a
                                href={vscodeInstallUrl(endpoint, true)}
                                className="inline-flex min-h-10 items-center rounded-xl border px-4 text-xs font-bold"
                            >
                                VS Code Insiders
                            </a>
                        </div>
                    </div>
                )}

                {activeClient === 'cursor' && (
                    <div>
                        <p className="text-xs font-black">
                            Cursor — One-Click Install
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs leading-5">
                            Click once to add KMJ CodeBridge directly to Cursor,
                            then approve KMJ browser sign-in.
                        </p>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <a
                                href={cursorInstallUrl(endpoint)}
                                className="inline-flex min-h-10 items-center rounded-xl bg-red-600 px-4 text-xs font-bold text-white transition hover:bg-red-500"
                            >
                                One-Click Add to Cursor
                            </a>
                            <button
                                type="button"
                                onClick={() => {
                                    void copyValue(
                                        endpoint,
                                        'Cursor MCP URL copied.',
                                    );
                                }}
                                className="inline-flex min-h-10 items-center rounded-xl border px-4 text-xs font-bold"
                            >
                                Copy MCP URL
                            </button>
                        </div>
                    </div>
                )}

                {activeClient === 'chatgpt' && (
                    <div>
                        <p className="text-xs font-black">
                            ChatGPT &amp; Gemini — Fast Core Setup
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs leading-5">
                            Copy this URL and paste it under Connectors / MCP
                            Servers (Streamable HTTP), or install ChatGPT
                            Desktop directly.
                        </p>
                        <code className="bg-card mt-3 block rounded-lg border px-3 py-2 text-xs break-all">
                            {coreEndpoint}
                        </code>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={() => {
                                    void copyValue(
                                        coreEndpoint,
                                        'Fast Core URL copied! Paste in ChatGPT or Gemini Connectors.',
                                    );
                                }}
                                className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-red-600 px-4 text-xs font-bold text-white transition hover:bg-red-500"
                            >
                                <Copy className="h-3.5 w-3.5" />
                                Copy ChatGPT / Gemini URL
                            </button>
                            <a
                                href="/install-chatgpt-desktop.ps1"
                                download
                                className="inline-flex min-h-10 items-center rounded-xl border px-4 text-xs font-bold"
                            >
                                Install ChatGPT Desktop
                            </a>
                        </div>
                    </div>
                )}

                {activeClient === 'claude' && (
                    <div>
                        <p className="text-xs font-black">
                            Claude Desktop, Web &amp; Claude Code
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs leading-5">
                            Open Claude Settings → Connectors → Add custom
                            connector, paste this URL and sign in with KMJ OAuth
                            (never paste device tokens).
                        </p>
                        <code className="bg-card mt-3 block rounded-lg border px-3 py-2 text-xs break-all">
                            {endpoint}
                        </code>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={() => {
                                    void copyValue(
                                        endpoint,
                                        'Claude MCP URL copied.',
                                    );
                                }}
                                className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-red-600 px-4 text-xs font-bold text-white transition hover:bg-red-500"
                            >
                                <Copy className="h-3.5 w-3.5" />
                                Copy Claude MCP URL
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    void copyValue(
                                        claudeCodeCommand,
                                        'Claude Code CLI command copied.',
                                    );
                                }}
                                className="inline-flex min-h-10 items-center rounded-xl border px-4 text-xs font-bold"
                            >
                                Copy Claude Code 1-Line Setup
                            </button>
                        </div>
                    </div>
                )}

                {copiedLabel && (
                    <p
                        role="status"
                        className="mt-3 inline-flex items-center gap-1.5 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                    >
                        <Check className="h-3.5 w-3.5" />
                        {copiedLabel}
                    </p>
                )}
            </div>
        </section>
    );
}
