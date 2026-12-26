import * as DialogPrimitive from '@radix-ui/react-dialog';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowRight,
    BrainCircuit,
    Building2,
    Clapperboard,
    Code2,
    Factory,
    Globe2,
    Layers3,
    Monitor,
    ShieldCheck,
    Smartphone,
    Cloud,
    FileCheck,
    Star,
    X,
    Send,
    ChevronRight,
    Bot,
    Boxes,
    CircleCheck,
    CodeXml,
    DraftingCompass,
    FlaskConical,
    GraduationCap,
    Hammer,
    HeartPulse,
    KeyRound,
    Landmark,
    LifeBuoy,
    Lightbulb,
    Map,
    MessagesSquare,
    MonitorSmartphone,
    Network,
    Palette,
    Projector,
    ScanLine,
    Sparkles,
    SquareTerminal,
    Tag,
    Telescope,
    Ticket,
} from 'lucide-react';
import LockedBrand from '@/components/locked-brand';
import PublicSiteHeader from '@/components/public-site-header';
import PublicSiteFooter from '@/components/public-site-footer';
import ProductArtwork from '@/components/product-artwork';
import PublicSeo from '@/components/public-seo';
import KristiLauncher from '@/components/public/kristi-launcher';
import { useWebsite } from '@/lib/website';
import { productImageForSlug } from '@/lib/product-image-identity';
import '../../css/locked-landing.css';
import '../../css/public-theme.css';

type Product = {
    slug: string;
    name: string;
    lifecycle: string;
    lifecycle_label: string;
    purchase_enabled: boolean;
    eyebrow: string;
    headline: string;
    summary: string;
    image_path?: string | null;
    variants?: string[];
    proof: Array<{
        title: string;
        detail: string;
        state: string;
    }>;
    demo: {
        kind: string;
        simulation: boolean;
        label: string;
    };
};

const whatWeBuild = [
    {
        icon: Code2,
        title: 'Software applications',
        text: 'Purpose-built business software, integrations and developer tools.',
    },
    {
        icon: Smartphone,
        title: 'Mobile applications',
        text: 'Native and cross-platform experiences for Android and iOS.',
    },
    {
        icon: Globe2,
        title: 'Web platforms',
        text: 'Accessible websites, customer portals and scalable web applications.',
    },
    {
        icon: Monitor,
        title: 'Desktop applications',
        text: 'Focused, high-performance tools for modern workstations.',
    },
    {
        icon: BrainCircuit,
        title: 'AI & automation',
        text: 'Assisted workflows, intelligent agents and governed AI systems.',
    },
    {
        icon: Building2,
        title: 'Enterprise systems',
        text: 'Secure operations, licensing, identity and business platforms.',
    },
    {
        icon: Factory,
        title: 'Industrial technology',
        text: 'Calibration, monitoring, visualization and control tooling.',
    },
    {
        icon: Clapperboard,
        title: 'Immersive experiences',
        text: 'Cinema, simulation, projection and spatial experiences.',
    },
];

const artwork: Record<string, string> = {
    'kmj-cloudos': 'cloudos',
    'kmj-codebridge': 'codebridge',
    'kmj-omnidesk': 'omnidesk',
    'kmj-calibration-pro': 'calibration',
    'kmj-cinema-platform': 'cinema',
    'kmj-forge': 'forge',
    'kmj-agent': 'agent',
    'kmj-cloud-nexus': 'nexus',
    'kmj-licensing-hub': 'licensing',
    'kmj-creative-studio': 'studio',
    'kmj-motiondirector': 'motion',
};
const industries = [
    ['entertainment', 'Entertainment & Theme Parks'],
    ['education', 'Education & Training'],
    ['museums', 'Museums & Exhibitions'],
    ['industry', 'Industrial & Manufacturing'],
    ['research', 'Research & Simulation'],
    ['architecture', 'Architecture & Visualization'],
    ['healthcare', 'Healthcare & Life Sciences'],
    ['corporate', 'Corporate Enterprises'],
];
const guidance = [
    [
        'Product information',
        'Explore the product catalog for features and current availability.',
        '/products',
    ],
    [
        'Licensing & pricing',
        'Open the Licensing Hub for product access and licensing information.',
        '/products/kmj-licensing-hub',
    ],
    [
        'Software solutions',
        'Explore our software, cloud, mobile and AI capabilities.',
        '/capabilities',
    ],
    [
        'Mobile apps & development',
        'Tell us about your Android or iOS application through our contact page.',
        '#contact',
    ],
    [
        'Technical support',
        'Visit support to get help with your KMJ product.',
        '#contact',
    ],
    [
        'General inquiries',
        'Contact KMJ TECHNO to discuss your project.',
        '#contact',
    ],
];
const industryIcons: Record<string, typeof Cloud> = {
    entertainment: Ticket,
    education: GraduationCap,
    museums: Landmark,
    industry: Factory,
    research: FlaskConical,
    architecture: DraftingCompass,
    healthcare: HeartPulse,
    corporate: Building2,
};
// One icon per guidance topic, in the same order as the topics.
const guidanceIcons = [
    Boxes,
    Tag,
    Lightbulb,
    Smartphone,
    LifeBuoy,
    MessagesSquare,
];
const catalogNote =
    'Product availability and access remain governed by verified lifecycle and release states.';
