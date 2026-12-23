import { Link, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
    Activity,
    Bell,
    Boxes,
    ChartNoAxesCombined,
    ChevronRight,
    Cloud,
    CreditCard,
    Sparkles,
    ClipboardCheck,
    LayoutGrid,
    Database,
    FileText,
    Gauge,
    Globe2,
    Home,
    KeyRound,
    Inbox,
    Mail,
    Menu,
    Package,
    Plus,
    Rocket,
    Search,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Users,
} from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import LockedBrand from '@/components/locked-brand';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import ProductArtwork from '@/components/product-artwork';
import KristiOwnerAssistant from '@/components/kristi-owner-assistant';
import { ownerGreetingForHour } from '@/components/owner-greeting.mjs';
import {
    formatIstDateTime,
    formatIstDate,
    getIstHour,
} from '@/lib/format-ist-date-time';
import { ownerProductImageForSlug } from '@/lib/product-image-identity';
import { formatMinorAmount } from '@/lib/money-minor';
import {
    OwnerGroup,
    OwnerResults,
    useOwnerDrawer,
} from '@/components/owner-navigation';
import '../../css/owner-lock.css';
import '../../css/owner-workspace.css';

type Product = {
    id: string;
    slug: string;
    name: string;
    status: string;
    lifecycle: string;
    is_public: boolean;
    purchase_enabled: boolean;
    licensing_enabled: boolean;
    image_path?: string | null;
};
type Order = {
    id: string;
    status: string;
    fulfillment_state: string;
    currency?: string | null;
    amount_minor?: number | null;
    created_at?: string | null;
    product_id?: string;
};
export type OwnerHealthSnapshot = {
    environment: string;
    captured_at: string;
    rows: Record<
        string,
        {
            status:
                | 'healthy'
                | 'partial'
                | 'degraded'
                | 'disabled'
                | 'unverified';
            label: string;
            detail: string;
            observed_at: string | null;
        }
    >;
};

type Props = {
    systemHealth?: OwnerHealthSnapshot | null;
    metrics: {
        users: number;
        customers?: number;
        organizations: number;
        entitlements: number;
        orders: number;
        confirmed_orders: number;
        confirmed_inr_revenue_minor: number;
        confirmed_inr_refunds_minor: number;
        confirmed_inr_net_recorded_minor: number | null;
        confirmed_inr_refund_review_orders: number;
    };
    catalogProducts: Product[];
    recentOrders: Order[];
    missingCanonicalSlugs: string[];
};
const art: Record<string, string> = {
    'kmj-cloudos': 'cloudos',
    'kmj-codebridge': 'codebridge',
    'kmj-omnidesk': 'omnidesk',
    'kmj-calibration-pro': 'calibration',
    'kmj-cinema-platform': 'cinema',
    'kmj-motiondirector': 'motion',
    'kmj-cloud-nexus': 'nexus',
    'kmj-forge': 'forge',
    'kmj-agent': 'agent',
    'kmj-creative-studio': 'studio',
    'kmj-licensing-hub': 'licensing',
};
// Respect product identity and owner-only managed artwork paths.
function ownerArtworkPath(product: Product): string | null {
    const managed = ownerProductImageForSlug(product.slug, product.image_path);
    if (managed) {
        return managed;
    }

    const locked = art[product.slug];
    return locked ? '/assets/locked/' + locked + '.webp' : null;
}

