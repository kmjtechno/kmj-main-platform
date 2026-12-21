import {
    Blocks,
    Boxes,
    Clapperboard,
    Cloud,
    CodeXml,
    Film,
    Globe,
    KeyRound,
    Laptop,
    Monitor,
    MonitorPlay,
    PanelsTopLeft,
    Projector,
    ScanLine,
    Terminal,
    UserRoundCheck,
} from 'lucide-react';
import { useState } from 'react';
import { productImageForSlug } from '@/lib/product-image-identity';
import './catalog-media.css';

const symbols: Record<string, typeof Cloud> = {
    'kmj-cloudos': Cloud,
    'kmj-calibration-pro': ScanLine,
    'kmj-omnidesk': Monitor,
    'kmj-cinema-platform': Projector,
    'kmj-360-dome': Globe,
    'kmj-cinema-player': MonitorPlay,
    'kmj-immersive-cinema-suite': Film,
    'kmj-licensing-hub': KeyRound,
    'kmj-codebridge': Blocks,
    'kmj-forge': CodeXml,
    'kmj-agent': Terminal,
    'kmj-connect': UserRoundCheck,
    'kmj-cloud-nexus': Laptop,
    'kmj-autonomous-cloud-ide': PanelsTopLeft,
    'kmj-creative-studio': Clapperboard,
};

export function ProductSymbol({ slug }: { slug: string }) {
    const Icon = (Object.hasOwn(symbols, slug) ? symbols[slug] : null) ?? Boxes;
    const [failed, setFailed] = useState(false);

    if (slug === 'kmj-codebridge' && !failed) {
        return (
            <img
                src="/assets/products/kmj-codebridge-locked.png"
                alt=""
                width={64}
                height={64}
                className="size-[1em] object-contain"
                onError={() => setFailed(true)}
            />
        );
    }

    return <Icon size="1em" strokeWidth={1.45} aria-hidden="true" />;
}

type Item = {
    slug: string;
    name: string;
    design_preview?: string | null;
    image_path?: string | null;
    content?: { image_alt?: string };
};

// Only accept a matching product asset or a published catalog upload.
function ownerImage(product: Item) {
    const path = product.image_path;
    if (
        path &&
        /^\/product-artwork\/[0-9a-f-]{36}\.(?:webp|png|jpg)$/.test(path)
    ) {
        return path;
    }
    return productImageForSlug(product.slug, path) ?? undefined;
}

export function catalogImage(product: Item) {
    return ownerImage(product) || product.design_preview || undefined;
}

export default function CatalogMedia({
    product,
    eager = false,
}: {
    product: Item;
    eager?: boolean;
}) {
    const [failed, setFailed] = useState<string[]>([]);
    const owner = ownerImage(product);
    const src = [owner, product.design_preview].find((url): url is string =>
        Boolean(url && !failed.includes(url)),
    );
    const preview = src && src === product.design_preview;
    const alt = preview
        ? product.name + ' design preview'
        : product.content?.image_alt || product.name;

    return (
        <div>
            <div className="kmj-catalog-media">
                {src ? (
                    <img
                        className="absolute inset-0 size-full object-contain"
                        alt={alt}
                        loading={eager ? 'eager' : 'lazy'}
                        fetchPriority={eager ? 'high' : 'auto'}
                        decoding="async"
                        src={src}
                        onError={() => setFailed((urls) => [...urls, src])}
                    />
                ) : (
                    <div aria-hidden="true" className="kmj-product-symbol">
                        <ProductSymbol slug={product.slug} />
                    </div>
                )}
            </div>
            {preview && (
                <p className="px-4 py-2 text-xs leading-5 text-white/70">
                    Design preview · Illustrative data
                </p>
            )}
            {eager && src && (
                <a
                    href={src}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex min-h-11 items-center px-4 text-sm font-semibold underline underline-offset-4"
                >
                    View full image (new tab)
                </a>
            )}
        </div>
    );
}

export function ConnectionExample() {
    const [relay, setRelay] = useState(false);
    return (
        <aside className="rounded-3xl border border-white/15 bg-black p-6">
            <h3 className="text-lg font-bold">
                How a support session connects
            </h3>
            <p className="mt-1 text-sm text-white/70">
                Illustrative network paths · No connection is made
            </p>
            <div
                className="mt-5 flex gap-2"
                role="group"
                aria-label="Connection path"
            >
                {['Direct', 'Via relay'].map((label, index) => (
                    <button
                        key={label}
                        type="button"
                        aria-pressed={relay === Boolean(index)}
                        className="min-h-11 rounded-full border border-white/20 px-5 font-semibold aria-pressed:bg-red-700"
                        onClick={() => setRelay(Boolean(index))}
                    >
                        {label}
                    </button>
                ))}
            </div>
            <div
                aria-hidden="true"
                key={String(relay)}
                className="my-7 flex items-center text-red-400"
            >
                <Monitor size={32} />
                <i className="kmj-signal" />
                {relay && (
                    <>
                        <Globe size={32} />
                        <i className="kmj-signal" />
                    </>
                )}
                <Laptop size={32} />
            </div>
            <p aria-live="polite" className="text-sm leading-6 text-white/85">
                {relay
                    ? 'If the network prevents a direct link, a relay can forward traffic between the two computers. Include the relay path in your bandwidth tests.'
                    : 'With consent and a compatible network, the technician and the remote computer can exchange session data directly.'}
            </p>
        </aside>
    );
}
