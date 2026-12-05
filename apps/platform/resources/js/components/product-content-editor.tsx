import { useRef, useState, useSyncExternalStore } from 'react';
import { ImagePlus, Sparkles, Upload } from 'lucide-react';
import {
    createSingleFlightGate,
    createCloudCooldown,
    normalizeRetryAfter,
} from '@/lib/single-flight-gate.mjs';

const textCooldown = createCloudCooldown();
const serverCooldownSnapshot = () => 0;
export function useCloudTextCooldown() {
    return useSyncExternalStore(
        textCooldown.subscribe,
        textCooldown.remaining,
        serverCooldownSnapshot,
    );
}

export type ProductContent = {
    offering_type?: 'product' | 'service';
    headline: string;
    description: string;
    features: string[];
    faqs: { question: string; answer: string }[];
    photo_prompt: string;
    banner_prompt: string;
    banner_path: string;
    image_alt: string;
};
export type GenerationConfiguration = {
    text_configured: boolean;
    image_configured: boolean;
    modelfabric_enabled?: boolean;
};
export const emptyProductContent = (): ProductContent => ({
    headline: '',
    description: '',
    features: [],
    faqs: [],
    photo_prompt: '',
    banner_prompt: '',
    banner_path: '',
    image_alt: '',
});

type Draft = Pick<
    ProductContent,
    | 'headline'
    | 'description'
    | 'features'
    | 'faqs'
    | 'photo_prompt'
    | 'banner_prompt'
> & { summary: string; suggested_name: string };

export async function studioRequest(
    path: string,
    body: FormData | Record<string, string>,
) {
    const cloudText =
        path === '/operator/products/draft' ||
        (path === '/operator/products/from-brief' &&
            !(body instanceof FormData) &&
            body.local_only !== '1');
    if (cloudText && textCooldown.remaining() > 0)
        throw new Error(
            'The free provider is cooling down. Your fields are preserved; wait for the countdown or use the offline draft.',
        );
    const csrf = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='))
        ?.split('=')
        .slice(1)
        .join('=');
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    if (csrf) headers['X-XSRF-TOKEN'] = decodeURIComponent(csrf);
    if (!(body instanceof FormData))
        headers['Content-Type'] = 'application/json';
    const response = await fetch(path, {
        method: 'POST',
        credentials: 'same-origin',
        headers,
        body: body instanceof FormData ? body : JSON.stringify(body),
        redirect: 'error',
    });
    const result = await response.json().catch(() => null);
    if (!response.ok) {
        if (response.status === 429 && cloudText) {
            textCooldown.defer(
                normalizeRetryAfter(
                    result?.retry_after,
                    normalizeRetryAfter(response.headers.get('Retry-After')),
                ),
            );
        }
        if (response.status === 423)
            throw new Error(
                'Confirm your password again, then retry. Your draft is still here.',
            );
        if (response.status === 419 || response.status === 401)
            throw new Error(
                'Your session expired. Save your draft locally before signing in again.',
            );
        throw new Error(
            result?.message ||
                'The request failed. Your current product has not changed.',
        );
    }
    return result;
}

