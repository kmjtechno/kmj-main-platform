import { ArrowUpRight, Download } from 'lucide-react';
export { OmniAvailability } from './omni-guide';

export const latest =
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
            className="od-hero mt-10 grid scroll-mt-32 items-center gap-10 lg:grid-cols-[0.78fr_1.22fr]"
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
                    See the error on a colleague’s screen, ask for control and
                    walk through the fix together. OmniDesk tries a direct
                    connection first and can use a relay when needed.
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
                        href="#pricing"
                        className="inline-flex min-h-11 items-center gap-1 text-sm font-bold hover:underline"
                    >
                        View plans & pricing{' '}
                        <ArrowUpRight size={16} aria-hidden="true" />
                    </a>
                </div>
                <p className="mt-4 max-w-sm text-sm leading-6 text-white/70">
                    GitHub Latest · Unsigned Windows evaluation. Use only on
                    controlled test PCs with consent and no sensitive data.
                    Multi-PC testing is pending. Keep Windows security checks
                    enabled.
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
                        replacing installer.exe with the downloaded filename. If
                        the hash differs from the matching entry, do not run the
                        installer. A matching hash does not verify the
                        publisher.
                    </p>
                </details>
                {store && (
                    <a className="inline-block py-3 underline" href={store}>
                        Get it from Microsoft Store
                    </a>
                )}
            </div>
            <a href={artwork} className="od-art group min-w-0">
                <img
                    src={artwork}
                    fetchPriority="high"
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
