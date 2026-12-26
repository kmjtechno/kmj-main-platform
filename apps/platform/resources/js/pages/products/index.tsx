import { Link } from '@inertiajs/react';
import { useMemo, useRef, useState } from 'react';
import { ArrowRight, Search } from 'lucide-react';
import PublicSeo from '@/components/public-seo';
import PublicSiteFooter from '@/components/public-site-footer';
import PublicSiteHeader from '@/components/public-site-header';
import CatalogMedia, {
    ProductSymbol,
} from '@/components/products/catalog-media';
import { priceLines, type ProductPrices } from '@/lib/price-labels';
import { compareProductCategories } from '@/lib/product-category-order.mjs';

const categoryDescriptions: Record<string, string> = {
    'Cloud & Infrastructure': 'Cloud platforms and connected infrastructure.',
    'Industrial & Calibration':
        'Calibration and visualisation tools for immersive environments.',
    'Cinema & Immersive': 'Cinema, playback and immersive experience systems.',
    'Business & Platform':
        'Secure access, licensing and connected business products.',
    'Developer & AI': 'Tools for software development with AI.',
    'Platform & Infrastructure': 'Cloud and engineering platforms.',
    'Engineering & Automation':
        'Tools for building, testing and running software.',
    'Calibration & Vision Systems':
        'Projector and camera calibration for immersive spaces.',
    'Secure Access & Connectivity': 'Remote access and secure connections.',
    'Commerce & Licensing': 'Software licences, plans and product access.',
    'Media & Immersive Experience':
        'Cinema, dome, playback and creative products.',
};

type Product = {
    slug: string;
    name: string;
    lifecycle: string;
    lifecycle_label: string;
    use_case?: { audience: string; example: string } | null;
    purchase_enabled: boolean;
    eyebrow: string;
    headline: string;
    summary: string;
    buyer_question?: string | null;
    design_preview?: string | null;
    image_path?: string | null;
    category: string;
    variants?: string[];
};

function priceTeaser(product: Product, pricing?: ProductPrices | null) {
    const plan = pricing?.plans[0];

    if (!plan) {
        return null;
    }

    const label = product.purchase_enabled ? '' : 'Planned price: ';

    return `${label}${plan.name} · ${priceLines(plan)[0]}`;
}

const audienceClass =
    'border-l border-white/20 pl-2 tracking-normal text-white/80 normal-case';
const shortcutClass =
    'group flex min-w-0 flex-1 flex-col justify-between gap-3 rounded-2xl border border-white/15 bg-gradient-to-br from-white/[0.08] to-transparent p-4 transition-colors hover:border-[#ff8087] focus-visible:outline-2 focus-visible:outline-white max-lg:last:odd:col-span-2';
const shortcutArrow =
    'size-4 shrink-0 text-[#ff8087] motion-safe:transition-transform motion-safe:group-hover:translate-x-1';
const cardAction =
    'inline-flex min-h-11 items-center gap-2 rounded-xl bg-[#c1121f] px-5 text-sm font-black text-white after:absolute after:inset-0 hover:bg-[#a50f1a] focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white';

const catalogIntro =
    'Compare cloud plans, AI coding tools, remote desktop software and immersive cinema systems. Check availability or explore a demo.';

const flagshipSlugs = [
    'kmj-cloudos',
    'kmj-calibration-pro',
    'kmj-cinema-platform',
    'kmj-360-dome',
    'kmj-omnidesk',
];

/* Fill every row on wide screens, so a category never ends in an empty gap. */
function cardSpan(index: number, total: number) {
    if (total === 1) {
        return 'md:col-span-2 lg:col-span-6 lg:flex-row';
    }

    const halves = total === 4 || total % 3 === 1 ? 4 : total % 3 === 2 ? 2 : 0;
    const oddLast = total % 2 === 1 && index === total - 1;

    return (
        (index >= total - halves ? 'lg:col-span-3' : 'lg:col-span-2') +
        (oddLast ? ' md:col-span-2' : '')
    );
}

