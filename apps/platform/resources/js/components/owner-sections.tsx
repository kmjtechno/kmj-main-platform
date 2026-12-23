import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export const operations = [
    ['owner-readiness', 'System health'],
    ['owner-outbox', 'Outbox'],
    ['owner-backup-freshness', 'Backups'],
    ['owner-runtime', 'Runtime & recovery'],
    ['owner-guardrail-signals', 'Alerts'],
    ['owner-action-audit', 'Audit log'],
    ['elite-release-control', 'Release controls'],
    ['owner-stage', 'CodeBridge staging'],
] as const;

export function useOwnerSection() {
    const [fragment, setFragment] = useState('');
    useEffect(() => {
        function sync() {
            setFragment(window.location.hash.slice(1));
        }
        sync();
        window.addEventListener('hashchange', sync);
        window.addEventListener('popstate', sync);
        const stop = router.on('navigate', sync);
        return () => {
            stop();
            window.removeEventListener('hashchange', sync);
            window.removeEventListener('popstate', sync);
        };
    }, []);
    useEffect(() => {
        if (
            /^(commercial-orders-|gateway-|webhook-setup$|payment-live-requirements$|sandbox-settlement-evidence$|product-revenue-readiness$)/.test(
                fragment,
            )
        )
            document
                .getElementById(fragment)
                ?.scrollIntoView({ block: 'center' });
    }, [fragment]);
    return fragment;
}

export function OwnerSections({
    items,
    active,
    label,
}: {
    items: readonly (readonly [string, string])[];
    active: string;
    label: string;
}) {
    return (
        <nav aria-label={label} className="owner-sections">
            {items.map(([id, title]) => (
                <a
                    key={id}
                    href={'#' + id}
                    aria-current={active === id ? 'location' : undefined}
                >
                    {title}
                </a>
            ))}
        </nav>
    );
}