export default function ProductContentEditor({
    name,
    category,
    summary,
    imagePath,
    content,
    generation,
    onContent,
    onImage,
    onDraft,
    onSuggestedName,
    onBusy,
}: {
    name: string;
    category: string;
    summary: string;
    imagePath: string;
    content: ProductContent;
    generation?: GenerationConfiguration;
    onContent: (content: ProductContent) => void;
    onImage: (path: string) => void;
    onDraft: (summary: string, content: ProductContent) => void;
    onSuggestedName?: (name: string) => void;
    onBusy: (busy: boolean) => void;
}) {
    const identity = useRef({ name, category });
    identity.current = { name, category };
    const latestContent = useRef(content);
    latestContent.current = content;
    const latestImagePath = useRef(imagePath);
    latestImagePath.current = imagePath;
    const latestSummary = useRef(summary);
    latestSummary.current = summary;
    const manualEditRevision = useRef(0);
    const [facts, setFacts] = useState('');
    const [publicFactsConfirmed, setPublicFactsConfirmed] = useState(false);
    const latestFacts = useRef(facts);
    latestFacts.current = facts;
    const [busy, setBusy] = useState(false);
    const retrySeconds = useCloudTextCooldown();
    const requestGate = useRef(createSingleFlightGate());
    const [notice, setNotice] = useState('');
    const [suggestedName, setSuggestedName] = useState('');
    const [suggestionFor, setSuggestionFor] = useState<{
        name: string;
        category: string;
        facts: string;
    } | null>(null);
    const field = 'bg-background w-full rounded-lg border px-3 py-2 text-sm';
    const set = <K extends keyof ProductContent>(
        key: K,
        value: ProductContent[K],
    ) => {
        manualEditRevision.current += 1;
        onContent({ ...latestContent.current, [key]: value });
    };
    const run = async (action: () => Promise<void>) => {
        // React state updates are async: a ref-backed gate prevents two
        // clicks from starting overlapping AI/media requests in one frame.
        if (!requestGate.current.enter()) return;
        setBusy(true);
        onBusy(true);
        setNotice('');
        try {
            await action();
        } catch (error) {
            setNotice(
                error instanceof Error ? error.message : 'Request failed.',
            );
        } finally {
            requestGate.current.leave();
            setBusy(false);
            onBusy(false);
        }
    };
    const generate = () =>
        run(async () => {
            const requested = { name, category };
            const originalRevision = manualEditRevision.current;
            const originalFacts = facts;
            const originalSummary = summary;
            const result = await studioRequest('/operator/products/draft', {
                name,
                category,
                context: facts || summary,
                public_facts_confirmed: publicFactsConfirmed ? '1' : '0',
            });
            if (
                identity.current.name !== requested.name ||
                identity.current.category !== requested.category
            )
                throw new Error(
                    'The title or category changed. Generate again for the current item.',
                );
            if (
                manualEditRevision.current !== originalRevision ||
                latestFacts.current !== originalFacts ||
                latestSummary.current !== originalSummary
            )
                throw new Error(
                    'You edited the product while AI was generating. The older response was discarded to protect your work. Generate again for the current facts.',
                );
            const {
                summary: nextSummary,
                suggested_name: candidate,
                ...next
            } = result.draft as Draft;
            setSuggestedName(
                candidate.trim() !== name.trim() ? candidate.trim() : '',
            );
            setSuggestionFor({
                ...requested,
                facts: originalFacts,
            });
            onDraft(nextSummary, {
                ...latestContent.current,
                ...next,
                image_alt: latestContent.current.image_alt || name,
            });
            if (generation?.modelfabric_enabled) setPublicFactsConfirmed(false);
            setNotice(
                'AI content filled into the form. Review any suggested name separately; nothing is saved yet.',
            );
        });
    const media = (variant: 'photo' | 'banner', file?: File) =>
        run(async () => {
            const requested = { ...identity.current };
            const requestedContent = latestContent.current;
            const requestedPrompt =
                variant === 'photo'
                    ? requestedContent.photo_prompt
                    : requestedContent.banner_prompt;
            const requestedPath =
                variant === 'photo'
                    ? latestImagePath.current
                    : requestedContent.banner_path;
            const data = new FormData();
            data.append('variant', variant);
            if (file) data.append('image', file);
            else data.append('prompt', requestedPrompt);
            const result = await studioRequest(
                '/operator/products/media',
                data,
            );
            const currentPath =
                variant === 'photo'
                    ? latestImagePath.current
                    : latestContent.current.banner_path;
            const currentPrompt =
                variant === 'photo'
                    ? latestContent.current.photo_prompt
                    : latestContent.current.banner_prompt;
            if (
                identity.current.name !== requested.name ||
                identity.current.category !== requested.category ||
                currentPath !== requestedPath ||
                (!file && currentPrompt !== requestedPrompt)
            )
                throw new Error(
                    'The product or artwork prompt changed while preparing this image. The older result was not attached; your current form is unchanged.',
                );
            if (variant === 'photo') onImage(result.path);
            else set('banner_path', result.path);
            setNotice(
                `${file ? 'Uploaded artwork' : 'Cloud AI artwork'} is ready to preview. Save the product to attach it.`,
            );
        });

    let textRouteStatus =
        'Free cloud key not configured. Manual editing remains available.';
    if (generation?.modelfabric_enabled) {
        textRouteStatus =
            'No eligible verified-free ModelFabric text route. Manual editing remains available.';
        if (generation.text_configured) {
            textRouteStatus =
                'A ModelFabric free route has current policy evidence. Account, quota and billed cost are rechecked on each request.';
        }
    } else if (generation?.text_configured) {
        textRouteStatus =
            'Free cloud test route configured; live zero-price evidence is checked on each request.';
    }

    return (
        <section
            aria-label="Product content and artwork"
            className="grid min-w-0 gap-5 rounded-xl border border-white/10 bg-black/10 p-4"
        >
            <div>
                <h3 className="flex items-center gap-2 text-base font-bold">
                    <Sparkles className="size-4 text-red-500" /> Product content
                    studio
                </h3>
                <p className="text-muted-foreground mt-1 text-xs leading-5">
                    Write and upload manually, or use a configured verified-free
                    cloud AI route. Generated content stays unsaved until you
                    review and save it.
                </p>
            </div>
            <label className="grid gap-2 text-xs font-semibold">
                Public product facts for cloud drafting
                <textarea
                    className={field}
                    rows={3}
                    maxLength={8000}
                    value={facts}
                    onChange={(event) => {
                        setFacts(event.target.value);
                        setPublicFactsConfirmed(false);
                    }}
                    placeholder="Intended users, actual features, supported platforms and limitations. These facts are sent to the cloud provider. Do not enter secrets or private customer data."
                />
            </label>
            {generation?.modelfabric_enabled && (
                <label className="flex items-start gap-2 text-xs">
                    <input
                        type="checkbox"
                        checked={publicFactsConfirmed}
                        disabled={busy}
                        onChange={(event) =>
                            setPublicFactsConfirmed(event.target.checked)
                        }
                        className="mt-1"
                    />
                    <span>
                        I confirm these are public product facts and approve
                        ModelFabric verified-free cloud processing. No secrets,
                        private source or customer data.
                    </span>
                </label>
            )}
            <div className="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    onClick={generate}
                    disabled={
                        busy ||
                        retrySeconds > 0 ||
                        name.trim().length < 2 ||
                        !generation?.text_configured ||
                        (generation?.modelfabric_enabled === true &&
                            !publicFactsConfirmed)
                    }
                    className="inline-flex min-h-11 items-center gap-2 rounded-lg bg-red-600 px-4 text-xs font-bold text-white disabled:opacity-50"
                >
                    <Sparkles className="size-4" />
                    {busy
                        ? 'Preparing…'
                        : retrySeconds > 0
                          ? `Retry AI in ${retrySeconds}s`
                          : 'AI fill all content fields'}
                </button>
                <span className="text-muted-foreground text-xs">
                    {textRouteStatus}
                </span>
            </div>
            {notice && (
                <p
                    role="status"
                    className="rounded-lg border border-red-500/30 p-3 text-sm"
                >
                    {notice}
                </p>
            )}
            {suggestedName &&
                suggestionFor?.name === name &&
                suggestionFor?.category === category &&
                suggestionFor?.facts === facts && (
                    <div className="flex flex-wrap items-center gap-3 rounded-lg border border-red-500/30 p-3 text-xs">
                        <span>
                            Suggested product name:{' '}
                            <strong>{suggestedName}</strong>
                        </span>
                        <button
                            type="button"
                            className="rounded-lg border border-red-500/40 px-3 py-2 font-bold"
                            onClick={() => {
                                if (
                                    identity.current.name !==
                                        suggestionFor?.name ||
                                    identity.current.category !==
                                        suggestionFor?.category ||
                                    latestFacts.current !== suggestionFor?.facts
                                ) {
                                    setSuggestedName('');
                                    setNotice(
                                        'The product facts changed. Generate a new name suggestion.',
                                    );
                                    return;
                                }
                                onSuggestedName?.(suggestedName);
                                setSuggestedName('');
                                setNotice(
                                    'Suggested name applied to your form. Review the catalog URL before saving.',
                                );
                            }}
                            disabled={!onSuggestedName || busy}
                        >
                            Use suggested name
                        </button>
                        <button
                            type="button"
                            className="text-muted-foreground underline"
                            onClick={() => setSuggestedName('')}
                        >
                            Keep current name
                        </button>
                    </div>
                )}
            <label className="grid gap-2 text-xs font-semibold">
                Product headline
                <input
                    className={field}
                    maxLength={200}
                    value={content.headline}
                    onChange={(event) => set('headline', event.target.value)}
                />
            </label>
            <label className="grid gap-2 text-xs font-semibold">
                Full product description
                <textarea
                    className={field}
                    rows={7}
                    maxLength={20000}
                    value={content.description}
                    onChange={(event) => set('description', event.target.value)}
                />
            </label>
            <label className="grid gap-2 text-xs font-semibold">
                Features — one per line, up to 12
                <textarea
                    className={field}
                    rows={5}
                    value={content.features.join('\n')}
                    onChange={(event) =>
                        set('features', event.target.value.split('\n'))
                    }
                />
            </label>
            <div className="grid gap-3">
                <h4 className="text-sm font-bold">Product FAQs</h4>
                {content.faqs.map((faq, index) => (
                    <div
                        key={index}
                        className="grid gap-2 rounded-lg border p-3"
                    >
                        <label className="grid gap-1 text-xs">
                            Question {index + 1}
                            <input
                                className={field}
                                maxLength={300}
                                value={faq.question}
                                onChange={(event) =>
                                    set(
                                        'faqs',
                                        content.faqs.map((item, i) =>
                                            i === index
                                                ? {
                                                      ...item,
                                                      question:
                                                          event.target.value,
                                                  }
                                                : item,
                                        ),
                                    )
                                }
                            />
                        </label>
                        <label className="grid gap-1 text-xs">
                            Answer {index + 1}
                            <textarea
                                className={field}
                                maxLength={2000}
                                value={faq.answer}
                                onChange={(event) =>
                                    set(
                                        'faqs',
                                        content.faqs.map((item, i) =>
                                            i === index
                                                ? {
                                                      ...item,
                                                      answer: event.target
                                                          .value,
                                                  }
                                                : item,
                                        ),
                                    )
                                }
                            />
                        </label>
                        <button
                            type="button"
                            className="justify-self-start text-xs text-red-400"
                            onClick={() =>
                                set(
                                    'faqs',
                                    content.faqs.filter((_, i) => i !== index),
                                )
                            }
                        >
                            Remove question {index + 1}
                        </button>
                    </div>
                ))}
                <button
                    type="button"
                    className="min-h-10 justify-self-start rounded-lg border px-3 text-xs"
                    disabled={content.faqs.length >= 8}
                    onClick={() =>
                        set('faqs', [
                            ...content.faqs,
                            { question: '', answer: '' },
                        ])
                    }
                >
                    Add FAQ
                </button>
            </div>
            <div className="grid gap-4 md:grid-cols-2">
                {(['photo', 'banner'] as const).map((variant) => {
                    const path =
                        variant === 'photo' ? imagePath : content.banner_path;
                    const prompt =
                        variant === 'photo'
                            ? content.photo_prompt
                            : content.banner_prompt;
                    const usingBrandFallback =
                        path?.startsWith('/assets/brand/');
                    return (
                        <section
                            key={variant}
                            aria-label={`Product ${variant}`}
                            className="grid content-start gap-3 rounded-xl border p-3"
                        >
                            <h4 className="flex items-center gap-2 text-sm font-bold">
                                <ImagePlus className="size-4" />
                                {variant === 'photo'
                                    ? 'Product photo'
                                    : 'Wide banner'}
                            </h4>
                            {path && (
                                <img
                                    src={path}
                                    alt={
                                        usingBrandFallback
                                            ? `KMJ TECHNO placeholder artwork for ${name}`
                                            : variant === 'photo'
                                              ? content.image_alt ||
                                                `${name} product photo preview`
                                              : `${name} wide banner preview`
                                    }
                                    className={
                                        variant === 'banner'
                                            ? 'aspect-video w-full rounded-lg border object-cover'
                                            : 'aspect-video w-full rounded-lg border object-contain'
                                    }
                                />
                            )}
                            {usingBrandFallback && (
                                <p className="text-muted-foreground text-xs">
                                    KMJ brand fallback — not generated product
                                    artwork. Use an original upload or a
                                    verified-free image route.
                                </p>
                            )}
                            <label className="grid gap-1 text-xs">
                                {variant} prompt
                                <textarea
                                    className={field}
                                    maxLength={2000}
                                    rows={3}
                                    value={prompt}
                                    onChange={(event) =>
                                        set(
                                            variant === 'photo'
                                                ? 'photo_prompt'
                                                : 'banner_prompt',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="flex min-h-11 min-w-0 cursor-pointer flex-wrap items-center gap-2 rounded-lg border px-3 text-xs">
                                <Upload className="size-4" />
                                Upload PNG, JPEG or WebP
                                <input
                                    type="file"
                                    className="max-w-full min-w-0 text-xs"
                                    accept="image/png,image/jpeg,image/webp"
                                    disabled={busy}
                                    onChange={(event) => {
                                        const file = event.target.files?.[0];
                                        if (file) {
                                            if (file.size > 8 * 1024 * 1024)
                                                setNotice(
                                                    'Choose an image of 8 MB or smaller.',
                                                );
                                            else void media(variant, file);
                                        }
                                        event.target.value = '';
                                    }}
                                />
                            </label>
                            <button
                                type="button"
                                className="min-h-11 rounded-lg border border-red-500/40 px-3 text-xs font-bold disabled:opacity-50"
                                disabled={
                                    busy ||
                                    !generation?.image_configured ||
                                    prompt.trim().length < 8
                                }
                                onClick={() => media(variant)}
                            >
                                Generate {variant} with cloud AI
                            </button>
                            {path && (
                                <button
                                    type="button"
                                    className="justify-self-start text-xs text-red-400"
                                    onClick={() =>
                                        variant === 'photo'
                                            ? onImage('')
                                            : set('banner_path', '')
                                    }
                                >
                                    Remove {variant} from form
                                </button>
                            )}
                        </section>
                    );
                })}
            </div>
            {(imagePath?.startsWith('/assets/brand/') ||
                content.banner_path?.startsWith('/assets/brand/')) && (
                <p
                    className="rounded-lg border border-amber-500/25 p-3 text-xs text-amber-200"
                    role="status"
                >
                    Artwork incomplete: the shared KMJ brand card is a
                    placeholder, not a product-specific photo or banner. Review
                    an original product image (photo) and a separate wide 16:9
                    composition (banner) before publication.
                </p>
            )}
            {!generation?.image_configured && (
                <p className="text-muted-foreground text-xs">
                    Cloud image generation stays disabled until an independently
                    verified-free ModelFabric image route is qualified. Original
                    image upload remains available; no paid or local AI fallback.
                </p>
            )}
            <label className="grid gap-2 text-xs font-semibold">
                Artwork alt text
                <input
                    className={field}
                    maxLength={300}
                    value={content.image_alt}
                    onChange={(event) => set('image_alt', event.target.value)}
                />
            </label>
            <p className="text-muted-foreground text-xs leading-5">
                GEO/SEO uses the existing Main Platform pipeline: reviewed
                title, summary, canonical product URL and artwork feed public
                metadata automatically. Hidden products stay out of the public
                catalog; staging stays noindex.
            </p>
        </section>
    );
}
