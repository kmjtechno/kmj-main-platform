export interface ReleaseAssetIntegrityProps {
    readonly buildLabel: string;
    readonly missingHashes: number;
}

export function ReleaseAssetIntegrityCard(props: ReleaseAssetIntegrityProps) {
    const status =
        props.missingHashes === 0 ? 'SRI_HASHES_VALID' : 'SRI_HASH_MISSING';

    return (
        <section
            aria-label="Release asset integrity"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Release Asset Integrity
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.buildLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Missing: {props.missingHashes}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