// One icon per roadmap step, in order.
const roadmapIcons = [CircleCheck, Sparkles, Hammer, Telescope];
function SectionHeading({
    icon: Icon,
    title,
    subtitle,
    href,
    label = 'Explore more',
}: {
    icon: typeof Cloud;
    title: string;
    subtitle: string;
    href?: string;
    label?: string;
}) {
    return (
        <div className="lock-heading">
            <span className="lock-heading-icon">
                <Icon aria-hidden="true" />
            </span>
            <div>
                <h2>{title}</h2>
                <p>{subtitle}</p>
            </div>
            {href && (
                <Link className="lock-outline" href={href}>
                    {label}
                    <ArrowRight size={13} />
                </Link>
            )}
        </div>
    );
}
/** Read-only deterministic guidance: no live AI or commerce claims. */
function publicGuidanceIndex(input: string): number {
    const query = input.trim().toLowerCase();
    if (/support|help|problem|issue|error|troubleshoot|refund/.test(query))
        return 4;
    if (/android|ios|mobile|smartphone/.test(query)) return 3;
    if (/contact|quote|consult|project inquiry|enterprise inquiry/.test(query))
        return 5;
    if (/licens|price|pricing|cost|subscription/.test(query)) return 1;
    if (/software|website|desktop|cloud|automation|development/.test(query))
        return 2;
    return 0;
}

