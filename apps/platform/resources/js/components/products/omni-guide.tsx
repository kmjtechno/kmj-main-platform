import {
    AppWindow,
    ArrowUpRight,
    AudioLines,
    ClipboardCopy,
    FileUp,
    Gauge,
    History,
    KeyRound,
    Link2,
    MessageSquare,
    Monitor,
    MonitorCog,
    MousePointer2,
    Network,
    Power,
    RefreshCw,
    ShieldCheck,
    Terminal,
    Users,
    Video,
    Plus,
    Check,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { rupees, type ProductPrices } from '@/lib/price-labels';
import './omni-guide.css';

// Source identifiers refer to the dated internal comparison audit. No vendor
// URLs are shipped to or rendered in the customer comparison.
type Source =
    | 'ad'
    | 'settings'
    | 'session'
    | 'transfer'
    | 'wake'
    | 'history'
    | 'desk'
    | 'display'
    | 'host'
    | 'terminal'
    | 'viewer'
    | 'lan'
    | 'wol'
    | 'classic'
    | 'client'
    | 'options'
    | 'roles'
    | 'access'
    | 'self';
type Reference = [string, Source] | null;
type Profile = 'Personal' | 'Professional' | 'Business' | 'Enterprise';
type Topic = {
    icon: LucideIcon;
    name: string;
    detail: string;
    check: string;
    profile: Profile | null;
    evidence: string;
    alternatives: [Reference, Reference, Reference];
};

const topics: Topic[] = [
    {
        icon: MousePointer2,
        name: 'Remote control',
        profile: 'Personal',
        evidence: 'Host consent and input',
        detail: 'Watch a colleague reproduce an error, then request keyboard and mouse control to help fix it.',
        check: 'Decline the first request, approve the next one and confirm that disconnecting stops input.',
        alternatives: [
            ['Screen control', 'ad'],
            ['Remote control', 'viewer'],
            ['Keyboard and mouse', 'roles'],
        ],
    },
    {
        icon: Link2,
        name: 'Invites and pairing',
        profile: 'Personal',
        evidence: 'Invite and pairing code',
        detail: 'Share a private invitation or pair by code. Check the name of the person at the other end before you accept.',
        check: 'Use a private channel and check how an incorrect code is handled.',
        alternatives: [
            ['Session invitations', 'ad'],
            null,
            ['Device ID', 'client'],
        ],
    },
    {
        icon: Network,
        name: 'Direct and relay connections',
        profile: null,
        evidence: 'LAN discovery and relay path',
        detail: 'Find a nearby test PC on the local network. When the direct route is unavailable, the client can try a relay.',
        check: 'Compare a local connection with a permitted relay test and note how each reconnects.',
        alternatives: [
            ['Direct connection settings', 'settings'],
            ['LAN by IP', 'lan'],
            ['Distributed relays on Pro', 'self'],
        ],
    },
    {
        icon: ShieldCheck,
        name: 'Access controls',
        profile: null,
        evidence: 'Control switch and password reset',
        detail: 'Turn off remote control between visits and rotate the session password when the support call ends.',
        check: 'Verify that the old password no longer works before handing the PC back.',
        alternatives: [
            ['Session permissions', 'session'],
            null,
            ['Permission settings', 'options'],
        ],
    },
    {
        icon: FileUp,
        name: 'File transfer',
        profile: 'Personal',
        evidence: 'File picker and transfer',
        detail: 'Choose a sample log or drag a test file into your workflow to move it between machines.',
        check: 'Use a harmless file and compare the received copy with the original.',
        alternatives: [
            ['File manager', 'transfer'],
            ['File transfer', 'viewer'],
            ['File permissions', 'roles'],
        ],
    },
    {
        icon: ClipboardCopy,
        name: 'Clipboard',
        profile: 'Personal',
        evidence: 'Send and retrieve text',
        detail: 'Copy an error code into the support PC or send a short piece of text back to the host.',
        check: 'Test both directions with plain text. Keep passwords out of the clipboard.',
        alternatives: [
            ['Text and files', 'transfer'],
            ['Two-way sync', 'viewer'],
            ['Clipboard sync', 'client'],
        ],
    },
    {
        icon: Monitor,
        name: 'Multiple displays',
        profile: 'Professional',
        evidence: 'Monitor selector',
        detail: 'Move from the screen showing the error to the monitor with the application settings.',
        check: 'Switch displays and confirm that the pointer still lands on the intended control.',
        alternatives: [
            ['Display switching', 'session'],
            ['Monitor switching', 'viewer'],
            ['Monitor toolbar', 'options'],
        ],
    },
    {
        icon: Gauge,
        name: 'Stream quality',
        profile: null,
        evidence: 'Quality selector',
        detail: 'Adjust the image quality when text looks soft or a slower link makes a session feel unresponsive.',
        check: 'Read the same line of small text at two settings and compare pointer response.',
        alternatives: [
            ['Image quality', 'display'],
            ['Speed or quality', 'viewer'],
            ['Image quality', 'options'],
        ],
    },
    {
        icon: AudioLines,
        name: 'Remote audio',
        profile: 'Professional',
        evidence: 'PC audio output',
        detail: 'Listen for a sound from the remote application. This control is for computer audio. Two-way voice calling is unverified.',
        check: 'With consent, play a test sound and confirm that muting stops it.',
        alternatives: [
            ['Audio controls', 'session'],
            ['Computer sound', 'viewer'],
            ['Audio permissions', 'options'],
        ],
    },
    {
        icon: Video,
        name: 'Session recording',
        profile: 'Professional',
        evidence: 'Local WebM capture',
        detail: 'Save a short demonstration of a fix for a teammate. Ask everyone for permission before recording.',
        check: 'Stop the capture, replay the WebM locally and remove the test copy when finished.',
        alternatives: [
            ['Screen recording', 'ad'],
            ['Session recording', 'viewer'],
            ['Recording settings', 'client'],
        ],
    },
    {
        icon: MessageSquare,
        name: 'Session chat',
        profile: 'Business',
        evidence: 'Text messages',
        detail: 'Exchange an error message or a short set of steps without changing the remote desktop.',
        check: 'Confirm delivery on both screens. Never send sign-in details in a chat.',
        alternatives: [
            ['Text chat', 'ad'],
            ['Chat on paid plans', 'viewer'],
            null,
        ],
    },
    {
        icon: KeyRound,
        name: 'Unattended access',
        profile: 'Professional',
        evidence: 'Opt-in access setting',
        detail: 'Prepare a dedicated test computer for an approved maintenance visit when nobody is at the desk.',
        check: 'Remove the permission after the visit and check that a new connection needs approval.',
        alternatives: [
            ['Unattended access', 'ad'],
            ['Host and Easy Access', 'host'],
            ['Service and password', 'access'],
        ],
    },
    {
        icon: Power,
        name: 'Wake-on-LAN',
        profile: 'Personal',
        evidence: 'Wake request',
        detail: 'Send a wake request to a sleeping PC on a compatible network. The adapter and firmware must support waking.',
        check: 'Check the power state on site. Sending a packet alone cannot confirm a successful wake.',
        alternatives: [['Wake-on-LAN', 'wake'], ['Remote wake', 'wol'], null],
    },
    {
        icon: Users,
        name: 'Peers and teams',
        profile: 'Business',
        evidence: 'Peer list and team permissions',
        detail: 'Review known peers and remove an old device from the trusted list. Central team administration is unverified.',
        check: 'Check that a removed peer needs fresh approval before reconnecting.',
        alternatives: [
            ['Address book', 'settings'],
            ['Premium user management', 'classic'],
            ['Pro address book', 'self'],
        ],
    },
    {
        icon: Terminal,
        name: 'Remote commands',
        profile: 'Enterprise',
        evidence: 'Separate command permission',
        detail: 'An authorised technician can request a diagnostic command when the host has separately enabled this permission.',
        check: 'Keep the option off by default. Verify refusal with the permission disabled.',
        alternatives: [
            null,
            ['Remote terminal', 'terminal'],
            ['Terminal permission', 'options'],
        ],
    },
    {
        icon: MonitorCog,
        name: 'Windows service',
        profile: null,
        evidence: 'Service status and setup',
        detail: 'Check whether the desktop service is installed before planning a restart or maintenance window.',
        check: 'On an isolated test PC, compare the status before and after an approved restart.',
        alternatives: [null, null, ['Service control', 'client']],
    },
    {
        icon: History,
        name: 'History and logs',
        profile: 'Personal',
        evidence: 'Local history and log export',
        detail: 'Find a recent test session and export troubleshooting details for review.',
        check: 'Check the timestamp and remove personal information before sharing a log.',
        alternatives: [
            ['Session list', 'history'],
            null,
            ['Pro audit log', 'self'],
        ],
    },
    {
        icon: AppWindow,
        name: 'License management',
        profile: null,
        evidence: 'Activation and renewal controls',
        detail: 'Inspect the plan shown in the client and review the available activation, renewal and deactivation actions.',
        check: 'Compare the displayed limits with the issued license. A plan label alone does not grant access.',
        alternatives: [
            ['License options', 'desk'],
            ['License options', 'classic'],
            ['Server plans', 'self'],
        ],
    },
    {
        icon: RefreshCw,
        name: 'GitHub Auto-Update',
        profile: null,
        evidence: 'Update check and installer',
        detail: 'Check for a new Windows release in the app. OmniDesk uses GitHub Latest for public updates.',
        check: 'Compare the version and installer checksum with the same public release before installing.',
        alternatives: [
            null,
            ['Remote update', 'viewer'],
            ['Auto-update setting', 'options'],
        ],
    },
];

function FeatureTour() {
    const [active, setActive] = useState(-1);
    return (
        <section id="tour" aria-labelledby="od-tour" className="od-section">
            <p className="od-kicker">Feature guide</p>
            <h2 id="od-tour">Everything in your support workflow</h2>
            <p className="od-note">
                Explore 19 areas reviewed in the Windows client source. The
                unsigned 1.0.1 evaluation still needs testing on two PCs.
                Controls may depend on your license, hardware and permissions.
            </p>
            <div className="od-feature-grid">
                {topics.map(
                    ({ icon: Icon, name, detail, check, profile }, index) => (
                        <article className="od-feature-card" key={name}>
                            <div className="od-feature-icon">
                                <Icon aria-hidden="true" size={26} />
                            </div>
                            <h3>{name}</h3>
                            <p>{detail}</p>
                            <button
                                className="od-feature-toggle"
                                type="button"
                                aria-expanded={active === index}
                                aria-controls={'od-detail-' + index}
                                onClick={() =>
                                    setActive(active === index ? -1 : index)
                                }
                            >
                                Evaluation guidance{' '}
                                <Plus aria-hidden="true" size={16} />
                            </button>
                            <div
                                className="od-feature-check"
                                id={'od-detail-' + index}
                                hidden={active !== index}
                            >
                                <p>{check}</p>
                                <small>
                                    {profile
                                        ? 'Default profile · ' +
                                          profile +
                                          (profile === 'Enterprise'
                                              ? ''
                                              : ' and above')
                                        : 'Client control · Check local settings'}
                                </small>
                            </div>
                        </article>
                    ),
                )}
            </div>
        </section>
    );
}

const profiles: Profile[] = [
    'Personal',
    'Professional',
    'Business',
    'Enterprise',
];
const audiences: Record<string, string> = {
    Personal: 'Occasional help on your own devices.',
    Solo: 'Independent support technicians.',
    Professional: 'Specialists handling advanced support workflows.',
    Team: 'Support groups planning for multiple technicians.',
};

const highlights: Record<string, string[]> = {
    Personal: [
        '2 devices',
        '1 concurrent session',
        '5 GB monthly relay traffic',
        '30 fps profile ceiling',
    ],
    Solo: [
        'Professional client profile',
        'Multiple display controls',
        'Local session recording',
        'Opt-in unattended access',
    ],
    Professional: [
        'Professional client profile',
        'Remote computer audio',
        'Multiple displays and recording',
        'Opt-in unattended access',
    ],
    Team: [
        'Business client profile',
        'Minimum 3 seats',
        'Session chat and trusted peers',
        'Seat-based budget calculator',
    ],
};

function enquiryForPlan(contact: string, plan: string): string {
    return (
        contact +
        (contact.includes('?') ? '&' : '?') +
        'intent=quote&plan=' +
        encodeURIComponent(plan)
    );
}

function Plans({
    pricing,
    contact,
}: {
    pricing: ProductPrices | null;
    contact: string;
}) {
    const [seats, setSeats] = useState(3);
    const [annual, setAnnual] = useState(false);
    return (
        <section
            id="pricing"
            className="od-section"
            aria-labelledby="od-pricing"
        >
            <div className="od-price-header">
                <div>
                    <p className="od-kicker">Plans & pricing · India</p>
                    <h2 id="od-pricing">Choose a plan that fits your work</h2>
                    <p className="od-note">
                        Plan your budget with transparent INR pricing. Paid
                        plans are planned, not on sale. GST is extra on paid
                        amounts.
                    </p>
                </div>
                <div
                    className="od-billing-toggle"
                    role="group"
                    aria-label="Billing period"
                >
                    <button
                        type="button"
                        aria-pressed={!annual}
                        onClick={() => setAnnual(false)}
                    >
                        Monthly
                    </button>
                    <button
                        type="button"
                        aria-pressed={annual}
                        onClick={() => setAnnual(true)}
                    >
                        Yearly
                    </button>
                </div>
            </div>
            {pricing?.plans.length ? (
                <div className="od-cards">
                    {pricing.plans.map((plan) => {
                        const free = plan.monthly_minor === 0;
                        const min = plan.minimum_units ?? 1;
                        const count = Math.max(min, seats);
                        const yearlyAvailable = plan.annual_minor !== undefined;
                        const showYearly = annual && yearlyAvailable;
                        const amount = showYearly
                            ? plan.annual_minor
                            : plan.monthly_minor;
                        const period = showYearly ? 'year' : 'month';
                        const saving =
                            plan.monthly_minor &&
                            plan.annual_minor !== undefined
                                ? plan.monthly_minor * 12 - plan.annual_minor
                                : 0;
                        return (
                            <article
                                key={plan.name}
                                className={
                                    plan.name === 'Professional'
                                        ? 'od-plan-featured'
                                        : undefined
                                }
                            >
                                <div className="od-plan-top">
                                    <h3>{plan.name}</h3>
                                    <span className="od-plan-status">
                                        {free ? 'Free profile' : 'Planned'}
                                    </span>
                                </div>
                                <p className="od-plan-audience">
                                    {audiences[plan.name]}
                                </p>
                                <div
                                    className="od-price-display"
                                    aria-live="polite"
                                >
                                    <strong>
                                        {free
                                            ? 'Free'
                                            : amount === undefined
                                              ? 'Unpublished'
                                              : rupees(amount)}
                                    </strong>
                                    {!free && amount !== undefined && (
                                        <span>
                                            per {plan.unit} / {period} · + GST
                                        </span>
                                    )}
                                    {!free && annual && !yearlyAvailable && (
                                        <span>
                                            Yearly price unpublished · monthly
                                            shown
                                        </span>
                                    )}
                                    {!free &&
                                        !annual &&
                                        plan.annual_minor !== undefined && (
                                            <span>
                                                or {rupees(plan.annual_minor)} /
                                                year + GST
                                            </span>
                                        )}
                                    {!free && showYearly && saving > 0 && (
                                        <span className="od-saving">
                                            Save {rupees(saving)} per{' '}
                                            {plan.unit} vs 12 monthly payments
                                        </span>
                                    )}
                                </div>
                                <ul
                                    className="od-plan-features"
                                    aria-label={
                                        plan.name + ' profile highlights'
                                    }
                                >
                                    {(highlights[plan.name] ?? []).map(
                                        (item) => (
                                            <li key={item}>
                                                <Check
                                                    size={17}
                                                    aria-hidden="true"
                                                />
                                                {item}
                                            </li>
                                        ),
                                    )}
                                </ul>
                                {min > 1 && (
                                    <div className="od-seats">
                                        <label>
                                            Seats
                                            <select
                                                value={count}
                                                onChange={(event) =>
                                                    setSeats(
                                                        Number(
                                                            event.target.value,
                                                        ),
                                                    )
                                                }
                                            >
                                                {Array.from(
                                                    { length: 10 },
                                                    (_, i) => min + i,
                                                ).map((n) => (
                                                    <option key={n}>{n}</option>
                                                ))}
                                            </select>
                                        </label>
                                        <output aria-live="polite">
                                            {plan.monthly_minor !==
                                                undefined && (
                                                <span>
                                                    {rupees(
                                                        plan.monthly_minor *
                                                            count,
                                                    )}{' '}
                                                    + GST / month
                                                </span>
                                            )}
                                            {plan.annual_minor !==
                                                undefined && (
                                                <span>
                                                    {rupees(
                                                        plan.annual_minor *
                                                            count,
                                                    )}{' '}
                                                    + GST / year
                                                </span>
                                            )}
                                        </output>
                                    </div>
                                )}
                                <a
                                    href={
                                        free
                                            ? '#windows'
                                            : enquiryForPlan(contact, plan.name)
                                    }
                                    className="od-plan-cta"
                                >
                                    {free
                                        ? 'Explore Windows evaluation'
                                        : 'Request plan details'}
                                    <ArrowUpRight
                                        aria-hidden="true"
                                        size={16}
                                    />
                                </a>
                            </article>
                        );
                    })}
                </div>
            ) : (
                <p className="od-note">
                    Current price details are unavailable.
                </p>
            )}
            <div className="od-enterprise-grid">
                <article>
                    <div className="od-feature-icon">
                        <Users aria-hidden="true" size={24} />
                    </div>
                    <div>
                        <h3>Business</h3>
                        <p>
                            Business license profile · session chat and trusted
                            peers. No published price.
                        </p>
                    </div>
                    <a href={enquiryForPlan(contact, 'Business')}>
                        Talk to sales{' '}
                        <ArrowUpRight size={16} aria-hidden="true" />
                    </a>
                </article>
                <article>
                    <div className="od-feature-icon">
                        <ShieldCheck aria-hidden="true" size={24} />
                    </div>
                    <div>
                        <h3>Enterprise</h3>
                        <p>
                            Enterprise license profile · separately authorised
                            remote commands. No published price.
                        </p>
                    </div>
                    <a href={enquiryForPlan(contact, 'Enterprise')}>
                        Talk to sales{' '}
                        <ArrowUpRight size={16} aria-hidden="true" />
                    </a>
                </article>
            </div>
            <p className="od-note od-disclosure">
                Feature highlights describe client profile defaults, not
                purchased entitlements. Solo and Professional use the
                Professional profile label; Team uses the Business label.
                Separate paid benefits are not yet confirmed. Paid access is not
                available yet. Downloading the evaluation starts no
                subscription, trial countdown or automatic charge.
            </p>
            <details className="od-matrix">
                <summary>Compare license profiles and limits</summary>
                <p>
                    Actual signed licenses may change permissions and caps. Paid
                    device, concurrent session and relay limits, trial length,
                    renewal, cancellation and support response times are
                    unconfirmed. Frame rate ceilings are not measured speed.
                    “Off” means off by default. General controls have no
                    separate plan flag.
                </p>
                <div
                    className="od-scroll"
                    tabIndex={0}
                    role="region"
                    aria-label="License profiles, scroll horizontally"
                >
                    <table>
                        <caption>
                            Default permissions in the Windows client source
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Feature</th>
                                {profiles.map((p) => (
                                    <th scope="col" key={p}>
                                        {p}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {topics.map(({ name, profile }) => (
                                <tr key={name}>
                                    <th scope="row">{name}</th>
                                    {profile ? (
                                        profiles.map((p, i) => (
                                            <td key={p}>
                                                {i >= profiles.indexOf(profile)
                                                    ? 'On'
                                                    : 'Off'}
                                            </td>
                                        ))
                                    ) : (
                                        <td colSpan={4}>General control</td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </section>
    );
}

const vendors: [string, string][] = [
    [
        'AnyDesk',
        'Solo · 1 licensed user, 3 registered source devices and 100 managed devices.',
    ],
    [
        'TeamViewer',
        'Classic Business · 1 user, 1 channel and 200 managed devices.',
    ],
    [
        'RustDesk',
        'Individual self-hosted Pro · 1 login user and 20 managed devices. Server hosting is separate.',
    ],
];

function Comparison() {
    const [vendor, setVendor] = useState(-1);
    return (
        <section
            id="compare"
            className="od-section"
            aria-labelledby="od-compare"
        >
            <p className="od-kicker">
                Windows remote support ·{' '}
                <time dateTime="2026-12-24">24 December 2026</time>
            </p>
            <h2 id="od-compare">Why choose KMJ OmniDesk?</h2>
            <p className="od-note">
                Direct-first networking, practical support controls and a clear
                planned budget. Compare the source-reviewed Windows workflows
                side by side before choosing a tool.
            </p>
            <div className="od-advantages">
                <article>
                    <Network aria-hidden="true" />
                    <h3>Direct-first connectivity</h3>
                    <p>
                        LAN discovery with relay fallback when a direct route is
                        unavailable.
                    </p>
                </article>
                <article>
                    <ShieldCheck aria-hidden="true" />
                    <h3>Consent-led support</h3>
                    <p>
                        Host consent, separate command permission and access
                        controls.
                    </p>
                </article>
                <article>
                    <RefreshCw aria-hidden="true" />
                    <h3>Transparent updates</h3>
                    <p>
                        Public Windows evaluation releases with same-release
                        checksum guidance.
                    </p>
                </article>
            </div>
            <div className="od-vendors">
                {vendors.map(([name, limit]) => (
                    <article key={name}>
                        <strong>{name}</strong>
                        <p>{limit}</p>
                    </article>
                ))}
            </div>
            <label className="od-filter">
                Compare OmniDesk with
                <select
                    value={vendor}
                    onChange={(e) => setVendor(Number(e.target.value))}
                >
                    <option value={-1}>All products</option>
                    {vendors.map(([name], i) => (
                        <option key={name} value={i}>
                            {name}
                        </option>
                    ))}
                </select>
            </label>
            <div
                className="od-scroll"
                role="region"
                tabIndex={0}
                aria-label="Product comparison, scroll horizontally"
            >
                <table className={vendor === -1 ? 'od-all' : 'od-pair'}>
                    <caption>
                        Windows workflows · source review and vendor
                        documentation
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Feature</th>
                            <th scope="col">KMJ OmniDesk</th>
                            {vendors.map(
                                ([name], i) =>
                                    (vendor < 0 || vendor === i) && (
                                        <th key={name} scope="col">
                                            {name}
                                        </th>
                                    ),
                            )}
                        </tr>
                    </thead>
                    <tbody>
                        {topics.map(({ name, evidence, alternatives }) => (
                            <tr key={name}>
                                <th scope="row">{name}</th>
                                <td>{evidence}</td>
                                {alternatives.map(
                                    (ref, i) =>
                                        (vendor < 0 || vendor === i) && (
                                            <td key={vendors[i][0]}>
                                                {ref ? (
                                                    <span>{ref[0]}</span>
                                                ) : (
                                                    'Unverified'
                                                )}
                                            </td>
                                        ),
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="od-note od-disclosure">
                OmniDesk entries are source-reviewed, not independently
                benchmarked. Competitor capabilities vary by edition and
                operating system. Unverified means an equivalent was not
                confirmed, not that it is absent.
            </p>
        </section>
    );
}

export function OmniAvailability({
    contact,
    pricing,
}: {
    contact: string;
    pricing: ProductPrices | null;
}) {
    return (
        <div className="od-guide">
            <nav aria-label="OmniDesk sections">
                <a href="#tour">Features</a>
                <a href="#pricing">Plans</a>
                <a href="#compare">Comparison</a>
                <a href={contact}>
                    Talk to sales <ArrowUpRight aria-hidden="true" size={15} />
                </a>
            </nav>
            <FeatureTour />
            <Plans pricing={pricing} contact={contact} />
            <Comparison />
        </div>
    );
}