const groups = [
    {
        title: 'BUSINESS',
        items: [
            ['Products & Catalog', '/operator/products', Package],
            ['Sales Enquiries', '/operator/sales', Inbox],
            ['Customers & Orgs', '/operator/directory', Users],
            ['Orders & Payments', '/operator#commercial-orders', ShoppingCart],
            ['Payment Gateways', '/operator/payments', CreditCard],
            ['KMJ Licensing Hub', '/operator/kslp', KeyRound],
            ['Revenue & Analytics', '#owner-revenue', ChartNoAxesCombined],
        ],
    },
    {
        title: 'PLATFORM',
        items: [
            [
                'CodeBridge & Devices',
                '/services/kmj-codebridge#codebridge-device-control',
                Boxes,
            ],
            ['ModelFabric & AI', '/operator/modelfabric', Gauge],
            ['Platform operations', '/operator/ops', Cloud],
            ['OmniDesk Relay', '/operator/omnidesk/relay', Globe2],
            [
                'Cinema product settings',
                '/operator/products?product=kmj-cinema-platform',
                Gauge,
            ],
            [
                'Calibration product settings',
                '/operator/products?product=kmj-calibration-pro',
                Gauge,
            ],
            ['Content & Website', '/operator/website', FileText],
            ['KMJ Mailbox', '/operator/mail', Mail],
            ['KMJ Mail Engine', '/operator/mail-engine', Settings],
        ],
    },
    {
        title: 'OPERATIONS',
        items: [
            ['Outbox', '/operator/ops#owner-outbox', Inbox],
            ['Runtime & Recovery', '/operator/ops#owner-runtime', Activity],
            ['Release Controls', '/operator/ops#elite-release-control', Rocket],
            ['CodeBridge Staging', '/operator/ops#owner-stage', Cloud],
            ['System Health', '/operator/ops#owner-readiness', Activity],
            [
                'Backups & Restore',
                '/operator/ops#owner-backup-freshness',
                Database,
            ],
            ['Security & Access', '/settings/security', ShieldCheck],
            ['Audit Logs', '/operator/ops#owner-action-audit', FileText],
            [
                'Monitoring & Alerts',
                '/operator/ops#owner-guardrail-signals',
                Bell,
            ],

            ['Release Center', '/operator/release-center', Rocket],
            ['Personal profile', '/settings/profile', Users],
            ['Settings & Configuration', '/operator#owner-settings', Settings],
        ],
    },
];
const quick: [string, string, typeof Home][] = [
    ['Manage Orders', '/operator#commercial-orders', ShoppingCart],
    ['Sales Enquiries', '/operator/sales', Inbox],
    ['Customers', '/operator/directory', Users],
    ['Licensing', '/operator/kslp', KeyRound],
    ['Website', '/operator/website', FileText],
    ['Backup Status', '/operator/ops#owner-backup-freshness', Database],
];
// Split the platform's DDMMYYYY stamp for compact labels on the chart.
function dayLabel(date: string) {
    return date.length === 8
        ? [date.slice(0, 2), date.slice(2, 4), date.slice(4)].join('·')
        : date;
}

function PanelTitle({
    icon: Icon = Activity,
    title,
    href,
    label = 'View All',
}: {
    icon?: typeof Activity;
    title: string;
    href?: string;
    label?: string;
}) {
    return (
        <div className="owner-panel-title">
            <h2>
                <Icon size={18} aria-hidden="true" />
                {title}
            </h2>
            {href && (
                <Link href={href}>
                    {label}
                    <ChevronRight size={13} />
                </Link>
            )}
        </div>
    );
}
const healthRows = [
    ['website', 'Website & API', '/operator/ops#owner-readiness'],
    ['database', 'Database (PostgreSQL)', '/operator/ops#owner-readiness'],
    ['queue', 'Queue Workers', '/operator/ops'],
    [
        'codebridge',
        'CodeBridge Gateway',
        '/services/kmj-codebridge#codebridge-device-control',
    ],
    ['mail', 'Mail Service', '/operator/mail-engine'],
    ['payments', 'Payment Gateways', '/operator/payments'],
    ['backup', 'Backup System', '/operator/ops#owner-backup-freshness'],
];

const healthTones = {
    healthy: '#65d6a2',
    degraded: '#ff8989',
    disabled: '#8995a2',
    unverified: '#8995a2',
    partial: '#d9b778',
};

function SystemHealthRows({
    systemHealth,
}: {
    systemHealth?: OwnerHealthSnapshot | null;
}) {
    return healthRows.map(([id, label, href]) => {
        const evidence = systemHealth?.rows[id];
        const tone = healthTones[evidence?.status ?? 'unverified'];
        const detail = evidence?.detail ?? 'No operational evidence available';
        const statusLabel = evidence?.label ?? 'Not verified';
        const observed = evidence?.observed_at
            ? formatIstDateTime(evidence.observed_at)
            : null;
        const description = observed ? `${detail} · ${observed}` : detail;

        return (
            <Link
                href={href}
                className="owner-health"
                key={id}
                title={description}
                aria-description={description}
            >
                <span style={{ backgroundColor: tone }} />
                {label}
                <small style={{ color: tone }}>{statusLabel}</small>
            </Link>
        );
    });
}

