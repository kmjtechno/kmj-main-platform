import { useState } from 'react';
import {
    ExternalLink,
    KeyRound,
    LockKeyhole,
    ShieldCheck,
    Zap,
} from 'lucide-react';

type Preset = {
    key: string;
    label: string;
    free_tier: 'allowlist' | 'model-suffix' | 'catalog-free' | 'none';
    custom: boolean;
};

type Guide = {
    key: string;
    title: string;
    url: string;
    helper: string;
};

const guides: Guide[] = [
    {
        key: 'ovhcloud',
        title: 'OVHcloud AI Endpoints',
        url: 'https://docs.ovhcloud.com/en/guides/public-cloud/ai-machine-learning/ai-endpoints-capabilities',
        helper: 'Anonymous testing: 2 requests/minute per IP and model. Production pricing and terms are unverified; inference blocked.',
    },
    {
        key: 'llm7',
        title: 'LLM7',
        url: 'https://dash.llm7.io/',
        helper: 'Free token available; inference blocked until account quota and no-overage verification.',
    },
    {
        key: 'pollinations',
        title: 'Pollinations',
        url: 'https://enter.pollinations.ai/keys',
        helper: 'Wallet-based API and registered OAuth app. Inference remains blocked.',
    },
    {
        key: 'groq',
        title: 'Groq',
        url: 'https://console.groq.com/keys',
        helper: 'No-train free tier with auto-rules & 80% daily smart-shift. Create a GroqCloud API key.',
    },
    {
        key: 'gemini',
        title: 'Gemini',
        url: 'https://aistudio.google.com/apikey',
        helper: 'Free daily Flash/Gemma tier with auto-rules & 80% smart-shift before daily cap.',
    },
    {
        key: 'mistral',
        title: 'Mistral',
        url: 'https://console.mistral.ai/api-keys/',
        helper: 'Free Mistral/Codestral/Devstral tier with auto-rules & 80% daily smart-shift.',
    },
    {
        key: 'sambanova',
        title: 'SambaNova',
        url: 'https://cloud.sambanova.ai/dashboard',
        helper: 'Free daily-capped Llama/DeepSeek/Qwen tier with auto-rules & proactive 80% shift.',
    },
    {
        key: 'cohere',
        title: 'Cohere',
        url: 'https://dashboard.cohere.com/api-keys',
        helper: 'Free monthly-capped evaluation tier (1,000/mo) with automatic 80% monthly smart-shift.',
    },
    {
        key: 'zai',
        title: 'Z.ai GLM',
        url: 'https://z.ai/',
        helper: 'Discover models with an official API key. Inference is blocked pending qualification.',
    },
    {
        key: 'siliconflow',
        title: 'SiliconFlow',
        url: 'https://www.siliconflow.com/',
        helper: 'Use the international account and key. Inference is blocked pending qualification.',
    },
    {
        key: 'modelscope',
        title: 'ModelScope',
        url: 'https://www.modelscope.cn/',
        helper: 'Use an official inference token. Regional access and account binding require review.',
    },
    {
        key: 'anyapi',
        title: 'AnyAPI',
        url: 'https://anyapi.ai/',
        helper: 'Discover the account catalog; playground access is not proof of free API inference.',
    },
    {
        key: 'cerebras',
        title: 'Cerebras',
        url: 'https://cloud.cerebras.ai/',
        helper: 'Create a Cerebras API key. Auto-seeds verified free allowlist with 80% daily smart-shift.',
    },
    {
        key: 'nvidia',
        title: 'NVIDIA NIM',
        url: 'https://build.nvidia.com/',
        helper: 'Create an NVIDIA API Catalog key. Auto-seeds free prototyping models with smart-shift.',
    },
    {
        key: 'huggingface',
        title: 'Hugging Face',
        url: 'https://huggingface.co/settings/tokens',
        helper: 'Create a restricted Hugging Face token. Check the free model allowlist.',
    },
];

