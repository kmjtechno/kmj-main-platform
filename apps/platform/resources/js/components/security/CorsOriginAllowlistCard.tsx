export interface CorsOriginAllowlistProps {
    originCount: number;
    wildcardDetected: boolean;
}

export function CorsOriginAllowlistCard({
    originCount,
    wildcardDetected,
}: CorsOriginAllowlistProps) {
    const strict = originCount > 0 && !wildcardDetected;
    const statusCode = strict
        ? 'CORS_ALLOWLIST_STRICT'
        : 'CORS_WILDCARD_BLOCKED';

    return (
        <section aria-label="CORS origin allowlist" data-status={statusCode}>
            <h3>CORS Origin Allowlist</h3>
            <p>Allowed Origins: {originCount}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