function ownerHealthSummary(snapshot?: OwnerHealthSnapshot | null) {
    const rows = healthRows.map(
        ([id]) => snapshot?.rows[id]?.status ?? 'unverified',
    );
    const degraded = rows.filter((status) => status === 'degraded').length;
    const unverified = rows.filter((status) => status === 'unverified').length;
    const partial = rows.filter((status) => status === 'partial').length;
    const disabled = rows.filter((status) => status === 'disabled').length;

    if (degraded > 0) {
        return {
            label: 'Needs review',
            detail: degraded + ' checks degraded',
            tone: 'red',
        };
    }
    if (unverified === rows.length) {
        return {
            label: 'Not verified',
            detail: 'No trusted observations',
            tone: 'neutral',
        };
    }
    if (unverified > 0 || partial > 0) {
        return {
            label: 'Partial evidence',
            detail: unverified + partial + ' checks incomplete',
            tone: 'amber',
        };
    }

    if (disabled > 0) {
        return {
            label: 'Services disabled',
            detail: disabled + ' checks disabled',
            tone: 'neutral',
        };
    }

    return {
        label: 'Checks complete',
        detail: 'Observed checks only',
        tone: 'green',
    };
}

export default function OperatorCommandOs({
    metrics,
    catalogProducts,
    recentOrders,
    missingCanonicalSlugs,
    systemHealth,
}: Props) {
    const { auth } = usePage().props;
    const healthSummary = ownerHealthSummary(systemHealth);
    const name = auth.user?.name?.trim() || 'Platform Owner';
    const nameParts = name.split(/\s+/);
    const initials = (
        (nameParts[0]?.[0] ?? '') + (nameParts.at(-1)?.[0] ?? '')
    ).toLocaleUpperCase();
    const [searchOpen, setSearchOpen] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const [navOpen, setNavOpen] = useState(false);
    const [assistantOpen, setAssistantOpen] = useState(false);
    useEffect(() => {
        if (!navOpen) return;
        function escape(e: KeyboardEvent) {
            if (e.key === 'Escape') {
                setNavOpen(false);
                menuButton.current?.focus();
            }
        }
        window.addEventListener('keydown', escape);
        return () => window.removeEventListener('keydown', escape);
    }, [navOpen]);
    const [chosenDay, setChosenDay] = useState('');
    const [capacity, setCapacity] = useState(7);
    const revenuePanel = useRef<HTMLElement>(null);
    useEffect(() => {
        const panel = revenuePanel.current;
        if (!panel) return;
        const observer = new ResizeObserver(([entry]) => {
            // Leave room for a 24px pointer target plus the 4px gap.
            setCapacity(
                Math.max(1, Math.floor((entry.contentRect.width + 4) / 28)),
            );
        });
        observer.observe(panel);
        return () => observer.disconnect();
    }, []);
    const [canBack, setCanBack] = useState(false);
    const [canAdvance, setCanAdvance] = useState(false);

    const searchButton = useRef<HTMLButtonElement>(null);
    const assistantButton = useRef<HTMLButtonElement>(null);
    const [query, setQuery] = useState('');

    useOwnerDrawer(navOpen, setNavOpen, menuButton);
    function openSearch() {
        setNavOpen(false);
        setQuery('');
        setSearchOpen(true);
    }
    // Local time exists only in the browser. Never render a hard-coded
    // evening greeting for an owner opening the dashboard in the morning.
    const [greeting, setGreeting] = useState('Welcome,');
    const track = useRef<HTMLDivElement>(null);
    useEffect(() => {
        setGreeting(ownerGreetingForHour(getIstHour()));
        if (window.location.hash === '#owner-kristi') setAssistantOpen(true);
    }, []);
    useEffect(() => {
        function listener(e: KeyboardEvent) {
            if (
                (e.ctrlKey || e.metaKey) &&
                e.key.toLowerCase() === 'k' &&
                !assistantOpen
            ) {
                e.preventDefault();
                if (searchOpen) setSearchOpen(false);
                else openSearch();
            }
        }
        window.addEventListener('keydown', listener);
        return () => window.removeEventListener('keydown', listener);
    }, [assistantOpen, searchOpen]);
    useEffect(() => {
        const element = track.current;
        if (!element) return;
        function measure() {
            if (!element) return;
            setCanBack(element.scrollLeft > 1);
            setCanAdvance(
                element.scrollLeft + element.clientWidth <
                    element.scrollWidth - 1,
            );
        }
        const observer = new ResizeObserver(measure);
        observer.observe(element);
        element.addEventListener('scroll', measure);
        measure();
        return () => {
            observer.disconnect();
            element.removeEventListener('scroll', measure);
        };
    }, [catalogProducts]);
    function scrollProducts(distance: number) {
        track.current?.scrollBy({
            left: distance,
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)')
                .matches
                ? 'auto'
                : 'smooth',
        });
    }
    const results = useMemo(() => {
        const needle = query.trim().toLowerCase();
        const workspaces = groups
            .flatMap((g) => g.items)
            .concat([
                ['Command Center', '/operator', Gauge],
                ['Add Product', '/operator/products?create=1', Plus],
            ])
            .filter(([label]) => String(label).toLowerCase().includes(needle))
            .map(([label, href]) => ({
                label: String(label),
                href: String(href),
                category: 'Workspace',
            }));
        const products = catalogProducts
            .filter((product) =>
                (product.name + ' ' + product.slug)
                    .toLowerCase()
                    .includes(needle),
            )
            .map((p) => ({
                label: p.name,
                href: `/operator/products?product=${encodeURIComponent(p.slug)}`,
                category: 'Catalog product',
            }));
        const matches = [...workspaces, ...products];
        return { items: matches.slice(0, 20), total: matches.length };
    }, [query, catalogProducts]);
    const confirmed = useMemo(
        () =>
            recentOrders.filter(
                (o) =>
                    o.status === 'confirmed' &&
                    o.fulfillment_state !== 'blocked_payment_evidence' &&
                    o.currency === 'INR' &&
                    typeof o.amount_minor === 'number',
            ),
        [recentOrders],
    );
    // The KPI uses the backend's complete confirmed-INR aggregate; the
    // 20-row recentOrders collection below is only a chart preview.
    const revenue = metrics.confirmed_inr_revenue_minor / 100;
    const refunds = metrics.confirmed_inr_refunds_minor / 100;
    const recordedNet = metrics.confirmed_inr_net_recorded_minor;
    const revenueDetail =
        recordedNet === null
            ? `Manual evidence · ledger review needed for ${metrics.confirmed_inr_refund_review_orders} · net unavailable`
            : `Manual gross · refunds ₹\u00A0${refunds.toLocaleString('en-IN')} · net before fees ₹\u00A0${(recordedNet / 100).toLocaleString('en-IN')}`;
    const days = useMemo(() => {
        const totals = new Map<string, number>();
        for (const order of confirmed) {
            const date = formatIstDate(order.created_at, '');
            if (!date || order.amount_minor == null) continue;
            const day = date.slice(4) + date.slice(2, 4) + date.slice(0, 2);
            totals.set(day, (totals.get(day) ?? 0) + order.amount_minor);
        }
        return Array.from(totals, ([day, amount]) => ({
            day,
            amount,
            label: dayLabel(day.slice(6) + day.slice(4, 6) + day.slice(0, 4)),
        })).sort((a, b) => a.day.localeCompare(b.day));
    }, [confirmed]);
    const selected = days.find((d) => d.day === chosenDay) ?? days.at(-1);
    // Page backwards from the latest day so the newest values are always together.
    const selection = selected ? days.indexOf(selected) : -1;
    const end =
        days.length -
        Math.floor((days.length - 1 - selection) / capacity) * capacity;
    const start = Math.max(0, end - capacity);
    const visibleDays = days.slice(start, end);
    const max = Math.max(1, ...days.map((d) => d.amount));
    const review = recentOrders.filter(
        (o) =>
            o.status === 'requested' ||
            o.fulfillment_state === 'ready' ||
            o.fulfillment_state === 'blocked_refund_review' ||
            o.fulfillment_state === 'blocked_payment_evidence',
    ).length;
    const orderHref = quick[0][1];
    const published = catalogProducts.filter((p) => p.is_public).length;
    const degradedRows = healthRows.filter(
        ([key]) => systemHealth?.rows[key]?.status === 'degraded',
    );
    return (
        <div className="owner-lock kmj-panel dark owner-home">
            <a className="owner-skip" href="#owner-main">
                Skip to dashboard
            </a>
            <header className="owner-header">
                <Link
                    href="/"
                    className="owner-brand"
                    aria-label="KMJ TECHNO home"
                >
                    <LockedBrand compact />
                </Link>
                <button
                    ref={menuButton}
                    aria-controls="owner-module-navigation"
                    className="owner-mobile-nav"
                    aria-label="Toggle owner navigation"
                    aria-expanded={navOpen}
                    onClick={() => setNavOpen(!navOpen)}
                >
                    <Menu />
                </button>
                <button
                    ref={searchButton}
                    className="owner-search"
                    aria-labelledby="owner-find-workspace owner-shortcut"
                    aria-keyshortcuts="Control+k Meta+k"
                    onClick={openSearch}
                >
                    <Search size={17} />
                    <span id="owner-find-workspace">
                        Find a workspace or product
                    </span>{' '}
                    <kbd id="owner-shortcut">Ctrl K</kbd>
                </button>
                {healthSummary.tone === 'red' && (
                    <a
                        className="owner-warning"
                        href="#owner-health"
                        aria-label={
                            healthSummary.label +
                            '. ' +
                            healthSummary.detail +
                            '. Open system health'
                        }
                    >
                        <Bell size={17} />
                        <span>{healthSummary.label}</span>
                    </a>
                )}
                <button
                    type="button"
                    ref={assistantButton}
                    id="owner-kristi"
                    className="owner-help"
                    onClick={() => setAssistantOpen(true)}
                    aria-label="Ask Kristi"
                >
                    <Sparkles size={17} />
                    <span>Ask Kristi</span>
                </button>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <button
                            type="button"
                            className="owner-identity"
                            aria-label="Open profile and logout menu"
                            aria-labelledby="owner-avatar owner-full-name owner-menu-action"
                            data-test="owner-profile-menu-trigger"
                        >
                            <span id="owner-avatar" className="owner-initials">
                                {initials}
                            </span>{' '}
                            <span
                                id="owner-full-name"
                                className="owner-identity-details"
                            >
                                <strong>{name}</strong>{' '}
                                <small>Platform Owner / Super Admin</small>
                            </span>{' '}
                            <span className="sr-only" id="owner-menu-action">
                                Open profile and logout menu
                            </span>
                            <ChevronRight size={13} aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="z-[150] w-64">
                        {auth.user && <UserMenuContent user={auth.user} />}
                    </DropdownMenuContent>
                </DropdownMenu>
            </header>
            <aside
                id="owner-module-navigation"
                className={'owner-sidebar ' + (navOpen ? 'is-open' : '')}
                aria-label="Owner navigation"
            >
                <Link
                    href="/super-admin"
                    aria-current="page"
                    onClick={() => setNavOpen(false)}
                    className="owner-nav-active"
                >
                    <Home size={17} />
                    Dashboard
                </Link>
                <Link href="/operator" onClick={() => setNavOpen(false)}>
                    <Gauge size={17} />
                    Command Center
                    <ChevronRight size={12} />
                </Link>
                {groups.map((group) => (
                    <OwnerGroup
                        key={group.title}
                        title={group.title}
                        expanded={group.title === 'BUSINESS'}
                    >
                        {group.items.map(([label, href, Icon]) => {
                            const I = Icon as typeof Home;
                            const Item = String(href).startsWith('#')
                                ? 'a'
                                : Link;
                            return (
                                <Item
                                    key={String(label)}
                                    href={String(href)}
                                    onClick={() => setNavOpen(false)}
                                >
                                    <I size={17} />
                                    {String(label)}
                                </Item>
                            );
                        })}
                    </OwnerGroup>
                ))}
            </aside>
            <div className="owner-body">
                <main id="owner-main" className="owner-main">
                    <section className="owner-hero">
                        <img src="/assets/locked/owner-earth.webp" alt="" />
                        <span className="owner-eyebrow">Super Admin</span>
                        <div>
                            <p>{greeting}</p>
                            <h1>{nameParts[0]}</h1>
                        </div>
                        <div className="owner-hero-actions">
                            <Link href="/operator/products?create=1">
                                <Plus size={17} />
                                Add product
                            </Link>
                            <Link
                                className="owner-primary"
                                href={orderHref}
                                title={
                                    review +
                                    ' of the latest ' +
                                    recentOrders.length +
                                    ' orders need review'
                                }
                            >
                                <ClipboardCheck size={17} />
                                Review orders {review > 0 && <b>{review}</b>}
                            </Link>
                        </div>
                    </section>
                    {degradedRows.length > 0 && (
                        <nav
                            className="owner-attention"
                            aria-label="Checks needing attention"
                        >
                            <strong>
                                <Activity size={16} aria-hidden="true" />
                                Needs review
                            </strong>
                            {degradedRows.map(([id, label, href]) => (
                                <Link key={id} href={href}>
                                    {label}
                                    <span>{systemHealth?.rows[id]?.label}</span>
                                    <ChevronRight
                                        size={14}
                                        aria-hidden="true"
                                    />
                                </Link>
                            ))}
                        </nav>
                    )}
                    <section
                        className="owner-stats"
                        aria-label="Authoritative platform snapshot"
                    >
                        {[
                            [
                                CreditCard,
                                'Recorded Revenue',
                                '₹ ' + revenue.toLocaleString('en-IN'),
                                revenueDetail,
                                'cyan',
                            ],
                            [
                                Users,
                                'Total Customers',
                                metrics.customers?.toLocaleString('en-IN') ??
                                    '—',
                                'Excludes staff and owners',
                                'purple',
                            ],
                            [
                                KeyRound,
                                'Access grants',
                                metrics.entitlements.toLocaleString('en-IN'),
                                'Product entitlements',
                                'amber',
                            ],
                            [
                                Package,
                                'Public Products',
                                catalogProducts.filter((p) => p.is_public)
                                    .length +
                                    ' / ' +
                                    catalogProducts.length,
                                'Visible in the store',
                                'green',
                            ],
                        ].map(([Icon, label, value, caption, tone]) => {
                            const I = Icon as typeof Home;
                            return (
                                <article
                                    key={String(label)}
                                    className={'owner-stat ' + tone}
                                >
                                    <span>
                                        <I size={22} />
                                    </span>
                                    <div>
                                        <h2>{String(label)}</h2>
                                        <strong>{String(value)}</strong>
                                        <p>{String(caption)}</p>
                                        {tone === 'green' &&
                                            catalogProducts.length > 0 && (
                                                <progress
                                                    aria-label="Published catalog entries"
                                                    value={published}
                                                    max={catalogProducts.length}
                                                />
                                            )}
                                    </div>
                                </article>
                            );
                        })}
                    </section>
                    <div className="owner-insights">
                        <section
                            ref={revenuePanel}
                            id="owner-revenue"
                            className="owner-panel"
                        >
                            <PanelTitle
                                title="Revenue & Growth"
                                icon={ChartNoAxesCombined}
                            />
                            <p className="owner-panel-subtitle">
                                Last 20 orders, confirmed INR only · Gross by
                                order date (IST)
                            </p>
                            {selected ? (
                                <>
                                    <div
                                        className="owner-readout"
                                        aria-live="polite"
                                    >
                                        <strong>
                                            ₹
                                            {(
                                                selected.amount / 100
                                            ).toLocaleString('en-IN')}
                                        </strong>
                                        <span>{selected.label} IST</span>
                                    </div>
                                    <div
                                        className="owner-bars"
                                        role="group"
                                        aria-label="Gross revenue by date. Select a bar for its value."
                                    >
                                        {visibleDays.map(
                                            ({ day, label, amount }) => (
                                                <button
                                                    key={day}
                                                    type="button"
                                                    aria-label={
                                                        label +
                                                        ' IST, ₹' +
                                                        (
                                                            amount / 100
                                                        ).toLocaleString(
                                                            'en-IN',
                                                        )
                                                    }
                                                    aria-pressed={
                                                        day === selected.day
                                                    }
                                                    onFocus={() =>
                                                        setChosenDay(day)
                                                    }
                                                    onClick={() =>
                                                        setChosenDay(day)
                                                    }
                                                >
                                                    <span
                                                        style={{
                                                            height:
                                                                (amount / max) *
                                                                    100 +
                                                                '%',
                                                        }}
                                                    />
                                                </button>
                                            ),
                                        )}
                                    </div>
                                    <div className="owner-axis">
                                        <span>{visibleDays[0].label}</span>
                                        {visibleDays.length > 1 && (
                                            <span>
                                                {visibleDays.at(-1)?.label}
                                            </span>
                                        )}
                                    </div>
                                    {days.length > capacity && (
                                        <div className="owner-chart-controls">
                                            <button
                                                type="button"
                                                disabled={start === 0}
                                                onClick={() =>
                                                    setChosenDay(
                                                        days[start - 1].day,
                                                    )
                                                }
                                            >
                                                Earlier
                                            </button>
                                            <span>
                                                {start + 1}–{end} of{' '}
                                                {days.length} dates
                                            </span>
                                            <button
                                                type="button"
                                                disabled={end === days.length}
                                                onClick={() =>
                                                    setChosenDay(days[end].day)
                                                }
                                            >
                                                Later
                                            </button>
                                        </div>
                                    )}
                                    <details className="owner-data">
                                        <summary>Daily amounts</summary>
                                        <dl>
                                            {days.map(
                                                ({ day, label, amount }) => (
                                                    <div key={day}>
                                                        <dt>{label}</dt>
                                                        <dd>
                                                            ₹
                                                            {(
                                                                amount / 100
                                                            ).toLocaleString(
                                                                'en-IN',
                                                            )}
                                                        </dd>
                                                    </div>
                                                ),
                                            )}
                                        </dl>
                                    </details>
                                </>
                            ) : (
                                <div className="owner-start">
                                    <p>
                                        No dated, confirmed INR orders in this
                                        sample. The chart will appear when a
                                        qualifying order is recorded.
                                    </p>
                                    <Link href="/operator/payments">
                                        Review payment setup{' '}
                                        <ChevronRight size={15} />
                                    </Link>
                                </div>
                            )}
                        </section>
                        <section className="owner-panel">
                            <PanelTitle
                                icon={ShoppingCart}
                                title="Recent Orders"
                                href="/operator#commercial-orders"
                            />
                            {recentOrders.slice(0, 4).map((o) => (
                                <Link
                                    className="owner-order"
                                    key={o.id}
                                    href={`/operator#commercial-orders-${encodeURIComponent(o.id)}`}
                                >
                                    <ShoppingCart size={19} />
                                    <span>
                                        <strong>
                                            {catalogProducts.find(
                                                (p) => p.id === o.product_id,
                                            )?.name || 'Commercial order'}
                                        </strong>
                                        <small title={o.id}>
                                            #{o.id.slice(-8)} ·{' '}
                                            {dayLabel(
                                                formatIstDate(
                                                    o.created_at,
                                                    'Date unavailable',
                                                ),
                                            )}
                                        </small>
                                    </span>
                                    <div>
                                        <strong>
                                            {o.amount_minor != null &&
                                            o.currency
                                                ? formatMinorAmount(
                                                      o.amount_minor,
                                                      o.currency,
                                                  )
                                                : '—'}
                                        </strong>
                                        <em
                                            className={
                                                o.status === 'confirmed'
                                                    ? 'confirmed'
                                                    : ''
                                            }
                                        >
                                            {o.status}
                                        </em>
                                    </div>
                                </Link>
                            ))}
                            {!recentOrders.length && (
                                <div className="owner-start">
                                    <p>
                                        {metrics.orders === 0
                                            ? 'No commercial orders yet. Review incoming enquiries or check the public catalog.'
                                            : 'No orders in this recent sample.'}
                                    </p>
                                    <Link href="/operator/sales">
                                        Open sales enquiries{' '}
                                        <ChevronRight size={15} />
                                    </Link>
                                </div>
                            )}
                        </section>
                    </div>
                    <div className="owner-tools">
                        <section className="owner-panel" id="owner-health">
                            <PanelTitle
                                title="System Health"
                                href="/operator/ops"
                                label="Details"
                            />
                            <p className="owner-panel-subtitle">
                                {systemHealth
                                    ? `${healthSummary.label} · ${systemHealth.environment} · ${formatIstDateTime(systemHealth.captured_at)}`
                                    : 'Not verified · No checks received'}
                            </p>
                            <SystemHealthRows systemHealth={systemHealth} />
                        </section>
                        <section id="owner-quick" className="owner-panel">
                            <PanelTitle
                                title="Quick Tools & Actions"
                                icon={LayoutGrid}
                            />
                            <div className="owner-quick">
                                {quick.map(([label, href, Icon]) => {
                                    const I = Icon;
                                    return (
                                        <Link
                                            href={String(href)}
                                            key={String(label)}
                                        >
                                            <I size={18} />
                                            {String(label)}
                                            <ChevronRight size={15} />
                                        </Link>
                                    );
                                })}
                            </div>
                        </section>
                    </div>
                    <section className="owner-panel owner-suite">
                        <PanelTitle
                            icon={Package}
                            title="Product Suite Overview"
                            href="/operator/products"
                            label="View All Products"
                        />

                        <div className="owner-product-track" ref={track}>
                            {catalogProducts.map((p) => (
                                <article key={p.id} className="owner-product">
                                    <h3>
                                        <Package size={16} />
                                        {p.name}
                                    </h3>

                                    <Link
                                        href={`/operator/products?product=${encodeURIComponent(p.slug)}`}
                                    >
                                        <ProductArtwork
                                            src={ownerArtworkPath(p)}
                                            name={p.name}
                                            fallbackClassName="owner-product-art-unavailable"
                                            fallbackText="Artwork pending"
                                        />
                                    </Link>
                                    <div className="owner-product-state">
                                        <span>
                                            {p.is_public
                                                ? '● Public'
                                                : 'Private'}
                                        </span>
                                        <small>{p.lifecycle || p.status}</small>
                                    </div>
                                    <div className="owner-product-actions">
                                        <Link href="/operator/kslp">
                                            <KeyRound size={14} />
                                            Licensing
                                        </Link>
                                        <Link
                                            href={`/operator/products?product=${encodeURIComponent(p.slug)}`}
                                            aria-label={
                                                'Edit product ' + p.name
                                            }
                                        >
                                            <Settings size={14} />
                                            Edit product
                                        </Link>
                                    </div>
                                </article>
                            ))}
                        </div>
                        <button
                            className="owner-track-next"
                            disabled={!canAdvance}
                            aria-label="Next products"
                            onClick={() => scrollProducts(260)}
                        >
                            <ChevronRight size={18} />
                        </button>
                        <button
                            className="owner-track-previous"
                            disabled={!canBack}
                            aria-label="Previous products"
                            onClick={() => scrollProducts(-260)}
                        >
                            <ChevronRight size={18} />
                        </button>
                        {!catalogProducts.length && (
                            <p className="owner-empty">
                                No products in this catalog snapshot.
                            </p>
                        )}
                    </section>
                    <details className="owner-panel owner-totals">
                        <summary>Recent Platform Activity &amp; totals</summary>

                        <div className="owner-activity">
                            <Link href="/operator#commercial-orders">
                                <ShoppingCart />
                                <span>
                                    <strong>
                                        {metrics.orders} commercial orders
                                    </strong>
                                    <small>
                                        {metrics.confirmed_orders} confirmed
                                        orders
                                    </small>
                                </span>
                            </Link>
                            <Link href="/operator/products">
                                <Package />
                                <span>
                                    <strong>
                                        {catalogProducts.length} catalog
                                        products
                                    </strong>
                                    <small>
                                        {missingCanonicalSlugs.length
                                            ? missingCanonicalSlugs.length +
                                              ' catalog entries need review'
                                            : 'Catalog snapshot loaded'}
                                    </small>
                                </span>
                            </Link>
                            <Link href="/operator/directory">
                                <Users />
                                <span>
                                    <strong>
                                        {metrics.users} registered users
                                    </strong>
                                    <small>
                                        {metrics.organizations} organizations
                                    </small>
                                </span>
                            </Link>
                            <Link href="/operator/kslp">
                                <KeyRound />
                                <span>
                                    <strong>
                                        {metrics.entitlements} entitlements
                                    </strong>
                                    <small>Governed platform access</small>
                                </span>
                            </Link>
                        </div>
                    </details>
                </main>
            </div>
            <Dialog open={assistantOpen} onOpenChange={setAssistantOpen}>
                <DialogContent
                    className="owner-guide"
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        assistantButton.current?.focus();
                    }}
                >
                    <DialogTitle className="sr-only">Ask Kristi</DialogTitle>
                    <DialogDescription className="sr-only">
                        Guided help for Super Admin
                    </DialogDescription>
                    <div className="owner-assistant">
                        <KristiOwnerAssistant
                            counts={{
                                orders: metrics.orders,
                                customers: metrics.users,
                                products: catalogProducts.length,
                            }}
                        />
                    </div>
                </DialogContent>
            </Dialog>
            <Dialog open={searchOpen} onOpenChange={setSearchOpen}>
                <DialogContent
                    className="owner-picker"
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        searchButton.current?.focus();
                    }}
                >
                    <DialogTitle>Find a workspace or product</DialogTitle>
                    <DialogDescription>
                        Search by name. Press Escape to close.
                    </DialogDescription>
                    <input
                        autoFocus
                        aria-label="Search owner workspaces and catalog products"
                        className="rounded-lg border border-white/20 p-3"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Try payments or CodeBridge"
                    />
                    <OwnerResults
                        {...results}
                        close={() => setSearchOpen(false)}
                    />
                </DialogContent>
            </Dialog>
        </div>
    );
}