function ProductCard({
    product,
    pricing,
    span = '',
    wide = false,
}: {
    product: Product;
    pricing?: ProductPrices | null;
    span?: string;
    wide?: boolean;
}) {
    const price = priceTeaser(product, pricing);

    return (
        <li
            className={
                'kmj-card group relative flex min-w-0 flex-col overflow-hidden rounded-[1.75rem] ' +
                span
            }
        >
            <div
                className={
                    'overflow-hidden ' +
                    (wide ? 'lg:w-[56%] lg:shrink-0' : 'w-full')
                }
            >
                <CatalogMedia product={product} />
            </div>
            <div className="flex flex-1 flex-col p-6 sm:p-8">
                <p className="inline-flex flex-wrap items-center gap-2 text-[11px] font-black tracking-[0.14em] text-white/72 uppercase">
                    <span
                        aria-hidden="true"
                        className={
                            'h-1.5 w-1.5 rounded-full ' +
                            (product.purchase_enabled
                                ? 'bg-emerald-400'
                                : 'bg-amber-300')
                        }
                    />
                    {product.lifecycle_label}
                    {product.use_case && (
                        <span className={audienceClass}>
                            {product.use_case.audience}
                        </span>
                    )}
                </p>
                <h3 className="mt-3 text-2xl font-black tracking-[-0.03em] sm:text-[1.75rem]">
                    {product.name}
                </h3>
                <p className="mt-3 max-w-lg text-base leading-7 text-white/80">
                    {product.headline}
                </p>
                {product.buyer_question && (
                    <p className="mt-4 flex gap-3 border-t border-white/10 pt-4 text-sm leading-6 text-white/85">
                        <ArrowRight
                            aria-hidden="true"
                            className="mt-1 size-4 shrink-0 text-red-400 motion-safe:transition-transform motion-safe:group-hover:translate-x-1"
                        />
                        {product.buyer_question}
                    </p>
                )}
                {product.variants && product.variants.length > 0 && (
                    <p className="mt-3 text-xs font-bold text-[#ff8087]">
                        {product.variants.join(' · ')}
                    </p>
                )}
                <div className="mt-auto pt-6">
                    {price && (
                        <p className="mb-4 border-t border-white/[0.09] pt-4 text-xs font-bold text-white/72">
                            {price}
                        </p>
                    )}
                    {/* The stretched link makes the whole card clickable. */}
                    <Link
                        href={'/products/' + product.slug}
                        className={cardAction}
                    >
                        {product.purchase_enabled
                            ? 'Explore access options'
                            : 'View product'}
                        <span className="sr-only">: {product.name}</span>
                        <ArrowRight aria-hidden="true" className="h-4 w-4" />
                    </Link>
                </div>
            </div>
        </li>
    );
}

