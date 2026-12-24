import {
    AppWindow,
    ArrowUpRight,
    AudioLines,
    ClipboardCopy,
    FileUp,
    Gauge,
    History,
    KeyRound,
    Laptop,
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
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { priceLines, rupees, type ProductPrices } from '@/lib/price-labels';
import './omni-guide.css';

const any = 'https://support.anydesk.com/docs/';
const tv =
    'https://www.teamviewer.com/en/global/support/knowledge-base/teamviewer-remote/remote-control/';
const rust = 'https://rustdesk.com/docs/en/';
const sources = {
    ad: 'https://anydesk.com/en/features',
    settings: any + 'settings',
    session: any + 'session-settings',
    transfer: any + 'file-manager-and-file-transfer',
    wake: any + 'wake-on-lan',
    history: any + 'sessions',
    desk: 'https://anydesk.com/en/pricing',
    display: any + 'display',
    host: 'https://www.teamviewer.com/en-us/global/support/knowledge-base/teamviewer-remote/remote-control/provide-unattended-remote-support/',
    terminal: tv + 'access-the-command-prompt-via-remote-terminal-connection/',
    viewer: tv + 'remote-session-toolbar/',
    lan: tv + 'use-teamviewer-remote-in-lan/',
    wol: tv + 'wake-up-a-device-remotely/',
    classic:
        'https://www.teamviewer.com/en-us/global/support/knowledge-base/teamviewer-classic/licensing/purchase/licenses-overview/',
    client: rust + 'client/',
    options: rust + 'self-host/client-configuration/advanced-settings/',
    roles: rust + 'self-host/rustdesk-server-pro/control-role/',
    access: 'https://rustdesk.com/blog/rustdesk-unattended-access-setup/?lang=en',
    self: 'https://rustdesk.com/pricing/',
};

type Reference = [string, keyof typeof sources] | null;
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
    const [active, setActive] = useState(0);
    const item = topics[Math.max(active, 0)];
    const Glyph = item.icon;
    return (
        <section id="tour" aria-labelledby="od-tour" className="od-section">
            <p className="od-kicker">Feature guide</p>
            <h2 id="od-tour">Inside a support session</h2>
            <p className="od-note">
                Explore 19 areas in the Windows client source. The unsigned
                1.0.1 evaluation still needs testing on two PCs. Controls may
                depend on your license, hardware and permissions.
            </p>
            <div className="od-explorer">
                <div className="od-stage" aria-hidden="true">
                    <div className="od-stage-head">
                        <span>KMJ OmniDesk</span>
                        <span>
                            {String(Math.max(active, 0) + 1).padStart(2, '0')} /{' '}
                            {topics.length}
                        </span>
                    </div>
                    <div key={item.name} className="od-diagram">
                        <Laptop />
                        <span />
                        <Glyph />
                        <span />
                        <Monitor />
                    </div>
                    <strong>{item.name}</strong>
                    <p>{item.evidence}</p>
                </div>
                <div>
                    {topics.map(
                        (
                            { icon: Icon, name, detail, check, profile },
                            index,
                        ) => (
                            <div className="od-row" key={name}>
                                <h3>
                                    <button
                                        type="button"
                                        aria-expanded={active === index}
                                        aria-controls={'od-detail-' + index}
                                        onClick={() =>
                                            setActive(
                                                active === index ? -1 : index,
                                            )
                                        }
                                    >
                                        <Icon aria-hidden="true" size={20} />
                                        {name}
                                        <Plus aria-hidden="true" size={16} />
                                    </button>
                                </h3>
                                <div
                                    id={'od-detail-' + index}
                                    hidden={active !== index}
                                >
                                    <p>{detail}</p>
                                    <p>
                                        <strong>What to test</strong> {check}
                                    </p>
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
                            </div>
                        ),
                    )}
                </div>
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
    Personal: 'For occasional help with your own devices.',
    Solo: 'For one independent support technician.',
    Professional:
        'For individual specialists who need recording and multiple displays.',
    Team: 'For support groups budgeting by seat.',
};

function Plans({ pricing }: { pricing: ProductPrices | null }) {
    const [seats, setSeats] = useState(3);
    return (
        <section
            id="pricing"
            className="od-section"
            aria-labelledby="od-pricing"
        >
            <p className="od-kicker">Plan guide · India</p>
            <h2 id="od-pricing">Plan your support budget</h2>
            <p className="od-note">
                These are planned prices in INR. GST is extra on paid plans.
                Checkout is closed. Downloading the evaluation starts no
                subscription, trial countdown or automatic charge.
            </p>
            {pricing?.plans.length ? (
                <div className="od-cards">
                    {pricing.plans.map((plan) => {
                        const [monthly, ...rest] = priceLines(plan);
                        const min = plan.minimum_units ?? 1;
                        const count = Math.max(min, seats);
                        return (
                            <article key={plan.name}>
                                <h3>{plan.name}</h3>
                                <p>{audiences[plan.name]}</p>
                                <strong>{monthly}</strong>
                                {rest.map((line) => (
                                    <span key={line}>{line}</span>
                                ))}
                                {plan.monthly_minor !== 0 &&
                                    plan.annual_minor === undefined && (
                                        <span>Annual price unpublished</span>
                                    )}
                                {plan.name === 'Personal' && (
                                    <span>
                                        Client defaults · 2 devices, 1
                                        concurrent session, 5 GB of relay
                                        traffic per month and a 30 fps ceiling.
                                    </span>
                                )}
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
                            </article>
                        );
                    })}
                </div>
            ) : (
                <p className="od-note">
                    Current price details are unavailable.
                </p>
            )}
            <div className="od-policy">
                <div>
                    <h3>How names match</h3>
                    <p>
                        Solo and Team are pricing labels. The app groups Solo
                        with Professional and Team with Business. Separate Solo
                        and Team benefits are unconfirmed. Business and
                        Enterprise are license profiles without published
                        prices.
                    </p>
                </div>
                <div>
                    <h3>Limits and support</h3>
                    <p>
                        Paid device, simultaneous session and relay limits
                        depend on the issued license. A 60 fps profile ceiling
                        is not a speed guarantee. Trial length, renewal,
                        cancellation and support response times are unconfirmed.
                    </p>
                </div>
            </div>
            <details className="od-matrix">
                <summary>Compare license profiles by feature</summary>
                <p>
                    These defaults describe the app’s license rules. An issued
                    license can change permissions. “Off” means off by default.
                    General controls have no separate plan flag in this
                    comparison.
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

const vendors: [string, string, keyof typeof sources][] = [
    [
        'AnyDesk',
        'Solo · 1 licensed user, 3 registered source devices and 100 managed devices.',
        'desk',
    ],
    [
        'TeamViewer',
        'Classic Business · 1 user, 1 channel and 200 managed devices.',
        'classic',
    ],
    [
        'RustDesk',
        'Individual self-hosted Pro · 1 login user and 20 managed devices. Server hosting is separate.',
        'self',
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
                Product comparison ·{' '}
                <time dateTime="2026-12-24">24 December 2026</time>
            </p>
            <h2 id="od-compare">Compare remote support tools</h2>
            <p className="od-note">
                The examples below show plan limits. The table links to product
                documentation across plans. Check the edition and operating
                system before you choose. “Unverified” means we could not
                confirm an equivalent in the sources reviewed.
            </p>
            <div className="od-vendors">
                {vendors.map(([name, limit, source]) => (
                    <a href={sources[source]} key={name}>
                        <strong>
                            {name} <ArrowUpRight aria-hidden="true" size={16} />
                        </strong>
                        {limit}
                    </a>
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
                        Windows features · OmniDesk source review and vendor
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
                                                    <a href={sources[ref[1]]}>
                                                        {ref[0]}{' '}
                                                        <ArrowUpRight
                                                            aria-hidden="true"
                                                            size={13}
                                                        />
                                                    </a>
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
            <Plans pricing={pricing} />
            <Comparison />
        </div>
    );
}
