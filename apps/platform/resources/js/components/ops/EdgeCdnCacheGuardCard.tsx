export interface EdgeCdnCacheGuardProps {
    zoneName: string;
    hitRatioPercent: number;
    purgePending: boolean;
}

export function EdgeCdnCacheGuardCard({
    zoneName,
    hitRatioPercent,
    purgePending,
}: EdgeCdnCacheGuardProps) {
    const healthy = hitRatioPercent >= 85 && !purgePending;
    const statusCode = healthy ? 'EDGE_CACHE_HEALTHY' : 'EDGE_CACHE_DEGRADED';

    return (
        <section aria-label="Edge CDN cache guard" data-status={statusCode}>
            <h3>Edge CDN Cache Guard</h3>
            <p>Zone: {zoneName}</p>
            <p>Hit Ratio: {hitRatioPercent}%</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
