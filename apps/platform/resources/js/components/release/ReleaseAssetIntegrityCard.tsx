export interface ReleaseAssetIntegrityProps {
    verifiedAssets: number;
    totalAssets: number;
}

export function ReleaseAssetIntegrityCard({
    verifiedAssets,
    totalAssets,
}: ReleaseAssetIntegrityProps) {
    const matched = verifiedAssets === totalAssets && totalAssets > 0;
    const status = matched
        ? 'ASSET_INTEGRITY_PASS'
        : 'ASSET_INTEGRITY_MISMATCH';

    return (
        <section aria-label="Release Asset Integrity">
            <h3>Release Asset Integrity</h3>
            <p>Status: {status}</p>
            <p>Verified: {verifiedAssets}</p>
            <p>Total: {totalAssets}</p>
        </section>
    );
}