function PublicKristi() {
    const [open, setOpen] = useState(false);
    const [answer, setAnswer] = useState<number | null>(null);
    const [query, setQuery] = useState('');
    return (
        <aside
            className={'lock-kristi ' + (open ? 'is-open' : '')}
            aria-label="Kristi product guidance"
        >
            {open ? (
                <>
                    <div className="lock-kristi-box">
                        <button
                            className="lock-close"
                            aria-label="Close Kristi"
                            onClick={() => setOpen(false)}
                        >
                            <X size={14} />
                        </button>
                        <div className="lock-kristi-head">
                            <img
                                src="/assets/locked/kristi-public.webp"
                                className="lock-kristi-person"
                                alt="Kristi, KMJ product guide"
                                width="64"
                                height="96"
                            />
                            <div>
                                <h3>
                                    Hi, I'm Kristi{' '}
                                    <Sparkles aria-hidden="true" size={14} />
                                </h3>
                                <p>
                                    Your product guide. How can I help you
                                    today?
                                </p>
                            </div>
                        </div>
                        {guidance.map(([label], i) => {
                            const Icon = guidanceIcons[i] ?? Bot;

                            return (
                                <button
                                    className="lock-kristi-option"
                                    key={label}
                                    onClick={() => setAnswer(i)}
                                >
                                    <Icon aria-hidden="true" size={15} />
                                    <span>{label}</span>
                                    <ChevronRight
                                        aria-hidden="true"
                                        size={13}
                                    />
                                </button>
                            );
                        })}
                        {answer !== null && (
                            <div className="lock-kristi-answer" role="status">
                                {guidance[answer][1]}{' '}
                                <Link href={guidance[answer][2]}>
                                    Open <ArrowRight size={12} />
                                </Link>
                            </div>
                        )}
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                setAnswer(publicGuidanceIndex(query));
                                setQuery('');
                            }}
                        >
                            <input
                                aria-label="Ask Kristi"
                                placeholder="Type your message…"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                            />
                            <button aria-label="Send message">
                                <Send size={14} />
                            </button>
                        </form>
                    </div>
                </>
            ) : (
                <KristiLauncher
                    label="Ask Kristi"
                    onClick={() => setOpen(true)}
                />
            )}
        </aside>
    );
}
export default function Welcome({
    products,
}: {
    products: Product[];
    portfolioCount: number;
}) {
    const { features, sections, headings, roadmap } = useWebsite();
    const [tour, setTour] = useState(false);
    // Catalog ordering and visibility remain controlled by the backend.
    const ecosystemProducts = products.filter(
        (p) => p.slug !== 'kmj-immersive-cinema-suite',
    );
    return (
        <>
            <PublicSeo
                title="KMJ TECHNO — Software, Mobile Apps, Cloud & AI Engineering"
                description="KMJ TECHNO builds software platforms, cloud systems, AI and immersive experiences."
                path="/"
                structuredData={[
                    {
                        '@context': 'https://schema.org',
                        '@type': 'Organization',
                        name: 'KMJ TECHNO',
                        slogan: 'INNOVATE | BUILD | SCALE',
                        logo: 'https://kmjtechno.com/assets/brand/kmj-logo-horizontal.webp',
                        image: 'https://kmjtechno.com/assets/brand/kmj-social-card.webp',
                        description:
                            'KMJ TECHNO develops software, cloud platforms, AI engineering systems, immersive calibration, secure connectivity and cinema technology.',
                    },
                    {
                        '@context': 'https://schema.org',
                        '@type': 'WebSite',
                        name: 'KMJ TECHNO',
                    },
                ]}
            />
            <Head>
                <meta name="kmj-main-platform" content="native-home" />
                <link
                    rel="preload"
                    as="image"
                    href="/assets/locked/landing-hero.webp"
                />
            </Head>
            <div className="locked-landing">
                <PublicSiteHeader />
                <main id="main-content">
                    <section className="lock-hero">
                        <img
                            src="/assets/locked/landing-hero.webp"
                            alt="Engineers overlooking a connected futuristic city"
                            width="2176"
                            height="724"
                            fetchPriority="high"
                        />
                        <div className="lock-hero-copy">
                            <p className="lock-eyebrow">
                                AI-POWERED PLATFORMS <b>|</b> IMMERSIVE
                                EXPERIENCES <b>|</b> REAL-WORLD SOLUTIONS
                            </p>
                            <h1>
                                Build Any Software.
                                <br />
                                <span>
                                    Power Every
                                    <br />
                                    Experience.
                                </span>
                            </h1>
                            <p>
                                KMJ TECHNO builds next-generation software
                                platforms, mobile apps, web applications,
                                desktop systems, cloud infrastructure, AI
                                solutions, remote access products, industrial
                                systems, calibration technologies and immersive
                                experiences — to connect people, technology and
                                real-world possibilities.
                            </p>
                            <div className="lock-hero-actions">
                                <Link href="/products" className="lock-primary">
                                    Explore Our Products{' '}
                                    <ArrowRight size={16} />
                                </Link>
                                <a
                                    href="/digital-services"
                                    className="lock-outline"
                                >
                                    Digital services
                                </a>
                                <DialogPrimitive.Root
                                    open={tour}
                                    onOpenChange={setTour}
                                >
                                    <DialogPrimitive.Trigger asChild>
                                        <button className="lock-outline">
                                            <Building2 size={15} /> Company
                                            overview
                                        </button>
                                    </DialogPrimitive.Trigger>
                                    <DialogPrimitive.Portal>
                                        <DialogPrimitive.Overlay className="lock-dialog-backdrop" />
                                        <DialogPrimitive.Content
                                            className="lock-dialog"
                                            aria-label="Company overview"
                                        >
                                            <DialogPrimitive.Close asChild>
                                                <button aria-label="Close company overview">
                                                    <X />
                                                </button>
                                            </DialogPrimitive.Close>
                                            <DialogPrimitive.Title className="sr-only">
                                                Company overview
                                            </DialogPrimitive.Title>
                                            <h2>Build. Connect. Scale.</h2>
                                            <DialogPrimitive.Description
                                                asChild
                                            >
                                                <p>
                                                    Explore KMJ TECHNO's
                                                    software, cloud, AI and
                                                    immersive technology
                                                    capabilities. A company
                                                    video is not available yet.
                                                </p>
                                            </DialogPrimitive.Description>
                                            <Link
                                                href="/company"
                                                className="lock-primary"
                                                onClick={() => setTour(false)}
                                            >
                                                Explore our company{' '}
                                                <ArrowRight size={16} />
                                            </Link>
                                        </DialogPrimitive.Content>
                                    </DialogPrimitive.Portal>
                                </DialogPrimitive.Root>
                            </div>
                        </div>
                        <div className="lock-hero-words">
                            SOFTWARE
                            <br />
                            APPS
                            <br />
                            CLOUD
                            <br />
                            AI SYSTEMS
                            <br />
                            IMMERSIVE
                            <br />
                            INDUSTRIAL
                            <br />
                            AND BEYOND
                        </div>
                    </section>
                    {sections.trust && (
                        <div className="lock-trust">
                            {[
                                [
                                    ShieldCheck,
                                    'Security by Design',
                                    'Enterprise Focus',
                                ],
                                [Cloud, 'Cloud-Ready', 'Global Deployment'],
                                [
                                    Layers3,
                                    'Scalable Architecture',
                                    'From Startup to Enterprise',
                                ],
                                [
                                    Globe2,
                                    'Multi-Language Support',
                                    'Connected Experiences',
                                ],
                                [
                                    FileCheck,
                                    'Flexible Licensing',
                                    'Commercial & Enterprise',
                                ],
                                [
                                    Star,
                                    'Built for Global Clients',
                                    'Real-World Solutions',
                                ],
                            ].map(([Icon, title, detail]) => {
                                const I = Icon as typeof Cloud;
                                return (
                                    <div key={String(title)}>
                                        <I />
                                        <span>
                                            <strong>{String(title)}</strong>
                                            <small>{String(detail)}</small>
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                    {sections.products && (
                        <section className="lock-section" id="flagship">
                            <SectionHeading
                                icon={Boxes}
                                title={headings.products.title}
                                subtitle={headings.products.subtitle}
                                href="/products"
                                label="View All Products"
                            />
                            <div className="lock-products">
                                {ecosystemProducts.map((p) => (
                                    <article
                                        className="lock-product"
                                        key={p.slug}
                                    >
                                        <Link href={'/products/' + p.slug}>
                                            <ProductArtwork
                                                src={
                                                    artwork[p.slug]
                                                        ? '/assets/locked/' +
                                                          artwork[p.slug] +
                                                          '.webp'
                                                        : productImageForSlug(
                                                              p.slug,
                                                              p.image_path,
                                                          )
                                                }
                                                name={p.name}
                                                fallbackClassName="lock-product-art-unavailable"
                                                fallbackText="Artwork coming soon"
                                            />
                                            <span className="lock-product-category">
                                                {p.eyebrow || p.lifecycle_label}
                                            </span>
                                            <div>
                                                <h3>{p.name}</h3>
                                                <p>{p.summary}</p>
                                                <span className="lock-product-cta">
                                                    Explore{' '}
                                                    {p.name.replace('KMJ ', '')}{' '}
                                                    <ArrowRight size={12} />
                                                </span>
                                            </div>
                                        </Link>
                                    </article>
                                ))}
                            </div>
                            <p className="lock-catalog-note">{catalogNote}</p>
                        </section>
                    )}
                    {sections.capabilities && (
                        <section
                            className="lock-section"
                            aria-labelledby="what-we-build-heading"
                        >
                            <SectionHeading
                                icon={CodeXml}
                                title={headings.capabilities.title}
                                subtitle={headings.capabilities.subtitle}
                                href="/capabilities"
                            />
                            <h2 id="what-we-build-heading" className="sr-only">
                                Software capabilities
                            </h2>
                            <div className="lock-capabilities">
                                {whatWeBuild.map(
                                    ({ icon: Icon, title, text }) => (
                                        <Link href="/capabilities" key={title}>
                                            <Icon />
                                            <h3>{title}</h3>
                                            <p>{text}</p>
                                        </Link>
                                    ),
                                )}
                            </div>
                        </section>
                    )}
                    {sections.ecosystem && (
                        <section className="lock-ecosystem">
                            <SectionHeading
                                icon={Network}
                                title={headings.ecosystem.title}
                                subtitle={headings.ecosystem.subtitle}
                                href="/products"
                                label="Explore Full Ecosystem"
                            />
                            <div className="lock-ecosystem-scene">
                                <img
                                    src="/assets/locked/ecosystem.webp"
                                    alt="Connected KMJ technology ecosystem"
                                    loading="lazy"
                                    width="2176"
                                    height="724"
                                />
                                <div className="lock-ecosystem-brand">
                                    <LockedBrand />
                                </div>
                                <div className="lock-orbit">
                                    {[
                                        [
                                            'CloudOS',
                                            'Core Platform',
                                            '/products/kmj-cloudos',

                                            Cloud,
                                        ],
                                        [
                                            'CodeBridge',
                                            'Build Apps',
                                            '/products/kmj-codebridge',

                                            CodeXml,
                                        ],
                                        [
                                            'Cloud Nexus',
                                            'Engineering IDE',
                                            '/products/kmj-cloud-nexus',

                                            SquareTerminal,
                                        ],
                                        [
                                            'Agent',
                                            'AI Automation',
                                            '/products/kmj-agent',

                                            Bot,
                                        ],
                                        [
                                            'Calibration Pro',
                                            'Precision Tools',
                                            '/products/kmj-calibration-pro',

                                            ScanLine,
                                        ],
                                        [
                                            'Cinema Platform',
                                            'Immersive Media',
                                            '/products/kmj-cinema-platform',

                                            Projector,
                                        ],
                                        [
                                            'Forge',
                                            'Engineering Systems',
                                            '/products/kmj-forge',

                                            Hammer,
                                        ],
                                        [
                                            'Licensing Hub',
                                            'Access & Control',
                                            '/products/kmj-licensing-hub',

                                            KeyRound,
                                        ],
                                        [
                                            'OmniDesk',
                                            'Remote Access',
                                            '/products/kmj-omnidesk',

                                            MonitorSmartphone,
                                        ],
                                        [
                                            'Creative Studio',
                                            'Content & Media',
                                            '/products/kmj-creative-studio',

                                            Palette,
                                        ],
                                    ].map(([name, detail, href, icon], i) => {
                                        const Icon = icon as typeof Cloud;

                                        return (
                                            <Link
                                                key={String(name)}
                                                href={String(href)}
                                                style={
                                                    {
                                                        '--orbit-index': i,
                                                    } as React.CSSProperties
                                                }
                                            >
                                                <Icon aria-hidden="true" />
                                                <span>
                                                    <strong>
                                                        {String(name)}
                                                    </strong>
                                                    <small>
                                                        {String(detail)}
                                                    </small>
                                                </span>
                                            </Link>
                                        );
                                    })}
                                </div>
                                <p className="lock-ecosystem-left">
                                    ONE
                                    <br />
                                    ECOSYSTEM
                                    <br />
                                    ENDLESS
                                    <br />
                                    POSSIBILITIES
                                </p>
                                <p className="lock-ecosystem-right">
                                    CREATE
                                    <br />
                                    CONNECT
                                    <br />
                                    DEPLOY
                                    <br />
                                    SCALE
                                    <br />
                                    INNOVATE
                                    <br />
                                    TOGETHER
                                </p>
                            </div>
                        </section>
                    )}
                    {sections.industries && (
                        <section className="lock-section" id="industries">
                            <SectionHeading
                                icon={Factory}
                                title={headings.industries.title}
                                subtitle={headings.industries.subtitle}
                                href="/capabilities"
                                label="View All Industries"
                            />
                            <div className="lock-industries">
                                {industries.map(([key, label]) => {
                                    const Icon = industryIcons[key];

                                    return (
                                        <Link href="/capabilities" key={key}>
                                            <img
                                                src={
                                                    '/assets/locked/industry-' +
                                                    key +
                                                    '.webp'
                                                }
                                                alt=""
                                                loading="lazy"
                                                width="320"
                                                height="180"
                                            />
                                            <span className="lock-industry-icon">
                                                <Icon aria-hidden="true" />
                                            </span>
                                            <h3>{label}</h3>
                                        </Link>
                                    );
                                })}
                            </div>
                        </section>
                    )}
                    {sections.roadmap && (
                        <section id="roadmap" className="lock-roadmap">
                            <SectionHeading
                                icon={Map}
                                title={headings.roadmap.title}
                                subtitle={headings.roadmap.subtitle}
                                href="/products"
                                label="View Full Roadmap"
                            />
                            <div className="lock-roadmap-steps">
                                {roadmap.map((step, i) => {
                                    const Icon = roadmapIcons[i] ?? CircleCheck;

                                    return (
                                        <div key={i}>
                                            <span>
                                                <Icon aria-hidden="true" />
                                            </span>
                                            <section>
                                                <h3>
                                                    0{i + 1} · {step.title}
                                                </h3>
                                                <strong>{step.summary}</strong>
                                                <p>{step.text}</p>
                                            </section>
                                        </div>
                                    );
                                })}
                            </div>
                        </section>
                    )}
                </main>
                <PublicSiteFooter
                    products={ecosystemProducts}
                    support={false}
                />
                {features.kristi && <PublicKristi />}
            </div>
        </>
    );
}
