export interface ReleaseSourcemapGuardProps {
    readonly releaseTag: string;
    readonly publicMapCount: number;
}

export function ReleaseSourcemapGuardCard(props: ReleaseSourcemapGuardProps) {
    const status =
        props.publicMapCount === 0
            ? 'SOURCEMAPS_PRIVATE'
            : 'SOURCEMAPS_EXPOSED';

    return (
        <section
            aria-label="Release sourcemap guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Release Sourcemap Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.releaseTag}</p>
            <p className="mt-2 text-xs text-slate-500">
                Exposed: {props.publicMapCount}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
