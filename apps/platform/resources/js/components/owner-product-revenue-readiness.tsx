import { priceLines, type ProductPrices } from '@/lib/price-labels';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

export type ProductRevenueSnapshot = {
    products: {
        slug: string;
        name: string;
        catalog_status: string;
        lifecycle: string;
        purchase_enabled: boolean;
        licensing_enabled: boolean;
        active_policy_count: number;
        eligible_capabilities: string[];
        pricing: ProductPrices | null;
    }[];
    truncated: boolean;
};

export default function OwnerProductRevenueReadiness({
    snapshot,
    enableLicensingUrl,
    seededPlansBySlug = {},
}: {
    snapshot?: ProductRevenueSnapshot;
    enableLicensingUrl?: string;
    seededPlansBySlug?: Record<string, string[]>;
}) {
    const [slug, setSlug] = useState('');
    const [enabling, setEnabling] = useState(false);
    const products = snapshot?.products ?? [];
    const selected =
        products.find((product) => product.slug === slug) ?? products[0];
    const capabilities = selected?.eligible_capabilities ?? [];

    return (
        <section
            id="product-revenue-readiness"
            aria-label="Product revenue readiness"
            className="bg-card rounded-2xl border p-5"
        >
            <h2 className="text-lg font-bold">Product revenue readiness</h2>
            <p className="text-muted-foreground mt-2 text-sm leading-6">
                Review current catalog controls and approved list prices in one
                place. These facts do not prove checkout, settlement or signed
                client activation.
            </p>
            {selected ? (
                <>
                    <label className="mt-4 block space-y-2 text-sm font-semibold">
                        <span>Select product</span>
                        <select
                            className="bg-background min-h-11 w-full rounded-xl border px-3"
                            value={selected.slug}
                            onChange={(event) => setSlug(event.target.value)}
                        >
                            {products.map((product) => (
                                <option key={product.slug} value={product.slug}>
                                    {product.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <dl className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {[
                            ['Catalog', selected.catalog_status],
                            ['Lifecycle', selected.lifecycle],
                            [
                                'Purchase control',
                                selected.purchase_enabled ? 'On' : 'Off',
                            ],
                            [
                                'Licensing control',
                                selected.licensing_enabled ? 'On' : 'Off',
                            ],
                            [
                                'Active entitlement policies',
                                selected.active_policy_count,
                            ],
                            [
                                'Published plans',
                                selected.pricing?.plans.length ?? 0,
                            ],
                        ].map(([label, value]) => (
                            <div key={label} className="rounded-xl border p-3">
                                <dt className="text-muted-foreground text-xs">
                                    {label}
                                </dt>
                                <dd className="mt-1 font-semibold">{value}</dd>
                            </div>
                        ))}
                    </dl>
                    <div className="mt-4 rounded-xl border p-3 text-sm">
                        <h3 className="font-bold">Eligible policies</h3>
                        {capabilities.length > 0 ? (
                            <ul className="mt-2 list-inside list-disc break-all">
                                {capabilities.map((capability) => (
                                    <li key={capability}>{capability}</li>
                                ))}
                            </ul>
                        ) : (
                            <p className="text-muted-foreground mt-2">
                                Review lifecycle, licensing and native policy.
                            </p>
                        )}
                        <p className="text-muted-foreground mt-2 text-xs">
                            Eligibility does not authorize payment or signing.
                        </p>
                    </div>
                    <h3 className="mt-4 text-sm font-bold">
                        Published list prices
                    </h3>
                    {selected.pricing ? (
                        <ul className="mt-2 grid gap-2 sm:grid-cols-2">
                            {selected.pricing.plans.map((plan) => (
                                <li
                                    key={plan.name}
                                    className="rounded-lg border p-3 text-sm"
                                >
                                    <p className="font-semibold">{plan.name}</p>
                                    {priceLines(plan).map((line) => (
                                        <p
                                            key={line}
                                            className="text-muted-foreground mt-1 text-xs"
                                        >
                                            {line}
                                        </p>
                                    ))}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-muted-foreground mt-2 text-sm">
                            No published prices found.
                        </p>
                    )}
                    <p className="text-muted-foreground mt-3 text-xs">
                        Price display only. GST is extra where applicable.
                        Commercial orders and native license acceptance require
                        separate verification.
                    </p>
                </>
            ) : (
                <p className="text-muted-foreground mt-3 text-sm">
                    No product readiness records are available.
                </p>
            )}
            {snapshot?.truncated && (
                <p role="status" className="mt-3 text-sm">
                    Showing the first 100 products. Use the full product catalog
                    for additional records.
                </p>
            )}
            {selected && enableLicensingUrl && (
                <div className="mt-4 flex flex-wrap items-center gap-3 rounded-xl border p-3">
                    <button
                        type="button"
                        disabled={enabling}
                        onClick={() => {
                            setEnabling(true);
                            router.post(
                                enableLicensingUrl,
                                { product_slug: selected.slug },
                                {
                                    preserveScroll: true,
                                    onFinish: () => setEnabling(false),
                                },
                            );
                        }}
                        className="bg-primary text-primary-foreground hover:opacity-90 min-h-11 rounded-xl px-4 py-2 text-sm font-semibold disabled:opacity-50"
                    >
                        {enabling
                            ? 'Enabling Product Licensing...'
                            : 'One-Click Enable Product Licensing'}
                    </button>
                    <p className="text-muted-foreground text-xs">
                        Publishes an Ed25519 key if missing, enables Licensing
                        control, and seeds default plans (Personal_Free, Trial,
                        Professional, Business, Enterprise).
                        {(seededPlansBySlug[selected.slug]?.length ?? 0) > 0 &&
                            ` Seeded: ${seededPlansBySlug[selected.slug].join(', ')}.`}
                    </p>
                </div>
            )}
            <nav
                aria-label="Product revenue actions"
                className="mt-4 flex flex-wrap gap-3 text-sm"
            >
                <Link
                    href="/operator/products"
                    className="hover:bg-accent rounded-lg border px-3 py-2 font-semibold"
                >
                    Manage products
                </Link>
                <Link
                    href="/operator#commercial-orders"
                    className="hover:bg-accent rounded-lg border px-3 py-2 font-semibold"
                >
                    Review orders
                </Link>
                <Link
                    href="/operator/kslp#license-entitlements"
                    className="hover:bg-accent rounded-lg border px-3 py-2 font-semibold"
                >
                    Review entitlements
                </Link>
            </nav>
        </section>
    );
}
