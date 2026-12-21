import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { useState } from 'react';
import CatalogMedia from '@/components/products/catalog-media';
import PublicSeo from '@/components/public-seo';
import PublicSiteFooter from '@/components/public-site-footer';
import PublicSiteHeader from '@/components/public-site-header';

type Project = {
    slug: string;
    name: string;
    summary: string;
    category: string;
    lifecycle_label: string;
    design_preview?: string | null;
    image_path?: string | null;
    use_case?: { audience: string; example: string } | null;
    guide?: { steps: string[] } | null;
};

export default function Projects({ products }: { products: Project[] }) {
    const [area, setArea] = useState('');
    const origin = usePage().props.publicSite.base_url.replace(/\/$/, '');
    const areas = [...new Set(products.map((item) => item.category))];
    const matches = products.filter((item) => !area || item.category === area);

    return (
        <div className="kmj-public-page min-h-screen bg-[#07090e] text-white">
            <PublicSeo
                title="Project planning guides | KMJ TECHNO"
                description="Explore example projects, compare software requirements and prepare a project brief for KMJ TECHNO."
                path="/projects"
                structuredData={[
                    {
                        '@context': 'https://schema.org',
                        '@type': 'CollectionPage',
                        name: 'Project planning guides | KMJ TECHNO',
                    },
                    {
                        '@context': 'https://schema.org',
                        '@type': 'ItemList',
                        itemListElement: products.map((item, i) => ({
                            '@type': 'ListItem',
                            position: i + 1,
                            name: item.name,
                            url: origin + '/products/' + item.slug,
                        })),
                    },
                ]}
            />
            <PublicSiteHeader />
            <main
                id="main-content"
                className="mx-auto max-w-7xl px-5 py-16 sm:px-10"
            >
                <Link
                    href="/products"
                    className="inline-flex min-h-11 items-center font-bold text-red-400"
                >
                    ← All products
                </Link>
                <h1 className="my-5 text-4xl font-black tracking-tight sm:text-6xl">
                    Plan your project
                </h1>
                <p className="max-w-2xl text-lg leading-8 text-white/75">
                    Explore example briefs and decide what to test. Each product
                    shows its current availability. These examples describe
                    possible projects.
                </p>
                <div className="my-10 flex flex-wrap items-end justify-between gap-4 border-y border-white/15 py-6">
                    <label className="grid min-w-0 gap-2 text-sm font-semibold">
                        Project area
                        <select
                            className="min-h-12 w-full min-w-0 rounded-xl border border-white/20 bg-[#12151b] px-3 text-base"
                            value={area}
                            onChange={(e) => setArea(e.target.value)}
                        >
                            <option value="">All areas</option>
                            {areas.map((value) => (
                                <option key={value}>{value}</option>
                            ))}
                        </select>
                    </label>
                    <p role="status">{matches.length} project guides</p>
                </div>
                <div className="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    {matches.map((item) => (
                        <article
                            key={item.slug}
                            className="group flex min-w-0 flex-col overflow-hidden rounded-3xl border border-white/15 bg-white/[0.03] hover:border-red-400/60"
                        >
                            <CatalogMedia product={item} />
                            <div className="flex flex-1 flex-col gap-4 p-6">
                                <p className="text-sm font-semibold text-red-300">
                                    {item.lifecycle_label}
                                </p>
                                <h2 className="text-2xl font-bold">
                                    {item.name}
                                </h2>
                                <p className="leading-7 text-white/80">
                                    {item.use_case?.example || item.summary}
                                </p>
                                {item.guide && (
                                    <ol className="mb-3 text-sm">
                                        {item.guide.steps.map((step, i) => (
                                            <li
                                                className="border-t border-white/10 py-3"
                                                key={step}
                                            >
                                                <span className="mr-4 text-red-400">
                                                    0{i + 1}
                                                </span>
                                                {step}
                                            </li>
                                        ))}
                                    </ol>
                                )}
                                <Link
                                    href={'/products/' + item.slug}
                                    className="mt-auto inline-flex min-h-11 items-center gap-2 font-bold"
                                >
                                    Explore {item.name}
                                    <ArrowUpRight
                                        aria-hidden="true"
                                        size={16}
                                    />
                                </Link>
                                <a
                                    href={
                                        '/contact-sales?intent=review&source=products&product=' +
                                        encodeURIComponent(item.slug)
                                    }
                                    className="inline-flex min-h-12 items-center justify-center rounded-xl bg-red-700 px-4 text-center font-bold hover:bg-red-600"
                                >
                                    Discuss a project
                                </a>
                            </div>
                        </article>
                    ))}
                </div>
                {!matches.length && (
                    <Link href="/contact-sales">
                        Discuss a project with KMJ TECHNO
                    </Link>
                )}
            </main>
            <PublicSiteFooter />
        </div>
    );
}
