import {
    Check,
    ArrowDown,
    Files,
    Headphones,
    History,
    Monitor,
    PanelsTopLeft,
    Power,
    ShieldCheck,
    Users,
    Video,
    Download,
    ArrowUpRight,
} from 'lucide-react';
import { useState } from 'react';

const anyDesk = 'https://anydesk.com/en/features';
const teamViewer = 'https://www.teamviewer.com/en/products/remote/features/';
const support =
    'https://www.teamviewer.com/en/global/support/knowledge-base/teamviewer-remote/';
const tools = [
    [
        Monitor,
        'Remote control',
        'Fix a problem together',
        'Share a support link with a trusted technician. After authorising access, watch them change settings on your Windows PC.',
        'Attended control',
        'View the issue, approve keyboard and mouse control, then end the session when the fix is complete.',
        'Confirm the technician’s identity before sharing access.',
        'Screen sharing and control',
        'Remote control',
        anyDesk,
        teamViewer,
    ],
    [
        Files,
        'Files & clipboard',
        'Move the fix across',
        'Send a diagnostic log to support, bring back a configuration file or copy a short error message between PCs.',
        'File transfer',
        'Select a log or configuration file, choose the destination and check the received copy. Use the clipboard for short text.',
        'Remove credentials and private customer data from logs.',
        'File manager',
        'File transfer',
        'https://support.anydesk.com/file-manager-and-file-transfer',
        teamViewer,
    ],
    [
        PanelsTopLeft,
        'Displays',
        'Find the right screen',
        'Switch to the monitor showing the error while keeping your instructions open on the other display.',
        'Multiple monitors',
        'Identify connected displays and switch between the application, settings and diagnostic windows without rearranging the desktop.',
        'Check each screen for private information before sharing.',
        'Display switching',
        'Multi-monitor view',
        'https://support.anydesk.com/how-do-i-work-with-multiple-displays',
        teamViewer,
    ],
    [
        Headphones,
        'Voice & chat',
        'Talk through each step',
        'Explain a fix by voice, check sound from the remote PC or leave a command in chat for review.',
        'In-session chat',
        'Discuss symptoms by voice, send exact error codes in chat and check remote audio when diagnosing sound issues.',
        'Review any command before running it. Never send passwords in chat.',
        'Text chat',
        'Session chat',
        anyDesk,
        support + 'remote-control/remote-session-toolbar/',
    ],
    [
        Video,
        'Recording',
        'Keep a training example',
        'With everyone’s permission, capture a walkthrough for a teammate. Close sensitive windows before recording.',
        'Session recording',
        'Agree on what to capture, record the relevant steps and stop before returning to private work. Review the walkthrough before sharing.',
        'Get consent and agree on who can keep a copy.',
        'Client playback',
        'Session recording',
        'https://support.anydesk.com/docs/session-recording',
        teamViewer,
    ],
    [
        Power,
        'Device access',
        'Maintain a shared PC',
        'Plan approved unattended access for a managed device. Wake-on-LAN depends on compatible hardware and network settings.',
        'Unattended access',
        'Enrol an approved office PC for maintenance outside working hours. Plan wake-up, access and removal when the device changes hands.',
        'Wake-on-LAN needs compatible power, network and firmware settings.',
        'Unattended access',
        'Unattended access',
        anyDesk,
        teamViewer,
    ],
    [
        Users,
        'Teams',
        'Organise support work',
        'Invite a colleague, group enrolled devices and use the saved device list to return to a customer.',
        'Device organisation',
        'Group PCs by site, assign support responsibilities and find the right device for a repeat visit without asking for its ID again.',
        'Remove former team members from shared groups.',
        'Address book',
        'Device groups',
        anyDesk,
        teamViewer,
    ],
    [
        ShieldCheck,
        'Permissions',
        'Choose who can help',
        'Review incoming control settings and peer permissions. Reserve remote commands for trusted administrators.',
        'Access permissions',
        'Choose whether a helper can view the screen, control input or exchange files. Review permissions again when the task changes.',
        'Grant only the permissions needed for this session.',
        'Permission profiles',
        'Device permissions',
        anyDesk,
        teamViewer,
    ],
    [
        History,
        'History',
        'Follow up on a session',
        'Review recent connections, check the direct or relay route and export logs for troubleshooting.',
        'Connection history',
        'Find a recent session, inspect the connection route and share diagnostic logs when a network issue keeps returning.',
        'Redact device IDs and personal details before exporting a report.',
        'Portal session history',
        'Connection reports',
        'https://support.anydesk.com/myanydesk-i-customer-portal',
        support + 'security/connection-reports/',
    ],
] as const;

