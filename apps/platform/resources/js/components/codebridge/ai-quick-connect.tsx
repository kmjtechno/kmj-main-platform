import { useState } from 'react';
import {
    Check,
    Copy,
    Download,
    ExternalLink,
    Sparkles,
    Terminal,
} from 'lucide-react';

type QuickClientId = 'codex' | 'vscode' | 'cursor' | 'chatgpt' | 'claude';

const DEFAULT_ENDPOINT = 'https://kmjtechno.com/mcp';
const UNIVERSAL_WINDOWS_CMD =
    'irm https://kmjtechno.com/install-ai-universal.ps1 | iex';
const UNIVERSAL_UNIX_CMD =
    'curl -fsSL https://kmjtechno.com/install-ai-universal.sh | bash';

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
                            Universal AI Setup (All Apps in 1 Command)
                        </h2>
                    </div>
                    <p className="text-muted-foreground mt-1 text-xs leading-5">
                        One universal setup auto-configures OpenAI Codex,
                        Antigravity, Gemini CLI, Claude Code, Cursor, VS Code /
                        Copilot and Windsurf together.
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

            <div className="mt-4 rounded-xl border border-red-500/30 bg-red-500/5 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <Terminal className="h-4 w-4 text-red-500" />
                        <p className="text-xs font-black">
                            Run Once in PowerShell (Windows) or Terminal (Mac /
                            Linux)
                        </p>
                    </div>
                    <span className="rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-0.5 text-[11px] font-bold text-emerald-600 dark:text-emerald-400">
                        Recommended · Auto-detects all AI apps
                    </span>
                </div>
                <code className="bg-background mt-3 block rounded-lg border px-3 py-2 text-xs break-all">
                    {UNIVERSAL_WINDOWS_CMD}
                </code>
                <div className="mt-3 flex flex-wrap gap-2">
                    <button
                        type="button"
                        onClick={() => {
                            void copyValue(
                                UNIVERSAL_WINDOWS_CMD,
                                'Windows PowerShell universal command copied! Paste in PowerShell & press Enter.',
                            );
                        }}
                        className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-red-600 px-4 text-xs font-bold text-white transition hover:bg-red-500"
                    >
                        <Copy className="h-3.5 w-3.5" />
                        Copy Windows PowerShell Setup
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            void copyValue(
                                UNIVERSAL_UNIX_CMD,
                                'Mac / Linux universal command copied! Paste in Terminal & press Enter.',
                            );
                        }}
                        className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 text-xs font-bold"
                    >
                        <Copy className="h-3.5 w-3.5" />
                        Copy Mac / Linux Setup
                    </button>
                    <a
                        href="/install-ai-universal.ps1"
                        download
                        className="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold"
                    >
                        <Download className="h-3.5 w-3.5" />
                        Download .ps1
                    </a>
                </div>
                <p className="text-muted-foreground mt-3 text-xs leading-5">
                    For Web AI apps (ChatGPT Web, Gemini Web, Claude Web), paste{' '}
                    <span className="text-foreground font-mono font-semibold">
                        {endpoint}
                    </span>{' '}
                    inside App Settings → Connectors (do not paste a raw URL
                    into PowerShell).
                </p>
            </div>

            {copiedLabel && (
                <p
                    role="status"
                    className="mt-3 inline-flex items-center gap-1.5 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                >
                    <Check className="h-3.5 w-3.5" />
                    {copiedLabel}
                </p>
            )}

            <div className="mt-5">
                <p className="text-muted-foreground text-xs font-bold uppercase">
                    Or connect one specific AI app
                </p>
                <div
                    role="tablist"
                    aria-label="Choose AI app"
                    className="mt-2.5 flex flex-wrap gap-2"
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
            </div>

            <div className="bg-background mt-3 rounded-xl border p-4">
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
                                className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-red-500/40 px-4 text-xs font-bold text-red-600 hover:bg-red-500/5 dark:text-red-400"
                            >
                                <Copy className="h-3.5 w-3.5" />
                                Copy Codex 1-Line Setup
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    void copyValue(endpoint, 'MCP URL copied.');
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
                                className="inline-flex min-h-10 items-center rounded-xl border border-red-500/40 px-4 text-xs font-bold text-red-600 hover:bg-red-500/5 dark:text-red-400"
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
                                className="inline-flex min-h-10 items-center rounded-xl border border-red-500/40 px-4 text-xs font-bold text-red-600 hover:bg-red-500/5 dark:text-red-400"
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
                            ChatGPT &amp; Gemini — Web Connectors Setup
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs leading-5">
                            Copy this URL and paste it inside ChatGPT or Gemini
                            Settings → Connectors (Streamable HTTP) — not in a
                            terminal.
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
                                        'Fast Core URL copied! Paste in ChatGPT or Gemini Settings -> Connectors.',
                                    );
                                }}
                                className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-red-500/40 px-4 text-xs font-bold text-red-600 hover:bg-red-500/5 dark:text-red-400"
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
                                className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-red-500/40 px-4 text-xs font-bold text-red-600 hover:bg-red-500/5 dark:text-red-400"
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
            </div>
        </section>
    );
}
