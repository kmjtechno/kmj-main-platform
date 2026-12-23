import { Link } from '@inertiajs/react';
import {
    ChevronRight,
    Boxes,
    ShieldCheck,
    SlidersHorizontal,
    Activity,
} from 'lucide-react';

const sections = [
    {
        title: 'Business & storefront',
        icon: Boxes,
        links: [
            [
                'Products & pricing',
                '/operator/products',
                'Catalog, plans and visibility',
            ],
            [
                'Website & team',
                '/operator/website',
                'Homepage, roadmap and team profiles',
            ],
            [
                'Payment gateways',
                '/operator/payments',
                'Providers, webhooks and settlement proof',
            ],
            [
                'Licensing Hub',
                '/operator/kslp',
                'Product licensing and access policies',
            ],
        ],
    },
    {
        title: 'Identity & access',
        icon: ShieldCheck,
        links: [
            [
                'Personal profile',
                '/settings/profile',
                'Your name and account details',
            ],
            [
                'Account security',
                '/settings/security',
                'Sign-in and account protection',
            ],
            [
                'Customers & organizations',
                '/operator/directory',
                'Review people and memberships',
            ],
        ],
    },
    {
        title: 'Services & integrations',
        icon: SlidersHorizontal,
        links: [
            [
                'Mail Engine',
                '/operator/mail-engine',
                'Delivery configuration and service health',
            ],
            [
                'ModelFabric',
                '/operator/modelfabric',
                'AI providers and model routing',
            ],
            [
                'CodeBridge',
                '/services/kmj-codebridge#codebridge-device-control',
                'Devices and project access',
            ],
            [
                'OmniDesk Relay',
                '/operator/omnidesk/relay',
                'Relay service configuration',
            ],
        ],
    },
    {
        title: 'Operations & evidence',
        icon: Activity,
        links: [
            [
                'System health',
                '/operator/ops#owner-readiness',
                'Server resources and readiness',
            ],
            [
                'Backup status',
                '/operator/ops#owner-backup-freshness',
                'Inspect backup freshness',
            ],
            [
                'Release controls',
                '/operator/ops#elite-release-control',
                'Review staging and production gates',
            ],
            [
                'Audit log',
                '/operator/ops#owner-action-audit',
                'Inspect recorded actions',
            ],
        ],
    },
] as const;

export default function OwnerSettings() {
    return (
        <div id="owner-settings" className="owner-settings-grid">
            {sections.map(({ title, icon: Icon, links }) => (
                <section key={title}>
                    <h2>
                        <Icon size={18} aria-hidden="true" />
                        {title}
                    </h2>
                    {links.map(([name, href, description]) => (
                        <Link key={href} href={href}>
                            <span>
                                <strong>{name}</strong>
                                <small>{description}</small>
                            </span>
                            <ChevronRight size={16} aria-hidden="true" />
                        </Link>
                    ))}
                </section>
            ))}
        </div>
    );
}
