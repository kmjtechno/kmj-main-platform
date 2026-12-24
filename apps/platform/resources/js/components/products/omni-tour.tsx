import {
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

const tools = [
    [
        Monitor,
        'Remote control',
        'Fix a problem together',
        'Share a support link with a trusted technician. After authorising access, watch them change settings on your Windows PC.',
    ],
    [
        Files,
        'Files & clipboard',
        'Move the fix across',
        'Send a diagnostic log to support, bring back a configuration file or copy a short error message between PCs.',
    ],
    [
        PanelsTopLeft,
        'Displays',
        'Find the right screen',
        'Switch to the monitor showing the error while keeping your instructions open on the other display.',
    ],
    [
        Headphones,
        'Voice & chat',
        'Talk through each step',
        'Explain a fix by voice, check sound from the remote PC or leave a command in chat for review.',
    ],
    [
        Video,
        'Recording',
        'Keep a training example',
        'With everyone’s permission, capture a walkthrough for a teammate. Close sensitive windows before recording.',
    ],
    [
        Power,
        'Device access',
        'Maintain a shared PC',
        'Plan approved unattended access for a managed device. Wake-on-LAN depends on compatible hardware and network settings.',
    ],
    [
        Users,
        'Teams',
        'Organise support work',
        'Invite a colleague, group enrolled devices and use the saved device list to return to a customer.',
    ],
    [
        ShieldCheck,
        'Permissions',
        'Choose who can help',
        'Review incoming control settings and peer permissions. Reserve remote commands for trusted administrators.',
    ],
    [
        History,
        'History',
        'Follow up on a session',
        'Review recent connections, check the direct or relay route and export logs for troubleshooting.',
    ],
] as const;

export function OmniTour() {
    const [index, select] = useState(0);
    const [Icon, , title, detail] = tools[index];
    return (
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
                            className="rounded-xl border border-white/10 bg-white/5 px-1 [overflow-wrap:anywhere] py-3 text-xs font-semibold hover:border-rose-400 focus-visible:outline-2 aria-pressed:border-rose-400 aria-pressed:bg-rose-600 motion-safe:transition motion-safe:hover:-translate-y-0.5"
                        >
                            <Glyph
                                aria-hidden="true"
                                className="mx-auto mb-2"
                                size={19}
                            />
                            {label}
                        </button>
                    ))}
                </div>
                <div
                    aria-live="polite"
                    aria-atomic="true"
                    className="mt-4 min-h-32 rounded-xl bg-white/5 p-4"
                >
                    <h2 className="flex items-center gap-2 font-bold">
                        <Icon
                            size={18}
                            className="shrink-0 text-rose-400"
                            aria-hidden="true"
                        />
                        {title}
                    </h2>
                    <p className="mt-2 text-sm leading-6 text-white/80">
                        {detail}
                    </p>
                </div>
            </div>
        </section>
    );
}

export function OmniAvailability({ contact }: { contact: string }) {
    // Set only after the free MSIX listing is published and tested.
    const id = import.meta.env.VITE_OMNIDESK_STORE_ID?.trim().toUpperCase();
    const store =
        id && /^[A-Z0-9]{12}$/.test(id)
            ? `https://apps.microsoft.com/detail/${id}`
            : null;
    return (
        <section
            aria-label="OmniDesk availability"
            className="mx-auto grid max-w-[1280px] grid-cols-1 gap-6 px-5 pb-14 sm:px-8 lg:grid-cols-[1fr_2fr]"
        >
            <div className="rounded-3xl border border-white/15 bg-gradient-to-br from-rose-950/60 to-black p-6">
                <Download aria-hidden="true" className="text-rose-400" />
                <h2 className="mt-4 text-2xl font-bold">Windows download</h2>
                {store ? (
                    <>
                        <p className="my-4 text-sm leading-6 text-white/80">
                            Install KMJ OmniDesk for Windows x64 from Microsoft
                            Store. Microsoft Store manages app updates.
                        </p>
                        <a
                            className="inline-flex min-h-12 items-center gap-2 rounded-xl bg-[#c1121f] px-5 font-bold text-white hover:bg-red-800"
                            href={store}
                        >
                            Get it from Microsoft Store{' '}
                            <ArrowUpRight aria-hidden="true" size={16} />
                        </a>
                        <p className="my-4 text-sm leading-6 text-white/80">
                            Select Install on the Microsoft page. Only share
                            access with someone you trust.
                        </p>
                    </>
                ) : (
                    <>
                        <p className="my-4 text-sm leading-6 text-white/80">
                            Get the latest Windows build on GitHub for
                            evaluation. Publisher verification and multi-PC
                            testing are pending. Keep Windows security checks
                            enabled.
                        </p>
                        <a
                            className="inline-flex min-h-12 items-center gap-2 rounded-xl bg-[#c1121f] px-5 font-bold text-white hover:bg-red-800"
                            href="https://github.com/kmjtechno/kmj-omnidesk-releases/releases/latest"
                        >
                            Windows installer &amp; checksums{' '}
                            <ArrowUpRight aria-hidden="true" size={16} />
                        </a>
                        <p className="my-4 text-sm leading-6 text-white/80">
                            Download the setup EXE and SHA256SUMS.txt from the
                            same release. In PowerShell, run{' '}
                            <code className="break-all">
                                Get-FileHash -Algorithm SHA256 .\installer.exe
                            </code>{' '}
                            using the downloaded filename. If the hash differs
                            from the matching entry, do not run the installer. A
                            matching hash does not verify the publisher.
                        </p>
                    </>
                )}
                <a
                    href={contact}
                    className="inline-flex min-h-12 items-center gap-2 font-bold text-white underline underline-offset-4"
                >
                    Talk to sales <ArrowUpRight aria-hidden="true" size={16} />
                </a>
            </div>
            <div className="rounded-3xl border border-white/10 p-6">
                <h2 className="text-2xl font-bold">
                    Compare remote support options
                </h2>
                <p className="mt-2 text-sm text-white/70">
                    Windows workflows · 24 December 2026 · Availability varies
                    by plan and setup. Product links open vendor documentation.
                </p>
                <div className="mt-4 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                {[
                                    'Product',
                                    'File transfer',
                                    'Unattended access',
                                ].map((t) => (
                                    <th
                                        scope="col"
                                        key={t}
                                        className="py-3 pr-2"
                                    >
                                        {t}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {[
                                ['KMJ OmniDesk', '', 'Planned'],
                                [
                                    'AnyDesk',
                                    'https://anydesk.com/en/solutions/it-support',
                                    'Documented',
                                ],
                                [
                                    'TeamViewer Remote',
                                    'https://www.teamviewer.com/en/products/remote/features/',
                                    'Documented',
                                ],
                            ].map(([name, url, status]) => (
                                <tr
                                    key={name}
                                    className="border-t border-white/10"
                                >
                                    <th scope="row" className="py-3 pr-2">
                                        {url ? (
                                            <a
                                                className="underline underline-offset-4"
                                                href={url}
                                            >
                                                {name}
                                            </a>
                                        ) : (
                                            name
                                        )}
                                    </th>
                                    <td className="pr-2">{status}</td>
                                    <td>{status}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    );
}