export function OmniTour() {
    const [index, select] = useState(0);
    const [Icon, name, title, detail, , workflow, tip] = tools[index];
    return (
        <div className="grid items-center gap-8 lg:grid-cols-2 lg:gap-16">
            <section
                aria-label="OmniDesk interactive preview"
                className="overflow-hidden rounded-3xl border border-rose-400/25 bg-[#090c15] text-white shadow-2xl shadow-red-950/40"
            >
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 px-5 py-4 text-sm font-bold">
                    <span>
                        <b className="text-rose-500">KMJ</b> OmniDesk
                    </span>
                    <span className="text-xs font-medium text-white/70">
                        Interactive preview
                    </span>
                </div>
                <div className="relative isolate overflow-hidden bg-gradient-to-tr from-[#100d19] to-[#53091f] px-5 py-5">
                    <svg
                        aria-hidden="true"
                        viewBox="0 0 500 120"
                        preserveAspectRatio="none"
                        className="absolute inset-0 -z-10 size-full"
                    >
                        {Array.from({ length: 18 }, (_, i) => (
                            <path
                                key={i}
                                d={`M0 ${80 + i * 3} Q180 ${-40 + i * 12} 290 70 T510 ${i * 4}`}
                                fill="none"
                                stroke="#ff204d"
                                opacity=".38"
                            />
                        ))}
                    </svg>
                    <div className="flex items-center justify-between gap-2 text-center text-xs font-bold">
                        <div>
                            <Monitor className="mx-auto mb-2" size={34} />
                            Support
                        </div>
                        <div className="relative h-px flex-1 bg-rose-300/60">
                            <span className="absolute inset-x-0 bottom-2">
                                Direct
                            </span>
                            <span className="absolute inset-x-0 top-2 text-white/75">
                                or relay
                            </span>
                            <span className="absolute -top-1 left-1/2 size-2 rounded-full bg-white shadow-[0_0_14px_4px_#ff1848] motion-safe:animate-[pulse_1.5s_ease-in-out_3]" />
                        </div>
                        <div>
                            <Monitor className="mx-auto mb-2" size={34} />
                            Office PC
                        </div>
                    </div>
                </div>
                <div className="p-4">
                    <p className="mb-3 text-xs text-white/70">
                        Choose a planned feature to explore
                    </p>
                    <div className="grid grid-cols-2 gap-2 min-[360px]:grid-cols-3">
                        {tools.map(([Glyph, label], i) => (
                            <button
                                type="button"
                                key={label}
                                aria-pressed={index === i}
                                onClick={() => select(i)}
                                className="group rounded-xl border border-white/10 bg-white/5 px-1 py-3 text-xs font-semibold [overflow-wrap:anywhere] hover:border-rose-400 focus-visible:outline-2 aria-pressed:border-rose-400 aria-pressed:bg-rose-600 motion-safe:transition motion-safe:hover:-translate-y-0.5"
                            >
                                <Glyph
                                    aria-hidden="true"
                                    className="mx-auto mb-2 text-rose-300 group-aria-pressed:text-white motion-safe:transition-transform motion-safe:group-hover:scale-110"
                                    size={24}
                                />
                                {label}
                            </button>
                        ))}
                    </div>
                </div>
            </section>
            <div aria-live="polite" aria-atomic="true">
                <div className="flex items-center gap-4">
                    <span
                        key={name}
                        className="grid size-16 place-items-center rounded-2xl border border-rose-400/30 bg-gradient-to-br from-rose-500/25 to-transparent text-rose-300 shadow-lg shadow-rose-950/30 motion-safe:animate-[bounce_0.55s_ease-out_1]"
                    >
                        <Icon size={30} aria-hidden="true" />
                    </span>
                    <div>
                        <p className="text-xs font-bold tracking-widest text-rose-300 uppercase">
                            Planned · 0{index + 1} / 09
                        </p>
                        <p className="mt-1 font-bold">{name}</p>
                    </div>
                </div>
                <h3 className="mt-6 text-3xl font-black tracking-tight">
                    {title}
                </h3>
                <p className="mt-4 leading-7 text-white/85">{detail}</p>
                <p className="mt-3 leading-7 text-white/75">{workflow}</p>
                <p className="mt-6 flex items-start gap-3 rounded-2xl border border-white/10 bg-white/[0.035] p-4 text-sm leading-6 text-white/80">
                    <ShieldCheck
                        aria-hidden="true"
                        size={20}
                        className="mt-0.5 shrink-0 text-rose-400"
                    />
                    {tip}
                </p>
            </div>
        </div>
    );
}

