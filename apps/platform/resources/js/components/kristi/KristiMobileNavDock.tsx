import {
    KRISTI_MOBILE_NAV_ITEMS,
    isNavItemActive,
    type KristiMobileNavItem,
} from '@/lib/kristi-mobile-routes';

type KristiMobileNavDockProps = {
    currentPath: string;
    items?: KristiMobileNavItem[];
};

export function KristiMobileNavDock({
    currentPath,
    items = KRISTI_MOBILE_NAV_ITEMS,
}: KristiMobileNavDockProps) {
    return (
        <nav
            aria-label="Kristi mobile owner navigation"
            className="fixed inset-x-0 bottom-0 z-40 border-t border-slate-800 bg-slate-950/95 px-2 py-2 backdrop-blur md:hidden"
        >
            <ul className="mx-auto grid max-w-md grid-cols-5 gap-1">
                {items.map((item) => {
                    const active = isNavItemActive(currentPath, item.href);
                    return (
                        <li key={item.id}>
                            <a
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={`flex min-h-11 items-center justify-center rounded-xl px-2 text-xs font-semibold transition ${
                                    active
                                        ? 'bg-cyan-500/20 text-cyan-200'
                                        : 'text-slate-400 hover:bg-slate-900 hover:text-slate-100'
                                }`}
                            >
                                {item.label}
                            </a>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