export default function AiProviderConnectHub({
    presets,
    oauthBusy,
    onConnectOpenRouter,
    onConnectHuggingFace,
    onConnectKiloFree,
    onConnectHordeAnonymous,
    onChooseKeyProvider,
    selectedPreset,
    compact = false,
    connectedPresets = [],
}: {
    presets: Preset[];
    oauthBusy: boolean;
    onConnectOpenRouter: () => void;
    onConnectHuggingFace: () => void;
    onConnectKiloFree: () => void;
    onConnectHordeAnonymous: () => void;
    onChooseKeyProvider: (preset: string) => void;
    selectedPreset: string | null;
    compact?: boolean;
    connectedPresets?: string[];
}) {
    const supported = new Set(presets.map((preset) => preset.key));
    const [hfFree, setHfFree] = useState(false);
    const [kiloPublic, setKiloPublic] = useState(false);
    const [hordeTerms, setHordeTerms] = useState(false);
    const [query, setQuery] = useState('');
    const [eligibleOnly, setEligibleOnly] = useState(false);
    const [hideConnected, setHideConnected] = useState(false);
    const [choice, setChoice] = useState('');
    const [method, setMethod] = useState<'all' | 'oauth' | 'keyless' | 'key'>(
        'all',
    );
    const connected = new Set(connectedPresets);
    const oauthKeys = new Set(['openrouter', 'huggingface']);
    const keylessKeys = new Set(['kilo-free', 'horde-anonymous']);
    const quickConnectKeys = [
        'openrouter',
        'kilo-free',
        'huggingface',
        'groq',
        'gemini',
        'mistral',
        'sambanova',
        'nvidia',
        'cohere',
        'cerebras',
    ];
    const kiloDisabled = oauthBusy || !kiloPublic || connected.has('kilo-free');
    const hordeDisabled =
        oauthBusy || !hordeTerms || connected.has('horde-anonymous');

    if (compact) {
        const selected = presets.find((preset) => preset.key === choice);
        const guide = guides.find((item) => item.key === choice);
        const methodOf = (key: string) =>
            keylessKeys.has(key)
                ? 'keyless'
                : oauthKeys.has(key)
                  ? 'oauth'
                  : 'key';
        const visible = presets.filter(
            (preset) =>
                preset.key === choice ||
                ((!eligibleOnly || preset.free_tier !== 'none') &&
                    (method === 'all' || methodOf(preset.key) === method) &&
                    (!hideConnected || !connected.has(preset.key)) &&
                    (preset.label + ' ' + preset.key)
                        .toLowerCase()
                        .includes(query.trim().toLowerCase())),
        );

        return (
            <section
                aria-labelledby="modelfabric-discover-title"
                className="kmj-ai-directory rounded-2xl border p-4 sm:p-5"
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2
                            id="modelfabric-discover-title"
                            className="text-xl font-black"
                        >
                            Add AI provider
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            {presets.length} supported provider types. Pick any
                            quick-connect router below—daily &amp; monthly
                            free-tier limits auto-shift at 80%.
                        </p>
                    </div>
                    <span className="kmj-ai-zero-spend inline-flex items-center gap-2 rounded-full border px-3 py-2 text-xs font-bold">
                        <ShieldCheck aria-hidden="true" className="h-4 w-4" />
                        Free-only routing
                    </span>
                </div>

                <div
                    className="mt-4 flex flex-wrap gap-2"
                    aria-label="Connection methods"
                >
                    {(
                        [
                            ['all', 'All providers'],
                            ['oauth', 'One-click OAuth'],
                            ['keyless', 'Without API key'],
                            ['key', 'API key'],
                        ] as const
                    ).map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={method === value}
                            onClick={() => {
                                setMethod(value);
                                setChoice('');
                            }}
                            className="kmj-ai-filter rounded-lg border px-3 text-sm font-semibold"
                        >
                            {label}
                        </button>
                    ))}
                </div>
                <div
                    className="mt-4 flex flex-wrap gap-2"
                    aria-label="Quick provider choices"
                >
                    {visible
                        .filter((provider) =>
                            quickConnectKeys.includes(provider.key),
                        )
                        .map((provider) => (
                            <button
                                key={provider.key}
                                type="button"
                                aria-pressed={choice === provider.key}
                                className="rounded-xl border px-3 py-2 text-sm font-semibold aria-pressed:ring-2"
                                onClick={() => setChoice(provider.key)}
                            >
                                {provider.label} ·{' '}
                                {methodOf(provider.key) === 'keyless'
                                    ? '1-Click No-Key'
                                    : methodOf(provider.key) === 'oauth'
                                      ? '1-Click OAuth'
                                      : 'Auto-Free Key'}
                            </button>
                        ))}
                </div>
                <label className="mt-3 flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={eligibleOnly}
                        onChange={(event) => {
                            setEligibleOnly(event.target.checked);
                            setChoice('');
                        }}
                    />
                    Hide discovery-only providers
                </label>
                <div className="mt-3 grid gap-3 md:grid-cols-2">
                    <label className="text-sm font-semibold">
                        Search provider directory
                        <input
                            placeholder="Search providers…"
                            className="mt-1 w-full rounded-xl border px-3 py-2"
                            value={query}
                            onChange={(event) => {
                                setQuery(event.target.value);
                                setChoice('');
                            }}
                        />
                    </label>
                    <label className="text-sm font-semibold">
                        Select provider
                        <select
                            className="mt-1 w-full rounded-xl border px-3 py-2"
                            value={choice}
                            onChange={(event) => setChoice(event.target.value)}
                        >
                            <option value="">Choose a provider</option>
                            {visible.map((preset) => (
                                <option key={preset.key} value={preset.key}>
                                    {preset.label}
                                    {preset.free_tier === 'none'
                                        ? ' · Discovery only'
                                        : ''}
                                    {keylessKeys.has(preset.key)
                                        ? ' · No key required'
                                        : oauthKeys.has(preset.key)
                                          ? ' · OAuth'
                                          : ' · API key'}
                                    {connected.has(preset.key)
                                        ? ' · Connected'
                                        : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={hideConnected}
                            onChange={(event) => {
                                setHideConnected(event.target.checked);
                                setChoice('');
                            }}
                        />
                        Hide connected providers
                    </label>
                    {visible.length === 0 && (
                        <p
                            role="status"
                            className="text-muted-foreground text-sm"
                        >
                            No matching providers. Clear the search or show
                            connected providers.
                        </p>
                    )}
                </div>
                {selected && (
                    <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3">
                        <div>
                            <h3 className="font-bold">{selected.label}</h3>
                            <p className="text-muted-foreground text-xs">
                                {selected.free_tier === 'none'
                                    ? 'Discovery only · inference blocked'
                                    : 'Free-only policy · auto-rules & 80% quota smart-shift'}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {guide && (
                                <a
                                    href={guide.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="kmj-ai-filter inline-flex items-center gap-1 rounded-lg border px-3 text-sm font-semibold"
                                >
                                    Get API key
                                    <ExternalLink className="h-3 w-3" />
                                </a>
                            )}
                            {keylessKeys.has(selected.key) ? (
                                <a
                                    href={
                                        selected.key === 'horde-anonymous'
                                            ? '#modelfabric-horde-connect'
                                            : '#modelfabric-keyless-connect'
                                    }
                                    className="kmj-ai-primary-action inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-bold"
                                >
                                    Connect without a key
                                </a>
                            ) : oauthKeys.has(selected.key) ? (
                                <a
                                    href="#modelfabric-oauth-connect"
                                    className="kmj-ai-primary-action inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-bold"
                                >
                                    Use account authorization
                                </a>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() =>
                                        onChooseKeyProvider(selected.key)
                                    }
                                    className="kmj-ai-primary-action min-h-11 rounded-lg px-4 text-sm font-bold"
                                >
                                    Connect with API key
                                </button>
                            )}
                        </div>
                    </div>
                )}

                <div
                    id="modelfabric-oauth-connect"
                    className={
                        method === 'oauth' || oauthKeys.has(choice)
                            ? 'mt-5 scroll-mt-4 border-t pt-4'
                            : 'hidden'
                    }
                >
                    <h3 className="flex items-center gap-2 text-base font-bold">
                        <Zap className="h-4 w-4 text-red-400" />
                        One-click OAuth
                    </h3>
                    <p className="text-muted-foreground mt-1 text-sm">
                        OpenRouter and Hugging Face support account
                        authorization here. Other providers use official API
                        keys with automatic free-rule seeding.
                    </p>
                    <div className="mt-3 grid gap-3 md:grid-cols-2">
                        {supported.has('openrouter') && (
                            <article className="kmj-ai-directory-item rounded-xl border p-3">
                                <h4 className="font-bold">OpenRouter</h4>
                                <p className="text-muted-foreground mt-1 text-xs">
                                    Account authorization · free model discovery
                                </p>
                                <button
                                    type="button"
                                    disabled={oauthBusy}
                                    aria-busy={oauthBusy}
                                    onClick={onConnectOpenRouter}
                                    className="kmj-ai-primary-action mt-3 min-h-11 w-full rounded-lg px-3 text-sm font-bold"
                                >
                                    {connected.has('openrouter')
                                        ? 'Add OpenRouter account'
                                        : 'Connect OpenRouter'}
                                </button>
                            </article>
                        )}
                        {supported.has('huggingface') && (
                            <article className="kmj-ai-directory-item rounded-xl border p-3">
                                <h4 className="font-bold">Hugging Face</h4>
                                <p className="text-muted-foreground mt-1 text-xs">
                                    Account authorization · inference
                                    eligibility not guaranteed
                                </p>
                                <label className="mt-2 flex items-start gap-2 text-xs">
                                    <input
                                        type="checkbox"
                                        checked={hfFree}
                                        onChange={(event) =>
                                            setHfFree(event.target.checked)
                                        }
                                    />
                                    Free account, no payment method
                                </label>
                                <button
                                    type="button"
                                    disabled={oauthBusy || !hfFree}
                                    onClick={onConnectHuggingFace}
                                    className="kmj-ai-primary-action mt-3 min-h-11 w-full rounded-lg px-3 text-sm font-bold disabled:opacity-50"
                                >
                                    {connected.has('huggingface')
                                        ? 'Reconnect Hugging Face'
                                        : 'Connect Hugging Face'}
                                </button>
                            </article>
                        )}
                    </div>
                </div>
                <div
                    className={
                        method === 'keyless' || keylessKeys.has(choice)
                            ? 'mt-4 grid gap-3 md:grid-cols-2'
                            : 'hidden'
                    }
                >
                    {supported.has('kilo-free') && (
                        <article
                            id="modelfabric-keyless-connect"
                            className="kmj-ai-directory-item rounded-xl border p-3"
                        >
                            <h3 className="font-bold">
                                Kilo Gateway · keyless
                            </h3>
                            <p className="text-muted-foreground text-xs">
                                Free public chat · 200 requests/hour per IP.
                            </p>
                            <label className="mt-2 flex items-start gap-2 text-xs">
                                <input
                                    type="checkbox"
                                    checked={
                                        kiloPublic || connected.has('kilo-free')
                                    }
                                    disabled={connected.has('kilo-free')}
                                    onChange={(event) =>
                                        setKiloPublic(event.target.checked)
                                    }
                                />
                                Public prompts only; provider terms apply.
                            </label>
                            <a
                                href="https://kilo.ai/terms"
                                target="_blank"
                                rel="noopener noreferrer"
                                className="text-xs underline"
                            >
                                Kilo terms of service
                            </a>
                            <button
                                type="button"
                                disabled={kiloDisabled}
                                onClick={onConnectKiloFree}
                                className="kmj-ai-primary-action mt-3 min-h-11 rounded-lg px-4 text-sm font-bold disabled:opacity-50"
                            >
                                {connected.has('kilo-free')
                                    ? 'Connected'
                                    : 'Connect Kilo Free'}
                            </button>
                        </article>
                    )}
                    {supported.has('horde-anonymous') && (
                        <article
                            id="modelfabric-horde-connect"
                            className="kmj-ai-directory-item rounded-xl border p-3"
                        >
                            <h4 className="font-bold">AI Horde</h4>
                            <p className="text-muted-foreground text-xs">
                                Anonymous community catalog. Inference blocked
                                pending live qualification.
                            </p>
                            <label className="mt-2 flex items-start gap-2 text-xs">
                                <input
                                    type="checkbox"
                                    checked={
                                        hordeTerms ||
                                        connected.has('horde-anonymous')
                                    }
                                    disabled={connected.has('horde-anonymous')}
                                    onChange={(event) =>
                                        setHordeTerms(event.target.checked)
                                    }
                                />
                                I accept community service terms.
                            </label>
                            <a
                                href="https://aihorde.net/terms/"
                                target="_blank"
                                rel="noopener noreferrer"
                                className="text-xs underline"
                            >
                                AI Horde terms of service
                            </a>
                            <button
                                type="button"
                                disabled={hordeDisabled}
                                onClick={onConnectHordeAnonymous}
                                className="kmj-ai-primary-action mt-3 min-h-11 rounded-lg px-4 text-sm font-bold disabled:opacity-50"
                            >
                                {connected.has('horde-anonymous')
                                    ? 'Connected'
                                    : 'Discover AI Horde'}
                            </button>
                        </article>
                    )}
                </div>
                <p className="text-muted-foreground mt-3 text-xs">
                    Discovery does not prove free inference eligibility.
                </p>
            </section>
        );
    }

    return (
        <section
            aria-labelledby="ai-quick-connect-title"
            className="kmj-ai-connect-hub rounded-2xl border p-5 sm:p-6"
        >
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p className="text-xs font-bold tracking-[0.12em] text-red-400 uppercase">
                        KMJ TECHNO · Secure provider connections
                    </p>
                    <h2
                        id="ai-quick-connect-title"
                        className="mt-1 text-xl font-black sm:text-2xl"
                    >
                        Connect an AI provider
                    </h2>
                    <p className="text-muted-foreground mt-2 max-w-3xl text-sm leading-6">
                        One-click account authorization where supported; guided
                        encrypted API-key setup with automatic free-rule seeding
                        and 80% daily/monthly quota smart-shift everywhere else.
                        No billable inference or paid fallback is activated.
                    </p>
                </div>
                <span className="kmj-ai-zero-spend inline-flex items-center gap-2 rounded-full border px-3 py-2 text-xs font-bold">
                    <ShieldCheck aria-hidden="true" className="h-4 w-4" />
                    Free-only routing enforced
                </span>
            </div>

            {supported.has('openrouter') && (
                <div className="kmj-ai-oauth-panel mt-5 flex flex-wrap items-center justify-between gap-4 rounded-2xl border p-5">
                    <div className="max-w-2xl">
                        <h3 className="flex items-center gap-2 text-lg font-bold">
                            <Zap
                                className="h-5 w-5 text-red-400"
                                aria-hidden="true"
                            />
                            OpenRouter — connect with your account
                        </h3>
                        <p className="text-muted-foreground mt-1 text-sm leading-6">
                            One click starts OpenRouter sign-in. Choose Google
                            or GitHub there; KMJ then receives an API key
                            server-side and checks the free-only model catalog
                            without sending a prompt.
                        </p>
                    </div>
                    <button
                        type="button"
                        disabled={oauthBusy}
                        onClick={onConnectOpenRouter}
                        aria-busy={oauthBusy}
                        className="kmj-ai-primary-action inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-5 py-3 text-sm font-bold disabled:cursor-wait disabled:opacity-60"
                    >
                        <LockKeyhole className="h-4 w-4" aria-hidden="true" />
                        {oauthBusy
                            ? 'Opening secure sign-in…'
                            : 'Connect OpenRouter'}
                    </button>
                </div>
            )}

            {supported.has('huggingface') && (
                <div className="kmj-ai-oauth-panel mt-4 flex flex-wrap items-center justify-between gap-4 rounded-2xl border p-5">
                    <div className="max-w-2xl">
                        <h3 className="flex items-center gap-2 text-lg font-bold">
                            <Zap
                                className="h-5 w-5 text-red-400"
                                aria-hidden="true"
                            />
                            Hugging Face — connect with your account
                        </h3>
                        <p className="text-muted-foreground mt-1 text-sm leading-6">
                            One click opens Hugging Face sign-in (no app to
                            register, no key to copy). Hugging Face documents no
                            included inference credits for Free accounts, so
                            expect no free models here unless its pricing page
                            shows one. A PRO or pay-as-you-go account could be
                            billed, so connect a Free account only.
                        </p>
                        <label className="mt-2 flex items-start gap-2 text-xs font-medium">
                            <input
                                type="checkbox"
                                className="mt-0.5"
                                checked={hfFree}
                                onChange={(e) => setHfFree(e.target.checked)}
                            />
                            This Hugging Face account is a Free account with no
                            payment method.
                        </label>
                    </div>
                    <button
                        type="button"
                        disabled={oauthBusy || !hfFree}
                        onClick={onConnectHuggingFace}
                        className="kmj-ai-primary-action inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-5 py-3 text-sm font-bold disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        <LockKeyhole className="h-4 w-4" aria-hidden="true" />
                        Connect Hugging Face
                    </button>
                </div>
            )}

            <div className="mt-5">
                <h3 className="text-base font-bold">
                    Other providers — guided key connection
                </h3>
                <p className="text-muted-foreground mt-1 text-sm">
                    These providers require their own key. The official
                    dashboard opens in a new tab and the KMJ connection form is
                    prepared below; the key is never read automatically from the
                    browser.
                </p>
                <div className="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {guides
                        .filter((guide) => supported.has(guide.key))
                        .map((guide) => {
                            const provider = presets.find(
                                (preset) => preset.key === guide.key,
                            );
                            return (
                                <article
                                    key={guide.key}
                                    className="kmj-ai-key-card flex flex-col rounded-xl border p-4"
                                    data-selected={
                                        selectedPreset === guide.key
                                            ? 'true'
                                            : undefined
                                    }
                                >
                                    <h4 className="font-bold">
                                        {provider?.label}
                                    </h4>
                                    <p className="text-muted-foreground mt-1 flex-1 text-sm leading-6">
                                        {guide.helper}
                                    </p>
                                    {selectedPreset === guide.key && (
                                        <p
                                            className="kmj-ai-selected-hint mt-2 text-sm"
                                            role="status"
                                        >
                                            Selected · Finish the secure
                                            connection below
                                        </p>
                                    )}
                                    <a
                                        href={guide.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        onClick={() =>
                                            onChooseKeyProvider(guide.key)
                                        }
                                        className="mt-4 inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border px-3 text-sm font-semibold"
                                    >
                                        <KeyRound
                                            className="h-4 w-4"
                                            aria-hidden="true"
                                        />
                                        Connect {guide.title}
                                        <ExternalLink
                                            className="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                    </a>
                                </article>
                            );
                        })}
                </div>
            </div>
        </section>
    );
}