const latest =
    'https://github.com/kmjtechno/kmj-omnidesk-releases/releases/latest';
const artwork = '/assets/products/kmj-omnidesk-design-v7.webp';

export function OmniHero() {
    // Set only after the free MSIX listing is published and tested.
    const id = import.meta.env.VITE_OMNIDESK_STORE_ID?.trim().toUpperCase();
    const store =
        id && /^[A-Z0-9]{12}$/.test(id)
            ? `https://apps.microsoft.com/detail/${id}`
            : null;

    return (
        <div
            id="windows"
            className="mt-10 grid scroll-mt-32 items-center gap-10 lg:grid-cols-[0.78fr_1.22fr]"
        >
            <div>
                <p className="flex items-center gap-3 text-xs font-bold tracking-[0.16em] text-[#ff6877] uppercase">
                    <span className="h-px w-8 bg-red-500" />
                    Windows x64 · Evaluation
                </p>
                <h1 className="mt-5 text-[clamp(2rem,4.7vw,4rem)] leading-tight font-black tracking-[-0.055em]">
                    KMJ OmniDesk
                </h1>
                <p className="mt-4 text-2xl leading-tight font-bold tracking-tight sm:text-3xl">
                    Remote support for Windows.
                </p>
                <p className="mt-4 max-w-md text-base leading-7 text-white/75">
                    Help a colleague troubleshoot their PC from anywhere.
                    OmniDesk is designed to connect directly when possible and
                    use a relay when needed.
                </p>
                <div className="mt-7 flex flex-wrap items-center gap-5">
                    <a
                        className="inline-flex min-h-14 items-center gap-3 rounded-xl bg-[#c1121f] px-5 font-bold text-white shadow-xl shadow-red-950/50 hover:bg-red-700"
                        href={latest}
                    >
                        <Download size={20} aria-hidden="true" />
                        Download for Windows
                    </a>
                    <a
                        href="#tour"
                        className="inline-flex min-h-11 items-center gap-1 text-sm font-bold hover:underline"
                    >
                        Explore features{' '}
                        <ArrowUpRight size={16} aria-hidden="true" />
                    </a>
                </div>
                <p className="mt-4 max-w-sm text-sm leading-6 text-white/70">
                    GitHub Releases · Unsigned installer. Multi-PC testing is
                    pending. Keep Windows security checks enabled.
                </p>
                <details className="mt-2 text-sm">
                    <summary className="cursor-pointer font-semibold text-rose-300">
                        How to verify the download
                    </summary>
                    <p className="my-4 text-sm leading-6 text-white/80">
                        Download the setup EXE and SHA256SUMS.txt from the same
                        release. In PowerShell, run{' '}
                        <code className="break-all">
                            Get-FileHash -Algorithm SHA256 .\installer.exe
                        </code>{' '}
                        using the downloaded filename. If the hash differs from
                        the matching entry, do not run the installer. A matching
                        hash does not verify the publisher.
                    </p>
                </details>
                {store && (
                    <a className="inline-block py-3 underline" href={store}>
                        Get it from Microsoft Store
                    </a>
                )}
            </div>
            <a href={artwork} className="group min-w-0">
                <img
                    src={artwork}
                    width={1672}
                    height={941}
                    className="w-full rounded-2xl border border-white/15 shadow-2xl shadow-red-950/40 group-hover:border-red-400/60"
                    alt="OmniDesk dashboard design showing local device ID and remote connection controls"
                />
                <span className="mt-4 flex items-center justify-center gap-2 text-xs text-white/65">
                    Design preview · View full size{' '}
                    <ArrowUpRight size={14} aria-hidden="true" />
                </span>
            </a>
        </div>
    );
}

