import { Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    Boxes,
    Building2,
    Globe2,
    LayoutDashboard,
    ExternalLink,
    LogIn,
    Scale,
    Send,
} from 'lucide-react';
import LockedBrand from '@/components/locked-brand';
import KristiSupport from '@/components/public/kristi-support';
import { useWebsite } from '@/lib/website';
import { getIstYear } from '@/lib/format-ist-date-time';
import '../../css/locked-landing.css';
import '../../css/public-theme.css';

type FooterProduct = { slug: string; name: string };
const sections = [
    [
        'Company',
        [
            ['About Us', '/company'],
            ['Our Capabilities', '/capabilities'],
            ['Industries', '/#industries'],
            ['Trust & Security', '/trust'],
        ],
    ],
    [
        'Resources',
        [
            ['Product catalogue', '/products'],
            ['Project guides', '/projects'],
            ['Contact sales', '/contact-sales'],
            ['Roadmap', '/#roadmap'],
            ['Support', '/#contact'],
        ],
    ],
    [
        'Legal',
        [
            ['Terms & Conditions', '/terms'],
            ['Privacy Policy', '/privacy'],
            ['Refund Policy', '/refund-policy'],
            ['Acceptable Use', '/acceptable-use'],
            ['Cookie Policy', '/cookie-policy'],
        ],
    ],
] as const;

const sectionIcons = {
    Company: Building2,
    Resources: BookOpen,
    Legal: Scale,
};

export default function PublicSiteFooter({
    products = [],
    support = true,
}: {
    products?: FooterProduct[];
    support?: boolean;
}) {
    const { auth, operator } = usePage().props;
    const ownerEnabled = (operator as { enabled?: boolean })?.enabled === true;
    const website = useWebsite();
    return (
        <>
            {support && website.features.kristi && <KristiSupport />}
            <footer className="lock-footer kmj-public-footer">
                <div className="lock-footer-main">
                    <div>
                        <LockedBrand compact />
                        <p>
                            AI-powered platforms, immersive systems and
                            intelligent solutions for a connected world.
                        </p>
                        <Link href="/#contact">
                            Connect with KMJ TECHNO <ArrowRight size={12} />
                        </Link>
                    </div>
                    <div>
                        <h3>
                            <Boxes aria-hidden="true" size={15} />
                            Products
                        </h3>
                        {products.slice(0, 10).map((product) => (
                            <Link
                                key={product.slug}
                                href={'/products/' + product.slug}
                            >
                                {product.name.replace('KMJ ', '')}
                            </Link>
                        ))}
                        <Link href="/products">
                            Explore all products <ArrowRight size={12} />
                        </Link>
                    </div>
                    {sections.map(([title, links]) => {
                        const Icon = sectionIcons[title];

                        return (
                            <div key={title}>
                                <h3>
                                    <Icon aria-hidden="true" size={15} />
                                    {title}
                                </h3>
                                {links.map(([label, href]) => (
                                    <Link key={label} href={href}>
                                        {label}
                                    </Link>
                                ))}
                                {title === 'Company' &&
                                    website.team_published && (
                                        <Link href="/team">Team</Link>
                                    )}
                            </div>
                        );
                    })}
                    <div>
                        <h3 id="contact">
                            <Send aria-hidden="true" size={15} />
                            Stay Connected
                        </h3>
                        <p>Discuss your project with KMJ TECHNO.</p>
                        <a
                            className="lock-outline"
                            href="https://www.linkedin.com/company/kmj-techno/"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <ExternalLink aria-hidden="true" size={15} />
                            Contact our team <ArrowRight size={12} />
                        </a>
                        <a
                            href="https://www.linkedin.com/company/kmj-techno/"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <Globe2 aria-hidden="true" size={14} />
                            International B2B enquiries <ArrowRight size={12} />
                        </a>
                        {auth.user ? (
                            <Link
                                href={
                                    ownerEnabled ? '/super-admin' : '/dashboard'
                                }
                            >
                                <LayoutDashboard aria-hidden="true" size={14} />
                                Dashboard
                            </Link>
                        ) : (
                            <Link href="/login">
                                <LogIn aria-hidden="true" size={14} />
                                Sign in
                            </Link>
                        )}
                    </div>
                </div>
                <div className="lock-copyright">
                    <span>
                        © {getIstYear()} KMJ TECHNO. All rights reserved.
                    </span>
                    <span>Engineered for a connected world.</span>
                </div>
            </footer>
        </>
    );
}
