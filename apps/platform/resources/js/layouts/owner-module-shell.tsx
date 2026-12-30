import { Link, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import {
    Activity,
    Bell,
    Boxes,
    ChartNoAxesCombined,
    ChevronRight,
    Cloud,
    CreditCard,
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
    Rocket,
    Search,
    HelpCircle,
    Sparkles,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Users,
    type LucideIcon,
} from 'lucide-react';
import LockedBrand from '@/components/locked-brand';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import '../../css/owner-lock.css';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import {
    OwnerGroup,
    OwnerResults,
    useOwnerDrawer,
} from '@/components/owner-navigation';
import '../../css/owner-module-shell.css';
import '../../css/owner-workspace.css';

type Workspace = {
    label: string;
    href: string;
    icon: LucideIcon;
};

// The owner subpages reuse the visual vocabulary of /operator, without
// changing customer pages, authorization, product rights or data fetching.
const groups: { title: string; items: Workspace[] }[] = [
    {
        title: 'BUSINESS',
        items: [
            {
                label: 'Products & Catalog',
                href: '/operator/products',
                icon: Package,
            },

            {
                label: 'Sales Enquiries',
                href: '/operator/sales',
                icon: Inbox,
            },
            {
                label: 'Support cases',
                href: '/operator/support-cases',
                icon: Inbox,
            },
            {
                label: 'Staff directory',
                href: '/operator/staff',
                icon: Users,
            },
            {
                label: 'Customers & Orgs',
                href: '/operator/directory',
                icon: Users,
            },
            {
                label: 'Orders & Payments',
                href: '/operator#commercial-orders',
                icon: ShoppingCart,
            },
            {
                label: 'Payment Gateways',
                href: '/operator/payments',
                icon: CreditCard,
            },
            {
                label: 'KMJ Licensing Hub',
                href: '/operator/kslp',
                icon: KeyRound,
            },
            {
                label: 'Revenue & Analytics',
                href: '/super-admin#owner-revenue',
                icon: ChartNoAxesCombined,
            },
        ],
    },
    {
        title: 'PLATFORM',
        items: [
            {
                label: 'CodeBridge & Devices',
                href: '/services/kmj-codebridge#codebridge-device-control',
                icon: Boxes,
            },
            {
                label: 'Kristi AI Control',
                href: '/operator/kristi',
                icon: Sparkles,
            },
            {
                label: 'ModelFabric & AI',
                href: '/operator/modelfabric',
                icon: Gauge,
            },
            {
                label: 'Platform operations',
                href: '/operator/ops',
                icon: Cloud,
            },
            {
                label: 'OmniDesk Relay',
                href: '/operator/omnidesk/relay',
                icon: Globe2,
            },
            {
                label: 'Cinema product settings',
                href: '/operator/products?product=kmj-cinema-platform',
                icon: Gauge,
            },
            {
                label: 'Calibration product settings',
                href: '/operator/products?product=kmj-calibration-pro',
                icon: Gauge,
            },
            {
                label: 'Content & Website',
                href: '/operator/website',
                icon: FileText,
            },
            {
                label: 'KMJ Mailbox',
                href: '/operator/mail',
                icon: Mail,
            },
            {
                label: 'KMJ Mail Engine',
                href: '/operator/mail-engine',
                icon: Settings,
            },
        ],
    },
    {
        title: 'OPERATIONS',
        items: [
            {
                label: 'Outbox',
                href: '/operator/ops#owner-outbox',
                icon: Inbox,
            },
            {
                label: 'Runtime & Recovery',
                href: '/operator/ops#owner-runtime',
                icon: Activity,
            },
            {
                label: 'Release Controls',
                href: '/operator/ops#elite-release-control',
                icon: Rocket,
            },
            {
                label: 'CodeBridge Staging',
                href: '/operator/ops#owner-stage',
                icon: Cloud,
            },
            {
                label: 'System Health',
                href: '/operator/ops#owner-readiness',
                icon: Activity,
            },
            {
                label: 'Backups & Restore',
                href: '/operator/ops#owner-backup-freshness',
                icon: Database,
            },
            {
                label: 'Security & Access',
                href: '/settings/security',
                icon: ShieldCheck,
            },
            {
                label: 'Audit Logs',
                href: '/operator/ops#owner-action-audit',
                icon: FileText,
            },
            {
                label: 'Monitoring & Alerts',
                href: '/operator/ops#owner-guardrail-signals',
                icon: Bell,
            },

            {
                label: 'Release Center',
                href: '/operator/release-center',
                icon: Rocket,
            },
            {
                label: 'Personal profile',
                href: '/settings/profile',
                icon: Users,
            },
            {
                label: 'Settings & Configuration',
                href: '/operator#owner-settings',
                icon: Settings,
            },
        ],
    },
];

export default function OwnerModuleShell({
    children,
}: {
    children: ReactNode;
}) {
    const page = usePage();
    const { auth } = page.props;
    const systemHealth = (
        page.props as {
            systemHealth?: {
                rows?: Record<string, { status?: string } | undefined>;
            } | null;
        }
    ).systemHealth;
    const pageUrl = page.url;
    const statusDotColor = (() => {
        const statuses = Object.values(systemHealth?.rows ?? {}).map(
            (row) => row?.status,
        );
        if (statuses.includes('degraded')) return '#ff8989';
        if (statuses.includes('partial')) return '#d9b778';
        if (statuses.length && statuses.every((status) => status === 'healthy'))
            return '#65d6a2';
        return '#9eacb8';
    })();
    const url = pageUrl.split(/[?#]/)[0];
    const isMailPage = url === '/operator/mail';
    const [mailSearch, setMailSearch] = useState(
        new URLSearchParams(pageUrl.split('?')[1] ?? '').get('q') ?? '',
    );
    const searchRef = useRef<HTMLInputElement>(null);
    const name = auth.user?.name?.trim() || 'Platform Owner';
    const parts = name.split(/\s+/);
    const initials = (
        (parts[0]?.[0] ?? '') + (parts.at(-1)?.[0] ?? '')
    ).toLocaleUpperCase();
    const [navOpen, setNavOpen] = useState(false);
    const [activeHash, setActiveHash] = useState('');
    const menuButton = useRef<HTMLButtonElement>(null);
    useOwnerDrawer(navOpen, setNavOpen, menuButton);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const searchTrigger = useRef<HTMLButtonElement>(null);
    function openPicker() {
        setNavOpen(false);
        setQuery('');
        setOpen(true);
    }
    const matches = [
        { label: 'Dashboard', href: '/super-admin' },
        { label: 'Command Center', href: '/operator' },
        ...groups.flatMap((g) => g.items),
    ]
        .filter((item) =>
            item.label.toLowerCase().includes(query.trim().toLowerCase()),
        )
        .map(({ label, href }) => ({ label, href, category: 'Workspace' }));
    useEffect(() => {
        const syncHash = () => setActiveHash(window.location.hash);
        syncHash();
        window.addEventListener('hashchange', syncHash);
        return () => window.removeEventListener('hashchange', syncHash);
    }, [url]);

    useEffect(() => {
        const shortcut = (event: KeyboardEvent) => {
            if (
                (event.ctrlKey || event.metaKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                if (isMailPage) searchRef.current?.focus();
                else openPicker();
            }
            if (
                event.key === 'Escape' &&
                document.activeElement === searchRef.current
            ) {
                searchRef.current?.blur();
            }
        };
        window.addEventListener('keydown', shortcut);
        return () => window.removeEventListener('keydown', shortcut);
    }, [isMailPage]);

    useEffect(() => {
        if (!navOpen) return;

        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;
            setNavOpen(false);
            menuButton.current?.focus();
        };
        window.addEventListener('keydown', closeOnEscape);
        return () => window.removeEventListener('keydown', closeOnEscape);
    }, [navOpen]);

    const productSlug = new URLSearchParams(
        pageUrl.split('#')[0].split('?')[1] ?? '',
    ).get('product');
    const selectedProductHref = productSlug
        ? '/operator/products?product=' + encodeURIComponent(productSlug)
        : null;
    const productShortcut = groups.some((group) =>
        group.items.some((item) => item.href === selectedProductHref),
    );
    const orderActive =
        activeHash === '#commercial-orders' ||
        activeHash.startsWith('#commercial-orders-');
    function current(href: string) {
        if (url.startsWith('/operator/codebridge/'))
            return (
                href === '/services/kmj-codebridge#codebridge-device-control'
            );
        if (url === '/operator/products' && productShortcut)
            return href === selectedProductHref;
        if (href === '/operator/mail-engine')
            return (
                url === href ||
                url.startsWith('/operator/mail-engine/') ||
                url === '/operator/mail/smtp'
            );
        if (href === '/operator#owner-settings')
            return url === '/operator' && activeHash === '#owner-settings';
        if (href === '/operator')
            return (
                url === '/operator' &&
                !orderActive &&
                activeHash !== '#owner-settings'
            );
        if (href === '/operator#commercial-orders')
            return url === '/operator' && orderActive;
        if (url === '/operator/ops')
            return (
                href ===
                (activeHash
                    ? url + activeHash
                    : '/operator/ops#owner-readiness')
            );
        return href.split('#')[0] === url;
    }
    return (
        <div
            className="owner-lock owner-module-shell kmj-panel dark"
            data-owner-design="command-center-v1"
            data-owner-mail={isMailPage ? 'true' : undefined}
        >
            <a className="owner-skip" href="#owner-main">
                Skip to owner module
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
                    type="button"
                    className="owner-mobile-nav"
                    aria-label={
                        navOpen
                            ? 'Close owner navigation'
                            : 'Open owner navigation'
                    }
                    aria-controls="owner-module-navigation"
                    aria-expanded={navOpen}
                    onClick={() => setNavOpen((open) => !open)}
                >
                    <Menu aria-hidden="true" />
                </button>
                {isMailPage ? (
                    <>
                        <form
                            action="/operator/mail"
                            method="get"
                            role="search"
                            className="owner-mail-global-search"
                        >
                            <Search size={18} aria-hidden="true" />
                            <input
                                ref={searchRef}
                                type="search"
                                name="q"
                                maxLength={80}
                                value={mailSearch}
                                onChange={(event) =>
                                    setMailSearch(event.target.value)
                                }
                                placeholder="Search mail, people or subject"
                                aria-label="Search your private KMJ mailbox"
                            />
                            <kbd>Ctrl + K</kbd>
                        </form>
                        <a
                            href="#kmj-ai-copilot"
                            className="owner-mail-ai-link"
                            aria-label="Open KMJ Mail AI Copilot"
                        >
                            <Sparkles size={15} aria-hidden="true" /> KMJ AI
                        </a>
                        <Link
                            href="/operator/ops#owner-guardrail-signals"
                            aria-label="Open notification and monitoring alerts"
                            className="owner-mail-header-icon"
                        >
                            <Bell size={19} aria-hidden="true" />
                        </Link>
                        <Link
                            href="/operator/mail-engine"
                            aria-label="Open Mail Engine administration"
                            className="owner-mail-header-icon"
                        >
                            <Settings size={19} aria-hidden="true" />
                        </Link>
                        <a
                            href="#kmj-mail-help"
                            aria-label="KMJ Mail help and limitations"
                            className="owner-mail-header-icon"
                        >
                            <HelpCircle size={19} aria-hidden="true" />
                        </a>
                    </>
                ) : (
                    <>
                        <button
                            type="button"
                            className="owner-search"
                            ref={searchTrigger}
                            onClick={openPicker}
                            aria-label="Open Command Center search"
                            aria-labelledby="owner-find-workspace owner-shortcut"
                            aria-keyshortcuts="Control+k Meta+k"
                        >
                            <Search size={17} aria-hidden="true" />
                            <span id="owner-find-workspace">
                                Find a workspace
                            </span>
                            <kbd id="owner-shortcut">Ctrl K</kbd>
                        </button>
                        <Dialog open={open} onOpenChange={setOpen}>
                            <DialogContent
                                className="owner-picker"
                                onCloseAutoFocus={(event) => {
                                    event.preventDefault();
                                    searchTrigger.current?.focus();
                                }}
                            >
                                <DialogTitle>Find a workspace</DialogTitle>
                                <DialogDescription>
                                    Search by name. Press Escape to close.
                                </DialogDescription>
                                <input
                                    autoFocus
                                    aria-label="Search owner workspaces"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder="Try payments or backups"
                                />
                                <OwnerResults
                                    items={matches}
                                    total={matches.length}
                                    close={() => setOpen(false)}
                                />
                            </DialogContent>
                        </Dialog>
                        <Link
                            href="/operator/ops"
                            className="owner-status"
                            aria-current={
                                url === '/operator/ops' ? 'page' : undefined
                            }
                        >
                            <span style={{ background: statusDotColor }} />
                            System Status
                        </Link>
                    </>
                )}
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
                    aria-current={url === '/super-admin' ? 'page' : undefined}
                    onClick={() => {
                        setNavOpen(false);
                        setActiveHash('');
                    }}
                >
                    <Home size={17} aria-hidden="true" />
                    Dashboard
                </Link>
                <Link
                    href="/operator"
                    aria-current={
                        url === '/operator' &&
                        !orderActive &&
                        activeHash !== '#owner-settings'
                            ? 'page'
                            : undefined
                    }
                    onClick={() => {
                        setNavOpen(false);
                        setActiveHash('');
                    }}
                >
                    <Gauge size={17} aria-hidden="true" />
                    Command Center
                    <ChevronRight size={12} aria-hidden="true" />
                </Link>
                {groups.map((group) => (
                    <OwnerGroup
                        key={group.title}
                        title={group.title}
                        expanded={
                            group.title === 'BUSINESS' ||
                            group.items.some((item) => current(item.href))
                        }
                    >
                        {group.items.map(({ label, href, icon: Icon }) => (
                            <Link
                                key={label}
                                href={href}
                                aria-current={
                                    current(href) ? 'page' : undefined
                                }
                                onClick={() => {
                                    setNavOpen(false);
                                    setActiveHash(
                                        href.includes('#')
                                            ? '#' + href.split('#')[1]
                                            : '',
                                    );
                                }}
                            >
                                <Icon size={17} aria-hidden="true" />
                                {label}
                            </Link>
                        ))}
                    </OwnerGroup>
                ))}
                <Link
                    href="/super-admin#owner-kristi"
                    className="owner-sidebar-kristi"
                    onClick={() => setNavOpen(false)}
                >
                    <img src="/assets/locked/kristi-owner.webp" alt="" />
                    <div>
                        <strong>Kristi AI Assistant</strong>
                        <small>Open guided assistant</small>
                        <em>Guided mode</em>
                    </div>
                </Link>
            </aside>
            <div className="owner-body owner-module-body">
                <main id="owner-main" className="owner-main owner-module-main">
                    <div className="owner-module-content">{children}</div>
                </main>
            </div>
        </div>
    );
}