export function OmniAvailability({ contact }: { contact: string }) {
    return (
        <section
            id="tour"
            aria-label="OmniDesk availability"
            className="mx-auto max-w-[1280px] scroll-mt-24 border-t border-white/10 px-5 py-14 sm:px-8"
        >
            <div className="mb-8 flex flex-wrap items-end justify-between gap-5">
                <div>
                    <p className="text-xs font-bold tracking-[0.16em] text-rose-400 uppercase">
                        Interactive tour
                    </p>
                    <h2 className="mt-3 text-3xl font-black tracking-tight sm:text-4xl">
                        Inside a support session
                    </h2>
                    <p className="mt-3 max-w-xl leading-7 text-white/75">
                        Explore nine planned workflows. The preview runs in your
                        browser and never connects to another PC.
                    </p>
                </div>
                <a
                    className="inline-flex min-h-12 items-center gap-2 rounded-xl border border-white/20 px-4 text-sm font-bold hover:border-rose-400"
                    href="#compare"
                >
                    Compare features <ArrowDown size={16} aria-hidden="true" />
                </a>
            </div>
            <OmniTour />
            <section
                id="compare"
                className="mt-16 scroll-mt-28 border-t border-white/10 pt-12"
            >
                <p className="text-xs font-bold tracking-[0.16em] text-rose-400 uppercase">
                    Windows · Feature comparison
                </p>
                <h2 className="mt-3 text-3xl font-black tracking-tight sm:text-4xl">
                    Compare remote support options
                </h2>
                <p className="mt-4 max-w-3xl leading-7 text-white/75">
                    OmniDesk shows planned capabilities, which may be missing
                    from the evaluation build. Select a competitor’s feature to
                    open its documentation. Availability varies by plan and
                    setup.
                </p>
                <div className="mt-8 overflow-hidden rounded-3xl border border-white/10">
                    <div
                        aria-hidden="true"
                        className="hidden grid-cols-4 bg-white/5 text-sm font-bold md:grid"
                    >
                        {[
                            'Workflow',
                            'KMJ OmniDesk',
                            'AnyDesk',
                            'TeamViewer Remote',
                        ].map((label, i) => (
                            <div
                                key={label}
                                className={
                                    i === 1
                                        ? 'bg-rose-950/60 p-5 text-rose-200'
                                        : 'p-5'
                                }
                            >
                                {label}
                            </div>
                        ))}
                    </div>
                    {tools.map(
                        ([
                            Glyph,
                            ,
                            ,
                            ,
                            feature,
                            workflow,
                            ,
                            left,
                            right,
                            urlA,
                            urlB,
                        ]) => (
                            <article
                                key={feature}
                                className="group grid border-t border-white/10 text-sm first-of-type:border-0 hover:bg-white/[0.025] motion-safe:transition-colors md:grid-cols-4"
                            >
                                <h3 className="flex items-center gap-3 bg-white/5 p-4 font-bold md:bg-transparent md:p-5">
                                    <Glyph
                                        aria-hidden="true"
                                        size={20}
                                        className="shrink-0 text-rose-400 motion-safe:transition-transform motion-safe:group-hover:scale-110"
                                    />
                                    {feature}
                                </h3>
                                <details className="bg-rose-950/25 px-4 py-3 md:p-5">
                                    <summary className="cursor-pointer font-semibold text-rose-300 hover:underline">
                                        <span className="sr-only max-md:not-sr-only">
                                            KMJ OmniDesk ·{' '}
                                        </span>
                                        Planned
                                    </summary>
                                    <p className="mt-3 text-sm leading-6 text-white/80">
                                        {workflow}
                                    </p>
                                </details>
                                {[
                                    [left, urlA, 'AnyDesk'],
                                    [right, urlB, 'TeamViewer Remote'],
                                ].map(([value, url, brand]) => (
                                    <a
                                        key={brand}
                                        href={url}
                                        className="flex items-center gap-2 px-4 py-3 hover:underline focus-visible:-outline-offset-4 md:p-5"
                                    >
                                        <Check
                                            aria-hidden="true"
                                            size={16}
                                            className="shrink-0 text-emerald-400"
                                        />
                                        <span>
                                            <span className="block text-xs text-white/65 md:sr-only">
                                                {brand}
                                            </span>
                                            {value}
                                        </span>
                                        <ArrowUpRight
                                            size={14}
                                            aria-hidden="true"
                                            className="shrink-0 text-white/60 motion-safe:transition-transform motion-safe:group-hover:-translate-y-0.5"
                                        />
                                    </a>
                                ))}
                            </article>
                        ),
                    )}
                </div>
                <div className="mt-5 flex flex-wrap items-center justify-between gap-4">
                    <p className="text-xs leading-5 text-white/65">
                        Reviewed 24 December 2026 · Expand Planned for the
                        OmniDesk workflow.
                    </p>
                    <a
                        href={contact}
                        className="inline-flex min-h-12 items-center gap-2 font-bold underline underline-offset-4"
                    >
                        Talk to sales{' '}
                        <ArrowUpRight aria-hidden="true" size={16} />
                    </a>
                </div>
            </section>
        </section>
    );
}
