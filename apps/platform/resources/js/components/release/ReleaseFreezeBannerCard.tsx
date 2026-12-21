export interface ReleaseFreezeBannerProps {
    pinnedSha: string;
    freezeActive: boolean;
    stagedPrCount: number;
}

export function ReleaseFreezeBannerCard({
    pinnedSha,
    freezeActive,
    stagedPrCount,
}: ReleaseFreezeBannerProps) {
    const statusCode = freezeActive ? 'MAIN_FREEZE_ACTIVE' : 'MAIN_FREEZE_OPEN';

    return (
        <section aria-label="Release freeze banner" data-status={statusCode}>
            <h3>Release Freeze Banner</h3>
            <p>Pinned SHA: {pinnedSha}</p>
            <p>Staged PRs: {stagedPrCount}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