export default function ProductsIndex({
    products,
    pricing = {},
}: {
    products: Product[];
    pricing?: Record<string, ProductPrices | null>;
}) {
    const searchInput = useRef<HTMLInputElement>(null);
    const [query, setQuery] = useState('');
    const [lifecycle, setLifecycle] = useState('all');
    const availableCount = products.filter(
        (product) => product.purchase_enabled,
    ).length;
    const lifecycleOptions = [
        ...new Set(products.map((product) => product.lifecycle_label)),
    ];
    const browsing = query.trim() === '' && lifecycle === 'all';
    const flagships = flagshipSlugs.flatMap((slug) =>
        products.filter((product) => product.slug === slug),
    );
    const areaCount = new Set(products.map((product) => product.category)).size;
    const catalogStats = `${products.length} products · ${areaCount} areas · ${availableCount} available now`;
    const categories = useMemo(() => {
        const normalizedQuery = query.trim().toLowerCase();
        const matches = products
            .filter(
                (product) =>
                    !(browsing && flagshipSlugs.includes(product.slug)) &&
                    (lifecycle === 'all' ||
                        product.lifecycle_label === lifecycle) &&
                    [
                        product.name,
                        product.eyebrow,
                        product.headline,
                        product.summary,
                        product.buyer_question,
                        product.category,
                        product.use_case?.audience,
                        product.use_case?.example,
                        product.variants?.join(' '),
                        product.slug === 'kmj-omnidesk'
                            ? 'remote desktop remote support omni desk windows'
                            : '',
                    ]
                        .join(' ')
                        .toLowerCase()
                        .includes(normalizedQuery),
            )
            .sort((left, right) =>
                compareProductCategories(left.category, right.category),
            );

        return [...new Set(matches.map((product) => product.category))].map(
            (name) => ({
                name,
                products: matches.filter(
                    (product) => product.category === name,
                ),
            }),
        );
    }, [browsing, lifecycle, products, query]);
    const resultCount = categories.reduce(
        (sum, group) => sum + group.products.length,
        0,
    );
    const noMatches = !browsing && categories.length === 0;

    return (
        <>
            <PublicSeo
                title="Cloud, AI, Remote Desktop & Cinema Software | KMJ TECHNO"
                description="Compare KMJ cloud services, AI coding tools, remote desktop software, projector calibration and cinema systems. Check availability, demos and pricing."
                path="/products"
                structuredData={[
                    {
                        '@context': 'https://schema.org',
                        '@type': 'CollectionPage',
                        name: 'KMJ TECHNO Products',
                    },
                    {
                        '@context': 'https://schema.org',
                        '@type': 'ItemList',
                        itemListElement: products.map((product, index) => ({
                            '@type': 'ListItem',
                            position: index + 1,
                            name: product.name,
                            url:
                                'https://kmjtechno.com/products/' +
                                product.slug,
                        })),
                    },
                    {
                        '@context': 'https://schema.org',
                        '@type': 'BreadcrumbList',
                        itemListElement: [
                            {
                                '@type': 'ListItem',
                                position: 1,
                                name: 'Home',
                                item: 'https://kmjtechno.com/',
                            },
                            {
                                '@type': 'ListItem',
                                position: 2,
                                name: 'Products',
                                item: 'https://kmjtechno.com/products',
                            },
                        ],
                    },
                ]}
            />

            <div className="kmj-public-page kmj-catalog min-h-screen overflow-x-clip bg-[#030b10] text-white selection:bg-[#c8102e] selection:text-white">
                <PublicSiteHeader />

                <main id="main-content">
                    <section className="kmj-hero relative isolate">
                        <div
                            aria-hidden="true"
                            className="kmj-hero-glow pointer-events-none absolute inset-0 -z-10"
                        />
                        <div className="kmj-rise mx-auto w-full max-w-[1440px] px-5 pt-12 pb-10 text-center sm:px-8 sm:pt-16">
                            <p className="text-[11px] font-black tracking-[0.34em] text-[#ff6a72] uppercase">
                                KMJ TECHNO products
                            </p>
                            <h1 className="mx-auto mt-6 max-w-6xl font-black text-balance">
                                Software for{' '}
                                <span className="kmj-shine">
                                    business and engineering.
                                </span>
                            </h1>
                            <p className="mx-auto mt-6 max-w-2xl text-base leading-7 text-white/75 sm:text-lg sm:leading-8">
                                {catalogIntro}
                            </p>
                            <a
                                className="mt-6 inline-flex min-h-12 items-center gap-2 rounded-xl bg-[#c1121f] px-6 py-3 font-bold text-white hover:bg-[#a50f1a]"
                                href="/contact-sales?source=products"
                            >
                                Discuss a project
                                <ArrowRight
                                    aria-hidden="true"
                                    className="h-4 w-4"
                                />
                            </a>
                            <Link
                                className="mx-3 mt-4 inline-flex min-h-12 items-center gap-2 rounded-xl border border-white/25 px-6 font-bold hover:border-red-400"
                                href="/projects"
                            >
                                Explore project guides
                                <ArrowRight aria-hidden="true" size={16} />
                            </Link>
                            <a
                                className="mt-4 inline-block px-3 py-3 font-bold text-white underline"
                                href="/digital-services"
                            >
                                Digital services and free sitemap check
                            </a>
                            <nav
                                aria-label="Featured product shortcuts"
                                className="mx-auto mt-8 grid max-w-6xl grid-cols-2 gap-2 text-left lg:flex"
                            >
                                {flagships.map((product) => (
                                    <Link
                                        key={product.slug}
                                        href={'/products/' + product.slug}
                                        className={shortcutClass}
                                    >
                                        <span className="text-3xl text-red-400">
                                            <ProductSymbol
                                                slug={product.slug}
                                            />
                                        </span>
                                        <span className="text-sm leading-5 font-bold text-balance">
                                            {product.eyebrow}
                                        </span>
                                        <span className="flex items-center justify-between gap-1 text-xs text-white/75">
                                            {product.name}
                                            <ArrowRight
                                                aria-hidden="true"
                                                className={shortcutArrow}
                                            />
                                        </span>
                                        <span className="text-xs font-semibold text-white/80">
                                            {product.lifecycle_label}
                                        </span>
                                    </Link>
                                ))}
                            </nav>

                            <div
                                id="product-search"
                                role="search"
                                className="mt-10 flex scroll-mt-28 flex-col items-center gap-5"
                            >
                                <label className="relative block w-full max-w-xl">
                                    <span className="sr-only">
                                        Search KMJ products
                                    </span>
                                    <Search
                                        aria-hidden="true"
                                        className="pointer-events-none absolute top-1/2 left-5 h-5 w-5 -translate-y-1/2 text-white/65"
                                    />
                                    <input
                                        ref={searchInput}
                                        type="search"
                                        value={query}
                                        onChange={(event) =>
                                            setQuery(event.target.value)
                                        }
                                        placeholder="Search by product, task or team"
                                        className="h-14 w-full rounded-2xl border border-white/15 bg-black/40 pr-4 pl-14 text-base text-white placeholder:text-white/60 focus:border-[#ef3340]"
                                    />
                                </label>
                                <div className="flex flex-wrap justify-center gap-2">
                                    {['all', ...lifecycleOptions].map(
                                        (option) => (
                                            <button
                                                key={option}
                                                type="button"
                                                aria-pressed={
                                                    lifecycle === option
                                                }
                                                onClick={() =>
                                                    setLifecycle(option)
                                                }
                                                className={
                                                    'min-h-11 rounded-full border px-5 text-xs font-bold transition-colors ' +
                                                    (lifecycle === option
                                                        ? 'border-[#c1121f] bg-[#c1121f] text-white'
                                                        : 'border-white/15 bg-white/[0.03] text-white/75 hover:border-white/30 hover:text-white')
                                                }
                                            >
                                                {option === 'all'
                                                    ? 'All products'
                                                    : option}
                                            </button>
                                        ),
                                    )}
                                </div>
                                <p className="text-sm text-white/75">
                                    {catalogStats}
                                </p>
                            </div>
                        </div>
                    </section>

                    <p
                        role="status"
                        className={
                            noMatches
                                ? 'px-5 py-16 text-center text-white/72'
                                : 'sr-only'
                        }
                    >
                        {noMatches
                            ? 'No matching product found. Clear the search or choose another status.'
                            : browsing
                              ? ''
                              : `${resultCount} products found`}
                    </p>
                    {!browsing && (
                        <div className="pb-8 text-center">
                            <button
                                type="button"
                                className="min-h-11 px-5 text-sm font-bold underline underline-offset-4"
                                onClick={() => {
                                    setQuery('');
                                    setLifecycle('all');
                                    searchInput.current?.focus();
                                }}
                            >
                                Reset search and filters
                            </button>
                        </div>
                    )}

                    {browsing && flagships.length > 0 && (
                        <section>
                            <div className="mx-auto w-full max-w-[1440px] px-5 pt-6 pb-16 sm:px-8">
                                <h2 className="text-3xl font-black tracking-[-0.035em] sm:text-5xl">
                                    Flagship products
                                </h2>
                                <ul className="mt-9 grid gap-6 md:grid-cols-2">
                                    {flagships.map((product, index) => {
                                        const wide =
                                            flagships.length % 2 === 1 &&
                                            index === flagships.length - 1;

                                        return (
                                            <ProductCard
                                                key={product.slug}
                                                product={product}
                                                pricing={pricing[product.slug]}
                                                wide={wide}
                                                span={
                                                    wide
                                                        ? 'md:col-span-2 lg:flex-row'
                                                        : ''
                                                }
                                            />
                                        );
                                    })}
                                </ul>
                            </div>
                        </section>
                    )}

                    {categories.map((category) => (
                        <section
                            key={category.name}
                            className="border-t border-white/[0.07]"
                        >
                            <div className="mx-auto w-full max-w-[1440px] px-5 py-16 sm:px-8">
                                <h2 className="text-3xl font-black tracking-[-0.035em] sm:text-4xl">
                                    {category.name}
                                </h2>
                                {categoryDescriptions[category.name] && (
                                    <p className="mt-3 text-base leading-7 text-white/72">
                                        {categoryDescriptions[category.name]}
                                    </p>
                                )}
                                <ul className="mt-9 grid gap-6 md:grid-cols-2 lg:grid-cols-6">
                                    {category.products.map((product, index) => (
                                        <ProductCard
                                            key={product.slug}
                                            product={product}
                                            pricing={pricing[product.slug]}
                                            span={cardSpan(
                                                index,
                                                category.products.length,
                                            )}
                                            wide={
                                                category.products.length === 1
                                            }
                                        />
                                    ))}
                                </ul>
                            </div>
                        </section>
                    ))}

                    <section className="border-t border-white/[0.07]">
                        <div className="mx-auto w-full max-w-[1440px] px-5 py-16 sm:px-8">
                            <p className="mb-6 text-xs leading-5 text-white/65">
                                Prices exclude GST. Nothing is charged
                                automatically. Product pictures are concept
                                artwork; any figures in them are illustrative,
                                not measured results.
                            </p>
                            <div className="flex flex-col gap-8 rounded-3xl border border-[#c1121f]/30 bg-gradient-to-br from-[#c1121f]/20 to-transparent p-8 sm:p-12 lg:flex-row lg:items-center lg:justify-between">
                                <div className="max-w-xl">
                                    <h2 className="text-3xl font-black tracking-[-0.035em]">
                                        One KMJ account for every product
                                    </h2>
                                    <p className="mt-3 text-sm leading-6 text-white/75">
                                        See your access, plans and licences in
                                        one place.
                                    </p>
                                </div>
                                <Link
                                    href="/trust"
                                    className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl border border-white/20 px-6 text-sm font-bold text-white hover:border-white/40"
                                >
                                    How we protect your access
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="h-4 w-4"
                                    />
                                </Link>
                            </div>
                        </div>
                    </section>
                </main>

                <PublicSiteFooter />
            </div>
        </>
    );
}
