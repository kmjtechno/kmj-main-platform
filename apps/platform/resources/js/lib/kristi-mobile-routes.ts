export type KristiMobileNavItem = {
    id: string;
    label: string;
    href: string;
};

export const KRISTI_MOBILE_NAV_ITEMS: KristiMobileNavItem[] = [
    { id: 'kristi', label: 'Kristi', href: '/operator/kristi-mobile' },
    { id: 'command', label: 'Home', href: '/operator' },
    { id: 'ops', label: 'Ops', href: '/operator/ops' },
    { id: 'payments', label: 'Pay', href: '/operator/payments' },
    { id: 'products', label: 'Catalog', href: '/operator/products' },
];

export function isNavItemActive(currentPath: string, href: string): boolean {
    if (href === '/operator') {
        return currentPath === '/operator' || currentPath === '/operator/';
    }
    return currentPath === href || currentPath.startsWith(`${href}/`);
}
