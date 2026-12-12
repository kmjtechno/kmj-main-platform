import { Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    Boxes,
    Building2,
    Factory,
    House,
    LayoutDashboard,
    LifeBuoy,
    Lightbulb,
    LogIn,
    Mail,
    Menu,
    Phone,
    Search,
    UserPlus,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import LockedBrand from '@/components/locked-brand';
import PublicLanguageSwitch from '@/components/public-language-switch';
import PublicMotion from '@/components/public-motion';
import { useWebsite } from '@/lib/website';
import '../../css/locked-landing.css';
import '../../css/public-theme.css';
import '../../css/public-motion.css';
import '../../css/public-polish.css';

// This shared header also renders in the standalone visual-preview build,
// which does not generate Laravel Wayfinder route modules.
const register = () => '/register';

const navigation = [
    ['Home', '/'],
    ['Company', '/company'],
    ['Products', '/products'],
    ['Solutions', '/capabilities'],
    ['Industries', '/#industries'],
    ['Resources', '/products'],
    ['Support', '/#contact'],
];

// Icons are shown in the compact menu, where they help scanning.
const navigationIcons: Record<string, typeof House> = {
    Home: House,
    Company: Building2,
    Products: Boxes,
    Solutions: Lightbulb,
    Industries: Factory,
    Resources: BookOpen,
    Support: LifeBuoy,
};

export default function PublicSiteHeader() {
    const { auth, publicSite, operator, localization } = usePage().props;
    const { url } = usePage();
    const [open, setOpen] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const ownerEnabled = (operator as { enabled?: boolean })?.enabled === true;
    const registrationAvailable = publicSite?.registration_available === true;
    const dashboardHref = ownerEnabled ? '/super-admin' : '/dashboard';
    const currentPath = url.split('?')[0].split('#')[0];
    // The owner turns the language button on in the admin panel. A visitor
    // who already saved Hindi always keeps a way back to English.
    const { features } = useWebsite();
    const showLanguage =
        features.language_button || localization?.locale === 'hi';
    return (
        <>
            <a className="lock-skip" href="#main-content">
                Skip to main content
            </a>
            <PublicMotion />
            <header
                className="lock-header kmj-public-header"
                onKeyDown={(event) => {
                    if (open && event.key === 'Escape') {
                        setOpen(false);
                        menuButton.current?.focus();
                    }
                }}
            >
                <Link href="/" aria-label="KMJ TECHNO home">
                    <LockedBrand compact />
                </Link>
                <nav
                    id="public-mobile-nav"
                    aria-label="Primary navigation"
                    className={open ? 'is-open' : ''}
                >
                    {navigation.map(([label, href]) => {
                        const Icon = navigationIcons[label];

                        return (
                            <Link
                                key={label}
                                href={href}
                                onClick={() => setOpen(false)}
                                aria-current={
                                    currentPath === href &&
                                    label !== 'Resources'
                                        ? 'page'
                                        : undefined
                                }
                                className={
                                    currentPath === href &&
                                    label !== 'Resources'
                                        ? 'active'
                                        : ''
                                }
                            >
                                <Icon
                                    aria-hidden="true"
                                    className="kmj-nav-icon"
                                    size={17}
                                />
                                {label}
                            </Link>
                        );
                    })}
                    <div className="lock-mobile-account">
                        {showLanguage && (
                            <PublicLanguageSwitch className="lock-mobile-language" />
                        )}
                        {auth.user ? (
                            <Link
                                href={dashboardHref}
                                onClick={() => setOpen(false)}
                            >
                                My dashboard
                            </Link>
                        ) : (
                            <>
                                <Link
                                    href="/login"
                                    onClick={() => setOpen(false)}
                                >
                                    Sign in
                                </Link>
                                {registrationAvailable ? (
                                    <Link
                                        href={register()}
                                        onClick={() => setOpen(false)}
                                    >
                                        Create account
                                    </Link>
                                ) : (
                                    <span
                                        role="status"
                                        className="lock-registration-paused"
                                    >
                                        Registration paused
                                    </span>
                                )}
                            </>
                        )}
                    </div>
                </nav>
                <Link
                    className="lock-search"
                    href="/products#product-search"
                    aria-label="Search products and solutions"
                >
                    <Search size={18} />
                </Link>
                {showLanguage && (
                    <PublicLanguageSwitch className="lock-language" />
                )}
                <Link href="/#contact" className="lock-primary lock-contact">
                    Contact Us <ArrowRight size={13} />
                </Link>
                <div className="lock-auth" aria-label="Account access">
                    {auth.user ? (
                        <Link href={dashboardHref} className="lock-auth-login">
                            <LayoutDashboard aria-hidden="true" size={15} />
                            Dashboard
                        </Link>
                    ) : (
                        <>
                            <Link href="/login" className="lock-auth-login">
                                <LogIn aria-hidden="true" size={15} />
                                Sign in
                            </Link>
                            {registrationAvailable ? (
                                <Link
                                    href={register()}
                                    className="lock-auth-register"
                                    aria-label="Create KMJ TECHNO account"
                                >
                                    <UserPlus aria-hidden="true" size={15} />
                                    Create account
                                </Link>
                            ) : (
                                <span
                                    role="status"
                                    className="lock-registration-paused"
                                    title="Verification email delivery is temporarily unavailable"
                                >
                                    Registration paused
                                </span>
                            )}
                        </>
                    )}
                </div>
                <button
                    ref={menuButton}
                    type="button"
                    className="lock-menu"
                    aria-label={open ? 'Close navigation' : 'Open navigation'}
                    aria-controls="public-mobile-nav"
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                >
                    {open ? <X /> : <Menu />}
                </button>
                <div className="kmj-header-contact">
                    <a
                        className="kmj-header-email"
                        href="mailto:info@kmjtechno.com"
                    >
                        <Mail aria-hidden="true" size={14} />
                        <span>info@kmjtechno.com</span>
                    </a>
                    <a className="kmj-header-phone" href="tel:+919200097888">
                        <Phone aria-hidden="true" size={14} />
                        <span>+91-9200097888</span>
                    </a>
                </div>
            </header>
        </>
    );
}
